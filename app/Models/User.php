<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Support\Phone;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'phone_number',
        'email',
        'password',
        'full_name',
        'role',
        'is_active',
        'phone_verified_at',
        'last_login_at',
        'device_token',
        'preferred_language',
        'face_id_enabled',
        'face_id_token',
        'otp_code',
        'otp_expires_at',
        'governorate',
        'area',
        'bound_merchant_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'otp_code',
        'face_id_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'face_id_enabled' => 'boolean',
            'phone_verified_at' => 'datetime',
            'password_set_at' => 'datetime',
            'last_login_at' => 'datetime',
            'otp_expires_at' => 'datetime',
            'permissions_reported_at' => 'datetime',
        ];
    }
    /** Egyptian mobiles are stored as 01XXXXXXXXX whatever way they were typed. */
    protected function phoneNumber(): Attribute
    {
        return Attribute::set(fn (?string $value) => Phone::normalizeOrKeep($value));
    }


    public function getNameAttribute(): string
    {
        return $this->full_name;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' && $this->admin !== null;
    }

    public function customer(): HasOne
    {
        return $this->hasOne(Customer::class);
    }

    public function merchant(): HasOne
    {
        return $this->hasOne(Merchant::class);
    }

    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(UserLocation::class);
    }

    public function latestLocation(): BelongsTo
    {
        return $this->belongsTo(UserLocation::class, 'latest_location_id');
    }

    public function admin(): HasOne
    {
        return $this->hasOne(Admin::class);
    }

    public function boundMerchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class, 'bound_merchant_id');
    }
}
