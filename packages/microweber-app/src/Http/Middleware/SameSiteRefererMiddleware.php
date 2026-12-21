<?php

namespace MicroweberPackages\App\Http\Middleware;

use Illuminate\Support\Str;

use Closure;
use Illuminate\Http\Request;

class SameSiteRefererMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next, $guard = null)
    {
        $full_url = $request->headers->get('referer');
        if (!$full_url) {
            $error = 'You are not allowed to make requests from this domain';
            return abort(403, $error);
        }
        if ($full_url) {
            $result = $this->isSameSite($full_url);
            if (!$result) {
                $error = 'You are not allowed to make requests from this address';
                return abort(403, $error);
            }
        }


        return $next($request);

    }

    /**
     * Checks that $url points to this site: same host and port, and inside the site's base path.
     *
     * A plain string prefix check is not enough: "https://example.com.attacker.tld/" and
     * "https://example.com@attacker.tld/" both start with "https://example.com".
     */
    public function isSameSite($url)
    {
        if (!is_string($url) or $url === '') {
            return false;
        }

        $ref = parse_url($url);
        $site = parse_url(site_url());

        if (!is_array($ref) or !is_array($site) or empty($ref['host']) or empty($site['host'])) {
            return false;
        }

        // Credentials in the URL are never sent by browsers for a same-site Referer
        if (isset($ref['user']) or isset($ref['pass'])) {
            return false;
        }

        $refScheme = strtolower($ref['scheme'] ?? '');
        $siteScheme = strtolower($site['scheme'] ?? '');
        if (!in_array($refScheme, ['http', 'https'], true)) {
            return false;
        }

        if (strtolower(rtrim($ref['host'], '.')) !== strtolower(rtrim($site['host'], '.'))) {
            return false;
        }

        $defaultPorts = ['http' => 80, 'https' => 443];
        $refPort = $ref['port'] ?? ($defaultPorts[$refScheme] ?? null);
        $sitePort = $site['port'] ?? ($defaultPorts[$siteScheme] ?? null);
        if ($refPort !== $sitePort) {
            // Allow http <-> https on default ports (TLS terminated by a proxy in front of the site)
            if (isset($ref['port']) || isset($site['port'])) {
                return false;
            }
        }

        // Sites installed in a sub-folder: the Referer must be inside that folder
        $sitePath = rtrim($site['path'] ?? '', '/');
        if ($sitePath !== '') {
            $refPath = $ref['path'] ?? '/';
            if ($refPath !== $sitePath and !Str::startsWith($refPath, $sitePath . '/')) {
                return false;
            }
        }

        return true;
    }


}

