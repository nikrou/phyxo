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

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Admin\AdminUser;
use App\Entity\Group;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Repository\UserRepository;
use App\State\QueryFilters;
use ArrayIterator;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Override;
use SortDirection;

/**
 * @implements ProviderInterface<AdminUser>
 */
final readonly class AdminUserProvider implements ProviderInterface
{
    public function __construct(
        private UserRepository $userRepository,
        private Pagination $pagination,
    ) {
    }

    /**
     * @return AdminUser|TraversablePaginator<AdminUser>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): AdminUser|TraversablePaginator|null
    {
        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $user = is_int($id) ? $this->userRepository->find($id) : null;

            return $user instanceof User ? self::create($user) : null;
        }

        $filters = QueryFilters::fromContext($context);
        $qb = $this->userRepository->createQueryBuilder('u');
        $qb->leftJoin('u.userInfos', 'ui');
        $qb->orderBy('u.id', SortDirection::Ascending);

        if (($username = $filters->getString('username')) !== null) {
            $qb->andWhere('LOWER(u.username) LIKE :username');
            $qb->setParameter('username', '%' . addcslashes(mb_strtolower($username), '%_\\') . '%');
        }

        if (($status = $filters->getString('status')) !== null) {
            $statuses = array_values(array_filter(array_map(static fn (string $value): ?UserStatusType => UserStatusType::tryFrom(trim($value)), explode(',', $status))));
            $qb->andWhere('ui.status IN (:statuses)');
            $qb->setParameter('statuses', $statuses === [] ? [''] : array_map(static fn (UserStatusType $value): string => $value->value, $statuses));
        }

        if (($group = $filters->getInt('group')) !== null) {
            $qb->andWhere(':group MEMBER OF u.groups');
            $qb->setParameter('group', $group);
        }

        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);
        $qb->setFirstResult($offset);
        $qb->setMaxResults($limit);
        /** @var Paginator<User> $users */
        $users = new Paginator($qb);

        $resources = [];
        foreach ($users as $user) {
            $resources[] = self::create($user);
        }

        return new TraversablePaginator(new ArrayIterator($resources), $this->pagination->getPage($context), $limit, count($users));
    }

    public static function create(User $user): AdminUser
    {
        $infos = $user->getUserInfos();

        return new AdminUser(
            (int) $user->getId(),
            (string) $user->getUsername(),
            $user->getMailAddress(),
            AdminUserPolicy::getStatus($user)->value,
            $infos->getLevel()->value ?? 0,
            array_values(array_map(static fn (Group $group): int => (int) $group->getId(), $user->getGroups()->toArray())),
            (string) $infos->getLanguage(),
            (string) $infos->getTheme(),
            (int) $infos->getNbImagePage(),
            (int) $infos->getRecentPeriod(),
            (bool) $infos->wantExpand(),
            (bool) $infos->getShowNbComments(),
            (bool) $infos->getShowNbHits(),
            (bool) $infos->hasEnabledHigh(),
            $infos->getRegistrationDate(),
        );
    }
}
