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

namespace App\Tests\Phyxo\Plugin;

use App\Repository\PluginRepository;
use PHPUnit\Framework\TestCase;
use Phyxo\Plugin\Plugins;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Filesystem\Filesystem;

class PluginsTest extends TestCase
{
    use ProphecyTrait;
    final public const string PLUGINS_PATH = __DIR__ . '/../../fixtures/plugins';
    final public const string PLUGINS_DIR = __DIR__ . '/../../tmp/plugins';

    protected function setUp(): void
    {
        $fs = new Filesystem();
        $fs->mkdir(self::PLUGINS_DIR);
    }

    protected function tearDown(): void
    {
        $fs = new Filesystem();
        $fs->remove(self::PLUGINS_DIR);
    }

    private function mirrorToWorkspace(): string
    {
        $workspace = self::PLUGINS_DIR . '/' . md5(random_bytes(15));
        $fs = new Filesystem();
        $fs->mkdir($workspace);
        $fs->mirror(self::PLUGINS_PATH, $workspace);

        return $workspace;
    }

    public function testFsPlugins(): void
    {
        $workspace = $this->mirrorToWorkspace();

        $pluginRepository = $this->prophesize(PluginRepository::class);
        $plugins = new Plugins($pluginRepository->reveal());
        $plugins->setRootPath($workspace);

        $this->assertEquals($this->getLocalPlugins(), $plugins->getFsPlugins());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getLocalPlugins(): array
    {
        return [
            'Plugin1' => [
                'name' => 'A simple plugin',
                'version' => '0.1.0',
                'uri' => 'https://ext.phyxo.net/extension_view.php?eid=10',
                'description' => 'My first plugin',
                'author' => 'Nicolas',
                'author_uri' => 'https://www.nikrou.net/',
                'extension' => '10',
            ],
            'Plugin2' => [
                'name' => 'ZZ Plugin',
                'version' => '1.0.0',
                'uri' => 'https://ext.phyxo.net/extension_view.php?eid=20',
                'description' => 'My second plugin',
                'author' => 'Arthur',
                'extension' => '20',
            ],
            'Plugin3' => [
                'name' => 'My Plugin',
                'version' => '2.1.0',
                'uri' => 'https://ext.phyxo.net/extension_view.php?eid=30',
                'description' => 'Fake description replace by ones in description.txt file',
                'author' => 'Jean',
                'author_uri' => 'https://www.phyxo.net/',
                'extension' => '30',
            ],
            'Plugin4' => [
                'name' => 'Photos Plugin',
                'version' => '3.1.3',
                'uri' => 'https://ext.phyxo.net/extension_view.php?eid=40',
                'description' => 'The best plugin',
                'author' => 'Jean',
                'author_uri' => 'https://www.phyxo.net/',
                'extension' => '40',
            ],
            'plugin_lowercase' => [
                'name' => 'Awesome plugin',
                'version' => '0.4.0',
                'uri' => 'https://ext.phyxo.net/extension_view.php?eid=50',
                'description' => 'Another plugin',
                'author' => 'Momo',
                'author_uri' => 'https://www.momo.net/',
                'extension' => '50',
            ],
        ];
    }
}
