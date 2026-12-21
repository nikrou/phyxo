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
use App\Repository\UserRepository;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ForgotPasswordTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $entityManager = $this->getEntityManager();
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $entityManager->flush();

        $this->createUserWithMail('guest', UserStatusType::GUEST, null);
        $this->createUserWithMail('admin', UserStatusType::WEBMASTER, 'admin@example.com');
    }

    public function testResetLinkIsSentToTheUser(): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, 'john@example.com');

        $this->askForANewPassword('john');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Check your email for the confirmation link');
        $this->assertEmailCount(1);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'john@example.com');
        $this->assertEmailAddressContains($email, 'from', 'admin@example.com');
        $this->assertEmailSubjectContains($email, 'Password Reset');

        $activationKey = $this->getUserRepository()->findOneBy(['username' => 'john'])?->getUserInfos()->getActivationKey();
        $this->assertNotNull($activationKey);
        $this->assertEmailTextBodyContains($email, 'http://localhost/password/' . $activationKey);
        $this->assertEmailHtmlBodyContains($email, 'http://localhost/password/' . $activationKey);
    }

    public function testNoMailIsSentToAUserWithoutMailAddress(): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, null);

        $this->askForANewPassword('john');

        $this->assertSelectorTextContains('body', 'has no email address, password reset is not possible');
        $this->assertEmailCount(0);
    }

    private function askForANewPassword(string $identifier): void
    {
        $crawler = $this->client->request('GET', '/password');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Change my password')->form();
        $form['forgot_password[identifier]'] = $identifier;
        $this->client->submit($form);
    }

    private function createUserWithMail(string $username, UserStatusType $status, ?string $mailAddress): User
    {
        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7, 'status' => $status];

        return UserFactory::new(['username' => $username, 'mail_address' => $mailAddress])
            ->withUserInfos($userInfos)
            ->afterInstantiate(static fn (User $user) => $user->addRole(User::getRoleFromStatus($status)))
            ->create();
    }

    private function getUserRepository(): UserRepository
    {
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);

        return $userRepository;
    }
}
