<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nis', 20)->unique();
            $table->string('nama_siswa');
            $table->enum('jenjang', ['Bimba', 'SD', 'SMP', 'SMA']);
            $table->string('asal_sekolah')->nullable();
            $table->string('nama_ortu');
            $table->string('no_wa_ortu', 20);
            $table->enum('tanggal_gajian_ortu', ['25', '28', '1', '5'])->default('1');
            $table->text('alamat')->nullable();
            $table->boolean('status_aktif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
