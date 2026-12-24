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
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserStatusType;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AlbumOwnImageOrderTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $admin;
    private int $albumId;
    private int $tagId;

    /** @var array<int, string> */
    private array $names = [];

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $guest = $this->createUser('guest', UserStatusType::GUEST);
        $this->admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        foreach ([$guest, $this->admin] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB')->setNbImagePage(15);
        }

        $album = $this->createAlbum('Fruits');
        $other = $this->createAlbum('Others');
        $tagged = null;
        // the ranks differ from the default order (by file name) and from the order by title
        foreach (['Banana' => 3, 'Apple' => 1, 'Cherry' => 2] as $name => $rank) {
            $image = $this->createImage($name, [$album, $other]);
            foreach ($image->getImageAlbums() as $imageAlbum) {
                $imageAlbum->setRank($imageAlbum->getAlbum() === $album ? 4 - $rank : $rank);
            }

            $this->names[(int) $image->getId()] = $name;
            $tagged ??= $image;
        }

        $this->names[(int) $this->createImage('Stone', [$other])->getId()] = 'Stone';
        $this->tagId = (int) $this->createTag('Yellow', [$tagged])->getId();
        $this->getEntityManager()->flush();
        $this->albumId = (int) $album->getId();
        // the collections of the entities kept in memory do not hold the new rows
        $this->getEntityManager()->clear();
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function orders(): iterable
    {
        yield 'default' => ['', ['Apple', 'Banana', 'Cherry']];
        yield 'title, Z to A' => ['name DESC', ['Cherry', 'Banana', 'Apple']];
        yield 'two fields' => ['date_available ASC,id DESC', ['Cherry', 'Apple', 'Banana']];
        yield 'manual' => ['rank ASC', ['Banana', 'Cherry', 'Apple']];
        yield 'unknown field' => ['unknown ASC,name DESC', ['Cherry', 'Banana', 'Apple']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('orders')]
    public function testThePhotosFollowTheOrderOfTheAlbum(string $order, array $expected): void
    {
        $this->setOrder($order);

        $this->client->request('GET', '/album/' . $this->albumId);
        $this->assertSame($expected, $this->displayedPhotos());

        $first = array_search($expected[0], $this->names, true);
        $crawler = $this->client->request('GET', sprintf('/picture/%d/album/%d', $first, $this->albumId));
        $this->assertResponseIsSuccessful();
        $links = $crawler->filter('#thumbnailCarousel a')->each(static fn ($link): string => (string) $link->attr('href'));
        $this->assertSame($expected, array_map(fn (string $link): string => $this->names[(int) preg_replace('~^.*/picture/(\d+)/.*$~', '$1', $link)], $links));
    }

    public function testTheOrderChosenByTheVisitorComesFirst(): void
    {
        $this->setOrder('name DESC');

        $this->client->request('GET', sprintf('/album/%d?order=1', $this->albumId));

        $this->assertSame(['Apple', 'Banana', 'Cherry'], $this->displayedPhotos());
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('orders')]
    public function testTheLinkOfAnAlbumOpensTheBatchManagerOnItsPhotos(string $order, array $expected): void
    {
        $this->setOrder($order);
        $this->client->loginUser($this->admin);
        $link = $this->client->request('GET', sprintf('/admin/album/%d/edit', $this->albumId))->filter('a[href*="/admin/batch/"][href*="album"]');

        $this->client->request('GET', (string) $link->attr('href'));
        $this->assertSame($expected, $this->selectablePhotos());

        // the unit mode uses the filter of the global mode
        $crawler = $this->client->request('GET', '/admin/batch/unit');
        $this->assertResponseIsSuccessful();
        $this->assertSame($expected, $crawler->filter('input[name^="name-"]')->each(static fn ($input): string => (string) $input->attr('value')));
    }

    public function testTheLinkOfATagOpensTheBatchManagerOnItsPhotos(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/batch/global/0/tag/' . $this->tagId);

        $this->assertSame(['Banana'], $this->selectablePhotos());
    }

    public function testTheBatchManagerOfAnUnknownAlbumIsEmpty(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/batch/global/0/album/999999');

        $this->assertSame([], $this->selectablePhotos());
    }

    private function setOrder(string $order): void
    {
        $this->getEntityManager()->find(Album::class, $this->albumId)?->setImageOrder($order);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();
    }

    /**
     * @return list<string>
     */
    private function displayedPhotos(): array
    {
        $this->assertResponseIsSuccessful();
        $ids = $this->client->getCrawler()->filter('img[data-photo-id]')->each(static fn ($img): int => (int) $img->attr('data-photo-id'));

        return array_map(fn (int $id): string => $this->names[$id], $ids);
    }

    /**
     * @return list<string>
     */
    private function selectablePhotos(): array
    {
        $this->assertResponseIsSuccessful();
        $ids = $this->client->getCrawler()->filter('input[name="selection[]"]')->each(static fn ($input): int => (int) $input->attr('value'));

        return array_map(fn (int $id): string => $this->names[$id], $ids);
    }
}
