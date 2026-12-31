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

namespace App\Tests\Utils;

use App\Utils\RuntimeTranslator;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Translation\Formatter\MessageFormatter;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

class RuntimeTranslatorTest extends KernelTestCase
{
    private const string THEME_CATALOGUE = __DIR__ . '/../fixtures/theme-translations/messages+intl-icu.en_GB.php';

    public function testAThemeMessageOverridesTheMessageOfTheCore(): void
    {
        $translator = $this->getTranslatorWithThemeCatalogue();

        $this->assertSame('Sign out', $translator->trans('Logout', [], 'messages', 'en_GB'));
        $this->assertSame('Sign out', $translator->getCatalogue('en_GB')->get('Logout'));
    }

    public function testTheMessagesOfTheCoreAreKept(): void
    {
        $translator = $this->getTranslatorWithThemeCatalogue();

        $this->assertSame('Hello', $translator->trans('Hello', [], 'messages', 'en_GB'));
    }

    public function testAThemeMessageIsAnIcuMessage(): void
    {
        $translator = $this->getTranslatorWithThemeCatalogue();

        $this->assertSame('Hi john', $translator->trans('Welcome {username}', ['username' => 'john'], 'messages', 'en_GB'));
    }

    public function testAChangedCatalogueIsReadAgain(): void
    {
        $filesystem = new Filesystem();
        $directory = sys_get_temp_dir() . '/' . uniqid('phyxo-translations-', true);
        $catalogue = $directory . '/admin+intl-icu.fr_FR.php';
        $cache = new ArrayAdapter();
        $translate = function (string $text, int $modifiedAt) use ($filesystem, $catalogue, $cache): string {
            $filesystem->dumpFile($catalogue, sprintf("<?php return ['Appearance' => '%s'];", $text));
            touch($catalogue, $modifiedAt);
            // each request is another process: only the cache is kept, not the files that Symfony keeps in memory without opcache
            new ReflectionProperty(PhpFileLoader::class, 'cache')->setValue(null, []);
            $translator = new RuntimeTranslator(new Translator('fr_FR'), $cache, new MessageFormatter());
            $translator->addRuntimeResource('php', $catalogue, 'fr_FR', 'admin');

            return $translator->trans('Appearance', [], 'admin');
        };

        try {
            $this->assertSame('Aspect', $translate('Aspect', 1_000_000));
            $this->assertSame('Apparence', $translate('Apparence', 1_000_060));
        } finally {
            $filesystem->remove($directory);
        }
    }

    private function getTranslatorWithThemeCatalogue(): RuntimeTranslator
    {
        /** @var RuntimeTranslator $translator */
        $translator = static::getContainer()->get(RuntimeTranslator::class);
        $translator->addRuntimeResource('php', self::THEME_CATALOGUE, 'en_GB', 'messages');

        return $translator;
    }
}
