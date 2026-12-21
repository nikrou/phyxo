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

namespace App\Services;

use App\Exception\InvalidUploadException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Puts together a file sent in several requests, each smaller than the upload limits of PHP. The parts of one
 * file are named after the user and an id chosen by the client, so that two users or two files never mix.
 */
final readonly class UploadChunkBuffer
{
    public const int MAX_CHUNKS = 10000;

    private const string UPLOAD_ID_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    // a file whose upload stopped halfway is removed when another upload starts this long after
    private const int ABANDONED_AFTER = 86400;

    private Filesystem $filesystem;

    public function __construct(#[Autowire('%upload_dir%')] private string $uploadDir)
    {
        $this->filesystem = new Filesystem();
    }

    /**
     * @return string|null the path of the whole file once its last chunk is added
     *
     * @throws InvalidUploadException
     */
    public function append(int $userId, string $uploadId, int $chunk, int $chunks, string $chunkPath): ?string
    {
        if (preg_match(self::UPLOAD_ID_PATTERN, $uploadId) !== 1) {
            throw new InvalidUploadException('The upload id must be 1 to 64 letters, digits, "-" or "_".');
        }

        if ($chunks < 1 || $chunks > self::MAX_CHUNKS || $chunk < 0 || $chunk >= $chunks) {
            throw new InvalidUploadException(sprintf('The chunk must be between 0 and the number of chunks minus one, at most %d chunks.', self::MAX_CHUNKS));
        }

        $partPath = $this->partPath($userId, $uploadId);
        $nextChunkPath = $partPath . '.next';

        if ($chunk === 0) {
            $this->removeAbandonedParts();
            $this->filesystem->mkdir(dirname($partPath));
            $this->filesystem->remove([$partPath, $nextChunkPath]);
        } elseif (!is_file($nextChunkPath) || (int) file_get_contents($nextChunkPath) !== $chunk) {
            throw new InvalidUploadException(sprintf('Chunk %d was not expected: chunks must be sent in order, from 0.', $chunk));
        }

        $this->filesystem->appendToFile($partPath, $this->filesystem->readFile($chunkPath));

        if ($chunk < $chunks - 1) {
            $this->filesystem->dumpFile($nextChunkPath, (string) ($chunk + 1));

            return null;
        }

        $this->filesystem->remove($nextChunkPath);

        return $partPath;
    }

    public function remove(int $userId, string $uploadId): void
    {
        if (preg_match(self::UPLOAD_ID_PATTERN, $uploadId) === 1) {
            $partPath = $this->partPath($userId, $uploadId);
            $this->filesystem->remove([$partPath, $partPath . '.next']);
        }
    }

    private function partPath(int $userId, string $uploadId): string
    {
        return sprintf('%s/buffer/chunks-%s.part', $this->uploadDir, hash('sha256', $userId . ':' . $uploadId));
    }

    private function removeAbandonedParts(): void
    {
        foreach (glob($this->uploadDir . '/buffer/chunks-*') ?: [] as $path) {
            $modified = filemtime($path);
            if ($modified !== false && $modified < time() - self::ABANDONED_AFTER) {
                $this->filesystem->remove($path);
            }
        }
    }
}
