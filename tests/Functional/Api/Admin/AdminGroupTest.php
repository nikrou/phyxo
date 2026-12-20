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

use App\Entity\Group;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use Symfony\Component\HttpFoundation\Response;

class AdminGroupTest extends ApiTestCase
{
    public function testManageGroups(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        [, $token] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN));
        $john = $this->createUser('john');
        $mary = $this->createUser('mary');

        $data = $this->jsonRequest('POST', '/api/admin/groups', $token, ['name' => 'Family', 'isDefault' => true, 'userIds' => [$john->getId()]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertTrue($data['isDefault']);
        $this->assertSame([$john->getId()], $data['userIds']);
        $url = sprintf('/api/admin/groups/%d', $data['id']);

        $this->jsonRequest('POST', '/api/admin/groups', $token, ['name' => 'Friends']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        foreach ([['name' => 'Family'], ['isDefault' => true], ['name' => 'Other', 'userIds' => [999]]] as $body) {
            $this->jsonRequest('POST', '/api/admin/groups', $token, $body);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, (string) json_encode($body));
        }

        $this->assertSame(['Family', 'Friends'], array_column($this->jsonRequest('GET', '/api/admin/groups', $token)['member'], 'name'));
        $this->assertSame(['Friends'], array_column($this->jsonRequest('GET', '/api/admin/groups?name=fri', $token)['member'], 'name'));

        $data = $this->jsonRequest('PATCH', $url, $token, ['userIds' => [$mary->getId()], 'isDefault' => false]);
        $this->assertResponseIsSuccessful();
        $this->assertSame('Family', $data['name']);
        $this->assertFalse($data['isDefault']);
        $this->assertSame([$mary->getId()], $data['userIds']);
        // keeping its own name is not a conflict
        $this->jsonRequest('PATCH', $url, $token, ['name' => 'Family']);
        $this->assertResponseIsSuccessful();
        $this->jsonRequest('PATCH', $url, $token, ['name' => 'Friends']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->jsonRequest('DELETE', $url, $token);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->getEntityManager()->clear();
        $this->assertCount(1, $this->getEntityManager()->getRepository(Group::class)->findAll());
        $this->assertInstanceOf(User::class, $this->getEntityManager()->getRepository(User::class)->find($mary->getId()));
    }
}
