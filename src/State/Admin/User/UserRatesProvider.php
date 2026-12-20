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
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\UserRates;
use App\Entity\User;
use App\Repository\RateRepository;
use App\Repository\UserRepository;
use Override;

/**
 * @implements ProviderInterface<UserRates>
 */
final readonly class UserRatesProvider implements ProviderInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private RateRepository $rateRepository,
    ) {
    }

    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?UserRates
    {
        $id = $uriVariables['userId'] ?? null;
        $user = is_int($id) ? $this->userRepository->find($id) : null;
        if (!$user instanceof User) {
            return null;
        }

        return new UserRates((int) $user->getId(), $this->rateRepository->count(['user' => $user]));
    }
}
