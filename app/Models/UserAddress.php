<?php

namespace App\Models;

use App\Policies\UserAddressPolicy;
use Database\Factories\UserAddressFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $user_id
 * @property string $label
 * @property string $recipient_name
 * @property string $phone
 * @property string $province_name
 * @property string $city_name
 * @property string $district_name
 * @property string $postal_code
 * @property string $full_address
 * @property string|null $courier_notes
 * @property float $latitude
 * @property float $longitude
 * @property bool $is_default
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'label',
    'recipient_name',
    'phone',
    'province_name',
    'city_name',
    'district_name',
    'postal_code',
    'full_address',
    'courier_notes',
    'latitude',
    'longitude',
    'is_default',
])]
#[UsePolicy(UserAddressPolicy::class)]
class UserAddress extends Model
{
    /** @use HasFactory<UserAddressFactory> */
    use HasFactory;

    protected static function newFactory(): UserAddressFactory
    {
        return UserAddressFactory::new();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
