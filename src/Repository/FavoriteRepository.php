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

use App\Entity\Favorite;
use App\Repository\Criteria\VisibleImageCriteria;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Favorite>
 */
class FavoriteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Favorite::class);
    }

    public function addOrUpdateFavorite(Favorite $favorite): void
    {
        $this->getEntityManager()->persist($favorite);
        $this->getEntityManager()->flush();
    }

    /**
     * @return Favorite[]
     */
    public function findUserFavorites(int $user_id, VisibleImageCriteria $access)
    {
        $qb = $this->createQueryBuilder('f');
        $qb->join('f.image', 'i');
        $qb->andWhere('f.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        // no join on the albums: each favorite is returned once
        $access->apply($qb, 'i');

        return $qb->getQuery()->getResult();
    }

    public function isFavorite(int $user_id, int $image_id): bool
    {
        $qb = $this->createQueryBuilder('f');
        $qb->select('COUNT(1)');
        $qb->where('f.user = :user_id');
        $qb->setParameter('user_id', $user_id);
        $qb->andWhere('f.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        return (int) $qb->getQuery()->getSingleScalarResult() === 1;
    }

    public function deleteUserFavorite(int $user_id, int $image_id): void
    {
        $qb = $this->createQueryBuilder('f');
        $qb->delete();
        $qb->where('f.user = :user_id');
        $qb->setParameter('user_id', $user_id);
        $qb->andWhere('f.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        $qb->getQuery()->getResult();
    }

    public function deleteAllUserFavorites(int $user_id): void
    {
        $qb = $this->createQueryBuilder('f');
        $qb->delete();
        $qb->where('f.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $image_ids
     */
    public function deleteImagesFromFavorite(array $image_ids): void
    {
        $qb = $this->createQueryBuilder('f');
        $qb->delete();
        $qb->where($qb->expr()->in('f.image', $image_ids));

        $qb->getQuery()->getResult();
    }
}
