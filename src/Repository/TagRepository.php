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

use App\Entity\ImageTag;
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
    use ValidatedConditionTrait;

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
    public function getCommonTags(int $user_id, array $items, int $max_tags, array $excluded_tag_ids = [])
    {
        $qb = $this->createQueryBuilder('t');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->addSelect('COUNT(1) AS counter');

        if ($items !== []) {
            $qb->where($qb->expr()->in('it.image', $items));
        }

        $this->addValidatedCondition($qb, $user_id);

        if ($excluded_tag_ids !== []) {
            $qb->andWhere($qb->expr()->notIn('t.id', $excluded_tag_ids));
        }

        $qb->groupBy('it.validated, it.created_by, it.status, t.id');

        if ($max_tags > 0) {
            $qb->orderBy('counter', SortDirection::Descending);
            $qb->setMaxResults($max_tags);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Tag[]
     */
    public function getRelatedTags(int $user_id, int $image_id, int $max_tags, bool $show_pending_added_tags, bool $show_pending_deleted_tags = false)
    {
        $qb = $this->createQueryBuilder('t');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->addSelect('it');
        $qb->where('it.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        $this->addValidatedCondition($qb, $user_id, $show_pending_added_tags, $show_pending_deleted_tags);

        if ($max_tags > 0) {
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
    public function getTagsByImage(int $image_id, ?bool $validated = null)
    {
        $qb = $this->createQueryBuilder('t');
        $qb->leftJoin('t.imageTags', 'it');
        $qb->where('it.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        if (!is_null($validated)) {
            $qb->andWhere('it.validated = :validated');
            $qb->setParameter('validated', $validated);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Only the validated tags of the images visible with the criteria count.
     *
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
     * Unlike findVisibleWithImageCount(), the tags waiting for validation that the user added or removed count when the configuration shows them.
     *
     * @return list<array{tag: Tag, image_count: int}>
     */
    public function findAvailableWithImageCount(int $user_id, VisibleImageCriteria $criteria, bool $show_pending_added_tags = false, bool $show_pending_deleted_tags = false): array
    {
        $qb = $this->createAvailableQueryBuilder($user_id, $criteria, $show_pending_added_tags, $show_pending_deleted_tags);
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

    public function countAvailable(int $user_id, VisibleImageCriteria $criteria, bool $show_pending_added_tags = false, bool $show_pending_deleted_tags = false): int
    {
        $qb = $this->createAvailableQueryBuilder($user_id, $criteria, $show_pending_added_tags, $show_pending_deleted_tags);
        $qb->select('COUNT(DISTINCT t.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function createAvailableQueryBuilder(int $user_id, VisibleImageCriteria $criteria, bool $show_pending_added_tags, bool $show_pending_deleted_tags): QueryBuilder
    {
        $qb = $this->createQueryBuilder('t');
        $qb->innerJoin('t.imageTags', 'it');
        $qb->innerJoin('it.image', 'i');
        $this->addValidatedCondition($qb, $user_id, $show_pending_added_tags, $show_pending_deleted_tags);
        $criteria->apply($qb, 'i');

        return $qb;
    }

    /**
     * @param list<int> $image_ids
     *
     * @return array<int, list<Tag>>
     */
    public function findValidatedByImages(array $image_ids): array
    {
        if ($image_ids === []) {
            return [];
        }

        $qb = $this->createQueryBuilder('t');
        $qb->addSelect('IDENTITY(it.image) AS image_id');
        $qb->innerJoin('t.imageTags', 'it', 'WITH', 'it.validated = :validated AND it.status = :status');
        $qb->setParameter('validated', true);
        $qb->setParameter('status', ImageTag::STATUS_TO_ADD);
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
        $qb->innerJoin('t.imageTags', 'visible_it', 'WITH', 'visible_it.validated = :visible_tag_validated AND visible_it.status = :visible_tag_status');
        $qb->setParameter('visible_tag_validated', true);
        $qb->setParameter('visible_tag_status', ImageTag::STATUS_TO_ADD);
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
