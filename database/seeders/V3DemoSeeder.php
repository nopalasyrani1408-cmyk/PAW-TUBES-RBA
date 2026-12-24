<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Certificate;
use App\Models\ClassMaterial;
use App\Models\ProgressReport;
use App\Models\PromoCode;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\Testimonial;
use App\Models\Tutor;
use App\Models\User;
use Illuminate\Database\Seeder;

class V3DemoSeeder extends Seeder
{
    public function run(): void
    {
        $pemilik = User::where('role', 'pemilik')->orderBy('id')->first();
        if (!$pemilik) {
            return;
        }

        // Ensure every wali account has a unique referral code.
        foreach (User::where('role', 'wali')->whereNull('referral_code')->get() as $wali) {
            $wali->update(['referral_code' => User::generateReferralCode($wali->name)]);
        }

        // Seed master tutors idempotently.
        $tutors = [
            ['nama' => 'Pak Hendra', 'spesialisasi' => 'Matematika & IPA SMP/SMA', 'no_hp' => '081211001001', 'tarif_default' => 85000],
            ['nama' => 'Kak Dimas Pratama', 'spesialisasi' => 'Bahasa Inggris & Matematika', 'no_hp' => '081211001002', 'tarif_default' => 80000],
            ['nama' => 'Bu Zul', 'spesialisasi' => 'biMBA Calistung & SD', 'no_hp' => '081211001003', 'tarif_default' => 75000],
            ['nama' => 'Bu Linda', 'spesialisasi' => 'Privat Online & Home Visit', 'no_hp' => '081211001004', 'tarif_default' => 90000],
            ['nama' => 'Kak Nabila Putri', 'spesialisasi' => 'Privat SMA & Persiapan Ujian', 'no_hp' => '081211001005', 'tarif_default' => 95000],
        ];
        foreach ($tutors as $t) {
            Tutor::firstOrCreate(['nama' => $t['nama']], $t);
        }

        // Seed active promo codes.
        PromoCode::firstOrCreate(
            ['kode' => 'RBAHEMAT'],
            [
                'nama' => 'Potongan Daftar Baru',
                'tipe' => 'nominal',
                'nilai' => 30000,
                'min_transaksi' => 250000,
                'kuota' => 50,
                'status_aktif' => true,
            ]
        );
        PromoCode::firstOrCreate(
            ['kode' => 'SEMESTER10'],
            [
                'nama' => 'Diskon 10% Paket Besar',
                'tipe' => 'persen',
                'nilai' => 10,
                'min_transaksi' => 500000,
                'kuota' => 30,
                'status_aktif' => true,
            ]
        );

        // Seed pinned announcement only when table is empty.
        if (Announcement::count() === 0) {
            Announcement::create([
                'judul' => 'Jadwal Try Out Semester & Pengingat Pembayaran',
                'isi' => 'Try out evaluasi bulanan dilaksanakan minggu terakhir bulan berjalan pada jam kelas masing-masing. Pastikan pembayaran SPP melalui QRIS Otomatis atau Transfer Bank sebelum batas waktu agar akses materi tetap aktif.',
                'target' => 'wali',
                'is_pinned' => true,
                'published_at' => now(),
                'created_by' => $pemilik->id,
            ]);
        }

        $wali1 = User::where('email', 'wali1@rba.com')->first();
        $wali2 = User::where('email', 'wali2@rba.com')->first();
        $alya = Student::where('nama_siswa', 'Alya Zahra Putri')->first();
        $zidan = Student::where('nama_siswa', 'Zidan Al-Fatih')->first();

        if (Testimonial::count() === 0) {
            if ($wali1) {
                Testimonial::create([
                    'user_id' => $wali1->id,
                    'student_id' => $alya?->id,
                    'rating' => 5,
                    'isi' => 'Jadwal kelas dan tagihan jadi jelas dari satu portal. Anak lebih disiplin karena ringkasan materi dan laporan perkembangannya rutin diperbarui.',
                    'is_published' => true,
                ]);
            }
            if ($wali2) {
                Testimonial::create([
                    'user_id' => $wali2->id,
                    'student_id' => null,
                    'rating' => 5,
                    'isi' => 'Proses pendaftaran mudah tanpa biaya awal. Pembayaran lewat QRIS langsung lunas dan kuitansi bisa diunduh saat itu juga.',
                    'is_published' => true,
                ]);
            }
        }

        $clsRegSore = StudyClass::where('nama_kelas', 'Reguler SMP-A (Sore)')->first();
        if ($clsRegSore && ClassMaterial::count() === 0) {
            ClassMaterial::create([
                'study_class_id' => $clsRegSore->id,
                'judul' => 'Ringkasan Persamaan Linear Satu Variabel',
                'deskripsi' => 'Rangkuman rumus inti dan contoh penyelesaian soal bertahap untuk kelas SMP.',
                'tautan_url' => 'https://drive.google.com',
                'uploaded_by' => $pemilik->id,
            ]);
            ClassMaterial::create([
                'study_class_id' => $clsRegSore->id,
                'judul' => 'Latihan Soal IPA: Gaya dan Gerak',
                'deskripsi' => '15 soal latihan pilihan ganda dan uraian singkat untuk persiapan evaluasi.',
                'tautan_url' => 'https://drive.google.com',
                'uploaded_by' => $pemilik->id,
            ]);
        }

        if ($alya && ProgressReport::count() === 0) {
            ProgressReport::create([
                'student_id' => $alya->id,
                'study_class_id' => $clsRegSore?->id,
                'periode_bulan' => now()->subMonth()->format('Y-m'),
                'nilai_rata' => 82,
                'pemahaman' => 'Baik',
                'catatan_tentor' => 'Alya cepat memahami konsep aljabar dasar dan aktif bertanya saat latihan.',
                'rekomendasi_rumah' => 'Perbanyak latihan soal cerita pecahan 15 menit setiap sore.',
                'created_by' => $pemilik->id,
            ]);
            ProgressReport::create([
                'student_id' => $alya->id,
                'study_class_id' => $clsRegSore?->id,
                'periode_bulan' => now()->format('Y-m'),
                'nilai_rata' => 89,
                'pemahaman' => 'Sangat Baik',
                'catatan_tentor' => 'Ketelitian berhitung meningkat pesat. Hasil latihan persamaan linear mencapai target.',
                'rekomendasi_rumah' => 'Pertahankan ritme belajar dan ulangi catatan IPA bab gaya.',
                'created_by' => $pemilik->id,
            ]);
        }

        if ($zidan && Certificate::count() === 0) {
            $progBimba = \App\Models\Program::where('jenis_program', 'Bimba')->first();
            Certificate::create([
                'student_id' => $zidan->id,
                'program_id' => $progBimba?->id,
                'nomor_sertifikat' => 'CERT-' . now()->format('Ym') . '-0001',
                'judul_pencapaian' => 'Lulus Tahap Calistung Dasar',
                'periode_label' => now()->translatedFormat('F Y'),
                'tanggal_terbit' => now()->toDateString(),
                'issued_by' => $pemilik->id,
            ]);
        }
    }
}
