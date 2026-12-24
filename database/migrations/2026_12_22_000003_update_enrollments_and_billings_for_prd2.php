<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table) {
            $table->string('status', 40)->default('menunggu_persetujuan')->change();
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->unsignedBigInteger('initial_study_class_id')->nullable()->after('study_class_id')->index();
            $table->unsignedBigInteger('offered_study_class_id')->nullable()->after('initial_study_class_id')->index();
            $table->unsignedBigInteger('offered_tarif')->nullable()->after('offered_study_class_id');
            $table->text('offered_note')->nullable()->after('offered_tarif');
            $table->string('jalur_pendaftaran', 30)->default('mandiri')->after('tanggal_daftar');
            $table->unsignedBigInteger('diusulkan_oleh')->nullable()->after('jalur_pendaftaran');
            $table->string('periode_bulan', 7)->nullable()->after('diusulkan_oleh');
            $table->unsignedBigInteger('tarif_disetujui')->nullable()->after('periode_bulan');
            $table->boolean('pilih_modul')->default(false)->after('tarif_disetujui');
            $table->unsignedBigInteger('biaya_modul_disetujui')->default(0)->after('pilih_modul');
            $table->text('alasan_keputusan')->nullable()->after('catatan_wali');
            $table->unsignedBigInteger('decided_by')->nullable()->after('alasan_keputusan');
            $table->timestamp('decided_at')->nullable()->after('decided_by');
            $table->timestamp('reserved_until')->nullable()->after('decided_at');
            $table->timestamp('approval_popup_dismissed_at')->nullable()->after('reserved_until');
            $table->timestamp('first_paid_at')->nullable()->after('approval_popup_dismissed_at');
            $table->date('berhenti_at')->nullable()->after('first_paid_at');
            $table->text('alasan_berhenti')->nullable()->after('berhenti_at');
        });

        DB::table('enrollments')->where('status', 'menunggu_kelas')->update(['status' => 'menunggu_persetujuan']);
        DB::table('enrollments')->where('status', 'batal')->update(['status' => 'dibatalkan']);
        DB::table('enrollments')->whereNull('initial_study_class_id')->whereNotNull('study_class_id')
            ->update(['initial_study_class_id' => DB::raw('study_class_id')]);

        try {
            Schema::table('billings', function (Blueprint $table) {
                $table->dropUnique('unique_billing_per_month');
            });
        } catch (\Throwable) {
            // Index may already be removed in rebuilt schemas.
        }

        Schema::table('billings', function (Blueprint $table) {
            $table->string('status', 20)->default('belum_lunas')->change();
        });

        Schema::table('billings', function (Blueprint $table) {
            $table->string('jenis_tagihan', 30)->default('spp_bulanan')->after('periode_bulan');
            $table->date('jatuh_tempo')->nullable()->after('tanggal_terbit');
            $table->string('payment_process_status', 40)->default('belum_bayar')->after('status');
            $table->string('payment_method', 30)->nullable()->after('payment_process_status');
            $table->string('receipt_number', 40)->nullable()->unique()->after('payment_method');
            $table->timestamp('paid_at')->nullable()->after('tanggal_bayar');
            $table->string('bank_mutation_ref', 120)->nullable()->after('bukti_transfer');
            $table->text('rejection_reason')->nullable()->after('bank_mutation_ref');
            $table->timestamp('cancelled_at')->nullable()->after('catatan');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
            $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancel_reason');
            $table->timestamp('spp_reminder_h5_sent_at')->nullable()->after('cancelled_by');
            $table->date('spp_popup_dismissed_on')->nullable()->after('spp_reminder_h5_sent_at');
        });

        // Normalize legacy statuses so payment status is strictly lunas or belum_lunas.
        DB::table('billings')->where('status', 'lunas')->update([
            'payment_process_status' => 'terverifikasi',
        ]);
        DB::table('billings')->where('status', 'menunggu_verifikasi')->update([
            'status' => 'belum_lunas',
            'payment_process_status' => 'bukti_sedang_diperiksa',
            'payment_method' => 'transfer_bank',
        ]);
        DB::table('billings')->where('status', 'ditolak')->update([
            'status' => 'belum_lunas',
            'payment_process_status' => 'bukti_ditolak',
        ]);
        DB::table('billings')->where('status', 'menunggak')->update([
            'status' => 'belum_lunas',
            'payment_process_status' => 'belum_bayar',
        ]);
        DB::table('billings')->where('status', 'batal')->update([
            'status' => 'belum_lunas',
            'cancelled_at' => now(),
            'cancel_reason' => 'Dibatalkan',
        ]);
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            $table->dropColumn([
                'jenis_tagihan',
                'jatuh_tempo',
                'payment_process_status',
                'payment_method',
                'receipt_number',
                'paid_at',
                'bank_mutation_ref',
                'rejection_reason',
                'cancelled_at',
                'cancel_reason',
                'cancelled_by',
                'spp_reminder_h5_sent_at',
                'spp_popup_dismissed_on',
            ]);
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn([
                'initial_study_class_id',
                'offered_study_class_id',
                'offered_tarif',
                'offered_note',
                'jalur_pendaftaran',
                'diusulkan_oleh',
                'periode_bulan',
                'tarif_disetujui',
                'pilih_modul',
                'biaya_modul_disetujui',
                'alasan_keputusan',
                'decided_by',
                'decided_at',
                'reserved_until',
                'approval_popup_dismissed_at',
                'first_paid_at',
                'berhenti_at',
                'alasan_berhenti',
            ]);
        });
    }
};
