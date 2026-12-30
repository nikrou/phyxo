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

use App\Entity\Album;
use App\Entity\Group;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminAlbumFormsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private int $zooId;
    private int $beachId;
    private int $alpsId;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $guest = $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        foreach ([$guest, $admin] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->persist(new Group()->setName('family'));

        $zoo = $this->createAlbum('Zoo');
        $beach = $this->createAlbum('Beach');
        $alps = $this->createAlbum('Alps', $zoo);
        foreach ([$zoo, $beach, $alps] as $rank => $album) {
            $album->setRank($rank + 1)->setVisible(true)->setCommentable(true);
        }

        $this->createImage('Lion', [$zoo]);
        $this->getEntityManager()->flush();
        [$this->zooId, $this->beachId, $this->alpsId] = [$zoo->getId(), $beach->getId(), $alps->getId()];
        // the collections of the entities kept in memory do not hold the new rows
        $this->getEntityManager()->clear();
        $this->client->loginUser($admin);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function forgedForms(): iterable
    {
        yield 'create' => ['/admin/album/create', ['album_name' => 'Forged']];
        yield 'properties' => ['/admin/album/ZOO/edit', ['submit' => '1', 'name' => 'Forged', 'visible' => 'true']];
        yield 'random representative' => ['/admin/album/ZOO/edit', ['set_random_representant' => '1']];
        yield 'photo order' => ['/admin/album/ZOO/sort_order', ['image_order_choice' => 'rank']];
        yield 'permissions' => ['/admin/album/ZOO/permissions', ['status' => 'private']];
        yield 'notification' => ['/admin/album/ZOO/notification', ['group' => '0', 'mail_content' => 'Forged']];
        yield 'manual album order' => ['/admin/albums/update', ['submitManualOrder' => '1', 'catOrd' => ['ZOO' => '20', 'BEACH' => '10']]];
        yield 'automatic album order' => ['/admin/albums/update', ['submitAutoOrder' => '1', 'order_by' => 'name ASC']];
        yield 'move' => ['/admin/albums/move', ['selection' => ['BEACH'], 'parent' => 'ZOO']];
        foreach (['status', 'lock', 'comments'] as $section) {
            yield 'options, ' . $section => ['/admin/albums/options/' . $section, ['falsify' => '1', 'cat_true' => ['ZOO']]];
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('forgedForms')]
    public function testAFormOfAnotherSiteChangesNothing(string $url, array $data): void
    {
        $ids = ['ZOO' => (string) $this->zooId, 'BEACH' => (string) $this->beachId];
        $data = json_decode(strtr(json_encode($data, JSON_THROW_ON_ERROR), $ids), true, flags: JSON_THROW_ON_ERROR);
        $albums = $this->savedAlbums();

        $this->client->request('POST', strtr($url, $ids), [...$data, '_token' => 'forged', '_csrf_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame($albums, $this->savedAlbums());
    }

    public function testAnAlbumIsCreated(): void
    {
        $this->submit('/admin/albums', 'Create', ['album_name' => 'Desert']);

        $this->assertContains('Desert', array_column($this->savedAlbums(), 'name'));
    }

    public function testThePropertiesOfAnAlbumAreSaved(): void
    {
        $this->submit(sprintf('/admin/album/%d/edit', $this->beachId), 'Save Settings', ['name' => 'Seaside']);

        $this->assertSame('Seaside', $this->savedAlbums()[$this->beachId]['name']);
    }

    public function testTheCommentOfAnAlbumCanBeEmptied(): void
    {
        foreach (['Lions and bears', ''] as $comment) {
            $this->submit(sprintf('/admin/album/%d/edit', $this->zooId), 'submit', ['comment' => $comment]);

            $this->getEntityManager()->clear();
            $this->assertSame($comment, $this->getEntityManager()->find(Album::class, $this->zooId)?->getComment());
        }
    }

    public function testThePermissionsOfAnAlbumAreSaved(): void
    {
        $this->submit(sprintf('/admin/album/%d/permissions', $this->beachId), 'Save Settings', ['status' => Album::STATUS_PRIVATE]);

        $this->assertSame(Album::STATUS_PRIVATE, $this->savedAlbums()[$this->beachId]['status']);
    }

    public function testAnAlbumIsMoved(): void
    {
        $this->submit('/admin/albums/move', 'Submit', ['selection' => [(string) $this->beachId], 'parent' => (string) $this->zooId]);

        $this->assertSame($this->zooId, $this->savedAlbums()[$this->beachId]['parent']);
    }

    public function testThePhotoOrderChosenByTheUserIsSaved(): void
    {
        $url = sprintf('/admin/album/%d/sort_order', $this->zooId);
        $crawler = $this->client->request('GET', $url);
        $data = $crawler->filter('input[name="image_order_choice"]')->closest('form')?->form()->getPhpValues();
        $this->assertIsArray($data);
        unset($data['rank_of_image']);

        $this->client->request('POST', $url, [...$data, 'image_order_choice' => 'user_define', 'image_order' => ['name ASC', '', 'id DESC']]);

        $this->assertResponseRedirects($url);
        $this->assertSame('name ASC,id DESC', $this->savedAlbums()[$this->zooId]['image_order']);
    }

    public function testTheManualOrderOfAlbumsIsSaved(): void
    {
        $this->submit('/admin/albums', 'Save manual order', [sprintf('catOrd[%d]', $this->zooId) => '20', sprintf('catOrd[%d]', $this->beachId) => '10']);

        $this->assertLessThan($this->savedAlbums()[$this->zooId]['rank'], $this->savedAlbums()[$this->beachId]['rank']);
    }

    public function testTheAlbumsOfTheRootAreSortedByName(): void
    {
        $this->submit('/admin/albums', 'Save order', ['order_by' => 'name ASC']);

        $this->assertLessThan($this->savedAlbums()[$this->zooId]['rank'], $this->savedAlbums()[$this->beachId]['rank']);
    }

    #[TestWith(['date_available ASC', false])]
    #[TestWith(['date_available DESC', true])]
    #[TestWith(['date_creation ASC', false])]
    #[TestWith(['date_creation DESC', true])]
    public function testTheAlbumsOfTheRootAreSortedByDate(string $order, bool $beachFirst): void
    {
        // the photo of the zoo is older and has no creation date
        $beach = $this->getEntityManager()->find(Album::class, $this->beachId);
        $this->assertNotNull($beach);
        $this->createImage('Sunset', [$beach])->setDateAvailable(new DateTime('2026-02-01'))->setDateCreation(new DateTime('2020-02-01'));
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        foreach ([false, true] as $recursive) {
            $this->submit('/admin/albums', 'Save order', ['order_by' => $order, 'recursive' => $recursive]);

            $albums = $this->savedAlbums();
            $this->assertSame($beachFirst, $albums[$this->beachId]['rank'] < $albums[$this->zooId]['rank']);
        }
    }

    public function testTheSubAlbumsOfAnAlbumAreSortedByName(): void
    {
        $zoo = $this->getEntityManager()->find(Album::class, $this->zooId);
        $this->assertNotNull($zoo);
        $this->getEntityManager()->find(Album::class, $this->alpsId)?->setRank(2);
        $yard = $this->createAlbum('Yard', $zoo)->setRank(1);
        $this->getEntityManager()->flush();
        $yardId = (int) $yard->getId();
        $this->getEntityManager()->clear();

        $this->submit(sprintf('/admin/albums/%d', $this->zooId), 'Save order', ['order_by' => 'name ASC']);

        $this->assertLessThan($this->savedAlbums()[$yardId]['rank'], $this->savedAlbums()[$this->alpsId]['rank']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function options(): iterable
    {
        yield 'lock' => ['lock', 'visible'];
        yield 'comments' => ['comments', 'commentable'];
    }

    #[DataProvider('options')]
    public function testTheOptionsPagesChangeOnlyTheirOwnOption(string $section, string $field): void
    {
        $beach = $this->getEntityManager()->find(Album::class, $this->beachId);
        $this->assertNotNull($beach);
        $beach->setStatus(Album::STATUS_PRIVATE)->setVisible(false)->setCommentable(false);
        $this->getEntityManager()->flush();
        $this->getEntityManager()->clear();

        $this->submit('/admin/albums/options/' . $section, '«', ['cat_false' => [(string) $this->beachId]]);

        $saved = $this->savedAlbums()[$this->beachId];
        $this->assertSame(Album::STATUS_PRIVATE, $saved['status']);
        $this->assertTrue($saved[$field]);
        $this->assertResponseRedirects('/admin/albums/options/' . $section);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submit(string $page, string $button, array $values): void
    {
        $crawler = $this->client->request('GET', $page);
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton($button)->form(), $values);
        $this->assertResponseRedirects();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function savedAlbums(): array
    {
        $this->getEntityManager()->clear();
        $albums = [];
        foreach ($this->getEntityManager()->getRepository(Album::class)->findBy([], ['id' => 'ASC']) as $album) {
            $albums[(int) $album->getId()] = [
                'name' => $album->getName(),
                'rank' => $album->getRank(),
                'parent' => $album->getParent()?->getId(),
                'status' => $album->getStatus(),
                'visible' => $album->isVisible(),
                'commentable' => $album->isCommentable(),
                'image_order' => $album->getImageOrder(),
                'representative' => $album->getRepresentativePictureId(),
            ];
        }

        return $albums;
    }
}
