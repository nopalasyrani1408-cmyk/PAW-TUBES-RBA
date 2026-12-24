<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->constrained('billings')->cascadeOnDelete();
            $table->string('method', 30);
            $table->string('order_id', 80)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('status', 30)->default('pending');
            $table->text('qris_payload')->nullable();
            $table->text('qris_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('bank_account_label', 120)->nullable();
            $table->string('proof_path', 255)->nullable();
            $table->string('proof_original_name', 255)->nullable();
            $table->string('mutation_ref', 120)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('provider_fee')->default(0);
            $table->json('provider_payload')->nullable();
            $table->boolean('is_late_or_duplicate')->default(false);
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->date('tanggal_bayar');
            $table->string('kategori', 40);
            $table->unsignedBigInteger('nominal');
            $table->text('uraian');
            $table->string('nama_tentor', 120)->nullable();
            $table->unsignedInteger('jumlah_sesi')->nullable();
            $table->unsignedBigInteger('tarif_per_sesi')->nullable();
            $table->string('bukti_path', 255)->nullable();
            $table->foreignId('payment_attempt_id')->nullable()->constrained('payment_attempts')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('alasan_koreksi')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_id')->nullable()->constrained('billings')->nullOnDelete();
            $table->foreignId('payment_attempt_id')->nullable()->constrained('payment_attempts')->nullOnDelete();
            $table->date('tanggal_koreksi');
            $table->unsignedBigInteger('nominal');
            $table->text('alasan');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 60)->index();
            $table->string('dedupe_key', 160)->nullable()->index();
            $table->string('recipient_email', 255);
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 255);
            $table->text('body_summary');
            $table->string('action_url', 255)->nullable();
            $table->string('action_label', 80)->nullable();
            $table->string('status', 20)->default('sent');
            $table->text('error_message')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 80)->index();
            $table->string('object_type', 80);
            $table->unsignedBigInteger('object_id')->nullable();
            $table->text('reason')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamps();
        });

        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('cash_corrections');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('payment_attempts');
    }
};
