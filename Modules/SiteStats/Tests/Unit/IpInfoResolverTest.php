<?php

declare(strict_types=1);

namespace Modules\SiteStats\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\SiteStats\Models\IpInfo;
use Modules\SiteStats\Support\IpInfoResolver;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit coverage for the on-demand IP → geolocation resolver. All HTTP is faked,
 * so this never hits the real ipinfo API, and the test scopes its DB writes to
 * the specific fixture IPs it uses.
 */
class IpInfoResolverTest extends TestCase
{
    private const ENDPOINT = 'https://ipinfo.test/';

    /** @var string[] */
    private array $fixtureIps = ['8.8.8.8', '1.1.1.1', '203.0.113.9', '192.168.5.5', '127.0.0.1'];

    protected function setUp(): void
    {
        parent::setUp();

        // Self-provision so the test is deterministic regardless of which DB the
        // harness points at.
        if (! Schema::hasTable('stats_ip_info')) {
            Schema::create('stats_ip_info', function (Blueprint $table) {
                $table->id();
                $table->string('ip', 45)->unique();
                $table->string('country_name')->nullable();
                $table->string('country_code', 8)->nullable();
                $table->string('region_code', 16)->nullable();
                $table->string('region_name')->nullable();
                $table->string('city')->nullable();
                $table->string('zip_code', 32)->nullable();
                $table->decimal('latitude', 10, 6)->nullable();
                $table->decimal('longitude', 10, 6)->nullable();
                $table->string('time_zone', 64)->nullable();
                $table->string('status', 16)->default('ok')->index();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        IpInfo::whereIn('ip', $this->fixtureIps)->delete();
    }

    protected function tearDown(): void
    {
        IpInfo::whereIn('ip', $this->fixtureIps)->delete();
        parent::tearDown();
    }

    private function resolver(): IpInfoResolver
    {
        return new IpInfoResolver(self::ENDPOINT);
    }

    #[Test]
    public function it_maps_api_fields_including_the_misspelled_longtitude(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response([
            'ip' => '8.8.8.8',
            'countryName' => 'United States',
            'countryCode' => 'US',
            'regionCode' => 'VA',
            'regionName' => 'Virginia',
            'city' => 'Ashburn',
            'zipCode' => '20149',
            'latitude' => 39.0438,
            'longtitude' => -77.4874, // API's real (misspelled) key
            'timeZone' => 'America/New_York',
        ], 200)]);

        $row = $this->resolver()->resolve('8.8.8.8');

        $this->assertNotNull($row);
        $this->assertSame('ok', $row->status);
        $this->assertSame('Ashburn', $row->city);
        $this->assertSame('Virginia', $row->region_name);
        $this->assertSame('United States', $row->country_name);
        $this->assertSame('US', $row->country_code);
        $this->assertSame('America/New_York', $row->time_zone);
        $this->assertEqualsWithDelta(39.0438, (float) $row->latitude, 0.0001);
        $this->assertEqualsWithDelta(-77.4874, (float) $row->longitude, 0.0001);
        $this->assertNotNull($row->resolved_at);
    }

    #[Test]
    public function it_serves_from_cache_without_a_second_http_call(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response([
            'countryName' => 'Australia', 'countryCode' => 'AU', 'city' => 'South Brisbane',
        ], 200)]);

        $first = $this->resolver()->resolve('1.1.1.1');
        $second = $this->resolver()->resolve('1.1.1.1');

        $this->assertSame($first->id, $second->id);
        Http::assertSentCount(1); // the second call is served from the local table
    }

    #[Test]
    public function it_marks_private_ips_without_calling_the_api(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response(['countryCode' => 'US'], 200)]);

        $lan = $this->resolver()->resolve('192.168.5.5');
        $loop = $this->resolver()->resolve('127.0.0.1');

        $this->assertSame('private', $lan->status);
        $this->assertSame('private', $loop->status);
        Http::assertNothingSent();
    }

    #[Test]
    public function it_returns_null_for_an_invalid_ip(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response(['countryCode' => 'US'], 200)]);

        $this->assertNull($this->resolver()->resolve('not-an-ip'));
        $this->assertNull($this->resolver()->resolve(''));
        Http::assertNothingSent();
    }

    #[Test]
    public function it_records_a_failure_on_api_error(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response('', 500)]);

        $row = $this->resolver()->resolve('203.0.113.9');

        $this->assertSame('failed', $row->status);
        $this->assertNull($row->city);
    }

    #[Test]
    public function resolve_many_is_bounded_and_skips_cached_and_private(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response([
            'countryName' => 'United States', 'countryCode' => 'US', 'city' => 'X',
        ], 200)]);

        // Pre-cache one; include a private IP and a duplicate.
        $this->resolver()->resolve('8.8.8.8');
        Http::assertSentCount(1);

        $fetched = $this->resolver()->resolveMany(
            ['8.8.8.8', '1.1.1.1', '203.0.113.9', '192.168.5.5', '1.1.1.1'],
            10
        );

        // Only 1.1.1.1 and 203.0.113.9 are new API calls (8.8.8.8 cached,
        // 192.168.5.5 private/no-HTTP, duplicate 1.1.1.1 de-duped).
        $this->assertSame(2, $fetched);
        Http::assertSentCount(3); // 1 pre-cache + 2 new
    }

    #[Test]
    public function resolve_many_respects_the_limit(): void
    {
        Http::fake([self::ENDPOINT.'*' => Http::response([
            'countryName' => 'United States', 'countryCode' => 'US',
        ], 200)]);

        $fetched = $this->resolver()->resolveMany(['8.8.8.8', '1.1.1.1', '203.0.113.9'], 1);

        $this->assertSame(1, $fetched);
        Http::assertSentCount(1); // stops at the budget
    }
}
