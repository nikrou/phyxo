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

use ApiPlatform\Validator\Exception\ValidationException;
use App\Entity\User;
use App\Enum\UserStatusType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Administrators manage the users; only webmasters manage administrators and webmasters.
 */
final readonly class AdminUserPolicy
{
    public function __construct(private Security $security)
    {
    }

    public function getCurrentUser(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        return $user;
    }

    public function isWebmaster(): bool
    {
        return $this->security->isGranted('ROLE_WEBMASTER');
    }

    public static function getStatus(User $user): UserStatusType
    {
        return $user->getUserInfos()->getStatus() ?? UserStatusType::GUEST;
    }

    public static function isPrivileged(UserStatusType $status): bool
    {
        return in_array($status, [UserStatusType::ADMIN, UserStatusType::WEBMASTER], true);
    }

    /**
     * Administrators can only change themselves and the users who are not administrators.
     */
    public function denyUnlessCanManage(User $user): void
    {
        if ($user->getId() !== $this->getCurrentUser()->getId() && self::isPrivileged(self::getStatus($user)) && !$this->isWebmaster()) {
            throw new AccessDeniedException('Only webmasters can manage administrators and webmasters.');
        }
    }

    public function denyUnlessCanGrant(UserStatusType $status): void
    {
        if (self::isPrivileged($status) && !$this->isWebmaster()) {
            throw new AccessDeniedException('Only webmasters can grant the administrator and webmaster statuses.');
        }
    }

    public static function invalid(string $property, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, $property, null)]));
    }
}
