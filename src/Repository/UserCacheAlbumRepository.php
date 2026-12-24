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

use App\Entity\UserCacheAlbum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UserCacheAlbum>
 */
class UserCacheAlbumRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UserCacheAlbum::class);
    }

    /**
     * Written without entities: the entity manager can still hold rows deleted by a query, and would refuse new ones with the same ids.
     *
     * @param array<int, array{date_last: ?string, max_date_last: ?string, nb_images: int, count_images: int, nb_categories: int, count_categories: int}> $albums indexed by album id
     */
    public function replaceForUser(int $user_id, array $albums): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $table = $this->getClassMetadata()->getTableName();
        $connection->transactional(static function (Connection $connection) use ($table, $user_id, $albums): void {
            $connection->delete($table, ['user_id' => $user_id]);
            foreach ($albums as $album_id => $album) {
                $connection->insert($table, [
                    'user_id' => $user_id,
                    'cat_id' => $album_id,
                    'date_last' => $album['date_last'],
                    'max_date_last' => $album['max_date_last'],
                    'nb_images' => $album['nb_images'],
                    'count_images' => $album['count_images'],
                    'nb_categories' => $album['nb_categories'],
                    'count_categories' => $album['count_categories'],
                ]);
            }
        });
    }

    public function deleteAll(): void
    {
        $qb = $this->createQueryBuilder('ucc');
        $qb->delete();

        $qb->getQuery()->getResult();
    }

    public function deleteForUser(int $user_id): void
    {
        $qb = $this->createQueryBuilder('ucc');
        $qb->delete();
        $qb->where('ucc.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $album_ids
     */
    public function deleteForAlbums(array $album_ids): void
    {
        $qb = $this->createQueryBuilder('ucc');
        $qb->delete();

        if ($album_ids !== []) {
            $qb->where($qb->expr()->in('ucc.album', $album_ids));
        }

        $qb->getQuery()->getResult();
    }

    public function updateUserRepresentativePicture(int $user_id, int $album_id, int $image_id): void
    {
        $qb = $this->createQueryBuilder('ucc');
        $qb->update();
        $qb->set('ucc.user_representative_picture', $image_id);
        $qb->where('ucc.user = :user_id');
        $qb->setParameter('user_id', $user_id);
        $qb->andWhere('ucc.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        $qb->getQuery()->getResult();
    }

    public function unsetUserRepresentativePictureForAlbum(int $album_id): void
    {
        $qb = $this->createQueryBuilder('ucc');
        $qb->update();
        $qb->set('ucc.user_representative_picture', ':user_representative_picture');
        $qb->setParameter('user_representative_picture', null);
        $qb->where('ucc.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        $qb->getQuery()->getResult();
    }

    /**
     * Only the albums with a cache entry for the user: non admins get none for empty albums.
     * $parent_id: the direct sub-albums of that album, 0 for the top-level albums, null for all.
     *
     * @param list<int> $forbidden_albums
     *
     * @return list<UserCacheAlbum>
     */
    public function findVisibleAlbums(int $user_id, array $forbidden_albums, ?int $album_id = null, ?int $parent_id = null): array
    {
        $qb = $this->createQueryBuilder('ucc');
        $qb->addSelect('a');
        $qb->innerJoin('ucc.album', 'a');
        $qb->where('ucc.user = :user_id');
        $qb->setParameter('user_id', $user_id);

        if ($forbidden_albums !== []) {
            $qb->andWhere($qb->expr()->notIn('a.id', ':forbidden_albums'));
            $qb->setParameter('forbidden_albums', $forbidden_albums);
        }

        if ($album_id !== null) {
            $qb->andWhere('a.id = :album_id');
            $qb->setParameter('album_id', $album_id);
        }

        if ($parent_id === 0) {
            $qb->andWhere($qb->expr()->isNull('a.parent'));
        } elseif ($parent_id !== null) {
            $qb->andWhere('a.parent = :parent_id');
            $qb->setParameter('parent_id', $parent_id);
        }

        $result = $qb->getQuery()->setHint(Query::HINT_REFRESH, true)->getResult();

        return is_array($result) ? array_values(array_filter($result, static fn (mixed $userCacheAlbum): bool => $userCacheAlbum instanceof UserCacheAlbum)) : [];
    }
}
