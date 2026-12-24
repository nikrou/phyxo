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

namespace App\Tests\Services;

use App\Entity\Image;
use App\Services\DerivativeService;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class DerivativeServiceTest extends TestCase
{
    private const array CACHED_FILES = [
        'beach-cue520x360.jpg', 'beach-cus9999x200.jpg', 'beach-custom-th.jpg', 'beach-me.jpg', 'beach-original.jpg', 'beach-th.jpg', 'forest-cue520x360.jpg',
    ];

    private string $mediaCacheDir;

    #[Override]
    protected function setUp(): void
    {
        $this->mediaCacheDir = sys_get_temp_dir() . '/phyxo_derivatives_' . bin2hex(random_bytes(6));
        foreach (self::CACHED_FILES as $file) {
            new Filesystem()->dumpFile($this->mediaCacheDir . '/upload/' . $file, '');
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->mediaCacheDir);
    }

    /**
     * @return iterable<string, array{string, string[]}>
     */
    public static function deletedFiles(): iterable
    {
        yield 'custom sizes' => ['custom', ['beach-cue520x360.jpg', 'beach-cus9999x200.jpg']];
        yield 'one size' => ['thumb', ['beach-th.jpg']];
        yield 'all sizes' => ['all', ['beach-cue520x360.jpg', 'beach-cus9999x200.jpg', 'beach-me.jpg', 'beach-original.jpg', 'beach-th.jpg']];
    }

    /**
     * @param string[] $deletedFiles
     */
    #[DataProvider('deletedFiles')]
    public function testOnlyTheFilesOfTheImageAndOfTheTypeAreDeleted(string $type, array $deletedFiles): void
    {
        $image = new Image()->setPath('./upload/beach.jpg');

        new DerivativeService($this->mediaCacheDir)->deleteForImage($image, $type);

        $remaining = array_map(basename(...), glob($this->mediaCacheDir . '/upload/*') ?: []);
        sort($remaining);
        $this->assertSame(array_values(array_diff(self::CACHED_FILES, $deletedFiles)), $remaining);
    }
}
