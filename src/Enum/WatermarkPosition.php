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

namespace App\Enum;

enum WatermarkPosition: string
{
    case TOP_LEFT = 'topleft';
    case TOP_RIGHT = 'topright';
    case MIDDLE = 'middle';
    case BOTTOM_LEFT = 'bottomleft';
    case BOTTOM_RIGHT = 'bottomright';
    case CUSTOM = 'custom';

    public static function fromCoordinates(int $x, int $y): self
    {
        foreach (self::cases() as $position) {
            if ($position->getCoordinates() === [$x, $y]) {
                return $position;
            }
        }

        return self::CUSTOM;
    }

    /**
     * @return array{int, int}|null
     */
    public function getCoordinates(): ?array
    {
        return match ($this) {
            self::TOP_LEFT => [0, 0],
            self::TOP_RIGHT => [100, 0],
            self::MIDDLE => [50, 50],
            self::BOTTOM_LEFT => [0, 100],
            self::BOTTOM_RIGHT => [100, 100],
            self::CUSTOM => null,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::TOP_LEFT => 'Top left corner',
            self::TOP_RIGHT => 'Top right corner',
            self::MIDDLE => 'Middle',
            self::BOTTOM_LEFT => 'Bottom left corner',
            self::BOTTOM_RIGHT => 'Bottom right corner',
            self::CUSTOM => 'Custom position',
        };
    }
}
