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

use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\Tag;
use App\Enum\ConfEnum;
use App\Enum\TagPermissionEnum;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use Symfony\Component\HttpFoundation\Response;

class ImageTagsTest extends ApiTestCase
{
    private Image $sunset;
    private Image $secret;
    private Tag $beach;
    private Tag $sea;
    private string $johnToken;

    protected function setUp(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $john = $this->createUser('john');
        $travels = $this->createAlbum('Travels');
        $this->sunset = $this->createImage('Sunset', [$travels]);
        $this->secret = $this->createImage('Secret', [$travels], UserPrivacyLevelType::ADMINS);
        $this->beach = $this->createTag('Beach', [$this->sunset]);
        $this->sea = $this->createTag('Sea', []);
        $this->getEntityManager()->flush();

        [, $this->johnToken] = $this->createApiToken($john);
    }

    public function testReadTags(): void
    {
        $data = $this->jsonRequest('GET', $this->url($this->sunset), $this->johnToken);
        $this->assertResponseIsSuccessful();
        $this->assertSame([['id' => $this->beach->getId(), 'name' => 'Beach', 'pending' => null]], $this->tags($data));
        $this->assertFalse($data['canAdd']);
        $this->assertFalse($data['canDelete']);

        $this->jsonRequest('GET', $this->url($this->secret), $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testChangesNeedThePermissions(): void
    {
        $this->jsonRequest('PUT', $this->url($this->sunset), $this->johnToken, ['tagIds' => [$this->beach->getId(), $this->sea->getId()]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->allow(TagPermissionEnum::WHO_CAN_ADD);
        $this->jsonRequest('PUT', $this->url($this->sunset), $this->johnToken, ['tagIds' => []]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->jsonRequest('PUT', $this->url($this->sunset), null, ['tagIds' => [$this->sea->getId()]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testAddAndDeleteAtOnce(): void
    {
        $this->allow(TagPermissionEnum::WHO_CAN_ADD);
        $this->allow(TagPermissionEnum::WHO_CAN_DELETE);

        $data = $this->jsonRequest('PUT', $this->url($this->sunset), $this->johnToken, ['tagIds' => [$this->sea->getId()], 'newTags' => ['Sunset sky']]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Sea', 'Sunset sky'], array_column($data['tags'], 'name'));
        $this->assertSame([null, null], array_column($data['tags'], 'pending'));
        $this->assertTrue($data['canCreate']);
    }

    public function testChangesWaitingForAnAdministrator(): void
    {
        $this->allow(TagPermissionEnum::WHO_CAN_ADD);
        $this->allow(TagPermissionEnum::WHO_CAN_DELETE);
        $this->setConf(TagPermissionEnum::MODERATE_ADDED->value, true);
        $this->setConf(TagPermissionEnum::MODERATE_DELETED->value, true);

        $data = $this->jsonRequest('PUT', $this->url($this->sunset), $this->johnToken, ['tagIds' => [$this->sea->getId()]]);
        $this->assertResponseIsSuccessful();
        $this->assertSame([['id' => $this->beach->getId(), 'name' => 'Beach', 'pending' => 'delete'], ['id' => $this->sea->getId(), 'name' => 'Sea', 'pending' => 'add']], $this->tags($data));

        $imageTag = $this->getEntityManager()->getRepository(ImageTag::class)->findOneBy(['image' => $this->sunset, 'tag' => $this->sea]);
        $this->assertInstanceOf(ImageTag::class, $imageTag);
        $this->assertFalse($imageTag->isValidated());
    }

    public function testOnlyExistingTags(): void
    {
        $this->allow(TagPermissionEnum::WHO_CAN_ADD);
        $this->setConf(TagPermissionEnum::ADD_EXISTING_ONLY->value, true);

        $data = $this->jsonRequest('PUT', $this->url($this->sunset), $this->johnToken, ['tagIds' => [$this->beach->getId()], 'newTags' => ['Unknown']]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSame('newTags', $data['violations'][0]['propertyPath']);
        $this->assertNull($this->getEntityManager()->getRepository(Tag::class)->findOneBy(['name' => 'Unknown']));

        $this->jsonRequest('PUT', $this->url($this->sunset), $this->johnToken, ['tagIds' => [$this->beach->getId(), 9999]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<array<string, mixed>>
     */
    private function tags(array $data): array
    {
        return array_values(array_map(static fn (array $tag): array => array_diff_key($tag, ['@type' => true]), $data['tags']));
    }

    private function allow(TagPermissionEnum $permission): void
    {
        $this->setConf($permission->value, UserStatusType::NORMAL->value, ConfEnum::STRING);
    }

    private function url(Image $image): string
    {
        return sprintf('/api/images/%d/tags', $image->getId());
    }
}
