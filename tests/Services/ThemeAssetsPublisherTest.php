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

use App\DataMapper\UserMapper;
use App\Entity\Theme;
use App\Repository\ThemeRepository;
use App\Repository\UserInfosRepository;
use App\Services\ThemeAssetsPublisher;
use App\Services\ThemeManager;
use App\Utils\DirectoryManager;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Phyxo\Theme\Themes;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Filesystem\Filesystem;

class ThemeAssetsPublisherTest extends TestCase
{
    use ProphecyTrait;

    private Filesystem $fs;
    private string $themesDir;
    private string $publicDir;
    private string $workspace;

    #[Override]
    protected function setUp(): void
    {
        $this->fs = new Filesystem();
        $this->workspace = sys_get_temp_dir() . '/phyxo_assets_' . bin2hex(random_bytes(6));
        $this->themesDir = $this->workspace . '/themes';
        $this->publicDir = $this->workspace . '/public/themes';
        $this->fs->mkdir($this->publicDir);
        foreach (['parent' => '', 'child' => "parent: parent\n", 'inactive' => '', 'copied' => ''] as $theme => $config) {
            $this->fs->dumpFile($this->themesDir . '/' . $theme . '/config.yaml', "name: $theme\n" . $config);
            $this->fs->dumpFile($this->themesDir . '/' . $theme . '/build/theme.css', $theme);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->fs->remove($this->workspace);
    }

    public function testAnUpgradeLeavesOnlyTheAssetsOfTheThemesInUse(): void
    {
        // an old copy of an active theme, an inactive theme, a link to a deleted theme, and files not added by Phyxo
        $this->fs->dumpFile($this->publicDir . '/child/old.css', 'old');
        $this->fs->symlink('../../themes/inactive/build', $this->publicDir . '/inactive');
        $this->fs->dumpFile($this->publicDir . '/copied/theme.css', 'copied');
        $this->fs->symlink('../../themes/deleted/build', $this->publicDir . '/deleted');
        $this->fs->dumpFile($this->publicDir . '/custom/custom.css', 'custom');

        $this->createThemeManager(['child'])->publishAssets();

        $this->assertSame(['child', 'custom', 'parent'], array_values(array_diff((array) scandir($this->publicDir), ['.', '..'])));
        $this->assertStringEqualsFile($this->publicDir . '/child/theme.css', 'child');
        $this->assertFileDoesNotExist($this->publicDir . '/child/old.css');
        $this->assertStringEqualsFile($this->publicDir . '/parent/theme.css', 'parent');
        $this->assertFileExists($this->themesDir . '/inactive/build/theme.css');
        $this->assertFileExists($this->themesDir . '/copied/build/theme.css');
    }

    public function testAThemeWithoutAssetsIsIgnored(): void
    {
        $this->fs->remove($this->themesDir . '/parent/build');

        $this->createThemeManager(['parent'])->publishAssets();

        $this->assertFileDoesNotExist($this->publicDir . '/parent');
    }

    public function testAnIdCannotGoOutOfTheDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->createPublisher()->publish('../themes/parent');
    }

    private function createPublisher(): ThemeAssetsPublisher
    {
        return new ThemeAssetsPublisher(new DirectoryManager($this->fs), $this->fs, $this->themesDir, $this->publicDir);
    }

    /**
     * @param list<string> $activeThemes
     */
    private function createThemeManager(array $activeThemes): ThemeManager
    {
        $themeRepository = $this->prophesize(ThemeRepository::class);
        $themeRepository->findAll()->willReturn(array_map(static fn (string $id): Theme => new Theme()->setId($id), $activeThemes));
        $userMapper = $this->prophesize(UserMapper::class)->reveal();

        return new ThemeManager(
            new Themes($themeRepository->reveal(), $userMapper, $this->themesDir),
            $userMapper,
            $this->prophesize(UserInfosRepository::class)->reveal(),
            $this->createPublisher(),
            $this->prophesize(EntityManagerInterface::class)->reveal(),
            $this->prophesize(Conf::class)->reveal(),
        );
    }
}
