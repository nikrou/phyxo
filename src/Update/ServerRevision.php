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

final readonly class ServerRevision
{
    public function __construct(
        public int $extensionId,
        public string $extensionName,
        public string $extensionDescription,
        public int $revisionId,
        public string $revisionName,
        public string $revisionDescription,
        public string $revisionDate,
        public string $authorName,
        public int $downloads,
        public string $downloadUrl,
        public string $extensionUrl,
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data, string $pemUrl): self
    {
        $extensionId = self::toInt($data['extension_id'] ?? 0);

        return new self(
            extensionId: $extensionId,
            extensionName: self::toString($data['extension_name'] ?? ''),
            extensionDescription: trim(self::toString($data['extension_description'] ?? '')),
            revisionId: self::toInt($data['revision_id'] ?? 0),
            revisionName: self::toString($data['revision_name'] ?? ''),
            revisionDescription: trim(self::toString($data['revision_description'] ?? '')),
            revisionDate: self::toString($data['revision_date'] ?? ''),
            authorName: self::toString($data['author_name'] ?? ''),
            downloads: self::toInt($data['extension_nb_downloads'] ?? 0),
            downloadUrl: self::toString($data['download_url'] ?? ''),
            extensionUrl: $pemUrl . '/extension_view.php?eid=' . $extensionId,
        );
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function toString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
