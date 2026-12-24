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
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ImageTag>
 */
class ImageTagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ImageTag::class);
    }

    public function addOrUpdateImageTag(ImageTag $image_tag): void
    {
        $this->getEntityManager()->persist($image_tag);
        $this->getEntityManager()->flush();
    }

    public function copyToTag(Tag $source, Tag $destination): void
    {
        $tagged = [];
        foreach ($this->findBy(['tag' => $destination]) as $image_tag) {
            $tagged[$image_tag->getImage()->getId()] = true;
        }

        foreach ($this->findBy(['tag' => $source]) as $image_tag) {
            if (isset($tagged[$image_tag->getImage()->getId()])) {
                continue;
            }

            $copy = new ImageTag();
            $copy->setImage($image_tag->getImage());
            $copy->setTag($destination);
            $copy->setCreatedBy($image_tag->getCreatedBy());
            $this->getEntityManager()->persist($copy);
        }

        $this->getEntityManager()->flush();
    }

    /**
     * @return array<array{tag_id: int, counter: int}>
     */
    public function getTagCounters()
    {
        $qb = $this->createQueryBuilder('it');
        $qb->select('IDENTITY(it.tag) AS tag_id, COUNT(it.image) AS counter');
        $qb->groupBy('it.tag');

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $images
     * @param int[] $tags
     */
    public function deleteByImagesAndTags(array $images, array $tags): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $qb->where($qb->expr()->in('it.image', $images));
        $qb->andWhere($qb->expr()->in('it.tag', $tags));

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $image_ids
     */
    public function deleteByImageIds(array $image_ids): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $qb->where($qb->expr()->in('it.image', $image_ids));

        $qb->getQuery()->getResult();
    }

    public function deleteForImage(int $image_id): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $qb->where('it.image = :image_id');
        $qb->setParameter('image_id', $image_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $tags
     */
    public function deleteByImageAndTags(int $image_id, array $tags): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $qb->where('it.image = :image_id');
        $qb->setParameter('image_id', $image_id);
        $qb->andWhere($qb->expr()->in('it.tag', $tags));

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $tag_ids
     *
     * @return ImageTag[]
     */
    public function findImageByTags(array $tag_ids)
    {
        $qb = $this->createQueryBuilder('it');
        $qb->where($qb->expr()->in('it.tag', $tag_ids));

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array<array<string, string|int>>
     */
    public function findImageIds()
    {
        $qb = $this->createQueryBuilder('it');
        $qb->select('DISTINCT(IDENTITY(it.image)) AS image_id');

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $ids
     */
    public function deleteByTagIds(array $ids): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $qb->where($qb->expr()->in('it.tag', $ids));

        $qb->getQuery()->getResult();
    }

    public function removeCreatedByKey(int $user_id): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->update();
        $qb->set('it.created_by', ':null');
        $qb->setParameter('null', null);

        $qb->where('it.created_by = :created_by');
        $qb->setParameter('created_by', $user_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @return array<int, int>
     */
    public function countImagesByTag(): array
    {
        $qb = $this->createQueryBuilder('it');
        $qb->select('IDENTITY(it.tag) AS tag, COUNT(it.image) AS counter');
        $qb->groupBy('it.tag');

        $counts = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            if (is_array($row) && is_numeric($row['tag'] ?? null) && is_numeric($row['counter'] ?? null)) {
                $counts[(int) $row['tag']] = (int) $row['counter'];
            }
        }

        return $counts;
    }
}
