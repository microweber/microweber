<?php

namespace Modules\SiteStats\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One cached geolocation record per IP, resolved on demand from the Microweber
 * ipinfo API (see {@see \Modules\SiteStats\Support\IpInfoResolver}). Plain
 * Eloquent (not the stats {@see Base} model) so it keeps normal created_at /
 * updated_at timestamps, which the resolver uses for the failure cooldown.
 */
class IpInfo extends Model
{
    protected $table = 'stats_ip_info';

    protected $fillable = [
        'ip',
        'country_name',
        'country_code',
        'region_code',
        'region_name',
        'city',
        'zip_code',
        'latitude',
        'longitude',
        'time_zone',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'resolved_at' => 'datetime',
    ];

    public function isResolved(): bool
    {
        return $this->status === 'ok';
    }
}
