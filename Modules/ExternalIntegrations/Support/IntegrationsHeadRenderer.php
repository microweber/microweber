<?php

namespace Modules\ExternalIntegrations\Support;

/**
 * Builds the <head> snippets for the external integrations the site has
 * configured. Each ID resolves through mw_seo_option(): the admin-saved
 * `website` option wins, falling back to the env value (config/microweber.seo.*).
 *
 * IDs are public client identifiers (not secrets), but are still whitelisted to
 * a safe character set and JSON-encoded before being placed in a JS string, so a
 * malformed value can never break out of the <script> context.
 */
class IntegrationsHeadRenderer
{
    public function render(): string
    {
        $out = '';
        $out .= $this->clarity();
        $out .= $this->tawkto();
        $out .= $this->hotjar();
        $out .= $this->tiktok();
        $out .= $this->linkedin();
        $out .= $this->customHeadCode();

        return $out;
    }

    private function opt(string $key)
    {
        $v = function_exists('mw_seo_option') ? mw_seo_option($key) : get_option($key, 'website');
        return (is_string($v) && trim($v) !== '') ? trim($v) : false;
    }

    /** JS string literal, safe for inline <script>. */
    private function js($value): string
    {
        return json_encode((string) $value, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
    }

    private function clarity(): string
    {
        $id = $this->opt('ms-clarity-id');
        if (!$id) {
            return '';
        }
        $id = preg_replace('/[^a-zA-Z0-9]/', '', $id);
        if ($id === '') {
            return '';
        }
        $jsId = $this->js($id);

        return "\n<!-- Microsoft Clarity -->\n"
            . "<script type=\"text/javascript\">\n"
            . "(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};"
            . "t=l.createElement(r);t.async=1;t.src=\"https://www.clarity.ms/tag/\"+i;"
            . "y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})"
            . "(window,document,\"clarity\",\"script\",{$jsId});\n</script>\n";
    }

    private function tawkto(): string
    {
        // Stored as "<propertyId>/<widgetId>" (the embed.tawk.to path).
        $id = $this->opt('tawkto-id');
        if (!$id) {
            return '';
        }
        $id = preg_replace('#[^a-zA-Z0-9/]#', '', $id);
        if ($id === '' || strpos($id, '/') === false) {
            return '';
        }
        $jsSrc = $this->js('https://embed.tawk.to/' . $id);

        return "\n<!-- tawk.to -->\n"
            . "<script type=\"text/javascript\">\n"
            . "var Tawk_API=Tawk_API||{},Tawk_LoadStart=new Date();\n"
            . "(function(){var s1=document.createElement(\"script\"),s0=document.getElementsByTagName(\"script\")[0];"
            . "s1.async=true;s1.src={$jsSrc};s1.charset=\"UTF-8\";s1.setAttribute(\"crossorigin\",\"*\");"
            . "s0.parentNode.insertBefore(s1,s0);})();\n</script>\n";
    }

    private function hotjar(): string
    {
        $id = $this->opt('hotjar-id');
        if (!$id) {
            return '';
        }
        $id = preg_replace('/[^0-9]/', '', $id);
        if ($id === '') {
            return '';
        }

        return "\n<!-- Hotjar -->\n"
            . "<script>\n"
            . "(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};"
            . "h._hjSettings={hjid:{$id},hjsv:6};a=o.getElementsByTagName(\"head\")[0];"
            . "r=o.createElement(\"script\");r.async=1;r.src=t+h._hjSettings.hjid+j+h._hjSettings.hjsv;"
            . "a.appendChild(r);})(window,document,\"https://static.hotjar.com/c/hotjar-\",\".js?sv=\");\n</script>\n";
    }

    private function tiktok(): string
    {
        $id = $this->opt('tiktok-pixel-id');
        if (!$id) {
            return '';
        }
        $id = preg_replace('/[^a-zA-Z0-9]/', '', $id);
        if ($id === '') {
            return '';
        }
        $jsId = $this->js($id);

        return "\n<!-- TikTok Pixel -->\n"
            . "<script>\n"
            . "!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];"
            . "ttq.methods=[\"page\",\"track\",\"identify\",\"instances\",\"debug\",\"on\",\"off\",\"once\",\"ready\",\"alias\",\"group\",\"enableCookie\",\"disableCookie\"];"
            . "ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};"
            . "for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);"
            . "ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e};"
            . "ttq.load=function(e,n){var i=\"https://analytics.tiktok.com/i18n/pixel/events.js\";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};"
            . "var o=d.createElement(\"script\");o.type=\"text/javascript\",o.async=!0,o.src=i+\"?sdkid=\"+e+\"&lib=\"+t;"
            . "var a=d.getElementsByTagName(\"script\")[0];a.parentNode.insertBefore(o,a)};"
            . "ttq.load({$jsId});ttq.page();}(window,document,\"ttq\");\n</script>\n";
    }

    private function linkedin(): string
    {
        $id = $this->opt('linkedin-partner-id');
        if (!$id) {
            return '';
        }
        $id = preg_replace('/[^0-9]/', '', $id);
        if ($id === '') {
            return '';
        }

        return "\n<!-- LinkedIn Insight Tag -->\n"
            . "<script type=\"text/javascript\">\n"
            . "_linkedin_partner_id=\"{$id}\";window._linkedin_data_partner_ids=window._linkedin_data_partner_ids||[];"
            . "window._linkedin_data_partner_ids.push(_linkedin_partner_id);\n"
            . "(function(l){if(!l){window.lintrk=function(a,b){window.lintrk.q.push([a,b])};window.lintrk.q=[]}"
            . "var s=document.getElementsByTagName(\"script\")[0];var b=document.createElement(\"script\");"
            . "b.type=\"text/javascript\";b.async=true;b.src=\"https://snap.licdn.com/li.lms-analytics/insight.min.js\";"
            . "s.parentNode.insertBefore(b,s);})(window.lintrk);\n</script>\n";
    }

    private function customHeadCode(): string
    {
        // Raw HTML entered by an admin (trusted). Supports arbitrary pixels/snippets
        // not covered by a dedicated field.
        $code = get_option('external-custom-head-code', 'website');
        if (!function_exists('mw_seo_option')) {
            // keep behaviour even if helper missing
        }
        if (is_string($code) && trim($code) !== '') {
            return "\n<!-- Custom head code -->\n" . $code . "\n";
        }
        return '';
    }
}
