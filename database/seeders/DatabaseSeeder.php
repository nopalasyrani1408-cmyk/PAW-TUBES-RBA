<?php

namespace Database\Seeders;

use App\Models\Billing;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudyClass;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Akun demo 2 peran: Pemilik dan Wali Murid
        $pemilik = User::create([
            'name' => 'Pak Hendra (Pemilik RBA)',
            'email' => 'pemilik@rba.com',
            'password' => Hash::make('password123'),
            'role' => 'pemilik',
            'no_hp' => '081288001101',
        ]);

        $wali1 = User::create([
            'name' => 'Ibu Ratna Sari',
            'email' => 'wali1@rba.com',
            'password' => Hash::make('password123'),
            'role' => 'wali',
            'no_hp' => '081310001001',
        ]);

        $wali2 = User::create([
            'name' => 'Bapak Budi Santoso',
            'email' => 'wali2@rba.com',
            'password' => Hash::make('password123'),
            'role' => 'wali',
            'no_hp' => '081310001002',
        ]);

        // Data master program dan tarif RBA
        $progReguler = Program::create([
            'nama_program' => 'Kelas Reguler (SD / SMP / SMA)',
            'jenis_program' => 'Reguler',
            'tarif' => 400000,
            'satuan_tarif' => 'per_bulan',
            'deskripsi' => 'Kelas rombongan 3-5 siswa, 8x pertemuan/bulan (2x seminggu @1,5 jam). Tanpa biaya pendaftaran.',
            'status_aktif' => true,
        ]);

        $progPrivate = Program::create([
            'nama_program' => 'Kelas Private 1-on-1',
            'jenis_program' => 'Private',
            'tarif' => 750000,
            'satuan_tarif' => 'per_bulan',
            'deskripsi' => 'Bimbingan intensif 1 siswa 1 tentor di ruko RBA. Bebas reschedule dengan konfirmasi H-1.',
            'status_aktif' => true,
        ]);

        $progOnline = Program::create([
            'nama_program' => 'Kelas Private Online',
            'jenis_program' => 'Private Online',
            'tarif' => 500000,
            'satuan_tarif' => 'per_bulan',
            'deskripsi' => 'Pembelajaran jarak jauh interaktif via Zoom/Google Meet.',
            'status_aktif' => true,
        ]);

        $progHomeVisit = Program::create([
            'nama_program' => 'Kelas Home Visit (Ke Rumah)',
            'jenis_program' => 'Home Visit',
            'tarif' => 150000,
            'satuan_tarif' => 'per_pertemuan',
            'deskripsi' => 'Guru datang ke rumah siswa (tarif Rp120rb-Rp175rb/kedatangan sesuai jarak).',
            'status_aktif' => true,
        ]);

        $progBimba = Program::create([
            'nama_program' => 'Program Bimba Pagi (Calistung)',
            'jenis_program' => 'Bimba',
            'tarif' => 300000,
            'satuan_tarif' => 'per_bulan',
            'deskripsi' => 'Program baca-tulis-hitung anak usia dini setiap pagi pukul 09.30-12.00 WIB.',
            'status_aktif' => true,
        ]);

        // Data master kelas dan kuota
        $clsRegSore = StudyClass::create([
            'program_id' => $progReguler->id,
            'nama_kelas' => 'Reguler SMP-A (Sore)',
            'nama_tentor' => 'Pak Hendra',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'hari' => 'Senin & Kamis',
            'kuota_maks' => 5,
            'sisa_kuota' => 3,
        ]);

        $clsRegMalam = StudyClass::create([
            'program_id' => $progReguler->id,
            'nama_kelas' => 'Reguler SMA UTBK (Malam)',
            'nama_tentor' => 'Kak Dimas Pratama',
            'jadwal_sesi' => 'Malam Sesi 2 (18.30-20.00)',
            'hari' => 'Selasa & Jumat',
            'kuota_maks' => 5,
            'sisa_kuota' => 4,
        ]);

        $clsPrivate = StudyClass::create([
            'program_id' => $progPrivate->id,
            'nama_kelas' => 'Private Intensif Sore',
            'nama_tentor' => 'Kak Nabila Putri',
            'jadwal_sesi' => 'Sore Sesi 1 (16.30-18.00)',
            'hari' => 'Rabu & Jumat',
            'kuota_maks' => 8,
            'sisa_kuota' => 7,
        ]);

        $clsBimba = StudyClass::create([
            'program_id' => $progBimba->id,
            'nama_kelas' => 'Bimba Ceria Pagi',
            'nama_tentor' => 'Bu Zul',
            'jadwal_sesi' => 'Pagi (09.30-12.00)',
            'hari' => 'Senin - Jumat',
            'kuota_maks' => 12,
            'sisa_kuota' => 11,
        ]);

        // Data master siswa
        $s1 = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-2026-001',
            'nama_siswa' => 'Alya Zahra Putri',
            'jenjang' => 'SMP',
            'asal_sekolah' => 'SMPN 10 Depok',
            'nama_ortu' => 'Ibu Ratna Sari',
            'no_wa_ortu' => '081310001001',
            'tanggal_gajian_ortu' => '25',
            'alamat' => 'Perumahan Sawangan Permai Blok B3 No. 12, Depok',
            'status_aktif' => true,
        ]);

        $s2 = Student::create([
            'user_id' => $wali2->id,
            'nis' => 'RBA-2026-002',
            'nama_siswa' => 'Muhammad Rafi Akbar',
            'jenjang' => 'SMA',
            'asal_sekolah' => 'SMAN 5 Depok',
            'nama_ortu' => 'Bapak Budi Santoso',
            'no_wa_ortu' => '081310001002',
            'tanggal_gajian_ortu' => '28',
            'alamat' => 'Jl. Raya Muchtar No. 45, Sawangan, Depok',
            'status_aktif' => true,
        ]);

        $s3 = Student::create([
            'user_id' => $wali1->id,
            'nis' => 'RBA-2026-003',
            'nama_siswa' => 'Zidan Al-Fatih (Adik Alya)',
            'jenjang' => 'Bimba',
            'asal_sekolah' => null,
            'nama_ortu' => 'Ibu Ratna Sari',
            'no_wa_ortu' => '081310001001',
            'tanggal_gajian_ortu' => '25',
            'alamat' => 'Perumahan Sawangan Permai Blok B3 No. 12, Depok',
            'status_aktif' => true,
        ]);

        $s4 = Student::create([
            'user_id' => null,
            'nis' => 'RBA-2026-004',
            'nama_siswa' => 'Fajar Nugroho',
            'jenjang' => 'SMP',
            'asal_sekolah' => 'SMP Lazuardi GIS',
            'nama_ortu' => 'Bapak Agus Setiawan',
            'no_wa_ortu' => '081310001004',
            'tanggal_gajian_ortu' => '5',
            'alamat' => 'Perumahan Sawangan Permai Blok D1 No. 4, Depok',
            'status_aktif' => true,
        ]);

        $s5 = Student::create([
            'user_id' => null,
            'nis' => 'RBA-2026-005',
            'nama_siswa' => 'Daffa Alfarizi',
            'jenjang' => 'SMA',
            'asal_sekolah' => 'SMA Cakra Buana Depok',
            'nama_ortu' => 'Ibu Dewi Kartika',
            'no_wa_ortu' => '081310001005',
            'tanggal_gajian_ortu' => '1',
            'alamat' => 'Jl. Pasir Putih No. 19, Sawangan, Depok',
            'status_aktif' => true,
        ]);

        // Data pendaftaran dan penempatan kelas
        $enr1 = Enrollment::create([
            'kode_pendaftaran' => 'REG-202611-001',
            'student_id' => $s1->id,
            'program_id' => $progReguler->id,
            'study_class_id' => $clsRegSore->id,
            'tanggal_daftar' => '2026-10-25',
            'status' => 'aktif',
            'catatan_wali' => 'Fokus persiapan ujian Matematika dan IPA.',
        ]);

        $enr2 = Enrollment::create([
            'kode_pendaftaran' => 'REG-202611-002',
            'student_id' => $s2->id,
            'program_id' => $progPrivate->id,
            'study_class_id' => $clsPrivate->id,
            'tanggal_daftar' => '2026-10-27',
            'status' => 'aktif',
            'catatan_wali' => 'Persiapan UTBK SNBT.',
        ]);

        $enr3 = Enrollment::create([
            'kode_pendaftaran' => 'REG-202611-003',
            'student_id' => $s3->id,
            'program_id' => $progBimba->id,
            'study_class_id' => $clsBimba->id,
            'tanggal_daftar' => '2026-10-28',
            'status' => 'aktif',
            'catatan_wali' => 'Belajar membaca dan berhitung dasar.',
        ]);

        $enr4 = Enrollment::create([
            'kode_pendaftaran' => 'REG-202611-004',
            'student_id' => $s4->id,
            'program_id' => $progReguler->id,
            'study_class_id' => $clsRegSore->id,
            'tanggal_daftar' => '2026-11-01',
            'status' => 'aktif',
        ]);

        Enrollment::create([
            'kode_pendaftaran' => 'REG-202611-005',
            'student_id' => $s5->id,
            'program_id' => $progReguler->id,
            'study_class_id' => null,
            'tanggal_daftar' => now()->toDateString(),
            'status' => 'menunggu_kelas',
            'catatan_wali' => 'Mohon ditempatkan di kelas malam sesi 2.',
        ]);

        // Data tagihan SPP bulanan
        $periode = now()->format('Y-m');

        Billing::create([
            'kode_tagihan' => 'INV-' . now()->format('Ym') . '-0001',
            'student_id' => $s1->id,
            'program_id' => $progReguler->id,
            'enrollment_id' => $enr1->id,
            'created_by' => $pemilik->id,
            'verified_by' => $pemilik->id,
            'periode_bulan' => $periode,
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'tanggal_bayar' => now()->startOfMonth()->addDays(2)->toDateString(),
            'harga_program' => 400000,
            'biaya_modul' => 50000,
            'diskon' => 0,
            'total_bayar' => 450000,
            'status' => 'lunas',
            'catatan' => 'Lunas SPP + Modul Matematika.',
        ]);

        Billing::create([
            'kode_tagihan' => 'INV-' . now()->format('Ym') . '-0002',
            'student_id' => $s2->id,
            'program_id' => $progPrivate->id,
            'enrollment_id' => $enr2->id,
            'created_by' => $pemilik->id,
            'verified_by' => null,
            'periode_bulan' => $periode,
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'tanggal_bayar' => null,
            'harga_program' => 750000,
            'biaya_modul' => 0,
            'diskon' => 50000,
            'total_bayar' => 700000,
            'status' => 'belum_lunas',
            'catatan' => 'Potongan diskon Rp50.000.',
        ]);

        Billing::create([
            'kode_tagihan' => 'INV-' . now()->format('Ym') . '-0003',
            'student_id' => $s3->id,
            'program_id' => $progBimba->id,
            'enrollment_id' => $enr3->id,
            'created_by' => $pemilik->id,
            'verified_by' => null,
            'periode_bulan' => $periode,
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'tanggal_bayar' => null,
            'harga_program' => 300000,
            'biaya_modul' => 35000,
            'diskon' => 0,
            'total_bayar' => 335000,
            'status' => 'belum_lunas',
            'catatan' => 'Tagihan Bimba + buku latihan.',
        ]);

        Billing::create([
            'kode_tagihan' => 'INV-' . now()->format('Ym') . '-0004',
            'student_id' => $s4->id,
            'program_id' => $progReguler->id,
            'enrollment_id' => $enr4->id,
            'created_by' => $pemilik->id,
            'verified_by' => null,
            'periode_bulan' => $periode,
            'tanggal_terbit' => now()->startOfMonth()->toDateString(),
            'tanggal_bayar' => null,
            'harga_program' => 400000,
            'biaya_modul' => 0,
            'diskon' => 0,
            'total_bayar' => 400000,
            'status' => 'menunggak',
            'catatan' => 'Sudah diingatkan H-5 via WA.',
        ]);
    }
}
