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
use App\Entity\Rate;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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
}
