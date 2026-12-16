<?php

declare(strict_types=1);

namespace MicroweberPackages\PackageManagerClient\Tests\Feature;

use MicroweberPackages\PackageManagerClient\Client;
use MicroweberPackages\PackageManagerClient\Tests\Support\SatisServer;
use MicroweberPackages\PackageManagerClient\Tests\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The new Microweber package manager exposes a package's install directory only
 * as `extra.target-dir`, while the marketplace list filter and the install-dir
 * detector expect a top-level `target-dir`. Client::getPackageFile() must
 * promote it so both server shapes work.
 */
class TargetDirNormalizationTest extends TestCase
{
    private SatisServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server = new SatisServer();
        $this->server->start();
    }

    protected function tearDown(): void
    {
        $this->server->cleanup();
        parent::tearDown();
    }

    /** Overwrite the served packages.json with a raw, hand-crafted payload. */
    private function writePackages(array $packages): void
    {
        file_put_contents(
            $this->server->root() . '/packages.json',
            (string) json_encode(['packages' => $packages], JSON_UNESCAPED_SLASHES)
        );
    }

    #[Test]
    public function it_promotes_extra_target_dir_to_top_level(): void
    {
        $this->writePackages([
            'microweber-templates/art' => [
                'dev-main' => [
                    'name' => 'microweber-templates/art',
                    'version' => 'dev-main',
                    'type' => 'microweber-template',
                    // NOTE: no top-level target-dir — only under extra.
                    'extra' => ['target-dir' => 'Art', 'preview_url' => 'https://example.com/art'],
                    'dist' => ['type' => 'zip', 'url' => 'https://example.com/art.zip'],
                ],
            ],
        ]);

        $client = new Client([$this->server->packagesJsonUrl()], ['verify_ssl' => false, 'timeout' => 10]);
        $packages = $client->getPackageFile($this->server->packagesJsonUrl());

        $this->assertArrayHasKey('microweber-templates/art', $packages);
        $version = $packages['microweber-templates/art']['dev-main'];
        $this->assertSame('Art', $version['target-dir'], 'extra.target-dir must be promoted to top-level');
        // The original extra is left intact.
        $this->assertSame('Art', $version['extra']['target-dir']);
    }

    #[Test]
    public function it_keeps_an_existing_top_level_target_dir(): void
    {
        $this->writePackages([
            'acme/widget' => [
                '1.0.0' => [
                    'name' => 'acme/widget',
                    'version' => '1.0.0',
                    'type' => 'microweber-module',
                    'target-dir' => 'TopLevelWins',
                    'extra' => ['target-dir' => 'ExtraLoses'],
                    'dist' => ['type' => 'zip', 'url' => 'https://example.com/w.zip'],
                ],
            ],
        ]);

        $client = new Client([$this->server->packagesJsonUrl()], ['verify_ssl' => false, 'timeout' => 10]);
        $packages = $client->getPackageFile($this->server->packagesJsonUrl());

        $this->assertSame(
            'TopLevelWins',
            $packages['acme/widget']['1.0.0']['target-dir'],
            'an existing top-level target-dir must not be overwritten'
        );
    }
}
