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

namespace App\Tests\Install;

use App\Controller\InstallController;
use App\InstallKernel;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * composer install (cache:clear) and the web installer run this kernel: its container must compile.
 */
class InstallKernelTest extends TestCase
{
    private ?InstallKernel $kernel = null;

    /**
     * Some services are not registered in the test environment.
     */
    #[TestWith(['test'])]
    #[TestWith(['prod'])]
    public function testContainerCompiles(string $environment): void
    {
        $this->kernel = new InstallKernel($environment, true);
        $this->kernel->boot();

        $this->assertTrue($this->kernel->getContainer()->has(InstallController::class));
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }
}
