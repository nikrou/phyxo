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

use App\Entity\Theme;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Theme>
 */
class ThemeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Theme::class);
    }

    /**
     * @return list<string>
     */
    public function findIds(): array
    {
        /** @var list<string> $ids */
        $ids = $this->createQueryBuilder('t')->select('t.id')->orderBy('t.id')->getQuery()->getSingleColumnResult();

        return $ids;
    }

    public function addTheme(Theme $theme): void
    {
        $this->getEntityManager()->persist($theme);
        $this->getEntityManager()->flush();
    }

    public function updateVersion(string $theme_id, string $version): void
    {
        $qb = $this->createQueryBuilder('t');
        $qb->update();
        $qb->set('t.version', ':version');
        $qb->setParameter('version', $version);
        $qb->where('t.id = :id');
        $qb->setParameter('id', $theme_id);

        $qb->getQuery()->execute();
    }

    public function deleteById(string $theme_id): void
    {
        $this->deleteByIds([$theme_id]);
    }

    /**
     * @param string[] $theme_ids
     */
    public function deleteByIds(array $theme_ids): void
    {
        $qb = $this->createQueryBuilder('t');
        $qb->where($qb->expr()->in('t.id', ':ids'));
        $qb->setParameter('ids', $theme_ids);
        $qb->delete();

        $qb->getQuery()->getResult();
    }
}
