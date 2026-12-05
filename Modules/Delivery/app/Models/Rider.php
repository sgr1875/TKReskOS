<?php

namespace Modules\Delivery\Models;

use Modules\Support\Eloquent\Model;

class Rider extends Model
{
    public const DOCUMENTS_PENDING = 'documents_pending';

    public const PENDING_REVIEW = 'pending_review';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const GENDERS = ['male', 'female', 'other'];

    /** Silver Rider Partner is the default; Golden Rider Partners get first offer on new orders. */
    public const TIER_SILVER = 'silver';

    public const TIER_GOLDEN = 'golden';

    public const TIERS = [self::TIER_SILVER, self::TIER_GOLDEN];

    /** Deliveries completed by this driver. Counted as rides in the admin list. */
    public function deliveries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Delivery::class, 'rider_id');
    }

    protected $table = 'delivery_riders';

    protected $guarded = [];

    protected $hidden = [
        'pin_hash',
        'api_token_hash',
        'fcm_token',
        'aadhaar_number',
        'pan_number',
        'license_number',
        'aadhaar_image_path',
        'pan_image_path',
        'license_image_path',
    ];

    protected $appends = ['kyc'];

    protected $casts = [
        'is_active' => 'boolean',
        'is_online' => 'boolean',
        'tier_manual' => 'boolean',
        'tier_changed_at' => 'datetime',
        'on_duty_since' => 'datetime',
        'api_token_expires_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'aadhaar_number' => 'encrypted',
        'pan_number' => 'encrypted',
        'license_number' => 'encrypted',
    ];

    /** Identity numbers are shown masked; the images are only served through the admin document route. */
    public function getKycAttribute(): array
    {
        // Partial loads (for example a rider loaded with only id, name, phone) do not carry the KYC columns.
        if (! array_key_exists('aadhaar_number', $this->attributes)) {
            return [];
        }

        return [
            'aadhaar' => self::mask($this->aadhaar_number),
            'pan' => self::mask($this->pan_number),
            'license' => self::mask($this->license_number),
            'has_aadhaar_image' => $this->aadhaar_image_path !== null,
            'has_pan_image' => $this->pan_image_path !== null,
            'has_license_image' => $this->license_image_path !== null,
        ];
    }

    public function isApproved(): bool
    {
        return $this->onboarding_status === self::APPROVED;
    }

    private static function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return str_repeat('X', max(0, strlen($value) - 4)).substr($value, -4);
    }
}
