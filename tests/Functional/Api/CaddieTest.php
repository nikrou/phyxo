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

use App\Entity\Caddie;
use App\Enum\UserStatusType;
use App\Repository\CaddieRepository;
use App\Tests\Factory\ImageFactory;
use Symfony\Component\HttpFoundation\Response;

class CaddieTest extends ApiTestCase
{
    public function testAdminCanAddImagesToCaddie(): void
    {
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $images = ImageFactory::createMany(2);
        $client = static::createClient();
        $client->loginUser($admin);

        $client->request('POST', '/api/admin/caddie/images', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['imageIds' => [$images[0]->getId(), $images[1]->getId()]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        /** @var CaddieRepository $caddieRepository */
        $caddieRepository = static::getContainer()->get(CaddieRepository::class);
        $imageIds = array_map(static fn (Caddie $caddie): ?int => $caddie->getImage()?->getId(), $caddieRepository->findBy(['user' => $admin->getId()]));
        sort($imageIds);
        $this->assertSame([$images[0]->getId(), $images[1]->getId()], $imageIds);
    }

    public function testAdminCanUseAnApiToken(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN));
        $image = ImageFactory::createOne();

        static::createClient()->request('POST', '/api/admin/caddie/images', ['auth_bearer' => $plainToken, 'json' => ['imageIds' => [$image->getId()]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testNormalUserCannotUseCaddie(): void
    {
        $image = ImageFactory::createOne();
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('POST', '/api/admin/caddie/images', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['imageIds' => [$image->getId()]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testImageIdsAreValidated(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser('admin', UserStatusType::ADMIN));

        $client->request('POST', '/api/admin/caddie/images', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['imageIds' => ['abc', -1]]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
