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
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminNotificationTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testSavingTheParametersRedirectsToTheParameters(): void
    {
        $client = $this->createWebmasterClient();

        $crawler = $client->request('GET', '/admin/notification');
        $client->submit($crawler->selectButton('Submit')->form());

        $this->assertResponseRedirects('/admin/notification');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Your configuration settings have been updated');
    }

    private function createWebmasterClient(): KernelBrowser
    {
        $client = static::createClient();
        $this->insertInstallationConfiguration();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $admin->getUserInfos()->setTheme('treflez');
        $admin->getUserInfos()->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        return $client;
    }
}
