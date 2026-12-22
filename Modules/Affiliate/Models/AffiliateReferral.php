<?php

namespace Modules\Affiliate\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MicroweberPackages\User\Models\User;

/**
 * One row = one registration attributed to an affiliate (the referrer).
 *
 * `affiliate_user_id` is the referrer; `referred_user_id` is the new user who
 * signed up through their `?affiliate=<id>` link. `converted_at` is stamped
 * when/if that referred user becomes a paying subscriber.
 */
class AffiliateReferral extends Model
{
    protected $table = 'affiliate_referrals';

    protected $fillable = [
        'affiliate_user_id',
        'referred_user_id',
        'landing_url',
        'source',
        'converted_at',
    ];

    protected $casts = [
        'converted_at' => 'datetime',
    ];

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'affiliate_user_id');
    }

    public function referredUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_user_id');
    }

    public function getReferredUserMaskedEmailAttribute(): string
    {
        return static::maskEmail(optional($this->referredUser)->email);
    }

    /**
     * Partially hide an email for display (keeps a few chars either side of @).
     */
    public static function maskEmail(?string $email): string
    {
        if (empty($email) || ! str_contains($email, '@')) {
            return '—';
        }

        [$name, $domain] = explode('@', $email, 2);
        $len = strlen($name);
        $keep = $len > 6 ? 2 : 1;

        if ($len <= ($keep * 2)) {
            return str_repeat('*', max($len, 1)) . '@' . $domain;
        }

        $first = substr($name, 0, $keep);
        $last = substr($name, -$keep);

        return $first . str_repeat('*', $len - ($keep * 2)) . $last . '@' . $domain;
    }
}
