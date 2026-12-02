<?php

declare(strict_types=1);

namespace Modules\Ai\Tools\LiveEdit;

use MicroweberPackages\AiTools\Base\BaseTool;

/**
 * Live-Edit tool: read the CURRENT AI-authored CSS on the page (the accumulated
 * apply_css rules, #mw-ai-global-css + #mw-ai-page-css).
 *
 * WHY THIS MATTERS: apply_css MERGES by selector, so to change or extend a rule
 * the model needs to see what is already there. Without it the model writes CSS
 * blind — restating a `.hero{background:…}` without its text colour (losing
 * contrast), duplicating a rule it already wrote, or inventing a class that has
 * no styling. Reading the current CSS first lets it edit the exact rule (with
 * change_css) or add only what is missing. The frontend sends it each turn as
 * `current_ai_css` and the controller binds it to 'mw.ai.liveedit.context'.
 * Read-only.
 */
class GetCssTool extends BaseTool
{
    protected string $domain = 'liveedit';

    public function __construct(protected array $dependencies = [])
    {
        parent::__construct(
            'get_css',
            'Read the CURRENT CSS you have already applied to this page (all your '
            . 'apply_css rules, merged by selector). Call this before you RESTYLE or '
            . 'EXTEND an existing section so you can see the exact rule to change '
            . '(then edit it with change_css, or override it with apply_css which '
            . 'merges by selector). It shows your own design CSS — not the template '
            . 'base styles (use get_css_vars for the design tokens and '
            . 'get_computed_styles for rendered values).'
        );
    }

    protected function properties(): array
    {
        return [];
    }

    public function __invoke(...$args): string
    {
        $ctx = app()->bound('mw.ai.liveedit.context') ? (array) app('mw.ai.liveedit.context') : [];
        $css = (string) ($ctx['current_ai_css'] ?? '');

        if (trim($css) === '') {
            return $this->guardReadLoop((string) json_encode([
                'css' => '',
                'hint' => 'No AI CSS on this page yet — add rules with apply_css.',
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }

        return $this->guardReadLoop((string) json_encode([
            'css' => $css,
            'hint' => 'apply_css merges by selector (latest value per property wins); '
                . 'to edit an exact declaration use change_css. When you restate a '
                . 'rule\'s background, also restate its text colour so contrast is kept.',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
