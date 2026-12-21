<?php

namespace MicroweberPackages\App\tests;

use MicroweberPackages\App\Http\Middleware\SameSiteRefererMiddleware;
use MicroweberPackages\Core\tests\TestCase;

class SameSiteRefererTest extends TestCase
{
    public function testSameSiteRefererIsAccepted()
    {
        $check = new SameSiteRefererMiddleware();
        $site = rtrim(site_url(), '/');

        $this->assertTrue($check->isSameSite($site));
        $this->assertTrue($check->isSameSite($site . '/'));
        $this->assertTrue($check->isSameSite($site . '/admin/content?x=1'));
    }

    public function testOtherOriginsAreRejected()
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
