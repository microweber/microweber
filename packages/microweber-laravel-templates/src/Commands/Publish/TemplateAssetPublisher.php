<?php

namespace MicroweberPackages\LaravelTemplates\Commands\Publish;

use Illuminate\Console\Command;
use MicroweberPackages\LaravelTemplates\Support\TemplateGenerateConfigReader;
use Nwidart\Modules\Publishing\AssetPublisher;

class TemplateAssetPublisher extends AssetPublisher
{
    /**
     * Get source path.
     *
     * @return string
     */
    public function getSourcePath(): string
    {
        return $this->getModule()->getExtraPath(
            TemplateGenerateConfigReader::read('assets')->getPath()
        );
    }


    public function publish()
    {
        if (!$this->console instanceof Command) {
            $message = "The 'console' property must instance of \\Illuminate\\Console\\Command.";

            throw new \RuntimeException($message);
        }

        if (!$this->getFilesystem()->isDirectory($sourcePath = $this->getSourcePath())) {
            return;
        }
        $destinationPath = $this->getDestinationPath();

        if (is_link($destinationPath)) {
            if ($this->showMessage === true) {
                $this->console->line('Published assets: ' . $this->module->getStudlyName());
            }
            return;
        }

        // On shared/SaaS deployments the public template tree can be a
        // read-only mount (e.g. public/templates symlinked into a shared,
        // root-owned deploy). The assets are already published there, so a
        // copy would fatal with "Read-only file system". Detect an
        // unwritable destination and skip gracefully instead of crashing the
        // whole template install.
        if ($this->getFilesystem()->isDirectory($destinationPath)) {
            if (!is_writable($destinationPath)) {
                if ($this->showMessage === true) {
                    $this->console->line('Published assets: ' . $this->module->getStudlyName());
                }
                return;
            }
        } else {
            $parentPath = dirname($destinationPath);
            if (!is_writable($parentPath)) {
                if ($this->showMessage === true) {
                    $this->console->line('Published assets: ' . $this->module->getStudlyName());
                }
                return;
            }
            $this->getFilesystem()->makeDirectory($destinationPath, 0775, true);
        }

        if ($this->getFilesystem()->copyDirectory($sourcePath, $destinationPath)) {
            if ($this->showMessage === true) {
                $this->console->line('Published assets: ' . $this->module->getStudlyName());
            }
        } else {
            $this->console->error('Failed to publish assets: ' . $this->module->getStudlyName());
            if (!empty($this->error)) {
                $this->console->error((string) $this->error);
            }
        }
    }

}
