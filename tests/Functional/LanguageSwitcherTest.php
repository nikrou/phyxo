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

namespace App\Tests\Functional;

use App\Entity\Language;
use App\Entity\Plugin;
use App\Entity\Theme;
use App\Enum\ExtensionStateType;
use App\Enum\UserStatusType;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The LanguageSwitcher plugin shipped with Phyxo.
 */
class LanguageSwitcherTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English [GB]'));
        $this->getEntityManager()->persist(new Language()->setId('fr_FR')->setName('Français [FR]'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
    }

    public function testTheMenuLinksToThePageInTheOtherLanguages(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $album = $this->createAlbum('Travels');
        $this->createImage('Lake', [$album]);
        $url = sprintf('/album/%d', $album->getId());

        $crawler = $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $menu = $crawler->filterXPath('//li[button[normalize-space() = "Languages"]]');
        $this->assertCount(1, $menu);
        $this->assertSame(['English [GB]', 'Français [FR]'], $menu->filter('a.dropdown-item')->each(static fn ($link): string => $link->text()));

        $this->client->click($menu->selectLink('Français [FR]')->link());
        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSame('fr_FR', $this->client->getRequest()->getLocale());
        $this->assertStringContainsString($url, $this->client->getRequest()->getPathInfo());
    }

    public function testTheMenuShowsAtMostFiveLanguages(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        foreach (['de_DE' => 'Deutsch [DE]', 'es_ES' => 'Español [ES]', 'it_IT' => 'Italiano [IT]', 'pl_PL' => 'Polski [PL]'] as $id => $name) {
            $this->getEntityManager()->persist(new Language()->setId($id)->setName($name));
        }
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/about');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['Deutsch [DE]', 'English [GB]', 'Español [ES]', 'Français [FR]', 'Italiano [IT]'],
            $crawler->filterXPath('//li[button[normalize-space() = "Languages"]]//a')->each(static fn ($link): string => $link->text())
        );
    }

    public function testThereIsNoMenuForASingleLanguage(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $french = $this->getEntityManager()->find(Language::class, 'fr_FR');
        $this->assertNotNull($french);
        $this->getEntityManager()->remove($french);
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/about');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('button:contains("Languages")'));
    }

    public function testAnUnknownLanguageIsIgnored(): void
    {
        $this->client->request('GET', '/about?_locale=../unknown');

        $this->assertResponseIsSuccessful();
        $this->client->request('GET', '/about');
        $this->assertResponseIsSuccessful();
        $this->assertSame('en_GB', $this->client->getRequest()->getLocale());
    }

    public function testAnInactivePluginAddsNoMenu(): void
    {
        $this->savePlugin(ExtensionStateType::INACTIVE);
        $album = $this->createAlbum('Travels');
        $this->createImage('Lake', [$album]);

        $crawler = $this->client->request('GET', sprintf('/album/%d', $album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('button:contains("Languages")'));
    }

    private function savePlugin(ExtensionStateType $state): void
    {
        $this->getEntityManager()->persist(new Plugin()->setId('LanguageSwitcher')->setState($state)->setVersion('0.1.0'));
        $this->getEntityManager()->flush();
    }
}
