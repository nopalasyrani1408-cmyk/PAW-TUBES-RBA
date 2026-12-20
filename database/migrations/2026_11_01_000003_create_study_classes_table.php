<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
            $table->string('nama_kelas');
            $table->string('nama_tentor');
            $table->enum('jadwal_sesi', [
                'Pagi (09.30-12.00)',
                'Sore Sesi 1 (16.30-18.00)',
                'Malam Sesi 2 (18.30-20.00)',
                'Fleksibel'
            ]);
            $table->string('hari', 100)->default('Senin & Kamis');
            $table->unsignedInteger('kuota_maks');
            $table->unsignedInteger('sisa_kuota');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_classes');
    }
};
