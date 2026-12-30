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

namespace App\Tests\Command;

use App\Command\AssetsInstallCommand;
use App\DataMapper\UserMapper;
use App\Entity\Theme;
use App\Repository\ThemeRepository;
use App\Repository\UserInfosRepository;
use App\Services\ThemeAssetsPublisher;
use App\Services\ThemeManager;
use App\Utils\DirectoryManager;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Phyxo\Theme\Themes;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

class AssetsInstallCommandTest extends TestCase
{
    use ProphecyTrait;

    private Filesystem $fs;
    private string $workspace;
    private string $published;

    #[Override]
    protected function setUp(): void
    {
        $this->fs = new Filesystem();
        $this->workspace = sys_get_temp_dir() . '/phyxo_assets_command_' . bin2hex(random_bytes(6));
        $this->published = $this->workspace . '/public/themes';
        $this->fs->mkdir($this->workspace . '/public');
        foreach (['first', 'second', 'inactive'] as $theme) {
            $this->fs->dumpFile($this->workspace . '/themes/' . $theme . '/config.yaml', "name: $theme\n");
            $this->fs->dumpFile($this->workspace . '/themes/' . $theme . '/build/theme.css', $theme);
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->fs->remove($this->workspace);
    }

    /**
     * @param array<string, bool> $options
     */
    #[TestWith([[], null])]
    #[TestWith([['--symlink' => true], '/themes/{theme}/build'])]
    #[TestWith([['--symlink' => true, '--relative' => true], '../../themes/{theme}/build/'])]
    public function testOnlyTheActiveThemesAreInstalledWithTheMethodAskedFor(array $options, ?string $link): void
    {
        $this->fs->dumpFile($this->published . '/inactive/theme.css', 'inactive');
        // already published with another method
        $this->fs->symlink($link === null ? '../../themes/first/build' : $this->workspace, $this->published . '/first');

        $tester = $this->createTester();
        $tester->execute($options);

        $tester->assertCommandIsSuccessful();
        $this->assertSame(['first', 'second'], array_map(basename(...), glob($this->published . '/*') ?: []));
        foreach (['first', 'second'] as $theme) {
            $this->assertStringEqualsFile($this->published . '/' . $theme . '/theme.css', $theme);
            $publicDir = $this->published . '/' . $theme;
            $this->assertSame($link === null ? null : str_replace('{theme}', $theme, $link), is_link($publicDir) ? str_replace($this->workspace, '', (string) readlink($publicDir)) : null);
        }
    }

    public function testARelativeLinkBecomesAbsoluteWhenAskedFor(): void
    {
        $this->fs->symlink('../../themes/first/build', $this->published . '/first');

        $this->createTester()->execute(['--symlink' => true]);

        $this->assertSame($this->workspace . '/themes/first/build', readlink($this->published . '/first'));
    }

    public function testAThemeGivenByNameIsInstalledAloneAndRemovesNothing(): void
    {
        $this->fs->dumpFile($this->published . '/first/theme.css', 'before');

        $tester = $this->createTester();
        $tester->execute(['target' => $this->workspace . '/public', 'theme' => 'inactive']);

        $tester->assertCommandIsSuccessful();
        $this->assertStringEqualsFile($this->published . '/inactive/theme.css', 'inactive');
        $this->assertStringEqualsFile($this->published . '/first/theme.css', 'before');
        $this->assertFileDoesNotExist($this->published . '/second');
    }

    private function createTester(): CommandTester
    {
        $themeRepository = $this->prophesize(ThemeRepository::class);
        $themeRepository->findAll()->willReturn([new Theme()->setId('first'), new Theme()->setId('second')]);
        $userMapper = $this->prophesize(UserMapper::class)->reveal();
        $themes = new Themes($themeRepository->reveal(), $userMapper, $this->workspace . '/themes');
        $publisher = new ThemeAssetsPublisher(new DirectoryManager($this->fs), $this->fs, $this->workspace . '/themes', $this->published);
        $themeManager = new ThemeManager(
            $themes,
            $userMapper,
            $this->prophesize(UserInfosRepository::class)->reveal(),
            $publisher,
            $this->prophesize(EntityManagerInterface::class)->reveal(),
            $this->prophesize(Conf::class)->reveal(),
        );

        return new CommandTester(new AssetsInstallCommand($this->workspace, $themes, $themeManager, $publisher));
    }
}
