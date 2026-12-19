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

use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Answers are kept for a day, so as not to overload the extensions site and update_url.
 */
class UpdateCheckCache
{
    private const string TAG = 'phyxo_update_check';
    private const int LIFETIME = 86400;

    public function __construct(private readonly TagAwareCacheInterface $cache)
    {
    }

    /**
     * @param array<string, mixed>     $query
     * @param callable(): array<mixed> $fetch
     *
     * @return array<mixed>
     */
    public function get(string $url, array $query, callable $fetch): array
    {
        $key = 'update_check_' . hash('xxh128', $url . '?' . http_build_query($query));

        return $this->cache->get($key, function (ItemInterface $item) use ($fetch): array {
            $item->expiresAfter(self::LIFETIME);
            $item->tag(self::TAG);

            return $fetch();
        });
    }

    public function invalidate(): void
    {
        $this->cache->invalidateTags([self::TAG]);
    }
}
