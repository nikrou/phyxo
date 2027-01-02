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

namespace App\Security;

use App\Entity\ApiToken;
use App\Entity\User;
use App\Enum\ApiTokenScope;
use App\Repository\ApiTokenRepository;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Tokens look like "phyxo_<64 hex chars>".
 */
class ApiTokenManager
{
    public const string TOKEN_PREFIX = 'phyxo_';

    /**
     * last_used_at is written at most once per interval, to avoid a database write on every API call.
     */
    private const int LAST_USED_REFRESH_SECONDS = 60;

    public function __construct(
        private readonly ApiTokenRepository $apiTokenRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param array<ApiTokenScope> $scopes
     *
     * @return array{0: ApiToken, 1: string}
     */
    public function create(User $user, string $name, ?DateTimeImmutable $expiresAt = null, array $scopes = [ApiTokenScope::READ]): array
    {
        $plainToken = self::TOKEN_PREFIX . bin2hex(random_bytes(32));
        $apiToken = new ApiToken($user, $name, self::hash($plainToken), $this->clock->now(), $expiresAt, $scopes);
        $this->apiTokenRepository->save($apiToken);

        return [$apiToken, $plainToken];
    }

    public function findValidToken(string $plainToken): ?ApiToken
    {
        if (!str_starts_with($plainToken, self::TOKEN_PREFIX)) {
            return null;
        }

        $apiToken = $this->apiTokenRepository->findOneByHash(self::hash($plainToken));
        $now = $this->clock->now();
        if (!$apiToken instanceof ApiToken || $apiToken->isExpired($now)) {
            return null;
        }

        $lastUsedAt = $apiToken->getLastUsedAt();
        if (!$lastUsedAt instanceof DateTimeImmutable || $now->getTimestamp() - $lastUsedAt->getTimestamp() >= self::LAST_USED_REFRESH_SECONDS) {
            $apiToken->setLastUsedAt($now);
            $this->apiTokenRepository->save($apiToken);
        }

        return $apiToken;
    }

    public function revoke(ApiToken $apiToken): void
    {
        $this->apiTokenRepository->remove($apiToken);
    }

    public static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
