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

namespace App\Tests\DataMapper;

use App\DataMapper\AlbumMapper;
use App\DataMapper\ImageMapper;
use App\Entity\Album;
use App\Entity\Image;
use App\Entity\User;
use App\Entity\UserCacheAlbum;
use App\Enum\UserPrivacyLevelType;
use App\Repository\AlbumRepository;
use App\Repository\ImageAlbumRepository;
use App\Repository\ImageRepository;
use App\Repository\UserCacheAlbumRepository;
use App\Repository\UserRepository;
use App\Tests\Functional\GalleryFixturesTrait;
use Phyxo\Conf;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The representative picture of an album must be one the user can see: otherwise another one is drawn
 * among the visible images of the album and of its sub-albums, and kept in the user cache.
 */
class AlbumRepresentativePictureTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;
    use ProphecyTrait;

    private User $john;
    private Album $holidays;
    private Image $beach;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $this->holidays = $this->createAlbum('Holidays');
        // the only image of the album every user can see
        $this->beach = $this->createImage('Beach', [$this->holidays]);
    }

    public function testVisibleRepresentativeIsKept(): void
    {
        $this->setRepresentative($this->beach);

        $infos = $this->getInfosOfImages([(int) $this->beach->getId()]);

        $this->assertSame([$this->beach->getId()], array_keys($infos));
        $this->assertSame($this->beach, $infos[$this->beach->getId()]['image']);
        $this->assertSame($this->beach->getId(), $this->holidays->getRepresentativePictureId());
        $this->assertSame($this->beach->getId(), $this->getCachedRepresentative());
    }

    public function testRepresentativeInNoAlbumIsReplaced(): void
    {
        $orphan = $this->createImage('Orphan', []);

        $this->assertRepresentativeReplaced($orphan);
    }

    public function testRepresentativeAbovePrivacyLevelIsReplaced(): void
    {
        $secret = $this->createImage('Family secret', [$this->holidays], UserPrivacyLevelType::FAMILY);

        $this->assertRepresentativeReplaced($secret);
    }

    public function testRepresentativeInForbiddenSubAlbumIsReplaced(): void
    {
        $private = $this->createAlbum('Private', $this->holidays);
        $hidden = $this->createImage('Hidden', [$private]);
        $this->john->getUserInfos()->setForbiddenAlbums([(int) $private->getId()]);

        $this->assertRepresentativeReplaced($hidden);
    }

    public function testCacheIsNotUpdatedWhenDisabled(): void
    {
        $orphan = $this->createImage('Orphan', []);
        $this->setRepresentative($orphan);

        $infos = $this->getInfosOfImages([(int) $orphan->getId()], cacheOnLevel: false);

        // still replaced for this page, but drawn again on next one
        $this->assertSame([$this->beach->getId()], array_keys($infos));
        $this->assertSame($this->beach->getId(), $this->holidays->getRepresentativePictureId());
        $this->assertSame($orphan->getId(), $this->getCachedRepresentative());
    }

    public function testNoVisibleImageLeft(): void
    {
        $this->beach->setLevel(UserPrivacyLevelType::FAMILY);
        $orphan = $this->createImage('Orphan', []);
        $this->setRepresentative($orphan);

        $this->assertSame([], $this->getInfosOfImages([(int) $orphan->getId()]));
        $this->assertSame($orphan->getId(), $this->getCachedRepresentative());
    }

    public function testAlbumWithoutRepresentativeTakesTheOneOfASubAlbum(): void
    {
        $beaches = $this->createAlbum('Beaches', $this->holidays);
        $this->createImage('Sand', [$beaches]);
        $sunset = $this->createImage('Sunset', [$beaches]);
        $beaches->setRepresentativePictureId($sunset->getId());
        // different ids, so that the id of the sub-album cannot pass for the id of its picture
        $this->assertNotSame($beaches->getId(), $sunset->getId());

        $userCacheAlbum = new UserCacheAlbum();
        $userCacheAlbum->setUser($this->john);
        $userCacheAlbum->setAlbum($this->holidays);
        $userCacheAlbum->setCountAlbums(1);
        $userCacheAlbum->setCountImages(3);
        $this->holidays->setUserCacheAlbum($userCacheAlbum);
        $this->getEntityManager()->persist($userCacheAlbum);
        $this->getEntityManager()->flush();

        /** @var AlbumMapper $albumMapper */
        $albumMapper = static::getContainer()->get(AlbumMapper::class);
        [$albums, $image_ids] = $albumMapper->getAlbumThumbnails($this->john, [$this->holidays]);

        $this->assertSame([$this->holidays], $albums);
        $this->assertSame([$sunset->getId()], $image_ids);
    }

    private function assertRepresentativeReplaced(Image $invisible): void
    {
        $this->setRepresentative($invisible);

        $infos = $this->getInfosOfImages([(int) $invisible->getId()]);

        $this->assertSame([$this->beach->getId()], array_keys($infos));
        $this->assertSame($this->beach->getId(), $this->holidays->getRepresentativePictureId());
        // kept in the user cache: not drawn again on next page
        $this->assertSame($this->beach->getId(), $this->getCachedRepresentative());
    }

    /**
     * Representative picture of the album, both in the album and in the user cache.
     */
    private function setRepresentative(Image $image): void
    {
        $this->holidays->setRepresentativePictureId($image->getId());

        $userCacheAlbum = new UserCacheAlbum();
        $userCacheAlbum->setUser($this->john);
        $userCacheAlbum->setAlbum($this->holidays);
        $userCacheAlbum->setUserRepresentativePicture($image->getId());
        $this->holidays->setUserCacheAlbum($userCacheAlbum);
        $this->getEntityManager()->persist($userCacheAlbum);
        $this->getEntityManager()->flush();
    }

    /**
     * @param list<int> $image_ids
     *
     * @return array<int|string, array{0: array<string, mixed>, image: Image}>
     */
    private function getInfosOfImages(array $image_ids, bool $cacheOnLevel = true): array
    {
        $conf = $this->prophesize(Conf::class);
        $conf->offsetGet('representative_cache_on_level')->willReturn($cacheOnLevel);

        $container = static::getContainer();
        /** @var AlbumRepository $albumRepository */
        $albumRepository = $container->get(AlbumRepository::class);
        /** @var UserRepository $userRepository */
        $userRepository = $container->get(UserRepository::class);
        /** @var UserCacheAlbumRepository $userCacheAlbumRepository */
        $userCacheAlbumRepository = $container->get(UserCacheAlbumRepository::class);
        /** @var ImageAlbumRepository $imageAlbumRepository */
        $imageAlbumRepository = $container->get(ImageAlbumRepository::class);
        /** @var ImageRepository $imageRepository */
        $imageRepository = $container->get(ImageRepository::class);
        /** @var ImageMapper $imageMapper */
        $imageMapper = $container->get(ImageMapper::class);

        $albumMapper = new AlbumMapper(
            $conf->reveal(),
            $albumRepository,
            $this->prophesize(RouterInterface::class)->reveal(),
            $this->prophesize(TranslatorInterface::class)->reveal(),
            $userRepository,
            $userCacheAlbumRepository,
            $imageAlbumRepository,
            $imageRepository,
            $this->prophesize(EventDispatcherInterface::class)->reveal()
        );

        return $albumMapper->getInfosOfImages($this->john, [$this->holidays], $image_ids, $imageMapper);
    }

    /**
     * Read from the database, not from the entity manager: the cache is updated by a DQL query.
     */
    private function getCachedRepresentative(): ?int
    {
        $value = $this->getEntityManager()->createQueryBuilder()
            ->select('ucc.user_representative_picture')
            ->from(UserCacheAlbum::class, 'ucc')
            ->where('ucc.user = :user')
            ->andWhere('ucc.album = :album')
            ->setParameter('user', $this->john->getId())
            ->setParameter('album', $this->holidays->getId())
            ->getQuery()
            ->getSingleScalarResult();

        return is_numeric($value) ? (int) $value : null;
    }
}
