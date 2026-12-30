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

namespace App\Tests\DataMapper;

use App\DataMapper\SearchMapper;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\User;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class SearchMapperTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private User $john;
    private Image $beach;
    private Image $mountain;
    private Tag $sea;
    private Tag $unused;
    private SearchMapper $searchMapper;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $holidays = $this->createAlbum('Holidays');
        $this->beach = $this->createImage('Beach', [$holidays]);
        $this->beach->setAuthor('Alice');
        $this->mountain = $this->createImage('Mountain', [$holidays]);
        $this->mountain->setAuthor('Bob');
        $this->getEntityManager()->flush();
        $this->sea = $this->createTag('Sea', [$this->beach]);
        $this->unused = $this->createTag('Unused', []);

        /** @var SearchMapper $searchMapper */
        $searchMapper = static::getContainer()->get(SearchMapper::class);
        $this->searchMapper = $searchMapper;
    }

    public function testSearchByTagOnly(): void
    {
        $this->assertSame([$this->beach->getId()], $this->search(['tags' => $this->tagsCriterion($this->sea)]));
    }

    public function testSearchByTagAndAuthor(): void
    {
        $this->assertSame([$this->beach->getId()], $this->search(['tags' => $this->tagsCriterion($this->sea), 'author' => $this->authorCriterion('Alice')]));
    }

    #[TestWith(['AND'])]
    #[TestWith(['OR'])]
    public function testATagWithoutImagesGivesNoResult(string $tagMode): void
    {
        $tags = $this->tagsCriterion($this->unused, $tagMode);

        $this->assertSame([], $this->search(['tags' => $tags]));
        $this->assertSame([], $this->search(['tags' => $tags, 'author' => $this->authorCriterion('Bob')]));
    }

    public function testAnotherCriterionWithoutImagesGivesNoResult(): void
    {
        $this->assertSame([], $this->search(['tags' => $this->tagsCriterion($this->sea), 'author' => $this->authorCriterion('Nobody')]));
    }

    public function testAnEmptyListOfTagsIsNotACriterion(): void
    {
        $this->assertSame([$this->mountain->getId()], $this->search(['tags' => ['words' => [], 'mode' => 'AND'], 'author' => $this->authorCriterion('Bob')]));
    }

    #[TestWith(['date_available'])]
    #[TestWith(['date_creation'])]
    public function testSearchBetweenTwoDates(string $dateField): void
    {
        $setDate = $dateField === 'date_available' ? 'setDateAvailable' : 'setDateCreation';
        $this->beach->{$setDate}(new DateTime('2020-06-15 10:00:00'));
        $this->mountain->{$setDate}(new DateTime('2010-06-15 10:00:00'));
        $this->getEntityManager()->flush();

        $this->assertSame([$this->beach->getId()], $this->search([
            $dateField . '-after' => ['date' => '2020-01-01', 'inc' => true],
            $dateField . '-before' => ['date' => '2020-12-31', 'inc' => true],
        ]));
    }

    public function testTheLimitsOfADateRangeAreWholeDays(): void
    {
        $this->beach->setDateAvailable(new DateTime('2020-06-15 10:00:00'));
        $this->mountain->setDateAvailable(new DateTime('2020-06-16 00:00:00'));
        $this->getEntityManager()->flush();
        $day = '2020-06-15';

        $this->assertSame([$this->beach->getId()], $this->search(['date_available-before' => ['date' => $day, 'inc' => true]]));
        $this->assertSame([], $this->search(['date_available-before' => ['date' => $day, 'inc' => false]]));
        $this->assertCount(2, $this->search(['date_available-after' => ['date' => $day, 'inc' => true]]));
        $this->assertSame([$this->mountain->getId()], $this->search(['date_available-after' => ['date' => $day, 'inc' => false]]));
    }

    public function testSearchBySeveralAuthors(): void
    {
        $this->assertEqualsCanonicalizing(
            [$this->beach->getId(), $this->mountain->getId()],
            $this->search(['author' => ['words' => ['Alice', 'Bob'], 'mode' => 'OR']])
        );
    }

    /**
     * @param list<string> $words
     */
    #[TestWith([['Beach', 'Mountain'], 'OR', 2])]
    #[TestWith([['Beach', 'Mountain'], 'AND', 0])]
    #[TestWith([['Beach', ''], 'OR', 1])]
    #[TestWith([['Bea', 'ach'], 'AND', 1])]
    public function testSearchByWords(array $words, string $mode, int $count): void
    {
        $this->assertCount($count, $this->search(['allwords' => ['words' => $words, 'mode' => $mode, 'fields' => ['name']]]));
    }

    public function testSearchInSeveralAlbumsAndTheirSubAlbums(): void
    {
        $albums = [];
        $images = [];
        foreach (['Italy', 'Spain'] as $name) {
            $album = $this->createAlbum($name);
            $albums[] = (string) $album->getId();
            $images[] = $this->createImage($name . ' photo', [$this->createAlbum($name . ' sub-album', $album)])->getId();
        }

        $this->assertEqualsCanonicalizing($images, $this->search(['cat' => ['words' => $albums, 'sub_inc' => true]]));
        $this->assertSame([], $this->search(['cat' => ['words' => $albums, 'sub_inc' => false]]));
    }

    /**
     * @param array<string, array<string, mixed>> $fields
     *
     * @return int[]
     */
    private function search(array $fields): array
    {
        return $this->searchMapper->getSearchResults(['mode' => 'AND', 'fields' => $fields], $this->john);
    }

    /**
     * @return array{words: list<string>, mode: string}
     */
    private function tagsCriterion(Tag $tag, string $mode = 'AND'): array
    {
        return ['words' => [(string) $tag->getId()], 'mode' => $mode];
    }

    /**
     * @return array{words: list<string>, mode: string}
     */
    private function authorCriterion(string $author): array
    {
        return ['words' => [$author], 'mode' => 'OR'];
    }
}
