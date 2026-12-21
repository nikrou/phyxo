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

namespace App\Tests\Functional\Api\Admin;

use ApiPlatform\Test\Client;
use App\Entity\Language;
use App\Entity\Plugin;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\ExtensionStateType;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use App\Update\UpdateCheckCache;
use Phyxo\Plugin\Plugins;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Never deletes nor replaces files: the themes and languages are those of the project, the plugins too except for the updates.
 */
class ExtensionTest extends ApiTestCase
{
    // plugins/ holds only the plugins shipped with Phyxo: a plugin of a developer would be missing on CI
    private const string PLUGINS_WITH_UPDATE_DIR = __DIR__ . '/../../../fixtures/extension-updates/plugins';

    private User $guest;
    private string $adminToken;
    private string $webmasterToken;

    protected function setUp(): void
    {
        $this->guest = $this->createUser('guest', UserStatusType::GUEST);
        $this->guest->getUserInfos()->setTheme('treflez');
        $this->guest->getUserInfos()->setLanguage('en_GB');
        [, $this->adminToken] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN));
        [, $this->webmasterToken] = $this->createApiToken($this->createUser('webmaster', UserStatusType::WEBMASTER));
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();
    }

    public function testPlugins(): void
    {
        $ghost = new Plugin();
        $ghost->setId('Ghost');
        $ghost->setVersion('1.0');
        $ghost->setState(ExtensionStateType::ACTIVE);
        $this->getEntityManager()->persist($ghost);
        $this->getEntityManager()->flush();

        $data = $this->jsonRequest('GET', '/api/admin/plugins', $this->adminToken);
        $this->assertResponseIsSuccessful();
        $states = array_column($data['member'], 'state', 'id');
        $this->assertSame('missing', $states['Ghost']);
        $this->assertSame('uninstalled', $states['LanguageSwitcher']);

        $url = '/api/admin/plugins/LanguageSwitcher';
        $this->jsonRequest('PATCH', $url, $this->adminToken, ['state' => 'active']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $data = $this->jsonRequest('PATCH', $url, $this->webmasterToken, ['state' => 'inactive']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('inactive', $data['state']);
        $this->assertSame('0.1.0', $data['installedVersion']);
        $this->assertSame('active', $this->jsonRequest('PATCH', $url, $this->webmasterToken, ['state' => 'active'])['state']);
        $this->assertSame('inactive', $this->jsonRequest('PATCH', $url, $this->webmasterToken, ['state' => 'inactive'])['state']);
        $this->assertSame('uninstalled', $this->jsonRequest('PATCH', $url, $this->webmasterToken, ['state' => 'uninstalled'])['state']);
        $this->jsonRequest('PATCH', $url, $this->webmasterToken, ['state' => 'broken']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        // a plugin whose files are gone can only be uninstalled
        $this->jsonRequest('PATCH', '/api/admin/plugins/Ghost', $this->webmasterToken, ['state' => 'active']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSame('uninstalled', $this->jsonRequest('PATCH', '/api/admin/plugins/Ghost', $this->webmasterToken, ['state' => 'uninstalled'])['state']);
        $this->jsonRequest('GET', '/api/admin/plugins/Ghost', $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        foreach (['%2E%2E', 'Unknown'] as $id) {
            $this->jsonRequest('PATCH', '/api/admin/plugins/' . $id, $this->webmasterToken, ['state' => 'active']);
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $id);
            $this->jsonRequest('DELETE', '/api/admin/plugins/' . $id, $this->webmasterToken);
            $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $id);
        }

        /** @var string $pluginsDir */
        $pluginsDir = static::getContainer()->getParameter('plugins_dir');
        $this->assertDirectoryExists($pluginsDir . '/LanguageSwitcher');
    }

    public function testThemes(): void
    {
        $this->getEntityManager()->persist(new Theme()->setId('ghost')->setName('Ghost'));
        $this->getEntityManager()->flush();

        $data = $this->jsonRequest('GET', '/api/admin/themes', $this->adminToken);
        $this->assertResponseIsSuccessful();
        $themes = array_column($data['member'], null, 'id');
        $this->assertTrue($themes['treflez']['active']);
        $this->assertTrue($themes['treflez']['isDefault']);
        $this->assertFalse($themes['treflez']['missing']);
        $this->assertTrue($themes['ghost']['missing']);

        $this->jsonRequest('PATCH', '/api/admin/themes/ghost', $this->adminToken, ['active' => false]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('PATCH', '/api/admin/themes/treflez', $this->webmasterToken, ['active' => false]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('DELETE', '/api/admin/themes/treflez', $this->webmasterToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('PATCH', '/api/admin/themes/unknown', $this->webmasterToken, ['isDefault' => true]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->jsonRequest('PATCH', '/api/admin/themes/treflez', $this->webmasterToken, ['isDefault' => false]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $data = $this->jsonRequest('PATCH', '/api/admin/themes/ghost', $this->webmasterToken, ['active' => false]);
        $this->assertResponseIsSuccessful();
        $this->assertFalse($data['active']);
        $this->jsonRequest('GET', '/api/admin/themes/ghost', $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->getEntityManager()->clear();
        $this->assertSame(['treflez'], array_map(static fn (Theme $theme): ?string => $theme->getId(), $this->getEntityManager()->getRepository(Theme::class)->findAll()));

        $this->getEntityManager()->persist(new Theme()->setId('ghost')->setName('Ghost'));
        $this->getEntityManager()->flush();
        $data = $this->jsonRequest('PATCH', '/api/admin/themes/ghost', $this->webmasterToken, ['isDefault' => true]);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($data['isDefault']);
        $this->getEntityManager()->clear();
        $this->assertSame('ghost', $this->getEntityManager()->getRepository(User::class)->find($this->guest->getId())?->getUserInfos()->getTheme());
    }

    public function testLanguages(): void
    {
        $data = $this->jsonRequest('GET', '/api/admin/languages', $this->adminToken);
        $this->assertResponseIsSuccessful();
        $languages = array_column($data['member'], null, 'id');
        $this->assertTrue($languages['en_GB']['active']);
        $this->assertTrue($languages['en_GB']['isDefault']);
        $this->assertFalse($languages['fr_FR']['active']);

        $this->jsonRequest('PATCH', '/api/admin/languages/fr_FR', $this->adminToken, ['active' => true]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('PATCH', '/api/admin/languages/fr_FR', $this->webmasterToken, ['isDefault' => true]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('PATCH', '/api/admin/languages/en_GB', $this->webmasterToken, ['active' => false]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        // deleting the default language would deactivate it first
        $this->jsonRequest('DELETE', '/api/admin/languages/en_GB', $this->webmasterToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $data = $this->jsonRequest('PATCH', '/api/admin/languages/fr_FR', $this->webmasterToken, ['active' => true, 'isDefault' => true]);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($data['active']);
        $this->assertTrue($data['isDefault']);
        $this->getEntityManager()->clear();
        $this->assertSame('fr_FR', $this->getEntityManager()->getRepository(User::class)->find($this->guest->getId())?->getUserInfos()->getLanguage());

        $data = $this->jsonRequest('PATCH', '/api/admin/languages/en_GB', $this->webmasterToken, ['active' => false]);
        $this->assertResponseIsSuccessful();
        $this->assertFalse($data['active']);

        $this->jsonRequest('GET', '/api/admin/languages/xx_XX', $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        /** @var string $translationsDir */
        $translationsDir = static::getContainer()->getParameter('translator.default_path');
        $this->assertFileExists($translationsDir . '/messages+intl-icu.en_GB.php');
    }

    public function testIgnoredUpdates(): void
    {
        $this->setConf('updates_ignored', ['plugins' => ['Old'], 'themes' => [], 'languages' => []], ConfEnum::JSON);
        $data = $this->jsonRequest('GET', '/api/admin/updates/ignored', $this->adminToken);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Old'], $data['plugins']);

        $body = ['plugins' => ['HelloPhyxo', 'HelloPhyxo'], 'themes' => ['treflez'], 'languages' => []];
        $this->jsonRequest('PUT', '/api/admin/updates/ignored', $this->adminToken, $body);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $data = $this->jsonRequest('PUT', '/api/admin/updates/ignored', $this->webmasterToken, $body);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['HelloPhyxo'], $data['plugins']);
        $this->assertSame(['treflez'], $this->jsonRequest('GET', '/api/admin/updates/ignored', $this->adminToken)['themes']);
    }

    public function testUpdates(): void
    {
        $client = $this->createClientWithExtensionsSite(true);
        $data = $client->request('GET', '/api/admin/updates', ['auth_bearer' => $this->adminToken])->toArray(false);
        $this->assertResponseIsSuccessful();
        $this->assertNull($data['minorUpgrade']);
        $this->assertNull($data['majorUpgrade']);
        $this->assertSame(
            [['type' => 'plugins', 'id' => 'HelloPhyxo', 'name' => 'Hello Phyxo', 'version' => '0.4.0', 'newVersion' => '9.9.9', 'ignored' => false]],
            $data['extensions'],
        );

        $client = $this->createClientWithExtensionsSite(false);
        $client->request('GET', '/api/admin/updates', ['auth_bearer' => $this->adminToken]);
        $this->assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
    }

    public function testOnlyWebmastersUpdateExtensions(): void
    {
        $client = $this->createClientWithExtensionsSite(true);
        $body = ['type' => 'plugins', 'extensionId' => 'HelloPhyxo'];
        $client->request('POST', '/api/admin/extension-updates', ['auth_bearer' => $this->adminToken, 'json' => $body]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        foreach ([['type' => 'other'] + $body, ['extensionId' => '../HelloPhyxo'] + $body, ['extensionId' => 'LanguageSwitcher'] + $body] as $invalid) {
            $client->request('POST', '/api/admin/extension-updates', ['auth_bearer' => $this->webmasterToken, 'json' => $invalid]);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, (string) json_encode($invalid));
        }

        // the mocked site refuses the download: the files of the plugin are left as they are
        $configFile = self::PLUGINS_WITH_UPDATE_DIR . '/HelloPhyxo/config.yaml';
        $config = file_get_contents($configFile);
        $client->request('POST', '/api/admin/extension-updates', ['auth_bearer' => $this->webmasterToken, 'json' => $body]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_GATEWAY);
        $this->assertSame($config, file_get_contents($configFile));
    }

    /**
     * The site proposes version 9.9.9 of the extension 1 (HelloPhyxo), and never gives its archive.
     */
    private function createClientWithExtensionsSite(bool $siteAnswers): Client
    {
        $client = static::createClient();
        // a reboot would build a new container, without the mocked client
        $client->disableReboot();
        static::getContainer()->set('http_client', new MockHttpClient(fn (string $method, string $url): MockResponse => match (true) {
            !$siteAnswers, str_contains($url, '/download.php') => new MockResponse('', ['http_code' => 500]),
            str_contains($url, '/api/get_version_list.php') => new JsonMockResponse([['id' => '2', 'name' => '6.0.0']]),
            str_contains($url, '/api/get_revision_list.php') => new JsonMockResponse([[
                'revision_id' => '10', 'revision_name' => '9.9.9', 'revision_description' => '', 'revision_date' => '2026-12-18 16:05:25',
                'extension_id' => '1', 'extension_name' => 'Hello Phyxo', 'extension_description' => '', 'author_name' => 'Author',
                'extension_nb_downloads' => '3', 'download_url' => 'https://ext.example.org/download.php?rid=10',
            ]]),
            default => new JsonMockResponse([]),
        }));
        /** @var Plugins $plugins */
        $plugins = static::getContainer()->get(Plugins::class);
        $plugins->setRootPath(self::PLUGINS_WITH_UPDATE_DIR);
        /** @var UpdateCheckCache $updateCheckCache */
        $updateCheckCache = static::getContainer()->get(UpdateCheckCache::class);
        $updateCheckCache->invalidate();

        return $client;
    }
}
