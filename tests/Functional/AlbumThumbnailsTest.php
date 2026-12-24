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
use App\Entity\Image;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The thumbnail of an album must be a photo the user can see: otherwise another photo of the album replaces it,
 * for this user only.
 */
class AlbumThumbnailsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $john;
    private User $mary;
    private Album $travels;
    private Album $holidays;
    private Album $private;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->insertInstallationConfiguration();
        $this->john = $this->createUser('john');
        $this->mary = $this->createUser('mary');
        foreach ([$this->john, $this->mary] as $user) {
            $user->getUserInfos()->setTheme('treflez');
        }
        $this->mary->getUserInfos()->setLevel(UserPrivacyLevelType::FAMILY);

        $this->travels = $this->createAlbum('Travels');
        $this->holidays = $this->createAlbum('Holidays', $this->travels);
        $this->private = $this->createAlbum('Private', $this->holidays, Album::STATUS_PRIVATE);
        $this->private->addUserAccess($this->mary);
        $this->createImage('Beach', [$this->holidays]);
        $this->getEntityManager()->flush();
    }

    public function testAPhotoOfAForbiddenSubAlbumIsReplaced(): void
    {
        $this->setThumbnail($this->holidays, $this->createImage('Hidden', [$this->private]));

        $this->assertThumbnails(['beach'], $this->john);
        $this->assertThumbnails(['hidden'], $this->mary);
    }

    public function testAPhotoAlsoInAnAllowedAlbumIsKept(): void
    {
        $this->setThumbnail($this->holidays, $this->createImage('Shared', [$this->private, $this->holidays]));

        $this->assertThumbnails(['shared'], $this->john);
    }

    public function testAPhotoAboveThePrivacyLevelIsReplacedByOneTheUserCanSee(): void
    {
        $this->setThumbnail($this->holidays, $this->createImage('Secret', [$this->holidays], UserPrivacyLevelType::FAMILY));
        // many of them: a random photo taken without looking at the levels would almost always be one of these
        for ($i = 0; $i < 30; $i++) {
            $this->createImage('Secret' . $i, [$this->holidays], UserPrivacyLevelType::FAMILY);
        }

        $this->assertThumbnails(['beach'], $this->john);
        $this->assertThumbnails(['secret'], $this->mary);
    }

    public function testAnAlbumIsListedWhenItsNewThumbnailIsTheOneOfAnotherAlbum(): void
    {
        $beach = $this->getEntityManager()->getRepository(Image::class)->findOneBy(['name' => 'Beach']);
        $this->assertInstanceOf(Image::class, $beach);
        $this->setThumbnail($this->holidays, $this->createImage('Hidden', [$this->private]));
        $this->setThumbnail($this->createAlbum('Summer', $this->travels), $beach);
        $summer = $this->getEntityManager()->getRepository(Album::class)->findOneBy(['name' => 'Summer']);
        $this->assertInstanceOf(Album::class, $summer);
        $this->createImage('Sun', [$summer]);

        $this->assertThumbnails(['beach', 'beach'], $this->john);
    }

    private function setThumbnail(Album $album, Image $image): void
    {
        $album->setRepresentativePictureId($image->getId());
        $this->getEntityManager()->flush();
    }

    /**
     * On two pages in a row: the second one reads the thumbnail kept in the cache of the user.
     *
     * @param list<string> $expected names of the files, without extension
     */
    private function assertThumbnails(array $expected, User $user): void
    {
        $chosenThumbnail = $this->getStoredThumbnail();
        for ($page = 1; $page <= 2; $page++) {
            $this->getEntityManager()->clear();
            $this->client->loginUser($user);
            $crawler = $this->client->request('GET', sprintf('/album/%d', $this->travels->getId()));
            $this->assertResponseIsSuccessful();
            $files = $crawler->filter('img.card-img-top, img.card-img-left')->each(
                static fn ($img): string => (string) preg_replace('#^.*/(\w+)-\w+\.jpg.*$#', '$1', (string) $img->attr('src'))
            );
            $this->assertSame($expected, $files);
            $this->assertSame($chosenThumbnail, $this->getStoredThumbnail(), 'the thumbnail chosen for the album must not change');
        }
    }

    private function getStoredThumbnail(): int
    {
        return (int) $this->getEntityManager()->createQueryBuilder()
            ->select('a.representative_picture_id')
            ->from(Album::class, 'a')
            ->where('a.id = :album')
            ->setParameter('album', $this->holidays->getId())
            ->getQuery()
            ->getSingleScalarResult();
    }
}
