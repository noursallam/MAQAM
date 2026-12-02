<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ShippingAddress extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id', 'address_line1', 'address_line2', 'city', 'governorate',
        'country', 'postal_code', 'phone', 'recipient_name', 'is_default',
    ];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
    /** Egyptian mobiles are stored as 01XXXXXXXXX whatever way they were typed. */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => Phone::normalizeOrKeep($value));
    }


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
