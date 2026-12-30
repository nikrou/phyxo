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

use App\DQL\AbstractDatePart;
use App\Entity\Image;
use App\Entity\ImageAlbum;
use App\Enum\UserPrivacyLevelType;
use App\Repository\Criteria\SortOrder;
use App\Repository\Criteria\VisibleImageCriteria;
use DateInterval;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\Query\ResultSetMappingBuilder;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * @extends ServiceEntityRepository<Image>
 */
class ImageRepository extends ServiceEntityRepository
{
    use MaxLastModifiedTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Image::class);
    }

    public function addOrUpdateImage(Image $image): int
    {
        $this->getEntityManager()->persist($image);
        $this->getEntityManager()->flush();

        return $image->getId();
    }

    // deal with ./ at the beginning of path
    public function findOneByUnsanePath(string $path): ?Image
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where('i.path = :path');
        $qb->orWhere('i.path = :path_with_slash');
        $qb->setParameter('path', $path);
        $qb->setParameter('path_with_slash', './' . $path);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * @param int[] $ids
     */
    public function updateFieldForImages(array $ids, string $field, string|DateTimeInterface|null $value): void
    {
        $qb = $this->createQueryBuilder('i');
        $qb->update();
        $qb->set('i.' . $field, ':value');
        $qb->setParameter('value', $value);
        $qb->where($qb->expr()->in('i.id', $ids));

        $qb->getQuery()->getResult();
    }

    public function updateLevel(int $image_id, UserPrivacyLevelType $level = UserPrivacyLevelType::DEFAULT): void
    {
        $qb = $this->createQueryBuilder('i');
        $qb->update();
        $qb->set('i.level', ':level');
        $qb->setParameter('level', $level);
        $qb->where('i.id = :image_id');
        $qb->setParameter('image_id', $image_id);

        $qb->getQuery()->getResult();
    }

    public function updateRatingScore(int $image_id, ?float $rating_score): void
    {
        $qb = $this->createQueryBuilder('i');
        $qb->update();
        $qb->set('i.rating_score', ':rating_score');
        $qb->setParameter('rating_score', $rating_score);
        $qb->where('i.id = :image_id');
        $qb->setParameter('image_id', $image_id);

        $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $album_ids
     *
     * @return Image[]
     */
    public function findWithNoStorageOrStorageForAlbums(array $album_ids = [])
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where($qb->expr()->isNull('i.storage_category_id'));

        if ($album_ids !== []) {
            $qb->orWhere($qb->expr()->notIn('i.storage_category_id', $album_ids));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * this list does not contain images that are not in at least an authorized album.
     *
     * @param int[] $forbidden_albums
     *
     * @return Image[]
     */
    public function getForbiddenImages(array $forbidden_albums = [], UserPrivacyLevelType $level = UserPrivacyLevelType::DEFAULT)
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where('i.level > :level');
        $qb->setParameter('level', $level);

        new VisibleImageCriteria(array_values($forbidden_albums), $level)->addForbiddenAlbumsCondition($qb, 'ia.album');

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<array<int, string>> $sorts
     *
     * @return Image[]
     */
    public function findMostVisited(VisibleImageCriteria $access, array $sorts = [], ?int $limit = null)
    {
        // no join on the albums, so that the limit applies to images, not to (image, album) rows
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->andWhere('i.hit > 0');

        foreach ($sorts as $order_by) {
            $qb->addOrderBy('i.' . $order_by[0], SortOrder::toDirection($order_by[1] ?? null));
        }

        if (!is_null($limit)) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<array<int, string>> $sorts
     *
     * @return Image[]
     */
    public function findRecentImages(DateTimeInterface $recent_date, VisibleImageCriteria $access, array $sorts = [])
    {
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->andWhere('i.date_available >= :recent_date');
        $qb->setParameter('recent_date', $recent_date);

        foreach ($sorts as $order_by) {
            $qb->addOrderBy('i.' . $order_by[0], SortOrder::toDirection($order_by[1] ?? null));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Image[]
     */
    public function findBestRatedImages(int $limit)
    {
        $qb = $this->createQueryBuilder('i');
        $qb->orderBy('i.rating_score', SortDirection::Descending);
        $qb->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<array<int, string>> $sorts
     *
     * @return Image[]
     */
    public function findBestRated(int $limit, VisibleImageCriteria $access, array $sorts = [])
    {
        // no join on the albums, so that the limit applies to images, not to (image, album) rows
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->andWhere($qb->expr()->isNotNull('i.rating_score'));

        foreach ($sorts as $order_by) {
            $qb->addOrderBy('i.' . $order_by[0], SortOrder::toDirection($order_by[1] ?? null));
        }

        $qb->setMaxResults($limit);

        return $qb->getQuery()->getResult();
    }

    /**
     * Ids of at most $max visible images, drawn at random among all the visible images, or among those posted at
     * $date_available.
     *
     * Only the ids are loaded, and drawn in PHP: databases do not share a random function.
     *
     * @return list<int>
     */
    public function findRandomImages(int $max, VisibleImageCriteria $access, ?DateTimeInterface $date_available = null): array
    {
        if ($max <= 0) {
            return [];
        }

        // no join on the albums, so that each image is drawn once
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('i.id');

        if ($date_available instanceof DateTimeInterface) {
            $qb->andWhere('i.date_available = :date_available');
            $qb->setParameter('date_available', $date_available);
        }

        $ids = array_map(intval(...), $qb->getQuery()->getSingleColumnResult());
        shuffle($ids);

        return array_slice($ids, 0, $max);
    }

    /**
     * Find a random photo among all photos inside an album (including sub-albums).
     */
    public function getRandomImageInAlbum(int $album_id, string $uppercats, VisibleImageCriteria $access, bool $recursive = true): ?Image
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('count(1)');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->leftJoin('ia.album', 'a');
        $qb->where('a.id = :album_id');
        $qb->setParameter('album_id', $album_id);

        if ($recursive) {
            $qb->orWhere($qb->expr()->like('a.uppercats', ':uppercats'));
            $qb->setParameter('uppercats', $uppercats . ',%');
        }

        $access->addConditions($qb, 'i', 'a.id');

        $nb_images = (int) $qb->getQuery()->getSingleScalarResult();

        if ($nb_images > 0) {
            $qb = $this->createQueryBuilder('i');
            $qb->leftJoin('i.imageAlbums', 'ia');
            $qb->leftJoin('ia.album', 'a');
            $qb->where('a.id = :album_id');
            $qb->setParameter('album_id', $album_id);

            if ($recursive) {
                $qb->orWhere($qb->expr()->like('a.uppercats', ':uppercats'));
                $qb->setParameter('uppercats', $uppercats . ',%');
            }

            $access->addConditions($qb, 'i', 'a.id');

            $qb->setFirstResult(random_int(0, $nb_images - 1));
            $qb->setMaxResults(1);

            return $qb->getQuery()->getOneOrNullResult();
        }

        return null;
    }

    /**
     * @param array<int> $ids
     *
     * @return Image[]
     */
    public function getList(array $ids, VisibleImageCriteria $access)
    {
        if ($ids === []) {
            return [];
        }

        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->andWhere($qb->expr()->in('i.id', ':ids'));
        $qb->setParameter('ids', $ids);

        return $qb->getQuery()->getResult();
    }

    protected function countOnly(QueryBuilder $qb): int
    {
        $qb->select('COUNT(1)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @return Image[]
     */
    public function getNewElements(VisibleImageCriteria $access, ?DateTimeInterface $start = null, ?DateTimeInterface $end = null): array
    {
        return $this->newElementsQueryBuilder($access, $start, $end)->getQuery()->getResult();
    }

    public function countNewElements(VisibleImageCriteria $access, ?DateTimeInterface $start = null, ?DateTimeInterface $end = null): int
    {
        return $this->countOnly($this->newElementsQueryBuilder($access, $start, $end));
    }

    private function newElementsQueryBuilder(VisibleImageCriteria $access, ?DateTimeInterface $start, ?DateTimeInterface $end): QueryBuilder
    {
        // no join on the albums, so that an image in several albums is only counted once
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $this->addDateAvailableRange($qb, $start, $end);

        return $qb;
    }

    /**
     * The albums that hold a visible image posted between $start and $end.
     */
    public function countUpdatedAlbums(VisibleImageCriteria $access, ?DateTimeInterface $start = null, ?DateTimeInterface $end = null): int
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('COUNT(DISTINCT ia.album)');
        $qb->join('i.imageAlbums', 'ia');
        $access->addConditions($qb, 'i', 'ia.album');
        $this->addDateAvailableRange($qb, $start, $end);

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    private function addDateAvailableRange(QueryBuilder $qb, ?DateTimeInterface $start, ?DateTimeInterface $end): void
    {
        if (!is_null($start)) {
            $qb->andWhere('i.date_available > :start');
            $qb->setParameter('start', $start);
        }

        if (!is_null($end)) {
            $qb->andWhere('i.date_available <= :end');
            $qb->setParameter('end', $end);
        }
    }

    /**
     * @return array<string, array{upp: ?string, img_count: int|string}>
     */
    public function getRecentImages(int $limit, ?DateTimeInterface $date_available, VisibleImageCriteria $access): array
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('DISTINCT(a.uppercats) AS upp, COUNT(i.id) AS img_count');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->leftJoin('ia.album', 'a');
        $qb->where('i.date_available = :date_avaiable');
        $qb->setParameter('date_avaiable', $date_available);

        $access->addConditions($qb, 'i', 'ia.album');

        $qb->groupBy('a.id, a.uppercats');
        $qb->orderBy('img_count', SortDirection::Descending);
        $qb->setMaxResults($limit);

        $results = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            $results[$row['upp']] = $row;
        }

        return $results;
    }

    /**
     * @return array<int, array{date_available: DateTimeInterface, nb_elements: (int<0, max> | numeric-string), nb_albums: (int<0, max> | numeric-string)}>
     */
    public function getRecentPostedImages(int $limit, VisibleImageCriteria $access): array
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('i.date_available, COUNT(DISTINCT(i.id)) AS nb_elements, COUNT(DISTINCT(ia.album)) AS nb_albums');
        $qb->leftJoin('i.imageAlbums', 'ia');

        $access->addConditions($qb, 'i', 'ia.album');

        $qb->groupBy('i.date_available');
        $qb->orderBy('i.date_available', SortDirection::Descending);
        $qb->setMaxResults($limit);

        $results = [];
        foreach ($qb->getQuery()->getResult() as $row) {
            $results[] = $row;
        }

        return $results;
    }

    /**
     * @param array<array<int, string>> $order_by
     *
     * @return Image[]
     */
    public function searchDistinctId(VisibleImageCriteria $access, array $order_by = [], ?int $limit = null)
    {
        // no join on the albums, so that each image is returned once and the limit applies to images
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');

        foreach ($order_by as $order_by_element) {
            $qb->addOrderBy('i.' . $order_by_element[0], SortOrder::toDirection($order_by_element[1] ?? null));
        }

        if (!is_null($limit)) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<array<int, string>> $order_by
     *
     * @return Image[]
     */
    public function searchDistinctIdInAlbum(int $album_id, VisibleImageCriteria $access, array $order_by = [], ?int $limit = null)
    {
        $qb = $access->with(albumIds: [$album_id])->apply($this->createQueryBuilder('i'), 'i');
        $qb->leftJoin('i.imageAlbums', 'ranked', Join::WITH, 'ranked.album = :ranked_album');
        $qb->setParameter('ranked_album', $album_id);

        foreach ($order_by as $order_by_element) {
            $qb->addOrderBy(($order_by_element[0] === 'rank' ? 'ranked.' : 'i.') . $order_by_element[0], SortOrder::toDirection($order_by_element[1] ?? null));
        }

        if (!is_null($limit)) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    // Calendar images

    /**
     * One image for each of the given values of a part of the date (each year, month or day), among the images
     * the user can see; the other parts of the date have a fixed value.
     *
     * @param 'YEAR'|'MONTH'|'DAY'       $part
     * @param array<int|string>          $values
     * @param array<'YEAR'|'MONTH', int> $fixedParts
     *
     * @return Image[]
     */
    private function findOneImagePerDatePart(string $part, array $values, array $fixedParts, string $date_type, VisibleImageCriteria $access): array
    {
        if ($values === []) {
            return [];
        }

        $platform = $this->getEntityManager()->getConnection()->getDatabasePlatform();
        $field = $this->getFieldFromDateType($date_type);

        $entityManager = $this->getEntityManager();
        // table names with their prefix, from the metadata
        $select = 'SELECT i.* FROM ' . $entityManager->getClassMetadata(Image::class)->getTableName() . ' AS i';
        // inner join: as with VisibleImageCriteria::apply(), an image must belong to at least one allowed album
        $select .= ' INNER JOIN ' . $entityManager->getClassMetadata(ImageAlbum::class)->getTableName() . ' ic ON i.id = ic.image_id';
        $select .= ' WHERE ' . $access->getLevelSqlCondition('i');
        $select .= ' AND ' . $access->getForbiddenAlbumsSqlCondition('ic.category_id');
        $select .= ' AND ' . AbstractDatePart::toSql($platform, $part, $field) . ' = ?';
        foreach (array_keys($fixedParts) as $fixedPart) {
            $select .= sprintf(' AND %s = :%s', AbstractDatePart::toSql($platform, $fixedPart, $field), strtolower($fixedPart));
        }

        $select .= ' LIMIT 1';

        // a derived table for each LIMIT: SQLite does not accept parentheses around the members of a UNION
        $sql = implode(' UNION ALL ', array_fill(0, count($values), 'SELECT * FROM (' . $select . ') AS one_image'));

        $rsm = new ResultSetMappingBuilder($this->getEntityManager());
        $rsm->addRootEntityFromClassMetadata(Image::class, 'i');

        $query = $this->getEntityManager()->createNativeQuery($sql, $rsm);
        foreach ($fixedParts as $fixedPart => $value) {
            $query->setParameter(strtolower($fixedPart), $value);
        }

        foreach (array_values($values) as $index => $value) {
            $query->setParameter($index, $value);
        }

        return $query->getResult();
    }

    protected function getFieldFromDateType(string $date_type = 'posted'): string
    {
        return ($date_type === 'posted') ? 'date_available' : 'date_creation';
    }

    /**
     * @return array<array{year: int, nb_images: int}>
     */
    public function countImagesByYear(string $date_type, VisibleImageCriteria $access)
    {
        // no join on the albums, so that an image in several albums is counted once
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('YEAR(i.' . $this->getFieldFromDateType($date_type) . ') as year, COUNT(i.id) as nb_images');
        // images without a date cannot be placed in the calendar
        $qb->andWhere($qb->expr()->isNotNull('i.' . $this->getFieldFromDateType($date_type)));
        $qb->groupBy('year');
        $qb->orderBy('year', SortDirection::Descending);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $years
     *
     * @return Image[]
     */
    public function findOneImagePerYear(array $years, string $date_type, VisibleImageCriteria $access)
    {
        return $this->findOneImagePerDatePart('YEAR', $years, [], $date_type, $access);
    }

    /**
     * @return array<array{month: int, nb_images: int}>
     */
    public function countImagesByMonth(int $year, string $date_type, VisibleImageCriteria $access)
    {
        // no join on the albums, so that an image in several albums is counted once
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('MONTH(i.' . $this->getFieldFromDateType($date_type) . ') as month, COUNT(i.id) as nb_images');
        $qb->andWhere('YEAR(i.' . $this->getFieldFromDateType($date_type) . ') = :year');
        $qb->setParameter('year', $year);
        $qb->groupBy('month');
        $qb->orderBy('month', SortDirection::Ascending);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<int, string> $months
     *
     * @return Image[]
     */
    public function findOneImagePerMonth(int $year, array $months, string $date_type, VisibleImageCriteria $access)
    {
        return $this->findOneImagePerDatePart('MONTH', $months, ['YEAR' => $year], $date_type, $access);
    }

    /**
     * @return array<array{day: int, nb_images: int}>
     */
    public function countImagesByDay(int $year, int $month, string $date_type, VisibleImageCriteria $access)
    {
        // no join on the albums, so that an image in several albums is counted once
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('DAY(i.' . $this->getFieldFromDateType($date_type) . ') as day, COUNT(i.id) as nb_images');
        $qb->andWhere('YEAR(i.' . $this->getFieldFromDateType($date_type) . ') = :year');
        $qb->andWhere('MONTH(i.' . $this->getFieldFromDateType($date_type) . ') = :month');
        $qb->setParameter('year', $year);
        $qb->setParameter('month', $month);
        $qb->groupBy('day');
        $qb->orderBy('day', SortDirection::Ascending);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param array<int, string> $days
     *
     * @return Image[]
     */
    public function findOneImagePerDay(int $year, int $month, array $days, string $date_type, VisibleImageCriteria $access)
    {
        return $this->findOneImagePerDatePart('DAY', $days, ['YEAR' => $year, 'MONTH' => $month], $date_type, $access);
    }

    /**
     * @return Image[]
     */
    public function findImagesPerDate(DateTimeInterface $date, string $date_type, VisibleImageCriteria $access)
    {
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->andWhere('DATE(i.' . $this->getFieldFromDateType($date_type) . ') = :date');
        // a day, not a datetime: SQLite compares DATE() with the string of the parameter
        $qb->setParameter('date', $date->format('Y-m-d'));

        return $qb->getQuery()->getResult();
    }

    /**
     * @return array{int, DateTimeInterface, DateTimeInterface}|array{}
     */
    public function getImagesInfosInAlbum(int $album_id): array
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->select('COUNT(i.id) AS count, MIN(i.date_available) as min_date, MAX(i.date_available) as max_date');
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        $results = $qb->getQuery()->getOneOrNullResult();
        if (is_null($results)) {
            return [];
        }

        return [$results['count'], new DateTime($results['min_date']), new DateTime($results['max_date'])];
    }

    /**
     * @param array<array<int, string>> $order_by
     *
     * @return Image[]
     */
    public function findImagesInAlbum(int $album_id, array $order_by = [])
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);

        foreach ($order_by as $order_by_element) {
            $qb->addOrderBy('ia.' . $order_by_element[0], SortOrder::toDirection($order_by_element[1] ?? null));
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $album_ids
     *
     * @return Image[]
     */
    public function getImagesFromAlbums(array $album_ids, VisibleImageCriteria $access, int $limit, int $offset = 0)
    {
        // no join on the albums, so that an image in several of these albums takes a single place in the page
        $qb = $access->with(albumIds: array_values($album_ids))->apply($this->createQueryBuilder('i'), 'i');
        // a stable order, so that pages do not overlap
        $qb->orderBy('i.id');

        $qb->setMaxResults($limit);
        $qb->setFirstResult($offset);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $image_ids
     *
     * @return Image[]
     */
    public function findImagesByAlbum(array $image_ids, int $album_id)
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where('ia.album = :album_id');
        $qb->setParameter('album_id', $album_id);
        $qb->andWhere($qb->expr()->in('i.id', $image_ids));
        $qb->andWhere($qb->expr()->orX(
            $qb->expr()->neq('ia.album', 'i.storage_category_id'),
            $qb->expr()->isNull('i.storage_category_id')
        ));

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $image_ids
     *
     * @return array<int, array<string, int|string|null>>
     */
    public function findAlbumsWithImages(array $image_ids): array
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('IDENTITY(ia.album) AS id');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where($qb->expr()->in('i.id', $image_ids));
        $qb->andWhere($qb->expr()->orX(
            $qb->expr()->neq('ia.album', 'i.storage_category_id'),
            $qb->expr()->isNull('i.storage_category_id')
        ));

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[]                     $image_ids
     * @param array<array<int, string>> $order_by
     *
     * @return Image[]
     */
    public function findByImageIdsAndAlbumId(array $image_ids, array $order_by, int $limit, ?int $album_id = null, int $offset = 0)
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where($qb->expr()->in('i.id', $image_ids));

        if (!is_null($album_id)) {
            $qb->andWhere('ia.album = :album_id');
            $qb->setParameter('album_id', $album_id);
        }

        $qb->setMaxResults($limit);
        $qb->setFirstResult($offset);

        foreach ($order_by as $order_by_element) {
            $qb->addOrderBy(($order_by_element[0] === 'rank' ? 'ia.' : 'i.') . $order_by_element[0], SortOrder::toDirection($order_by_element[1] ?? null));
        }

        return $qb->getQuery()->getResult();
    }

    public function findMaxDateAvailable(): ?DateTimeInterface
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('MAX(i.date_available) AS max_date');

        $single_result = $qb->getQuery()->getSingleResult();

        if (!is_null($single_result)) {
            return new DateTime($single_result['max_date']);
        }

        return null;
    }

    public function findMinDateAvailable(): ?DateTimeInterface
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('MIN(i.date_available) AS min_date');

        $single_result = $qb->getQuery()->getSingleResult();

        if (!is_null($single_result)) {
            return new DateTime($single_result['min_date']);
        }

        return null;
    }

    /**
     * @return Image[]
     */
    public function findImagesFromLastImport(DateTimeInterface $max_date)
    {
        $max_date_one_day_before = new DateTime();
        $max_date_one_day_before->setTimestamp($max_date->getTimestamp());
        $max_date_one_day_before->sub(new DateInterval('P1D'));

        $qb = $this->createQueryBuilder('i');
        $qb->where('i.date_available >= :date1');
        $qb->setParameter('date1', $max_date_one_day_before);
        $qb->andWhere('i.date_available <= :max_date');
        $qb->setParameter('max_date', $max_date);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Image[]
     */
    public function findImagesByWidth(int $width, string $operator = '<=')
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where('i.width ' . $operator . ' :width');
        $qb->setParameter('width', $width);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Image[]
     */
    public function findImagesByHeight(int $height, string $operator = '<=')
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where('i.height ' . $operator . ' :height');
        $qb->setParameter('height', $height);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Image[]
     */
    public function findImagesByRatio(float $ratio, string $operator = '<=')
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where('i.width/i.height ' . $operator . ' :ratio');
        $qb->setParameter('ratio', $ratio);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Image[]
     */
    public function findImagesByFilesize(float $filesize, string $operator = '<=')
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where('i.filesize ' . $operator . ' :filesize');
        $qb->setParameter('filesize', $filesize);

        return $qb->getQuery()->getResult();
    }

    /**
     * @return Image[]
     */
    public function findImageWithNoAlbum()
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where($qb->expr()->isNull('ia.album'));

        return $qb->getQuery()->getResult();
    }

    /**
     * @param string[] $fields
     *
     * @return string[]
     */
    public function findDuplicates(array $fields): array
    {
        // $query = 'SELECT ' . $this->conn->db_group_concat('id') . ' AS ids FROM ' . self::IMAGES_TABLE;
        // $query .= ' GROUP BY ' . implode(', ', $fields);
        // $query .= ' HAVING COUNT(*) > 1';

        // return $this->conn->db_query($query);

        return [];
    }

    /**
     * @return Image[]
     */
    public function filterByLevel(UserPrivacyLevelType $level, string $operator = '=')
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where('i.level ' . $operator . ' :level');
        $qb->setParameter('level', $level);

        return $qb->getQuery()->getResult();
    }

    public function findAlbumWithLastImageAdded(): ?Image
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->where($qb->expr()->isNull('ia.album'));
        $qb->orderBy('i.id', SortDirection::Descending);
        $qb->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Number of visible images per author, sorted by author.
     *
     * @return list<array{author: string, counter: int}>
     */
    public function findGroupByAuthor(VisibleImageCriteria $access): array
    {
        // no join on the albums: each image is counted once for its author
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('i.author AS author, COUNT(i.id) AS counter');
        $qb->andWhere($qb->expr()->isNotNull('i.author'));
        $qb->groupBy('i.author');
        $qb->orderBy('i.author');

        $authors = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            if (is_array($row) && is_string($row['author'] ?? null) && is_numeric($row['counter'] ?? null)) {
                $authors[] = ['author' => $row['author'], 'counter' => (int) $row['counter']];
            }
        }

        return $authors;
    }

    /**
     * @param int[] $album_ids
     *
     * @return list<array{album_id: int|string, ref_date: string|null}>
     */
    public function getReferenceDateForAlbums(string $field, string $minmax, array $album_ids): array
    {
        $qb = $this->createQueryBuilder('i');
        $qb->leftJoin('i.imageAlbums', 'ia');
        $qb->select('IDENTITY(ia.album) AS album_id, ' . $minmax . '(i.' . $field . ') AS ref_date');
        $qb->where($qb->expr()->in('ia.album', $album_ids));
        $qb->groupBy('ia.album');

        return $qb->getQuery()->getResult();
    }

    /**
     * Visible images matching every word of the search, in their name, description, author or file name.
     *
     * @return Image[]
     */
    public function qSearchImages(string $words, VisibleImageCriteria $access)
    {
        return $access->with(search: $words)->apply($this->createQueryBuilder('i'), 'i')->getQuery()->getResult();
    }

    /**
     * @param array<string, string|array<string, array<string, array<string>|string|bool>>> $rules
     *
     * @return Image[]
     */
    public function searchImages(array $rules, VisibleImageCriteria $access)
    {
        $whereMethod = $rules['mode'] == 'AND' ? 'andWhere' : 'orWhere';

        $qb = $this->createQueryBuilder('i');
        if ($access->hasForbiddenAlbums() || isset($rules['fields']['cat'])) {
            $qb->leftJoin('i.imageAlbums', 'ia');
        }

        $clauses = [];
        foreach (['file', 'name', 'comment', 'author'] as $field) {
            if (isset($rules['fields'][$field]) && is_array($rules['fields'][$field]['words'])) {
                $wordClauses = [];
                foreach ($rules['fields'][$field]['words'] as $i => $word) {
                    $parameter = $field . $i;
                    if ($field === 'author') {
                        $wordClauses[] = $qb->expr()->eq('i.' . $field, ':' . $parameter);
                        $qb->setParameter($parameter, $word);
                    } else {
                        $wordClauses[] = $qb->expr()->like('i.' . $field, ':' . $parameter);
                        $qb->setParameter($parameter, '%' . $word . '%');
                    }
                }

                if ($wordClauses !== []) {
                    $clauses[] = ($rules['fields'][$field]['mode'] ?? 'AND') === 'OR' ? $qb->expr()->orX(...$wordClauses) : $qb->expr()->andX(...$wordClauses);
                }
            }
        }

        if ($clauses !== []) {
            $qb->{$whereMethod}(...$clauses);
        }

        if (isset($rules['fields']['cat'])) {
            $qb->andWhere($qb->expr()->in('ia.album', $rules['fields']['cat']['words']));
        }

        if (isset($rules['fields']['allwords'])) {
            $fields = ['file', 'name', 'comment'];

            if (isset($rules['fields']['allwords']['fields']) && is_array($rules['fields']['allwords']['fields'])) {
                $fields = array_intersect($fields, $rules['fields']['allwords']['fields']);
            }

            $clauses = [];
            if (isset($rules['fields']['allwords']['words']) && is_array($rules['fields']['allwords']['words'])) {
                foreach ($rules['fields']['allwords']['words'] as $i => $word) {
                    if ($word === '') {
                        continue;
                    }

                    $orClauses = [];
                    foreach ($fields as $field) {
                        $orClauses[] = $qb->expr()->like('i.' . $field, ':word' . $i);
                        $qb->setParameter('word' . $i, '%' . $word . '%');
                    }

                    $clauses[] = $qb->expr()->orX(...$orClauses);
                }
            }

            if ($clauses !== []) {
                $words = ($rules['fields']['allwords']['mode'] ?? 'AND') === 'OR' ? $qb->expr()->orX() : $qb->expr()->andX();
                $qb->{$whereMethod}($words->addMultiple($clauses));
            }
        }

        foreach (['date_available', 'date_creation'] as $datefield) {
            foreach (['after', 'before'] as $suffix) {
                $key = $datefield . '-' . $suffix;

                if (isset($rules['fields'][$key]) && is_string($rules['fields'][$key]['date'])) {
                    // the dates of images have a time, a limit is a whole day
                    $limit = new DateTimeImmutable($rules['fields'][$key]['date']);
                    if (($suffix === 'before') === (bool) $rules['fields'][$key]['inc']) {
                        $limit = $limit->modify('+1 day');
                    }

                    $parameter = $datefield . '_' . $suffix;
                    $qb->{$whereMethod}('i.' . $datefield . ($suffix === 'after' ? ' >= :' : ' < :') . $parameter);
                    $qb->setParameter($parameter, $limit);
                }
            }
        }

        // added last, so that clauses combined with orWhere() cannot bypass them
        $access->addConditions($qb, 'i', 'ia.album');

        return $qb->getQuery()->getResult();
    }

    /**
     * @param int[] $ids
     */
    public function deleteByIds(array $ids): void
    {
        $qb = $this->createQueryBuilder('i');
        $qb->delete();
        $qb->where($qb->expr()->in('i.id', $ids));

        $qb->getQuery()->getResult();
    }

    public function findFirstDate(): ?DateTimeImmutable
    {
        $qb = $this->createQueryBuilder('i');
        $qb->select('MIN(i.date_available)');

        $date = $qb->getQuery()->getSingleScalarResult();

        return is_string($date) && $date !== '' ? new DateTimeImmutable($date) : null;
    }

    public function isAuthorizedToUser(int $image_id, VisibleImageCriteria $access): bool
    {
        $qb = $access->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('COUNT(i.id)');
        $qb->andWhere('i.id = :image_id');
        $qb->setParameter('image_id', $image_id);

        return $qb->getQuery()->getSingleScalarResult() > 0;
    }

    /**
     * Visible images carrying the given validated tags: every one of them in AND mode, at least one in OR mode.
     *
     * @param array<int|string> $tag_ids
     *
     * @return list<int>
     */
    public function getImageIdsForTags(VisibleImageCriteria $access, array $tag_ids = [], string $mode = 'AND'): array
    {
        if ($tag_ids === []) {
            return [];
        }

        $tagIds = array_values(array_unique(array_map(intval(...), $tag_ids)));

        $qb = $access->with(tagIds: $tagIds, allTags: $mode === 'AND')->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('i.id');

        return array_values(array_map(intval(...), $qb->getQuery()->getSingleColumnResult()));
    }

    /**
     * @return Image[]
     */
    public function findImagesInPhysicalAlbums(): array
    {
        $qb = $this->createQueryBuilder('i');
        $qb->where($qb->expr()->notLike('i.path', ':upload'));
        $qb->setParameter('upload', '%upload%');

        return $qb->getQuery()->getResult();
    }

    /**
     * The fields are written into the DQL: the caller must validate them.
     *
     * @param list<array{0: string, 1: string}> $order_by
     *
     * @return list<Image>
     */
    public function findVisible(VisibleImageCriteria $criteria, array $order_by, int $offset, int $limit): array
    {
        $qb = $criteria->apply($this->createQueryBuilder('i'), 'i');
        foreach ($order_by as [$field, $direction]) {
            $qb->addOrderBy('i.' . $field, $direction);
        }

        $qb->setFirstResult($offset);
        $qb->setMaxResults($limit);

        return $this->getImages($qb);
    }

    public function countVisible(VisibleImageCriteria $criteria): int
    {
        $qb = $criteria->apply($this->createQueryBuilder('i'), 'i');
        $qb->select('COUNT(i.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    public function findOneVisible(int $id, VisibleImageCriteria $criteria): ?Image
    {
        return $this->findVisibleByIds([$id], $criteria)[$id] ?? null;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, Image>
     */
    public function findVisibleByIds(array $ids, VisibleImageCriteria $criteria): array
    {
        if ($ids === []) {
            return [];
        }

        $qb = $criteria->apply($this->createQueryBuilder('i'), 'i');
        $qb->andWhere($qb->expr()->in('i.id', ':ids'));
        $qb->setParameter('ids', $ids);

        $images = [];
        foreach ($this->getImages($qb) as $image) {
            $images[(int) $image->getId()] = $image;
        }

        return $images;
    }

    /**
     * @return list<Image>
     */
    private function getImages(QueryBuilder $qb): array
    {
        $result = $qb->getQuery()->getResult();

        return is_array($result) ? array_values(array_filter($result, static fn (mixed $image): bool => $image instanceof Image)) : [];
    }

    /**
     * Whatever their albums and privacy level.
     *
     * @param list<string> $md5sums
     * @param list<string> $files
     *
     * @return list<Image>
     */
    public function findForAdmin(?int $album_id, array $md5sums, array $files, int $offset, int $limit): array
    {
        $qb = $this->createAdminQueryBuilder($album_id, $md5sums, $files);
        $qb->orderBy('i.id', SortDirection::Ascending);
        $qb->setFirstResult($offset);
        $qb->setMaxResults($limit);

        return $this->getImages($qb);
    }

    /**
     * @param list<string> $md5sums
     * @param list<string> $files
     */
    public function countForAdmin(?int $album_id, array $md5sums, array $files): int
    {
        $qb = $this->createAdminQueryBuilder($album_id, $md5sums, $files);
        $qb->select('COUNT(i.id)');

        return (int) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * @param list<string> $md5sums
     * @param list<string> $files
     */
    private function createAdminQueryBuilder(?int $album_id, array $md5sums, array $files): QueryBuilder
    {
        $qb = $this->createQueryBuilder('i');

        if ($album_id !== null) {
            $sub = $this->getEntityManager()->createQueryBuilder();
            $sub->select('1')->from(ImageAlbum::class, 'adm_ia')->where('adm_ia.image = i.id')->andWhere('adm_ia.album = :adm_album');
            $qb->andWhere($qb->expr()->exists($sub->getDQL()));
            $qb->setParameter('adm_album', $album_id);
        }

        if ($md5sums !== []) {
            $qb->andWhere($qb->expr()->in('i.md5sum', ':adm_md5sums'));
            $qb->setParameter('adm_md5sums', $md5sums);
        }

        if ($files !== []) {
            $qb->andWhere($qb->expr()->in('i.file', ':adm_files'));
            $qb->setParameter('adm_files', $files);
        }

        return $qb;
    }
}
