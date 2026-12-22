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
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class LanguagesPageTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();

        $entityManager = $this->getEntityManager();
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English [GB]'));
        $entityManager->flush();

        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();
        $admin = UserFactory::new(['username' => 'admin'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::WEBMASTER])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_WEBMASTER'))
            ->create();
        $this->client->loginUser($admin);
    }

    public function testALanguageIsActivatedSetAsDefaultThenTheOtherOneDeactivated(): void
    {
        $crawler = $this->client->request('GET', '/admin/languages');
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->findLanguage('fr_FR'));

        $this->client->submit($crawler->filter('#language-fr_FR')->selectButton('Activate')->form());
        $this->assertResponseRedirects('/admin/languages');
        $this->assertNotNull($this->findLanguage('fr_FR'));

        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'has been activated');
        $this->client->submit($crawler->filter('#language-fr_FR')->selectButton('Default')->form());
        $this->assertSame('fr_FR', $this->findUserInfos('guest')->getLanguage());

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->filter('#language-en_GB')->selectButton('Deactivate')->form());
        $this->assertNull($this->findLanguage('en_GB'));
        $this->assertSame('fr_FR', $this->findUserInfos('admin')->getLanguage(), 'The users of a deactivated language get the default language.');

        $this->client->followRedirect();
        $this->assertSelectorNotExists('.alert-error');
    }

    public function testTheDefaultLanguageCannotBeDeactivated(): void
    {
        $this->getEntityManager()->persist(new Language()->setId('fr_FR')->setName('Français [FR]'));
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/admin/languages');
        $this->assertCount(1, $crawler->filter('#language-en_GB button[disabled]'));
        $this->assertCount(0, $crawler->filter('#language-en_GB form'));

        $this->client->request('POST', '/admin/languages/deactivate/en_GB', ['_token' => $crawler->filter('#language-fr_FR input[name="_token"]')->attr('value')]);
        $this->client->followRedirect();

        $this->assertSelectorTextContains('.alert-error', 'first set another language as default');
        $this->assertNotNull($this->findLanguage('en_GB'));
    }

    public function testAMissingLanguageIsShownAndDeactivated(): void
    {
        $this->getEntityManager()->persist(new Language()->setId('xx_XX')->setName('Missing language'));
        $this->getEntityManager()->flush();
        $this->findUserInfos('admin')->setLanguage('xx_XX');
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/admin/languages');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#language-xx_XX', 'Missing language');
        $this->assertSelectorTextContains('#language-xx_XX', 'files of this language are missing');
        $this->assertSame('xx_XX', $this->findUserInfos('admin')->getLanguage(), 'Displaying the page changes nothing.');

        $this->client->submit($crawler->filter('#language-xx_XX')->selectButton('Deactivate')->form());

        $this->assertNull($this->findLanguage('xx_XX'));
        $this->assertSame('en_GB', $this->findUserInfos('admin')->getLanguage());
    }

    public function testAnActionWithoutValidTokenIsRefused(): void
    {
        $this->client->request('POST', '/admin/languages/activate/fr_FR', ['_token' => 'forged']);

        $this->assertResponseRedirects('/admin/languages');
        $this->assertNull($this->findLanguage('fr_FR'));
    }

    public function testActionsMustBePosted(): void
    {
        $this->client->request('GET', '/admin/languages/activate/fr_FR');

        $this->assertResponseStatusCodeSame(405);
    }

    private function findLanguage(string $id): ?Language
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();

        return $entityManager->find(Language::class, $id);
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
