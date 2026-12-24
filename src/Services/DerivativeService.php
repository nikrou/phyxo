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

namespace App\Services;

use App\Entity\Image;
use App\Enum\ImageSizeType;
use Phyxo\Image\DerivativeParams;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

class DerivativeService
{
    public function __construct(private readonly string $mediaCacheDir)
    {
    }

    /**
     * Delete all derivative files for one or several types.
     *
     * @param array<ImageSizeType|string> $types     enum types or custom derivative names
     * @param ImageSizeType[]             $all_types
     */
    public function clearCache(array $types, array $all_types): void
    {
        $patterns = [];
        foreach ($types as $type) {
            if ($type === ImageSizeType::CUSTOM) {
                $pattern = DerivativeParams::derivativeToUrl($type->value) . '[a-zA-Z0-9]+';
            } elseif ($type instanceof ImageSizeType && in_array($type, $all_types)) {
                $pattern = DerivativeParams::derivativeToUrl($type->value);
            } else { // assume a custom type
                $pattern = DerivativeParams::derivativeToUrl(ImageSizeType::CUSTOM->value) . '_' . ($type instanceof ImageSizeType ? $type->value : $type);
            }

            $patterns[] = $pattern;
        }

        $pattern = '#.*-';
        if (count($patterns) > 1) {
            $pattern .= '(' . implode('|', $patterns) . ')';
        } else {
            $pattern .= $patterns[0];
        }

        $pattern .= '\.[a-zA-Z0-9]{3,4}$#';

        $fs = new Filesystem();
        $finder = new Finder();
        $finder->files()->in($this->mediaCacheDir)->name($pattern);
        if ($finder->hasResults()) {
            foreach ($finder as $file) {
                $fs->remove($file->getPathname());
            }
        }
    }

    public function deleteForImage(Image $image, string $type = 'all'): void
    {
        if (!is_dir($this->mediaCacheDir)) {
            return;
        }

        // names built by MediaController: <path>-<type>.<extension>, <path>-original.<extension>, <path>-cu<sizes>.<extension> for a custom size (sizes start with e or s)
        $type_pattern = $type === 'all' ? '([a-z0-9]{2}|original)' : preg_quote(DerivativeParams::derivativeToUrl($type), '#');
        $pattern = '#^' . preg_quote($image->getPathBasename(), '#') . '-' . $type_pattern . '([es][0-9x]+)?\.[a-zA-Z0-9]+$#';

        $fs = new Filesystem();
        $finder = new Finder();
        $finder->files()->in($this->mediaCacheDir)->path($pattern);
        foreach ($finder as $file) {
            $fs->remove($file->getPathname());
        }
    }
}
