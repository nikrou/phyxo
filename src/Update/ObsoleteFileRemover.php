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

namespace App\Update;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * install/obsolete.list holds the paths, relative to the project directory, of the files and directories of older
 * releases that are no longer shipped.
 */
class ObsoleteFileRemover
{
    private const string OBSOLETE_LIST = 'install/obsolete.list';

    private readonly Filesystem $fs;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        $this->fs = new Filesystem();
    }

    /**
     * @return array{removed: int, failed: int}
     */
    public function remove(): array
    {
        $counts = ['removed' => 0, 'failed' => 0];

        foreach ($this->readObsoletePaths() as $path) {
            $fullPath = $this->projectDir . '/' . $path;
            if (!file_exists($fullPath) && !is_link($fullPath)) {
                continue;
            }

            try {
                $this->fs->remove($fullPath);
                $counts['removed']++;
            } catch (IOException) {
                $counts['failed']++;
            }
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function readObsoletePaths(): array
    {
        $list = $this->projectDir . '/' . self::OBSOLETE_LIST;
        if (!is_readable($list)) {
            return [];
        }

        $paths = array_map(trim(...), file($list, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);

        return array_values(array_filter($paths, ArchiveExtractor::isSafePath(...)));
    }
}
