<?php

namespace App\Providers;

use App\Models\Billing;
use App\Models\ClassWaitlist;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\TrialRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        Carbon::setLocale('id');

        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        View::composer('layouts.app', function ($view) {
            $badges = [
                'pendaftaran' => 0,
                'keuangan' => 0,
                'daftar' => 0,
                'tagihan' => 0,
            ];

            try {
                if (Auth::check()) {
                    $user = Auth::user();
                    if ($user->isPemilik()) {
                        $badges['pendaftaran'] = Enrollment::where('status', 'menunggu_persetujuan')->count()
                            + TrialRequest::where('status', 'menunggu')->count()
                            + ClassWaitlist::where('status', 'menunggu')->count();
                        $badges['keuangan'] = Billing::where('payment_process_status', 'bukti_sedang_diperiksa')
                            ->whereNull('cancelled_at')
                            ->count();
                    } elseif ($user->isWali()) {
                        $studentIds = Student::where('user_id', $user->id)->pluck('id');
                        if ($studentIds->isNotEmpty()) {
                            $badges['daftar'] = Enrollment::whereIn('student_id', $studentIds)
                                ->where('status', 'menunggu_respons_wali')
                                ->count();
                            $badges['tagihan'] = Billing::whereIn('student_id', $studentIds)
                                ->where('status', 'belum_lunas')
                                ->whereNull('cancelled_at')
                                ->count();
                        }
                    }
                }
            } catch (\Throwable) {
                // Ignore during early boot or unmigrated databases.
            }

            $view->with('navBadges', $badges);
        });
    }
}
