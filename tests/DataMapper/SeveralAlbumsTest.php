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

use App\DataMapper\AlbumMapper;
use App\Entity\Album;
use App\Entity\Image;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Override;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class SeveralAlbumsTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private AlbumMapper $albumMapper;
    private Album $italy;
    private Album $spain;
    private Image $rome;
    private Image $madrid;

    #[Override]
    protected function setUp(): void
    {
        $this->createUser('john');
        $this->italy = $this->createAlbum('Italy');
        $this->rome = $this->createImage('Rome', [$this->createAlbum('Rome', $this->italy)]);
        $this->spain = $this->createAlbum('Spain');
        $this->madrid = $this->createImage('Madrid', [$this->createAlbum('Madrid', $this->spain)]);
        $this->createAlbum('Travels');

        /** @var AlbumMapper $albumMapper */
        $albumMapper = static::getContainer()->get(AlbumMapper::class);
        $this->albumMapper = $albumMapper;
    }

    public function testLockAndUnlock(): void
    {
        $this->albumMapper->setAlbumsVisibility($this->selectedIds(), false);
        $this->assertSame(['Italy', 'Rome', 'Spain', 'Madrid'], $this->findNames(['visible' => false]));

        $this->albumMapper->setAlbumsVisibility($this->selectedIds(), true, true);
        $this->assertSame([], $this->findNames(['visible' => false]));
    }

    public function testMakePrivate(): void
    {
        $this->albumMapper->setAlbumsStatus($this->selectedIds(), Album::STATUS_PRIVATE);

        $this->assertSame(['Italy', 'Rome', 'Spain', 'Madrid'], $this->findNames(['status' => Album::STATUS_PRIVATE]));
    }

    public function testDelete(): void
    {
        $this->albumMapper->deleteAlbums($this->selectedIds());

        $this->assertSame(['Travels'], $this->findNames([]));
    }

    public function testReferenceDates(): void
    {
        $this->rome->setDateAvailable(new DateTime('2020-06-15 10:00:00'));
        $this->madrid->setDateAvailable(new DateTime('2010-06-15 10:00:00'));
        $this->getEntityManager()->flush();

        $this->assertEquals(
            [
                $this->italy->getId() => new DateTime('2020-06-15 10:00:00'),
                $this->spain->getId() => new DateTime('2010-06-15 10:00:00'),
            ],
            $this->albumMapper->getAlbumsRefDate($this->selectedIds())
        );
    }

    /**
     * @return list<int>
     */
    private function selectedIds(): array
    {
        return [(int) $this->italy->getId(), (int) $this->spain->getId()];
    }

    /**
     * @param array<string, bool|string> $criteria
     *
     * @return list<string|null>
     */
    private function findNames(array $criteria): array
    {
        $this->getEntityManager()->clear();

        return array_map(
            static fn (Album $album): ?string => $album->getName(),
            $this->getEntityManager()->getRepository(Album::class)->findBy($criteria, ['id' => 'ASC'])
        );
    }
}
