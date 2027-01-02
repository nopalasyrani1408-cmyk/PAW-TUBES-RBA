<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    protected $fillable = ['key', 'value'];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    public static function setValue(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function bankAccounts(): array
    {
        $raw = static::getValue('bank_accounts');
        $decoded = $raw ? json_decode($raw, true) : null;
        if (is_array($decoded) && count($decoded) > 0) {
            return $decoded;
        }

        return [
            [
                'bank' => 'BCA',
                'number' => '5410-2288-90',
                'holder' => 'Hendra Wijaya (Rumah Belajar Anakku)',
                'active' => true,
            ],
            [
                'bank' => 'BRI',
                'number' => '0382-01-018821-53-4',
                'holder' => 'Rumah Belajar Anakku',
                'active' => true,
            ],
        ];
    }

    public static function termsText(): string
    {
        return static::getValue('terms_v2') ?? implode("\n", [
            '1. Biaya pendaftaran awal Rp 0. Biaya modul opsional hanya ditambahkan apabila dipilih wali.',
            '2. Persetujuan kelas menahan 1 kursi selama maksimal 24 jam atau sebelum sesi pertama dimulai.',
            '3. Status tagihan hanya Lunas atau Belum Lunas. Anak dengan tagihan aktif Belum Lunas tidak dapat mengajukan program baru hingga tagihan anak tersebut Lunas.',
            '4. Kelas Reguler tidak memiliki ganti hari individual jika siswa izin. Kelas Privat dapat mengajukan ganti jadwal maksimal H-1.',
            '5. Pembayaran QRIS Midtrans terverifikasi otomatis tanpa unggah bukti; Transfer Bank diverifikasi Pemilik sesuai mutasi rekening.',
        ]);
    }

    public static function privacyText(): string
    {
        return static::getValue('privacy_v2') ?? implode("\n", [
            '1. Rumah Belajar Anakku (RBA) mengumpulkan data kontak wali, profil anak, jadwal kelas, dan riwayat pembayaran hanya untuk penyelenggaraan bimbingan belajar.',
            '2. Berkas bukti transfer dan materi kelas disimpan secara privat dan hanya dapat diakses oleh keluarga terkait serta Pemilik RBA.',
            '3. Tautan verifikasi kuitansi publik hanya menampilkan nomor kuitansi, status Lunas, dan nama siswa yang disamarkan.',
            '4. RBA tidak membagikan data pribadi keluarga kepada pihak ketiga di luar kebutuhan pemrosesan pembayaran dan pengiriman email resmi.',
            '5. Untuk permintaan perubahan atau penghapusan data pribadi, hubungi kontak resmi RBA di menu Pengaturan.',
        ]);
    }
}
