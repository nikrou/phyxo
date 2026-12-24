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

use App\Entity\Tag;
use App\Repository\Criteria\VisibleImageCriteria;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Tag>
 */
class TagRepository extends ServiceEntityRepository
{
    use MaxLastModifiedTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    public function addOrUpdateTag(Tag $tag): int
    {
        $this->getEntityManager()->persist($tag);
        $this->getEntityManager()->flush();

        return $tag->getId();
    }

    /**
     * @param string[] $names
     * @param string[] $url_names
     *
     * @return Tag[]
     */
    public function findByNamesOrUrlNames(array $names, array $url_names)
    {
        return $this->findByIdsOrNamesOrUrlNames([], $names, $url_names);
    }

    /**
     * @param int[]    $ids
     * @param string[] $names
     * @param string[] $url_names
     *
     * @return Tag[]
     */
    public function findByIdsOrNamesOrUrlNames(array $ids = [], array $names = [], array $url_names = [])
    {
        $qb = $this->createQueryBuilder('t');

        if ($ids !== []) {
            $qb->where($qb->expr()->in('t.id', $ids));
        }

        if ($names !== []) {
            $qb->orWhere($qb->expr()->in('t.name', $names));
        }

        if ($url_names !== []) {
            $qb->orWhere($qb->expr()->in('t.url_name', $url_names));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $items
     * @param int[] $excluded_tag_ids
     *
     * @return array<array<string|int, Tag|int|string>>
     */
    public function getCommonTags(array $items, int $max_tags, array $excluded_tag_ids = [])
    {
        $qb = $this->createQueryBuilder('t');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->addSelect('COUNT(1) AS counter');

        if ($items !== []) {
            $qb->where($qb->expr()->in('it.image', $items));
        }

        if ($excluded_tag_ids !== []) {
            $qb->andWhere($qb->expr()->notIn('t.id', $excluded_tag_ids));
        }

        $qb->groupBy('t.id');

        if ($max_tags > 0) {
            $qb->orderBy('counter', SortDirection::Descending);
            $qb->setMaxResults($max_tags);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Tag[]
     */
    public function getOrphanTags()
    {
        $qb = $this->createQueryBuilder('t');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->where($qb->expr()->isNull('it.tag'));

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<array<string, string|int>>
     */
    public function findImageWithNoTag()
    {
        $qb = $this->createQueryBuilder('t');
        $qb->select('IDENTITY(it.image) AS image_id');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->where($qb->expr()->isNull('it.tag'));

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $ids
     */
    public function deleteTags(array $ids): void
    {
        $qb = $this->createQueryBuilder('t');
        $qb->delete();
        $qb->where($qb->expr()->in('t.id', $ids));

        $qb->getQuery()->getResult();
    }

    public function delete(Tag $tag): void
    {
        $this->getEntityManager()->remove($tag);
        $this->getEntityManager()->flush();
    }

    /**
     * @return Tag[]
     */
    public function getTagsByImage(int $image_id)
    {
        $qb = $this->createQueryBuilder('t');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->where('it.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return list<array{tag: Tag, image_count: int}>
     */
    public function findVisibleWithImageCount(VisibleImageCriteria $criteria, ?int $tag_id = null, ?string $name = null, int $offset = 0, ?int $limit = null): array
    {
        $qb = $this->createVisibleQueryBuilder($criteria, $tag_id, $name);
        $qb->addSelect('COUNT(DISTINCT visible_image.id) AS image_count');
        $qb->groupBy('t.id');
        $qb->orderBy('t.name', SortDirection::Ascending);
        $qb->addOrderBy('t.id', SortDirection::Ascending);
        $qb->setFirstResult($offset);
        $qb->setMaxResults($limit);

        $result = $qb->getQuery()->getResult();
        $tags = [];
        foreach (is_array($result) ? $result : [] as $row) {
            if (is_array($row) && ($row[0] ?? null) instanceof Tag && is_numeric($row['image_count'] ?? null)) {
                $tags[] = ['tag' => $row[0], 'image_count' => (int) $row['image_count']];
            }
        }

        return $tags;
    }

    public function countVisible(VisibleImageCriteria $criteria, ?string $name = null): int
    {
        $qb = $this->createVisibleQueryBuilder($criteria, null, $name);
        $qb->select('COUNT(DISTINCT t.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return list<array{tag: Tag, image_count: int}>
     */
    public function findAvailableWithImageCount(VisibleImageCriteria $criteria): array
    {
        $qb = $this->createAvailableQueryBuilder($criteria);
        // an image_tag row is unique for an image and a tag, and the criteria filter the images without joining their albums
        $qb->addSelect('COUNT(it.image) AS image_count');
        $qb->groupBy('t.id');

        $tags = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            if (is_array($row) && ($row[0] ?? null) instanceof Tag && is_numeric($row['image_count'] ?? null)) {
                $tags[] = ['tag' => $row[0], 'image_count' => (int) $row['image_count']];
            }
        }

        return $tags;
    }

    public function countAvailable(VisibleImageCriteria $criteria): int
    {
        $qb = $this->createAvailableQueryBuilder($criteria);
        $qb->select('COUNT(DISTINCT t.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function createAvailableQueryBuilder(VisibleImageCriteria $criteria): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t');
        $qb->innerJoin('t.imageTags', 'it');
        $qb->innerJoin('it.image', 'i');
        $criteria->apply($qb, 'i');

        return $qb;
    }

    /**
     * @param list<int> $image_ids
     *
     * @return array<int, list<Tag>>
     */
    public function findByImages(array $image_ids): array
    {
        if ($image_ids === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('t');
        $qb->addSelect('IDENTITY(it.image) AS image_id');
        $qb->innerJoin('t.imageTags', 'it');
        $qb->where($qb->expr()->in('it.image', ':image_ids'));
        $qb->setParameter('image_ids', $image_ids);
        $qb->orderBy('t.name', SortDirection::Ascending);

        $result = $qb->getQuery()->getResult();
        $tags = [];
        foreach (is_array($result) ? $result : [] as $row) {
            if (is_array($row) && ($row[0] ?? null) instanceof Tag && is_numeric($row['image_id'] ?? null)) {
                $tags[(int) $row['image_id']][] = $row[0];
            }
        }

        return $tags;
    }

    /**
     * Aliases and parameters must not clash with those of VisibleImageCriteria::apply().
     */
    private function createVisibleQueryBuilder(VisibleImageCriteria $criteria, ?int $tag_id, ?string $name): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t');
        $qb->innerJoin('t.imageTags', 'visible_it');
        $qb->innerJoin('visible_it.image', 'visible_image');
        $criteria->apply($qb, 'visible_image');

        if ($tag_id !== null) {
            $qb->andWhere('t.id = :tag_id');
            $qb->setParameter('tag_id', $tag_id);
        }

        $name = trim((string) $name);
        if ($name !== '') {
            $qb->andWhere("LOWER(t.name) LIKE :tag_name ESCAPE '!'");
            $qb->setParameter('tag_name', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($name)) . '%');
        }

        return $qb;
    }
}
