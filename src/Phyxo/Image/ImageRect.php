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

namespace Phyxo\Image;

/**
 * Small utility to manipulate a 'rectangle'.
 */
class ImageRect
{
    private int $l = 0;
    private int $t = 0;
    private int $r;
    private int $b;

    /**
     * @param int[] $l width and height
     */
    public function __construct(array $l)
    {
        [$this->r, $this->b] = $l;
    }

    public function width(): int
    {
        return $this->r - $this->l;
    }

    public function height(): int
    {
        return $this->b - $this->t;
    }

    /**
     * Crops horizontally this rectangle by increasing left side and/or reducing the right side.
     *
     * @param int    $pixels - the amount to substract from the width
     * @param string $coi    - a 4 character string (or null) containing the center of interest
     */
    public function crop_h(int $pixels, string $coi = ''): void
    {
        if ($this->width() <= $pixels) {
            return;
        }

        $tlcrop = $coi === '' ? intdiv($pixels, 2) : self::cropBefore($this->width(), $pixels, $coi[0], $coi[2]);

        $this->l += $tlcrop;
        $this->r -= $pixels - $tlcrop;
    }

    /**
     * Crops vertically this rectangle by increasing top side and/or reducing the bottom side.
     *
     * @param int    $pixels - the amount to substract from the height
     * @param string $coi    - a 4 character string (or null) containing the center of interest
     */
    public function crop_v(int $pixels, string $coi = ''): void
    {
        if ($this->height() <= $pixels) {
            return;
        }

        $tlcrop = $coi === '' ? intdiv($pixels, 2) : self::cropBefore($this->height(), $pixels, $coi[1], $coi[3]);

        $this->t += $tlcrop;
        $this->b -= $pixels - $tlcrop;
    }

    /**
     * Centers what is kept on the zone, within the limits of the photo. The administration shows a preview of it: keep
     * admin/theme/src/js/crop-zone.ts in sync.
     */
    private static function cropBefore(int $length, int $pixels, string $start, string $end): int
    {
        $center = $length * (DerivativeParams::charToFraction($start) + DerivativeParams::charToFraction($end)) / 2;

        return max(0, min($pixels, (int) round($center - ($length - $pixels) / 2)));
    }

    public function getLeft(): int
    {
        return $this->l;
    }

    public function getTop(): int
    {
        return $this->t;
    }
}
