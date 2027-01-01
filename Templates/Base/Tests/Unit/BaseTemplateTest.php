<?php

namespace Templates\Base\Tests\Unit;

use Tests\TestCase;

class BaseTemplateTest extends TestCase
{
    public $template_name = 'Base';

    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('TEMPLATE_DIR')) {
            define('TEMPLATE_DIR', templates_path() . $this->template_name . DS);
        }

        app()->template_manager->boot_template();
        save_option('current_template', $this->template_name, 'template');
    }

    /**
     * Test that the Base template config file exists and is valid.
     */
    public function testConfigExists()
    {
        $configPath = templates_path() . 'Base/config/config.php';
        $this->assertFileExists($configPath);

        $config = require $configPath;
        $this->assertIsArray($config);
        $this->assertEquals('Base', $config['name']);
    }

    /**
     * Test that the module.json is valid.
     */
    public function testModuleJsonValid()
    {
        $jsonPath = templates_path() . 'Base/module.json';
        $this->assertFileExists($jsonPath);

        $json = json_decode(file_get_contents($jsonPath), true);
        $this->assertNotNull($json);
        $this->assertEquals('Base', $json['name']);
        $this->assertEquals('base', $json['alias']);
        $this->assertArrayHasKey('providers', $json);
    }

    /**
     * Test that the composer.json is valid.
     */
    public function testComposerJsonValid()
    {
        $jsonPath = templates_path() . 'Base/composer.json';
        $this->assertFileExists($jsonPath);

        $json = json_decode(file_get_contents($jsonPath), true);
        $this->assertNotNull($json);
        $this->assertEquals('microweber-templates/base', $json['name']);
        $this->assertEquals('microweber-template', $json['type']);
    }

    /**
     * Test that the master layout blade file exists.
     */
    public function testMasterLayoutExists()
    {
        $layoutPath = templates_path() . 'Base/resources/views/layouts/master.blade.php';
        $this->assertFileExists($layoutPath);
    }

    /**
     * Test that the master layout loads the CSS framework.
     */
    public function testMasterLayoutLoadsCssFramework()
    {
        // The CSS framework <link> lives in the shared head-asset partial since the
        // engine-slice-R1 extraction; assert against master + partial together.
        $content = $this->headChainSource();

        $this->assertStringContainsString(
            'microweber-css-framework-bootstrap/css/mw-framework.css',
            $content,
            'Master layout must load the shared CSS framework'
        );
    }

    /**
     * The Base head-asset cascade now lives in a shared partial that the master
     * @includes (engine slice R1). Tests that assert on the emitted head chain read
     * master + partial together so they pin behaviour regardless of which file a
     * given link physically sits in.
     */
    private function headChainSource(): string
    {
        $base = templates_path() . 'Base/resources/views/layouts/';
        return file_get_contents($base . 'master.blade.php')
            . "\n"
            . file_get_contents($base . 'partials/template-head.blade.php');
    }

    /**
     * Test that the template's design CSS variables are defined.
     *
     * Since the design-vars refactor (task-2026-10-23, ported from Big) the
     * `--mw-*` design tokens live in the dedicated design-vars.css cascade
     * layer (design-styles/design-vars.css) rather than inline in the master
     * layout, so the master stays markup-only and the tokens have a single
     * authoritative source. This pins that the tokens remain defined there.
     */
    public function testMasterLayoutUsesCssVariables()
    {
        $content = file_get_contents($this->designVarsPath());

        $this->assertStringContainsString('--mw-primary-color:', $content);
        $this->assertStringContainsString('--mw-background-color:', $content);
        $this->assertStringContainsString('--mw-btn-background-color:', $content);
        $this->assertStringContainsString('--mw-header-background-color:', $content);
        $this->assertStringContainsString('--mw-footer-background-color:', $content);
    }

    /**
     * Authoritative source of the Base template's `--mw-*` design tokens.
     */
    private function designVarsPath(): string
    {
        return templates_path() . 'Base/resources/assets/design-styles/design-vars.css';
    }

    /**
     * Test that the master layout has accessibility skip link.
     */
    public function testMasterLayoutHasSkipLink()
    {
        $layoutPath = templates_path() . 'Base/resources/views/layouts/master.blade.php';
        $content = file_get_contents($layoutPath);

        $this->assertStringContainsString('#main-content', $content);
        $this->assertStringContainsString('visually-hidden-focusable', $content);
    }

    /**
     * Test that all required page views exist.
     */
    public function testPageViewsExist()
    {
        $viewsPath = templates_path() . 'Base/resources/views/';

        $requiredViews = [
            'index.blade.php',
            'blog.blade.php',
            'post.blade.php',
            'shop.blade.php',
            'product.blade.php',
            'clean.blade.php',
            'contact_us.blade.php',
        ];

        foreach ($requiredViews as $view) {
            $this->assertFileExists($viewsPath . $view, "View {$view} must exist");
        }
    }

    /**
     * Test that page views extend the Base master layout (not Big).
     */
    public function testPageViewsExtendBaseLayout()
    {
        $viewsPath = templates_path() . 'Base/resources/views/';

        $views = [
            'index.blade.php',
            'blog.blade.php',
            'post.blade.php',
            'shop.blade.php',
            'product.blade.php',
            'clean.blade.php',
            'contact_us.blade.php',
        ];

        foreach ($views as $view) {
            $content = file_get_contents($viewsPath . $view);
            $this->assertStringContainsString(
                'templates.base::layouts.master',
                $content,
                "View {$view} must extend templates.base::layouts.master"
            );
        }
    }

    /**
     * Test that the color palettes file exists and has the same number as Big.
     */
    public function testColorPalettesExist()
    {
        $basePalettePath = templates_path() . 'Base/resources/assets/color-palettes.json';
        $bigPalettePath = templates_path() . 'Big/resources/assets/color-palettes.json';

        $this->assertFileExists($basePalettePath);

        $basePalettes = json_decode(file_get_contents($basePalettePath), true);
        $this->assertNotNull($basePalettes);
        $this->assertNotEmpty($basePalettes);

        if (file_exists($bigPalettePath)) {
            $bigPalettes = json_decode(file_get_contents($bigPalettePath), true);
            $this->assertCount(
                count($bigPalettes),
                $basePalettes,
                'Base template must have the same number of color schemes as Big'
            );
        }
    }

    /**
     * Test that each color palette has the required --mw- compatible properties.
     */
    public function testColorPalettePropertiesExist()
    {
        $palettePath = templates_path() . 'Base/resources/assets/color-palettes.json';
        $palettes = json_decode(file_get_contents($palettePath), true);

        $requiredKeys = ['--primaryColor', '--links', '--background', '--secondary'];

        foreach (array_slice($palettes, 0, 5) as $palette) {
            $this->assertArrayHasKey('name', $palette);
            $this->assertArrayHasKey('properties', $palette);

            foreach ($requiredKeys as $key) {
                $this->assertArrayHasKey(
                    $key,
                    $palette['properties'],
                    "Palette '{$palette['name']}' missing property {$key}"
                );
            }
        }
    }

    /**
     * Base must be a SUPERSET of Big's module skins (engine slice R14).
     *
     * The old assertion required Base and Big to have an EQUAL skin count. That is
     * wrong for the "one stack, two parents" architecture: Base is the canonical
     * skin superset (430) and Big is a strict subset (406). What actually matters
     * for a child rendering through either parent is that every skin Big ships also
     * exists in Base (by relative path), so a Big-origin layout always resolves.
     */
    public function testBaseIsSupersetOfBigModuleSkins()
    {
        $basePath = templates_path() . 'Base/resources/views/modules/layouts/templates';
        $bigPath = templates_path() . 'Big/resources/views/modules/layouts/templates';

        $relSkins = static function (string $root): array {
            $out = [];
            if (is_dir($root)) {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
                foreach ($it as $file) {
                    if ($file->getExtension() === 'php' && str_contains($file->getFilename(), '.blade.')) {
                        $out[] = ltrim(str_replace($root, '', $file->getPathname()), '/');
                    }
                }
            }
            sort($out);
            return $out;
        };

        $baseSkins = $relSkins($basePath);
        $bigSkins = $relSkins($bigPath);

        $this->assertNotEmpty($baseSkins, 'Base must ship module skins');
        $this->assertNotEmpty($bigSkins, 'Big must ship module skins');

        $missingInBase = array_values(array_diff($bigSkins, $baseSkins));
        $this->assertSame(
            [],
            $missingInBase,
            'Base must contain every Big module skin (Base is the skin superset). Missing: '
                . implode(', ', array_slice($missingInBase, 0, 20))
        );

        // Base is expected to be strictly larger (it is the superset).
        $this->assertGreaterThanOrEqual(
            count($bigSkins),
            count($baseSkins),
            'Base skin count must be >= Big skin count (superset)'
        );
    }

    /**
     * Test that all skin categories from Big exist in Base.
     */
    public function testAllSkinCategoriesExist()
    {
        $basePath = templates_path() . 'Base/resources/views/modules/layouts/templates';
        $bigPath = templates_path() . 'Big/resources/views/modules/layouts/templates';

        $bigCategories = array_map('basename', glob($bigPath . '/*', GLOB_ONLYDIR) ?: []);
        $baseCategories = array_map('basename', glob($basePath . '/*', GLOB_ONLYDIR) ?: []);

        foreach ($bigCategories as $category) {
            $this->assertContains(
                $category,
                $baseCategories,
                "Skin category '{$category}' missing in Base template"
            );
        }
    }

    /**
     * Test that the service provider class exists.
     */
    public function testServiceProviderExists()
    {
        $providerPath = templates_path() . 'Base/Providers/BaseTemplateServiceProvider.php';
        $this->assertFileExists($providerPath);

        $content = file_get_contents($providerPath);
        $this->assertStringContainsString('class BaseTemplateServiceProvider', $content);
        $this->assertStringContainsString('extends BaseServiceProvider', $content);
    }

    /**
     * Test that the style-settings.json is valid.
     */
    public function testStyleSettingsValid()
    {
        $settingsPath = templates_path() . 'Base/style-settings.json';
        $this->assertFileExists($settingsPath);

        $settings = json_decode(file_get_contents($settingsPath), true);
        $this->assertNotNull($settings);
        $this->assertArrayHasKey('settings', $settings);
        $this->assertNotEmpty($settings['settings']);
    }

    /**
     * Test rendering a layout skin.
     */
    public function testRenderContentSkin()
    {
        $layout = '<module template="content.skin-1" id="mw-base-test-1" data-type="layouts" />';
        $render = app()->parser->process($layout);
        $this->assertStringContainsString('id="background-layout--mw-base-test-1"', $render);
    }

    /**
     * Test that the master layout includes the saved color scheme loader.
     */
    public function testMasterLayoutHasSavedColorSchemeLoader()
    {
        // The saved-scheme loader moved into the shared head-asset partial (R1).
        $content = $this->headChainSource();

        $this->assertStringContainsString('mw-template-saved-design', $content, 'Saved design style block ID must exist');
        $this->assertStringContainsString('mw-template-', $content, 'Template option group loader must exist');
        $this->assertStringContainsString('--mw', $content, 'Must reference --mw CSS variables');
    }

    /**
     * Engine slice 1: the head-asset cascade is extracted to ONE shared partial
     * (R1), the <body> carries a stable mw-tpl-<slug> scope class (R2), the
     * header/footer skins come from template config with today's values as
     * defaults (R3), the child identity CSS prefers css/template.css then falls
     * back to css/base.css (R5), and the saved --mw-* block emits after the child
     * token + identity layers (R11).
     */
    public function testMasterIncludesSharedHeadPartial()
    {
        $masterPath = templates_path() . 'Base/resources/views/layouts/master.blade.php';
        $master = file_get_contents($masterPath);

        $this->assertStringContainsString(
            "@include('templates.base::layouts.partials.template-head')",
            $master,
            'Master must include the shared head-asset partial (R1)'
        );
        $this->assertFileExists(
            templates_path() . 'Base/resources/views/layouts/partials/template-head.blade.php',
            'The shared head-asset partial must exist (R1)'
        );
    }

    public function testBodyHasStableTemplateScopeClass()
    {
        $master = file_get_contents(templates_path() . 'Base/resources/views/layouts/master.blade.php');

        // R2: a stable mw-tpl-<slug> (+ mw-parent-<slug>) class, additive to the
        // legacy helper_body_classes() folder-name class.
        $this->assertStringContainsString('mw-tpl-', $master, 'Body must carry a stable mw-tpl-<slug> scope class (R2)');
        $this->assertStringContainsString('helper_body_classes()', $master, 'Legacy body classes must be preserved (R2, back-compat)');
    }

    public function testChromeSkinsComeFromConfigWithLegacyDefaults()
    {
        $master = file_get_contents(templates_path() . 'Base/resources/views/layouts/master.blade.php');

        // R3: skins read from config `layout.header`/`layout.footer`, defaulting to
        // today's hardcoded values so no-config templates render unchanged.
        $this->assertMatchesRegularExpression('/layout\W+\[?.?header/s', $master, 'Header skin must read from layout config (R3)');
        $this->assertStringContainsString("'menus/skin-1'", $master, 'Header skin default must stay menus/skin-1 (R3)');
        $this->assertStringContainsString("'footers/skin-19'", $master, 'Footer skin default must stay footers/skin-19 (R3)');
    }

    public function testHeadPartialPrefersTemplateCssThenBaseCss()
    {
        $partial = file_get_contents(templates_path() . 'Base/resources/views/layouts/partials/template-head.blade.php');

        // R5: child identity CSS prefers css/template.css, falls back to css/base.css.
        $this->assertStringContainsString('/css/template.css', $partial, 'Child identity must prefer css/template.css (R5)');
        $this->assertStringContainsString('/css/base.css', $partial, 'Child identity must fall back to css/base.css (R5)');
        $posTemplate = strpos($partial, '/css/template.css');
        $posBase = strpos($partial, '/css/base.css');
        $this->assertLessThan($posBase, $posTemplate, 'template.css must be probed before base.css (R5)');
    }

    public function testSavedVarsEmitAfterChildTokenLayer()
    {
        $partial = file_get_contents(templates_path() . 'Base/resources/views/layouts/partials/template-head.blade.php');

        // R11: the saved --mw-* design-picker block must emit AFTER the child token
        // link so a user's saved scheme wins over the child template's defaults.
        $posChildVars = strpos($partial, 'mw-template-design-vars-child');
        $posSavedVars = strpos($partial, 'mw-template-saved-design');
        $this->assertNotFalse($posChildVars, 'Child token link must be present');
        $this->assertNotFalse($posSavedVars, 'Saved --mw-* block must be present');
        $this->assertLessThan($posSavedVars, $posChildVars, 'Saved --mw-* block must emit after the child token layer (R11)');
    }

    /**
     * Test that all heading size CSS variables are defined.
     */
    public function testHeadingSizeCssVariablesDefined()
    {
        $content = file_get_contents($this->designVarsPath());

        $this->assertStringContainsString('--mw-heading-one:', $content);
        $this->assertStringContainsString('--mw-heading-two:', $content);
        $this->assertStringContainsString('--mw-heading-three:', $content);
        $this->assertStringContainsString('--mw-heading-four:', $content);
        $this->assertStringContainsString('--mw-heading-five:', $content);
        $this->assertStringContainsString('--mw-heading-six:', $content);
    }

    /**
     * Test that all link CSS variables are defined.
     */
    public function testLinkCssVariablesDefined()
    {
        $content = file_get_contents($this->designVarsPath());

        $this->assertStringContainsString('--mw-link-color:', $content);
        $this->assertStringContainsString('--mw-link-hover-color:', $content);
    }

    /**
     * Test that form CSS variables are defined.
     */
    public function testFormCssVariablesDefined()
    {
        $content = file_get_contents($this->designVarsPath());

        $this->assertStringContainsString('--mw-form-control-border-radius:', $content);
        $this->assertStringContainsString('--mw-form-control-border-color:', $content);
        $this->assertStringContainsString('--mw-form-control-background:', $content);
        $this->assertStringContainsString('--mw-form-control-text-color:', $content);
    }

    /**
     * Test that the master layout loads the framework JS.
     */
    public function testMasterLayoutLoadsFrameworkJs()
    {
        $layoutPath = templates_path() . 'Base/resources/views/layouts/master.blade.php';
        $content = file_get_contents($layoutPath);

        $this->assertStringContainsString(
            'microweber-css-framework-bootstrap/js/mw-framework.js',
            $content,
            'Master layout must load the framework JS'
        );
    }

    /**
     * Test that the Base template does not depend on Big template assets.
     */
    public function testBaseDoesNotDependOnBigTemplate()
    {
        $layoutPath = templates_path() . 'Base/resources/views/layouts/master.blade.php';
        $content = file_get_contents($layoutPath);

        $this->assertStringNotContainsString(
            'templates/big/',
            strtolower($content),
            'Base template must not reference Big template assets'
        );
    }

    /**
     * Test that the base.css is minimal and template-specific.
     */
    public function testBaseCssIsMinimal()
    {
        $cssPath = templates_path() . 'Base/resources/assets/css/base.css';
        $this->assertFileExists($cssPath);

        $content = file_get_contents($cssPath);

        // Should be small — template-specific only, never a copy of the shared
        // framework (which runs into the thousands of lines). The file carries
        // the Jost @import, touch-target safety, and the mobile layout
        // normalizer added for Base/Big layout parity (task-2026-10-11), so the
        // ceiling allows that targeted growth while still catching a framework
        // dump landing here.
        $lineCount = substr_count($content, "\n");
        $this->assertLessThan(200, $lineCount, 'base.css should stay minimal (template-specific only)');

        // Should reference Jost font
        $this->assertStringContainsString('Jost', $content);
    }

    /**
     * Test that the shared framework's published assets include migrated styles.
     */
    public function testPublishedFrameworkIncludesMigratedStyles()
    {
        $publicPath = public_path('packages/microweber-css-framework-bootstrap/css');

        $sectionsPath = $publicPath . '/components/mw-sections.css';
        $utilitiesPath = $publicPath . '/components/mw-utilities.css';
        $shopPath = $publicPath . '/components/mw-shop.css';

        if (file_exists($sectionsPath)) {
            $content = file_get_contents($sectionsPath);
            $this->assertStringContainsString('.feature-40', $content, 'Published sections must include timeline');
            $this->assertStringContainsString('[data-overlay]', $content, 'Published sections must include overlays');
        }

        if (file_exists($utilitiesPath)) {
            $content = file_get_contents($utilitiesPath);
            $this->assertStringContainsString('.shadow-0', $content, 'Published utilities must include shadows');
            $this->assertStringContainsString('.lead-1', $content, 'Published utilities must include lead sizes');
        }

        if (file_exists($shopPath)) {
            $content = file_get_contents($shopPath);
            $this->assertStringContainsString('.shop-inner-page', $content, 'Published shop must include inner page styles');
        }
    }
}