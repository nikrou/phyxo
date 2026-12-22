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

namespace App\Tests\Twig;

use App\Services\AssetsManager;
use App\Twig\PluginAssetExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

class PluginAssetExtensionTest extends TestCase
{
    private AssetsManager $assetsManager;
    private PluginAssetExtension $extension;

    protected function setUp(): void
    {
        $routes = new RouteCollection();
        $routes->add('plugin_asset', new Route('/asset/plugin/{id}/{path}', requirements: ['path' => '.+']));
        $this->assetsManager = new AssetsManager();
        $this->extension = new PluginAssetExtension($this->assetsManager, new UrlGenerator($routes, new RequestContext()));
    }

    public function testAnAssetAddedTwiceIsOutputOnce(): void
    {
        $this->assetsManager->addStylesheet('plugin', 'OpenStreetMap', 'leaflet/leaflet.css');
        $this->assetsManager->addStylesheet('plugin', 'OpenStreetMap', 'leaflet/leaflet.css');
        $this->assetsManager->addScript('plugin', 'OpenStreetMap', 'leaflet/leaflet.js');
        $this->assetsManager->addScript('plugin', 'OpenStreetMap', 'leaflet/leaflet.js');

        $this->assertSame('<link rel="stylesheet" href="/asset/plugin/OpenStreetMap/leaflet/leaflet.css">', $this->extension->publicHeadContent());
        $this->assertSame('<script src="/asset/plugin/OpenStreetMap/leaflet/leaflet.js"></script>', $this->extension->publicFooterContent());
    }

    public function testAStylesheetAddedAfterTheHeadIsOutputAtTheBottomOfThePage(): void
    {
        $this->assetsManager->addStylesheet('plugin', 'Early', 'early.css');
        $head = $this->extension->publicHeadContent();
        $this->assetsManager->addStylesheet('plugin', 'Late', 'late.css');
        $this->assetsManager->addScript('plugin', 'Late', 'late.js');

        $this->assertSame('<link rel="stylesheet" href="/asset/plugin/Early/early.css">', $head);
        $this->assertSame(
            '<link rel="stylesheet" href="/asset/plugin/Late/late.css"><script src="/asset/plugin/Late/late.js"></script>',
            $this->extension->publicFooterContent()
        );
    }

    public function testAResetManagerHasNoAsset(): void
    {
        $this->assetsManager->addStylesheet('plugin', 'Early', 'early.css');
        $this->assetsManager->addScript('plugin', 'Early', 'early.js');
        $this->assetsManager->reset();

        $this->assertSame('', $this->extension->publicHeadContent());
        $this->assertSame('', $this->extension->publicFooterContent());
    }
}
