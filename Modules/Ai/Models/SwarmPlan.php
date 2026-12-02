<?php

declare(strict_types=1);

namespace Modules\Ai\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A swarm build plan, kept in the database for the lifetime of a build.
 *
 * Stored durably (not in the cache) because page creation during the build
 * triggers content-save cache invalidation, which would evict a cached plan and
 * break the concurrent lane/nav requests that read it back by plan_id.
 */
class SwarmPlan extends Model
{
    protected $table = 'ai_swarm_plans';

    protected $fillable = [
        'plan_id',
        'payload',
        'expires_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'expires_at' => 'datetime',
    ];

    /**
     * Persist (or replace) a plan by its id. Also prunes expired rows so the
     * table does not grow unbounded across builds.
     *
     * @param array<string, mixed> $payload
     */
    public static function store(string $planId, array $payload, int $ttlMinutes = 30): self
    {
        try {
            static::where('expires_at', '<', now())->whereNotNull('expires_at')->delete();
        } catch (\Throwable $e) {
            // Pruning is best-effort; never block a build on it.
        }

        return static::updateOrCreate(
            ['plan_id' => $planId],
            ['payload' => $payload, 'expires_at' => now()->addMinutes($ttlMinutes)]
        );
    }

    /**
     * Fetch a non-expired plan payload by id, or null.
     *
     * @return array<string, mixed>|null
     */
    public static function fetch(string $planId): ?array
    {
        if ($planId === '') {
            return null;
        }

        $row = static::where('plan_id', $planId)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->first();

        return $row ? (array) $row->payload : null;
    }
}
