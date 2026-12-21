<?php

namespace MicroweberPackages\Media\tests;

use Illuminate\Support\Facades\Auth;
use MicroweberPackages\Core\tests\TestCase;
use MicroweberPackages\User\Models\User;

class MediaUploadTest extends TestCase
{
    // 1x1 transparent png
    private $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private function uploadDir()
    {
        return normalize_path(media_base_path() . 'uploaded' . DS, true);
    }

    public function setUp(): void
    {
        parent::setUp();
        Auth::login(User::where('is_admin', '=', '1')->first());
    }

    public function testBase64ImageUpload()
    {
        $name = 'upload_test_' . uniqid() . '.png';
        $result = json_decode(mw()->media_manager->upload([
            'name' => $name,
            'file' => 'data:image/png;base64,' . $this->png,
        ]), true);

        $this->assertEquals($name, $result['name']);
        $this->assertFileExists($this->uploadDir() . $name);
        @unlink($this->uploadDir() . $name);
    }

    public function testBase64UploadRejectsUnsafeNames()
    {
        $marker = 'upload_test_' . uniqid();
        $names = [
            '../' . $marker . '.png',
            '../../../' . $marker . '.png',
            '..\\..\\' . $marker . '.png',
            '.user.ini',
            '.' . $marker . '.png',
            $marker . '.ini',
            $marker . '.txt',
            $marker . '.svg',
            $marker . '.php',
            $marker . '.png.php',
            $marker,
        ];

        foreach ($names as $name) {
            $result = mw()->media_manager->upload([
                'name' => $name,
                'file' => 'data:image/png;base64,' . $this->png,
            ]);

            if ($result) {
                // "../x.png" is reduced to "x.png" and stored inside the upload folder
                $result = json_decode($result, true);
                $this->assertStringNotContainsString('..', $result['src'], $name);
                $this->assertStringNotContainsString('/', $result['name'], $name);
                $this->assertStringNotContainsString('\\', $result['name'], $name);
                $this->assertMatchesRegularExpression('/\.png$/', $result['name'], $name);
                @unlink($this->uploadDir() . $result['name']);
            }
        }

        // Nothing was written outside the upload folder
        $uploadDir = $this->uploadDir();
        foreach ([dirname($uploadDir), dirname($uploadDir, 2), dirname($uploadDir, 3), dirname($uploadDir, 4)] as $dir) {
            $this->assertEmpty(glob(rtrim($dir, '/\\') . DS . $marker . '*'), $dir);
            $this->assertEmpty(glob(rtrim($dir, '/\\') . DS . '.' . $marker . '*'), $dir);
        }
        foreach (['ini', 'txt', 'svg', 'php'] as $ext) {
            $this->assertEmpty(glob($uploadDir . '*' . $marker . '.' . $ext) ?: [], $ext);
        }
        $this->assertFileDoesNotExist($uploadDir . '.user.ini');
    }
}
