<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Models\Billing;
use App\Models\CashCorrection;
use App\Models\ClassSession;
use App\Models\EmailLog;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\PaymentAttempt;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        AppSetting::setValue('rba_name', 'Rumah Belajar Anakku (RBA)');
        AppSetting::setValue('rba_address', 'Perumahan Sawangan Permai, Depok');
        AppSetting::setValue('rba_whatsapp', '0812-3456-7890');
        AppSetting::setValue('rba_email', 'halo@rumahbelajaranakku.id');
        AppSetting::setValue('reservation_hours', '24');
        AppSetting::setValue('bank_accounts', json_encode(AppSetting::bankAccounts()));
        AppSetting::setValue('terms_v2', AppSetting::termsText());

        $pemilik = $this->seedUser('pemilik@rba.com', [
            'name' => 'Pak Hendra (Pemilik RBA)',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'role' => 'pemilik',
            'no_hp' => '081288001101',
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        $wali1 = $this->seedUser('wali1@rba.com', [
            'name' => 'Ibu Ratna Sari',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'role' => 'wali',
            'no_hp' => '081310001001',
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        $wali2 = $this->seedUser('wali2@rba.com', [
            'name' => 'Bapak Budi Santoso',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'role' => 'wali',
            'no_hp' => '081310001002',
            'terms_version' => 'v2.0',
            'terms_accepted_at' => now(),
        ]);

        $progReguler = $this->seedProgram('Reguler', [
            'nama_program' => 'Kelas Reguler (SD / SMP / SMA)',
            'tarif' => 400000,
            'satuan_tarif' => 'per_bulan',
            'jumlah_pertemuan' => 8,
            'biaya_modul_opsional' => 50000,
            'butuh_penawaran' => false,
            'butuh_alamat' => false,
            'deskripsi' => 'Kelompok kecil 3-5 siswa, 8 pertemuan per bulan (2x seminggu @90 menit). Tanpa biaya pendaftaran awal (Rp 0).',
            'aturan_ganti_hari' => 'Izin siswa dapat dilaporkan di portal. Sesi kelompok tetap berjalan tanpa ganti hari individual.',
            'status_aktif' => true,
        ]);

        $progPrivate = $this->seedProgram('Private', [
            'nama_program' => 'Kelas Privat 1-on-1 (Lokasi RBA)',
            'tarif' => 750000,
            'satuan_tarif' => 'per_bulan',
            'jumlah_pertemuan' => 8,
            'biaya_modul_opsional' => 50000,
            'butuh_penawaran' => false,
            'butuh_alamat' => false,
            'deskripsi' => 'Pendampingan intensif 1 siswa 1 tentor di lokasi RBA. Jadwal disepakati dan ganti hari dapat diajukan hingga H-1.',
            'aturan_ganti_hari' => 'Pengajuan ganti jadwal diterima maksimal H-1. Pada hari H hubungi RBA; jika tentor sudah tiba, sesi tetap dihitung.',
            'status_aktif' => true,
        ]);

        $progOnline = $this->seedProgram('Private Online', [
            'nama_program' => 'Kelas Privat Online',
            'tarif' => 500000,
            'satuan_tarif' => 'per_bulan',
            'jumlah_pertemuan' => 8,
            'biaya_modul_opsional' => 0,
            'butuh_penawaran' => false,
            'butuh_alamat' => false,
            'deskripsi' => 'Belajar jarak jauh interaktif via Google Meet / Zoom. Tautan ruang kelas aktif khusus peserta yang sudah Lunas.',
            'aturan_ganti_hari' => 'Pengajuan ganti jadwal online mengikuti kesepakatan paket maksimal H-1.',
            'status_aktif' => true,
        ]);

        $progHomeVisit = $this->seedProgram('Home Visit', [
            'nama_program' => 'Home Visit (Tentor ke Rumah)',
            'tarif' => 150000,
            'tarif_min' => 120000,
            'tarif_max' => 175000,
            'satuan_tarif' => 'per_pertemuan',
            'jumlah_pertemuan' => 4,
            'biaya_modul_opsional' => 0,
            'butuh_penawaran' => true,
            'butuh_alamat' => true,
            'deskripsi' => 'Tarif Rp 120.000 - Rp 175.000 per pertemuan sesuai jarak. Pemilik mengajukan tarif final dan wali menyetujui sebelum konfirmasi.',
            'aturan_ganti_hari' => 'Perubahan jadwal Home Visit dikonfirmasi minimal H-1 sebelum tentor berangkat.',
            'status_aktif' => true,
        ]);

        $progBimba = $this->seedProgram('Bimba', [
            'nama_program' => 'Program biMBA Pagi (Calistung)',
            'tarif' => 300000,
            'satuan_tarif' => 'per_bulan',
            'jumlah_pertemuan' => 12,
            'biaya_modul_opsional' => 35000,
            'butuh_penawaran' => false,
            'butuh_alamat' => false,
            'deskripsi' => 'Pendampingan baca, tulis, dan hitung anak usia dini setiap pagi 09.30-12.00 WIB dengan tanggal aktual yang terbuka.',
            'aturan_ganti_hari' => 'Mengikuti jadwal rombongan biMBA pagi Senin-Jumat.',
            'status_aktif' => true,
        ]);

        $periodeNow = now()->format('Y-m');
        $periodeNext = now()->addMonth()->format('Y-m');

        $clsRegSd = $this->seedStudyClass('Reguler SD-A (Sore)', [
            'program_id' => $progReguler->id,
            'jenjang' => 'SD',
            'periode_bulan' => $periodeNext,
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang 3 RBA',
            'nama_tentor' => 'Bu Zul',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'hari' => 'Selasa & Jumat',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
            'status_terbit' => 'dibuka',
        ]);

        $clsRegSore = $this->seedStudyClass('Reguler SMP-A (Sore)', [
            'program_id' => $progReguler->id,
            'jenjang' => 'SMP',
            'periode_bulan' => $periodeNext,
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang 2 RBA',
            'nama_tentor' => 'Pak Hendra',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'hari' => 'Senin & Kamis',
            'kuota_maks' => 5,
            'sisa_kuota' => 3,
            'status_terbit' => 'dibuka',
        ]);

        $clsRegMalam = $this->seedStudyClass('Reguler SMP-B (Malam)', [
            'program_id' => $progReguler->id,
            'jenjang' => 'SMP',
            'periode_bulan' => $periodeNext,
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang 1 RBA',
            'nama_tentor' => 'Kak Dimas Pratama',
            'jadwal_sesi' => 'Malam Sesi 2 (18.30-20.00)',
            'jam_mulai' => '18:30',
            'jam_selesai' => '20:00',
            'hari' => 'Selasa & Rabu',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
            'status_terbit' => 'dibuka',
        ]);

        $clsPrivate = $this->seedStudyClass('Privat Intensif Sore (1-on-1)', [
            'program_id' => $progPrivate->id,
            'jenjang' => 'SMA',
            'periode_bulan' => $periodeNext,
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang Privat RBA',
            'nama_tentor' => 'Kak Nabila Putri',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'hari' => 'Rabu & Jumat',
            'kuota_maks' => 1,
            'sisa_kuota' => 0,
            'status_terbit' => 'dibuka',
        ]);

        $clsOnline = $this->seedStudyClass('Privat Online Matematika', [
            'program_id' => $progOnline->id,
            'jenjang' => 'SMP',
            'periode_bulan' => $periodeNext,
            'moda' => 'online',
            'ruang' => 'Online (Google Meet)',
            'nama_tentor' => 'Bu Linda',
            'jadwal_sesi' => 'Malam Sesi 2 (18.30-20.00)',
            'jam_mulai' => '18:30',
            'jam_selesai' => '20:00',
            'hari' => 'Senin & Kamis',
            'kuota_maks' => 4,
            'sisa_kuota' => 4,
            'status_terbit' => 'dibuka',
            'tautan_kelas' => 'https://meet.google.com/rba-privat-online',
        ]);

        $clsBimba = $this->seedStudyClass('biMBA Pagi (Calistung)', [
            'program_id' => $progBimba->id,
            'jenjang' => 'Bimba',
            'periode_bulan' => $periodeNext,
            'moda' => 'tatap_muka',
            'ruang' => 'Ruang biMBA RBA',
            'nama_tentor' => 'Bu Zul',
            'jadwal_sesi' => 'Pagi (09.30-12.00)',
            'jam_mulai' => '09:30',
            'jam_selesai' => '12:00',
            'hari' => 'Senin, Rabu & Jumat',
            'kuota_maks' => 8,
            'sisa_kuota' => 7,
            'status_terbit' => 'dibuka',
        ]);

        $clsHomeVisit = $this->seedStudyClass('Home Visit Sawangan (Ke Rumah)', [
            'program_id' => $progHomeVisit->id,
            'jenjang' => 'Semua',
            'periode_bulan' => $periodeNext,
            'moda' => 'home_visit',
            'ruang' => 'Rumah Siswa',
            'nama_tentor' => 'Bu Linda',
            'jadwal_sesi' => 'Fleksibel',
            'jam_mulai' => '16:30',
            'jam_selesai' => '18:00',
            'hari' => 'Sesuai Kesepakatan',
            'kuota_maks' => 5,
            'sisa_kuota' => 5,
            'status_terbit' => 'dibuka',
        ]);

        $this->seedSessions($clsRegSd, [Carbon::TUESDAY, Carbon::FRIDAY], 'Matematika & Bahasa Indonesia', 8);
        $this->seedSessions($clsRegSore, [Carbon::MONDAY, Carbon::THURSDAY], 'Matematika & IPA', 8);
        $this->seedSessions($clsRegMalam, [Carbon::TUESDAY, Carbon::WEDNESDAY], 'Matematika & Bahasa Inggris', 8);
        $this->seedSessions($clsPrivate, [Carbon::WEDNESDAY, Carbon::FRIDAY], 'Persiapan UTBK SNBT', 8);
        $this->seedSessions($clsOnline, [Carbon::MONDAY, Carbon::THURSDAY], 'Matematika Interaktif', 8);
        $this->seedSessions($clsBimba, [Carbon::MONDAY, Carbon::WEDNESDAY, Carbon::FRIDAY], 'Calistung Usia Dini', 8);
        $this->seedSessions($clsHomeVisit, [Carbon::TUESDAY, Carbon::FRIDAY], 'Pendampingan Home Visit', 4);

        $s1 = Student::firstOrCreate(['nis' => 'RBA-2026-001'], [
            'user_id' => $wali1->id,
            'nama_siswa' => 'Alya Zahra Putri',
            'tanggal_lahir' => '2013-05-14',
            'jenjang' => 'SMP',
            'asal_sekolah' => 'SMPN 10 Depok',
            'nama_ortu' => 'Ibu Ratna Sari',
            'no_wa_ortu' => '081310001001',
            'tanggal_gajian_ortu' => '1',
            'alamat' => 'Perumahan Sawangan Permai Blok B3 No. 12, Depok',
            'status_aktif' => true,
        ]);

        $s2 = Student::firstOrCreate(['nis' => 'RBA-2026-002'], [
            'user_id' => $wali2->id,
            'nama_siswa' => 'Muhammad Rafi Akbar',
            'tanggal_lahir' => '2009-11-02',
            'jenjang' => 'SMA',
            'asal_sekolah' => 'SMAN 5 Depok',
            'nama_ortu' => 'Bapak Budi Santoso',
            'no_wa_ortu' => '081310001002',
            'tanggal_gajian_ortu' => '28',
            'alamat' => 'Jl. Raya Muchtar No. 45, Sawangan, Depok',
            'status_aktif' => true,
        ]);

        $s3 = Student::firstOrCreate(['nis' => 'RBA-2026-003'], [
            'user_id' => $wali1->id,
            'nama_siswa' => 'Zidan Al-Fatih',
            'tanggal_lahir' => '2020-08-20',
            'jenjang' => 'Bimba',
            'asal_sekolah' => null,
            'nama_ortu' => 'Ibu Ratna Sari',
            'no_wa_ortu' => '081310001001',
            'tanggal_gajian_ortu' => '1',
            'alamat' => 'Perumahan Sawangan Permai Blok B3 No. 12, Depok',
            'status_aktif' => true,
        ]);

        $s4 = Student::firstOrCreate(['nis' => 'RBA-2026-004'], [
            'user_id' => null,
            'nama_siswa' => 'Fajar Nugroho',
            'tanggal_lahir' => '2013-02-10',
            'jenjang' => 'SMP',
            'asal_sekolah' => 'SMP Lazuardi GIS',
            'nama_ortu' => 'Bapak Agus Setiawan',
            'no_wa_ortu' => '081310001004',
            'tanggal_gajian_ortu' => '5',
            'alamat' => 'Perumahan Sawangan Permai Blok D1 No. 4, Depok',
            'status_aktif' => true,
        ]);

        $s5 = Student::firstOrCreate(['nis' => 'RBA-2026-005'], [
            'user_id' => null,
            'nama_siswa' => 'Daffa Alfarizi',
            'tanggal_lahir' => '2012-09-18',
            'jenjang' => 'SMP',
            'asal_sekolah' => 'SMP Cakra Buana Depok',
            'nama_ortu' => 'Ibu Dewi Kartika',
            'no_wa_ortu' => '081310001005',
            'tanggal_gajian_ortu' => '1',
            'alamat' => 'Jl. Pasir Putih No. 19, Sawangan, Depok',
            'status_aktif' => true,
        ]);

        $enr1 = Enrollment::firstOrCreate(['kode_pendaftaran' => 'REQ-202612-001'], [
            'student_id' => $s1->id,
            'program_id' => $progReguler->id,
            'study_class_id' => $clsRegSore->id,
            'initial_study_class_id' => $clsRegSore->id,
            'tanggal_daftar' => now()->subDays(18)->toDateString(),
            'jalur_pendaftaran' => 'mandiri',
            'diusulkan_oleh' => $wali1->id,
            'periode_bulan' => $periodeNow,
            'tarif_disetujui' => 400000,
            'pilih_modul' => true,
            'biaya_modul_disetujui' => 50000,
            'status' => 'aktif',
            'catatan_wali' => 'Fokus persiapan ujian Matematika dan IPA.',
            'decided_by' => $pemilik->id,
            'decided_at' => now()->subDays(17),
            'first_paid_at' => now()->subDays(16),
        ]);

        $enr2 = Enrollment::firstOrCreate(['kode_pendaftaran' => 'REQ-202612-002'], [
            'student_id' => $s2->id,
            'program_id' => $progPrivate->id,
            'study_class_id' => $clsPrivate->id,
            'initial_study_class_id' => $clsPrivate->id,
            'tanggal_daftar' => now()->subDays(14)->toDateString(),
            'jalur_pendaftaran' => 'mandiri',
            'diusulkan_oleh' => $wali2->id,
            'periode_bulan' => $periodeNow,
            'tarif_disetujui' => 750000,
            'status' => 'aktif',
            'catatan_wali' => 'Persiapan UTBK SNBT.',
            'decided_by' => $pemilik->id,
            'decided_at' => now()->subDays(13),
            'first_paid_at' => now()->subDays(12),
        ]);

        $enr3 = Enrollment::firstOrCreate(['kode_pendaftaran' => 'REQ-202612-003'], [
            'student_id' => $s3->id,
            'program_id' => $progBimba->id,
            'study_class_id' => $clsBimba->id,
            'initial_study_class_id' => $clsBimba->id,
            'tanggal_daftar' => now()->subDays(12)->toDateString(),
            'jalur_pendaftaran' => 'mandiri',
            'diusulkan_oleh' => $wali1->id,
            'periode_bulan' => $periodeNow,
            'tarif_disetujui' => 300000,
            'status' => 'aktif',
            'catatan_wali' => 'Belajar membaca dan berhitung dasar.',
            'decided_by' => $pemilik->id,
            'decided_at' => now()->subDays(11),
            'first_paid_at' => now()->subDays(10),
        ]);

        $enr4 = Enrollment::firstOrCreate(['kode_pendaftaran' => 'REQ-202612-004'], [
            'student_id' => $s4->id,
            'program_id' => $progReguler->id,
            'study_class_id' => $clsRegSore->id,
            'initial_study_class_id' => $clsRegSore->id,
            'tanggal_daftar' => now()->subDays(8)->toDateString(),
            'jalur_pendaftaran' => 'bantuan_pemilik',
            'diusulkan_oleh' => $pemilik->id,
            'periode_bulan' => $periodeNow,
            'tarif_disetujui' => 400000,
            'status' => 'aktif',
            'decided_by' => $pemilik->id,
            'decided_at' => now()->subDays(7),
            'first_paid_at' => now()->subDays(6),
        ]);

        // Pending request in Pemilik approval queue (no billing or seat deducted yet).
        Enrollment::firstOrCreate(['kode_pendaftaran' => 'REQ-202612-005'], [
            'student_id' => $s5->id,
            'program_id' => $progReguler->id,
            'study_class_id' => $clsRegSore->id,
            'initial_study_class_id' => $clsRegSore->id,
            'tanggal_daftar' => now()->toDateString(),
            'jalur_pendaftaran' => 'mandiri',
            'periode_bulan' => $periodeNext,
            'tarif_disetujui' => 400000,
            'status' => 'menunggu_persetujuan',
            'catatan_wali' => 'Mohon ditempatkan di kelas sore Senin & Kamis.',
        ]);

        foreach ([$clsRegSd, $clsRegSore, $clsRegMalam, $clsPrivate, $clsOnline, $clsBimba, $clsHomeVisit] as $cls) {
            $cls->syncRemainingQuota();
        }

        // Paid billing for Alya (current month, QRIS Midtrans)
        $b1 = Billing::firstOrCreate(['kode_tagihan' => 'INV-' . now()->format('Ym') . '-0001'], [
            'student_id' => $s1->id,
            'program_id' => $progReguler->id,
            'enrollment_id' => $enr1->id,
            'created_by' => $pemilik->id,
            'verified_by' => null,
            'periode_bulan' => $periodeNow,
            'jenis_tagihan' => 'pendaftaran_awal',
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'jatuh_tempo' => now()->startOfMonth()->addDays(2)->toDateString(),
            'tanggal_bayar' => now()->startOfMonth()->addDays(1)->toDateString(),
            'paid_at' => now()->startOfMonth()->addDays(1)->setTime(10, 15),
            'harga_program' => 400000,
            'biaya_modul' => 50000,
            'diskon' => 0,
            'total_bayar' => 450000,
            'status' => 'lunas',
            'payment_process_status' => 'terverifikasi',
            'payment_method' => 'qris_midtrans',
            'receipt_number' => 'KWT-' . now()->format('Ym') . '-0001',
            'catatan' => 'Lunas otomatis via QRIS Midtrans + Modul Matematika.',
        ]);

        // Unpaid next-month SPP for Alya (triggers monthly SPP pop-up and locks ONLY Alya, leaving Zidan open!)
        Billing::firstOrCreate(['kode_tagihan' => 'INV-' . now()->addMonth()->format('Ym') . '-0001'], [
            'student_id' => $s1->id,
            'program_id' => $progReguler->id,
            'enrollment_id' => $enr1->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => $periodeNext,
            'jenis_tagihan' => 'spp_bulanan',
            'tanggal_terbit' => now()->toDateString(),
            'jatuh_tempo' => now()->addMonth()->startOfMonth()->toDateString(),
            'harga_program' => 400000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 400000,
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
            'catatan' => "SPP bulanan periode {$periodeNext}.",
        ]);

        // Paid billing for Zidan (0 unpaid -> Zidan can register a new program while Alya is locked!)
        Billing::firstOrCreate(['kode_tagihan' => 'INV-' . now()->format('Ym') . '-0002'], [
            'student_id' => $s3->id,
            'program_id' => $progBimba->id,
            'enrollment_id' => $enr3->id,
            'created_by' => $pemilik->id,
            'verified_by' => $pemilik->id,
            'periode_bulan' => $periodeNow,
            'jenis_tagihan' => 'pendaftaran_awal',
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'jatuh_tempo' => now()->startOfMonth()->addDays(2)->toDateString(),
            'tanggal_bayar' => now()->startOfMonth()->addDays(2)->toDateString(),
            'paid_at' => now()->startOfMonth()->addDays(2)->setTime(14, 20),
            'harga_program' => 300000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 300000,
            'status' => 'lunas',
            'payment_process_status' => 'terverifikasi',
            'payment_method' => 'qris_midtrans',
            'receipt_number' => 'KWT-' . now()->format('Ym') . '-0002',
            'catatan' => 'Lunas biMBA Pagi via QRIS Midtrans.',
        ]);

        // Unpaid billing for Rafi (Family B, Transfer Bank proof under inspection; status stays strictly belum_lunas)
        Billing::firstOrCreate(['kode_tagihan' => 'INV-' . now()->format('Ym') . '-0003'], [
            'student_id' => $s2->id,
            'program_id' => $progPrivate->id,
            'enrollment_id' => $enr2->id,
            'created_by' => $pemilik->id,
            'periode_bulan' => $periodeNow,
            'jenis_tagihan' => 'spp_bulanan',
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'jatuh_tempo' => now()->addDays(3)->toDateString(),
            'harga_program' => 750000,
            'biaya_modul' => 0,
            'diskon' => 50000,
            'total_bayar' => 700000,
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
            'catatan' => 'Tagihan Privat dengan potongan Rp 50.000.',
        ]);

        // Paid billing for Fajar (Transfer Bank verified)
        Billing::firstOrCreate(['kode_tagihan' => 'INV-' . now()->format('Ym') . '-0004'], [
            'student_id' => $s4->id,
            'program_id' => $progReguler->id,
            'enrollment_id' => $enr4->id,
            'created_by' => $pemilik->id,
            'verified_by' => $pemilik->id,
            'periode_bulan' => $periodeNow,
            'jenis_tagihan' => 'spp_bulanan',
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'jatuh_tempo' => now()->startOfMonth()->addDays(5)->toDateString(),
            'tanggal_bayar' => now()->startOfMonth()->addDays(4)->toDateString(),
            'paid_at' => now()->startOfMonth()->addDays(4)->setTime(11, 5),
            'harga_program' => 400000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 400000,
            'status' => 'lunas',
            'payment_process_status' => 'terverifikasi',
            'payment_method' => 'transfer_bank',
            'bank_mutation_ref' => 'TR-BCA-' . now()->format('Ymd') . '-004',
            'receipt_number' => 'KWT-' . now()->format('Ym') . '-0003',
            'catatan' => 'Cocok mutasi BCA.',
        ]);

        PaymentAttempt::firstOrCreate(['order_id' => 'RBA-QRIS-' . $b1->id . '-SEED'], [
            'billing_id' => $b1->id,
            'method' => 'qris_midtrans',
            'amount' => $b1->total_bayar,
            'status' => 'settlement',
            'provider_fee' => 3150,
            'settled_at' => $b1->paid_at,
        ]);

        // Seed cash-basis expenses and 1 correction so Laba Bersih works immediately out of the box.
        if (Expense::count() === 0) {
            Expense::create([
                'tanggal_bayar' => now()->startOfMonth()->addDays(5)->toDateString(),
                'kategori' => 'honor',
                'nominal' => 450000,
                'uraian' => 'Honor tentor 6 sesi awal bulan (Pak Hendra & Bu Zul)',
                'nama_tentor' => 'Pak Hendra',
                'jumlah_sesi' => 6,
                'tarif_per_sesi' => 75000,
                'created_by' => $pemilik->id,
            ]);

            Expense::create([
                'tanggal_bayar' => now()->startOfMonth()->addDays(2)->toDateString(),
                'kategori' => 'listrik',
                'nominal' => 150000,
                'uraian' => 'Listrik & internet operasional ruang belajar RBA',
                'created_by' => $pemilik->id,
            ]);
        }

        if (CashCorrection::count() === 0) {
            CashCorrection::create([
                'billing_id' => $b1->id,
                'tanggal_koreksi' => now()->startOfMonth()->addDays(3)->toDateString(),
                'nominal' => 25000,
                'alasan' => 'Pengembalian selisih modul edisi cetak sebelumnya',
                'created_by' => $pemilik->id,
            ]);
        }

        if (EmailLog::count() === 0) {
            EmailLog::create([
                'event_key' => 'payment_settled',
                'recipient_email' => $wali1->email,
                'recipient_user_id' => $wali1->id,
                'subject' => 'Kuitansi Pembayaran Lunas ' . $b1->receipt_number,
                'body_summary' => 'Pembayaran QRIS Midtrans untuk Alya Zahra Putri sebesar Rp 450.000 terkonfirmasi Lunas.',
                'status' => 'sent',
                'attempts' => 1,
                'sent_at' => $b1->paid_at,
            ]);
        }

        $this->call(V3DemoSeeder::class);
    }

    private function seedUser(string $email, array $attributes): User
    {
        $user = User::firstOrCreate(['email' => $email], $attributes);

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user;
    }

    private function seedProgram(string $jenisProgram, array $attributes): Program
    {
        $program = Program::firstOrCreate(['jenis_program' => $jenisProgram], $attributes);

        $updates = [];
        if (!$program->status_aktif) {
            $updates['status_aktif'] = true;
        }
        if ($jenisProgram === 'Home Visit') {
            if ($program->tarif_min === null) {
                $updates['tarif_min'] = 120000;
            }
            if ($program->tarif_max === null) {
                $updates['tarif_max'] = 175000;
            }
            if (!$program->butuh_penawaran) {
                $updates['butuh_penawaran'] = true;
            }
            if (!$program->butuh_alamat) {
                $updates['butuh_alamat'] = true;
            }
        }
        if (!empty($updates)) {
            $program->update($updates);
        }

        return $program;
    }

    private function seedStudyClass(string $namaKelas, array $attributes): StudyClass
    {
        $class = StudyClass::firstOrCreate(['nama_kelas' => $namaKelas], $attributes);

        $updates = [];
        if ($class->status_terbit !== 'dibuka') {
            $updates['status_terbit'] = 'dibuka';
        }
        foreach (['periode_bulan', 'jam_mulai', 'jam_selesai', 'moda', 'ruang', 'jenjang'] as $field) {
            if (empty($class->{$field}) && !empty($attributes[$field])) {
                $updates[$field] = $attributes[$field];
            }
        }
        if (!empty($updates)) {
            $class->update($updates);
        }

        return $class;
    }

    private function seedSessions(StudyClass $class, array $weekdays, string $subject, int $count): void
    {
        if ($class->sessions()->count() > 0) {
            return;
        }

        $cursor = now()->addDays(2)->startOfDay();
        $created = 0;

        while ($created < $count) {
            if (in_array($cursor->dayOfWeek, $weekdays, true)) {
                ClassSession::create([
                    'study_class_id' => $class->id,
                    'tanggal' => $cursor->toDateString(),
                    'jam_mulai' => $class->jam_mulai,
                    'jam_selesai' => $class->jam_selesai,
                    'mata_pelajaran' => $subject,
                    'nama_tentor' => $class->nama_tentor,
                    'ruang_atau_moda' => $class->ruang ?: 'Ruang RBA',
                    'status' => 'terjadwal',
                    'honor_tentor' => 75000,
                ]);
                $created++;
            }
            $cursor->addDay();
        }
    }
}
