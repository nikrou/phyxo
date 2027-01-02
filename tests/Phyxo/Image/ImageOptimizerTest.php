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

namespace App\Tests\Phyxo\Image;

use App\ImageLibraryGuesser;
use Imagine\Image\Box;
use Imagine\Image\ImagineInterface;
use Imagine\Image\Palette\Color\ColorInterface;
use Imagine\Image\Palette\RGB;
use Imagine\Image\Point;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Phyxo\Image\ImageOptimizer;
use Phyxo\Image\WatermarkParams;
use Symfony\Component\Filesystem\Filesystem;

class ImageOptimizerTest extends TestCase
{
    private string $fixtures_dir = __DIR__ . '/../../fixtures/media';
    private string $media_cache_dir = __DIR__ . '/../../media';
    private string $img1 = 'img1.jpg';
    private ImagineInterface $library;

    protected function setUp(): void
    {
        $fs = new Filesystem();
        $fs->remove($this->media_cache_dir);
        $fs->mkdir($this->media_cache_dir);

        $imageLibraryGuesser = new ImageLibraryGuesser('auto');
        $this->library = $imageLibraryGuesser->getLibrary();
    }

    public function testWidthAndHeight(): void
    {
        $image_path = sprintf('%s/%s', $this->fixtures_dir, $this->img1);

        $imageOptimizer = new ImageOptimizer($image_path, $this->library);
        $this->assertEquals(4000, $imageOptimizer->getWidth());
        $this->assertEquals(2248, $imageOptimizer->getHeight());
    }

    public function testRotate(): void
    {
        $image_path = sprintf('%s/%s', $this->fixtures_dir, $this->img1);

        $imageOptimizer = new ImageOptimizer($image_path, $this->library);
        $this->assertEquals(90, $imageOptimizer->getRotationAngle());

        if ($imageOptimizer->getRotationAngle() !== 0) {
            $imageOptimizer->rotate($imageOptimizer->getRotationAngle());
        }

        $result_path = sprintf('%s/%s', $this->media_cache_dir, $this->img1);
        $imageOptimizer->write($result_path);

        $imageOptimizer = new ImageOptimizer($result_path, $this->library);
        $this->assertEquals(2248, $imageOptimizer->getWidth());
        $this->assertEquals(4000, $imageOptimizer->getHeight());
    }

    public function testMainResizeWithAutorotate(): void
    {
        $image_path = sprintf('%s/%s', $this->fixtures_dir, $this->img1);
        $result_path = sprintf('%s/%s', $this->media_cache_dir, $this->img1);

        $imageOptimizer = new ImageOptimizer($image_path, $this->library);
        $imageOptimizer->mainResize($result_path, 2000, 2000, 95, true);

        $imageOptimizer = new ImageOptimizer($result_path, $this->library);
        $this->assertEquals(1124, $imageOptimizer->getWidth());
        $this->assertEquals(2000, $imageOptimizer->getHeight());
    }

    /**
     * @param list<array{int, int}> $markedPoints
     * @param list<array{int, int}> $otherPoints
     */
    #[TestWith([0, 0, 0, [[5, 5]], [[195, 5], [5, 95], [100, 50]]])]
    #[TestWith([100, 100, 0, [[195, 95]], [[5, 5], [100, 50]]])]
    #[TestWith([50, 50, 0, [[100, 50]], [[50, 50], [5, 5]]])]
    #[TestWith([50, 50, 1, [[100, 50], [50, 50], [150, 50]], [[75, 50], [5, 50]]])]
    #[TestWith([0, 50, 9, [[5, 50], [55, 50], [155, 50]], [[30, 50]]])]
    public function testTheWatermarkIsDrawnAtItsPosition(int $x, int $y, int $repeat, array $markedPoints, array $otherPoints): void
    {
        $result = $this->addWatermark([20, 10], new WatermarkParams()->setXpos($x)->setYpos($y)->setXrepeat($repeat));

        foreach ($markedPoints as $point) {
            $this->assertSame([255, 0, 0], $this->colorAt($result, $point), implode(',', $point));
        }

        foreach ($otherPoints as $point) {
            $this->assertSame([255, 255, 255], $this->colorAt($result, $point), implode(',', $point));
        }
    }

    public function testTheOpacityLetsThePhotoAppear(): void
    {
        $result = $this->addWatermark([20, 10], new WatermarkParams()->setOpacity(50));

        [$red, $green, $blue] = $this->colorAt($result, [100, 50]);
        $this->assertSame(255, $red);
        $this->assertEqualsWithDelta(127, $green, 3);
        $this->assertEqualsWithDelta(127, $blue, 3);
    }

    public function testAWatermarkKeepsItsColorsOnABlackAndWhitePhoto(): void
    {
        $result = $this->addWatermark([20, 10], new WatermarkParams(), [128, 128, 128]);

        $this->assertSame([255, 0, 0], $this->colorAt($result, [100, 50]));
        $this->assertSame([128, 128, 128], $this->colorAt($result, [5, 5]));
    }

    public function testAWatermarkLargerThanThePhotoIsReduced(): void
    {
        $result = $this->addWatermark([400, 100], new WatermarkParams());

        $this->assertSame([200, 100], [$result->getWidth(), $result->getHeight()]);
        $this->assertSame([255, 0, 0], $this->colorAt($result, [3, 50]));
        $this->assertSame([255, 0, 0], $this->colorAt($result, [196, 50]));
        $this->assertSame([255, 255, 255], $this->colorAt($result, [100, 10]));
    }

    /**
     * @param array{int, int}      $watermarkSize
     * @param array{int, int, int} $photoColor
     */
    private function addWatermark(array $watermarkSize, WatermarkParams $params, array $photoColor = [255, 255, 255]): ImageOptimizer
    {
        $photo = $this->createPng('photo', [200, 100], $photoColor);
        $watermark = $this->createPng('watermark', $watermarkSize, [255, 0, 0]);
        $imageOptimizer = new ImageOptimizer($photo, $this->library);
        $imageOptimizer->addWatermark($watermark, $params);

        return $imageOptimizer;
    }

    /**
     * @param array{int, int}      $size
     * @param array{int, int, int} $color
     */
    private function createPng(string $name, array $size, array $color): string
    {
        $path = sprintf('%s/%s.png', $this->media_cache_dir, $name);
        $this->library->create(new Box(...$size), new RGB()->color($color))->save($path);

        return $path;
    }

    /**
     * @param array{int, int} $point
     *
     * @return array{int, int, int}
     */
    private function colorAt(ImageOptimizer $imageOptimizer, array $point): array
    {
        $color = $imageOptimizer->getImage()->getColorAt(new Point(...$point));

        return [
            (int) $color->getValue(ColorInterface::COLOR_RED),
            (int) $color->getValue(ColorInterface::COLOR_GREEN),
            (int) $color->getValue(ColorInterface::COLOR_BLUE),
        ];
    }
}
