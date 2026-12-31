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

use App\Entity\User;
use App\Enum\UserStatusType;
use DateTime;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function addUser(User $user): int
    {
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();

        return $user->getId();
    }

    public function updateUser(User $user): void
    {
        $user->getUserInfos()->setLastModified(new DateTime());

        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function findOneByStatus(UserStatusType $status): ?User
    {
        $qb = $this->createQueryBuilder('u');
        $qb->leftJoin('u.userInfos', 'ui');
        $qb->where('ui.status = :status');
        $qb->setParameter('status', $status);
        $qb->orderBy('u.id', 'ASC');
        $qb->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * @return User[]
     */
    public function findWebmasters(): array
    {
        $qb = $this->createQueryBuilder('u');
        $qb->join('u.userInfos', 'ui');
        $qb->where('ui.status = :status');
        $qb->setParameter('status', UserStatusType::WEBMASTER);
        $qb->orderBy('u.id', 'ASC');

        return $qb->getQuery()->getResult();
    }

    /**
     * @return User[]
     */
    public function findAdministratorsWithMailAddress(): array
    {
        $qb = $this->createQueryBuilder('u');
        $qb->join('u.userInfos', 'ui');
        $qb->where('ui.status IN (:statuses)');
        $qb->andWhere("u.mail_address <> ''");
        $qb->setParameter('statuses', [UserStatusType::ADMIN->value, UserStatusType::WEBMASTER->value]);
        $qb->orderBy('u.id', 'ASC');

        return $qb->getQuery()->getResult();
    }

    public function isEmailExistsExceptUser(string $mail_address, int $user_id): bool
    {
        $qb = $this->createQueryBuilder('u');
        $qb->select('count(1)');
        $qb->where('u.mail_address = :mail_address');
        $qb->andWhere('u.id != :id');
        $qb->setParameter('mail_address', $mail_address);
        $qb->setParameter('id', $user_id);

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    public function isUsernameExistsExceptUser(string $username, int $user_id): bool
    {
        $qb = $this->createQueryBuilder('u');
        $qb->select('count(1)');
        $qb->where('u.username = :username');
        $qb->andWhere('u.id != :id');
        $qb->setParameter('username', $username);
        $qb->setParameter('id', $user_id);

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    public function isUserExists(string $value, string $field = 'username'): bool
    {
        $qb = $this->createQueryBuilder('u');
        $qb->select('count(1)');
        $qb->where('u.' . $field . ' = :value');
        $qb->setParameter('value', $value);

        return (int) $qb->getQuery()->getSingleScalarResult() > 0;
    }

    public function findUserByUsernameOrEmail(string $value): ?User
    {
        $qb = $this->createQueryBuilder('u');
        $qb->where('u.username = :username');
        $qb->setParameter('username', $value);
        $qb->orWhere('u.mail_address = :mail_address');
        $qb->setParameter('mail_address', $value);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function deleteById(int $user_id): void
    {
        $qb = $this->createQueryBuilder('u');
        $qb->delete();
        $qb->where('u.id = :id');
        $qb->setParameter('id', $user_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @return User[]
     */
    public function getUsersByGroup(int $group_id)
    {
        $qb = $this->createQueryBuilder('u');
        $qb->leftJoin('u.groups', 'g');
        $qb->where('g.id = :group_id');
        $qb->setParameter('group_id', $group_id);
        $qb->andWhere($qb->expr()->isNotNull('u.mail_address'));

        return $qb->getQuery()->getResult();
    }

    public function findOneByActivationKey(string $key): ?User
    {
        $qb = $this->createQueryBuilder('u');
        $qb->leftJoin('u.userInfos', 'ui');
        $qb->where('ui.activation_key = :activation_key');
        $qb->setParameter('activation_key', $key);
        $qb->andWhere('ui.activation_key_expire > :now');
        $qb->setParameter('now', new DateTime());

        return $qb->getQuery()->getOneOrNullResult();
    }
}
