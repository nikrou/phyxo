<?php
/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Controller;

use App\Controller\ExtensionAssetController;
use App\Services\MimeTypeGuesser;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ExtensionAssetControllerTest extends TestCase
{
    private string $projectDir;
    private ExtensionAssetController $controller;

    #[Override]
    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/phyxo-assets-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        foreach ([
            'public/project.css',
            'extensions/public/outside.css',
            'extensions/Foo/Foo.php',
            'extensions/Foo/config.yaml',
            'extensions/Foo/css/foo.css',
            'extensions/Foo/public/js/foo.js',
            'extensions/Foo/public/data/places.json',
            'extensions/Foo/public/page.php',
            'extensions/Foo/public/PAGE.PHP',
            'extensions/Foo/publicity/ad.css',
            'extensions/FooBar/public/bar.css',
        ] as $file) {
            $filesystem->dumpFile($this->projectDir . '/' . $file, 'content of ' . $file);
        }

        $this->controller = new ExtensionAssetController(new MimeTypeGuesser());
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->projectDir);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function assets(): iterable
    {
        yield 'script' => ['public/js/foo.js'];
        yield 'any format' => ['public/data/places.json'];
    }

    #[DataProvider('assets')]
    public function testTheAssetsOfAnExtensionAreServed(string $path): void
    {
        $this->expectOutputString(str_repeat('content of extensions/Foo/' . $path, 2));

        $this->controller->pluginAsset('Foo', $path, $this->projectDir . '/extensions');
        $this->controller->themeAsset('Foo', $path, $this->projectDir . '/extensions');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedFiles(): iterable
    {
        yield 'PHP source' => ['Foo', 'Foo.php'];
        yield 'configuration' => ['Foo', 'config.yaml'];
        yield 'stylesheet outside public/' => ['Foo', 'css/foo.css'];
        yield 'directory whose name starts with public' => ['Foo', 'publicity/ad.css'];
        yield 'file outside public/ through public/' => ['Foo', 'public/../config.yaml'];
        yield 'PHP file in public/' => ['Foo', 'public/page.php'];
        yield 'PHP file in public/, uppercase extension' => ['Foo', 'public/PAGE.PHP'];
        yield 'directory' => ['Foo', 'public/js'];
        yield 'missing file' => ['Foo', 'public/missing.css'];
        yield 'other extension' => ['Foo', '../FooBar/public/bar.css'];
        yield 'file of the project' => ['Foo', '../../public/project.css'];
        yield 'parent directory as id' => ['..', 'public/project.css'];
        yield 'current directory as id' => ['.', 'public/outside.css'];
        yield 'empty id' => ['', 'public/outside.css'];
    }

    #[DataProvider('refusedFiles')]
    public function testTheOtherFilesOfAPluginAreNotFound(string $id, string $path): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->pluginAsset($id, $path, $this->projectDir . '/extensions');
    }

    #[DataProvider('refusedFiles')]
    public function testTheOtherFilesOfAThemeAreNotFound(string $id, string $path): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller->themeAsset($id, $path, $this->projectDir . '/extensions');
    }
}
