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
use App\Entity\User;
use App\Entity\UserCacheAlbum;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AlbumRepresentativePictureTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private User $john;
    private Album $holidays;

    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $this->holidays = $this->createAlbum('Holidays');
        $this->createImage('Beach', [$this->holidays]);
    }

    public function testAlbumWithoutRepresentativeTakesTheOneOfASubAlbum(): void
    {
        $beaches = $this->createAlbum('Beaches', $this->holidays);
        $this->createImage('Sand', [$beaches]);
        $sunset = $this->createImage('Sunset', [$beaches]);
        $beaches->setRepresentativePictureId($sunset->getId());
        // different ids, so that the id of the sub-album cannot pass for the id of its picture
        $this->assertNotSame($beaches->getId(), $sunset->getId());

        $userCacheAlbum = new UserCacheAlbum();
        $userCacheAlbum->setUser($this->john);
        $userCacheAlbum->setAlbum($this->holidays);
        $userCacheAlbum->setCountAlbums(1);
        $userCacheAlbum->setCountImages(3);
        $this->holidays->setUserCacheAlbum($userCacheAlbum);
        $this->getEntityManager()->persist($userCacheAlbum);
        $this->getEntityManager()->flush();

        /** @var AlbumMapper $albumMapper */
        $albumMapper = static::getContainer()->get(AlbumMapper::class);
        [$albums, $image_ids] = $albumMapper->getAlbumThumbnails($this->john, [$this->holidays]);

        $this->assertSame([$this->holidays], $albums);
        $this->assertSame([$sunset->getId()], $image_ids);
    }
}
