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

use App\Entity\ApiToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ApiToken>
 */
class ApiTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiToken::class);
    }

    public function findOneByHash(string $tokenHash): ?ApiToken
    {
        return $this->findOneBy(['token_hash' => $tokenHash]);
    }

    /**
     * @return list<ApiToken>
     */
    public function findByUser(User $user): array
    {
        return $this->findBy(['user' => $user], ['created_at' => 'DESC', 'id' => 'DESC']);
    }

    public function findOneForUser(int $id, User $user): ?ApiToken
    {
        return $this->findOneBy(['id' => $id, 'user' => $user]);
    }

    public function save(ApiToken $apiToken): void
    {
        $this->getEntityManager()->persist($apiToken);
        $this->getEntityManager()->flush();
    }

    public function remove(ApiToken $apiToken): void
    {
        $this->getEntityManager()->remove($apiToken);
        $this->getEntityManager()->flush();
    }
}
