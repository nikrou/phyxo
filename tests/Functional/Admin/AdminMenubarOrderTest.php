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
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminMenubarOrderTest extends WebTestCase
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
        $this->insertInstallationConfiguration();
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $this->client->loginUser($admin);
    }

    /**
     * @return iterable<string, array{array<string, int>}>
     */
    public static function savedOrders(): iterable
    {
        yield 'new installation' => [[]];
        yield 'blocks registered after the last save' => [['mbLinks' => 50, 'mbCategories' => 100]];
    }

    /**
     * @param array<string, int> $savedOrder
     */
    #[DataProvider('savedOrders')]
    public function testSavesTheOrderAndTheHiddenBlocks(array $savedOrder): void
    {
        $conf = static::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $conf->addOrUpdateParam('blk_menubar', $savedOrder, ConfEnum::JSON);
        $form = $this->client->request('GET', '/admin/menubar')->selectButton('Submit')->form();

        $this->client->submit($form, [
            'pos_mbIdentification' => '1',
            'pos_mbMenu' => '2',
            'pos_mbSpecials' => '3',
            'pos_mbTags' => '4',
            'pos_mbCategories' => '5',
            'pos_mbLinks' => '6',
            'hide_mbTags' => 'on',
        ]);

        $this->assertResponseRedirects('/admin/menubar');
        $crawler = $this->client->followRedirect();
        $this->assertSame(
            ['menu_mbIdentification', 'menu_mbMenu', 'menu_mbSpecials', 'menu_mbTags', 'menu_mbCategories', 'menu_mbLinks'],
            $this->blockIds($crawler->filter('.menuLi'))
        );
        $this->assertSame(['menu_mbTags'], $this->blockIds($crawler->filter('.menuLi_hidden')));
    }

    public function testRestoresTheDefaultOrderAndShowsTheHiddenBlocks(): void
    {
        $conf = static::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $crawler = $this->client->request('GET', '/admin/menubar');
        $defaultOrder = $this->blockIds($crawler->filter('.menuLi'));
        $conf->addOrUpdateParam('blk_menubar', ['mbIdentification' => 50, 'mbTags' => -100, 'mbLinks' => 150], ConfEnum::JSON);

        $crawler = $this->client->request('GET', '/admin/menubar');
        $this->assertNotSame($defaultOrder, $this->blockIds($crawler->filter('.menuLi')));
        $this->client->submit($crawler->selectButton('Reset to default values')->form());

        $this->assertResponseRedirects('/admin/menubar');
        $crawler = $this->client->followRedirect();
        $this->assertSame($defaultOrder, $this->blockIds($crawler->filter('.menuLi')));
        $this->assertCount(0, $crawler->filter('.menuLi_hidden'));
    }

    /**
     * @return list<string>
     */
    private function blockIds(Crawler $blocks): array
    {
        return $blocks->each(static fn (Crawler $block): string => (string) $block->attr('id'));
    }
}
