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

namespace App\State\Admin\Group;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminGroup;
use App\Entity\Group;
use App\Entity\User;
use App\Repository\GroupRepository;
use App\State\QueryFilters;
use ArrayIterator;
use Override;

/**
 * @implements ProviderInterface<AdminGroup>
 */
final readonly class AdminGroupProvider implements ProviderInterface
{
    public function __construct(
        private GroupRepository $groupRepository,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return AdminGroup|TraversablePaginator<AdminGroup>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminGroup|TraversablePaginator|null
    {
        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $group = is_int($id) ? $this->groupRepository->find($id) : null;

            return $group instanceof Group ? self::create($group) : null;
        }

        $name = QueryFilters::fromContext($context)->getString('name');
        $groups = array_values(array_filter(
            $this->groupRepository->findBy([], ['name' => 'ASC', 'id' => 'ASC']),
            static fn (Group $group): bool => $name === null || mb_stripos((string) $group->getName(), $name) !== false,
        ));

        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator(array_map(self::create(...), array_slice($groups, $offset, $limit))),
            $this->pagination->getPage($context),
            $limit,
            count($groups),
        );
    }

    public static function create(Group $group): AdminGroup
    {
        $userIds = array_map(static fn (User $user): int => (int) $user->getId(), $group->getUsers()->toArray());
        sort($userIds);

        return new AdminGroup((int) $group->getId(), (string) $group->getName(), (bool) $group->isDefault(), $userIds, $group->getLastModified());
    }
}
