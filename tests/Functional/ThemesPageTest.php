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
use App\Entity\UserInfos;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ThemesPageTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private const string THEME = 'phpunittheme';

    private KernelBrowser $client;

    private string $themeDir;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();

        $themesDir = static::getContainer()->getParameter('themes_dir');
        $this->assertIsString($themesDir);
        $this->themeDir = $themesDir . '/' . self::THEME;
        // a theme without class nor assets changes neither the container nor the public directory
        new Filesystem()->dumpFile($this->themeDir . '/config.yaml', "name: PHPUnit theme\nversion: 1.0.0\nauthor: Phyxo\nparent: treflez\n");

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

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove($this->themeDir);

        parent::tearDown();
    }

    public function testAThemeIsActivatedSetAsDefaultDeactivatedThenDeleted(): void
    {
        $crawler = $this->client->request('GET', '/admin/themes');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('#theme-treflez button[disabled]'), 'The default theme cannot be deactivated.');

        $this->client->submit($crawler->filter('#theme-' . self::THEME)->selectButton('Activate')->form());
        $this->assertResponseRedirects('/admin/themes');
        $this->assertNotNull($this->findTheme(self::THEME));

        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'PHPUnit theme has been activated');
        $this->client->submit($crawler->filter('#theme-' . self::THEME)->selectButton('Default')->form());
        $this->assertSame(self::THEME, $this->findUserInfos('guest')->getTheme());
        $this->assertSame(self::THEME, $this->findUserInfos('admin')->getTheme(), 'The users of the default theme follow it.');

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('#theme-treflez')->selectButton('Default')->form());
        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('#theme-' . self::THEME)->selectButton('Deactivate')->form());
        $this->assertNull($this->findTheme(self::THEME));

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('#theme-' . self::THEME)->selectButton('Delete')->form());
        $this->client->followRedirect();
        $this->assertSelectorNotExists('.alert-error');
        $this->assertDirectoryDoesNotExist($this->themeDir);
    }

    public function testAnActiveThemeIsNotDeleted(): void
    {
        $this->getEntityManager()->persist(new Theme()->setId(self::THEME)->setName('PHPUnit theme'));
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/admin/themes');
        $this->assertCount(0, $crawler->filter('#theme-' . self::THEME)->selectButton('Delete'));

        $this->client->request('POST', '/admin/themes/delete/' . self::THEME, ['_token' => $crawler->filter('#theme-' . self::THEME . ' input[name="_token"]')->attr('value')]);
        $this->client->followRedirect();

        $this->assertSelectorTextContains('.alert-error', 'Deactivate this theme before deleting it.');
        $this->assertDirectoryExists($this->themeDir);
    }

    public function testAnActionWithoutValidTokenIsRefused(): void
    {
        $this->client->request('POST', '/admin/themes/activate/' . self::THEME, ['_token' => 'forged']);

        $this->assertResponseRedirects('/admin/themes');
        $this->assertNull($this->findTheme(self::THEME));
    }

    public function testActionsMustBePosted(): void
    {
        $this->client->request('GET', '/admin/themes/activate/' . self::THEME);

        $this->assertResponseStatusCodeSame(405);
    }

    private function findTheme(string $id): ?Theme
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();

        return $entityManager->find(Theme::class, $id);
    }

    private function findUserInfos(string $username): UserInfos
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();
        $user = $entityManager->getRepository(User::class)->findOneBy(['username' => $username]);
        $this->assertInstanceOf(User::class, $user);

        return $user->getUserInfos();
    }

    private function getEntityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
