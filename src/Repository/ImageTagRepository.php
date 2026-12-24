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
use App\Enum\UserPrivacyLevelType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ImageTag>
 */
class ImageTagRepository extends ServiceEntityRepository
{
    use ValidatedConditionTrait;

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
        $existing = [];
        foreach ($this->findBy(['tag' => $destination]) as $image_tag) {
            $existing[$image_tag->getImage()->getId()] = $image_tag;
        }

        foreach ($this->findBy(['tag' => $source]) as $image_tag) {
            $copy = $existing[$image_tag->getImage()->getId()] ?? null;
            if ($copy instanceof ImageTag && (!$this->isPendingAddition($copy) || $this->isPendingAddition($image_tag))) {
                continue;
            }

            if (!$copy instanceof ImageTag) {
                $copy = new ImageTag();
                $copy->setImage($image_tag->getImage());
                $copy->setTag($destination);
            }

            $copy->setCreatedBy($image_tag->getCreatedBy());
            $copy->setValidated($image_tag->isValidated());
            $copy->setStatus($image_tag->getStatus());
            $this->getEntityManager()->persist($copy);
        }

        $this->getEntityManager()->flush();
    }

    private function isPendingAddition(ImageTag $image_tag): bool
    {
        return !$image_tag->isValidated() && $image_tag->getStatus() !== ImageTag::STATUS_TO_DELETE;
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
     * @return ($count_only is true ? int : ImageTag[])
     */
    public function getPendingTags(bool $count_only = false): array|int
    {
        $qb = $this->createQueryBuilder('it');
        $qb->leftJoin('it.tag', 't');

        $qb->where('it.validated = :validated');
        $qb->setParameter('validated', false);
        $qb->andWhere($qb->expr()->isNotNull('it.created_by'));

        if ($count_only) {
            $qb->select('COUNT(1)');

            return (int) $qb->getQuery()->getSingleScalarResult();
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $forbidden_albums
     *
     * @return array<array{ImageTag, counter: int}>
     */
    public function getAvailableTags(int $user_id, array $forbidden_albums, UserPrivacyLevelType $level, bool $show_pending_added_tags = false, bool $show_pending_deleted_tags = false)
    {
        $qb = $this->createQueryBuilder('it');
        $qb->addSelect('COUNT(it.image) AS counter');
        $qb->leftJoin('it.image', 'i');
        $qb->leftJoin('it.tag', 't');
        $qb->addSelect('t');

        $this->addValidatedCondition($qb, $user_id, $show_pending_added_tags, $show_pending_deleted_tags);

        if ($forbidden_albums !== []) {
            $qb->leftJoin('i.imageAlbums', 'ia');
            $qb->andWhere($qb->expr()->notIn('ia.album', $forbidden_albums));
        }

        ImageRepository::addLevelCondition($qb, $level);

        $qb->groupBy('it.validated, it.status, it.image, it.tag, t.id');
        $qb->orderBy('it.tag');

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

    /**
     * @param array<int, array<int>> $tagIdsByImageId
     */
    public function deleteRequestedAdditions(array $tagIdsByImageId): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $this->wherePendingRequest($qb, ImageTag::STATUS_TO_ADD, $tagIdsByImageId);

        $qb->getQuery()->getResult();
    }

    /**
     * @param array<int, array<int>> $tagIdsByImageId
     */
    public function cancelRequestedDeletions(array $tagIdsByImageId): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->update();
        $qb->set('it.validated', ':now_validated');
        $qb->setParameter('now_validated', true);
        $qb->set('it.status', ':now_status');
        $qb->setParameter('now_status', ImageTag::STATUS_TO_ADD);
        $this->wherePendingRequest($qb, ImageTag::STATUS_TO_DELETE, $tagIdsByImageId);

        $qb->getQuery()->getResult();
    }

    /**
     * @param array<int, array<int>> $tagIdsByImageId
     */
    private function wherePendingRequest(QueryBuilder $qb, int $status, array $tagIdsByImageId): void
    {
        $qb->where('it.validated = :validated');
        $qb->setParameter('validated', false);
        $qb->andWhere('it.status = :status');
        $qb->setParameter('status', $status);

        $images = $qb->expr()->orX();

        $bind_param_index = 0;
        foreach ($tagIdsByImageId as $image_id => $tag_ids) {
            $bind_param_index++;
            $images->add(
                $qb->expr()->andX(
                    $qb->expr()->eq('it.image', ':image_id' . $bind_param_index),
                    $qb->expr()->in('it.tag', ':tag_ids' . $bind_param_index)
                )
            );
            $qb->setParameter('image_id' . $bind_param_index, (int) $image_id);
            $qb->setParameter('tag_ids' . $bind_param_index, array_map(intval(...), $tag_ids));
        }

        $qb->andWhere($images);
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

    public function validatedImageTag(int $image_id, int $tag_id): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->update();
        $qb->set('it.validated', ':validated');
        $qb->setParameter('validated', true);
        $qb->where('it.image = :image_id');
        $qb->andWhere('it.tag = :tag_id');
        $qb->setParameter('image_id', $image_id);
        $qb->setParameter('tag_id', $tag_id);

        $qb->getQuery()->getResult();
    }

    /**
     * A tag whose deletion is only proposed is still accepted.
     */
    public static function addAcceptedCondition(QueryBuilder $qb): void
    {
        $qb->andWhere($qb->expr()->orX('it.validated = :accepted', 'it.status = :to_delete'));
        $qb->setParameter('accepted', true);
        $qb->setParameter('to_delete', ImageTag::STATUS_TO_DELETE);
    }

    /**
     * @param int[] $tag_ids
     * @param int[] $image_ids
     *
     * @return ImageTag[]
     */
    public function findImageTags(array $tag_ids, array $image_ids)
    {
        $qb = $this->createQueryBuilder('it');
        $qb->where($qb->expr()->in('it.tag', $tag_ids));
        $qb->andWhere($qb->expr()->in('it.image', $image_ids));
        self::addAcceptedCondition($qb);
        $qb->orderBy('it.image');

        return $qb->getQuery()->getResult();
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

    public function deleteMarkDeletedAndValidated(): void
    {
        $qb = $this->createQueryBuilder('it');
        $qb->delete();
        $qb->where('it.status = :status');
        $qb->setParameter('status', ImageTag::STATUS_TO_DELETE);
        $qb->andWhere('it.validated = :validated');
        $qb->setParameter('validated', true);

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
}
