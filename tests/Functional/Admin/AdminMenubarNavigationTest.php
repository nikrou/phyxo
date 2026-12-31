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

namespace App\Tests\Functional\Admin;

use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminMenubarNavigationTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testGroupsTheEntriesByTask(): void
    {
        $crawler = $this->createAdminClient()->request('GET', '/admin/menubar_navigation');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['Dashboard', 'Content', 'Moderation', 'Users', 'Appearance', 'Extensions', 'Settings', 'System'],
            $crawler->filter('ul.accordion > li > a')->each(fn (Crawler $link): string => trim($link->text()))
        );
        $this->assertSame(['/admin/themes', '/admin/menubar'], $this->linksOfGroup($crawler, 'appearance'));
        $this->assertSame(['/admin/plugins', '/admin/languages'], $this->linksOfGroup($crawler, 'extensions'));
        $this->assertSame(
            [
                '/admin/configuration',
                '/admin/configuration/sizes',
                '/admin/configuration/watermark',
                '/admin/configuration/display',
                '/admin/configuration/comments',
                '/admin/configuration/default',
            ],
            $this->linksOfGroup($crawler, 'settings')
        );
    }

    public function testModerationShowsWhatWaitsForValidation(): void
    {
        $client = $this->createAdminClient();
        $this->insertInstallationConfiguration();
        $this->createTag('Sunset', [$this->createImage('Peak', [$this->createAlbum('Travels')])], validated: false);

        $crawler = $client->request('GET', '/admin/menubar_navigation');

        $this->assertSame(['/admin/comments', '/admin/tags/pending', '/admin/rating'], $this->linksOfGroup($crawler, 'moderation'));
        $this->assertSame('1', $crawler->filter('ul.accordion > li > a .counter')->text());
        $this->assertSame('1', $crawler->filter('#child-moderation a[href="/admin/tags/pending"] .counter')->text());
    }

    public function testPendingTagsArePartOfModerationOnly(): void
    {
        $client = $this->createAdminClient();

        $crawler = $client->request('GET', '/admin/tags');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('.nav-tabs a[href="/admin/tags/pending"]'));

        $crawler = $client->request('GET', '/admin/tags/pending');
        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('.nav-tabs'));
        $this->assertSame(['Moderation', 'Pending tags'], $crawler->filter('.breadcrumb-item')->slice(-2)->each(fn (Crawler $item): string => trim($item->text())));
    }

    /**
     * @return list<string>
     */
    private function linksOfGroup(Crawler $crawler, string $group): array
    {
        return array_map(
            static fn (string $href): string => (string) parse_url($href, PHP_URL_PATH),
            $crawler->filter('#child-' . $group . ' a')->each(fn (Crawler $link): string => (string) $link->attr('href'))
        );
    }

    private function createAdminClient(): KernelBrowser
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez');
        $admin->getUserInfos()->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        return $client;
    }
}
