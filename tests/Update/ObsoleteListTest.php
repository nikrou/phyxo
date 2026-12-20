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

namespace App\Tests\Update;

use App\Update\ArchiveExtractor;
use PHPUnit\Framework\TestCase;

/**
 * The update removes every path of install/obsolete.list: one still shipped would be removed from the sites.
 */
class ObsoleteListTest extends TestCase
{
    /**
     * In the repository for development, removed from the archives by `make build`.
     */
    private const array NOT_SHIPPED = ['src/Log.php'];

    public function testNoObsoletePathIsShipped(): void
    {
        $projectDir = dirname(__DIR__, 2);
        $paths = array_map(trim(...), file($projectDir . '/install/obsolete.list', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        $this->assertNotEmpty($paths);

        foreach ($paths as $path) {
            $this->assertTrue(ArchiveExtractor::isSafePath($path), sprintf('"%s" is not a path inside Phyxo.', $path));
            if (in_array($path, self::NOT_SHIPPED, true)) {
                continue;
            }

            $this->assertFileDoesNotExist($projectDir . '/' . $path, sprintf('"%s" is listed as obsolete but still exists.', $path));
        }
    }
}
