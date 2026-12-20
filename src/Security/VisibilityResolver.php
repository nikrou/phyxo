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

namespace App\Security;

use App\Entity\User;
use App\Repository\Criteria\VisibleImageCriteria;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Anonymous requests get the permissions of the guest user.
 */
final readonly class VisibilityResolver
{
    public function __construct(private AppUserService $appUserService)
    {
    }

    /**
     * @throws AccessDeniedException
     */
    public function getUser(): User
    {
        $user = $this->appUserService->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        return $user;
    }

    /**
     * @return list<int>
     */
    public function getForbiddenAlbums(User $user): array
    {
        return array_values(array_map(intval(...), $user->getUserInfos()->getForbiddenAlbums()));
    }

    public function getImageCriteria(User $user): VisibleImageCriteria
    {
        return VisibleImageCriteria::forUser($user);
    }
}
