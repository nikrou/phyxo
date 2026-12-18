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
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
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

    /**
     * Pages that call external services (extensions and versions sites) or change something when displayed.
     */
    private const array SKIPPED_ROUTES = [
        'admin_plugins_new', 'admin_plugins_update', 'admin_themes_new', 'admin_themes_update',
        'admin_languages_new', 'admin_languages_update', 'admin_update', 'admin_update_extensions',
    ];

    public function testAdminPagesAreDisplayed(): void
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

        $router = static::getContainer()->get(RouterInterface::class);
        $urls = [];
        foreach ($router->getRouteCollection()->all() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/admin') || in_array($name, self::SKIPPED_ROUTES, true)) {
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
