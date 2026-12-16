<?php

namespace Modules\SiteStats\Support;

use Illuminate\Support\Facades\Http;
use Modules\SiteStats\Models\IpInfo;

/**
 * Resolves an IP to full geolocation info (city / region / zip / lat-lng /
 * timezone) via the Microweber ipinfo API and caches it in the local
 * `stats_ip_info` table.
 *
 * Design: this runs ON DEMAND (when an admin opens the Site Statistics page /
 * views the visitors list), NEVER on the visit-collection hot path — so an
 * outbound HTTP call can never slow down normal stats tracking. Each IP is
 * fetched at most once (then served from the local table); private/reserved
 * IPs are marked and never queried; transient failures are re-tried only after
 * a cooldown.
 */
class IpInfoResolver
{
    /** Default endpoint; overridable via config('site_stats.ipinfo_endpoint') or env. */
    public const DEFAULT_ENDPOINT = 'https://ipinfo.microweberapi.com/';

    /** Re-try a previously failed lookup only after this many hours. */
    protected const FAILED_RETRY_HOURS = 6;

    protected string $endpoint;

    protected int $timeout;

    public function __construct(?string $endpoint = null, int $timeout = 4)
    {
        $this->endpoint = $endpoint
            ?: (string) config('site_stats.ipinfo_endpoint', env('MW_SITESTATS_IPINFO_ENDPOINT', self::DEFAULT_ENDPOINT));
        $this->timeout = $timeout;
    }

    /**
     * Resolve a single IP. Returns the cached/created IpInfo row, or null for an
     * empty/invalid IP. Serves from the local table when already resolved
     * (unless $force), so repeated calls are free.
     */
    public function resolve(string $ip, bool $force = false): ?IpInfo
    {
        $ip = trim($ip);
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        // LAN / reserved IPs can't be geolocated — mark once, never call the API.
        if ($this->isPrivate($ip)) {
            return $this->store($ip, ['status' => 'private'], null);
        }

        $existing = IpInfo::where('ip', $ip)->first();
        if ($existing !== null && ! $force) {
            if (in_array($existing->status, ['ok', 'private'], true)) {
                return $existing;
            }
            // A prior failure is kept until the cooldown elapses, so a dead API
            // (or a genuinely un-resolvable IP) isn't hammered on every page open.
            if ($existing->status === 'failed'
                && $existing->updated_at
                && $existing->updated_at->gt(now()->subHours(self::FAILED_RETRY_HOURS))) {
                return $existing;
            }
        }

        return $this->fetchAndStore($ip);
    }

    /**
     * Resolve many IPs, skipping ones already cached as ok/private, bounded by
     * $limit outbound calls so one page open can never fan out unboundedly.
     * Returns the number of IPs actually fetched from the API.
     */
    public function resolveMany(array $ips, int $limit = 25): int
    {
        $fetched = 0;
        $seen = [];

        foreach ($ips as $ip) {
            $ip = trim((string) $ip);
            if ($ip === '' || isset($seen[$ip])) {
                continue;
            }
            $seen[$ip] = true;

            if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                continue;
            }

            // Private IPs are cheap (no HTTP) — resolve them without counting.
            if ($this->isPrivate($ip)) {
                $this->resolve($ip);
                continue;
            }

            $existing = IpInfo::where('ip', $ip)->first();
            if ($existing !== null && in_array($existing->status, ['ok', 'private'], true)) {
                continue; // already resolved — no call needed
            }

            if ($fetched >= $limit) {
                break; // stay within the per-open budget; the rest resolve next open
            }

            $this->resolve($ip);
            $fetched++;
        }

        return $fetched;
    }

    protected function fetchAndStore(string $ip): IpInfo
    {
        try {
            $resp = Http::timeout($this->timeout)
                ->acceptJson()
                ->get($this->endpoint, ['ip' => $ip]);
        } catch (\Throwable $e) {
            return $this->store($ip, ['status' => 'failed'], null);
        }

        if (! $resp->successful()) {
            return $this->store($ip, ['status' => 'failed'], null);
        }

        $d = (array) $resp->json();
        if ($d === [] || empty($d['countryCode'])) {
            return $this->store($ip, ['status' => 'failed'], null);
        }

        return $this->store($ip, [
            'status' => 'ok',
            'country_name' => $d['countryName'] ?? null,
            'country_code' => $d['countryCode'] ?? null,
            'region_code' => $d['regionCode'] ?? null,
            'region_name' => $d['regionName'] ?? null,
            'city' => $d['city'] ?? null,
            'zip_code' => $d['zipCode'] ?? null,
            'latitude' => isset($d['latitude']) ? (float) $d['latitude'] : null,
            // NOTE: the API field is misspelled "longtitude"; accept both.
            'longitude' => isset($d['longtitude'])
                ? (float) $d['longtitude']
                : (isset($d['longitude']) ? (float) $d['longitude'] : null),
            'time_zone' => $d['timeZone'] ?? null,
        ], now());
    }

    protected function store(string $ip, array $attrs, $resolvedAt): IpInfo
    {
        $attrs['resolved_at'] = $resolvedAt;

        return IpInfo::updateOrCreate(['ip' => $ip], $attrs);
    }

    /** True for private/reserved ranges (LAN, loopback, link-local, …). */
    protected function isPrivate(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }
}
