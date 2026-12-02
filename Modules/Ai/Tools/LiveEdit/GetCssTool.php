<?php

declare(strict_types=1);

namespace Modules\Ai\Tools\LiveEdit;

use MicroweberPackages\AiTools\Base\BaseTool;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\ToolProperty;

/**
 * Live-Edit tool: read the CURRENT AI-authored CSS, by layer ("file").
 *
 * The AI CSS lives in TWO layers:
 *   • global — the shared/template layer (apply_css → the template's live_edit.css),
 *              reused across every page on this template;
 *   • page   — THIS page only (apply_page_css → the page's own custom CSS).
 *
 * WHY THIS MATTERS: apply_css MERGES by selector, so to change or extend a rule
 * the model must see what is already there. Without it the model writes CSS blind
 * — restating a `.hero{background:…}` without its text colour (losing contrast),
 * duplicating a rule, or inventing a class that has no styling. The frontend sends
 * each layer every turn (current_ai_css / current_ai_page_css) and the controller
 * binds them to 'mw.ai.liveedit.context'. Read-only.
 */
class GetCssTool extends BaseTool
{
    protected string $domain = 'liveedit';

    public function __construct(protected array $dependencies = [])
    {
        parent::__construct(
            'get_css',
            'Read the CURRENT CSS you have already applied, by layer ("file"). '
            . 'file="global" = the shared/template CSS (your apply_css rules, reused '
            . 'across pages); file="page" = CSS for THIS page only (apply_page_css); '
            . 'file="all" (default) = both, labelled. Call this before you RESTYLE or '
            . 'EXTEND an existing section so you can see the exact rule to change '
            . '(then edit it with change_css, or override it with apply_css which '
            . 'merges by selector). For template base styles use get_css_vars (design '
            . 'tokens) and get_computed_styles (rendered values) instead.'
        );
    }

    protected function properties(): array
    {
        return [
            new ToolProperty(
                name: 'file',
                type: PropertyType::STRING,
                description: 'Which CSS layer to read: "global" (shared/template), '
                    . '"page" (this page only), or "all" (both). Default "all".',
                required: false,
            ),
        ];
    }

    public function __invoke(...$args): string
    {
        $file = strtolower(trim((string) ($args['file'] ?? 'all')));
        if (!in_array($file, ['global', 'page', 'all'], true)) {
            $file = 'all';
        }

        $ctx = app()->bound('mw.ai.liveedit.context') ? (array) app('mw.ai.liveedit.context') : [];
        $global = trim((string) ($ctx['current_ai_css'] ?? ''));
        $page = trim((string) ($ctx['current_ai_page_css'] ?? ''));

        $out = [];
        if ($file === 'global' || $file === 'all') {
            $out['global'] = $global;
        }
        if ($file === 'page' || $file === 'all') {
            $out['page'] = $page;
        }

        $empty = ($file === 'global' && $global === '')
            || ($file === 'page' && $page === '')
            || ($file === 'all' && $global === '' && $page === '');

        return $this->guardReadLoop((string) json_encode([
            'file' => $file,
            'css' => $out,
            'hint' => $empty
                ? 'No AI CSS in this layer yet — add rules with apply_css (global) or apply_page_css (this page only).'
                : 'apply_css merges by selector (latest value per property wins); to edit '
                    . 'an exact declaration use change_css. Put styling that only applies to '
                    . 'THIS page in the page layer (apply_page_css) and truly shared styles '
                    . 'in global (apply_css). When you restate a rule\'s background, also '
                    . 'restate its text colour so contrast is kept.',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
