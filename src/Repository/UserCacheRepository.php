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

namespace App\Repository;

use App\Entity\UserCache;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCache>
 */
class UserCacheRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCache::class);
    }

    /**
     * Read from the database, even when the user cache is already loaded.
     */
    public function findFresh(int $user_id): ?UserCache
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->where('uc.user = :user_id');
        $qb->setParameter('user_id', $user_id);
        $userCache = $qb->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();

        return $userCache instanceof UserCache ? $userCache : null;
    }

    public function addOrUpdateUserCache(UserCache $userCache): void
    {
        $this->getEntityManager()->persist($userCache);
        $this->getEntityManager()->flush();
    }

    public function deleteAll(): void
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->delete();

        $qb->getQuery()->getResult();
    }

    public function forceRefresh(): void
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->update();
        $qb->set('uc.need_update', ':need_update');
        $qb->setParameter('need_update', true);

        $qb->getQuery()->getResult();
    }

    public function deleteForUser(int $user_id): void
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->delete();
        $qb->where('uc.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        $qb->getQuery()->getResult();
    }

    public function invalidateNumberAvailableComments(?int $user_id = null): void
    {
        $this->forgetNumber('nb_available_comments', $user_id);
    }

    public function invalidateNumberbAvailableTags(?int $user_id = null): void
    {
        $this->forgetNumber('nb_available_tags', $user_id);
    }

    public function findNumberAvailableComments(int $user_id): ?int
    {
        return $this->findNumber('nb_available_comments', $user_id);
    }

    public function findNumberAvailableTags(int $user_id): ?int
    {
        return $this->findNumber('nb_available_tags', $user_id);
    }

    public function saveNumberAvailableComments(int $user_id, int $number): void
    {
        $this->saveNumber('nb_available_comments', $user_id, $number);
    }

    public function saveNumberAvailableTags(int $user_id, int $number): void
    {
        $this->saveNumber('nb_available_tags', $user_id, $number);
    }

    /**
     * NULL means "not counted": the next request counts the number again.
     */
    private function forgetNumber(string $field, ?int $user_id): void
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->update();
        $qb->set('uc.' . $field, 'NULL');

        if (!is_null($user_id)) {
            $qb->where('uc.user = :user_id');
            $qb->setParameter('user_id', $user_id);
        }

        $qb->getQuery()->getResult();
    }

    /**
     * Read from the database, not from a loaded UserCache: the invalidations are UPDATE queries that leave loaded entities unchanged.
     */
    private function findNumber(string $field, int $user_id): ?int
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->select('uc.' . $field);
        $qb->where('uc.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        $number = $qb->getQuery()->getOneOrNullResult(Query::HYDRATE_SINGLE_SCALAR);

        return is_numeric($number) ? (int) $number : null;
    }

    private function saveNumber(string $field, int $user_id, int $number): void
    {
        $qb = $this->createQueryBuilder('uc');
        $qb->update();
        $qb->set('uc.' . $field, ':number');
        $qb->setParameter('number', $number);
        $qb->where('uc.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        $qb->getQuery()->getResult();
    }
}
