<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class RbaPeriod
{
    public const TIMEZONE = 'Asia/Jakarta';

    public static function parseMonth(?string $ym): ?Carbon
    {
        $raw = trim((string) $ym);
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $raw, $matches)) {
            return null;
        }

        return Carbon::createStrict((int) $matches[1], (int) $matches[2], 1, 0, 0, 0, self::TIMEZONE)->startOfMonth();
    }

    public static function isValidMonth(?string $ym): bool
    {
        return self::parseMonth($ym) !== null;
    }

    public static function currentMonth(?CarbonInterface $from = null): string
    {
        return self::now($from)->startOfMonth()->format('Y-m');
    }

    public static function nextMonth(?CarbonInterface $from = null): string
    {
        return self::now($from)->startOfMonth()->addMonthNoOverflow()->format('Y-m');
    }

    public static function coveredMonths(string $startYm, int $paketBulan = 1): array
    {
        $start = self::parseMonth($startYm);
        if (!$start) {
            return [];
        }

        $count = max(1, $paketBulan);
        $months = [];
        for ($i = 0; $i < $count; $i++) {
            $months[] = $start->copy()->addMonthsNoOverflow($i)->format('Y-m');
        }

        return $months;
    }

    public static function dueDateForPeriod(string $ym, int $payDay): Carbon
    {
        $start = self::parseMonth($ym) ?? self::now()->startOfMonth();
        $clampedDay = max(1, min($payDay > 0 ? $payDay : 1, $start->daysInMonth));

        return $start->copy()->day($clampedDay);
    }

    public static function formatLabel(?string $ym): string
    {
        $parsed = self::parseMonth($ym);
        return $parsed ? $parsed->translatedFormat('F Y') : ($ym ?: '-');
    }

    public static function normalizePhone(?string $raw): string
    {
        $clean = preg_replace('/[\s\-\.\(\)]+/', '', trim((string) $raw));
        if ($clean === null || $clean === '') {
            return '';
        }

        if (str_starts_with($clean, '+62')) {
            return '0' . substr($clean, 3);
        }

        if (str_starts_with($clean, '62') && strlen($clean) >= 10) {
            return '0' . substr($clean, 2);
        }

        return $clean;
    }

    public static function toWhatsappDigits(?string $raw): string
    {
        $normalized = self::normalizePhone($raw);
        if (!preg_match('/^0[0-9]{8,14}$/', $normalized)) {
            $digits = preg_replace('/[^0-9]/', '', (string) $raw);
            return preg_replace('/^0/', '62', (string) $digits);
        }

        return '62' . substr($normalized, 1);
    }

    public static function isValidPhone(?string $raw): bool
    {
        $clean = preg_replace('/[\s\-\.\(\)]+/', '', trim((string) $raw));
        if ($clean === null || $clean === '') {
            return false;
        }

        return (bool) preg_match('/^(?:\+62|62|0)[0-9]{8,14}$/', $clean);
    }

    public static function now(?CarbonInterface $from = null): Carbon
    {
        return $from ? Carbon::instance($from)->setTimezone(self::TIMEZONE) : Carbon::now(self::TIMEZONE);
    }
}
