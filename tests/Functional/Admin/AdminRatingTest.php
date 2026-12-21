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

use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Rate;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminRatingTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testListsRatedPhotosWithTheirThumbnail(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez');
        $admin->getUserInfos()->setLanguage('en_GB');

        // stored as uploaded: './upload/...'
        $peak = $this->createImage('Peak', [$this->createAlbum('Travels')]);
        $rate = new Rate();
        $rate->setUser($this->createUser('john'));
        $rate->setImage($peak);
        $rate->setRate(4);
        $rate->setAnonymousId('');
        $rate->setDate(new DateTime());
        $this->getEntityManager()->persist($rate);
        $this->getEntityManager()->flush();

        $client->loginUser($admin);
        $crawler = $client->request('GET', '/admin/rating');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('img[src$="/admin/media/upload/2026/01/01/peak-th.jpg"]'));
    }

    public function testShowsTheFirstAndTheLastRateOfAUser(): void
    {
        $client = $this->createAdminClient();
        $john = $this->createUser('john');
        $album = $this->createAlbum('Travels');
        // stored oldest first: the page must not rely on the order of the rows
        $this->rate($john, $this->createImage('Peak', [$album]), 2, '2026-01-01 10:00:00');
        $this->rate($john, $this->createImage('Lake', [$album]), 4, '2026-03-01 10:00:00');

        $row = $this->userRows($client->request('GET', '/admin/rating/users?f_min_rates=0'))['john'];

        $this->assertStringContainsString('March 1, 2026', $row->filter('td')->eq(1)->text());
        $this->assertStringContainsString('January 1, 2026', (string) $row->filter('td')->eq(1)->attr('title'));
    }

    public function testNamesTheVisitorsByTheirAnonymousIdOnly(): void
    {
        $client = $this->createAdminClient();
        $peak = $this->createImage('Peak', [$this->createAlbum('Travels')]);
        $this->rate($this->getGuest(), $peak, 3, '2026-01-01 10:00:00', 'abc');
        $this->rate($this->createUser('john'), $peak, 4, '2026-01-02 10:00:00');

        $rows = $this->userRows($client->request('GET', '/admin/rating/users?f_min_rates=0'));

        $this->assertEqualsCanonicalizing(['guest(abc)', 'john'], array_keys($rows));
    }

    public function testSortsTheUsersByTheChosenCriterion(): void
    {
        $client = $this->createAdminClient();
        $album = $this->createAlbum('Travels');
        $jane = $this->createUser('jane');
        foreach (['Peak', 'Lake', 'Forest'] as $i => $name) {
            $this->rate($jane, $this->createImage($name, [$album]), 3, '2026-01-0' . ($i + 1) . ' 10:00:00');
        }
        $this->rate($this->createUser('john'), $this->createImage('River', [$album]), 3, '2026-01-01 10:00:00');

        // 1: number of rates
        $crawler = $client->request('GET', '/admin/rating/users?f_min_rates=0&order_by=1');

        $this->assertSame(['john', 'jane'], array_keys($this->userRows($crawler)));
        $this->assertSame('1', $crawler->filter('#order-by option[selected]')->attr('value'));
    }

    public function testShowsTheDeviationFromTheConsensusOnTheBestRatedPhotos(): void
    {
        $client = $this->createAdminClient();
        $peak = $this->createImage('Peak', [$this->createAlbum('Travels')]);
        $peak->setRatingScore(3.0);
        $this->rate($this->createUser('john'), $peak, 5, '2026-01-01 10:00:00');
        $this->rate($this->createUser('jane'), $peak, 1, '2026-01-02 10:00:00');

        $rows = $this->userRows($client->request('GET', '/admin/rating/users?f_min_rates=0&consensus_top_number=1'));

        // the average of Peak is 3: john is 2 away from it
        $this->assertSame('2', $rows['john']->filter('td')->eq(6)->text());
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

    private function getGuest(): User
    {
        $guest = $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => 'guest']);
        $this->assertInstanceOf(User::class, $guest);

        return $guest;
    }

    private function rate(User $user, Image $image, int $value, string $date, string $anonymousId = ''): void
    {
        $rate = new Rate();
        $rate->setUser($user);
        $rate->setImage($image);
        $rate->setRate($value);
        $rate->setAnonymousId($anonymousId);
        $rate->setDate(new DateTime($date));
        $this->getEntityManager()->persist($rate);
        $this->getEntityManager()->flush();
    }

    /**
     * @return array<string, Crawler>
     */
    private function userRows(Crawler $crawler): array
    {
        $this->assertResponseIsSuccessful();

        $rows = [];
        foreach ($crawler->filter('table tbody tr') as $row) {
            $row = new Crawler($row);
            $rows[$row->filter('td')->first()->text()] = $row;
        }

        return $rows;
    }
}
