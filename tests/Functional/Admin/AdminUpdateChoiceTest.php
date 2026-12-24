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

namespace App\Tests\Functional\Admin;

use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminUpdateChoiceTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private string $documentRoot;

    /** @var resource */
    private $server;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $this->client->loginUser($admin);

        $this->documentRoot = sys_get_temp_dir() . '/phyxo-versions-' . bin2hex(random_bytes(8));
        new Filesystem()->mkdir($this->documentRoot);
    }

    protected function tearDown(): void
    {
        if (isset($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        new Filesystem()->remove($this->documentRoot);
        parent::tearDown();
    }

    public function testTheMinorAndTheMajorUpdatesCanBeChosen(): void
    {
        $coreVersion = static::getContainer()->getParameter('core_version');
        $this->assertIsString($coreVersion);
        $minor = preg_replace('/\.\d+$/', '.999', $coreVersion);
        $this->publishVersions(['999.0.0', $minor]);

        $crawler = $this->client->request('GET', '/admin/update');

        $this->assertResponseIsSuccessful();
        $this->assertStringEndsWith('/admin/update/2/' . $minor, $crawler->selectLink('Update to Phyxo ' . $minor)->link()->getUri());
        $this->assertStringEndsWith('/admin/update/3/999.0.0', $crawler->selectLink('Update to Phyxo 999.0.0')->link()->getUri());
    }

    /**
     * @param array<?string> $versions
     */
    private function publishVersions(array $versions): void
    {
        $releases = array_map(static fn (?string $version): array => ['version' => $version, 'release' => 'stable', 'href' => ''], $versions);
        file_put_contents($this->documentRoot . '/versions', json_encode($releases, JSON_THROW_ON_ERROR));

        $updateUrl = static::getContainer()->getParameter('update_url');
        $this->assertIsString($updateUrl);
        $address = parse_url($updateUrl, PHP_URL_HOST) . ':' . parse_url($updateUrl, PHP_URL_PORT);
        $server = proc_open([PHP_BINARY, '-S', $address, '-t', $this->documentRoot], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        $this->assertIsResource($server);
        $this->server = $server;

        for ($attempt = 0; $attempt < 50; $attempt++) {
            if (@file_get_contents($updateUrl) !== false) {
                return;
            }

            usleep(100000);
        }

        $this->fail(sprintf('No server on %s', $address));
    }
}
