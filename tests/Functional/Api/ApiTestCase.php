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

namespace App\Tests\Functional\Api;

use ApiPlatform\Test\ApiTestCase as BaseApiTestCase;
use App\Entity\ApiToken;
use App\Entity\User;
use App\Enum\ApiTokenScope;
use App\Enum\ConfEnum;
use App\Security\ApiTokenManager;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTimeImmutable;
use Phyxo\Conf;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

abstract class ApiTestCase extends BaseApiTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;
    /** Requests authenticated by the session cookie need it to change anything (ApiSessionWriteSubscriber). */
    protected const array SESSION_WRITE_HEADERS = ['X-Requested-With' => 'phyxo'];

    protected static ?bool $alwaysBootKernel = true;

    /**
     * @param array<ApiTokenScope> $scopes
     *
     * @return array{0: ApiToken, 1: string}
     */
    protected function createApiToken(User $user, string $name = 'test', ?DateTimeImmutable $expiresAt = null, array $scopes = [ApiTokenScope::READ, ApiTokenScope::WRITE, ApiTokenScope::ADMIN]): array
    {
        /** @var ApiTokenManager $apiTokenManager */
        $apiTokenManager = static::getContainer()->get(ApiTokenManager::class);

        return $apiTokenManager->create($user, $name, $expiresAt, $scopes);
    }

    /**
     * In database: each request of the client boots a new kernel.
     */
    protected function setConf(string $param, mixed $value, ConfEnum $type = ConfEnum::BOOLEAN): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam($param, $value, $type);
    }

    /**
     * PATCH bodies are sent as merge-patch, the format API Platform expects.
     *
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    protected function jsonRequest(string $method, string $url, ?string $token, ?array $body = null): array
    {
        $options = [];
        if ($token !== null) {
            $options['auth_bearer'] = $token;
        }

        if ($body !== null) {
            $options['json'] = $body;
            if ($method === 'PATCH') {
                $options['headers'] = ['Content-Type' => 'application/merge-patch+json'];
            }
        }

        $response = static::createClient()->request($method, $url, $options);

        return $response->getStatusCode() === 204 ? [] : $response->toArray(false);
    }
}
