<?php

namespace MicroweberPackages\User\tests;

use Illuminate\Support\Facades\Auth;
use MicroweberPackages\Core\tests\TestCase;
use MicroweberPackages\User\Models\User;

class UserApiLogoutTest extends TestCase
{
    private function loginUser()
    {
        $user = User::where('is_admin', '=', '1')->first();
        Auth::login($user);
        $this->assertTrue(Auth::check());
    }

    public function testCrossSiteGetDoesNotLogOut()
    {
        $this->loginUser();
        $site = parse_url(site_url());

        foreach ([
            'https://attacker.test/',
            $site['scheme'] . '://' . $site['host'] . '.attacker.test/',
            null,
        ] as $referer) {
            $headers = $referer ? ['Referer' => $referer] : [];
            $response = $this->get(route('api.user.logout'), $headers);
            $response->assertStatus(403);
            $this->assertTrue(Auth::check(), (string)$referer);
        }
    }

    public function testSameSiteLogout()
    {
        $this->loginUser();

        $this->get(route('api.user.logout'), ['Referer' => site_url('profile')])->assertSuccessful();
        $this->assertFalse(Auth::check());
    }
}
