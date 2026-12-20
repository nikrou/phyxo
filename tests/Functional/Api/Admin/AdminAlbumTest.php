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

namespace App\Tests\Functional\Api\Admin;

use App\Entity\Album;
use App\Entity\Image;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Travels" with "Mountains" sub-album, and "Family" private album not granted to the administrator.
 */
class AdminAlbumTest extends ApiTestCase
{
    private Album $travels;
    private Album $mountains;
    private Album $family;
    private string $adminToken;
    private string $johnToken;

    protected function setUp(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $john = $this->createUser('john');
        $this->travels = $this->createAlbum('Travels');
        $this->mountains = $this->createAlbum('Mountains', $this->travels);
        $this->family = $this->createAlbum('Family', null, Album::STATUS_PRIVATE);
        $this->createImage('Peak', [$this->mountains]);
        [, $this->adminToken] = $this->createApiToken($admin);
        [, $this->johnToken] = $this->createApiToken($john);
    }

    public function testOnlyAdministrators(): void
    {
        static::createClient()->request('GET', '/api/admin/albums');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        static::createClient()->request('GET', '/api/admin/albums', ['auth_bearer' => $this->johnToken]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        static::createClient()->request('POST', '/api/admin/albums', ['auth_bearer' => $this->johnToken, 'json' => ['name' => 'Hack']]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testListsAllAlbums(): void
    {
        $data = $this->request('GET', '/api/admin/albums');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Travels', 'Travels / Mountains', 'Family'], array_column($data['member'], 'fullName'));
        $this->assertSame([0, 1, 0], array_column($data['member'], 'imageCount'));
        $this->assertSame([[], [$this->travels->getId()], []], array_column($data['member'], 'ancestorIds'));
        $this->assertSame('private', $data['member'][2]['status']);

        $data = $this->request('GET', '/api/admin/albums?parent=0');
        $this->assertSame(['Travels', 'Family'], array_column($data['member'], 'name'));
    }

    public function testCreateAlbum(): void
    {
        $data = $this->request('POST', '/api/admin/albums', ['name' => ' Lakes ', 'parentId' => $this->travels->getId(), 'description' => 'Blue', 'visible' => false]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('Lakes', $data['name']);
        $this->assertSame('Travels / Lakes', $data['fullName']);
        $this->assertSame($this->travels->getId(), $data['parentId']);
        $this->assertFalse($data['visible']);

        // created inside a private album: private too
        $data = $this->request('POST', '/api/admin/albums', ['name' => 'Kids', 'parentId' => $this->family->getId(), 'status' => 'public']);
        $this->assertSame('private', $data['status']);

        $this->request('POST', '/api/admin/albums', ['name' => '  ']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->request('POST', '/api/admin/albums', ['name' => 'Orphan', 'parentId' => 9999]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testUpdateAndMoveAlbum(): void
    {
        $url = sprintf('/api/admin/albums/%d', $this->mountains->getId());

        $data = $this->request('PATCH', $url, ['name' => 'High mountains', 'commentable' => false]);
        $this->assertResponseIsSuccessful();
        $this->assertSame('High mountains', $data['name']);
        $this->assertFalse($data['commentable']);
        $this->assertSame($this->travels->getId(), $data['parentId']);

        $data = $this->request('PATCH', $url, ['parentId' => 0]);
        $this->assertNull($data['parentId']);
        $this->assertSame('High mountains', $data['fullName']);

        // a private parent makes the moved album private
        $data = $this->request('PATCH', $url, ['parentId' => $this->family->getId()]);
        $this->assertSame('Family / High mountains', $data['fullName']);
        $this->assertSame('private', $data['status']);

        $this->request('PATCH', sprintf('/api/admin/albums/%d', $this->family->getId()), ['parentId' => $this->mountains->getId()]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $data = $this->request('PATCH', sprintf('/api/admin/albums/%d', $this->travels->getId()), ['visible' => false]);
        $this->assertFalse($data['visible']);
    }

    public function testRepresentativeImage(): void
    {
        $peak = $this->getEntityManager()->getRepository(Image::class)->findOneBy(['name' => 'Peak']);
        $this->assertInstanceOf(Image::class, $peak);

        $data = $this->request('PATCH', sprintf('/api/admin/albums/%d', $this->travels->getId()), ['representativeImageId' => $peak->getId()]);
        $this->assertSame($peak->getId(), $data['representativeImageId']);

        $this->request('PATCH', sprintf('/api/admin/albums/%d', $this->travels->getId()), ['representativeImageId' => 9999]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testDeleteAlbum(): void
    {
        $this->request('DELETE', sprintf('/api/admin/albums/%d?imageDeletion=no_delete', $this->travels->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->assertSame(['Family'], array_column($this->request('GET', '/api/admin/albums')['member'], 'name'));
        $this->assertCount(1, $this->getEntityManager()->getRepository(Image::class)->findAll());

        $this->request('DELETE', sprintf('/api/admin/albums/%d?imageDeletion=everything', $this->family->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testDeleteAlbumWithItsImages(): void
    {
        $this->createImage('Shared', [$this->mountains, $this->family]);
        $this->createImage('Hill', [$this->travels]);

        $this->request('DELETE', sprintf('/api/admin/albums/%d', $this->travels->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        // the image also in "Family" is kept
        $names = array_map(static fn (Image $image): ?string => $image->getName(), $this->getEntityManager()->getRepository(Image::class)->findAll());
        $this->assertSame(['Shared'], $names);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, ?array $body = null): array
    {
        return $this->jsonRequest($method, $url, $this->adminToken, $body);
    }
}
