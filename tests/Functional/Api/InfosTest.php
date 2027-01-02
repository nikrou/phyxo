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

namespace App\Tests\Functional\Api;

use App\Enum\UserStatusType;
use Symfony\Component\HttpFoundation\Response;

class InfosTest extends ApiTestCase
{
    public function testVersionIsPublic(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);

        $response = static::createClient()->request('GET', '/api/version');
        $this->assertResponseIsSuccessful();
        $this->assertSame(static::getContainer()->getParameter('core_version'), $response->toArray()['version']);
    }

    public function testInfosAreForAdministrators(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $john = $this->createUser('john');
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $album = $this->createAlbum('Travels');
        $this->createImage('Sunset', [$album]);
        $this->createImage('Peak', [$album]);
        [, $johnToken] = $this->createApiToken($john);
        [, $adminToken] = $this->createApiToken($admin);

        static::createClient()->request('GET', '/api/admin/infos');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        static::createClient()->request('GET', '/api/admin/infos', ['auth_bearer' => $johnToken]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $response = static::createClient()->request('GET', '/api/admin/infos', ['auth_bearer' => $adminToken]);
        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertSame(2, $data['nbImages']);
        $this->assertSame(1, $data['nbAlbums']);
        $this->assertSame(2, $data['nbImageAlbums']);
        $this->assertSame(3, $data['nbUsers']);
        $this->assertSame(0, $data['nbUnvalidatedComments']);
        $this->assertNotNull($data['firstDate']);
    }
}
