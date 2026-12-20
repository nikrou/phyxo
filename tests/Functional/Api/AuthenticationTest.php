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

use App\Entity\ApiToken;
use App\Repository\ApiTokenRepository;
use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Response;

class AuthenticationTest extends ApiTestCase
{
    public function testAnonymousRequestToProtectedResourceGetsUnauthorizedInsteadOfRedirect(): void
    {
        $this->createUser();

        static::createClient()->request('GET', '/api/me');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        $this->assertResponseHeaderSame('www-authenticate', 'Bearer');
    }

    public function testSessionAuthentication(): void
    {
        $user = $this->createUser('john');
        $client = static::createClient();
        $client->loginUser($user);

        $client->request('GET', '/api/me');

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['id' => $user->getId(), 'username' => 'john', 'status' => 'normal']);
    }

    public function testBearerTokenAuthenticationIsStateless(): void
    {
        $user = $this->createUser('john');
        [, $plainToken] = $this->createApiToken($user);

        $response = static::createClient()->request('GET', '/api/me', ['auth_bearer' => $plainToken]);

        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['username' => 'john']);
        $this->assertArrayNotHasKey('set-cookie', $response->getHeaders(false));
    }

    public function testBearerTokenUsageIsRecorded(): void
    {
        [$apiToken, $plainToken] = $this->createApiToken($this->createUser());
        $this->assertNull($apiToken->getLastUsedAt());

        static::createClient()->request('GET', '/api/me', ['auth_bearer' => $plainToken]);
        $this->assertResponseIsSuccessful();

        $this->assertInstanceOf(DateTimeImmutable::class, $this->reloadApiToken($apiToken)->getLastUsedAt());
    }

    public function testUnknownBearerTokenIsRejected(): void
    {
        $this->createApiToken($this->createUser());

        static::createClient()->request('GET', '/api/me', ['auth_bearer' => 'phyxo_' . str_repeat('0', 64)]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testExpiredBearerTokenIsRejected(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser(), 'expired', new DateTimeImmutable('-1 minute'));

        static::createClient()->request('GET', '/api/me', ['auth_bearer' => $plainToken]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testInvalidBearerTokenIsRejectedEvenOnPublicResource(): void
    {
        $this->createUser();

        // a wrong token must never silently degrade to anonymous access
        static::createClient()->request('GET', '/api/docs.jsonopenapi', ['auth_bearer' => 'phyxo_wrong']);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    private function reloadApiToken(ApiToken $apiToken): ApiToken
    {
        /** @var ApiTokenRepository $apiTokenRepository */
        $apiTokenRepository = static::getContainer()->get(ApiTokenRepository::class);
        $apiTokenRepository->getEntityManager()->clear();

        $reloaded = $apiTokenRepository->find($apiToken->getId());
        $this->assertInstanceOf(ApiToken::class, $reloaded);

        return $reloaded;
    }
}
