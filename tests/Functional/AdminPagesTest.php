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

namespace App\Tests\Functional;

use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use App\Update\UpdateCheckCache;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Every page of the admin area that needs no parameter is displayed to a webmaster without error.
 */
class AdminPagesTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private const array EXTERNAL_SITE_ROUTES = [
        'admin_plugins_new', 'admin_plugins_update', 'admin_themes_new', 'admin_themes_update',
        'admin_languages_new', 'admin_languages_update', 'admin_update', 'admin_update_extensions',
    ];

    public function testAdminPagesAreDisplayed(): void
    {
        $client = $this->createWebmasterClient();

        $router = static::getContainer()->get(RouterInterface::class);
        $urls = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin') || in_array($name, self::EXTERNAL_SITE_ROUTES, true)) {
                continue;
            }
            if ($route->getMethods() !== [] && !in_array('GET', $route->getMethods(), true)) {
                continue;
            }
            $compiled = $route->compile();
            if (array_diff($compiled->getPathVariables(), array_keys($route->getDefaults())) !== []) {
                continue;
            }

            $urls[$name] = $router->generate($name);
        }

        $this->assertNotEmpty($urls);
        foreach ($urls as $name => $url) {
            $client->request('GET', $url);
            $status = $client->getResponse()->getStatusCode();
            $this->assertTrue($status < 400, sprintf('%s (%s): HTTP %d', $name, $url, $status));
        }
    }

    public function testApiPageDescribesTheRestApi(): void
    {
        $client = $this->createWebmasterClient();

        $crawler = $client->request('GET', '/admin/api');
        $this->assertResponseIsSuccessful();
        $openapiUrl = $crawler->filter('#api-reference')->attr('data-openapi-url');
        $this->assertSame('/api/docs.jsonopenapi', $openapiUrl);
        // absolute: Scalar would resolve a relative server against /admin/api
        $this->assertSame('http://localhost', $crawler->filter('#api-reference')->attr('data-server-url'));

        $client->request('GET', $openapiUrl, server: ['HTTP_ACCEPT' => 'application/vnd.openapi+json']);
        $this->assertResponseIsSuccessful();
        $description = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($description);
        $this->assertArrayHasKey('/api/me', $description['paths']);
    }

    public function testApiPlatformDocumentationPageIsDisabled(): void
    {
        $client = static::createClient();

        $client->request('GET', '/api/docs', server: ['HTTP_ACCEPT' => 'text/html']);

        $this->assertStringNotContainsString('swagger', strtolower((string) $client->getResponse()->getContent()));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function externalSiteStates(): iterable
    {
        yield 'site answers' => [true];
        yield 'site unreachable' => [false];
    }

    #[DataProvider('externalSiteStates')]
    public function testExternalSitePagesAreDisplayed(bool $siteAnswers): void
    {
        $client = $this->createWebmasterClient();
        // a reboot would build a new container, without the mocked client
        $client->disableReboot();
        static::getContainer()->set('http_client', new MockHttpClient(
            fn (string $method, string $url): MockResponse => $siteAnswers ? $this->externalSiteResponse($url) : new MockResponse('', ['http_code' => 500])
        ));
        static::getContainer()->get(UpdateCheckCache::class)->invalidate();

        $router = static::getContainer()->get(RouterInterface::class);
        foreach (self::EXTERNAL_SITE_ROUTES as $name) {
            $url = $router->generate($name);
            $client->request('GET', $url);
            $status = $client->getResponse()->getStatusCode();
            $this->assertSame(200, $status, sprintf('%s (%s): HTTP %d', $name, $url, $status));
            if (str_ends_with($name, '_new')) {
                $this->assertSame($siteAnswers, str_contains((string) $client->getResponse()->getContent(), 'An extension'), $name);
            }
        }
    }

    private function externalSiteResponse(string $url): MockResponse
    {
        if (str_contains($url, '/api/get_version_list.php')) {
            return new JsonMockResponse([['id' => '2', 'name' => '6.0.0'], ['id' => '1', 'name' => '5.0.0']]);
        }

        if (str_contains($url, '/api/get_revision_list.php')) {
            // named like a language package ("<Language> [<COUNTRY>]"), so that the languages page lists it too
            return new JsonMockResponse([[
                'revision_id' => '10', 'revision_name' => '1.0.0', 'revision_description' => 'First release',
                'revision_date' => '2026-12-18 16:05:25', 'extension_id' => '1', 'extension_name' => 'An extension [EX]',
                'extension_description' => "A description\non two lines", 'author_name' => 'Author',
                'extension_nb_downloads' => '3', 'download_url' => 'https://ext.example.org/download.php?rid=10',
            ]]);
        }

        // update_url: no version of Phyxo, so that the update page does not enter the update mode
        return new JsonMockResponse([]);
    }

    private function createWebmasterClient(): KernelBrowser
    {
        $client = static::createClient();
        $client->catchExceptions(false);

        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $entityManager->flush();
        $this->insertInstallationConfiguration($entityManager->getConnection());

        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();
        $admin = UserFactory::new(['username' => 'admin'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::WEBMASTER])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_WEBMASTER'))
            ->create();
        $client->loginUser($admin);

        return $client;
    }

    /**
     * The configuration the installer inserts, without which some pages cannot be displayed.
     */
    private function insertInstallationConfiguration(Connection $connection): void
    {
        $prefix = $_SERVER['DATABASE_PREFIX'] ?? 'phyxo_';
        $sql = (string) file_get_contents(static::getContainer()->getParameter('kernel.project_dir') . '/install/config.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map(trim(...), explode(";\n", (string) $sql))) as $query) {
            $connection->executeStatement(str_replace('phyxo_', $prefix, rtrim($query, ';')));
        }
    }
}
