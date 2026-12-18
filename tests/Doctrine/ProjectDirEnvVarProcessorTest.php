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

namespace App\Tests\Doctrine;

use App\Doctrine\ProjectDirEnvVarProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProjectDirEnvVarProcessorTest extends TestCase
{
    #[DataProvider('databaseUrls')]
    public function testReplacesOnlyTheProjectDir(string $url, string $expected): void
    {
        $processor = new ProjectDirEnvVarProcessor('/srv/phyxo');

        $this->assertSame($expected, $processor->getEnv('project_dir', 'DATABASE_URL', static fn (): string => $url));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function databaseUrls(): iterable
    {
        yield 'sqlite in the project' => ['sqlite:///%kernel.project_dir%/db/phyxo.db', 'sqlite:////srv/phyxo/db/phyxo.db'];
        yield 'absolute sqlite path' => ['sqlite:////var/lib/phyxo.db', 'sqlite:////var/lib/phyxo.db'];
        yield 'url-encoded password' => ['mysql://phyxo:p%40ss%21w@localhost/phyxo', 'mysql://phyxo:p%40ss%21w@localhost/phyxo'];
    }
}
