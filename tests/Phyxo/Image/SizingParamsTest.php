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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Phyxo\Image\DerivativeParams;
use Phyxo\Image\ImageRect;
use Phyxo\Image\SizingParams;

class SizingParamsTest extends TestCase
{
    /**
     * The preview of the administration computes the same crops in the browser: crop-zone.test.ts reads the same cases.
     *
     * @return iterable<string, array{array{int, int}, list<float>|null, list<int>}>
     */
    public static function cropCases(): iterable
    {
        /** @var list<array{name: string, size: array{int, int}, edges: list<float>|null, crop: list<int>}> $cases */
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../fixtures/crop-cases.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($cases as $case) {
            yield $case['name'] => [$case['size'], $case['edges'], $case['crop']];
        }
    }

    /**
     * @param array{int, int}  $size
     * @param list<float>|null $edges
     * @param list<int>        $expectedCrop
     */
    #[DataProvider('cropCases')]
    public function testASquareIsCenteredOnTheCenterOfInterest(array $size, ?array $edges, array $expectedCrop): void
    {
        $crop = null;
        $scaledSize = [];
        $coi = implode('', array_map(DerivativeParams::fractionToChar(...), $edges ?? []));

        SizingParams::square(120)->compute($size, $crop, $scaledSize, $coi);

        $this->assertInstanceOf(ImageRect::class, $crop);
        $this->assertSame($expectedCrop, [$crop->getLeft(), $crop->getTop(), $crop->width(), $crop->height()]);
        $this->assertSame([120, 120], $scaledSize);
    }
}
