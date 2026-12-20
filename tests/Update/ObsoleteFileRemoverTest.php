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

use App\Update\ObsoleteFileRemover;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class ObsoleteFileRemoverTest extends TestCase
{
    private string $workspace;

    private Filesystem $fs;

    #[Override]
    protected function setUp(): void
    {
        $this->fs = new Filesystem();
        $this->workspace = sys_get_temp_dir() . '/phyxo_obsolete_' . bin2hex(random_bytes(4));
        $this->fs->mkdir($this->workspace . '/project');
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->fs->remove($this->workspace);
    }

    public function testRemovesTheListedFilesAndDirectoriesThatExist(): void
    {
        $this->fs->dumpFile($this->workspace . '/project/src/Old.php', 'old');
        $this->fs->dumpFile($this->workspace . '/project/vendor/old/package/file.php', 'old');
        $this->fs->dumpFile($this->workspace . '/project/src/Kept.php', 'kept');
        $this->writeObsoleteList("src/Old.php\n\nvendor/old\nsrc/AlreadyRemoved.php\n");

        $counts = new ObsoleteFileRemover($this->workspace . '/project')->remove();

        $this->assertSame(['removed' => 2, 'failed' => 0], $counts);
        $this->assertFileDoesNotExist($this->workspace . '/project/src/Old.php');
        $this->assertDirectoryDoesNotExist($this->workspace . '/project/vendor/old');
        $this->assertFileExists($this->workspace . '/project/src/Kept.php');
    }

    public function testPathsOutsideTheProjectAreIgnored(): void
    {
        $this->fs->dumpFile($this->workspace . '/outside.php', 'outside');
        $this->writeObsoleteList("../outside.php\n" . $this->workspace . "/outside.php\n");

        $counts = new ObsoleteFileRemover($this->workspace . '/project')->remove();

        $this->assertSame(['removed' => 0, 'failed' => 0], $counts);
        $this->assertFileExists($this->workspace . '/outside.php');
    }

    public function testWithoutListNothingIsRemoved(): void
    {
        $this->assertSame(['removed' => 0, 'failed' => 0], new ObsoleteFileRemover($this->workspace . '/project')->remove());
    }

    private function writeObsoleteList(string $content): void
    {
        $this->fs->dumpFile($this->workspace . '/project/install/obsolete.list', $content);
    }
}
