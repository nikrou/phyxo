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
use App\Entity\Plugin;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ExtensionStateType;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The plugins page of the admin area, with the LanguageSwitcher plugin shipped with Phyxo.
 */
class PluginsPageTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private const string PLUGIN = 'LanguageSwitcher';

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();

        $entityManager = $this->getEntityManager();
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $entityManager->flush();

        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();
        $admin = UserFactory::new(['username' => 'admin'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::WEBMASTER])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_WEBMASTER'))
            ->create();
        $this->client->loginUser($admin);
    }

    public function testAPluginIsActivatedDeactivatedThenUninstalled(): void
    {
        $crawler = $this->client->request('GET', '/admin/plugins');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#plugin-' . self::PLUGIN);
        $this->assertNull($this->findPlugin());

        $this->client->submit($crawler->filter('#plugin-' . self::PLUGIN)->selectButton('Activate')->form());
        $this->assertResponseRedirects('/admin/plugins');
        $this->assertSame(ExtensionStateType::ACTIVE, $this->findPlugin()?->getState());

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('#plugin-' . self::PLUGIN)->selectButton('Deactivate')->form());
        $this->assertSame(ExtensionStateType::INACTIVE, $this->findPlugin()?->getState());

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('#plugin-' . self::PLUGIN)->selectButton('Uninstall')->form());
        $this->assertNull($this->findPlugin());
    }

    public function testRestoringAPluginInstallsItAgain(): void
    {
        $crawler = $this->client->request('GET', '/admin/plugins');
        $this->client->submit($crawler->filter('#plugin-' . self::PLUGIN)->selectButton('Activate')->form());
        $crawler = $this->client->followRedirect();

        $this->client->submit($crawler->filter('#plugin-' . self::PLUGIN)->selectButton('Restore')->form());
        $this->assertResponseRedirects('/admin/plugins');
        $crawler = $this->client->followRedirect();

        $this->assertSelectorNotExists('.alert-error');
        $this->assertSame(ExtensionStateType::ACTIVE, $this->findPlugin()?->getState());
        $this->assertCount(1, $crawler->filter('#plugin-' . self::PLUGIN)->selectButton('Deactivate'));
    }

    public function testAnActionWithoutValidTokenIsRefused(): void
    {
        $this->client->request('POST', '/admin/plugins/activate/' . self::PLUGIN, ['_token' => 'forged']);

        $this->assertResponseRedirects('/admin/plugins');
        $this->assertNull($this->findPlugin());
    }

    public function testActionsMustBePosted(): void
    {
        $this->client->request('GET', '/admin/plugins/activate/' . self::PLUGIN);

        $this->assertResponseStatusCodeSame(405);
    }

    public function testAPluginWithoutSettingsHasNoSettingsPage(): void
    {
        $this->getEntityManager()->persist(new Plugin()->setId(self::PLUGIN)->setVersion('0.1.0'));
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/admin/plugin/' . self::PLUGIN);
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/plugin/NotInstalled');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testTheListenersOfAPluginRunOnlyWhileItIsActive(): void
    {
        $this->getEntityManager()->persist(new Language()->setId('fr_FR')->setName('Français'));
        $plugin = new Plugin()->setId(self::PLUGIN)->setVersion('0.1.0')->setState(ExtensionStateType::INACTIVE);
        $this->getEntityManager()->persist($plugin);
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a.dropdown-item[href$="_locale=fr_FR"]');

        $this->getEntityManager()->find(Plugin::class, self::PLUGIN)?->setState(ExtensionStateType::ACTIVE);
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a.dropdown-item[href$="_locale=fr_FR"]');
    }

    /**
     * @phpstan-impure
     */
    private function findPlugin(): ?Plugin
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();

        return $entityManager->find(Plugin::class, self::PLUGIN);
    }

    private function getEntityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
