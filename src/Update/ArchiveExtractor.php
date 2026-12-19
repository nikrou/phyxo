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

use PclZip;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;
use ZipArchive;

/**
 * An entry whose path could leave the target directory makes the whole archive refused.
 *
 * PclZip is used when the zip extension of PHP is not loaded: it is not required, and an installation upgraded from
 * Phyxo 5 may lack it.
 */
class ArchiveExtractor
{
    final public const string EXTENSION_ID_PATTERN = '/^[A-Za-z0-9_-]+$/';
    final public const string LANGUAGE_ID_PATTERN = '/^[a-z]{2}_[A-Z]{2}$/';

    private readonly Filesystem $fs;
    private readonly bool $useZipArchive;

    public function __construct(?bool $useZipArchive = null)
    {
        $this->fs = new Filesystem();
        $this->useZipArchive = $useZipArchive ?? class_exists(ZipArchive::class);
    }

    /**
     * The archive is made of one directory holding $mainFile, which replaces the directory of the extension.
     */
    public function extractExtension(string $archive, string $mainFile, string $targetDir, ?string $expectedId = null): string
    {
        $id = $this->findExtensionId($archive, $mainFile);

        if ($expectedId !== null && $id !== $expectedId) {
            throw new UpdateException(sprintf('The archive holds the extension %s instead of %s.', $id, $expectedId));
        }

        $workDir = $this->createWorkDir($targetDir);

        try {
            $this->extract($archive, $workDir, $id . '/');

            $destination = $targetDir . '/' . $id;
            $previous = $workDir . '/.previous';
            if (is_dir($destination)) {
                $this->fs->rename($destination, $previous);
            }

            try {
                $this->fs->rename($workDir . '/' . $id, $destination);
            } catch (Throwable $exception) {
                if (is_dir($previous)) {
                    $this->fs->rename($previous, $destination, true);
                }

                throw new UpdateException(sprintf('Cannot move the extension into %s.', $destination), 0, $exception);
            }
        } finally {
            $this->fs->remove($workDir);
        }

        return $id;
    }

    public function findExtensionId(string $archive, string $mainFile): string
    {
        foreach ($this->listFiles($archive) as $entry) {
            $parts = explode('/', $entry);
            if (count($parts) === 2 && $parts[1] === $mainFile) {
                if (!preg_match(self::EXTENSION_ID_PATTERN, $parts[0])) {
                    throw new UpdateException(sprintf('The directory of the archive (%s) is not a valid extension id.', $parts[0]));
                }

                return $parts[0];
            }
        }

        throw new UpdateException(sprintf('The archive has no directory holding %s.', $mainFile));
    }

    public function extractLanguage(string $archive, string $targetDir, ?string $expectedId = null): string
    {
        $entries = $this->listFiles($archive);
        $languageId = null;
        $directory = '';
        foreach ($entries as $entry) {
            if (preg_match('/^messages\+intl-icu\.([^.\/]+)\.php$/', basename($entry), $matches)) {
                $languageId = $matches[1];
                $directory = self::getDirectory($entry);
                break;
            }
        }

        if ($languageId === null) {
            throw new UpdateException('The archive has no messages translation file.');
        }

        if (!preg_match(self::LANGUAGE_ID_PATTERN, $languageId)) {
            throw new UpdateException(sprintf('The language of the archive (%s) is not a valid language id.', $languageId));
        }

        if ($expectedId !== null && $languageId !== $expectedId) {
            throw new UpdateException(sprintf('The archive holds the language %s instead of %s.', $languageId, $expectedId));
        }

        $files = array_values(array_filter(
            $entries,
            fn (string $entry): bool => self::getDirectory($entry) === $directory
                && preg_match('/^[a-z_]+\+intl-icu\.' . preg_quote($languageId, '/') . '\.php$/', basename($entry)) === 1
        ));

        $workDir = $this->createWorkDir($targetDir);

        try {
            $this->extract($archive, $workDir, $directory);
            foreach ($files as $file) {
                $this->fs->copy($workDir . '/' . $file, $targetDir . '/' . basename($file), true);
            }
        } finally {
            $this->fs->remove($workDir);
        }

        return $languageId;
    }

    /**
     * @return list<string>
     */
    public function listFiles(string $archive): array
    {
        $entries = [];
        foreach ($this->readIsDirectoryByPath($archive) as $name => $isDirectory) {
            if (!self::isSafePath($name)) {
                throw new UpdateException(sprintf('The archive holds an invalid path: %s', $name));
            }

            if (!$isDirectory) {
                $entries[] = $name;
            }
        }

        return $entries;
    }

    /**
     * @return array<string, bool>
     */
    private function readIsDirectoryByPath(string $archive): array
    {
        $names = [];
        if ($this->useZipArchive) {
            $zip = new ZipArchive();
            if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
                throw new UpdateException('The archive cannot be read.');
            }

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);
                $names[rtrim($name, '/')] = str_ends_with($name, '/');
            }
            $zip->close();

            return $names;
        }

        $list = new PclZip($archive)->listContent();
        if (!is_array($list)) {
            throw new UpdateException('The archive cannot be read.');
        }

        foreach ($list as $entry) {
            $name = is_array($entry) && isset($entry['stored_filename']) && is_string($entry['stored_filename']) ? $entry['stored_filename'] : '';
            $names[rtrim($name, '/')] = is_array($entry) && !empty($entry['folder']);
        }

        return $names;
    }

    public static function isSafePath(string $path): bool
    {
        if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/') || preg_match('/^[a-zA-Z]:/', $path)) {
            return false;
        }

        return !in_array('..', explode('/', $path), true);
    }

    public function extract(string $archive, string $directory, string $prefix = ''): void
    {
        $files = array_values(array_filter($this->listFiles($archive), fn (string $entry): bool => str_starts_with($entry, $prefix)));

        if ($this->useZipArchive) {
            $zip = new ZipArchive();
            if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
                throw new UpdateException('The archive cannot be read.');
            }

            $extracted = $files === [] || $zip->extractTo($directory, $files);
            $zip->close();
            if (!$extracted) {
                throw new UpdateException('Some files of the archive cannot be extracted.');
            }

            return;
        }

        $options = [PCLZIP_OPT_PATH, $directory, PCLZIP_OPT_EXTRACT_DIR_RESTRICTION, $directory];
        if ($prefix !== '') {
            $options[] = PCLZIP_OPT_BY_PREG;
            $options[] = '/^' . preg_quote($prefix, '/') . '/';
        }

        $results = new PclZip($archive)->extract(...$options);
        if (!is_array($results)) {
            throw new UpdateException('The archive cannot be extracted.');
        }

        foreach ($results as $result) {
            $status = is_array($result) ? ($result['status'] ?? '') : '';
            if (!in_array($status, ['ok', 'filtered', 'already_a_directory'], true)) {
                throw new UpdateException('Some files of the archive cannot be extracted.');
            }
        }
    }

    private static function getDirectory(string $path): string
    {
        $position = strrpos($path, '/');

        return $position === false ? '' : substr($path, 0, $position + 1);
    }

    private function createWorkDir(string $parentDir): string
    {
        $workDir = $parentDir . '/.phyxo-update-' . bin2hex(random_bytes(8));
        $this->fs->mkdir($workDir);

        return $workDir;
    }
}
