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

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\ExtensionTranslationSubscriber;
use App\Services\ActivePlugins;
use App\Services\CurrentTheme;
use App\Utils\RuntimeTranslator;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

class ExtensionTranslationSubscriberTest extends KernelTestCase
{
    use ProphecyTrait;

    private const string EXTENSIONS_DIR = __DIR__ . '/../fixtures/extension-translations';

    public function testTheMessagesOfAnActivePluginAreLoaded(): void
    {
        $translator = $this->loadTranslations(activePlugins: ['Translated'], theme: 'treflez');

        $this->assertSame('Hello from the plugin', $translator->trans('Hello', [], 'messages', 'en_GB'));
        $this->assertSame('Hi john, from the plugin', $translator->trans('Welcome {username}', ['username' => 'john'], 'messages', 'en_GB'));
        $this->assertSame('Settings of the plugin', $translator->trans('Translated settings', [], 'admin', 'en_GB'));
    }

    public function testTheMessagesOfAnInactivePluginAreNotLoaded(): void
    {
        $translator = $this->loadTranslations(activePlugins: [], theme: 'treflez');

        $this->assertSame('Hello', $translator->trans('Hello', [], 'messages', 'en_GB'));
    }

    public function testTheThemeReplacesTheMessagesOfThePlugins(): void
    {
        $translator = $this->loadTranslations(activePlugins: ['Translated'], theme: 'mytheme');

        $this->assertSame('Leave the theme', $translator->trans('Logout', [], 'messages', 'en_GB'));
        $this->assertSame('Hello from the plugin', $translator->trans('Hello', [], 'messages', 'en_GB'));
    }

    /**
     * @param list<string> $activePlugins
     */
    private function loadTranslations(array $activePlugins, string $theme): RuntimeTranslator
    {
        /** @var RuntimeTranslator $translator */
        $translator = static::getContainer()->get(RuntimeTranslator::class);
        $plugins = $this->prophesize(ActivePlugins::class);
        $plugins->getIds()->willReturn($activePlugins);

        $currentTheme = $this->prophesize(CurrentTheme::class);
        $currentTheme->getId(Argument::type(Request::class))->willReturn($theme);

        $subscriber = new ExtensionTranslationSubscriber($translator, $plugins->reveal(), self::EXTENSIONS_DIR . '/plugins', self::EXTENSIONS_DIR . '/themes', 'en_GB', $currentTheme->reveal());

        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $subscriber->loadExtensionTranslation(new RequestEvent(self::$kernel, $request, HttpKernelInterface::MAIN_REQUEST));

        return $translator;
    }
}
