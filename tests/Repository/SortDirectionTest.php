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
use App\Entity\Image;
use App\Enum\UserPrivacyLevelType;
use App\Repository\CommentRepository;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Repository\ImageRepository;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Doctrine\Deprecations\Deprecation;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Sort directions given as strings ("ASC", "desc") by the configuration or the user are honoured,
 * without passing strings to Doctrine, which is deprecated.
 *
 * @see https://github.com/nikrou/phyxo/issues/166
 */
class SortDirectionTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string DEPRECATION = 'https://github.com/doctrine/orm/issues/11313';

    private Album $holidays;
    private Image $beach;
    private Image $mountain;
    private ImageRepository $imageRepository;
    private CommentRepository $commentRepository;
    private VisibleImageCriteria $everybody;
    private int $deprecationsBefore;

    protected function setUp(): void
    {
        $this->holidays = $this->createAlbum('Holidays');
        $this->beach = $this->createImage('Beach', [$this->holidays]);
        $this->mountain = $this->createImage('Mountain', [$this->holidays]);

        // Beach: less visited, less rated, older, last in the album
        $this->beach->setHit(1);
        $this->beach->setRatingScore(2.0);
        $this->beach->setDateAvailable(new DateTime('-2 days'));
        foreach ($this->beach->getImageAlbums() as $imageAlbum) {
            $imageAlbum->setRank(2);
        }
        $this->mountain->setHit(5);
        $this->mountain->setRatingScore(4.0);
        $this->mountain->setDateAvailable(new DateTime('-1 day'));
        foreach ($this->mountain->getImageAlbums() as $imageAlbum) {
            $imageAlbum->setRank(1);
        }

        foreach (['first' => '2026-01-01', 'second' => '2026-01-02'] as $content => $date) {
            $comment = new Comment();
            $comment->setImage($this->beach);
            $comment->setDate(new DateTime($date));
            $comment->setValidationDate(new DateTime($date));
            $comment->setValidated(true);
            $comment->setContent($content);
            $this->getEntityManager()->persist($comment);
        }

        $this->getEntityManager()->flush();

        /** @var ImageRepository $imageRepository */
        $imageRepository = static::getContainer()->get(ImageRepository::class);
        $this->imageRepository = $imageRepository;
        /** @var CommentRepository $commentRepository */
        $commentRepository = static::getContainer()->get(CommentRepository::class);
        $this->commentRepository = $commentRepository;
        $this->everybody = new VisibleImageCriteria([], UserPrivacyLevelType::DEFAULT);

        Deprecation::enableTrackingDeprecations();
        $this->deprecationsBefore = Deprecation::getTriggeredDeprecations()[self::DEPRECATION] ?? 0;
    }

    protected function tearDown(): void
    {
        $this->assertSame(
            $this->deprecationsBefore,
            Deprecation::getTriggeredDeprecations()[self::DEPRECATION] ?? 0,
            'A string was passed as sort direction to Doctrine.'
        );

        parent::tearDown();
    }

    public function testImageListings(): void
    {
        $this->assertNames(['Mountain', 'Beach'], $this->imageRepository->findMostVisited($this->everybody, [['hit', 'DESC']]));
        $this->assertNames(['Beach', 'Mountain'], $this->imageRepository->findMostVisited($this->everybody, [['hit', 'asc']]));
        $this->assertNames(['Mountain', 'Beach'], $this->imageRepository->findRecentImages(new DateTime('-1 week'), $this->everybody, [['date_available', 'desc']]));
        $this->assertNames(['Mountain', 'Beach'], $this->imageRepository->findBestRated(10, $this->everybody, [['rating_score', 'DESC']]));

        // no direction: ascending
        $this->assertNames(['Beach', 'Mountain'], $this->imageRepository->findMostVisited($this->everybody, [['hit']]));
    }

    public function testAlbumListings(): void
    {
        $this->assertNames(['Mountain', 'Beach'], $this->imageRepository->searchDistinctId($this->everybody, [['name', 'DESC']]));
        $this->assertNames(['Mountain', 'Beach'], $this->imageRepository->searchDistinctIdInAlbum((int) $this->holidays->getId(), $this->everybody, [['name', 'DESC']]));
        $this->assertNames(['Mountain', 'Beach'], $this->imageRepository->findImagesInAlbum((int) $this->holidays->getId(), [['rank', 'ASC']]));
        $this->assertNames(
            ['Mountain', 'Beach'],
            $this->imageRepository->findByImageIdsAndAlbumId([(int) $this->beach->getId(), (int) $this->mountain->getId()], [['hit', 'DESC']], 10, (int) $this->holidays->getId())
        );
    }

    public function testComments(): void
    {
        $contents = static fn (iterable $comments): array => array_map(static fn (Comment $comment): string => $comment->getContent(), [...$comments]);

        $this->assertSame(['second', 'first'], $contents($this->commentRepository->getCommentsOnImage((int) $this->beach->getId(), 'DESC', 10)));
        $this->assertSame(['first', 'second'], $contents($this->commentRepository->getCommentsOnImage((int) $this->beach->getId(), 'asc', 10)));

        $comments = $this->commentRepository->getLastComments($this->everybody, ['sort_by' => 'date', 'sort_order' => 'DESC'], 0, 10);
        $this->assertIsArray($comments);
        $this->assertSame(['second', 'first'], $contents($comments));
    }

    /**
     * @param list<string>    $expected
     * @param iterable<mixed> $images
     */
    private function assertNames(array $expected, iterable $images): void
    {
        $names = [];
        foreach ($images as $image) {
            $this->assertInstanceOf(Image::class, $image);
            $names[] = $image->getName();
        }

        $this->assertSame($expected, $names);
    }
}
