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

use App\Entity\ImageAlbum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<ImageAlbum>
 */
class ImageAlbumRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImageAlbum::class);
    }

    public function addOrUpdateImageAlbum(ImageAlbum $image_album): void
    {
        $this->getEntityManager()->persist($image_album);
        $this->getEntityManager()->flush();
    }

    /**
     * @param int[] $forbidden_albums
     * @param int[] $image_ids
     */
    public function countTotalImages(string $access_type, array $forbidden_albums = [], array $image_ids = []): int
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->select('count(distinct(ia.image))');

        if ($forbidden_albums !== []) {
            $qb->where($qb->expr()->notIn('ia.album', $forbidden_albums));
        }

        if ($image_ids !== []) {
            if ($access_type === 'NOT IN') {
                $qb->andWhere($qb->expr()->notIn('ia.image', $image_ids));
            } else {
                $qb->andWhere($qb->expr()->in('ia.image', $image_ids));
            }
        }

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function findRandomRepresentant(int $album_id): int
    {
        // avoid rand() in sql query
        $qb = $this->createQueryBuilder('ia');
        $qb->select('count(1)');
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        $nb_images = (int) $qb->getQuery()->getSingleScalarResult();

        if ($nb_images > 0) {
            $qb = $this->createQueryBuilder('ia');
            $qb->select('IDENTITY(ia.image)');
            $qb->where('ia.album = :album_id');
            $qb->setParameter('album_id', $album_id);
            $qb->setFirstResult(random_int(0, $nb_images - 1));
            $qb->setMaxResults(1);

            return (int) $qb->getQuery()->getSingleScalarResult();
        }

        return 0;
    }

    /**
     * @param int[] $album_ids
     *
     * @return array<mixed> values of the first selected column (_to)
     */
    public function dateOfAlbums(array $album_ids)
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->select('MAX(i.date_creation) AS _to, MIN(i.date_creation) AS _from');
        $qb->leftJoin('ia.image', 'i');
        $qb->where($qb->expr()->in('ia.album', $album_ids));
        $qb->groupBy('ia.album');

        return $qb->getQuery()->getSingleColumnResult();
    }

    /**
     * @return array<int, int|string>
     */
    public function countImagesByAlbum(): array
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->select('IDENTITY(ia.album) AS album, COUNT(1) AS counter');
        $qb->groupBy('ia.album');

        $results = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            $results[$row['album']] = $row['counter'];
        }

        return $results;
    }

    public function isImageAssociatedToAlbum(int $image_id, int $album_id): bool
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->select('COUNT(1)');
        $qb->where('ia.image = :image_id');
        $qb->setParameter('image_id', $image_id);
        $qb->andWhere('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        return (int) $qb->getQuery()->getSingleScalarResult() === 1;
    }

    public function maxRankForAlbum(int $album_id): int
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->select('MAX(ia.rank)');
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param int[] $ids
     *
     * @return array<int, int>
     */
    public function findMaxRankForEachAlbums(array $ids): array
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->select('IDENTITY(ia.album) as album, MAX(ia.rank) as max');
        $qb->where($qb->expr()->isNotNull('ia.rank'));
        $qb->andWhere($qb->expr()->in('ia.album', $ids));
        $qb->groupBy('ia.album');

        $results = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            $results[$row['album']] = $row['max'];
        }

        return $results;
    }

    public function updateRankForAlbum(int $rank, int $album_id): void
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->update();
        $qb->set('ia.rank', 'ia.rank + 1');
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);
        $qb->andWhere($qb->expr()->isNotNull('ia.rank'));
        $qb->andWhere('ia.rank >= :rank');
        $qb->setParameter('rank', $rank);

        $qb->getQuery()->getResult();
    }

    public function updateRankForImage(int $rank, int $image_id, int $album_id): void
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->update();
        $qb->set('ia.rank', ':rank');
        $qb->setParameter('rank', $rank);
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);
        $qb->andWhere('ia.image = :image');
        $qb->setParameter('image', $image_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $ids
     * @param int[] $image_ids
     */
    public function deleteByAlbum(array $ids = [], array $image_ids = []): void
    {
        if ($ids === [] && $image_ids === []) {
            return;
        }

        $qb = $this->createQueryBuilder('ia');
        $qb->delete();

        if ($ids !== []) {
            $qb->where($qb->expr()->in('ia.album', $ids));
        }

        if ($image_ids !== []) {
            $qb->andWhere($qb->expr()->in('ia.image', $image_ids));
        }

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $ids
     */
    public function deleteByImages(array $ids = []): void
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->delete();

        if ($ids !== []) {
            $qb->where($qb->expr()->in('ia.image', $ids));
        }

        $qb->getQuery()->getResult();
    }

    public function getAlbumWithLastPhotoAdded(): ?ImageAlbum
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->orderBy('ia.image', SortDirection::Descending);
        $qb->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * @param int[] $forbidden_albums
     *
     * @return ImageAlbum[]
     */
    public function getRelatedAlbum(int $image_id, array $forbidden_albums = [])
    {
        $qb = $this->createQueryBuilder('ia');
        $qb->where('ia.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        if ($forbidden_albums !== []) {
            $qb->andWhere($qb->expr()->notIn('ia.album', $forbidden_albums));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<int> $image_ids
     * @param list<int> $forbidden_albums
     *
     * @return array<int, list<int>>
     */
    public function findAllowedAlbumIdsByImages(array $image_ids, array $forbidden_albums): array
    {
        if ($image_ids === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('ia');
        $qb->select('IDENTITY(ia.image) AS image_id', 'IDENTITY(ia.album) AS album_id');
        $qb->where($qb->expr()->in('ia.image', ':image_ids'));
        $qb->setParameter('image_ids', $image_ids);
        if ($forbidden_albums !== []) {
            $qb->andWhere($qb->expr()->notIn('ia.album', ':forbidden_albums'));
            $qb->setParameter('forbidden_albums', $forbidden_albums);
        }

        $qb->orderBy('ia.album', SortDirection::Ascending);

        $album_ids = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            if (is_array($row) && is_numeric($row['image_id'] ?? null) && is_numeric($row['album_id'] ?? null)) {
                $album_ids[(int) $row['image_id']][] = (int) $row['album_id'];
            }
        }

        return $album_ids;
    }

    /**
     * @param list<int> $album_ids
     *
     * @return list<int>
     */
    public function findImageIdsInAlbums(array $album_ids): array
    {
        if ($album_ids === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('ia');
        $qb->select('DISTINCT IDENTITY(ia.image) AS image');
        $qb->where($qb->expr()->in('ia.album', ':album_ids'));
        $qb->setParameter('album_ids', $album_ids);

        return array_values(array_map(intval(...), $qb->getQuery()->getSingleColumnResult()));
    }

    /**
     * @param list<int> $image_ids
     * @param list<int> $album_ids
     *
     * @return list<int>
     */
    public function findImageIdsOutsideAlbums(array $image_ids, array $album_ids): array
    {
        if ($image_ids === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('ia');
        $qb->select('DISTINCT IDENTITY(ia.image) AS image');
        $qb->where($qb->expr()->in('ia.image', ':image_ids'));
        $qb->setParameter('image_ids', $image_ids);
        if ($album_ids !== []) {
            $qb->andWhere($qb->expr()->notIn('ia.album', ':album_ids'));
            $qb->setParameter('album_ids', $album_ids);
        }

        return array_values(array_map(intval(...), $qb->getQuery()->getSingleColumnResult()));
    }
}
