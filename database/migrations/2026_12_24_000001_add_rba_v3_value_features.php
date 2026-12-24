<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'referral_code')) {
                $table->string('referral_code', 24)->nullable()->unique()->after('no_hp');
            }
            if (!Schema::hasColumn('users', 'referred_by_user_id')) {
                $table->unsignedBigInteger('referred_by_user_id')->nullable()->index()->after('referral_code');
            }
            if (!Schema::hasColumn('users', 'referral_credit')) {
                $table->unsignedBigInteger('referral_credit')->default(0)->after('referred_by_user_id');
            }
        });

        Schema::table('enrollments', function (Blueprint $table) {
            if (!Schema::hasColumn('enrollments', 'paket_bulan')) {
                $table->unsignedTinyInteger('paket_bulan')->default(1)->after('periode_bulan');
            }
            if (!Schema::hasColumn('enrollments', 'promo_code')) {
                $table->string('promo_code', 40)->nullable()->after('paket_bulan');
            }
            if (!Schema::hasColumn('enrollments', 'diskon_disetujui')) {
                $table->unsignedBigInteger('diskon_disetujui')->default(0)->after('promo_code');
            }
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('class_sessions', 'materi_harian')) {
                $table->text('materi_harian')->nullable()->after('catatan_perubahan');
            }
            if (!Schema::hasColumn('class_sessions', 'tautan_materi')) {
                $table->string('tautan_materi', 255)->nullable()->after('materi_harian');
            }
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (!Schema::hasColumn('expenses', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('alasan_koreksi');
            }
            if (!Schema::hasColumn('expenses', 'cancel_reason')) {
                $table->text('cancel_reason')->nullable()->after('cancelled_at');
            }
            if (!Schema::hasColumn('expenses', 'cancelled_by')) {
                $table->unsignedBigInteger('cancelled_by')->nullable()->after('cancel_reason');
            }
        });

        if (!Schema::hasTable('tutors')) {
            Schema::create('tutors', function (Blueprint $table) {
                $table->id();
                $table->string('nama', 120);
                $table->string('spesialisasi', 120)->nullable();
                $table->string('no_hp', 30)->nullable();
                $table->unsignedBigInteger('tarif_default')->default(75000);
                $table->boolean('status_aktif')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('class_waitlists')) {
            Schema::create('class_waitlists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('study_class_id')->constrained('study_classes')->cascadeOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('catatan')->nullable();
                $table->string('status', 30)->default('menunggu');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('trial_requests')) {
            Schema::create('trial_requests', function (Blueprint $table) {
                $table->id();
                $table->string('nama_wali', 120);
                $table->string('no_wa', 30);
                $table->string('email', 160)->nullable();
                $table->string('nama_anak', 120);
                $table->string('jenjang', 20);
                $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
                $table->string('jadwal_pilihan', 120)->nullable();
                $table->text('catatan')->nullable();
                $table->string('status', 30)->default('menunggu');
                $table->text('catatan_pemilik')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('promo_codes')) {
            Schema::create('promo_codes', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 40)->unique();
                $table->string('nama', 120);
                $table->string('tipe', 20)->default('nominal');
                $table->unsignedBigInteger('nilai');
                $table->unsignedBigInteger('min_transaksi')->default(0);
                $table->unsignedInteger('kuota')->nullable();
                $table->unsignedInteger('terpakai')->default(0);
                $table->date('berlaku_hingga')->nullable();
                $table->boolean('status_aktif')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('progress_reports')) {
            Schema::create('progress_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('study_class_id')->nullable()->constrained('study_classes')->nullOnDelete();
                $table->string('periode_bulan', 7);
                $table->unsignedTinyInteger('nilai_rata')->nullable();
                $table->string('pemahaman', 40)->default('Baik');
                $table->text('catatan_tentor');
                $table->text('rekomendasi_rumah')->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('class_materials')) {
            Schema::create('class_materials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('study_class_id')->constrained('study_classes')->cascadeOnDelete();
                $table->string('judul', 160);
                $table->text('deskripsi')->nullable();
                $table->string('file_path', 255)->nullable();
                $table->string('tautan_url', 255)->nullable();
                $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('announcements')) {
            Schema::create('announcements', function (Blueprint $table) {
                $table->id();
                $table->string('judul', 160);
                $table->text('isi');
                $table->string('target', 20)->default('wali');
                $table->boolean('is_pinned')->default(false);
                $table->timestamp('published_at')->nullable();
                $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('testimonials')) {
            Schema::create('testimonials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
                $table->unsignedTinyInteger('rating')->default(5);
                $table->text('isi');
                $table->boolean('is_published')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('certificates')) {
            Schema::create('certificates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
                $table->string('nomor_sertifikat', 60)->unique();
                $table->string('judul_pencapaian', 160);
                $table->string('periode_label', 60);
                $table->date('tanggal_terbit');
                $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('testimonials');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('class_materials');
        Schema::dropIfExists('progress_reports');
        Schema::dropIfExists('promo_codes');
        Schema::dropIfExists('trial_requests');
        Schema::dropIfExists('class_waitlists');
        Schema::dropIfExists('tutors');

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'cancel_reason', 'cancelled_by']);
        });
        Schema::table('class_sessions', function (Blueprint $table) {
            $table->dropColumn(['materi_harian', 'tautan_materi']);
        });
        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn(['paket_bulan', 'promo_code', 'diskon_disetujui']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['referral_code', 'referred_by_user_id', 'referral_credit']);
        });
    }
};
