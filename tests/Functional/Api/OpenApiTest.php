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

use App\OpenApi\OpenApiFactory;

class OpenApiTest extends ApiTestCase
{
    private const array OPERATION_METHODS = ['get', 'put', 'post', 'delete', 'patch'];

    public function testEveryTagIsInAGroupOfTheNavigation(): void
    {
        $openApi = $this->getOpenApi();

        $tags = [];
        foreach ($openApi['tags'] as $tag) {
            $tags[$tag['name']] = $tag;
        }

        $this->assertArrayHasKey('Gallery', $tags);
        $this->assertArrayHasKey('Administration', $tags);
        $this->assertSame(['summary' => 'Albums', 'parent' => 'Administration'], array_intersect_key($tags['AdminAlbum'], ['summary' => true, 'parent' => true]));

        foreach ($this->getOperations($openApi) as $name => $operation) {
            foreach ($operation['tags'] as $tagName) {
                $this->assertArrayHasKey('parent', $tags[$tagName] ?? [], sprintf('Tag "%s" of %s is missing from ' . OpenApiFactory::class . '::GROUPS.', $tagName, $name));
            }
        }
    }

    public function testEveryOperationHasItsOwnSummary(): void
    {
        foreach ($this->getOperations($this->getOpenApi()) as $name => $operation) {
            // the summaries API Platform generates, like "Retrieves a AdminAlbum resource."
            $this->assertDoesNotMatchRegularExpression('`^(Retrieves|Creates|Updates|Removes|Replaces) (a|an|the) .* resources?\.$`', $operation['summary'], $name);
        }
    }

    public function testDescriptionOfAnOperationIsNotItsSummaryRepeated(): void
    {
        $paths = $this->getOpenApi()['paths'];

        $this->assertSame('List albums', $paths['/api/admin/albums']['get']['summary']);
        $this->assertSame('Lists all the albums, in the gallery order.', $paths['/api/admin/albums']['get']['description']);
        $this->assertSame('Get an album', $paths['/api/admin/albums/{id}']['get']['summary']);
        $this->assertSame('', $paths['/api/admin/albums/{id}']['get']['description']);
    }

    public function testOperationsOfTheAdministrationHaveTheAdminBadge(): void
    {
        $paths = $this->getOpenApi()['paths'];
        $adminBadges = [['label' => 'Admin', 'color' => 'red']];

        $this->assertSame($adminBadges, $paths['/api/admin/albums']['get']['x-badges'] ?? null);
        // admin only, outside /api/admin
        $this->assertSame($adminBadges, $paths['/api/infos']['get']['x-badges'] ?? null);
        $this->assertArrayNotHasKey('x-badges', $paths['/api/albums']['get']);
    }

    /**
     * @return array<string, mixed>
     */
    private function getOpenApi(): array
    {
        $response = static::createClient()->request('GET', '/api/docs.jsonopenapi', ['headers' => ['Accept' => 'application/vnd.openapi+json']]);
        $this->assertResponseIsSuccessful();

        return $response->toArray();
    }

    /**
     * @param array<string, mixed> $openApi
     *
     * @return array<string, array{summary: string, tags: list<string>}>
     */
    private function getOperations(array $openApi): array
    {
        $operations = [];
        foreach ($openApi['paths'] as $path => $pathItem) {
            foreach (self::OPERATION_METHODS as $method) {
                if (isset($pathItem[$method])) {
                    $operations[strtoupper($method) . ' ' . $path] = $pathItem[$method];
                }
            }
        }

        return $operations;
    }
}
