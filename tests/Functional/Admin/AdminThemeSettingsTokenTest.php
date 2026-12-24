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

use App\Entity\Config;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminThemeSettingsTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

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
    }

    public function testAFormOfAnotherSiteDoesNotChangeTheSettings(): void
    {
        $this->client->request('POST', '/admin/theme/treflez', ['page_header' => 'none', '_token' => 'forged']);

        $this->assertResponseRedirects('/admin/theme/treflez');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertStringNotContainsString('"page_header":"none"', $this->savedSettings());
    }

    public function testTheSettingsAreSaved(): void
    {
        $crawler = $this->client->request('GET', '/admin/theme/treflez');
        $this->client->submit($crawler->filter('form.properties')->form(), ['page_header' => 'none']);

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('"page_header":"none"', $this->savedSettings());
    }

    private function savedSettings(): string
    {
        $this->getEntityManager()->clear();

        return (string) $this->getEntityManager()->getRepository(Config::class)->findOneBy(['param' => 'treflez'])?->getValue();
    }
}
