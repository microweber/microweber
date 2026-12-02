<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Durable store for the swarm build plan.
 *
 * The plan was kept in the Laravel cache (swarm:plan:<id>) and read back by the
 * concurrent lane/nav requests. But creating pages DURING the build triggers
 * Microweber's content-save cache invalidation, which evicts the plan mid-run —
 * so late lanes failed with "Swarm plan expired or not found". The plan belongs
 * in the database, which content-save never touches.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('ai_swarm_plans')) {
            return;
        }

        Schema::create('ai_swarm_plans', function (Blueprint $table) {
            $table->id();
            $table->string('plan_id')->unique();
            $table->longText('payload');            // JSON: plan + brief + open_* + user_id
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_swarm_plans');
    }
};
