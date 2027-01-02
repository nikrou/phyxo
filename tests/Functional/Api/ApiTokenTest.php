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
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;

class ApiTokenTest extends ApiTestCase
{
    public function testUserCanCreateTokenWithSessionAndUseIt(): void
    {
        $user = $this->createUser('john');
        $client = static::createClient();
        $client->loginUser($user);

        $response = $client->request('POST', '/api/me/tokens', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['name' => 'my script', 'expiresAt' => '+1 week']]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonContains(['name' => 'my script']);
        $data = $response->toArray();
        $this->assertIsString($data['token']);
        $this->assertStringStartsWith('phyxo_', $data['token']);
        $this->assertNotNull($data['expiresAt']);

        // the plain token is not stored
        /** @var ApiTokenRepository $apiTokenRepository */
        $apiTokenRepository = static::getContainer()->get(ApiTokenRepository::class);
        $apiToken = $apiTokenRepository->find($data['id']);
        $this->assertInstanceOf(ApiToken::class, $apiToken);
        $this->assertNotSame($data['token'], $apiToken->getTokenHash());

        static::createClient()->request('GET', '/api/me', ['auth_bearer' => $data['token']]);
        $this->assertResponseIsSuccessful();
        $this->assertJsonContains(['username' => 'john']);
    }

    public function testTokenCannotBeCreatedWithAToken(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser());

        static::createClient()->request('POST', '/api/me/tokens', ['auth_bearer' => $plainToken, 'json' => ['name' => 'other']]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testTokenCreationIsValidated(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('POST', '/api/me/tokens', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['name' => '', 'expiresAt' => '-1 day']]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'name'], ['propertyPath' => 'expiresAt']]]);
    }

    public function testTokenCanOnlyReadByDefault(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('POST', '/api/me/tokens', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['name' => 'default']]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertJsonContains(['scopes' => ['read']]);
    }

    public function testScopesAreChosenAtCreation(): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('POST', '/api/me/tokens', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['name' => 'all', 'scopes' => ['admin', 'write', 'read', 'read']]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $response = $client->request('GET', '/api/me/tokens');
        $this->assertSame(['read', 'write', 'admin'], $response->toArray()['member'][0]['scopes']);
    }

    /**
     * @param string[] $scopes
     */
    #[TestWith([[]])]
    #[TestWith([['read', 'delete']])]
    #[TestWith([['admin']])]
    public function testScopesAreValidated(array $scopes): void
    {
        $client = static::createClient();
        $client->loginUser($this->createUser());

        $client->request('POST', '/api/me/tokens', ['headers' => self::SESSION_WRITE_HEADERS, 'json' => ['name' => 'wrong', 'scopes' => $scopes]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'scopes']]]);
    }

    public function testListOnlyShowsOwnTokensWithoutTheirValue(): void
    {
        $john = $this->createUser('john');
        $this->createApiToken($john, 'first');
        $this->createApiToken($this->createUser('jane'), 'not mine');
        $client = static::createClient();
        $client->loginUser($john);

        $response = $client->request('GET', '/api/me/tokens');

        $this->assertResponseIsSuccessful();
        $members = $response->toArray()['member'];
        $this->assertCount(1, $members);
        $this->assertSame('first', $members[0]['name']);
        $this->assertNull($members[0]['token']);
    }

    public function testUserCannotReadOrRevokeTokenOfAnotherUser(): void
    {
        [$janeToken] = $this->createApiToken($this->createUser('jane'));
        $client = static::createClient();
        $client->loginUser($this->createUser('john'));

        $client->request('GET', sprintf('/api/me/tokens/%d', $janeToken->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('DELETE', sprintf('/api/me/tokens/%d', $janeToken->getId()), ['headers' => self::SESSION_WRITE_HEADERS]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testRevokedTokenCanNoLongerAuthenticate(): void
    {
        $user = $this->createUser();
        [$apiToken, $plainToken] = $this->createApiToken($user);
        $client = static::createClient();
        $client->loginUser($user);

        $client->request('DELETE', sprintf('/api/me/tokens/%d', $apiToken->getId()), ['headers' => self::SESSION_WRITE_HEADERS]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        static::createClient()->request('GET', '/api/me', ['auth_bearer' => $plainToken]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testAnonymousCannotListTokens(): void
    {
        $this->createUser();

        static::createClient()->request('GET', '/api/me/tokens');

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
