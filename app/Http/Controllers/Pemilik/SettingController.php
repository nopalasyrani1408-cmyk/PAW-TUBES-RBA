<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\PromoCode;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SettingController extends Controller
{
    public function __construct(
        private EmailNotificationService $emailService
    ) {}

    public function index()
    {
        $rbaName = AppSetting::getValue('rba_name', 'Rumah Belajar Anakku (RBA)');
        $rbaAddress = AppSetting::getValue('rba_address', 'Perumahan Sawangan Permai, Depok');
        $rbaWhatsapp = AppSetting::getValue('rba_whatsapp', '0812-3456-7890');
        $rbaEmail = AppSetting::getValue('rba_email', 'halo@rumahbelajaranakku.id');
        $reservationHours = AppSetting::getValue('reservation_hours', '24');
        $termsText = AppSetting::termsText();
        $bankAccounts = AppSetting::bankAccounts();
        $emailLogs = EmailLog::with('recipient')->latest()->take(30)->get();
        $auditLogs = AuditLog::with('actor')->latest()->take(20)->get();
        $promoCodes = PromoCode::latest()->get();
        $announcements = Announcement::with('creator')->orderByDesc('is_pinned')->latest()->get();
        $testimonials = Testimonial::with(['user', 'student'])->latest()->get();

        $gasLive = trim((string) config('services.google_script_mail.url', '')) !== '';
        $brevoLive = trim((string) config('services.brevo.api_key', '')) !== '';
        $mailMailer = $gasLive ? 'google-script' : ($brevoLive ? 'brevo-api' : (string) config('mail.default', 'log'));
        $mailLive = $gasLive || $brevoLive || !in_array($mailMailer, ['log', 'array'], true);
        $midtransLive = trim((string) config('services.midtrans.server_key')) !== '';
        $midtransProduction = (bool) config('services.midtrans.is_production', false);

        return view('pemilik.settings.index', compact(
            'rbaName',
            'rbaAddress',
            'rbaWhatsapp',
            'rbaEmail',
            'reservationHours',
            'termsText',
            'bankAccounts',
            'emailLogs',
            'auditLogs',
            'promoCodes',
            'announcements',
            'testimonials',
            'mailMailer',
            'mailLive',
            'midtransLive',
            'midtransProduction'
        ));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'rba_name' => 'required|string|max:120',
            'rba_address' => 'required|string|max:255',
            'rba_whatsapp' => 'required|string|max:30',
            'rba_email' => 'required|email|max:120',
            'reservation_hours' => 'required|integer|min:1|max:72',
            'bank_name_1' => 'required|string|max:40',
            'bank_number_1' => 'required|string|max:60',
            'bank_holder_1' => 'required|string|max:120',
            'bank_name_2' => 'nullable|string|max:40',
            'bank_number_2' => 'nullable|string|max:60',
            'bank_holder_2' => 'nullable|string|max:120',
            'terms_v2' => 'required|string|max:4000',
        ]);

        AppSetting::setValue('rba_name', $validated['rba_name']);
        AppSetting::setValue('rba_address', $validated['rba_address']);
        AppSetting::setValue('rba_whatsapp', $validated['rba_whatsapp']);
        AppSetting::setValue('rba_email', $validated['rba_email']);
        AppSetting::setValue('reservation_hours', (string) $validated['reservation_hours']);
        AppSetting::setValue('terms_v2', $validated['terms_v2']);

        $accounts = [
            [
                'bank' => $validated['bank_name_1'],
                'number' => $validated['bank_number_1'],
                'holder' => $validated['bank_holder_1'],
                'active' => true,
            ],
        ];
        if (!empty($validated['bank_name_2']) && !empty($validated['bank_number_2'])) {
            $accounts[] = [
                'bank' => $validated['bank_name_2'],
                'number' => $validated['bank_number_2'],
                'holder' => $validated['bank_holder_2'] ?? $validated['rba_name'],
                'active' => true,
            ];
        }

        AppSetting::setValue('bank_accounts', json_encode($accounts));
        AuditLog::record(Auth::id(), 'settings_updated', 'AppSetting', null, 'Pembaruan profil, rekening aktif, dan ketentuan RBA');

        return back()->with('success', 'Pengaturan RBA, rekening bank aktif, dan Ketentuan Layanan berhasil disimpan.');
    }

    public function retryEmail(Request $request, EmailLog $emailLog)
    {
        $updatedEmail = $request->filled('recipient_email') ? trim((string) $request->input('recipient_email')) : null;
        $retried = $this->emailService->retry($emailLog, $updatedEmail);

        if ($retried->status === 'sent') {
            return back()->with('success', "Email ke {$retried->recipient_email} berhasil dikirim ulang.");
        }

        return back()->with('error', "Pengiriman ulang ke {$retried->recipient_email} gagal: {$retried->error_message}");
    }

    public function storePromo(Request $request)
    {
        $request->merge(['kode' => strtoupper(trim((string) $request->input('kode')))]);
        $validated = $request->validate([
            'kode' => 'required|string|max:40|unique:promo_codes,kode|regex:/^[A-Z0-9_-]+$/',
            'nama' => 'required|string|max:120',
            'tipe' => 'required|in:nominal,persen',
            'nilai' => 'required|integer|min:1',
            'min_transaksi' => 'nullable|integer|min:0',
            'kuota' => 'nullable|integer|min:1',
            'berlaku_hingga' => 'nullable|date',
        ]);

        if ($validated['tipe'] === 'persen' && $validated['nilai'] > 100) {
            return back()->withErrors(['nilai' => 'Persentase diskon maksimal 100%.']);
        }

        PromoCode::create($validated + [
            'min_transaksi' => $validated['min_transaksi'] ?? 0,
            'status_aktif' => true,
        ]);

        return back()->with('success', "Kode promo {$validated['kode']} berhasil ditambahkan.");
    }

    public function togglePromo(PromoCode $promo)
    {
        $promo->update(['status_aktif' => !$promo->status_aktif]);

        return back()->with('success', "Status kode promo {$promo->kode} diperbarui.");
    }

    public function destroyPromo(PromoCode $promo)
    {
        $promo->delete();

        return back()->with('success', 'Kode promo berhasil dihapus.');
    }

    public function storeAnnouncement(Request $request)
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:160',
            'isi' => 'required|string|max:2000',
            'is_pinned' => 'nullable|boolean',
            'kirim_email' => 'nullable|boolean',
        ]);

        $ann = Announcement::create([
            'judul' => trim($validated['judul']),
            'isi' => trim($validated['isi']),
            'target' => 'wali',
            'is_pinned' => (bool) ($validated['is_pinned'] ?? false),
            'published_at' => now(),
            'created_by' => Auth::id(),
        ]);

        if (!empty($validated['kirim_email'])) {
            $walis = User::where('role', 'wali')->whereNotNull('email_verified_at')->get();
            foreach ($walis as $wali) {
                $this->emailService->send(
                    eventKey: 'announcement_broadcast',
                    recipientEmail: $wali->email,
                    subject: "Pengumuman RBA: {$ann->judul}",
                    bodySummary: $ann->isi,
                    actionUrl: route('wali.dashboard'),
                    actionLabel: 'Buka Portal Wali',
                    recipientUser: $wali,
                    dedupeKey: "ann:{$ann->id}:{$wali->id}"
                );
            }
        }

        return back()->with('success', 'Pengumuman berhasil diterbitkan ke Beranda Wali.');
    }

    public function destroyAnnouncement(Announcement $announcement)
    {
        $announcement->delete();

        return back()->with('success', 'Pengumuman berhasil dihapus.');
    }

    public function toggleTestimonial(Testimonial $testimonial)
    {
        $testimonial->update(['is_published' => !$testimonial->is_published]);
        $label = $testimonial->is_published ? 'ditampilkan di halaman website' : 'disembunyikan dari website';

        return back()->with('success', "Ulasan wali berhasil {$label}.");
    }
}
