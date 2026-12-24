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
use PHPUnit\Framework\Attributes\DataProvider;
use Plugins\RoutedPlugin\RoutedPlugin;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The plugin tests/fixtures/routed-plugin/RoutedPlugin, loaded by config/services_test.yaml as the plugins of plugins/
 * are by config/services.yaml.
 */
class PluginControllerTest extends WebTestCase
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
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();
        $this->createUser('guest', UserStatusType::GUEST);
    }

    public function testThePagesOfAPluginThatIsNotInstalledAreNotFound(): void
    {
        $this->client->request('GET', '/routed-plugin/map/3');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testThePagesOfAnInactivePluginAreNotFound(): void
    {
        $this->savePlugin(ExtensionStateType::INACTIVE);

        $this->client->request('GET', '/routed-plugin/map/3');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testThePagesOfAnActivePluginAreDisplayed(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);

        $this->client->request('GET', '/routed-plugin/map/3');

        $this->assertResponseIsSuccessful();
        $this->assertSame('map of album 3 at /routed-plugin/map/3', $this->client->getResponse()->getContent());
    }

    public function testTheAdminPagesOfAPluginNeedAnAdministrator(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);

        $this->client->loginUser($this->createUser('john'));
        $this->client->request('GET', '/admin/routed-plugin');
        $this->assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));
        $this->client->request('GET', '/admin/routed-plugin');
        $this->assertResponseIsSuccessful();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function photoPages(): iterable
    {
        yield 'properties' => ['/admin/photo/%d/%d'];
        yield 'center of interest' => ['/admin/photo/%d/coi/%d'];
        yield 'orientation' => ['/admin/photo/%d/rotate/%d'];
    }

    #[DataProvider('photoPages')]
    public function testAPluginAddsATabToThePhotoPagesOfTheAdminArea(string $page): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $album = $this->createAlbum('Travels');
        $image = $this->createImage('Lake', [$album]);
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));

        $crawler = $this->client->request('GET', sprintf($page, $image->getId(), $album->getId()));
        $this->assertResponseIsSuccessful();
        $this->assertSame(
            sprintf('/admin/routed-plugin/photo/%d/%d', $image->getId(), $album->getId()),
            $crawler->filter('a:contains("Location")')->attr('href')
        );

        $this->client->request('GET', sprintf('/admin/routed-plugin/photo/%d/%d', $image->getId(), $album->getId()));
        $this->assertResponseIsSuccessful();
        $this->assertSame('properties, coi, rotate, routed_plugin (selected)', $this->client->getResponse()->getContent());
    }

    public function testTheTabOfAnInactivePluginIsNotShown(): void
    {
        $this->savePlugin(ExtensionStateType::INACTIVE);
        $album = $this->createAlbum('Travels');
        $image = $this->createImage('Lake', [$album]);
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));

        $crawler = $this->client->request('GET', sprintf('/admin/photo/%d/coi/%d', $image->getId(), $album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('a:contains("Location")'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function albumPages(): iterable
    {
        yield 'properties' => ['edit'];
        yield 'photo ranks' => ['sort_order'];
        yield 'permissions' => ['permissions'];
        yield 'notification' => ['notification'];
    }

    #[DataProvider('albumPages')]
    public function testAPluginAddsATabToTheAlbumPagesOfTheAdminArea(string $page): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $travels = $this->createAlbum('Travels');
        $italy = $this->createAlbum('Italy', $travels);
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));

        $crawler = $this->client->request('GET', sprintf('/admin/album/%d/%s/%d', $italy->getId(), $page, $travels->getId()));
        $this->assertResponseIsSuccessful();
        $tabUrl = sprintf('/admin/routed-plugin/album/%d/%d', $italy->getId(), $travels->getId());
        $this->assertSame($tabUrl, $crawler->filter('a:contains("Tracks")')->attr('href'));

        $this->client->request('GET', $tabUrl);
        $this->assertResponseIsSuccessful();
        $this->assertSame('properties, sort_order, permissions, notification, routed_plugin (selected)', $this->client->getResponse()->getContent());
    }

    public function testTheAlbumTabOfAnInactivePluginIsNotShown(): void
    {
        $this->savePlugin(ExtensionStateType::INACTIVE);
        $album = $this->createAlbum('Travels');
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));

        $crawler = $this->client->request('GET', sprintf('/admin/album/%d/edit', $album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('a:contains("Tracks")'));
    }

    public function testAPluginKnowsTheDeletedAlbumsAndTheirSubAlbums(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $travels = $this->createAlbum('Travels');
        $italy = $this->createAlbum('Italy', $travels);
        $this->createAlbum('Home');
        $albumIds = [$travels->getId(), $italy->getId()];
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));

        $crawler = $this->client->request('GET', sprintf('/admin/album/%d/edit', $travels->getId()));
        $this->client->submit($crawler->selectButton('delete album')->form());

        $this->assertResponseRedirects();
        /** @var RoutedPlugin $plugin */
        $plugin = static::getContainer()->get(RoutedPlugin::class);
        $this->assertEqualsCanonicalizing($albumIds, $plugin->deletedAlbumIds);
    }

    public function testAnActivePluginAddsALinkToTheMenu(): void
    {
        $this->insertInstallationConfiguration();
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $album = $this->createAlbum('Travels');
        $this->createImage('Lake', [$album]);

        $crawler = $this->client->request('GET', sprintf('/album/%d', $album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertSame('/routed-plugin/map/0', $crawler->filter('a.dropdown-item:contains("World map")')->attr('href'));
        $this->assertCount(0, $crawler->filter('a:contains("Not the about page")'));
        $this->assertSame('/about', $crawler->filter('a.dropdown-item:contains("About")')->attr('href'));
    }

    public function testAnInactivePluginAddsNoLinkToTheMenu(): void
    {
        $this->insertInstallationConfiguration();
        $this->savePlugin(ExtensionStateType::INACTIVE);
        $album = $this->createAlbum('Travels');
        $this->createImage('Lake', [$album]);

        $crawler = $this->client->request('GET', sprintf('/album/%d', $album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('a:contains("World map")'));
        $this->assertCount(0, $crawler->filter('button:contains("Places")'));
    }

    public function testAnActivePluginAddsADropdownToTheMenu(): void
    {
        $this->insertInstallationConfiguration();
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $album = $this->createAlbum('Travels');
        $this->createImage('Lake', [$album]);

        $crawler = $this->client->request('GET', sprintf('/album/%d', $album->getId()));

        $this->assertResponseIsSuccessful();
        $links = $crawler->filterXPath('//li[button[normalize-space() = "Places"]]//a');
        $this->assertSame(
            [['Lakes & rivers', '/routed-plugin/map/1', 'Photos of lakes'], ['Mountains', '/routed-plugin/map/2', null]],
            $links->each(static fn ($link): array => [$link->text(), $link->attr('href'), $link->attr('title')])
        );
        $this->assertCount(0, $crawler->filter('button:contains("Nowhere")'));
    }

    public function testTheDropdownOfAPluginCanBeMovedOrHiddenInTheAdminArea(): void
    {
        $this->savePlugin(ExtensionStateType::ACTIVE);
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));

        $this->client->request('GET', '/admin/menubar');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#menu_mbRoutedPlugin', 'Places');
        $this->assertSelectorTextContains('#menu_mbRoutedPlugin .menuAuthor', 'RoutedPlugin');
    }

    private function savePlugin(ExtensionStateType $state): void
    {
        $this->getEntityManager()->persist(new Plugin()->setId('RoutedPlugin')->setState($state)->setVersion('0.1.0'));
        $this->getEntityManager()->flush();
    }
}
