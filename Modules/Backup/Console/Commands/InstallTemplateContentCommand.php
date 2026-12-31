<?php

declare(strict_types=1);

namespace Modules\Backup\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use MicroweberPackages\Install\TemplateInstaller;
use Modules\Content\Models\Content;

/**
 * Generic template default-content installer.
 *
 * Restores a template's canonical `Templates/<Name>/mw_default_content.zip`
 * (or `ExtraTemplates/<Name>/...`) into the CURRENT site via the existing
 * `MicroweberPackages\Install\TemplateInstaller` — the same code path the
 * installer runs when a site is first created with default content enabled.
 *
 * This generalises Big2InstallContentCommand to any template so empty
 * template-demo sites (provisioned without their demo content) can be
 * back-filled. Must run in real console context (not tinker) because the
 * underlying Restore makes internal Artisan calls (e.g. template publish).
 *
 * Usage:
 *   php artisan mw:install-template-content                 # uses current_template
 *   php artisan mw:install-template-content --template=Art
 *   php artisan mw:install-template-content --only-if-empty # skip when site already has pages
 *   php artisan mw:install-template-content --language=en
 *
 * Safe to re-run: the underlying Restore uses overwrite-by-ID, so re-running
 * refreshes rows to canonical values without duplicating them.
 */
class InstallTemplateContentCommand extends Command
{
    protected $signature = 'mw:install-template-content
        {--template= : Template name (folder). Defaults to the site current_template option}
        {--only-if-empty : Do nothing if the site already has page content}
        {--activate : Also set the template as the current template}
        {--language=en : Language code for the imported content (default: en)}';

    protected $description = 'Restore a template\'s mw_default_content.zip demo content into the current site (generic form of mw:big2-install-content).';

    public function handle(): int
    {
        $template = (string) ($this->option('template') ?: get_option('current_template', 'template'));
        $template = trim($template);

        if ($template === '') {
            $this->error('No template given and current_template option is empty.');
            return self::FAILURE;
        }

        if ($this->option('only-if-empty')) {
            $existingPages = Content::query()
                ->where('content_type', 'page')
                ->where('is_deleted', 0)
                ->count();
            if ($existingPages > 0) {
                $this->info("Site already has {$existingPages} page(s); skipping (--only-if-empty).");
                return self::SUCCESS;
            }
        }

        // Resolve the zip across templates_dir() (covers Templates + ExtraTemplates).
        $zipPath = null;
        if (function_exists('templates_dir')) {
            $candidate = rtrim(templates_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $template . DIRECTORY_SEPARATOR . 'mw_default_content.zip';
            if (is_file($candidate) && is_readable($candidate)) {
                $zipPath = $candidate;
            }
        }
        if ($zipPath === null) {
            foreach (['Templates', 'ExtraTemplates'] as $root) {
                $candidate = base_path($root . DIRECTORY_SEPARATOR . $template . DIRECTORY_SEPARATOR . 'mw_default_content.zip');
                if (is_file($candidate) && is_readable($candidate)) {
                    $zipPath = $candidate;
                    break;
                }
            }
        }

        if ($zipPath === null) {
            $this->error("No mw_default_content.zip found for template '{$template}'.");
            return self::FAILURE;
        }

        $this->info(sprintf('Found default content for %s: %s (%s)', $template, $zipPath, $this->formatBytes((int) filesize($zipPath))));

        $installer = new TemplateInstaller();
        $installer->setSelectedTemplate($template);
        $installer->setInstallDefaultContent(true);
        $language = (string) $this->option('language');
        if ($language !== '') {
            $installer->setLanguage($language);
        }
        $installer->setLogger(function (string $line): void {
            $this->line($line);
        });

        $this->info('Starting content restore via TemplateInstaller…');

        try {
            $have = $installer->installTemplateContent($template);
        } catch (\Throwable $e) {
            $this->error('Content restore threw: ' . $e->getMessage());
            $this->line(implode("\n", array_slice(explode("\n", $e->getTraceAsString()), 0, 12)));
            return self::FAILURE;
        }

        if (!$have) {
            $this->error('installTemplateContent returned false (zip not applied).');
            return self::FAILURE;
        }

        if ($this->option('activate')) {
            $installer->setDefaultTemplate($template);
            $this->info("Set {$template} as the current template.");

            // Flush caches in-process so the freshly-imported content and the
            // newly-activated template render immediately (options, content and
            // menus are cached). Folding this in lets callers such as the SaaS
            // template-apply endpoint skip a separate `cache:clear` artisan boot
            // (~2s) — one process instead of two. Best-effort: a cache hiccup
            // must not fail an otherwise-successful import.
            try {
                Artisan::call('cache:clear');
            } catch (\Throwable $e) {
                $this->warn('cache:clear after activate failed (non-fatal): '.$e->getMessage());
            }
        }

        $pages = Content::query()->where('content_type', 'page')->where('is_deleted', 0)->count();
        $total = Content::query()->where('is_deleted', 0)->count();
        $this->info("Restore complete. Pages: {$pages}  Total content rows: {$total}.");

        return self::SUCCESS;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return number_format($bytes / 1024, 1) . ' KiB';
        }
        return number_format($bytes / 1048576, 1) . ' MiB';
    }
}
