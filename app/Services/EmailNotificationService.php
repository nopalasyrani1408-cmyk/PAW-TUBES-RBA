<?php

namespace App\Services;

use App\Mail\RbaNotificationMail;
use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class EmailNotificationService
{
    // Failures are recorded without throwing so email errors never abort business transactions (FR-12).
    public function send(
        string $eventKey,
        string $recipientEmail,
        string $subject,
        string $bodySummary,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?User $recipientUser = null,
        ?string $dedupeKey = null,
        bool $forceFail = false
    ): EmailLog {
        $normalizedEmail = strtolower(trim($recipientEmail));

        if ($dedupeKey) {
            $existing = EmailLog::where('dedupe_key', $dedupeKey)
                ->where('status', 'sent')
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $log = EmailLog::create([
            'event_key' => $eventKey,
            'dedupe_key' => $dedupeKey,
            'recipient_email' => $normalizedEmail,
            'recipient_user_id' => $recipientUser?->id,
            'subject' => mb_substr($subject, 0, 250),
            'body_summary' => $bodySummary,
            'action_url' => $actionUrl !== null ? mb_substr($actionUrl, 0, 250) : null,
            'action_label' => $actionLabel,
            'status' => 'sent',
            'attempts' => 1,
            'sent_at' => now(),
        ]);

        try {
            if ($forceFail || !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Alamat email penerima tidak valid atau gagal dijangkau.');
            }

            $this->deliver(
                toEmail: $normalizedEmail,
                subject: $subject,
                bodySummary: $bodySummary,
                actionUrl: $actionUrl,
                actionLabel: $actionLabel,
                recipientName: $recipientUser?->name
            );
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error_message' => substr($e->getMessage(), 0, 400),
                'sent_at' => null,
            ]);
        }

        return $log->fresh();
    }

    public function notifyPemilik(
        string $eventKey,
        string $subject,
        string $bodySummary,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
        ?string $dedupeSuffix = null
    ): void {
        $owners = User::where('role', 'pemilik')->get();
        foreach ($owners as $owner) {
            $dedupe = $dedupeSuffix ? "{$eventKey}:{$owner->id}:{$dedupeSuffix}" : null;
            $this->send($eventKey, $owner->email, $subject, $bodySummary, $actionUrl, $actionLabel, $owner, $dedupe);
        }
    }

    public function retry(EmailLog $log, ?string $updatedEmail = null): EmailLog
    {
        $targetEmail = $updatedEmail ? strtolower(trim($updatedEmail)) : $log->recipient_email;
        $log->recipient_email = $targetEmail;
        $log->attempts = $log->attempts + 1;

        try {
            if (!filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
                throw new \RuntimeException('Format alamat email tidak valid.');
            }

            $this->deliver(
                toEmail: $targetEmail,
                subject: $log->subject,
                bodySummary: $log->body_summary,
                actionUrl: $log->action_url,
                actionLabel: $log->action_label,
                recipientName: $log->recipient?->name
            );

            $log->status = 'sent';
            $log->error_message = null;
            $log->sent_at = now();
        } catch (\Throwable $e) {
            $log->status = 'failed';
            $log->error_message = substr($e->getMessage(), 0, 400);
        }

        $log->save();

        return $log->fresh();
    }

    private function deliver(
        string $toEmail,
        string $subject,
        string $bodySummary,
        ?string $actionUrl,
        ?string $actionLabel,
        ?string $recipientName
    ): void {
        $gasUrl = trim((string) config('services.google_script_mail.url', ''));

        if ($gasUrl !== '') {
            $html = view('emails.rba-notification', [
                'mailSubject' => $subject,
                'bodySummary' => $bodySummary,
                'actionUrl' => $actionUrl,
                'actionLabel' => $actionLabel,
                'recipientName' => $recipientName,
            ])->render();

            $response = Http::timeout(15)->acceptJson()->post($gasUrl, [
                'secret' => (string) config('services.google_script_mail.secret', ''),
                'to' => $toEmail,
                'subject' => $subject,
                'html' => $html,
                'text' => $bodySummary,
                'fromName' => (string) config('mail.from.name', 'Rumah Belajar Anakku'),
            ]);

            if ($response->failed()) {
                throw new \RuntimeException('Gagal mengirim via Google Apps Script (' . $response->status() . '): ' . substr($response->body(), 0, 200));
            }

            $json = $response->json();
            if (is_array($json) && array_key_exists('ok', $json) && !$json['ok']) {
                throw new \RuntimeException('Google Apps Script menolak pengiriman: ' . (string) ($json['error'] ?? 'Unknown error'));
            }

            return;
        }

        $brevoKey = trim((string) config('services.brevo.api_key', ''));

        if ($brevoKey !== '') {
            $html = view('emails.rba-notification', [
                'mailSubject' => $subject,
                'bodySummary' => $bodySummary,
                'actionUrl' => $actionUrl,
                'actionLabel' => $actionLabel,
                'recipientName' => $recipientName,
            ])->render();

            $response = Http::withHeaders([
                'api-key' => $brevoKey,
                'accept' => 'application/json',
            ])->timeout(10)->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => [
                    'name' => (string) config('mail.from.name', 'Rumah Belajar Anakku'),
                    'email' => (string) config('mail.from.address', 'halo@rumahbelajaranakku.id'),
                ],
                'to' => [
                    [
                        'email' => $toEmail,
                        'name' => $recipientName ?: $toEmail,
                    ],
                ],
                'subject' => $subject,
                'htmlContent' => $html,
            ]);

            if ($response->failed()) {
                throw new \RuntimeException('Gagal mengirim via Brevo (' . $response->status() . '): ' . substr($response->body(), 0, 200));
            }

            return;
        }

        Mail::to($toEmail)->send(new RbaNotificationMail(
            mailSubject: $subject,
            bodySummary: $bodySummary,
            actionUrl: $actionUrl,
            actionLabel: $actionLabel,
            recipientName: $recipientName
        ));
    }
}
