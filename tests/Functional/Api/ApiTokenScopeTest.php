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

use App\Enum\ApiTokenScope;
use App\Enum\UserStatusType;
use App\Tests\Factory\ImageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

class ApiTokenScopeTest extends ApiTestCase
{
    private const string PUBLIC_READ = 'public read';
    private const string PUBLIC_WRITE = 'public write';
    private const string ADMIN_READ = 'admin read';
    private const string ADMIN_WRITE = 'admin write';

    /**
     * @param list<ApiTokenScope> $scopes
     * @param list<string>        $allowedRequests
     */
    #[DataProvider('scopes')]
    public function testScopesLimitTheRequestsOfAnAdministrator(array $scopes, array $allowedRequests): void
    {
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        [, $plainToken] = $this->createApiToken($admin, scopes: $scopes);
        [$tokenToRevoke] = $this->createApiToken($admin, 'to revoke');
        $imageId = ImageFactory::createOne()->getId();

        $requests = [
            self::PUBLIC_READ => ['GET', '/api/me', []],
            self::PUBLIC_WRITE => ['DELETE', sprintf('/api/me/tokens/%d', $tokenToRevoke->getId()), []],
            self::ADMIN_READ => ['GET', '/api/admin/users', []],
            self::ADMIN_WRITE => ['POST', '/api/admin/caddie/images', ['json' => ['imageIds' => [$imageId]]]],
        ];

        foreach ($requests as $name => [$method, $url, $options]) {
            $status = static::createClient()->request($method, $url, ['auth_bearer' => $plainToken] + $options)->getStatusCode();
            if (in_array($name, $allowedRequests, true)) {
                $this->assertContains($status, [Response::HTTP_OK, Response::HTTP_NO_CONTENT], $name);
            } else {
                $this->assertSame(Response::HTTP_FORBIDDEN, $status, $name);
            }
        }
    }

    /**
     * @return iterable<string, array{list<ApiTokenScope>, list<string>}>
     */
    public static function scopes(): iterable
    {
        yield 'read' => [[ApiTokenScope::READ], [self::PUBLIC_READ]];
        yield 'write' => [[ApiTokenScope::WRITE], [self::PUBLIC_WRITE]];
        yield 'read, write' => [[ApiTokenScope::READ, ApiTokenScope::WRITE], [self::PUBLIC_READ, self::PUBLIC_WRITE]];
        yield 'read, admin' => [[ApiTokenScope::READ, ApiTokenScope::ADMIN], [self::PUBLIC_READ, self::ADMIN_READ]];
        yield 'write, admin' => [[ApiTokenScope::WRITE, ApiTokenScope::ADMIN], [self::PUBLIC_WRITE, self::ADMIN_WRITE]];
        yield 'all' => [ApiTokenScope::cases(), [self::PUBLIC_READ, self::PUBLIC_WRITE, self::ADMIN_READ, self::ADMIN_WRITE]];
    }

    public function testMissingScopesAreNamed(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN), scopes: [ApiTokenScope::READ]);

        static::createClient()->request('POST', '/api/admin/caddie/images', ['auth_bearer' => $plainToken, 'json' => ['imageIds' => []]]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertResponseHeaderSame('www-authenticate', 'Bearer error="insufficient_scope", scope="write admin"');
        $this->assertJsonContains(['detail' => 'This API token lacks the scope needed by this request: write admin.']);
    }

    public function testEncodedPathDoesNotAvoidTheAdminScope(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN), scopes: [ApiTokenScope::READ]);

        // the API client would decode the path before sending it
        $browser = static::createClient()->getKernelBrowser();
        $browser->request('GET', '/api/%61dmin/users', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $plainToken]);

        $this->assertSame('/api/%61dmin/users', $browser->getRequest()->getPathInfo());
        $this->assertSame(Response::HTTP_FORBIDDEN, $browser->getResponse()->getStatusCode());
    }

    public function testAdminScopeDoesNotGiveRightsToItsOwner(): void
    {
        [, $plainToken] = $this->createApiToken($this->createUser('john'), scopes: ApiTokenScope::cases());

        static::createClient()->request('GET', '/api/admin/users', ['auth_bearer' => $plainToken]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
