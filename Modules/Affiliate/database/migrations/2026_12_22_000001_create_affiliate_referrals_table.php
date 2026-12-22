<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('affiliate_referrals')) {
            return;
        }

        Schema::create('affiliate_referrals', function (Blueprint $table) {
            $table->bigIncrements('id');

            // The referrer (the affiliate) and the user who registered via their link.
            $table->unsignedBigInteger('affiliate_user_id')->index();
            $table->unsignedBigInteger('referred_user_id');

            // Where the referral came from (the landing URL) and how (query key used).
            $table->string('landing_url')->nullable();
            $table->string('source')->nullable();

            // Set once the referred user converts to a paying subscriber.
            $table->timestamp('converted_at')->nullable();

            $table->timestamps();

            // A user can be attributed to at most one affiliate.
            $table->unique('referred_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_referrals');
    }
};
