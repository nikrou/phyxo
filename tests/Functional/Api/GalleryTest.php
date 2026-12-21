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

use ApiPlatform\Test\Client;
use App\Entity\Album;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read access to albums, images and tags, with the visibility rules of the gallery:
 *  - public "Travels" album, with "Sunset" (everybody) and "Secret" (admins level only), and "Mountains" sub-album with "Peak";
 *  - private "Family" album with "Birthday", granted to john only;
 *  - locked (not visible) "Drafts" album with "Draft", only seen by admins.
 */
class GalleryTest extends ApiTestCase
{
    private Album $travels;
    private Album $mountains;
    private Album $family;
    private Album $drafts;
    private Image $sunset;
    private Image $secret;
    private Image $peak;
    private Image $birthday;
    private Image $draft;
    private Tag $nature;
    private Tag $beach;
    private User $john;
    private User $admin;

    protected function setUp(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $this->john = $this->createUser('john');
        $this->admin = $this->createUser('admin', UserStatusType::ADMIN);
        $this->admin->getUserInfos()->setLevel(UserPrivacyLevelType::ADMINS);
        $this->getEntityManager()->flush();

        $this->travels = $this->createAlbum('Travels');
        $this->mountains = $this->createAlbum('Mountains', $this->travels);
        $this->family = $this->createAlbum('Family', null, Album::STATUS_PRIVATE);
        $this->drafts = $this->createAlbum('Drafts', null, Album::STATUS_PUBLIC, false);

        $this->sunset = $this->createImage('Sunset on the sea', [$this->travels]);
        $this->secret = $this->createImage('Secret', [$this->travels], UserPrivacyLevelType::ADMINS);
        $this->peak = $this->createImage('Peak', [$this->mountains]);
        $this->birthday = $this->createImage('Birthday', [$this->family]);
        $this->draft = $this->createImage('Draft', [$this->drafts]);

        $this->nature = $this->createTag('Nature', [$this->peak, $this->birthday]);
        $this->beach = $this->createTag('Beach', [$this->sunset]);
        $this->createTag('Pending', [$this->sunset], validated: false);

        $this->john->addUserAccess($this->family);
        $this->getEntityManager()->flush();
    }

    public function testGuestOnlySeesPublicAlbums(): void
    {
        $this->assertSame(['Travels', 'Mountains'], $this->getNames('/api/albums'));
        $this->assertSame(['Travels'], $this->getNames('/api/albums?parent=0'));
        $this->assertSame(['Mountains'], $this->getNames(sprintf('/api/albums?parent=%d', $this->travels->getId())));

        static::createClient()->request('GET', sprintf('/api/albums/%d', $this->family->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAlbumCountersAndThumbnailOnlyTakeVisibleImagesIntoAccount(): void
    {
        $this->travels->setRepresentativePictureId($this->secret->getId());
        $this->mountains->setRepresentativePictureId($this->peak->getId());
        $this->getEntityManager()->flush();

        static::createClient()->request('GET', sprintf('/api/albums/%d', $this->travels->getId()));
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            'name' => 'Travels',
            'parentId' => null,
            'imageCount' => 1,
            'totalImageCount' => 2,
            'albumCount' => 1,
            'representativeImageId' => null, // the representative image is above the guest level
            'thumbnailUrl' => null,
        ]);

        $response = static::createClient()->request('GET', sprintf('/api/albums/%d', $this->mountains->getId()));
        $this->assertJsonContains(['parentId' => $this->travels->getId(), 'representativeImageId' => $this->peak->getId()]);
        $this->assertStringContainsString('/media/upload/2026/01/01/peak-th.jpg', (string) $response->toArray()['thumbnailUrl']);
    }

    public function testUserSeesPrivateAlbumGrantedToHim(): void
    {
        $client = static::createClient();
        $client->loginUser($this->john);

        $this->assertSame(['Travels', 'Mountains', 'Family'], $this->getNames('/api/albums', $client));
        $this->assertSame(['Birthday'], $this->getNames(sprintf('/api/images?album=%d', $this->family->getId()), $client));
    }

    public function testGuestOnlySeesImagesOfVisibleAlbumsAndAllowedLevel(): void
    {
        $this->assertSame(['Sunset on the sea', 'Peak'], $this->getNames('/api/images'));

        foreach ([$this->secret, $this->birthday, $this->draft] as $image) {
            static::createClient()->request('GET', sprintf('/api/images/%d', $image->getId()));
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    public function testAdminSeesEverythingButUnauthorizedPrivateAlbums(): void
    {
        [, $plainToken] = $this->createApiToken($this->admin);
        $client = static::createClient(defaultOptions: ['auth_bearer' => $plainToken]);

        $this->assertSame(['Sunset on the sea', 'Secret', 'Peak', 'Draft'], $this->getNames('/api/images', $client));
        $this->assertSame(['Travels', 'Mountains', 'Drafts'], $this->getNames('/api/albums', $client));
    }

    public function testImageDetails(): void
    {
        $response = static::createClient()->request('GET', sprintf('/api/images/%d', $this->sunset->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains([
            '@id' => sprintf('/api/images/%d', $this->sunset->getId()),
            'name' => 'Sunset on the sea',
            'file' => 'sunset_on_the_sea.jpg',
            'width' => 1600,
            'height' => 1200,
            'albumIds' => [$this->travels->getId()],
            'tags' => [['id' => $this->beach->getId(), 'name' => 'Beach']], // not the pending tag
        ]);

        $data = $response->toArray();
        $this->assertStringEndsWith(sprintf('/picture/%d/album/%d', $this->sunset->getId(), $this->travels->getId()), (string) $data['url']);
        $this->assertStringEndsWith('/media/upload/2026/01/01/sunset_on_the_sea-th.jpg', $data['derivatives']['thumb']['url']);
        $this->assertIsInt($data['derivatives']['thumb']['width']);
    }

    public function testImagesOfAnAlbum(): void
    {
        $this->assertSame(['Sunset on the sea'], $this->getNames(sprintf('/api/images?album=%d', $this->travels->getId())));
        $this->assertSame(['Sunset on the sea', 'Peak'], $this->getNames(sprintf('/api/images?album=%d&recursive=true', $this->travels->getId())));

        // images of a forbidden album are not listed
        $this->assertSame([], $this->getNames(sprintf('/api/images?album=%d', $this->family->getId())));
    }

    public function testImagesByTags(): void
    {
        $this->assertSame(['Peak'], $this->getNames(sprintf('/api/images?tags[]=%d', $this->nature->getId())));
        $this->assertSame([], $this->getNames(sprintf('/api/images?tags[]=%d&tags[]=%d', $this->nature->getId(), $this->beach->getId())));
        $this->assertSame(['Sunset on the sea', 'Peak'], $this->getNames(sprintf('/api/images?tags[]=%d&tags[]=%d&tagMode=or', $this->nature->getId(), $this->beach->getId())));
    }

    public function testSearchAndOrder(): void
    {
        $this->assertSame(['Sunset on the sea'], $this->getNames('/api/images?q=SEA+sun'));
        $this->assertSame([], $this->getNames('/api/images?q=%25'));
        $this->assertSame(['Peak', 'Sunset on the sea'], $this->getNames('/api/images?order[name]=asc'));
    }

    public function testPagination(): void
    {
        $response = static::createClient()->request('GET', '/api/images?itemsPerPage=1&page=2');

        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertSame(2, $data['totalItems']);
        $this->assertCount(1, $data['member']);
        $this->assertSame('Peak', $data['member'][0]['name']);
    }

    public function testInvalidParametersAreRejected(): void
    {
        $cases = [
            '/api/images?album=abc' => 'album',
            '/api/images?tags[]=0' => 'tags',
            '/api/images?order[level]=asc' => 'order',
            '/api/images?recursive=maybe' => 'recursive',
            '/api/images?tagMode=xor' => 'tagMode',
            '/api/albums?parent=-1' => 'parent',
        ];
        foreach ($cases as $url => $parameter) {
            static::createClient()->request('GET', $url);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, $url);
            $this->assertJsonContains(['violations' => [['propertyPath' => $parameter]]]);
        }
    }

    public function testApiTokenGivesAccessToMediaOfPrivateAlbums(): void
    {
        $url = '/media/upload/2026/01/01/birthday-th.jpg';
        [, $plainToken] = $this->createApiToken($this->john);

        static::createClient()->request('GET', $url);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        static::createClient()->request('GET', $url, ['auth_bearer' => $plainToken]);
        // allowed: the test gallery has no actual file behind the image
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testGuestOnlySeesTagsOfVisibleImages(): void
    {
        $this->assertSame(['Beach', 'Nature'], $this->getNames('/api/tags'));
        $this->assertSame(['Nature'], $this->getNames('/api/tags?name=atu'));

        static::createClient()->request('GET', sprintf('/api/tags/%d', $this->nature->getId()));
        $this->assertJsonContains(['name' => 'Nature', 'imageCount' => 1]);

        $client = static::createClient();
        $client->loginUser($this->john);
        $client->request('GET', sprintf('/api/tags/%d', $this->nature->getId()));
        $this->assertJsonContains(['imageCount' => 2]);
    }

    /**
     * @return list<string>
     */
    private function getNames(string $url, ?Client $client = null): array
    {
        $response = ($client ?? static::createClient())->request('GET', $url);
        $this->assertResponseIsSuccessful();

        return array_values(array_map(static fn (array $member): string => $member['name'], $response->toArray()['member']));
    }
}
