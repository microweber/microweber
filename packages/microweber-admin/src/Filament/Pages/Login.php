<?php

namespace MicroweberPackages\Admin\Filament\Pages;

use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Components\Component;

class Login extends BaseLogin
{
    /**
     * Skip the login throttle in the automated-test environment only.
     *
     * Filament's base Login::authenticate() calls `$this->rateLimit(5)` (the
     * DanHarrin WithRateLimiting trait). The Dusk/PHPUnit suite logs in many
     * times from 127.0.0.1 (AdminLoginTrait::loginAsAdmin plus AdminLoginTest's
     * invalid + valid attempts), which exhausts the 5-attempt limit mid-run:
     * the valid login is then blocked with "Too many login attempts", no session
     * is established, and later admin navigations bounce back to /login — a
     * cascade of false failures (see AdminLoginTest session-persistence). The
     * app-wide Fortify `login` limiter is already disabled under testing
     * (FortifyServiceProvider::configureRateLimiting), but Filament's page-level
     * throttle is separate, so bypass it here too — testing only; production
     * keeps the full 5/decay protection.
     */
    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null)
    {
        if (app()->environment('testing')) {
            return;
        }

        return parent::rateLimit($maxAttempts, $decaySeconds, $method, $component);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            ->placeholder(__('you@example.com'))
            ->extraInputAttributes([
                'name' => 'email',
                'autocomplete' => 'username',
                'inputmode' => 'email',
            ]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()
            ->placeholder(__('Your password'))
            ->extraInputAttributes([
                'name' => 'password',
                'autocomplete' => 'current-password',
            ]);
    }
}
