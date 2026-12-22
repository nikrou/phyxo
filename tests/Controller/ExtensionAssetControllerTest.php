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
            '.env.local',
            'secret.css',
            'extensions/Foo/Foo.php',
            'extensions/Foo/config.yaml',
            'extensions/Foo/composer.json',
            'extensions/Foo/.htaccess',
            'extensions/Foo/templates/page.html.twig',
            'extensions/Foo/public/js/foo.js',
            'extensions/Foo/css/foo.css',
            'extensions/Foo/img/LOGO.PNG',
            'extensions/FooBar/bar.css',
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
        yield 'script in public/' => ['public/js/foo.js'];
        yield 'stylesheet outside public/' => ['css/foo.css'];
        yield 'image with an uppercase extension' => ['img/LOGO.PNG'];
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
        yield 'package description' => ['Foo', 'composer.json'];
        yield 'hidden file' => ['Foo', '.htaccess'];
        yield 'template' => ['Foo', 'templates/page.html.twig'];
        yield 'directory' => ['Foo', 'public'];
        yield 'missing file' => ['Foo', 'missing.css'];
        yield 'extension whose name starts with the same letters' => ['Foo', '../FooBar/bar.css'];
        yield 'file of the project' => ['Foo', '../../secret.css'];
        yield 'parent directory as id' => ['..', 'secret.css'];
        yield 'parent directory as id, hidden file' => ['..', '.env.local'];
        yield 'current directory as id' => ['.', 'secret.css'];
        yield 'empty id' => ['', 'secret.css'];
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
