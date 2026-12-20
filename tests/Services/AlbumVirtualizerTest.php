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

namespace App\Tests\Services;

use App\Entity\Image;
use App\Repository\AlbumRepository;
use App\Repository\ImageRepository;
use App\Services\AlbumVirtualizer;
use DateTimeImmutable;
use Override;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Filesystem\Filesystem;

class AlbumVirtualizerTest extends TestCase
{
    use ProphecyTrait;

    private string $projectDir;

    #[Override]
    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/phyxo_virtualize_' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->projectDir);
    }

    public function testPhotosAreCopiedToTheUploadDirectoryAndAlbumsLoseTheirDirectory(): void
    {
        new Filesystem()->dumpFile($this->projectDir . '/galleries/holidays/sea.jpg', 'photo');
        $md5 = md5('photo');
        $image = new Image()
            ->setPath('./galleries/holidays/sea.jpg')
            ->setStorageCategoryId(3)
            ->setDateAvailable(new DateTimeImmutable('2026-12-20 10:11:12'));
        $missing = new Image()
            ->setPath('./galleries/holidays/missing.jpg')
            ->setStorageCategoryId(3)
            ->setDateAvailable(new DateTimeImmutable('2026-12-20 10:11:12'));

        $imageRepository = $this->prophesize(ImageRepository::class);
        $imageRepository->findImagesInPhysicalAlbums()->willReturn([$image, $missing]);
        $imageRepository->addOrUpdateImage($image)->shouldBeCalledOnce()->willReturn(1);
        $imageRepository->addOrUpdateImage($missing)->shouldNotBeCalled();
        $albumRepository = $this->prophesize(AlbumRepository::class);
        $albumRepository->removePhysicalAlbums()->shouldBeCalledOnce();

        new AlbumVirtualizer($imageRepository->reveal(), $albumRepository->reveal(), $this->projectDir . '/upload', $this->projectDir)->virtualizeAll();

        $newPath = sprintf('./upload/2026/12/20/20261220101112-%s.jpg', substr($md5, 0, 8));
        $this->assertSame($newPath, $image->getPath());
        $this->assertNull($image->getStorageCategoryId());
        $this->assertSame($md5, $image->getMd5sum());
        $this->assertStringEqualsFile($this->projectDir . '/' . $newPath, 'photo');
        $this->assertFileExists($this->projectDir . '/galleries/holidays/sea.jpg');
        $this->assertSame('./galleries/holidays/missing.jpg', $missing->getPath());
    }
}
