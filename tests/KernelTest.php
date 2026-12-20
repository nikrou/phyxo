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

namespace App\Tests;

use App\Kernel;
use App\UpdateKernel;
use Override;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class KernelTest extends TestCase
{
    private string $projectDir;

    #[Override]
    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/phyxo_kernel_' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->projectDir);
    }

    public function testCoreVersionIsReadFromTheParameters(): void
    {
        new Filesystem()->dumpFile($this->projectDir . '/config/parameters.yaml', "parameters:\n  phyxo_website: https://www.phyxo.net\n  core_version: '6.1.0'\n");

        $this->assertSame('6.1.0', Kernel::readCoreVersion($this->projectDir));
    }

    public function testCoreVersionWithoutParameters(): void
    {
        $this->assertSame('unknown', Kernel::readCoreVersion($this->projectDir));
    }

    public function testEachReleaseHasItsOwnCacheDirectories(): void
    {
        $kernel = new Kernel('test', false);
        $updateKernel = new UpdateKernel('test', false);
        $releaseCacheDir = $kernel->getProjectDir() . '/var/cache/test/' . Kernel::readCoreVersion($kernel->getProjectDir());

        $this->assertSame($releaseCacheDir . '/main/', $kernel->getCacheDir());
        $this->assertSame($releaseCacheDir . '/update/', $updateKernel->getCacheDir());
    }
}
