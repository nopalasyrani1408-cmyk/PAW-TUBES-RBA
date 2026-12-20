<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('kode_pendaftaran', 30)->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->foreignId('study_class_id')->nullable()->constrained('study_classes')->nullOnDelete();
            $table->date('tanggal_daftar');
            $table->enum('status', ['menunggu_kelas', 'aktif', 'selesai', 'batal'])->default('menunggu_kelas');
            $table->text('catatan_wali')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
