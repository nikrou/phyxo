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

use App\DataMapper\TagMapper;
use App\DataMapper\UserMapper;
use App\Entity\Comment;
use App\Entity\Image;
use App\Entity\User;
use App\Entity\UserCache;
use App\Repository\UserCacheRepository;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The numbers of tags and of comments shown in the menu are kept in user_cache, so that they are not counted for each page.
 */
class MenuCountersTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private User $john;
    private Image $beach;
    private UserMapper $userMapper;
    private UserCacheRepository $userCacheRepository;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $userCache = new UserCache();
        $userCache->setUser($this->john);
        $this->getEntityManager()->persist($userCache);

        $this->beach = $this->createImage('Beach', [$this->createAlbum('Holidays')]);

        /** @var TokenStorageInterface $tokenStorage */
        $tokenStorage = static::getContainer()->get('security.token_storage');
        $tokenStorage->setToken(new UsernamePasswordToken($this->john, 'main', $this->john->getRoles()));

        /** @var UserMapper $userMapper */
        $userMapper = static::getContainer()->get(UserMapper::class);
        $this->userMapper = $userMapper;
        /** @var UserCacheRepository $userCacheRepository */
        $userCacheRepository = static::getContainer()->get(UserCacheRepository::class);
        $this->userCacheRepository = $userCacheRepository;
    }

    public function testTheNumberOfTagsIsCountedOnceThenReadFromTheCacheUntilTheTagsChange(): void
    {
        $johnId = (int) $this->john->getId();
        $this->createTag('Sea', [$this->beach]);

        $this->assertNull($this->userCacheRepository->findNumberAvailableTags($johnId));
        $this->assertSame(1, $this->userMapper->getNumberAvailableTags());
        $this->assertSame(1, $this->userCacheRepository->findNumberAvailableTags($johnId));

        // a tag added without invalidation is not counted: the number comes from the cache
        $this->createTag('Sun', [$this->beach]);
        $this->assertSame(1, $this->userMapper->getNumberAvailableTags());

        /** @var TagMapper $tagMapper */
        $tagMapper = static::getContainer()->get(TagMapper::class);
        $tagMapper->invalidateUserCacheNbTags();

        $this->assertNull($this->userCacheRepository->findNumberAvailableTags($johnId));
        $this->assertSame(2, $this->userMapper->getNumberAvailableTags());
        $this->assertSame(2, $this->userCacheRepository->findNumberAvailableTags($johnId));

        $this->assertLockIsReleased('available_tags_' . $johnId);
    }

    public function testTheNumberOfCommentsIsCountedOnceThenReadFromTheCacheUntilTheCommentsChange(): void
    {
        $johnId = (int) $this->john->getId();
        $this->createComment();

        $this->assertNull($this->userCacheRepository->findNumberAvailableComments($johnId));
        $this->assertSame(1, $this->userMapper->getNumberAvailableComments());
        $this->assertSame(1, $this->userCacheRepository->findNumberAvailableComments($johnId));

        // a comment added without invalidation is not counted: the number comes from the cache
        $this->createComment();
        $this->assertSame(1, $this->userMapper->getNumberAvailableComments());

        $this->userCacheRepository->invalidateNumberAvailableComments();

        $this->assertNull($this->userCacheRepository->findNumberAvailableComments($johnId));
        $this->assertSame(2, $this->userMapper->getNumberAvailableComments());
        $this->assertSame(2, $this->userCacheRepository->findNumberAvailableComments($johnId));

        $this->assertLockIsReleased('available_comments_' . $johnId);
    }

    private function createComment(): void
    {
        $comment = new Comment();
        $comment->setImage($this->beach);
        $comment->setDate(new DateTime('2026-01-02'));
        $comment->setValidationDate(new DateTime('2026-01-02'));
        $comment->setValidated(true);
        $comment->setContent('Nice');
        $this->getEntityManager()->persist($comment);
        $this->getEntityManager()->flush();
    }

    private function assertLockIsReleased(string $resource): void
    {
        /** @var LockFactory $lockFactory */
        $lockFactory = static::getContainer()->get(LockFactory::class);
        $this->assertTrue($lockFactory->createLock($resource)->acquire());
    }
}
