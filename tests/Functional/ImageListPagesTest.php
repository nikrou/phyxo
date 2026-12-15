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

use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use DateTime;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Pages listing images outside of albums (most visited, recent, best rated, random): they display the thumbnails
 * of the images the user can see, and only them.
 */
class ImageListPagesTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Image $beach;
    private Image $secret;
    private Image $orphan;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();

        $holidays = $this->createAlbum('Holidays');
        $this->beach = $this->createImage('Beach', [$holidays]);
        // above the privacy level of the user
        $this->secret = $this->createImage('Family secret', [$holidays], UserPrivacyLevelType::FAMILY);
        // in no album
        $this->orphan = $this->createImage('Orphan', []);

        // visited, rated and recent: each image is a candidate for every page
        foreach ([$this->beach, $this->secret, $this->orphan] as $image) {
            $image->setHit(3);
            $image->setRatingScore(4.5);
            $image->setDateAvailable(new DateTime());
        }

        $this->getEntityManager()->flush();

        $this->client->loginUser($this->createVisitor());
    }

    public function testMostVisited(): void
    {
        $this->client->request('GET', '/most_visited');

        $this->assertThumbnails([$this->beach]);
    }

    public function testRecentPictures(): void
    {
        $this->client->request('GET', '/recent_pics');

        $this->assertThumbnails([$this->beach]);
    }

    public function testBestRated(): void
    {
        $this->client->request('GET', '/best_rated');

        $this->assertThumbnails([$this->beach]);
    }

    public function testRandom(): void
    {
        $this->client->request('GET', '/random');

        $this->assertResponseRedirects(sprintf('/list/%d', $this->beach->getId()));
        $this->client->followRedirect();

        $this->assertThumbnails([$this->beach]);
    }

    public function testRandomListOnlyShowsVisibleImages(): void
    {
        // a list given in the url cannot reveal the images the user cannot see
        $this->client->request('GET', sprintf('/list/%d,%d,%d', $this->beach->getId(), $this->secret->getId(), $this->orphan->getId()));

        $this->assertThumbnails([$this->beach]);
    }

    /**
     * @param list<Image> $expected
     */
    private function assertThumbnails(array $expected): void
    {
        $this->assertResponseIsSuccessful();

        $ids = $this->client->getCrawler()->filter('img[data-photo-id]')->each(static fn ($img): int => (int) $img->attr('data-photo-id'));
        $this->assertSame(array_map(static fn (Image $image): ?int => $image->getId(), $expected), $ids);
    }

    private function createVisitor(): User
    {
        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];

        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();

        return UserFactory::new(['username' => 'john'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::NORMAL, 'level' => UserPrivacyLevelType::DEFAULT])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_NORMAL'))
            ->create();
    }
}
