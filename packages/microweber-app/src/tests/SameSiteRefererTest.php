<?php

declare(strict_types=1);

namespace MicroweberPackages\App\tests;

use MicroweberPackages\App\Http\Middleware\SameSiteRefererMiddleware;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Referer same-site check guard.
 *
 * Ported from microweber/microweber v2.0.22: isSameSite() used to compare URLs
 * by string prefix, so a host like "example.com.attacker.tld" or
 * "example.com@attacker.tld" passed as the site itself. It now compares the
 * parsed host, port and sub-folder.
 */
class SameSiteRefererTest extends TestCase
{
    #[Test]
    public function it_accepts_same_site_referers(): void
    {
        $check = new SameSiteRefererMiddleware();
        $site = rtrim(site_url(), '/');

        $this->assertTrue($check->isSameSite($site));
        $this->assertTrue($check->isSameSite($site . '/'));
        $this->assertTrue($check->isSameSite($site . '/admin/content?x=1'));
    }

    #[Test]
    public function it_rejects_other_origins(): void
    {
        $check = new SameSiteRefererMiddleware();
        $site = parse_url(site_url());
        $scheme = $site['scheme'];
        $host = $site['host'];
        $port = isset($site['port']) ? ':' . $site['port'] : '';

        // Hosts that only start with the site host
        $this->assertFalse($check->isSameSite($scheme . '://' . $host . $port . '.attacker.test/csrf.html'));
        $this->assertFalse($check->isSameSite($scheme . '://' . $host . '.attacker.test/'));
        $this->assertFalse($check->isSameSite($scheme . '://' . $host . 'x.test/'));

        // Credentials before the real host
        $this->assertFalse($check->isSameSite($scheme . '://' . $host . $port . '@attacker.test/'));

        // Site URL only in the path
        $this->assertFalse($check->isSameSite('https://attacker.test/' . $scheme . '://' . $host . '/'));

        // Different port
        $this->assertFalse($check->isSameSite($scheme . '://' . $host . ':' . (($site['port'] ?? 80) + 1) . '/'));

        // Missing or invalid values
        $this->assertFalse($check->isSameSite(null));
        $this->assertFalse($check->isSameSite(''));
        $this->assertFalse($check->isSameSite('not a url'));
        $this->assertFalse($check->isSameSite('javascript://' . $host . '/'));
    }
}
