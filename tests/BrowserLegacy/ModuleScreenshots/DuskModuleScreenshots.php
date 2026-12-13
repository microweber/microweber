<?php

namespace Tests\BrowserLegacy\ModuleScreenshots;

use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverDimension;
use Illuminate\Support\Facades\Log;
use Laravel\Dusk\Browser;
use SapientPro\ImageComparator\ImageComparator;
use Tests\DuskTestCase;
use PHPUnit\Framework\Attributes\Test;

abstract class DuskModuleScreenshots extends DuskTestCase
{
    public $template_name = 'Big2';

    public function bootTemplate()
    {
        if (defined('TEMPLATE_DIR') == false) {
            define('TEMPLATE_DIR', templates_path() . $this->template_name . DS);
        }

        app()->template_manager->boot_template();

        save_option('current_template', $this->template_name, 'template');
}

#[Test]
public function it_creates_full_screenshot(): void
    {
        $this->bootTemplate();

        $tempaltePathMain = 'Templates' . DS . $this->template_name;
//        $sample = $tempaltePathMain . '/mw_default_content.zip';
//        $sample = normalize_path($sample, false);
//
//        if (!is_file($sample)) {
//            $this->markTestSkipped('File not found for template test: ' . $sample);
//        }

//        // START BACKUP
//        Option::truncate();
//        Menu::truncate();
//        Content::truncate();
//        ContentField::truncate();
//        $sessionId = SessionStepper::generateSessionId(0);
//        $manager = new Import();
//        $manager->setSessionId($sessionId);
//        $manager->setFile($sample);
//        $manager->setBatchImporting(false);
//        $manager->setToDeleteOldContent(true);
//        $manager->setToDeleteOldCssFiles(true);
//        $manager->setOvewriteById(true);
//        $importStatus = $manager->start();
//        $this->assertTrue($importStatus['done']);
//        clearcache();
//        // END BACKUP

        // The main template screenshots used on the install-screen template
        // picker and the marketplace. They live in resources/assets so
        // `template:publish` deploys them to public/templates/<slug>/ (the
        // same place the old per-template <Name>2 repos shipped
        // resources/assets/screenshot.jpg). takeScreenshot() writes PNG bytes;
        // we keep the .jpg filenames the picker/marketplace expect.
        $assetsDir = base_path('Templates' . DS . $this->template_name . DS . 'resources' . DS . 'assets');
        if (!is_dir($assetsDir)) {
            @mkdir($assetsDir, 0775, true);
        }

        // Standard preview (homepage viewport) + a cropped marketplace thumb.
        $this->browse(function (Browser $browser) use ($assetsDir) {
            $browser->visit('/');
            $browser->resize(1360, 800);
            // Hero sections are large <img>/CSS-background photos that often
            // aren't painted yet at a flat 4s pause (blank-hero screenshots).
            // Scroll to force lazy-load, wait for every <img> to finish, then
            // settle, so the thumbnail captures the real hero.
            try {
                $browser->script('window.scrollTo(0, document.body.scrollHeight);');
                $browser->pause(1500);
                $browser->script('window.scrollTo(0, 0);');
                $browser->pause(800);
            } catch (\Throwable $e) {
            }
            try {
                $browser->waitUntil(
                    'Array.prototype.slice.call(document.images).every(function(i){return i.complete && i.naturalWidth > 0;})',
                    20
                );
            } catch (\Throwable $e) {
            }
            $browser->pause(5000);
            $screenshotFile = $assetsDir . DS . 'screenshot.jpg';
            $browser->driver->takeScreenshot($screenshotFile);
            try {
                $tn = new \Modules\Media\Support\Thumbnailer($screenshotFile);
                $tn->createThumb(['width' => 820, 'height' => 460], $screenshotFile);
            } catch (\Throwable $e) {
                Log::warning('Thumbnailer failed for ' . $this->template_name . ': ' . $e->getMessage());
            }
        });

        // Full-height large preview (whole homepage).
        $this->browse(function (Browser $browser) use ($assetsDir) {
            $browser->visit('/');
            $browser->resize(1360, 900);
            try {
                $browser->script('window.scrollTo(0, document.body.scrollHeight);');
                $browser->pause(1500);
                $browser->script('window.scrollTo(0, 0);');
                $browser->waitUntil(
                    'Array.prototype.slice.call(document.images).every(function(i){return i.complete && i.naturalWidth > 0;})',
                    20
                );
            } catch (\Throwable $e) {
            }
            $browser->pause(3000);
            try {
                $body = $browser->driver->findElement(WebDriverBy::tagName('body'));
                if ($body) {
                    $h = (int) $body->getSize()->getHeight();
                    $h = max(900, min($h, 4000));
                    $browser->driver->manage()->window()->setSize(new WebDriverDimension(1360, $h));
                    $browser->pause(1500);
                }
            } catch (\Throwable $e) {
                // keep the viewport-height screenshot if sizing fails
            }
            $browser->driver->takeScreenshot($assetsDir . DS . 'screenshot_large.jpg');
        });
}

#[Test]
public function it_creates_modules_screenshots(): void
    {


        $this->bootTemplate();
//        $modules = get_modules('ui=1');

        $modules = app()->microweber->getModules();

//        $modules = [
//          [
//              'module'=>'teamcard'
//          ]
//        ];

//        $modulesDefault = [
//            [
//                'module' => 'layouts'
//            ]
//        ];
//        $modules = array_merge($modules, $modulesDefault);

//        $modules = [
//            'layouts' => ''
//        ];


        $skipModules = [
            'custom_fields',
            'spacer',
            'background',
            'embed',
            'empty',
            'title',
            'text',
            'picture',
            'comments',
            'shop/cart_add',
        ];

        foreach ($modules as $moduleName => $moduleNamespace) {

//            if ($moduleName != 'layouts') {
//                continue;
//            }
            if (in_array($moduleName, $skipModules)) {
                continue;
            }
            Log::info('Processing module: ' . $moduleName);

            $layouts = module_templates($moduleName, $this->template_name);

            if (empty($layouts)) {
                continue;
            }

            foreach ($layouts as $layout) {


                Log::info('Processing module: ' . $moduleName . ' layout: ' . $layout['layout_file']);

                $this->browse(function (Browser $browser) use ($modules, $layouts, $moduleName, $layout) {

                    if (!isset($layout['screenshot_path_for_update_screenshot'])) {
                        return;
                    }
                    $screenshotFile = $layout['screenshot_path_for_update_screenshot'];
                    /*

                                        $screenshotFile = $layout['filename'];
                                        $screenshotFile = str_replace('.blade.php', '.png', $screenshotFile);

                                        $screenshotFileNew = 'Templates/' . $this->template_name . '/resources/assets/img/screenshots/modules/' . $moduleName . '/templates/';
                                        $layoutFileExplode = explode('/', $layout['layout_file']);
                                        if (isset($layoutFileExplode[1])) {
                                            $screenshotFileNew .= $layoutFileExplode[0] . '/' . $layoutFileExplode[1] . '.png';
                                        } else {
                                            $screenshotFileNew .= $layout['layout_file'] . '.png';
                                        }*/

                    $layout['screenshot_file'] = $screenshotFile;
                    $screenshotFileNew = str_replace('.png', '.new.png', $screenshotFile);
                    $layoutName = $layout['layout_file'];
                    $layoutName = str_replace('.php', '', $layoutName);

//                    if (str_contains($layout['filename'], 'header') !== false) {
//                        $browser->resize(900, 600);
//                    } else if (strpos($layout['filename'], 'contact_form') !== false) {
//                        $browser->resize(480, 1200);
//                    } else {
//                        $browser->resize(1360, 800);
//                    }


                    // dump('/preview-skin?module='.$module['module'].'&skin=' . $layoutName . '&no_editmode=1');

                    dump('template/preview-layout?module=' . $moduleName . '&skin=' . $layoutName);

                    $browser->visit('/template/preview-layout?module=' . $moduleName . '&skin=' . $layoutName);

                    Log::info('Visiting: /template/preview-layout?module=' . $moduleName . '&skin=' . $layoutName);
                    $browser->waitFor('#preview-skin-file', 30);
                    $browser->pause(1000);

                    if ($browser->element('#preview-skin-file .module')) {
                        $previewLayoutContentElement = $browser->element('#preview-skin-file .module');

                    } else if ($browser->element('#preview-skin-file .module')) {
                        $previewLayoutContentElement = $browser->element('#preview-skin-file .element');

                    } else {
                        $previewLayoutContentElement = $browser->element('#preview-skin-file');

                    }

                    //check if element has height more than 0 and width more than 0
                    $elementSize = $previewLayoutContentElement->getSize();

                    if ($elementSize->getHeight() == 0 || $elementSize->getWidth() == 0) {
                        Log::info('Skipping screenshot for module: ' . $moduleName . ' layout: ' . $layoutName . ' because element has height or width 0');
                        return;
                    }


                    $previewLayoutContentElement->takeElementScreenshot($screenshotFileNew);

                    if (is_file($screenshotFile)) {
                        $imageComparator = new ImageComparator();
                        $similarity = $imageComparator->compare($screenshotFile, $screenshotFileNew);
                        if (is_numeric($similarity) and $similarity < 95) {
                            rename($screenshotFileNew, $screenshotFile);
                        } else {
                            unlink($screenshotFileNew);
                        }

                    } else {
                        rename($screenshotFileNew, $screenshotFile);
                    }
//
//                    try {
//
//                        $src = $layout['screenshot_file'];
//                        $tn = new \Modules\Media\Support\Thumbnailer($src);
//                        $thumbOptions = array('height' => 640, 'width' => 480);
//                        //$thumbOptions = array('height' => 240, 'width' => 320);
//                        // $thumbOptions['crop'] = true;
//                        $tn->createThumb($thumbOptions, $layout['screenshot_file']);
//
//
//                    } catch (\Exception $e) {
//
//                    }
                });
            }
        }


    }

    #[Test]
public function it_creates_screenshots(): void
    {
        $this->bootTemplate();
        $layouts = module_templates('layouts');
        return;

        foreach ($layouts as $layout) {

//            if (!isset($layout['screenshot_file'])) {
//                continue;
//            }
            if (!isset($layout['screenshot_path_for_update_screenshot'])) {
                continue;
            }
            $layoutName = $layout['layout_file'];
            $layoutName = str_replace('.php', '', $layoutName);

//                $skip = true;
//                if (strpos($layoutName, 'testimonials') !== false) {
//                    $skip = false;
//                }
//                if ($skip) {
//                    continue;
//                }
            $this->browse(function (Browser $browser) use ($layouts, $layout, $layoutName) {
                $screenshotFile = $layout['screenshot_path_for_update_screenshot'];
                $screenshotFileNew = str_replace('.png', '.new.png', $screenshotFile);
                if (strpos($layoutName, 'header') !== false) {
                    $browser->resize(1360, 600);
                }
                if (strpos($layoutName, 'pictures') !== false) {
                    $browser->resize(1360, 1100);
                }
                if (strpos($layoutName, 'footer') !== false) {
                    $browser->resize(1360, 600);
                }
                if (strpos($layoutName, 'animated') !== false) {
                    $browser->resize(1360, 600);
                }
                if (strpos($layoutName, 'content') !== false) {
                    $browser->resize(1360, 960);
                }
                if (strpos($layoutName, 'contacts') !== false) {
                    $browser->resize(1360, 1500);
                }
                Log::info('Visiting: template/preview-layout?module=layouts&skin=' . $layoutName);
                try {
                    $browser->visit('template/preview-layout?module=layouts&skin=' . $layoutName);
                    $browser->waitFor('#preview-skin-file');

                    if (strpos($layoutName, 'contacts') !== false) {
                        $browser->pause(1000);
                    }


                    try {
                        $previewLayoutContentElement = $browser->element('#preview-skin-file');
                        // $previewLayoutContentElement->takeElementScreenshot($layout['screenshot_file']);


                        //check if element has height more than 0 and width more than 0
                        $elementSize = $previewLayoutContentElement->getSize();
                        if ($elementSize->getHeight() == 0 || $elementSize->getWidth() == 0) {
                            Log::info('Skipping screenshot for module: ' . ' layout: ' . $layoutName . ' because element has height or width 0');
                            return;
                        }


                        $previewLayoutContentElement->takeElementScreenshot($screenshotFileNew);
                        if (is_file($screenshotFile)) {
                            $imageComparator = new ImageComparator();
                            $similarity = $imageComparator->compare($screenshotFile, $screenshotFileNew);
                            if (is_numeric($similarity) and $similarity < 95) {
                                rename($screenshotFileNew, $screenshotFile);
                            } else {
                                unlink($screenshotFileNew);
                            }

                        } else {
                            rename($screenshotFileNew, $screenshotFile);
                        }
                    } catch (\Exception $e) {
                        //dump($e->getMessage());
                    }

                } catch (\Exception $e) {
                    //dump($e->getMessage());
                }
            });
        }


    }

}
