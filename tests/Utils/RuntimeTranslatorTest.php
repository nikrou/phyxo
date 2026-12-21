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
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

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

    private function getTranslatorWithThemeCatalogue(): RuntimeTranslator
    {
        /** @var RuntimeTranslator $translator */
        $translator = static::getContainer()->get(RuntimeTranslator::class);
        $translator->addRuntimeResource('php', self::THEME_CATALOGUE, 'en_GB', 'messages');

        return $translator;
    }
}
