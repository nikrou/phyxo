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
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * An administrator who follows a link or opens a page of another site must not delete anything.
 */
class AdminDeletionTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private int $albumId;
    private int $imageId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $album = $this->createAlbum('Travels');
        $this->albumId = (int) $album->getId();
        $this->imageId = (int) $this->createImage('Lake', [$album])->getId();
        $this->client->loginUser($this->createUser('admin', UserStatusType::ADMIN));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deletedElements(): iterable
    {
        yield 'photo' => ['photo'];
        yield 'album' => ['album'];
    }

    #[DataProvider('deletedElements')]
    public function testALinkDoesNotDelete(string $element): void
    {
        $this->client->request('GET', $this->getDeletionUrl($element));

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertTrue($this->exists($element));
    }

    #[DataProvider('deletedElements')]
    public function testAFormOfAnotherSiteDoesNotDelete(string $element): void
    {
        $this->client->request('POST', $this->getDeletionUrl($element), ['_token' => 'forged']);

        $this->assertTrue($this->exists($element));
        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Invalid security token, please try again');
    }

    public function testAPhotoIsDeletedFromItsPage(): void
    {
        $crawler = $this->client->request('GET', sprintf('/admin/photo/%d', $this->imageId));
        $this->client->submit($crawler->selectButton('delete photo')->form());

        $this->assertResponseRedirects();
        $this->assertFalse($this->exists('photo'));
    }

    public function testAnAlbumIsDeletedFromItsPage(): void
    {
        $crawler = $this->client->request('GET', sprintf('/admin/album/%d/edit', $this->albumId));
        $this->client->submit($crawler->selectButton('delete album')->form());

        $this->assertResponseRedirects('/admin/albums');
        $this->assertFalse($this->exists('album'));
    }

    public function testAnAlbumIsDeletedFromTheList(): void
    {
        $homeId = (int) $this->createAlbum('Home')->getId();

        $crawler = $this->client->request('GET', '/admin/albums');
        $this->client->submit($crawler->filter(sprintf('#album-%d', $this->albumId))->selectButton('delete album')->form());

        $this->assertResponseRedirects('/admin/albums');
        $this->assertFalse($this->exists('album'));
        $this->assertNotNull($this->getEntityManager()->find(Album::class, $homeId));
    }

    private function getDeletionUrl(string $element): string
    {
        return sprintf('/admin/%s/%d/delete', $element, $element === 'photo' ? $this->imageId : $this->albumId);
    }

    private function exists(string $element): bool
    {
        $this->getEntityManager()->clear();

        return $element === 'photo'
            ? $this->getEntityManager()->find(Image::class, $this->imageId) !== null
            : $this->getEntityManager()->find(Album::class, $this->albumId) !== null;
    }
}
