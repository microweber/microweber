<?php

namespace Modules\Affiliate\Tests\Unit;

use Illuminate\Http\Request;
use Modules\Affiliate\Models\AffiliateReferral;
use Modules\Affiliate\Services\AffiliateManager;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AffiliateLogicTest extends TestCase
{
    #[Test]
    public function it_masks_emails_for_display(): void
    {
        // Short local part (<=6) keeps 1 char each side.
        $this->assertSame('j**n@example.com', AffiliateReferral::maskEmail('john@example.com'));
        // Longer local part keeps 2 chars each side.
        $this->assertSame('al*****er@site.io', AffiliateReferral::maskEmail('alexander@site.io'));
        // Missing / malformed -> dash, never a crash.
        $this->assertSame('—', AffiliateReferral::maskEmail(null));
        $this->assertSame('—', AffiliateReferral::maskEmail('not-an-email'));
    }

    #[Test]
    public function it_reads_a_referrer_id_from_the_query_string(): void
    {
        $manager = new AffiliateManager();

        $this->assertSame(42, $manager->referrerIdFromRequest(Request::create('/?affiliate=42')));
        // Falls back to the second configured key.
        $this->assertSame(7, $manager->referrerIdFromRequest(Request::create('/?ref=7')));
        // Non-numeric / zero / negative are rejected (no attribution).
        $this->assertNull($manager->referrerIdFromRequest(Request::create('/?affiliate=abc')));
        $this->assertNull($manager->referrerIdFromRequest(Request::create('/?affiliate=0')));
        $this->assertNull($manager->referrerIdFromRequest(Request::create('/?affiliate=-3')));
        $this->assertNull($manager->referrerIdFromRequest(Request::create('/')));
    }

    #[Test]
    public function it_builds_a_referral_link_for_a_user(): void
    {
        $link = (new AffiliateManager())->linkFor(99);
        $this->assertStringContainsString('affiliate=99', $link);
    }
}
