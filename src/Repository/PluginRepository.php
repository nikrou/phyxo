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

use App\Entity\Plugin;
use App\Enum\ExtensionStateType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Plugin>
 */
class PluginRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Plugin::class);
    }

    /**
     * @return Plugin[]
     */
    public function findAllByState(?ExtensionStateType $state = null)
    {
        $qb = $this->createQueryBuilder('p');

        if ($state instanceof ExtensionStateType) {
            $qb->where('p.state = :state');
            $qb->setParameter('state', $state);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Read from the database, not from the entities already loaded.
     */
    public function findVersion(string $plugin_id): ?string
    {
        $versions = $this->createQueryBuilder('p')
            ->select('p.version')
            ->where('p.id = :id')
            ->setParameter('id', $plugin_id)
            ->getQuery()
            ->getSingleColumnResult();

        return isset($versions[0]) && is_string($versions[0]) ? $versions[0] : null;
    }

    public function addPlugin(Plugin $plugin): void
    {
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();
    }

    public function updateVersion(string $plugin_id, string $version): void
    {
        $qb = $this->createQueryBuilder('p');
        $qb->update();
        $qb->set('p.version', ':version');
        $qb->where('p.id = :id');
        $qb->setParameter('id', $plugin_id);
        $qb->setParameter('version', $version);

        $qb->getQuery()->getResult();
    }

    public function updateState(string $plugin_id, ExtensionStateType $state): void
    {
        $qb = $this->createQueryBuilder('p');
        $qb->update();
        $qb->set('p.state', ':state');
        $qb->where('p.id = :id');
        $qb->setParameter('id', $plugin_id);
        $qb->setParameter('state', $state);

        $qb->getQuery()->getResult();
    }

    public function deactivateNonStandardPlugins(): void
    {
        $qb = $this->createQueryBuilder('p');
        $qb->update();
        $qb->set('p.state', ':state_inactive');
        $qb->setParameter('state_inactive', ExtensionStateType::INACTIVE);
        $qb->where('p.state = :state_active');
        $qb->setParameter('state_active', ExtensionStateType::ACTIVE);

        $qb->getQuery()->getResult();
    }

    public function deleteById(string $plugin_id): void
    {
        // not a DQL DELETE: the loaded entity would stay in the identity map, and installing the plugin again
        // in the same request (restore) would fail
        $plugin = $this->find($plugin_id);
        if ($plugin === null) {
            return;
        }

        $this->getEntityManager()->remove($plugin);
        $this->getEntityManager()->flush();
    }
}
