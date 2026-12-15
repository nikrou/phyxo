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

namespace App\Repository\Criteria;

use App\Entity\ImageAlbum;
use App\Entity\ImageTag;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use Doctrine\ORM\QueryBuilder;

/**
 * Restricts a query to the images a user is allowed to see, optionally narrowed down by albums, tags or a search string.
 *
 * An image is visible when its privacy level is not above the user's level and it belongs to at least one
 * album that is not forbidden to the user (see UserProvider::calculatePermissions()).
 *
 * Repository methods listing images for users take this criteria rather than a bare list of forbidden albums,
 * so that the privacy level cannot be forgotten.
 */
final readonly class VisibleImageCriteria
{
    /**
     * @param list<int> $forbiddenAlbums albums the user cannot see
     * @param list<int> $albumIds        only images belonging to one of these (non forbidden) albums; empty: no restriction
     * @param list<int> $tagIds          only images carrying these validated tags; empty: no restriction
     * @param bool      $allTags         true: images must carry every tag, false: at least one
     * @param ?string   $search          words searched in name, description, author and file name
     */
    public function __construct(
        private array $forbiddenAlbums,
        private UserPrivacyLevelType $level,
        private array $albumIds = [],
        private array $tagIds = [],
        private bool $allTags = true,
        private ?string $search = null,
    ) {
    }

    /**
     * Images the given user is allowed to see: the user must have been loaded by the UserProvider,
     * which computes the forbidden albums.
     */
    public static function forUser(User $user): self
    {
        return new self(array_values(array_map(intval(...), $user->getUserInfos()->getForbiddenAlbums())), $user->getUserInfos()->getLevel());
    }

    /**
     * No restriction at all, for administration and internal processing.
     */
    public static function unrestricted(): self
    {
        return new self([], UserPrivacyLevelType::ADMINS);
    }

    /**
     * Same forbidden albums, without restriction on the privacy level: for administration pages,
     * where administrators manage every image whatever their own privacy level.
     */
    public function withoutLevelRestriction(): self
    {
        return new self($this->forbiddenAlbums, UserPrivacyLevelType::ADMINS, $this->albumIds, $this->tagIds, $this->allTags, $this->search);
    }

    /**
     * Forbidden albums and privacy level, for queries that already join the albums of the images.
     *
     * @param string $imageAlias alias of the image entity
     * @param string $albumField field holding the album id (for instance "ia.album" or "a.id")
     */
    public function addConditions(QueryBuilder $qb, string $imageAlias, string $albumField): QueryBuilder
    {
        $this->addForbiddenAlbumsCondition($qb, $albumField);

        return $this->addLevelCondition($qb, $imageAlias);
    }

    public function hasForbiddenAlbums(): bool
    {
        return $this->forbiddenAlbums !== [];
    }

    /**
     * Only the condition on the forbidden albums.
     *
     * @param string $albumField field holding the album id (for instance "ia.album" or "a.id")
     */
    public function addForbiddenAlbumsCondition(QueryBuilder $qb, string $albumField): QueryBuilder
    {
        if ($this->forbiddenAlbums !== []) {
            $qb->andWhere($qb->expr()->notIn($albumField, $this->forbiddenAlbums));
        }

        return $qb;
    }

    /**
     * Same condition as addForbiddenAlbumsCondition(), for native SQL queries.
     */
    public function getForbiddenAlbumsSqlCondition(string $column): string
    {
        if ($this->forbiddenAlbums === []) {
            return '1 = 1';
        }

        return sprintf('%s NOT IN (%s)', $column, implode(', ', $this->forbiddenAlbums));
    }

    /**
     * Only the condition on the privacy level, for queries that already deal with forbidden albums.
     */
    public function addLevelCondition(QueryBuilder $qb, string $alias): QueryBuilder
    {
        $qb->andWhere($qb->expr()->orX(sprintf('%1$s.level <= :level', $alias), sprintf('%1$s.level IS NULL', $alias)));
        $qb->setParameter('level', $this->level->value);

        return $qb;
    }

    /**
     * Same condition as addLevelCondition(), for native SQL queries.
     */
    public function getLevelSqlCondition(string $alias): string
    {
        return sprintf('(%1$s.level <= %2$d OR %1$s.level IS NULL)', $alias, $this->level->value);
    }

    /**
     * @param list<int> $albumIds
     * @param list<int> $tagIds
     */
    public function with(array $albumIds = [], array $tagIds = [], bool $allTags = true, ?string $search = null): self
    {
        return new self($this->forbiddenAlbums, $this->level, $albumIds, $tagIds, $allTags, $search);
    }

    public function apply(QueryBuilder $qb, string $alias): QueryBuilder
    {
        $em = $qb->getEntityManager();

        $this->addLevelCondition($qb, $alias);

        // a single sub-query, so that an image is only kept for an album the user is allowed to see
        $albums = $em->createQueryBuilder()->select('ia')->from(ImageAlbum::class, 'ia')->where(sprintf('ia.image = %s', $alias));
        if ($this->forbiddenAlbums !== []) {
            $albums->andWhere($albums->expr()->notIn('ia.album', ':forbidden_albums'));
            $qb->setParameter('forbidden_albums', $this->forbiddenAlbums);
        }

        if ($this->albumIds !== []) {
            $albums->andWhere($albums->expr()->in('ia.album', ':album_ids'));
            $qb->setParameter('album_ids', $this->albumIds);
        }

        $qb->andWhere($qb->expr()->exists($albums->getDQL()));

        if ($this->tagIds !== []) {
            $tagGroups = $this->allTags ? array_map(static fn (int $tagId): array => [$tagId], $this->tagIds) : [$this->tagIds];
            foreach ($tagGroups as $index => $tagIds) {
                $tags = $em->createQueryBuilder()
                    ->select(sprintf('it%d', $index))
                    ->from(ImageTag::class, sprintf('it%d', $index))
                    ->where(sprintf('it%1$d.image = %2$s', $index, $alias))
                    ->andWhere(sprintf('it%1$d.tag IN (:tags%1$d)', $index))
                    ->andWhere(sprintf('it%d.validated = :tag_validated', $index))
                    ->andWhere(sprintf('it%d.status = :tag_status', $index));
                $qb->andWhere($qb->expr()->exists($tags->getDQL()));
                $qb->setParameter(sprintf('tags%d', $index), $tagIds);
            }

            $qb->setParameter('tag_validated', true);
            $qb->setParameter('tag_status', ImageTag::STATUS_TO_ADD);
        }

        $search = trim((string) $this->search);
        if ($search !== '') {
            $words = preg_split('/\s+/', mb_strtolower($search)) ?: [];
            foreach ($words as $index => $word) {
                $conditions = array_map(
                    static fn (string $field): string => sprintf("LOWER(%s.%s) LIKE :search%d ESCAPE '!'", $alias, $field, $index),
                    ['name', 'comment', 'author', 'file']
                );
                $qb->andWhere($qb->expr()->orX(...$conditions));
                $qb->setParameter(sprintf('search%d', $index), '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word) . '%');
            }
        }

        return $qb;
    }
}
