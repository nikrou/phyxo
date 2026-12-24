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

namespace App\Tests\Security;

use App\Entity\Album;
use App\Entity\User;
use App\Entity\UserCache;
use App\Entity\UserCacheAlbum;
use App\Repository\UserCacheRepository;
use App\Security\UserProvider;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The albums a user can see, with their numbers of photos, are computed when the user is loaded, then cached.
 */
class UserProviderTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private User $john;
    private Album $holidays;
    private Album $private;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $this->holidays = $this->createAlbum('Holidays');
        $this->private = $this->createAlbum('Private', null, Album::STATUS_PRIVATE);
        $this->private->addUserAccess($this->john);
        $this->createImage('Beach', [$this->holidays]);
        $this->createImage('Party', [$this->private]);
        $this->getEntityManager()->flush();
    }

    public function testTheCacheIsComputedAgainWhenOnlyTheRowsOfTheAlbumsAreLeft(): void
    {
        $this->loadJohn();
        $this->getUserCacheRepository()->deleteAll();

        $this->loadJohn();

        $this->assertSame([$this->holidays->getId(), $this->private->getId()], $this->getCachedAlbumIds());
    }

    public function testTheCacheIsComputedAgainWhenItNeedsAnUpdate(): void
    {
        $this->loadJohn();
        $summer = $this->createAlbum('Summer', $this->getEntityManager()->find(Album::class, $this->holidays->getId()));
        $this->createImage('Sun', [$summer]);
        $this->getUserCacheRepository()->forceRefresh();

        $user = $this->loadJohn();

        $this->assertSame([$this->holidays->getId(), $this->private->getId(), $summer->getId()], $this->getCachedAlbumIds());
        $this->assertSame(3, $user->getUserInfos()->getNbTotalImages());
    }

    public function testEmptyAlbumsAreNotCountedWhateverTheOrderOfTheirIds(): void
    {
        // created before its parent, as an album moved later
        $child = $this->createAlbum('Empty child');
        $parent = $this->createAlbum('Empty parent', $this->holidays);
        $child->setParent($parent);
        $child->setUppercats($parent->getUppercats() . ',' . $child->getId());
        $this->getEntityManager()->flush();

        $this->loadJohn();

        $cache = $this->getEntityManager()->find(UserCacheAlbum::class, ['user' => $this->john->getId(), 'album' => $this->holidays->getId()]);
        $this->assertSame([0, 0, 1], [$cache?->getNbAlbums(), $cache?->getCountAlbums(), $cache?->getCountImages()]);
    }

    private function loadJohn(): User
    {
        $this->getEntityManager()->clear();
        /** @var UserProvider $userProvider */
        $userProvider = static::getContainer()->get(UserProvider::class);

        return $userProvider->loadUserByIdentifier('john');
    }

    private function getUserCacheRepository(): UserCacheRepository
    {
        /** @var UserCacheRepository $userCacheRepository */
        $userCacheRepository = $this->getEntityManager()->getRepository(UserCache::class);

        return $userCacheRepository;
    }

    /**
     * @return list<int>
     */
    private function getCachedAlbumIds(): array
    {
        $this->getEntityManager()->clear();
        $ids = array_map(
            static fn (UserCacheAlbum $userCacheAlbum): int => (int) $userCacheAlbum->getAlbum()->getId(),
            $this->getEntityManager()->getRepository(UserCacheAlbum::class)->findAll(),
        );
        sort($ids);

        return $ids;
    }
}
