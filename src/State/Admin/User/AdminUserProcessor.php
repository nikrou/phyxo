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

namespace App\State\Admin\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminUser;
use App\ApiResource\Input\Admin\CreateUserInput;
use App\ApiResource\Input\Admin\UpdateUserInput;
use App\DataMapper\UserMapper;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Repository\GroupRepository;
use App\Repository\LanguageRepository;
use App\Repository\ThemeRepository;
use App\Repository\UserRepository;
use App\Security\AppUserService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<CreateUserInput|UpdateUserInput, AdminUser|null>
 */
final readonly class AdminUserProcessor implements ProcessorInterface
{
    public function __construct(
        private AdminUserPolicy $policy,
        private UserRepository $userRepository,
        private GroupRepository $groupRepository,
        private LanguageRepository $languageRepository,
        private ThemeRepository $themeRepository,
        private UserPasswordHasherInterface $passwordHasher,
        private AppUserService $appUserService,
        private UserMapper $userMapper,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminUser
    {
        if ($data instanceof CreateUserInput) {
            return $this->create($data);
        }

        if (!$data instanceof UpdateUserInput) {
            return null;
        }

        $id = $uriVariables['id'] ?? null;
        $user = is_int($id) ? $this->userRepository->find($id) : null;
        if (!$user instanceof User) {
            throw new NotFoundHttpException('User not found.');
        }

        return $this->update($user, $data);
    }

    private function create(CreateUserInput $data): AdminUser
    {
        $status = UserStatusType::from($data->status);
        $this->policy->denyUnlessCanGrant($status);

        $user = new User();
        $this->setIdentity($user, 0, trim($data->username), $data->email, $data->password);
        $user->addRole(User::getRoleFromStatus($status));
        $this->appUserService->register($user);
        $this->userMapper->invalidateUserCache();

        return AdminUserProvider::create($user);
    }

    private function update(User $user, UpdateUserInput $data): AdminUser
    {
        $this->policy->denyUnlessCanManage($user);
        $isGuest = AdminUserPolicy::getStatus($user) === UserStatusType::GUEST;
        $userInfos = $user->getUserInfos();

        if ($data->username !== null || $data->email !== null || $data->password !== null) {
            if ($isGuest) {
                throw AdminUserPolicy::invalid('username', 'The name, email and password of the guest user cannot be changed.');
            }

            $this->setIdentity($user, (int) $user->getId(), $data->username === null ? (string) $user->getUsername() : trim($data->username), $data->email ?? $user->getMailAddress(), $data->password);
        }

        if ($data->status !== null) {
            $status = UserStatusType::from($data->status);
            if ($status !== $userInfos->getStatus()) {
                if ($isGuest) {
                    throw AdminUserPolicy::invalid('status', 'The status of the guest user cannot be changed.');
                }

                if ($user->getId() === $this->policy->getCurrentUser()->getId()) {
                    throw new AccessDeniedException('Users cannot change their own status.');
                }

                $this->policy->denyUnlessCanGrant($status);
                if ($status === UserStatusType::WEBMASTER) {
                    if ($userInfos->getStatus() !== UserStatusType::ADMIN) {
                        throw AdminUserPolicy::invalid('status', 'Only an administrator can become the webmaster.');
                    }

                    $this->appUserService->transferWebmasterStatus($this->policy->getCurrentUser(), $user);
                } else {
                    $userInfos->setStatus($status);
                }
            }
        }

        if ($data->level !== null) {
            $userInfos->setLevel(UserPrivacyLevelType::from($data->level));
        }

        if ($data->language !== null) {
            if ($this->languageRepository->find($data->language) === null) {
                throw AdminUserPolicy::invalid('language', 'This language is not installed.');
            }

            $userInfos->setLanguage($data->language);
        }

        if ($data->theme !== null) {
            if ($this->themeRepository->find($data->theme) === null) {
                throw AdminUserPolicy::invalid('theme', 'This theme is not installed.');
            }

            $userInfos->setTheme($data->theme);
        }

        if ($data->nbImagePage !== null) {
            $userInfos->setNbImagePage($data->nbImagePage);
        }

        if ($data->recentPeriod !== null) {
            $userInfos->setRecentPeriod($data->recentPeriod);
        }

        if ($data->expand !== null) {
            $userInfos->setExpand($data->expand);
        }

        if ($data->showNbComments !== null) {
            $userInfos->setShowNbComments($data->showNbComments);
        }

        if ($data->showNbHits !== null) {
            $userInfos->setShowNbHits($data->showNbHits);
        }

        if ($data->enabledHigh !== null) {
            $userInfos->setEnabledHigh($data->enabledHigh);
        }

        if ($data->groupIds !== null) {
            $groups = $this->groupRepository->findBy(['id' => array_values(array_unique($data->groupIds))]);
            if (count($groups) !== count(array_unique($data->groupIds))) {
                throw AdminUserPolicy::invalid('groupIds', 'Some groups do not exist.');
            }

            foreach ($user->getGroups()->toArray() as $group) {
                if (!in_array($group, $groups, true)) {
                    $user->removeGroup($group);
                }
            }

            foreach ($groups as $group) {
                $user->addGroup($group);
            }
        }

        $userInfos->setLastModified(new DateTime());
        $this->entityManager->flush();
        $this->userMapper->invalidateUserCache();

        return AdminUserProvider::create($user);
    }

    /**
     * $id is 0 for a new user.
     */
    private function setIdentity(User $user, int $id, string $username, ?string $email, ?string $password): void
    {
        if (strip_tags($username) !== $username) {
            throw AdminUserPolicy::invalid('username', 'HTML tags are not allowed in the name.');
        }

        if ($this->userRepository->isUsernameExistsExceptUser($username, $id)) {
            throw AdminUserPolicy::invalid('username', 'This name is already used.');
        }

        $email = $email === '' ? null : $email;
        if ($email !== null && $this->userRepository->isEmailExistsExceptUser($email, $id)) {
            throw AdminUserPolicy::invalid('email', 'This email address is already used.');
        }

        $user->setUsername($username);
        $user->setMailAddress($email);
        if ($password !== null) {
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        }
    }
}
