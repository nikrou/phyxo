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

use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\TagProposal;
use App\Entity\User;
use App\Enum\TagProposalAction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TagProposal>
 */
class TagProposalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TagProposal::class);
    }

    public function add(TagProposal $proposal): void
    {
        $this->getEntityManager()->persist($proposal);
        $this->getEntityManager()->flush();
    }

    /**
     * @param list<TagProposal> $proposals
     */
    public function remove(array $proposals): void
    {
        foreach ($proposals as $proposal) {
            $this->getEntityManager()->remove($proposal);
        }

        $this->getEntityManager()->flush();
    }

    /**
     * @return list<TagProposal>
     */
    public function findByImageAndUser(Image $image, User $user): array
    {
        return $this->findBy(['image' => $image, 'proposed_by' => $user], ['id' => 'ASC']);
    }

    /**
     * @param int[] $ids
     */
    public function deleteByIds(array $ids): void
    {
        $this->deleteBy('id', $ids);
    }

    /**
     * @param int[] $image_ids
     */
    public function deleteByImageIds(array $image_ids): void
    {
        $this->deleteBy('image', $image_ids);
    }

    /**
     * @param int[] $tag_ids
     */
    public function deleteByTagIds(array $tag_ids): void
    {
        $this->deleteBy('tag', $tag_ids);
    }

    public function forgetUser(int $user_id): void
    {
        $qb = $this->createQueryBuilder('p');
        $qb->update();
        $qb->set('p.proposed_by', ':null');
        $qb->setParameter('null', null);
        $qb->where('p.proposed_by = :user_id');
        $qb->setParameter('user_id', $user_id);

        $qb->getQuery()->execute();
    }

    /**
     * Additions of a tag the image has now, and deletions of a tag it no longer has.
     */
    public function deleteObsolete(): void
    {
        $hasTag = sprintf('SELECT 1 FROM %s it WHERE it.image = p.image AND it.tag = p.tag', ImageTag::class);
        $stillHasTag = sprintf('SELECT 1 FROM %s kept_it WHERE kept_it.image = p.image AND kept_it.tag = p.tag', ImageTag::class);
        $hasTagOfThatName = sprintf('SELECT 1 FROM %s named_it JOIN named_it.tag t WHERE named_it.image = p.image AND t.name = p.new_tag_name', ImageTag::class);

        $qb = $this->createQueryBuilder('p');
        $qb->select('p.id');
        $qb->where(sprintf('p.action = :add AND (EXISTS (%s) OR EXISTS (%s))', $hasTag, $hasTagOfThatName));
        $qb->orWhere(sprintf('p.action = :delete AND NOT EXISTS (%s)', $stillHasTag));
        $qb->setParameter('add', TagProposalAction::ADD);
        $qb->setParameter('delete', TagProposalAction::DELETE);

        $this->deleteBy('id', $qb->getQuery()->getSingleColumnResult());
    }

    /**
     * @param 'id'|'image'|'tag' $field
     * @param array<mixed>       $ids
     */
    private function deleteBy(string $field, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $qb = $this->createQueryBuilder('p');
        $qb->delete();
        $qb->where($qb->expr()->in('p.' . $field, ':ids'));
        $qb->setParameter('ids', $ids);

        $qb->getQuery()->execute();
    }
}
