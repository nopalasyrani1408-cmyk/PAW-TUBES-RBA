<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billings', function (Blueprint $table) {
            $table->id();
            $table->string('kode_tagihan', 30)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('periode_bulan', 7);
            $table->date('tanggal_terbit');
            $table->date('tanggal_bayar')->nullable();
            $table->unsignedBigInteger('harga_program');
            $table->unsignedBigInteger('biaya_modul')->default(0);
            $table->unsignedBigInteger('diskon')->default(0);
            $table->unsignedBigInteger('total_bayar');
            $table->string('bukti_transfer')->nullable();
            $table->enum('status', [
                'belum_lunas',
                'menunggu_verifikasi',
                'lunas',
                'menunggak',
                'ditolak',
                'batal'
            ])->default('belum_lunas');
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'program_id', 'periode_bulan'], 'unique_billing_per_month');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billings');
    }
};
