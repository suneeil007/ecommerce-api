<?php

namespace App\Modules\Checkout\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class GuestUser extends Model
{
    protected $fillable = [
        'uuid',
        'name',
        'email',
        'phone',
        'province_id',
        'province',
        'district_id',
        'district',
        'city',
        'address',
        'email_verified_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (GuestUser $guestUser) {
            if (empty($guestUser->uuid)) {
                $guestUser->uuid = (string) Str::uuid();
            }

            $guestUser->email = strtolower(trim($guestUser->email));
        });
    }

    public function checkouts(): HasMany
    {
        return $this->hasMany(Checkout::class);
    }
}
