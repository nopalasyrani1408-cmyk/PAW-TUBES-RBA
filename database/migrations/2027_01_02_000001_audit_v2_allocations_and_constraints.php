<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Safely drop legacy unique_billing_per_month after ensuring billings.student_id has its own FK backing index (MySQL Error 1553).
        if (Schema::hasTable('billings')) {
            if (!Schema::hasIndex('billings', 'billings_student_id_index')) {
                Schema::table('billings', function (Blueprint $table) {
                    $table->index('student_id', 'billings_student_id_index');
                });
            }

            if (Schema::hasIndex('billings', 'unique_billing_per_month')) {
                Schema::table('billings', function (Blueprint $table) {
                    $table->dropUnique('unique_billing_per_month');
                });
            }
        }

        if (!Schema::hasTable('billing_sequences')) {
            Schema::create('billing_sequences', function (Blueprint $table) {
                $table->string('sequence_key', 60)->primary();
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('billing_allocations')) {
            Schema::create('billing_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('program_id')->constrained('programs')->cascadeOnDelete();
                $table->foreignId('enrollment_id')->nullable()->constrained('enrollments')->nullOnDelete();
                $table->foreignId('billing_id')->constrained('billings')->cascadeOnDelete();
                $table->string('periode_bulan', 7);
                $table->string('status', 24)->default('reserved');
                $table->string('active_key', 80)->nullable()->unique();
                $table->timestamps();

                $table->index(['student_id', 'program_id', 'periode_bulan'], 'idx_alloc_student_program_period');
            });
        }

        Schema::table('enrollments', function (Blueprint $table) {
            if (!Schema::hasColumn('enrollments', 'referral_credit_used')) {
                $table->unsignedBigInteger('referral_credit_used')->default(0)->after('diskon_disetujui');
            }
            if (!Schema::hasColumn('enrollments', 'promo_code_id')) {
                $table->unsignedBigInteger('promo_code_id')->nullable()->index()->after('promo_code');
            }
            if (!Schema::hasColumn('enrollments', 'promo_released_at')) {
                $table->timestamp('promo_released_at')->nullable()->after('referral_credit_used');
            }
            if (!Schema::hasColumn('enrollments', 'offer_version')) {
                $table->unsignedInteger('offer_version')->default(1)->after('offered_note');
            }
            if (!Schema::hasColumn('enrollments', 'offer_accepted_version')) {
                $table->unsignedInteger('offer_accepted_version')->nullable()->after('offer_version');
            }
            if (!Schema::hasColumn('enrollments', 'offered_periode_bulan')) {
                $table->string('offered_periode_bulan', 7)->nullable()->after('offered_tarif');
            }
            if (!Schema::hasColumn('enrollments', 'jumlah_kunjungan')) {
                $table->unsignedSmallInteger('jumlah_kunjungan')->nullable()->after('paket_bulan');
            }
            if (!Schema::hasColumn('enrollments', 'diskon_paket')) {
                $table->unsignedBigInteger('diskon_paket')->default(0)->after('diskon_disetujui');
            }
            if (!Schema::hasColumn('enrollments', 'diskon_saudara')) {
                $table->unsignedBigInteger('diskon_saudara')->default(0)->after('diskon_paket');
            }
            if (!Schema::hasColumn('enrollments', 'diskon_promo')) {
                $table->unsignedBigInteger('diskon_promo')->default(0)->after('diskon_saudara');
            }
        });

        Schema::table('class_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('class_sessions', 'honor_expense_id')) {
                $table->unsignedBigInteger('honor_expense_id')->nullable()->index()->after('honor_dibayar');
            }
            if (!Schema::hasColumn('class_sessions', 'honor_terutang')) {
                $table->boolean('honor_terutang')->default(false)->after('honor_dibayar');
            }
        });

        Schema::table('expenses', function (Blueprint $table) {
            if (!Schema::hasColumn('expenses', 'class_session_id')) {
                $table->unsignedBigInteger('class_session_id')->nullable()->index()->after('payment_attempt_id');
            }
            if (!Schema::hasColumn('expenses', 'is_estimated_fee')) {
                $table->boolean('is_estimated_fee')->default(false)->after('class_session_id');
            }
        });

        Schema::table('billings', function (Blueprint $table) {
            if (!Schema::hasColumn('billings', 'locked_version')) {
                $table->unsignedInteger('locked_version')->default(1)->after('payment_process_status');
            }
        });

        Schema::table('payment_attempts', function (Blueprint $table) {
            if (!Schema::hasColumn('payment_attempts', 'failure_reason')) {
                $table->text('failure_reason')->nullable()->after('rejection_reason');
            }
        });

        // Non-destructive backfill of billing_allocations for existing non-cancelled billings.
        // Never deletes or mutates existing billings; duplicates are quarantined as conflict_review.
        $billings = DB::table('billings')
            ->whereNull('cancelled_at')
            ->orderBy('id')
            ->get();

        $enrollmentPaket = DB::table('enrollments')
            ->pluck('paket_bulan', 'id');

        $seenActiveKeys = DB::table('billing_allocations')
            ->whereNotNull('active_key')
            ->pluck('active_key')
            ->flip()
            ->all();

        $now = now();

        foreach ($billings as $bill) {
            if (!$bill->student_id || !$bill->program_id || !$bill->periode_bulan) {
                continue;
            }
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $bill->periode_bulan)) {
                continue;
            }

            $monthsCount = 1;
            if ($bill->jenis_tagihan === 'pendaftaran_awal' && $bill->enrollment_id) {
                $rawPaket = (int) ($enrollmentPaket[$bill->enrollment_id] ?? 1);
                if (in_array($rawPaket, [1, 3, 6], true)) {
                    $monthsCount = $rawPaket;
                }
            }

            [$year, $month] = array_map('intval', explode('-', (string) $bill->periode_bulan));
            for ($i = 0; $i < $monthsCount; $i++) {
                $totalMonths = ($year * 12) + ($month - 1) + $i;
                $ym = sprintf('%04d-%02d', intdiv($totalMonths, 12), ($totalMonths % 12) + 1);

                $existsForBill = DB::table('billing_allocations')
                    ->where('billing_id', $bill->id)
                    ->where('periode_bulan', $ym)
                    ->exists();
                if ($existsForBill) {
                    continue;
                }

                $activeKey = "{$bill->student_id}:{$bill->program_id}:{$ym}";
                $isPaid = $bill->status === 'lunas';

                if (isset($seenActiveKeys[$activeKey])) {
                    DB::table('billing_allocations')->insert([
                        'student_id' => $bill->student_id,
                        'program_id' => $bill->program_id,
                        'enrollment_id' => $bill->enrollment_id,
                        'billing_id' => $bill->id,
                        'periode_bulan' => $ym,
                        'status' => 'conflict_review',
                        'active_key' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $seenActiveKeys[$activeKey] = true;
                    DB::table('billing_allocations')->insert([
                        'student_id' => $bill->student_id,
                        'program_id' => $bill->program_id,
                        'enrollment_id' => $bill->enrollment_id,
                        'billing_id' => $bill->id,
                        'periode_bulan' => $ym,
                        'status' => $isPaid ? 'paid' : 'reserved',
                        'active_key' => $activeKey,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payment_attempts') && Schema::hasColumn('payment_attempts', 'failure_reason')) {
            Schema::table('payment_attempts', function (Blueprint $table) {
                $table->dropColumn('failure_reason');
            });
        }

        if (Schema::hasTable('billings') && Schema::hasColumn('billings', 'locked_version')) {
            Schema::table('billings', function (Blueprint $table) {
                $table->dropColumn('locked_version');
            });
        }

        if (Schema::hasTable('expenses')) {
            Schema::table('expenses', function (Blueprint $table) {
                if (Schema::hasColumn('expenses', 'class_session_id') && Schema::hasIndex('expenses', 'expenses_class_session_id_index')) {
                    $table->dropIndex('expenses_class_session_id_index');
                }
                $cols = array_values(array_filter(['class_session_id', 'is_estimated_fee'], fn ($c) => Schema::hasColumn('expenses', $c)));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('class_sessions')) {
            Schema::table('class_sessions', function (Blueprint $table) {
                if (Schema::hasColumn('class_sessions', 'honor_expense_id') && Schema::hasIndex('class_sessions', 'class_sessions_honor_expense_id_index')) {
                    $table->dropIndex('class_sessions_honor_expense_id_index');
                }
                $cols = array_values(array_filter(['honor_expense_id', 'honor_terutang'], fn ($c) => Schema::hasColumn('class_sessions', $c)));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('enrollments')) {
            Schema::table('enrollments', function (Blueprint $table) {
                if (Schema::hasColumn('enrollments', 'promo_code_id') && Schema::hasIndex('enrollments', 'enrollments_promo_code_id_index')) {
                    $table->dropIndex('enrollments_promo_code_id_index');
                }
                $cols = array_values(array_filter([
                    'referral_credit_used',
                    'promo_code_id',
                    'promo_released_at',
                    'offer_version',
                    'offer_accepted_version',
                    'offered_periode_bulan',
                    'jumlah_kunjungan',
                    'diskon_paket',
                    'diskon_saudara',
                    'diskon_promo',
                ], fn ($c) => Schema::hasColumn('enrollments', $c)));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        Schema::dropIfExists('billing_allocations');
        Schema::dropIfExists('billing_sequences');

        if (Schema::hasTable('billings') && Schema::hasIndex('billings', 'billings_student_id_index')) {
            try {
                Schema::table('billings', function (Blueprint $table) {
                    $table->dropIndex('billings_student_id_index');
                });
            } catch (\Throwable) {
                // Keep index if required by an active MySQL foreign key constraint.
            }
        }
    }
};
