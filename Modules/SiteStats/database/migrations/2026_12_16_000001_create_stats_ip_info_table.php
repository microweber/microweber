<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Local cache of per-IP geolocation info resolved on demand from
 * https://ipinfo.microweberapi.com/?ip=<ip>.
 *
 * This is deliberately SEPARATE from the collection-time `stats_geoip`
 * country-only lookup (local MaxMind mmdb). Rows here are filled lazily when
 * an admin opens the Site Statistics page / views the visitors list, so the
 * normal (hot path) visit tracking is never slowed by an outbound HTTP call.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stats_ip_info')) {
            return;
        }

        Schema::create('stats_ip_info', function (Blueprint $table) {
            $table->id();
            // IPv6 fits in 45 chars; one row per IP.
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
            // ok = resolved; private = LAN/reserved IP (never queried);
            // failed = API error/empty (re-tried after a cooldown).
            $table->string('status', 16)->default('ok')->index();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stats_ip_info');
    }
};
