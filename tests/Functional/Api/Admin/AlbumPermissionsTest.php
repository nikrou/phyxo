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
use App\Entity\Group;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use DateTime;
use Symfony\Component\HttpFoundation\Response;

class AlbumPermissionsTest extends ApiTestCase
{
    public function testReplacePermissions(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        [, $token] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN));
        $john = $this->createUser('john');
        $mary = $this->createUser('mary');
        $family = new Group();
        $family->setName('Family');
        $family->setLastModified(new DateTime());
        $mary->addGroup($family);
        $this->getEntityManager()->persist($family);

        $public = $this->createAlbum('Public');
        $travels = $this->createAlbum('Travels', status: Album::STATUS_PRIVATE);
        $italy = $this->createAlbum('Italy', $travels, Album::STATUS_PRIVATE);
        $rome = $this->createAlbum('Rome', $italy, Album::STATUS_PRIVATE);
        // empty albums are not shown
        $this->createImage('Colosseum', [$rome]);
        [, $johnToken] = $this->createApiToken($john);
        $url = sprintf('/api/admin/albums/%d/permissions', $italy->getId());

        $data = $this->jsonRequest('PUT', $url, $token, ['userIds' => [$john->getId()], 'groupIds' => [$family->getId()], 'applyToSubAlbums' => true]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([$john->getId()], $data['userIds']);
        $this->assertSame([$family->getId()], $data['groupIds']);
        $this->assertSame([$mary->getId()], $data['groupUserIds']);

        // allowed on the parents, so that the album can be reached, and on the sub-albums when asked
        foreach ([$travels, $rome] as $album) {
            $data = $this->jsonRequest('GET', sprintf('/api/admin/albums/%d/permissions', $album->getId()), $token);
            $this->assertSame([$john->getId()], $data['userIds'], (string) $album->getName());
            $this->assertSame([$family->getId()], $data['groupIds'], (string) $album->getName());
        }

        // the permissions are applied to what users see
        $this->jsonRequest('GET', sprintf('/api/albums/%d', $rome->getId()), $johnToken);
        $this->assertResponseIsSuccessful();

        $data = $this->jsonRequest('PUT', $url, $token, ['userIds' => [$mary->getId()]]);
        $this->assertSame([$mary->getId()], $data['userIds']);
        $this->assertSame([], $data['groupIds']);
        // removed from the sub-albums, kept on the parents
        $data = $this->jsonRequest('GET', sprintf('/api/admin/albums/%d/permissions', $rome->getId()), $token);
        $this->assertSame([], $data['userIds']);
        $this->assertSame([], $data['groupIds']);
        $data = $this->jsonRequest('GET', sprintf('/api/admin/albums/%d/permissions', $travels->getId()), $token);
        $this->assertSame([$john->getId(), $mary->getId()], $data['userIds']);
        $this->jsonRequest('GET', sprintf('/api/albums/%d', $italy->getId()), $johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        foreach ([['userIds' => [999]], ['groupIds' => [999]]] as $body) {
            $this->jsonRequest('PUT', $url, $token, $body);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->jsonRequest('PUT', sprintf('/api/admin/albums/%d/permissions', $public->getId()), $token, ['userIds' => [$john->getId()]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('GET', '/api/admin/albums/999/permissions', $token);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
