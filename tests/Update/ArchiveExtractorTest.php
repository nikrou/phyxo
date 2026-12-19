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
use App\Update\UpdateException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

class ArchiveExtractorTest extends TestCase
{
    private string $workspace;

    #[Override]
    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/phyxo_extractor_' . bin2hex(random_bytes(6));
        new Filesystem()->mkdir([$this->workspace . '/target', $this->workspace . '/archives']);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->workspace);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function backendProvider(): iterable
    {
        yield 'zip extension' => [true];
        yield 'PclZip' => [false];
    }

    #[DataProvider('backendProvider')]
    public function testExtractExtensionReplacesThePreviousDirectory(bool $useZipArchive): void
    {
        $extractor = $this->createExtractor($useZipArchive);
        new Filesystem()->dumpFile($this->workspace . '/target/MyPlugin/obsolete.php', 'old');

        $id = $extractor->extractExtension($this->archive([
            'MyPlugin/' => '',
            'MyPlugin/config.yaml' => "name: My plugin\nversion: 1.1.0\n",
            'MyPlugin/src/Feature.php' => '<?php',
        ]), 'config.yaml', $this->workspace . '/target');

        $this->assertSame('MyPlugin', $id);
        $this->assertStringEqualsFile($this->workspace . '/target/MyPlugin/config.yaml', "name: My plugin\nversion: 1.1.0\n");
        $this->assertFileExists($this->workspace . '/target/MyPlugin/src/Feature.php');
        $this->assertFileDoesNotExist($this->workspace . '/target/MyPlugin/obsolete.php');
        $this->assertSame(['MyPlugin'], $this->listDirectory($this->workspace . '/target'), 'no working directory is left');
    }

    #[DataProvider('backendProvider')]
    public function testExtractExtensionIgnoresFilesOutsideItsDirectory(bool $useZipArchive): void
    {
        $this->createExtractor($useZipArchive)->extractExtension($this->archive([
            'MyTheme/config.yaml' => 'name: My theme',
            '__MACOSX/MyTheme/._config.yaml' => 'x',
        ]), 'config.yaml', $this->workspace . '/target');

        $this->assertSame(['MyTheme'], $this->listDirectory($this->workspace . '/target'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafePathProvider(): iterable
    {
        yield 'parent directory' => ['MyPlugin/../../evil.php'];
        yield 'absolute path' => ['/tmp/evil.php'];
        yield 'windows drive' => ['C:/evil.php'];
        yield 'backslash' => ['MyPlugin\\..\\..\\evil.php'];
    }

    #[DataProvider('unsafePathProvider')]
    public function testArchiveWithAnUnsafePathIsRefused(string $path): void
    {
        foreach ([true, false] as $useZipArchive) {
            try {
                $this->createExtractor($useZipArchive)->extractExtension($this->archive([
                    'MyPlugin/config.yaml' => 'name: My plugin',
                    $path => 'evil',
                ]), 'config.yaml', $this->workspace . '/target');
                $this->fail('The archive must be refused.');
            } catch (UpdateException $exception) {
                $this->assertStringContainsString('invalid path', $exception->getMessage());
            }

            $this->assertSame([], $this->listDirectory($this->workspace . '/target'));
        }
    }

    public function testExtensionDirectoryMustBeAValidId(): void
    {
        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('not a valid extension id');

        $this->createExtractor(false)->extractExtension($this->archive(['my plugin/config.yaml' => '']), 'config.yaml', $this->workspace . '/target');
    }

    public function testArchiveWithoutMainFileIsRefused(): void
    {
        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('no directory holding config.yaml');

        $this->createExtractor(false)->extractExtension($this->archive(['config.yaml' => '', 'MyPlugin/README.md' => '']), 'config.yaml', $this->workspace . '/target');
    }

    public function testUpdateMustHoldTheSameExtension(): void
    {
        new Filesystem()->dumpFile($this->workspace . '/target/MyPlugin/config.yaml', 'old');

        try {
            $this->createExtractor(false)->extractExtension($this->archive(['OtherPlugin/config.yaml' => '']), 'config.yaml', $this->workspace . '/target', 'MyPlugin');
            $this->fail('The archive must be refused.');
        } catch (UpdateException $exception) {
            $this->assertStringContainsString('instead of MyPlugin', $exception->getMessage());
        }

        $this->assertSame(['MyPlugin'], $this->listDirectory($this->workspace . '/target'));
        $this->assertStringEqualsFile($this->workspace . '/target/MyPlugin/config.yaml', 'old');
    }

    #[DataProvider('backendProvider')]
    public function testExtractLanguageCopiesOnlyItsTranslationFiles(bool $useZipArchive): void
    {
        $languageId = $this->createExtractor($useZipArchive)->extractLanguage($this->archive([
            'de_DE/messages+intl-icu.de_DE.php' => '<?php return [];',
            'de_DE/admin+intl-icu.de_DE.php' => '<?php return [];',
            'de_DE/admin+intl-icu.fr_FR.php' => '<?php return [];',
            'de_DE/install.php' => '<?php',
            'de_DE/sub/messages+intl-icu.de_DE.php' => '<?php',
        ]), $this->workspace . '/target');

        $this->assertSame('de_DE', $languageId);
        $this->assertSame(['admin+intl-icu.de_DE.php', 'messages+intl-icu.de_DE.php'], $this->listDirectory($this->workspace . '/target'));
    }

    public function testLanguageIdMustBeValid(): void
    {
        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('not a valid language id');

        $this->createExtractor(false)->extractLanguage($this->archive(['messages+intl-icu.de-evil.php' => '']), $this->workspace . '/target');
    }

    public function testLanguageUpdateMustHoldTheSameLanguage(): void
    {
        $this->expectException(UpdateException::class);
        $this->expectExceptionMessageIsOrContains('instead of fr_FR');

        $this->createExtractor(false)->extractLanguage($this->archive(['messages+intl-icu.de_DE.php' => '']), $this->workspace . '/target', 'fr_FR');
    }

    public function testUnreadableArchiveIsRefused(): void
    {
        file_put_contents($this->workspace . '/archives/broken.zip', 'not a zip');

        foreach ([true, false] as $useZipArchive) {
            try {
                $this->createExtractor($useZipArchive)->listFiles($this->workspace . '/archives/broken.zip');
                $this->fail('The archive must be refused.');
            } catch (UpdateException $exception) {
                $this->assertSame('The archive cannot be read.', $exception->getMessage());
            }
        }
    }

    private function createExtractor(bool $useZipArchive): ArchiveExtractor
    {
        if ($useZipArchive && !class_exists(ZipArchive::class)) {
            $this->markTestSkipped('The zip extension is not loaded.');
        }

        return new ArchiveExtractor($useZipArchive);
    }

    /**
     * @param array<string, string> $files
     */
    private function archive(array $files): string
    {
        return ZipBuilder::create($this->workspace . '/archives/' . bin2hex(random_bytes(6)) . '.zip', $files);
    }

    /**
     * @return list<string>
     */
    private function listDirectory(string $directory): array
    {
        $entries = array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
        sort($entries);

        return $entries;
    }
}
