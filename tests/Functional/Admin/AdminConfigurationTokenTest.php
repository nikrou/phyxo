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
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminConfigurationTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        // the user whose settings are the default ones
        $guest = $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        foreach ([$guest, $admin] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $this->client->loginUser($admin);

        /** @var string $mediaCacheDir */
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        new Filesystem()->mkdir($mediaCacheDir);
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function forgedForms(): iterable
    {
        yield 'main' => ['/admin/configuration', '/admin/configuration/main/update', ['gallery_title' => 'Forged', 'order_by' => ['id ASC']]];
        yield 'comments' => ['/admin/configuration/comments', '/admin/configuration/comments/update', ['nb_comment_page' => '42', 'comments_forall' => '1']];
        yield 'sizes' => ['/admin/configuration/sizes', '/admin/configuration/sizes/update', []];
        yield 'default sizes' => ['/admin/configuration/sizes', '/admin/configuration/sizes/restore', []];
        yield 'watermark' => ['/admin/configuration/watermark', '/admin/configuration/watermark/update', [
            'watermark' => ['file' => 'upload/watermarks/forged.png', 'position' => 'middle', 'opacity' => '50', 'xrepeat' => '0', 'minw' => '10', 'minh' => '10'],
        ]];
        yield 'menus' => ['/admin/menubar', '/admin/menubar/update', ['hide_mbMenu' => '1', 'pos_mbMenu' => '9']];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('forgedForms')]
    public function testAFormOfAnotherSiteChangesNothing(string $page, string $url, array $data): void
    {
        // the first request may save default values
        $this->client->request('GET', $page);
        $this->assertResponseIsSuccessful();
        $configuration = $this->savedConfiguration();

        $this->client->request('POST', $url, [...$data, '_token' => 'forged', '_csrf_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame($configuration, $this->savedConfiguration());
    }

    public function testALinkDoesNotRestoreTheDefaultSizes(): void
    {
        $this->client->request('GET', '/admin/configuration/sizes/restore');

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testTheDisplayConfigurationNeedsAToken(): void
    {
        $crawler = $this->client->request('GET', '/admin/configuration/display');
        $configuration = $this->savedConfiguration();
        $form = $crawler->selectButton('Save Settings')->form();
        $data = $form->getPhpValues();
        $name = array_key_first(array_filter($data, is_array(...)));
        $this->assertNotNull($name);
        $this->assertArrayHasKey('_token', $data[$name]);

        $this->client->request('POST', $form->getUri(), [$name => ['_token' => 'forged']]);

        $this->assertSame($configuration, $this->savedConfiguration());
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>, string}>
     */
    public static function pages(): iterable
    {
        yield 'main' => ['/admin/configuration', 'Save Settings', ['gallery_title' => 'My gallery'], 'gallery_title'];
        yield 'comments' => ['/admin/configuration/comments', 'Save Settings', ['nb_comment_page' => '42'], 'nb_comment_page'];
        yield 'sizes' => ['/admin/configuration/sizes', 'Save Settings', ['resize_quality' => '77'], 'derivatives'];
        yield 'menus' => ['/admin/menubar', 'Submit', ['pos_mbMenu' => '9'], 'blk_menubar'];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('pages')]
    public function testTheFormOfThePageSavesTheConfiguration(string $page, string $button, array $values, string $param): void
    {
        $crawler = $this->client->request('GET', $page);
        $configuration = $this->savedConfiguration();

        $this->client->submit($crawler->selectButton($button)->form(), $values);

        $this->assertResponseRedirects($page);
        $this->client->followRedirect();
        $this->assertSelectorNotExists('.alert-error');
        $this->assertNotSame($configuration[$param] ?? null, $this->savedConfiguration()[$param] ?? null);
    }

    public function testTheButtonRestoresTheDefaultSizes(): void
    {
        $this->client->submit($this->client->request('GET', '/admin/configuration/sizes')->selectButton('Reset to default values')->form());

        $this->assertResponseRedirects('/admin/configuration/sizes');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Your configuration settings have been saved');
    }

    /**
     * @return array<string, mixed>
     */
    private function savedConfiguration(): array
    {
        $prefix = $_SERVER['DATABASE_PREFIX'] ?? 'phyxo_';

        /** @var array<string, mixed> $configuration */
        $configuration = $this->getEntityManager()->getConnection()->fetchAllKeyValue('SELECT param, value FROM ' . $prefix . 'config ORDER BY param');

        return $configuration;
    }
}
