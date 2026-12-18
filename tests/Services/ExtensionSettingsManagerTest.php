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

namespace App\Tests\Services;

use App\Enum\ConfEnum;
use App\Enum\ExtensionType;
use App\Services\AssetsManager;
use App\Services\ExtensionSettingsManager;
use App\Twig\ThemeLoader;
use Override;
use Phyxo\Conf;
use Phyxo\Extension\AbstractExtensionSettings;
use Phyxo\Extension\AbstractPlugin;
use Phyxo\Extension\AbstractTheme;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Themes\treflez\TreflezSettings;
use Zenstruck\Foundry\Test\ResetDatabase;

class ExtensionSettingsManagerTest extends KernelTestCase
{
    use ResetDatabase;

    private Conf $conf;

    #[Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $conf = self::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $this->conf = $conf;
    }

    public function testThemeWithoutSettingsOrUnknownThemeHasNoSettings(): void
    {
        $manager = $this->createManager(['plain' => new PlainTheme()]);

        $this->assertFalse($manager->hasSettings(ExtensionType::THEME, 'plain'));
        $this->assertNull($manager->load(ExtensionType::THEME, 'plain'));
        $this->assertNull($manager->getExtension(ExtensionType::THEME, 'unknown'));
        $this->assertNull($manager->load(ExtensionType::THEME, 'unknown'));
    }

    public function testDefaultValuesWhenNothingIsStored(): void
    {
        $settings = $this->createManager()->load(ExtensionType::THEME, 'example');

        $this->assertEquals(new ExampleSettings(), $settings);
    }

    public function testStoredValuesAreCompletedByDefaultsAndInvalidOnesAreReset(): void
    {
        $this->conf->addOrUpdateParam('theme_example', ['version' => 2, 'values' => [
            'layout' => 'unknown-layout',
            'columns' => 'not a number',
            'title' => 'My gallery',
            'removed_option' => true,
        ]], ConfEnum::JSON);

        $settings = $this->createManager()->load(ExtensionType::THEME, 'example');

        $this->assertInstanceOf(ExampleSettings::class, $settings);
        $this->assertSame('grid', $settings->layout);
        $this->assertSame(4, $settings->columns);
        $this->assertSame('My gallery', $settings->title);
        $this->assertTrue($settings->captions);
    }

    public function testOlderSettingsAreMigrated(): void
    {
        $this->conf->addOrUpdateParam('theme_example', ['version' => 1, 'values' => ['nb_columns' => 6]], ConfEnum::JSON);

        $settings = $this->createManager()->load(ExtensionType::THEME, 'example');

        $this->assertInstanceOf(ExampleSettings::class, $settings);
        $this->assertSame(6, $settings->columns);
    }

    public function testSettingsAreSavedWithTheirVersion(): void
    {
        $manager = $this->createManager();
        $settings = new ExampleSettings();
        $settings->title = 'Saved';

        $manager->save(ExtensionType::THEME, 'example', $settings);

        $this->assertSame(
            ['version' => 2, 'values' => ['layout' => 'grid', 'columns' => 4, 'title' => 'Saved', 'captions' => true]],
            $this->conf['theme_example']
        );
        $this->assertEquals($settings, $manager->load(ExtensionType::THEME, 'example'));
    }

    public function testTreflezSettingsStoredBeforeVersioningAreReadThenReplaced(): void
    {
        $this->conf->addOrUpdateParam('treflez', [
            'fluid_width' => true,
            'page_header' => 'fancy',
            'page_header_image' => null,
            'picture_info' => 'removed-position',
            'social_google_plus' => true,
        ], ConfEnum::JSON);
        $manager = self::getContainer()->get(ExtensionSettingsManager::class);
        $this->assertInstanceOf(ExtensionSettingsManager::class, $manager);

        $settings = $manager->load(ExtensionType::THEME, 'treflez');

        $this->assertInstanceOf(TreflezSettings::class, $settings);
        $this->assertTrue($settings->fluid_width);
        $this->assertSame('fancy', $settings->page_header);
        $this->assertSame('', $settings->page_header_image);
        $this->assertSame('cards', $settings->picture_info);

        $manager->save(ExtensionType::THEME, 'treflez', $settings);

        $this->assertFalse(isset($this->conf['treflez']));
        $this->assertIsArray($this->conf['theme_treflez']);
    }

    public function testSettingsOfADeletedThemeAreRemoved(): void
    {
        $manager = $this->createManager();
        $manager->save(ExtensionType::THEME, 'example', new ExampleSettings());

        ExtensionSettingsManager::deleteFromConf($this->conf, ExtensionType::THEME, 'example');

        $this->assertFalse(isset($this->conf['theme_example']));
    }

    public function testPluginSettingsAreStoredApartFromThemeSettings(): void
    {
        $plugin = new ExamplePlugin($this->createStub(AssetsManager::class), $this->createStub(ThemeLoader::class));
        $manager = $this->createManager(plugins: ['example' => $plugin]);
        $this->assertTrue($manager->hasSettings(ExtensionType::PLUGIN, 'example'));
        $this->assertNull($manager->load(ExtensionType::PLUGIN, 'unknown'));

        $settings = new ExampleSettings();
        $settings->columns = 2;
        $manager->save(ExtensionType::PLUGIN, 'example', $settings);

        $this->assertEquals($settings, $manager->load(ExtensionType::PLUGIN, 'example'));
        $this->assertEquals(new ExampleSettings(), $manager->load(ExtensionType::THEME, 'example'));
        $this->assertIsArray($this->conf['plugin_example']);

        ExtensionSettingsManager::deleteFromConf($this->conf, ExtensionType::PLUGIN, 'example');
        $this->assertFalse(isset($this->conf['plugin_example']));
    }

    /**
     * @param array<string, AbstractTheme>  $themes
     * @param array<string, AbstractPlugin> $plugins
     */
    private function createManager(array $themes = ['example' => new ExampleTheme()], array $plugins = []): ExtensionSettingsManager
    {
        $serializer = self::getContainer()->get('serializer');
        $this->assertInstanceOf(NormalizerInterface::class, $serializer);
        $this->assertInstanceOf(DenormalizerInterface::class, $serializer);
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $this->assertInstanceOf(ValidatorInterface::class, $validator);

        return new ExtensionSettingsManager(
            new ServiceLocator(array_map(static fn (AbstractTheme $theme): callable => static fn (): AbstractTheme => $theme, $themes)),
            new ServiceLocator(array_map(static fn (AbstractPlugin $plugin): callable => static fn (): AbstractPlugin => $plugin, $plugins)),
            $this->conf,
            $serializer,
            $validator
        );
    }
}

class ExampleSettings extends AbstractExtensionSettings
{
    public const int VERSION = 2;

    #[Assert\Choice(choices: ['grid', 'list'])]
    public string $layout = 'grid';

    #[Assert\Range(min: 1, max: 6)]
    public int $columns = 4;

    public string $title = '';

    public bool $captions = true;

    #[Override]
    public static function migrate(array $values, int $fromVersion): array
    {
        if ($fromVersion < 2 && isset($values['nb_columns'])) {
            $values['columns'] = $values['nb_columns'];
            unset($values['nb_columns']);
        }

        return $values;
    }
}

class ExampleTheme extends AbstractTheme
{
    #[Override]
    public function getSettingsClass(): string
    {
        return ExampleSettings::class;
    }
}

class PlainTheme extends AbstractTheme
{
}

class ExamplePlugin extends AbstractPlugin
{
    #[Override]
    public function getSettingsClass(): string
    {
        return ExampleSettings::class;
    }
}
