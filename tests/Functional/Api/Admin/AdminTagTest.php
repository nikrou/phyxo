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

use App\Entity\ImageTag;
use App\Entity\Tag;
use App\Entity\TagProposal;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use Symfony\Component\HttpFoundation\Response;

class AdminTagTest extends ApiTestCase
{
    private Tag $nature;
    private string $adminToken;

    protected function setUp(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $album = $this->createAlbum('Travels');
        $peak = $this->createImage('Peak', [$album]);
        $lake = $this->createImage('Lake', [$album]);
        $this->nature = $this->createTag('Nature', [$peak, $lake]);
        $this->createTag('Pending', [$peak], validated: false);
        $this->createTag('Unused', []);
        [, $this->adminToken] = $this->createApiToken($admin);
    }

    public function testListsAllTags(): void
    {
        $data = $this->request('GET', '/api/admin/tags');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Nature', 'Pending', 'Unused'], array_column($data['member'], 'name'));
        $this->assertSame([2, 0, 0], array_column($data['member'], 'imageCount'));

        $this->assertSame(['Unused'], array_column($this->request('GET', '/api/admin/tags?name=use')['member'], 'name'));
    }

    public function testCreateRenameDelete(): void
    {
        $data = $this->request('POST', '/api/admin/tags', ['name' => ' Sea ']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('Sea', $data['name']);
        $this->assertSame(0, $data['imageCount']);

        $this->request('POST', '/api/admin/tags', ['name' => 'Nature']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $url = sprintf('/api/admin/tags/%d', $this->nature->getId());
        $data = $this->request('PATCH', $url, ['name' => 'Landscape']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('Landscape', $data['name']);
        $this->assertSame(2, $data['imageCount']);

        // keeping its own name is not a conflict
        $this->request('PATCH', $url, ['name' => 'Landscape']);
        $this->assertResponseIsSuccessful();
        $this->request('PATCH', $url, ['name' => 'Sea']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->request('DELETE', $url);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->request('GET', $url);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertCount(0, $this->getEntityManager()->getRepository(ImageTag::class)->findAll());
        $this->assertCount(1, $this->getEntityManager()->getRepository(TagProposal::class)->findAll());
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
