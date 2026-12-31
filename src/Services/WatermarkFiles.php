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

use Phyxo\Functions\Utils;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class WatermarkFiles
{
    private const string UPLOADED_FILES_PREFIX = 'upload/watermarks/';

    public function __construct(private readonly string $themesDir, private readonly string $uploadDir)
    {
    }

    /**
     * @return array<string, string>
     */
    public function getPathsByName(): array
    {
        $paths = [];
        foreach (glob($this->themesDir . '/*/watermarks/*.png') ?: [] as $path) {
            $paths['themes' . substr($path, strlen($this->themesDir))] = $path;
        }

        foreach (glob($this->uploadDir . '/watermarks/*.png') ?: [] as $path) {
            $paths[self::UPLOADED_FILES_PREFIX . basename($path)] = $path;
        }

        return $paths;
    }

    public function getPath(string $name): ?string
    {
        return $this->getPathsByName()[$name] ?? null;
    }

    public function store(UploadedFile $file): string
    {
        $directory = $this->uploadDir . '/watermarks';
        new Filesystem()->mkdir($directory);
        $filename = Utils::getFilenameWithoutExtension($file->getClientOriginalName()) . '.png';
        $file->move($directory, $filename);

        return self::UPLOADED_FILES_PREFIX . $filename;
    }
}
