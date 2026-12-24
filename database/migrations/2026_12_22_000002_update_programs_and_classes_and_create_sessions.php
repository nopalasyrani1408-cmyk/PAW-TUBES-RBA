<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->unsignedBigInteger('tarif_min')->nullable()->after('tarif');
            $table->unsignedBigInteger('tarif_max')->nullable()->after('tarif_min');
            $table->unsignedInteger('jumlah_pertemuan')->default(8)->after('satuan_tarif');
            $table->unsignedBigInteger('biaya_modul_opsional')->default(0)->after('jumlah_pertemuan');
            $table->boolean('butuh_penawaran')->default(false)->after('biaya_modul_opsional');
            $table->boolean('butuh_alamat')->default(false)->after('butuh_penawaran');
            $table->text('aturan_ganti_hari')->nullable()->after('deskripsi');
        });

        Schema::table('study_classes', function (Blueprint $table) {
            $table->string('jenjang', 20)->default('SMP')->after('nama_kelas');
            $table->string('periode_bulan', 7)->nullable()->after('jenjang');
            $table->string('moda', 30)->default('tatap_muka')->after('periode_bulan');
            $table->string('ruang', 80)->nullable()->after('moda');
            $table->string('jam_mulai', 5)->default('16:30')->after('jadwal_sesi');
            $table->string('jam_selesai', 5)->default('18:00')->after('jam_mulai');
            $table->string('status_terbit', 20)->default('dibuka')->after('sisa_kuota');
            $table->string('tautan_kelas', 255)->nullable()->after('status_terbit');
        });

        Schema::create('class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('study_class_id')->constrained('study_classes')->cascadeOnDelete();
            $table->date('tanggal');
            $table->string('jam_mulai', 5);
            $table->string('jam_selesai', 5);
            $table->string('mata_pelajaran', 120)->default('Materi Terpadu');
            $table->string('nama_tentor', 120);
            $table->string('ruang_atau_moda', 100)->default('Ruang RBA');
            $table->string('status', 30)->default('terjadwal');
            $table->string('tentor_bertugas', 120)->nullable();
            $table->boolean('sesi_dihitung')->default(true);
            $table->unsignedBigInteger('honor_tentor')->default(75000);
            $table->boolean('honor_dibayar')->default(false);
            $table->unsignedBigInteger('replaced_session_id')->nullable()->index();
            $table->text('catatan_perubahan')->nullable();
            $table->timestamps();
        });

        Schema::create('session_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('jenis', 40);
            $table->text('alasan');
            $table->date('tanggal_usulan')->nullable();
            $table->string('jam_mulai_usulan', 5)->nullable();
            $table->string('jam_selesai_usulan', 5)->nullable();
            $table->boolean('tentor_sudah_tiba')->default(false);
            $table->string('status', 30)->default('menunggu');
            $table->text('catatan_pemilik')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('session_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('status_kehadiran', 20)->default('hadir');
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique(['class_session_id', 'student_id'], 'unique_session_student_attendance');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_attendances');
        Schema::dropIfExists('session_requests');
        Schema::dropIfExists('class_sessions');

        Schema::table('study_classes', function (Blueprint $table) {
            $table->dropColumn([
                'jenjang',
                'periode_bulan',
                'moda',
                'ruang',
                'jam_mulai',
                'jam_selesai',
                'status_terbit',
                'tautan_kelas',
            ]);
        });

        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn([
                'tarif_min',
                'tarif_max',
                'jumlah_pertemuan',
                'biaya_modul_opsional',
                'butuh_penawaran',
                'butuh_alamat',
                'aturan_ganti_hari',
            ]);
        });
    }
};
