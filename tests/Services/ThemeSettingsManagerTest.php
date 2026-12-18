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
use App\Services\ThemeSettingsManager;
use Override;
use Phyxo\Conf;
use Phyxo\Extension\AbstractTheme;
use Phyxo\Extension\AbstractThemeSettings;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Themes\treflez\TreflezSettings;
use Zenstruck\Foundry\Test\ResetDatabase;

class ThemeSettingsManagerTest extends KernelTestCase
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

        $this->assertFalse($manager->hasSettings('plain'));
        $this->assertNull($manager->load('plain'));
        $this->assertNull($manager->getTheme('unknown'));
        $this->assertNull($manager->load('unknown'));
    }

    public function testDefaultValuesWhenNothingIsStored(): void
    {
        $settings = $this->createManager()->load('example');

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

        $settings = $this->createManager()->load('example');

        $this->assertInstanceOf(ExampleSettings::class, $settings);
        $this->assertSame('grid', $settings->layout);
        $this->assertSame(4, $settings->columns);
        $this->assertSame('My gallery', $settings->title);
        $this->assertTrue($settings->captions);
    }

    public function testOlderSettingsAreMigrated(): void
    {
        $this->conf->addOrUpdateParam('theme_example', ['version' => 1, 'values' => ['nb_columns' => 6]], ConfEnum::JSON);

        $settings = $this->createManager()->load('example');

        $this->assertInstanceOf(ExampleSettings::class, $settings);
        $this->assertSame(6, $settings->columns);
    }

    public function testSettingsAreSavedWithTheirVersion(): void
    {
        $manager = $this->createManager();
        $settings = new ExampleSettings();
        $settings->title = 'Saved';

        $manager->save('example', $settings);

        $this->assertSame(
            ['version' => 2, 'values' => ['layout' => 'grid', 'columns' => 4, 'title' => 'Saved', 'captions' => true]],
            $this->conf['theme_example']
        );
        $this->assertEquals($settings, $manager->load('example'));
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
        $manager = self::getContainer()->get(ThemeSettingsManager::class);
        $this->assertInstanceOf(ThemeSettingsManager::class, $manager);

        $settings = $manager->load('treflez');

        $this->assertInstanceOf(TreflezSettings::class, $settings);
        $this->assertTrue($settings->fluid_width);
        $this->assertSame('fancy', $settings->page_header);
        $this->assertSame('', $settings->page_header_image);
        $this->assertSame('cards', $settings->picture_info);

        $manager->save('treflez', $settings);

        $this->assertFalse(isset($this->conf['treflez']));
        $this->assertIsArray($this->conf['theme_treflez']);
    }

    public function testSettingsOfADeletedThemeAreRemoved(): void
    {
        $manager = $this->createManager();
        $manager->save('example', new ExampleSettings());

        ThemeSettingsManager::deleteFromConf($this->conf, 'example');

        $this->assertFalse(isset($this->conf['theme_example']));
    }

    /**
     * @param array<string, AbstractTheme> $themes
     */
    private function createManager(array $themes = ['example' => new ExampleTheme()]): ThemeSettingsManager
    {
        $serializer = self::getContainer()->get('serializer');
        $this->assertInstanceOf(NormalizerInterface::class, $serializer);
        $this->assertInstanceOf(DenormalizerInterface::class, $serializer);
        $validator = self::getContainer()->get(ValidatorInterface::class);
        $this->assertInstanceOf(ValidatorInterface::class, $validator);

        return new ThemeSettingsManager(
            new ServiceLocator(array_map(static fn (AbstractTheme $theme): callable => static fn (): AbstractTheme => $theme, $themes)),
            $this->conf,
            $serializer,
            $validator
        );
    }
}

class ExampleSettings extends AbstractThemeSettings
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
