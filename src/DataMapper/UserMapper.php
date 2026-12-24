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

namespace App\DataMapper;

use App\Entity\User;
use App\Enum\UserStatusType;
use App\Repository\CaddieRepository;
use App\Repository\CommentRepository;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Repository\FavoriteRepository;
use App\Repository\ImageTagRepository;
use App\Repository\TagProposalRepository;
use App\Repository\ThemeRepository;
use App\Repository\UserCacheAlbumRepository;
use App\Repository\UserCacheRepository;
use App\Repository\UserFeedRepository;
use App\Repository\UserInfosRepository;
use App\Repository\UserMailNotificationRepository;
use App\Repository\UserRepository;
use App\Security\AppUserService;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class UserMapper
{
    private User $default_user;
    private bool $default_user_retrieved = false;
    private User $webmaster;
    private bool $webmaster_retrieved = false;

    public function __construct(
        private readonly AuthorizationCheckerInterface $authorizationChecker,
        private readonly ThemeRepository $themeRepository,
        private readonly UserRepository $userRepository,
        private readonly UserInfosRepository $userInfosRepository,
        private readonly string $defaultTheme,
        private readonly CommentRepository $commentRepository,
        private readonly TagMapper $tagMapper,
        private readonly string $defaultLanguage,
        private readonly string $themesDir,
        private readonly AppUserService $appUserService,
        private readonly UserMailNotificationRepository $userMailNotificationRepository,
        private readonly UserFeedRepository $userFeedRepository,
        private readonly UserCacheRepository $userCacheRepository,
        private readonly UserCacheAlbumRepository $userCacheAlbumRepository,
        private readonly CaddieRepository $caddieRepository,
        private readonly FavoriteRepository $favoriteRepository,
        private readonly ImageTagRepository $imageTagRepository,
        private readonly TagProposalRepository $tagProposalRepository,
        private readonly LockFactory $lockFactory,
    ) {
    }

    public function getRepository(): UserRepository
    {
        return $this->userRepository;
    }

    public function getUser(): ?User
    {
        return $this->appUserService->getUser();
    }

    /**
     * Returns webmaster user.
     */
    public function getWebmaster(): User
    {
        if (!$this->webmaster_retrieved) {
            $this->webmaster = $this->userRepository->findOneByStatus(UserStatusType::WEBMASTER);
            $this->webmaster_retrieved = true;
        }

        return $this->webmaster;
    }

    public function getDefaultUser(): ?User
    {
        if (!$this->default_user_retrieved) {
            $this->default_user = $this->userInfosRepository->findOneBy(['status' => UserStatusType::GUEST])->getUser();
            $this->default_user_retrieved = true;
        }

        return $this->default_user;
    }

    public function setDefaultTheme(string $theme_id): void
    {
        $this->userInfosRepository->updateFieldForUsers('theme', $theme_id, [$this->getDefaultUser()->getId()]);
    }

    /**
     * Returns the default theme.
     * If the default theme is not available it returns the first available one.
     */
    public function getDefaultTheme(): string
    {
        $theme = is_null($this->getDefaultUser()) ? $this->defaultTheme : $this->getDefaultUser()->getUserInfos()->getTheme();
        if (is_readable($this->themesDir . '/' . $theme . '/config.yaml')) {
            return $theme;
        }

        // let's find the first available theme
        $theme = $this->themeRepository->findOneBy([]);

        return $theme->getId();
    }

    /**
     * Returns the default language.
     */
    public function getDefaultLanguage(): string
    {
        return is_null($this->getDefaultUser()) ? $this->defaultLanguage : $this->getDefaultUser()->getUserInfos()->getLanguage();
    }

    public function isClassicUser(): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_NORMAL');
    }

    public function isAdmin(): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_ADMIN');
    }

    public function isWebmaster(): bool
    {
        return $this->authorizationChecker->isGranted('ROLE_WEBMASTER');
    }

    /**
     * Returns the number of available tags for the connected user.
     */
    public function getNumberAvailableTags(): int
    {
        $user = $this->getUser();
        $user_id = (int) $user->getId();

        return $this->getCachedNumber(
            'available_tags_' . $user_id,
            fn (): ?int => $this->userCacheRepository->findNumberAvailableTags($user_id),
            fn (): int => $this->tagMapper->countAvailableTags($user),
            fn (int $number) => $this->userCacheRepository->saveNumberAvailableTags($user_id, $number),
        );
    }

    /**
     * Returns the number of available comments for the connected user.
     */
    public function getNumberAvailableComments(): int
    {
        $user = $this->getUser();
        $user_id = (int) $user->getId();

        return $this->getCachedNumber(
            'available_comments_' . $user_id,
            fn (): ?int => $this->userCacheRepository->findNumberAvailableComments($user_id),
            fn (): int => $this->commentRepository->countAvailableComments(VisibleImageCriteria::forUser($user), $this->isAdmin()),
            fn (int $number) => $this->userCacheRepository->saveNumberAvailableComments($user_id, $number),
        );
    }

    /**
     * @param callable(): ?int    $find
     * @param callable(): int     $count
     * @param callable(int): void $save
     */
    private function getCachedNumber(string $lockName, callable $find, callable $count, callable $save): int
    {
        $number = $find();
        if ($number !== null) {
            return $number;
        }

        // Only one request counts the number of a user, the others wait for its result instead of running the same query
        // (see https://github.com/Piwigo/Piwigo/issues/2630). If the request holding the lock dies, the flock store releases it
        // with the process, and the stores that expire release it after 60 seconds.
        $lock = $this->lockFactory->createLock($lockName, 60);
        $lock->acquire(true);

        try {
            $number = $find();
            if ($number === null) {
                $number = $count();
                $save($number);
            }
        } finally {
            $lock->release();
        }

        return $number;
    }

    /**
     * Invalidates cached data (permissions and category counts) for all users.
     */
    public function invalidateUserCache(bool $full = true): void
    {
        if ($full) {
            $this->userCacheAlbumRepository->deleteAll();
            $this->userCacheRepository->deleteAll();
        } else {
            $this->userCacheRepository->forceRefresh();
        }
    }

    /**
     * Deletes an user.
     * It also deletes all related data (accesses, favorites, permissions, etc.).
     *
     * @todo : accept array input
     */
    public function deleteUser(int $user_id): void
    {
        // deletion of calculated permissions linked to the user
        $this->userCacheAlbumRepository->deleteForUser($user_id);
        $this->userCacheRepository->deleteForUser($user_id);

        // destruction of the favorites associated with the user
        $this->favoriteRepository->deleteAllUserFavorites($user_id);

        // destruction of the caddie associated with the user
        $this->caddieRepository->emptyCaddies($user_id);

        $this->commentRepository->deleteByUserId($user_id);

        // remove  created_by user in image_tag
        $this->imageTagRepository->removeCreatedByKey($user_id);
        $this->tagProposalRepository->forgetUser($user_id);

        // destruction of data RSS notification for this user
        $this->userFeedRepository->deleteByUser($user_id);

        // // deletion of phyxo specific informations
        $this->userInfosRepository->deleteByUserId($user_id);

        // destruction of data notification by mail for this user
        $this->userMailNotificationRepository->deleteByUserId($user_id);

        // destruction of the user
        $this->userRepository->deleteById($user_id);
    }
}
