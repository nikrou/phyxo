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
use App\Services\GalleryUrlGenerator;
use App\Tests\Factory\UserFactory;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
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

    private const string REQUEST_ANSWER = 'If this account has an email address, a confirmation link has been sent to it';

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
        $this->assertSelectorTextContains('body', self::REQUEST_ANSWER);
        $this->assertEmailCount(1);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'john@example.com');
        $this->assertEmailAddressContains($email, 'from', 'admin@example.com');
        $this->assertEmailSubjectContains($email, 'Password Reset');

        $activationKey = $this->getActivationKey('john');
        $this->assertNotNull($activationKey);
        $this->assertEmailTextBodyContains($email, 'http://localhost/password/' . $activationKey);
        $this->assertEmailHtmlBodyContains($email, 'http://localhost/password/' . $activationKey);
    }

    public function testResetLinkUsesTheConfiguredAddressOfTheGallery(): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, 'john@example.com');
        $this->client->setServerParameter('HTTP_HOST', 'attacker.example');
        $defaultUri = $_ENV['DEFAULT_URI'] ?? null;
        $_ENV['DEFAULT_URI'] = 'https://photos.example.com/gallery';

        try {
            $this->askForANewPassword('john');
        } finally {
            if ($defaultUri === null) {
                unset($_ENV['DEFAULT_URI']);
            } else {
                $_ENV['DEFAULT_URI'] = $defaultUri;
            }
        }

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailTextBodyContains($email, 'https://photos.example.com/gallery/password/' . $this->getActivationKey('john'));
        $this->assertEmailTextBodyNotContains($email, 'attacker.example');
        $this->assertEmailHtmlBodyNotContains($email, 'attacker.example');
    }

    public function testResetLinkUsesTheAddressSavedByTheWebmaster(): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, 'john@example.com');
        /** @var GalleryUrlGenerator $galleryUrlGenerator */
        $galleryUrlGenerator = static::getContainer()->get(GalleryUrlGenerator::class);
        $galleryUrlGenerator->saveAddress('https://photos.example.com/gallery/');
        $this->client->setServerParameter('HTTP_HOST', 'attacker.example');

        $this->askForANewPassword('john');

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailTextBodyContains($email, 'https://photos.example.com/gallery/password/' . $this->getActivationKey('john'));
        $this->assertEmailTextBodyNotContains($email, 'attacker.example');
        $this->assertEmailHtmlBodyNotContains($email, 'attacker.example');
    }

    #[DataProvider('identifiersWithoutMail')]
    public function testTheAnswerDoesNotTellIfTheAccountExists(string $identifier): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, null);

        $this->askForANewPassword($identifier);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', self::REQUEST_ANSWER);
        $this->assertEmailCount(0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function identifiersWithoutMail(): iterable
    {
        yield 'account without mail address' => ['john'];
        yield 'unknown account' => ['nobody'];
    }

    public function testThePasswordIsChangedOnlyOnceWithTheSameLink(): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, 'john@example.com');
        $this->askForANewPassword('john');
        $activationKey = $this->getActivationKey('john');

        $this->client->request('GET', '/password/' . $activationKey);
        $this->client->submitForm('Submit', [
            'password_reset[new_password][first]' => 'n3wP4ssw0rd',
            'password_reset[new_password][second]' => 'n3wP4ssw0rd',
        ]);

        $this->assertSelectorTextContains('body', 'Your password has been updated');
        $this->assertSelectorNotExists('form[name="password_reset"]');
        $this->assertNull($this->getActivationKey('john'));

        $this->client->request('GET', '/password/' . $activationKey);

        $this->assertSelectorTextContains('body', 'Activation key does not exist');
        $this->assertSelectorNotExists('form[name="password_reset"]');
    }

    public function testAnExpiredLinkIsRefused(): void
    {
        $this->createUserWithMail('john', UserStatusType::NORMAL, 'john@example.com');
        $this->askForANewPassword('john');
        $activationKey = $this->getActivationKey('john');
        $this->getUserRepository()->findOneBy(['username' => 'john'])?->getUserInfos()->setActivationKeyExpire(new DateTime('-1 minute'));
        $this->getEntityManager()->flush();

        $this->client->request('GET', '/password/' . $activationKey);

        $this->assertSelectorTextContains('body', 'Activation key does not exist');
        $this->assertSelectorNotExists('form[name="password_reset"]');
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

    private function getActivationKey(string $username): ?string
    {
        $this->getEntityManager()->clear();

        return $this->getUserRepository()->findOneBy(['username' => $username])?->getUserInfos()->getActivationKey();
    }

    private function getUserRepository(): UserRepository
    {
        /** @var UserRepository $userRepository */
        $userRepository = static::getContainer()->get(UserRepository::class);

        return $userRepository;
    }
}
