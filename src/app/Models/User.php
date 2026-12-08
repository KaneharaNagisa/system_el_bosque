<?php

namespace App\Models;

use App\Support\NicknameNormalizer;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'last_name',
        'first_name',
        'last_name_kana',
        'first_name_kana',
        'nickname',
        'email',
        'password',
        'phone',
        'address',
        'prefecture',
        'city',
        'line_id',
        'birth_date',
        'has_pet',
        'pet_breed',
        'pet_breed2',
        'family_type',
        'family_birth_years',
        'concerns',
        'how_found',
        'expectations',
        'status',
        'last_login_at',
        'lodging_usage_count',
        'day_use_usage_count',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'nickname_key',
    ];

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if (! $user->isDirty('nickname')) {
                return;
            }

            $nickname = NicknameNormalizer::normalizeInput($user->nickname);
            $user->nickname = $nickname;
            $user->nickname_key = is_string($nickname)
                ? NicknameNormalizer::forComparison($nickname)
                : null;
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'birth_date'        => 'date',
            'family_birth_years' => 'array',
            'password'          => 'hashed',
        ];
    }

    public function reservations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function dayUseReservations(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DayUseReservation::class);
    }
}
