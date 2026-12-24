<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('activation_token', 100)->nullable()->index()->after('email_verified_at');
            $table->timestamp('activation_expires_at')->nullable()->after('activation_token');
            $table->string('terms_version', 20)->nullable()->after('no_hp');
            $table->timestamp('terms_accepted_at')->nullable()->after('terms_version');
            $table->boolean('is_invited')->default(false)->after('terms_accepted_at');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->date('tanggal_lahir')->nullable()->after('nama_siswa');
            $table->date('berhenti_at')->nullable()->after('status_aktif');
            $table->text('alasan_berhenti')->nullable()->after('berhenti_at');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['tanggal_lahir', 'berhenti_at', 'alasan_berhenti']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'activation_token',
                'activation_expires_at',
                'terms_version',
                'terms_accepted_at',
                'is_invited',
            ]);
        });
    }
};
