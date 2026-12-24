<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'email_verified_at',
        'activation_token',
        'activation_expires_at',
        'password',
        'role',
        'no_hp',
        'referral_code',
        'referred_by_user_id',
        'referral_credit',
        'terms_version',
        'terms_accepted_at',
        'is_invited',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'activation_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'activation_expires_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'is_invited' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class, 'recipient_user_id');
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class);
    }

    public function waitlists(): HasMany
    {
        return $this->hasMany(ClassWaitlist::class);
    }

    public static function generateReferralCode(string $name): string
    {
        $clean = strtoupper((string) preg_replace('/[^a-zA-Z]/', '', $name));
        $base = substr($clean ?: 'WALI', 0, 5);
        $num = 1;
        do {
            $code = 'RBA-' . $base . $num;
            $num++;
        } while (self::where('referral_code', $code)->exists());

        return $code;
    }

    public function isPemilik(): bool
    {
        return $this->role === 'pemilik';
    }

    public function isWali(): bool
    {
        return $this->role === 'wali';
    }

    public function isActivated(): bool
    {
        return $this->email_verified_at !== null;
    }
}
