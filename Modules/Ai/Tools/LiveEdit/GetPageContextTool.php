<?php

declare(strict_types=1);

namespace Modules\Ai\Tools\LiveEdit;

use MicroweberPackages\AiTools\Base\BaseTool;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\ToolProperty;

/**
 * Live-Edit context tool: read what is currently on a page.
 *
 * Gives the conversational Live-Edit agent awareness of the page it is editing —
 * title, url, template/layout, a text excerpt of the content, and the current
 * site custom CSS — so it can make relevant, targeted design/content changes
 * instead of guessing. Read-only.
 */
class GetPageContextTool extends BaseTool
{
    protected string $domain = 'liveedit';

    public function __construct(protected array $dependencies = [])
    {
        parent::__construct(
            'get_page_context',
            'Read PAGE METADATA: the current page\'s title, URL, template, layout and a '
            . 'text excerpt of its content (plus the SAVED site custom CSS/JS baseline). '
            . 'Use it to know which page you are on or what its copy says. To read the '
            . 'LIVE CSS you are editing (your apply_css rules, for restyle/replace_css) '
            . 'use get_css instead; for rendered colours/sizes use get_computed_styles; '
            . 'for the theme design tokens use get_css_vars.'
        );
    }

    protected function properties(): array
    {
        return [
            new ToolProperty(
                name: 'content_id',
                type: PropertyType::INTEGER,
                description: 'The id of the page/content being edited. If unknown, pass 0 and the current/home page is used.',
                required: false,
            ),
        ];
    }

    public function __invoke(...$args): string
    {
        $contentId = (int) ($args['content_id'] ?? 0);

        try {
            $content = null;
            if ($contentId > 0 && function_exists('get_content_by_id')) {
                $content = get_content_by_id($contentId);
            }

            $ctx = [];
            if (is_array($content) && !empty($content)) {
                $ctx['id'] = $content['id'] ?? $contentId;
                $ctx['title'] = $content['title'] ?? '';
                $ctx['url'] = $content['url'] ?? '';
                $ctx['content_type'] = $content['content_type'] ?? '';
                $ctx['layout_file'] = $content['layout_file'] ?? ($content['layout'] ?? '');
                $body = strip_tags((string) ($content['content_body'] ?? $content['content'] ?? ''));
                $ctx['content_excerpt'] = mb_substr(trim(preg_replace('/\s+/', ' ', $body)), 0, 600);
            } else {
                $ctx['note'] = 'No specific page resolved; treat changes as site-wide.';
            }

            $ctx['active_template'] = function_exists('template_name') ? template_name() : null;
            // Must be large enough to hold a real built-page design CSS, or replace_css
            // (which needs the EXACT snippet copied verbatim) can't see a rule past the
            // cutoff and keeps missing — the same failure replace_js hit with a small cap.
            try {
                $customCss = trim((string) template_user_custom_css()->getContent());
                $ctx['current_custom_css'] = mb_substr($customCss, 0, 20000);
                if (mb_strlen($customCss) > 20000) {
                    $ctx['current_custom_css_truncated'] = true;
                }
            } catch (\Throwable $e) {
                $ctx['current_custom_css'] = '';
            }
            // The site custom-JS layer (apply_js / replace_js target). Exposed so the
            // agent can read the EXACT snippet to find/replace with replace_js — so it
            // must be large enough to hold a real accumulated JS file, or a snippet
            // past the cutoff can't be copied verbatim and replace_js keeps missing.
            try {
                $customJs = trim((string) \MicroweberPackages\TemplateCustomCss\Facades\TemplateCustomCss::liveEdit()
                    ->getLiveEditJsContent($ctx['active_template'] ?? null));
                $ctx['current_custom_js'] = mb_substr($customJs, 0, 20000);
                if (mb_strlen($customJs) > 20000) {
                    // Signal truncation so the model edits the TAIL (most recent
                    // apply_js blocks) rather than copying a snippet it cannot see.
                    $ctx['current_custom_js_truncated'] = true;
                }
            } catch (\Throwable $e) {
                $ctx['current_custom_js'] = '';
            }

            return $this->guardReadLoop((string) json_encode($ctx, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            return $this->handleError('Failed to read page context: ' . $e->getMessage());
        }
    }
}
