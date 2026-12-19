<?php

declare(strict_types=1);

namespace Tests\Feature\Multisite;

use Illuminate\Support\Facades\Cache;
use MicroweberPackages\Multisite\MultisiteManager;
use Tests\TestCase;

/**
 * Multisite + Redis cache isolation.
 *
 * The multisite package isolates each site's cache by a per-site key prefix
 * (`mw_<slug>_cache`, see MultisiteManager::cachePrefix() / applyIsolation()).
 * When two sites share ONE Redis backend, that prefix is the only thing keeping
 * site A from reading site B's cache. These tests pin that contract against a
 * real Redis connection, exactly the way CACHE_STORE=redis runs in production
 * and in the redis CI job.
 *
 * Skips automatically when no Redis server is reachable, so the suite stays
 * green on file/array-cache environments.
 */
class RedisCacheIsolationTest extends TestCase
{
    private const SITE_A = 'domain-a.com';
    private const SITE_B = 'domain-b.com';

    private MultisiteManager $manager;
    private array $touchedKeys = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessRedisReachable();

        // Force the redis store for this test regardless of the suite default.
        config(['cache.default' => 'redis']);
        $this->manager = new MultisiteManager([]);
    }

    protected function tearDown(): void
    {
        // Best-effort cleanup of anything we wrote under either site prefix.
        foreach ([self::SITE_A, self::SITE_B] as $site) {
            try {
                $this->activateSite($site);
                foreach ($this->touchedKeys as $key) {
                    Cache::store('redis')->forget($key);
                }
            } catch (\Throwable $e) {
                // ignore — teardown is best effort
            }
        }

        parent::tearDown();
    }

    /** Switch the live config + cache store to a given site's prefix, like applyIsolation() does. */
    private function activateSite(string $site): void
    {
        config(['cache.prefix' => $this->manager->cachePrefix($site)]);
        // Drop the memoised redis store so it is rebuilt with the new prefix.
        Cache::forgetDriver('redis');
    }

    private function key(string $name): string
    {
        $this->touchedKeys[$name] = $name;

        return $name;
    }

    public function test_cache_prefix_differs_per_site(): void
    {
        $a = $this->manager->cachePrefix(self::SITE_A);
        $b = $this->manager->cachePrefix(self::SITE_B);

        $this->assertSame('mw_domain_a_com_cache', $a);
        $this->assertSame('mw_domain_b_com_cache', $b);
        $this->assertNotSame($a, $b, 'Each site must get its own cache prefix.');
    }

    public function test_site_b_cannot_read_site_a_cache(): void
    {
        $key = $this->key('shared_key_name');

        // Site A writes.
        $this->activateSite(self::SITE_A);
        Cache::store('redis')->put($key, 'value-from-A', 60);
        $this->assertSame('value-from-A', Cache::store('redis')->get($key), 'Site A must read its own value.');

        // Site B reads the SAME logical key — must miss (isolated by prefix).
        $this->activateSite(self::SITE_B);
        $this->assertNull(
            Cache::store('redis')->get($key),
            'Site B must NOT see site A cache under the same key.'
        );

        // Site B writes its own value under the same key.
        Cache::store('redis')->put($key, 'value-from-B', 60);
        $this->assertSame('value-from-B', Cache::store('redis')->get($key));

        // Back to site A — its original value is intact, not clobbered by B.
        $this->activateSite(self::SITE_A);
        $this->assertSame(
            'value-from-A',
            Cache::store('redis')->get($key),
            'Site A value must survive site B writing the same key.'
        );
    }

    public function test_forgetting_one_site_does_not_affect_the_other(): void
    {
        $key = $this->key('forget_probe');

        $this->activateSite(self::SITE_A);
        Cache::store('redis')->put($key, 'A', 60);

        $this->activateSite(self::SITE_B);
        Cache::store('redis')->put($key, 'B', 60);

        // Flush only site A's key.
        $this->activateSite(self::SITE_A);
        Cache::store('redis')->forget($key);
        $this->assertNull(Cache::store('redis')->get($key));

        // Site B's copy is untouched.
        $this->activateSite(self::SITE_B);
        $this->assertSame('B', Cache::store('redis')->get($key));
    }

    private function skipUnlessRedisReachable(): void
    {
        if (! extension_loaded('redis') && ! class_exists(\Predis\Client::class)) {
            $this->markTestSkipped('No redis client (phpredis / predis) available.');
        }

        try {
            Cache::store('redis')->put('__redis_probe__', '1', 5);
            $ok = Cache::store('redis')->get('__redis_probe__') === '1';
            Cache::store('redis')->forget('__redis_probe__');
        } catch (\Throwable $e) {
            $this->markTestSkipped('Redis not reachable: ' . $e->getMessage());

            return;
        }

        if (! $ok) {
            $this->markTestSkipped('Redis reachable but round-trip failed.');
        }
    }
}
