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
use App\Enum\UserStatusType;
use App\Repository\ApiTokenRepository;
use App\Tests\Factory\ImageFactory;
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

    public function testSessionWritesNeedThePhyxoHeader(): void
    {
        $user = $this->createUser('admin', UserStatusType::ADMIN);
        [, $plainToken] = $this->createApiToken($user);
        $client = static::createClient();
        $client->loginUser($user);

        // a form of another site can make the browser post with the session cookie, not add a header
        $client->request('POST', '/api/me/tokens', ['json' => ['name' => 'forged']]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertJsonContains(['detail' => 'A request that sends cookies must send the header "X-Requested-With: phyxo".']);

        $client->request('POST', '/api/me/tokens', ['headers' => ['X-Requested-With' => 'other'], 'json' => ['name' => 'forged']]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('GET', '/api/me/tokens');
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['totalItems' => 1]);

        $client->request('POST', '/api/me/tokens', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['name' => 'from the admin']]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // a Bearer token cannot be forged by another site, even when the request also carries cookies
        $client->request('POST', '/api/admin/caddie/images', ['auth_bearer' => $plainToken, 'json' => ['imageIds' => [ImageFactory::createOne()->getId()]]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testEncodedPathDoesNotAvoidThePhyxoHeader(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        // the API client would decode the path before sending it
        $browser = $client->getKernelBrowser();
        $browser->request('POST', '/%61pi/me/tokens', server: ['CONTENT_TYPE' => 'application/json'], content: '{"name": "forged"}');

        $this->assertSame('/%61pi/me/tokens', $browser->getRequest()->getPathInfo());
        $this->assertSame(Response::HTTP_FORBIDDEN, $browser->getResponse()->getStatusCode());
    }

    public function testBearerTokenIsReadOnAnEncodedPath(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser('john'));

        $browser = static::createClient()->getKernelBrowser();
        $browser->request('GET', '/%61pi/me', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $plainToken]);

        $this->assertSame(Response::HTTP_OK, $browser->getResponse()->getStatusCode());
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
        $this->getEntityManager()->clear();
        /** @var ApiTokenRepository $apiTokenRepository */
        $apiTokenRepository = static::getContainer()->get(ApiTokenRepository::class);

        $reloaded = $apiTokenRepository->find($apiToken->getId());
        $this->assertInstanceOf(ApiToken::class, $reloaded);

        return $reloaded;
    }
}
