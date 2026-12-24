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

use App\Entity\Album;
use App\Entity\Image;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The albums each user can see are in a cache with one row per user and album:
 * a list of albums must not use the row of another user.
 */
class AlbumListPerUserTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Album $holidays;
    private User $john;
    private User $mary;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->insertInstallationConfiguration();
        $this->john = $this->createUser('john');
        $this->mary = $this->createUser('mary');
        foreach ([$this->john, $this->mary] as $user) {
            $user->getUserInfos()->setTheme('treflez');
            $user->getUserInfos()->setRecentPeriod(7);
        }
        $this->mary->getUserInfos()->setLevel(UserPrivacyLevelType::FAMILY);

        $this->holidays = $this->createAlbum('Holidays');
        $beach = $this->createRecentImage('Beach', [$this->holidays]);
        $this->holidays->setRepresentativePictureId($beach->getId());

        $summer = $this->createAlbum('Summer', $this->holidays);
        $summer->setRepresentativePictureId($this->createRecentImage('Sun', [$summer])->getId());

        $family = $this->createAlbum('Family', $this->holidays);
        $family->setRepresentativePictureId($this->createRecentImage('Secret', [$family], UserPrivacyLevelType::FAMILY)->getId());

        $party = $this->createAlbum('Party', $this->holidays, Album::STATUS_PRIVATE);
        $party->addUserAccess($this->mary);
        // John sees this photo in Holidays, but must not learn that it is in Party too
        $this->createRecentImage('Dance', [$this->holidays, $party]);
        $party->setRepresentativePictureId($beach->getId());

        $wedding = $this->createAlbum('Wedding', null, Album::STATUS_PRIVATE);
        $wedding->addUserAccess($this->mary);
        $wedding->setRepresentativePictureId($beach->getId());
        $this->createImage('Cake', [$wedding]);

        $this->getEntityManager()->flush();
    }

    /**
     * @return iterable<string, array{string, list<string>, list<string>}>
     */
    public static function providePages(): iterable
    {
        yield 'sub-albums' => ['/album/%d', ['Family', 'Party', 'Summer'], ['Summer']];
        yield 'top-level albums' => ['/albums', ['Holidays', 'Wedding'], ['Holidays']];
        yield 'recent albums' => ['/recent_albums', ['Family', 'Holidays', 'Party', 'Summer'], ['Holidays', 'Summer']];
    }

    /**
     * @param list<string> $albumsOfMary
     * @param list<string> $albumsOfJohn
     */
    #[DataProvider('providePages')]
    public function testEachUserOnlySeesTheirAlbums(string $page, array $albumsOfMary, array $albumsOfJohn): void
    {
        $url = sprintf($page, $this->holidays->getId());

        $this->assertSame($albumsOfMary, $this->getListedAlbums($this->mary, $url));
        $this->assertSame($albumsOfJohn, $this->getListedAlbums($this->john, $url));
        $this->assertSame($albumsOfMary, $this->getListedAlbums($this->mary, $url));
    }

    public function testTheMenuCountsThePhotosOfTheUser(): void
    {
        $url = sprintf('/album/%d', $this->holidays->getId());

        // Beach and Dance in Holidays, then Sun, Secret and Dance in the sub-albums
        $this->assertSame('5', $this->getMenuCount($this->mary, $url));
        $this->assertSame('3', $this->getMenuCount($this->john, $url));
        $this->assertSame('5', $this->getMenuCount($this->mary, $url));
        $this->assertSame('3', $this->getMenuCount($this->john, $url));
    }

    private function getMenuCount(User $user, string $url): string
    {
        $this->getEntityManager()->clear();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return trim($crawler->filter(sprintf('#categoriesDropdownMenu a[href$="%s"] .badge', $url))->text());
    }

    /**
     * @return list<string>
     */
    private function getListedAlbums(User $user, string $url): array
    {
        // like a real request, which starts with no entity in memory
        $this->getEntityManager()->clear();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();

        $names = array_values(array_unique($crawler->filter('[data-testid="album-name"]')->each(static fn ($node): string => trim($node->text()))));
        sort($names);

        return $names;
    }

    /**
     * @param list<Album> $albums
     */
    private function createRecentImage(string $name, array $albums, UserPrivacyLevelType $level = UserPrivacyLevelType::DEFAULT): Image
    {
        $image = $this->createImage($name, $albums, $level);
        $image->setDateAvailable(new DateTime('-1 hour'));

        return $image;
    }
}
