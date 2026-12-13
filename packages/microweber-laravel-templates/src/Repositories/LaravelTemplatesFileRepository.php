<?php

namespace MicroweberPackages\LaravelTemplates\Repositories;

use Fruitcake\LaravelDebugbar\Facades\Debugbar;
use Illuminate\Cache\CacheManager;
use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Filesystem\Filesystem;
use MicroweberPackages\LaravelModules\LaravelModule;
use MicroweberPackages\LaravelModules\Repositories\LaravelModulesCacheRepository;
use MicroweberPackages\LaravelModules\Repositories\LaravelModulesFileRepository;
use MicroweberPackages\LaravelModules\Traits\ModulesRepositoryTrait;
use MicroweberPackages\LaravelTemplates\Contracts\LaravelTemplatesCacheRepositoryContract;
use MicroweberPackages\LaravelTemplates\Helpers\StaticTemplateCreator;
use MicroweberPackages\LaravelTemplates\LaravelTemplate;
use Nwidart\Modules\Collection;


class LaravelTemplatesFileRepository extends LaravelModulesFileRepository
{
    /**
     * @var UrlGenerator
     */
    private $url;

    /**
     * @var ConfigRepository
     */
    private $config;

    /**
     * @var Filesystem
     */
    private $files;

    /**
     * @var CacheManager
     */
    private $cache;




    use ModulesRepositoryTrait;
    public $configPrefix = 'templates';
    public function __construct(Container $app, $path = null)
    {
        $this->setConfigPrefix('templates');

        $this->app = $app;
        $this->path = $path;
        $this->url = $app['url'];
        $this->config = app()->config;
        $this->files = $app['files'];
        $this->cache = $app['cache'];

       // $this->cacheRepository = new LaravelModulesCacheRepository();
       $this->cacheRepository = app()->make(LaravelTemplatesCacheRepositoryContract::class);


    }

    public function boot(): void
    {
        Debugbar::startMeasure('module_boot', 'Booting modules');
        $modules = $this->getOrdered();

        foreach ($modules as $module) {
            /** @var LaravelModule $module */

            $module->boot();
        }
        Debugbar::stopMeasure('module_boot');
    }


    public function getUsedStoragePath(): string
    {

        $directory = storage_path('app/modules');
        if ($this->getFiles()->exists($directory) === false) {
            $this->getFiles()->makeDirectory($directory, 0777, true);
        }

        $path = storage_path('app/modules/templates.used');
        if (!$this->getFiles()->exists($path)) {
            $this->getFiles()->put($path, '');
        }

        return $path;
    }
//


    public function config(string $key, $default = null)
    {
        return $this->config->get('templates.'.$key, $default);
    }


    protected function createModule(Container $app, string $name, string $path): \Nwidart\Modules\Laravel\Module
    {
        $module = StaticTemplateCreator::createModule($app, $name, $path);
        if ($module instanceof \Nwidart\Modules\Laravel\Module) {
            return $module;
        }

        // StaticTemplateCreator returns null when the template folder is
        // missing or has no module.json — e.g. the active site template was
        // removed/uninstalled from disk while a site still points at it. A
        // missing template must NOT take the whole site down, so fall back to
        // a default template that is always shipped (Bootstrap, then Base)
        // instead of returning null (which fatals on this non-null return
        // type). The site then renders with the fallback template; the
        // operator can re-install or re-select the real one.
        $templatesDir = rtrim(
            function_exists('templates_path') ? templates_path() : base_path('Templates'.DIRECTORY_SEPARATOR),
            '/\\'
        );
        foreach (['Bootstrap', 'Base'] as $fallbackName) {
            if ($fallbackName === $name) {
                continue;
            }
            $fallbackPath = $templatesDir.DIRECTORY_SEPARATOR.$fallbackName;
            if (! is_file($fallbackPath.DIRECTORY_SEPARATOR.'module.json')) {
                continue;
            }
            $fallback = StaticTemplateCreator::createModule($app, $fallbackName, $fallbackPath);
            if ($fallback instanceof \Nwidart\Modules\Laravel\Module) {
                \Illuminate\Support\Facades\Log::warning(
                    "Template '{$name}' is missing at '{$path}'; falling back to '{$fallbackName}' so the site stays up."
                );

                return $fallback;
            }
        }

        // Last resort (no default template on disk either): bind a template to
        // the requested path so the non-null contract holds and rendering
        // degrades to framework defaults rather than throwing a TypeError.
        return new LaravelTemplate($app, $name, $path);
    }

    public function all(): array
    {


        $enabledCache = $this->config[$this->configPrefix]['cache']['enabled'] ?? false;

        if ($this->memoryCacheDisabled) {
            $enabledCache = false;
        }

        if (!$enabledCache) {
            return $this->scan();
        }
        $allCached = $this->cacheRepository->all();
        if ($allCached) {
            return $this->cacheRepository->all();
        }
        \Fruitcake\LaravelDebugbar\Facades\Debugbar::startMeasure('all_templates', 'all_templates');
        $hasCached = $this->getCached();

        \Fruitcake\LaravelDebugbar\Facades\Debugbar::stopMeasure('all_templates');

        return $this->formatCached($hasCached);
    }

    public function toCollection(): Collection
    {

        return new Collection($this->scan());
    }
    public function getPath(): string
    {

        return $this->path ?: $this->config('paths.modules', base_path('Templates'));
    }

    public function getCached()
    {


        return $this->cache->store($this->config->get('templates.cache.driver'))
            ->remember($this->config('cache.key'), $this->config('cache.lifetime'), function () {
                $arr = [];
                $modules = $this->toCollection();

                foreach ($modules as $key => $module) {
                    $moduleArr = $module->json('module.json')->getAttributes();

                    $composerJson = $module->json('composer.json')->getAttributes();

                    $moduleArr['composer'] = $composerJson;
                    $moduleArr['path'] = $module->getPath();
                    $arr[$key] = $moduleArr;
                }

                return $arr;
            });

    }

    public function register(): void
    {
        Debugbar::startMeasure('templates_register', 'Registering templates');
        $modules = $this->getOrdered();

        foreach ($modules as $module) {
            /** @var LaravelModule $module */
            $module->register();
        }
        Debugbar::stopMeasure('templates_register');
    }

    public function getFiles(): Filesystem
    {

        return $this->files;
    }

    public function flushCache()
    {

        self::$cachedModules = [];
        $this->scanMemory = [];
        $this->cache->store($this->config->get($this->configPrefix . '.cache.driver'))->forget($this->config('cache.key'));
        $this->cacheRepository->flush();
    }

//    public function findOrFail(string $name)
//    {
//        $module = $this->find($name);
//
//        if ($module !== null) {
//            return $module;
//        }
//
//        throw new ModuleNotFoundException("Template [{$name}] does not exist!");
//    }
}
