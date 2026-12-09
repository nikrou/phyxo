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

use App\Entity\UserInfos;
use DateTime;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserInfos>
 */
class UserInfosRepository extends ServiceEntityRepository
{
    use MaxLastModifiedTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserInfos::class);
    }

    public function updateInfos(UserInfos $userInfos): void
    {
        $userInfos->setLastModified(new DateTime());

        $this->getEntityManager()->persist($userInfos);
        $this->getEntityManager()->flush();
    }

    /**
     * @param int[] $user_ids
     */
    public function updateFieldForUsers(string $field, string $value, array $user_ids = []): void
    {
        $this->updateFieldsForUsers([$field => $value], $user_ids);
    }

    /**
     * @param array<string, string> $fields
     * @param int[]                 $user_ids
     */
    public function updateFieldsForUsers(array $fields, array $user_ids = []): void
    {
        $qb = $this->createQueryBuilder('u');
        $qb->update();
        foreach ($fields as $field => $value) {
            $qb->set('u.' . $field, ':' . $field);
            $qb->setParameter($field, $value);
        }

        if ($user_ids !== []) {
            $qb->where($qb->expr()->in('u.user', $user_ids));
        }

        /* @phpstan-ignore-next-line */
        $qb->getQuery()->getResult();
    }

    /**
     * @param array<string> $languages
     */
    public function updateLanguageForLanguages(string $language, array $languages): void
    {
        $qb = $this->createQueryBuilder('u');
        $qb->update();
        $qb->set('u.language', ':language');
        $qb->setParameter('language', $language);
        $qb->where($qb->expr()->in('u.language', $languages));

        $qb->getQuery()->getResult();
    }

    /**
     * @return UserInfos[]
     */
    public function getNewUsers(?DateTimeInterface $start = null, ?DateTimeInterface $end = null)
    {
        $qb = $this->createQueryBuilder('u');
        $this->addBetweenDateCondition($qb, $start, $end);

        return $qb->getQuery()->getResult();
    }

    public function countNewUsers(?DateTimeInterface $start = null, ?DateTimeInterface $end = null): int
    {
        $qb = $this->createQueryBuilder('u');
        $qb->select('count(1)');
        $this->addBetweenDateCondition($qb, $start, $end);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function addBetweenDateCondition(QueryBuilder $qb, ?DateTimeInterface $start = null, ?DateTimeInterface $end = null): QueryBuilder
    {
        if (!is_null($start)) {
            $qb->andWhere('u.registration_date > :start');
            $qb->setParameter('start', $start);
        }

        if (!is_null($end)) {
            $qb->andWhere('u.registration_date <= :end');
            $qb->setParameter('end', $end);
        }

        return $qb;
    }

    public function deleteByUserId(int $user_id): void
    {
        $qb = $this->createQueryBuilder('u');
        $qb->delete();
        $qb->where('u.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        $qb->getQuery()->getResult();
    }
}
