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

namespace App\Services;

use App\DataMapper\RateMapper;
use App\DataMapper\UserMapper;
use App\Entity\User;
use App\Repository\HistoryRepository;
use Doctrine\ORM\EntityManagerInterface;

class UserRemover
{
    public function __construct(
        private readonly UserMapper $userMapper,
        private readonly RateMapper $rateMapper,
        private readonly HistoryRepository $historyRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Their rates are removed; their visits are kept in the history as visits of the guest user.
     */
    public function delete(User $user): void
    {
        $userId = (int) $user->getId();
        $guest = $this->userMapper->getDefaultUser();
        if ($guest instanceof User && $guest->getId() !== $userId) {
            $this->historyRepository->reassignUser($userId, $guest);
        }

        $this->rateMapper->deleteRates($userId);

        foreach ($user->getUserAccess() as $album) {
            $album->removeUserAccess($user);
        }

        foreach ($user->getGroups() as $group) {
            $user->removeGroup($group);
        }

        $this->entityManager->flush();
        $this->entityManager->detach($user);

        $this->userMapper->deleteUser($userId);
        $this->userMapper->invalidateUserCache();
    }
}
