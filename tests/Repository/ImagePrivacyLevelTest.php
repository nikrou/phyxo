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

namespace App\Tests\Repository;

use App\Entity\Album;
use App\Entity\Comment;
use App\Entity\Favorite;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Repository\AlbumRepository;
use App\Repository\CommentRepository;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Repository\FavoriteRepository;
use App\Repository\ImageRepository;
use App\Repository\ImageTagRepository;
use App\Repository\TagRepository;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Images whose privacy level is above the user's level must not be listed nor accessible,
 * even when they belong to an album the user can see.
 */
class ImagePrivacyLevelTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private Album $holidays;
    private Album $other;
    private Image $beach;
    private Image $secret;
    private Tag $sea;
    private User $john;
    private ImageRepository $imageRepository;
    private VisibleImageCriteria $everybody;
    private VisibleImageCriteria $family;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $this->holidays = $this->createAlbum('Holidays');
        $this->other = $this->createAlbum('Other');
        $this->beach = $this->createImage('Beach', [$this->holidays]);
        // in two albums: must not be counted twice nor be visible through the second one
        $this->secret = $this->createImage('Family secret', [$this->holidays, $this->other], UserPrivacyLevelType::FAMILY);
        $this->beach->setAuthor('Alice');
        $this->beach->setComment('Sunset on the sea');
        $this->secret->setAuthor('Bob');
        $this->sea = $this->createTag('Sea', [$this->beach, $this->secret]);

        foreach ([$this->beach, $this->secret] as $image) {
            $favorite = new Favorite();
            $favorite->setUser($this->john);
            $favorite->setImage($image);
            $this->getEntityManager()->persist($favorite);

            $comment = new Comment();
            $comment->setImage($image);
            $comment->setDate(new DateTime('2026-01-02'));
            $comment->setValidationDate(new DateTime('2026-01-02'));
            $comment->setValidated(true);
            $comment->setContent('Nice');
            $this->getEntityManager()->persist($comment);
        }

        $this->getEntityManager()->flush();

        /** @var ImageRepository $imageRepository */
        $imageRepository = static::getContainer()->get(ImageRepository::class);
        $this->imageRepository = $imageRepository;
        $this->everybody = new VisibleImageCriteria([], UserPrivacyLevelType::DEFAULT);
        $this->family = new VisibleImageCriteria([], UserPrivacyLevelType::FAMILY);
    }

    public function testListings(): void
    {
        $this->assertImages(['Beach'], $this->imageRepository->searchDistinctIdInAlbum((int) $this->holidays->getId(), $this->everybody));
        $this->assertImages(['Beach', 'Family secret'], $this->imageRepository->searchDistinctIdInAlbum((int) $this->holidays->getId(), $this->family));
        $this->assertImages(['Beach'], $this->imageRepository->searchDistinctId($this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->getList([(int) $this->beach->getId(), (int) $this->secret->getId()], $this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->getImageIdsForTags($this->everybody, [(string) $this->sea->getId()]));
        $this->assertSame([['author' => 'Alice', 'counter' => 1]], $this->imageRepository->findGroupByAuthor($this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->findImagesPerDate(new DateTime('2026-01-01'), 'posted', $this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->findOneImagePerYear([2026], 'posted', $this->everybody));
        $this->assertSame([$this->beach->getId()], $this->imageRepository->findRandomImages(10, $this->everybody));
        $this->assertSame(1, $this->imageRepository->countNewElements($this->everybody));
        $this->assertSame(
            1,
            array_sum(array_column($this->imageRepository->countImagesByYear('posted', $this->everybody), 'nb_images'))
        );
    }

    public function testSearchCannotBypassRestrictionsWithOrClauses(): void
    {
        $rules = ['mode' => 'OR', 'fields' => ['name' => ['words' => ['secret']], 'date_available-after' => ['date' => '2000-01-01', 'inc' => true]]];

        $this->assertImages(['Beach'], $this->imageRepository->searchImages($rules, $this->everybody));
    }

    public function testQuickSearch(): void
    {
        // in name, description, author or file name, whatever the case
        $this->assertImages(['Beach'], $this->imageRepository->qSearchImages('BEACH', $this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->qSearchImages('sunset', $this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->qSearchImages('alice', $this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->qSearchImages('beach.jpg', $this->everybody));

        // every word must be found
        $this->assertImages(['Beach'], $this->imageRepository->qSearchImages('  beach   alice ', $this->everybody));
        $this->assertImages([], $this->imageRepository->qSearchImages('beach bob', $this->everybody));

        // privacy level
        $this->assertImages([], $this->imageRepository->qSearchImages('secret', $this->everybody));
        $this->assertCount(1, $this->imageRepository->qSearchImages('secret', $this->family));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages([], $this->imageRepository->qSearchImages('beach', $noHolidays));
        $this->assertImages(['Family secret'], $this->imageRepository->qSearchImages('secret', $noHolidays));

        // LIKE wildcards are searched as plain characters
        $this->assertImages([], $this->imageRepository->qSearchImages('%', $this->family));
        $this->assertImages(['Family secret'], $this->imageRepository->qSearchImages('_', $this->family));
    }

    public function testNewElements(): void
    {
        // "Family secret" belongs to two albums: it must be counted and listed once
        $this->assertSame(2, $this->imageRepository->countNewElements($this->family));
        $this->assertCount(2, $this->imageRepository->getNewElements($this->family));
        // the albums of these photos: Holidays and Other
        $this->assertSame(2, $this->imageRepository->countUpdatedAlbums($this->family));

        // privacy level
        $this->assertSame(1, $this->imageRepository->countNewElements($this->everybody));
        $this->assertImages(['Beach'], $this->imageRepository->getNewElements($this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $this->imageRepository->getNewElements($noHolidays));

        // period: images added after the start (excluded) and up to the end (included)
        $this->assertSame(2, $this->imageRepository->countNewElements($this->family, new DateTime('2025-12-31'), new DateTime('2026-01-01 10:00:00')));
        $this->assertSame(0, $this->imageRepository->countNewElements($this->family, new DateTime('2026-01-01 10:00:00')));
        $this->assertSame(0, $this->imageRepository->countNewElements($this->family, null, new DateTime('2025-12-31')));
    }

    public function testMostVisited(): void
    {
        $this->beach->setHit(3);
        $this->secret->setHit(5);
        $this->getEntityManager()->flush();

        // "Family secret" belongs to two albums: it must take a single place in the limit
        $this->assertSame(['Family secret', 'Beach'], $this->names($this->imageRepository->findMostVisited($this->family, [['hit', 'DESC']], 2)));

        // privacy level
        $this->assertImages(['Beach'], $this->imageRepository->findMostVisited($this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $this->imageRepository->findMostVisited($noHolidays));

        // images never visited are left out
        $this->beach->setHit(0);
        $this->getEntityManager()->flush();
        $this->assertImages(['Family secret'], $this->imageRepository->findMostVisited($this->family));
    }

    public function testBestRated(): void
    {
        $this->secret->setRatingScore(4.5);
        $this->getEntityManager()->flush();

        // images without any rate are left out
        $this->assertImages(['Family secret'], $this->imageRepository->findBestRated(10, $this->family));

        $this->beach->setRatingScore(3.0);
        $this->getEntityManager()->flush();

        // "Family secret" belongs to two albums: it must take a single place in the limit
        $this->assertSame(['Family secret', 'Beach'], $this->names($this->imageRepository->findBestRated(2, $this->family, [['rating_score', 'DESC'], ['id', 'DESC']])));

        // every sort is applied, not only the last one
        $this->assertSame(['Beach', 'Family secret'], $this->names($this->imageRepository->findBestRated(2, $this->family, [['rating_score', 'ASC'], ['id', 'DESC']])));

        // privacy level
        $this->assertImages(['Beach'], $this->imageRepository->findBestRated(10, $this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $this->imageRepository->findBestRated(10, $noHolidays));
    }

    public function testSearchDistinctId(): void
    {
        // "Family secret" belongs to two albums: it must be returned once and take a single place in the limit
        $this->assertSame(['Family secret', 'Beach'], $this->names($this->imageRepository->searchDistinctId($this->family, [['id', 'DESC']], 2)));
        $this->assertSame(['Beach', 'Family secret'], $this->names($this->imageRepository->searchDistinctId($this->family, [['id', 'ASC']])));

        // privacy level
        $this->assertSame(['Beach'], $this->names($this->imageRepository->searchDistinctId($this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->searchDistinctId($noHolidays)));
    }

    public function testSearchDistinctIdInAlbum(): void
    {
        $holidaysId = (int) $this->holidays->getId();
        $otherId = (int) $this->other->getId();

        // only the images of the album, each one once
        $this->assertSame(['Beach', 'Family secret'], $this->names($this->imageRepository->searchDistinctIdInAlbum($holidaysId, $this->family, [['id', 'ASC']])));
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->searchDistinctIdInAlbum($holidaysId, $this->family, [['id', 'DESC']], 1)));
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->searchDistinctIdInAlbum($otherId, $this->family)));

        // privacy level
        $this->assertSame([], $this->names($this->imageRepository->searchDistinctIdInAlbum($otherId, $this->everybody)));

        // forbidden album: nothing is listed in it, even images visible through another album
        $noHolidays = new VisibleImageCriteria([$holidaysId], UserPrivacyLevelType::FAMILY);
        $this->assertSame([], $this->names($this->imageRepository->searchDistinctIdInAlbum($holidaysId, $noHolidays)));
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->searchDistinctIdInAlbum($otherId, $noHolidays)));
    }

    public function testGetList(): void
    {
        $ids = [(int) $this->beach->getId(), (int) $this->secret->getId()];

        // "Family secret" belongs to two albums: it must be returned once
        $this->assertCount(2, $this->imageRepository->getList($ids, $this->family));
        $this->assertImages(['Beach', 'Family secret'], $this->imageRepository->getList($ids, $this->family));

        // only the requested images
        $this->assertImages(['Beach'], $this->imageRepository->getList([(int) $this->beach->getId()], $this->family));
        $this->assertSame([], $this->imageRepository->getList([], $this->family));

        // privacy level
        $this->assertImages(['Beach'], $this->imageRepository->getList($ids, $this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $this->imageRepository->getList($ids, $noHolidays));

        // an image that belongs to no album is never visible, even without restriction
        $orphan = $this->createImage('Orphan', []);
        $this->assertSame([], $this->imageRepository->getList([(int) $orphan->getId()], VisibleImageCriteria::unrestricted()));
    }

    public function testIsAuthorizedToUser(): void
    {
        $beachId = (int) $this->beach->getId();
        $secretId = (int) $this->secret->getId();

        // privacy level
        $this->assertTrue($this->imageRepository->isAuthorizedToUser($beachId, $this->everybody));
        $this->assertFalse($this->imageRepository->isAuthorizedToUser($secretId, $this->everybody));
        $this->assertTrue($this->imageRepository->isAuthorizedToUser($secretId, $this->family));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertFalse($this->imageRepository->isAuthorizedToUser($beachId, $noHolidays));
        $this->assertTrue($this->imageRepository->isAuthorizedToUser($secretId, $noHolidays));

        $noAlbum = new VisibleImageCriteria([(int) $this->holidays->getId(), (int) $this->other->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertFalse($this->imageRepository->isAuthorizedToUser($secretId, $noAlbum));

        // unknown image
        $this->assertFalse($this->imageRepository->isAuthorizedToUser($secretId + 1000, $this->family));

        // an image that belongs to no album is never visible, even without restriction
        $orphan = $this->createImage('Orphan', []);
        $this->assertFalse($this->imageRepository->isAuthorizedToUser((int) $orphan->getId(), VisibleImageCriteria::unrestricted()));
    }

    public function testRecentImages(): void
    {
        // "Family secret" belongs to two albums: it must be returned once
        $this->assertSame(['Family secret', 'Beach'], $this->names($this->imageRepository->findRecentImages(new DateTime('2025-12-01'), $this->family, [['id', 'DESC']])));

        // images added since the given date (included)
        $this->assertCount(2, $this->imageRepository->findRecentImages(new DateTime('2026-01-01 10:00:00'), $this->family));
        $this->assertSame([], $this->imageRepository->findRecentImages(new DateTime('2026-01-02'), $this->family));

        // privacy level
        $this->assertSame(['Beach'], $this->names($this->imageRepository->findRecentImages(new DateTime('2025-12-01'), $this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->findRecentImages(new DateTime('2025-12-01'), $noHolidays)));
    }

    public function testImagesPerDate(): void
    {
        // "Family secret" belongs to two albums: it must be returned once
        $this->assertCount(2, $this->imageRepository->findImagesPerDate(new DateTime('2026-01-01'), 'posted', $this->family));
        $this->assertImages(['Beach', 'Family secret'], $this->imageRepository->findImagesPerDate(new DateTime('2026-01-01'), 'posted', $this->family));
        $this->assertSame([], $this->imageRepository->findImagesPerDate(new DateTime('2026-01-02'), 'posted', $this->family));

        // creation date
        $this->beach->setDateCreation(new DateTime('2025-06-15 08:30:00'));
        $this->getEntityManager()->flush();
        $this->assertImages(['Beach'], $this->imageRepository->findImagesPerDate(new DateTime('2025-06-15'), 'created', $this->family));
        $this->assertSame([], $this->imageRepository->findImagesPerDate(new DateTime('2026-01-01'), 'created', $this->family));

        // privacy level
        $this->assertImages(['Beach'], $this->imageRepository->findImagesPerDate(new DateTime('2026-01-01'), 'posted', $this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $this->imageRepository->findImagesPerDate(new DateTime('2026-01-01'), 'posted', $noHolidays));
    }

    public function testGroupByAuthor(): void
    {
        $dune = $this->createImage('Dune', [$this->other]);
        $dune->setAuthor('Alice');
        // no author: its images are counted under an empty author
        $this->createImage('Anonymous', [$this->other]);
        $this->getEntityManager()->flush();

        // one row per author, sorted by author, "Family secret" (in two albums) counted once for Bob
        $this->assertSame(
            [['author' => '', 'counter' => 1], ['author' => 'Alice', 'counter' => 2], ['author' => 'Bob', 'counter' => 1]],
            $this->imageRepository->findGroupByAuthor($this->family)
        );

        // privacy level
        $this->assertSame(
            [['author' => '', 'counter' => 1], ['author' => 'Alice', 'counter' => 2]],
            $this->imageRepository->findGroupByAuthor($this->everybody)
        );

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(
            [['author' => '', 'counter' => 1], ['author' => 'Alice', 'counter' => 1], ['author' => 'Bob', 'counter' => 1]],
            $this->imageRepository->findGroupByAuthor($noHolidays)
        );
    }

    public function testImagesFromAlbums(): void
    {
        $albumIds = [(int) $this->holidays->getId(), (int) $this->other->getId()];

        // "Family secret" belongs to both albums: it must take a single place in the pages
        $this->assertSame(['Beach', 'Family secret'], $this->names($this->imageRepository->getImagesFromAlbums($albumIds, $this->family, 10)));
        $this->assertSame(['Beach'], $this->names($this->imageRepository->getImagesFromAlbums($albumIds, $this->family, 1)));
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->getImagesFromAlbums($albumIds, $this->family, 1, 1)));
        $this->assertSame([], $this->imageRepository->getImagesFromAlbums($albumIds, $this->family, 1, 2));

        // only the images of the given albums
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->getImagesFromAlbums([(int) $this->other->getId()], $this->family, 10)));

        // privacy level
        $this->assertSame(['Beach'], $this->names($this->imageRepository->getImagesFromAlbums($albumIds, $this->everybody, 10)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(['Family secret'], $this->names($this->imageRepository->getImagesFromAlbums($albumIds, $noHolidays, 10)));
    }

    public function testImageIdsForTags(): void
    {
        $sea = (string) $this->sea->getId();
        $sun = (string) $this->createTag('Sun', [$this->beach])->getId();
        $pending = (string) $this->createTag('Pending', [$this->beach], false)->getId();

        // "Family secret" belongs to two albums: it must be returned once
        $this->assertCount(2, $this->imageRepository->getImageIdsForTags($this->family, [$sea], 'OR'));

        // AND: every tag, OR: at least one
        $this->assertImages(['Beach'], $this->imageRepository->getImageIdsForTags($this->family, [$sea, $sun], 'AND'));
        $this->assertImages(['Beach', 'Family secret'], $this->imageRepository->getImageIdsForTags($this->family, [$sea, $sun], 'OR'));
        $this->assertImages(['Beach', 'Family secret'], $this->imageRepository->getImageIdsForTags($this->family, [$sea, $sea], 'AND'));
        $this->assertSame([], $this->imageRepository->getImageIdsForTags($this->family, [], 'OR'));

        // tags waiting for validation are ignored
        $this->assertSame([], $this->imageRepository->getImageIdsForTags($this->family, [$pending], 'OR'));
        $this->assertSame([], $this->imageRepository->getImageIdsForTags($this->family, [$sea, $pending], 'AND'));

        // privacy level
        $this->assertImages(['Beach'], $this->imageRepository->getImageIdsForTags($this->everybody, [$sea], 'OR'));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $this->imageRepository->getImageIdsForTags($noHolidays, [$sea], 'OR'));
    }

    public function testUserFavorites(): void
    {
        /** @var FavoriteRepository $favoriteRepository */
        $favoriteRepository = static::getContainer()->get(FavoriteRepository::class);
        $favoriteImages = static fn (array $favorites): array => array_map(static fn (Favorite $favorite): Image => $favorite->getImage(), $favorites);

        $jane = $this->createUser('jane');
        $favorite = new Favorite();
        $favorite->setUser($jane);
        $favorite->setImage($this->beach);
        $this->getEntityManager()->persist($favorite);
        $this->getEntityManager()->flush();

        // "Family secret" belongs to two albums: its favorite must be returned once
        $this->assertCount(2, $favoriteRepository->findUserFavorites((int) $this->john->getId(), $this->family));
        $this->assertImages(['Beach', 'Family secret'], $favoriteImages($favoriteRepository->findUserFavorites((int) $this->john->getId(), $this->family)));

        // only the favorites of the given user
        $this->assertImages(['Beach'], $favoriteImages($favoriteRepository->findUserFavorites((int) $jane->getId(), $this->family)));

        // privacy level
        $this->assertImages(['Beach'], $favoriteImages($favoriteRepository->findUserFavorites((int) $this->john->getId(), $this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $favoriteImages($favoriteRepository->findUserFavorites((int) $this->john->getId(), $noHolidays)));
    }

    public function testAvailableTags(): void
    {
        /** @var TagRepository $tagRepository */
        $tagRepository = static::getContainer()->get(TagRepository::class);
        $johnId = (int) $this->john->getId();

        $counters = static function (array $rows): array {
            $counters = [];
            foreach ($rows as $row) {
                $counters[$row['tag']->getName()] = $row['image_count'];
            }

            ksort($counters);

            return $counters;
        };

        $this->createTag('Sun', [$this->beach]);
        $this->createTag('Pending', [$this->beach], false);

        // "Family secret" belongs to two albums: it must be counted once, even when the user has forbidden albums
        $private = $this->createAlbum('Private');
        $withForbiddenAlbum = new VisibleImageCriteria([(int) $private->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(['Sea' => 2, 'Sun' => 1], $counters($tagRepository->findAvailableWithImageCount($johnId, $this->family)));
        $this->assertSame(['Sea' => 2, 'Sun' => 1], $counters($tagRepository->findAvailableWithImageCount($johnId, $withForbiddenAlbum)));
        $this->assertSame(2, $tagRepository->countAvailable($johnId, $this->family));

        // privacy level
        $this->assertSame(['Sea' => 1, 'Sun' => 1], $counters($tagRepository->findAvailableWithImageCount($johnId, $this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(['Sea' => 1], $counters($tagRepository->findAvailableWithImageCount($johnId, $noHolidays)));
        $this->assertSame(1, $tagRepository->countAvailable($johnId, $noHolidays));

        // a tag waiting for validation is available to the user who added it, when the configuration shows pending tags
        $pending = $this->createTag('Mine', [$this->beach], false);
        /** @var ImageTagRepository $imageTagRepository */
        $imageTagRepository = static::getContainer()->get(ImageTagRepository::class);
        $imageTagRepository->findOneBy(['tag' => $pending])?->setCreatedBy($this->john);
        $this->getEntityManager()->flush();

        $this->assertSame(['Sea' => 2, 'Sun' => 1], $counters($tagRepository->findAvailableWithImageCount($johnId, $this->family)));
        $this->assertSame(['Mine' => 1, 'Sea' => 2, 'Sun' => 1], $counters($tagRepository->findAvailableWithImageCount($johnId, $this->family, show_pending_added_tags: true)));
        $this->assertSame(3, $tagRepository->countAvailable($johnId, $this->family, show_pending_added_tags: true));
        $this->assertSame(2, $tagRepository->countAvailable($this->createUser('jane')->getId() ?? 0, $this->family, show_pending_added_tags: true));
    }

    public function testNewComments(): void
    {
        /** @var CommentRepository $commentRepository */
        $commentRepository = static::getContainer()->get(CommentRepository::class);
        $commentedImages = static fn (array $comments): array => array_map(static fn (Comment $comment): Image => $comment->getImage(), $comments);

        // the comment on "Family secret", which belongs to two albums, must be counted and listed once
        $this->assertSame(2, $commentRepository->countNewComments($this->family));
        $this->assertImages(['Beach', 'Family secret'], $commentedImages($commentRepository->getNewComments($this->family)));
        $this->assertCount(2, $commentRepository->getNewComments($this->family));

        // privacy level
        $this->assertSame(1, $commentRepository->countNewComments($this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertImages(['Family secret'], $commentedImages($commentRepository->getNewComments($noHolidays)));

        // period: comments validated after the start (excluded) and up to the end (included)
        $this->assertSame(2, $commentRepository->countNewComments($this->family, new DateTime('2026-01-01'), new DateTime('2026-01-02')));
        $this->assertSame(0, $commentRepository->countNewComments($this->family, new DateTime('2026-01-02')));
    }

    public function testCommentsWaitingForValidation(): void
    {
        /** @var CommentRepository $commentRepository */
        $commentRepository = static::getContainer()->get(CommentRepository::class);

        $pending = new Comment();
        $pending->setImage($this->beach);
        $pending->setDate(new DateTime('2026-01-03'));
        $pending->setValidated(false);
        $pending->setContent('Waiting for validation');
        $this->getEntityManager()->persist($pending);
        $this->getEntityManager()->flush();

        // a comment waiting for validation is not a new comment yet
        $this->assertSame(2, $commentRepository->countNewComments($this->family));

        // it has no validation date: its period is the one of its posting
        $this->assertSame(1, $commentRepository->countUnvalidatedComments(new DateTime('2026-01-02'), new DateTime('2026-01-03')));
        $this->assertSame(0, $commentRepository->countUnvalidatedComments(new DateTime('2026-01-03')));
    }

    public function testCountAvailableComments(): void
    {
        /** @var CommentRepository $commentRepository */
        $commentRepository = static::getContainer()->get(CommentRepository::class);

        $pending = new Comment();
        $pending->setImage($this->beach);
        $pending->setDate(new DateTime('2026-01-03'));
        $pending->setValidated(false);
        $pending->setContent('Waiting for validation');
        $this->getEntityManager()->persist($pending);
        $this->getEntityManager()->flush();

        // the comment on "Family secret", which belongs to two albums, must be counted once
        $this->assertSame(2, $commentRepository->countAvailableComments($this->family));

        // comments waiting for validation are only counted for administrators
        $this->assertSame(3, $commentRepository->countAvailableComments($this->family, true));

        // privacy level
        $this->assertSame(1, $commentRepository->countAvailableComments($this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame(1, $commentRepository->countAvailableComments($noHolidays));
        $this->assertSame(1, $commentRepository->countAvailableComments($noHolidays, true));
    }

    public function testRandomImages(): void
    {
        $beachId = (int) $this->beach->getId();
        $secretId = (int) $this->secret->getId();
        $sorted = static function (array $ids): array {
            sort($ids);

            return $ids;
        };

        // "Family secret" belongs to two albums: it must take a single place in the limit
        $this->assertSame([$beachId, $secretId], $sorted($this->imageRepository->findRandomImages(2, $this->family)));
        $this->assertCount(1, $this->imageRepository->findRandomImages(1, $this->family));
        $this->assertSame([], $this->imageRepository->findRandomImages(0, $this->family));

        // drawn among all the visible images, not always the first ones
        // (the probability that one of the two images is never drawn in 100 draws is 2^-99)
        $drawn = [];
        for ($i = 0; $i < 100; $i++) {
            $drawn = [...$drawn, ...$this->imageRepository->findRandomImages(1, $this->family)];
        }

        $this->assertSame([$beachId, $secretId], $sorted(array_values(array_unique($drawn))));

        // privacy level
        $this->assertSame([$beachId], $this->imageRepository->findRandomImages(10, $this->everybody));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame([$secretId], $this->imageRepository->findRandomImages(10, $noHolidays));
    }

    public function testCountImagesByYear(): void
    {
        $spring = $this->createImage('Spring', [$this->other]);
        $spring->setDateAvailable(new DateTime('2025-03-01 09:00:00'));
        $this->getEntityManager()->flush();

        // number of images per year, in the order they were returned
        $perYear = static function (array $rows): array {
            $counts = [];
            foreach ($rows as $row) {
                $counts[(int) $row['year']] = (int) $row['nb_images'];
            }

            return $counts;
        };

        // one row per year, most recent first, "Family secret" (in two albums) counted once
        $this->assertSame([2026 => 2, 2025 => 1], $perYear($this->imageRepository->countImagesByYear('posted', $this->family)));

        // images without creation date are left out: no row without year
        $this->assertSame([], $this->imageRepository->countImagesByYear('created', $this->family));

        // creation date
        $this->beach->setDateCreation(new DateTime('2024-07-14 12:00:00'));
        $this->secret->setDateCreation(new DateTime('2024-12-25 18:00:00'));
        $spring->setDateCreation(new DateTime('2023-04-01 08:00:00'));
        $this->getEntityManager()->flush();
        $this->assertSame([2024 => 2, 2023 => 1], $perYear($this->imageRepository->countImagesByYear('created', $this->family)));

        // privacy level
        $this->assertSame([2026 => 1, 2025 => 1], $perYear($this->imageRepository->countImagesByYear('posted', $this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame([2026 => 1, 2025 => 1], $perYear($this->imageRepository->countImagesByYear('posted', $noHolidays)));
    }

    public function testOneImagePerPeriod(): void
    {
        // alone in its year, month and day, but in no album: never chosen to illustrate the calendar
        $orphan = $this->createImage('Orphan', []);
        $orphan->setDateAvailable(new DateTime('2025-06-10 09:00:00'));
        $this->getEntityManager()->flush();

        $this->assertImages(['Beach'], $this->imageRepository->findOneImagePerYear([2026, 2025], 'posted', $this->everybody));
        $this->assertImages([], $this->imageRepository->findOneImagePerMonth(2025, ['06'], 'posted', $this->family));
        $this->assertImages([], $this->imageRepository->findOneImagePerDay(2025, 6, ['10'], 'posted', $this->family));

        // still found once in an album
        $this->assertImages(['Beach'], $this->imageRepository->findOneImagePerDay(2026, 1, ['01'], 'posted', $this->everybody));
    }

    public function testCountImagesByMonth(): void
    {
        $spring = $this->createImage('Spring', [$this->other]);
        $spring->setDateAvailable(new DateTime('2026-03-15 09:00:00'));
        $winter = $this->createImage('Winter', [$this->other]);
        $winter->setDateAvailable(new DateTime('2025-01-10 09:00:00'));
        $this->getEntityManager()->flush();

        // number of images per month, in the order they were returned
        $perMonth = static function (array $rows): array {
            $counts = [];
            foreach ($rows as $row) {
                $counts[(int) $row['month']] = (int) $row['nb_images'];
            }

            return $counts;
        };

        // only the given year, one row per month in ascending order, "Family secret" (in two albums) counted once
        $this->assertSame([1 => 2, 3 => 1], $perMonth($this->imageRepository->countImagesByMonth(2026, 'posted', $this->family)));
        $this->assertSame([1 => 1], $perMonth($this->imageRepository->countImagesByMonth(2025, 'posted', $this->family)));

        // creation date
        $this->beach->setDateCreation(new DateTime('2024-07-14 12:00:00'));
        $this->secret->setDateCreation(new DateTime('2024-07-20 18:00:00'));
        $spring->setDateCreation(new DateTime('2024-02-01 08:00:00'));
        $this->getEntityManager()->flush();
        $this->assertSame([2 => 1, 7 => 2], $perMonth($this->imageRepository->countImagesByMonth(2024, 'created', $this->family)));

        // privacy level
        $this->assertSame([1 => 1, 3 => 1], $perMonth($this->imageRepository->countImagesByMonth(2026, 'posted', $this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame([1 => 1, 3 => 1], $perMonth($this->imageRepository->countImagesByMonth(2026, 'posted', $noHolidays)));
    }

    public function testCountImagesByDay(): void
    {
        $epiphany = $this->createImage('Epiphany', [$this->other]);
        $epiphany->setDateAvailable(new DateTime('2026-01-06 09:00:00'));
        $february = $this->createImage('February', [$this->other]);
        $february->setDateAvailable(new DateTime('2026-02-01 09:00:00'));
        $lastYear = $this->createImage('Last year', [$this->other]);
        $lastYear->setDateAvailable(new DateTime('2025-01-01 09:00:00'));
        $this->getEntityManager()->flush();

        // number of images per day, in the order they were returned
        $perDay = static function (array $rows): array {
            $counts = [];
            foreach ($rows as $row) {
                $counts[(int) $row['day']] = (int) $row['nb_images'];
            }

            return $counts;
        };

        // only the given month of the given year, one row per day in ascending order, "Family secret" (in two albums) counted once
        $this->assertSame([1 => 2, 6 => 1], $perDay($this->imageRepository->countImagesByDay(2026, 1, 'posted', $this->family)));
        $this->assertSame([1 => 1], $perDay($this->imageRepository->countImagesByDay(2026, 2, 'posted', $this->family)));
        $this->assertSame([1 => 1], $perDay($this->imageRepository->countImagesByDay(2025, 1, 'posted', $this->family)));

        // creation date
        $this->beach->setDateCreation(new DateTime('2024-07-14 12:00:00'));
        $this->secret->setDateCreation(new DateTime('2024-07-14 18:00:00'));
        $epiphany->setDateCreation(new DateTime('2024-07-03 08:00:00'));
        $this->getEntityManager()->flush();
        $this->assertSame([3 => 1, 14 => 2], $perDay($this->imageRepository->countImagesByDay(2024, 7, 'created', $this->family)));

        // privacy level
        $this->assertSame([1 => 1, 6 => 1], $perDay($this->imageRepository->countImagesByDay(2026, 1, 'posted', $this->everybody)));

        // forbidden albums: an image stays visible through another allowed album
        $noHolidays = new VisibleImageCriteria([(int) $this->holidays->getId()], UserPrivacyLevelType::FAMILY);
        $this->assertSame([1 => 1, 6 => 1], $perDay($this->imageRepository->countImagesByDay(2026, 1, 'posted', $noHolidays)));
    }

    public function testAccessToASingleImage(): void
    {
        /** @var AlbumRepository $albumRepository */
        $albumRepository = static::getContainer()->get(AlbumRepository::class);

        $this->assertTrue($this->imageRepository->isAuthorizedToUser((int) $this->beach->getId(), $this->everybody));
        $this->assertFalse($this->imageRepository->isAuthorizedToUser((int) $this->secret->getId(), $this->everybody));
        $this->assertTrue($this->imageRepository->isAuthorizedToUser((int) $this->secret->getId(), $this->family));

        $this->assertFalse($albumRepository->hasAccessToImage((int) $this->secret->getId(), $this->everybody));
        // belongs to two allowed albums
        $this->assertTrue($albumRepository->hasAccessToImage((int) $this->secret->getId(), $this->family));
    }

    public function testFavoritesCommentsAndTags(): void
    {
        /** @var FavoriteRepository $favoriteRepository */
        $favoriteRepository = static::getContainer()->get(FavoriteRepository::class);
        /** @var CommentRepository $commentRepository */
        $commentRepository = static::getContainer()->get(CommentRepository::class);
        /** @var TagRepository $tagRepository */
        $tagRepository = static::getContainer()->get(TagRepository::class);

        $this->assertCount(1, $favoriteRepository->findUserFavorites((int) $this->john->getId(), $this->everybody));
        $this->assertCount(2, $favoriteRepository->findUserFavorites((int) $this->john->getId(), $this->family));
        $this->assertSame(1, $commentRepository->getLastComments($this->everybody, [], 0, 0, true));
        $this->assertSame(1, $commentRepository->countNewComments($this->everybody));
        $this->assertSame(1, $commentRepository->countAvailableComments($this->everybody));
        $this->assertSame(2, $commentRepository->countAvailableComments($this->family));
        $this->assertSame([1], array_column($tagRepository->findAvailableWithImageCount((int) $this->john->getId(), $this->everybody), 'image_count'));
    }

    /**
     * Names of the images, in the order they were returned.
     *
     * @param array<Image> $images
     *
     * @return list<string>
     */
    private function names(array $images): array
    {
        return array_values(array_map(static fn (Image $image): string => $image->getName(), $images));
    }

    /**
     * @param list<string>    $expected
     * @param iterable<mixed> $images
     */
    private function assertImages(array $expected, iterable $images): void
    {
        $names = [];
        foreach ($images as $image) {
            $this->assertInstanceOf(Image::class, $image);
            $names[] = $image->getName();
        }

        sort($names);
        $this->assertSame($expected, array_values(array_unique($names)));
    }
}
