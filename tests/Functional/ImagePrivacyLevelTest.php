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

namespace App\Tests\Functional;

use App\Entity\Album;
use App\Entity\Favorite;
use App\Entity\Image;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Files and page of an image above the user's privacy level must not be served, even through a visible album.
 */
class ImagePrivacyLevelTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Album $holidays;
    private Image $secret;
    private User $mary;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->createUser('guest', UserStatusType::GUEST);
        $this->mary = $this->createUser('mary');
        $this->mary->getUserInfos()->setLevel(UserPrivacyLevelType::FAMILY);
        $this->holidays = $this->createAlbum('Holidays');
        // a visible image, so that the album itself is not forbidden to the guest for being empty
        $this->createImage('Beach', [$this->holidays]);
        $this->secret = $this->createImage('Secret', [$this->holidays], UserPrivacyLevelType::FAMILY);
        $this->getEntityManager()->flush();
    }

    public function testDerivativeIsNotServedToUserBelowTheLevel(): void
    {
        $this->client->request('GET', '/media/upload/2026/01/01/secret-th.jpg');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->loginUser($this->mary);
        $this->client->request('GET', '/media/upload/2026/01/01/secret-th.jpg');
        // allowed: the test gallery has no actual file behind the image
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testOriginalIsNotServedToUserBelowTheLevel(): void
    {
        $this->client->request('GET', '/media/upload/2026/01/01/secret.jpg');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', sprintf('/download/%d', $this->secret->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testPicturePageIsNotShownToUserBelowTheLevel(): void
    {
        $this->client->request('GET', sprintf('/picture/%d/album/%d', $this->secret->getId(), $this->holidays->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/media/upload/2026/01/01/beach-th.jpg');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND); // visible: only the file is missing
    }

    public function testAnImageCanBeAddedToFavoritesOnlyByAUserWhoSeesIt(): void
    {
        $john = $this->createUser('john');

        $this->client->loginUser($john);
        $this->client->request('GET', sprintf('/add-to-favorites/%d', $this->secret->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertSame(0, $this->getEntityManager()->getRepository(Favorite::class)->count([]));

        $this->client->loginUser($this->mary);
        $this->client->request('GET', sprintf('/add-to-favorites/%d', $this->secret->getId()));
        $this->assertResponseRedirects('/favorites');
        $this->assertSame(1, $this->getEntityManager()->getRepository(Favorite::class)->count([]));
    }
}
