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
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use Override;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class RememberMeTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string PASSWORD = 'j0hnP4ssw0rd';

    private KernelBrowser $client;
    private string $rememberMeCookie;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $cookie = static::getContainer()->getParameter('remember_cookie');
        $this->assertIsString($cookie);
        $this->rememberMeCookie = $cookie;
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        foreach ([$this->createUser('guest', UserStatusType::GUEST), $this->createUser('john')] as $user) {
            $user->setPassword($passwordHasher->hashPassword($user, self::PASSWORD));
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
    }

    public function testAUserIsRememberedAfterTheEndOfTheSession(): void
    {
        $this->allowRemembering(true);
        $this->client->request('GET', '/identification');
        $this->assertSelectorExists('#content [name="_remember_me"], .container [name="_remember_me"]');

        $this->logIn();
        $this->assertBrowserHasCookie($this->rememberMeCookie);

        $this->endSession();
        $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();
    }

    public function testNobodyIsRememberedWhenItIsNotAllowed(): void
    {
        $this->allowRemembering(false);
        $this->client->request('GET', '/identification');
        $this->assertSelectorNotExists('[name="_remember_me"]');

        $this->logIn();

        $this->assertBrowserNotHasCookie($this->rememberMeCookie);
        $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();
    }

    public function testTheUsersAlreadyRememberedMustSignInAgain(): void
    {
        $this->allowRemembering(true);
        $this->logIn();
        $this->allowRemembering(false);

        $this->endSession();
        $this->client->request('GET', '/profile');

        $this->assertResponseRedirects('/identification');
        $this->assertBrowserNotHasCookie($this->rememberMeCookie);
    }

    private function logIn(): void
    {
        $token = $this->client->request('GET', '/identification')->filter('[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/identification', ['_username' => 'john', '_password' => self::PASSWORD, '_csrf_token' => $token, '_remember_me' => '1']);
        $this->assertResponseRedirects();
    }

    private function endSession(): void
    {
        $this->client->getCookieJar()->expire('MOCKSESSID');
    }

    private function allowRemembering(bool $allowed): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam('authorize_remembering', $allowed, ConfEnum::BOOLEAN);
    }
}
