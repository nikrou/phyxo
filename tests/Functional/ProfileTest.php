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
use App\Enum\ConfEnum;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ProfileTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private const string PASSWORD = 'j0hnP4ssw0rd';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->allowCustomization(true);
    }

    public function testProfilePageIsDisplayed(): void
    {
        $this->createThemeAndLanguage();
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/profile');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="user_profile"]');
    }

    public function testProfileCanBeUpdated(): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('user_profile[validate]', [
            'user_profile[user_fields][current_password]' => self::PASSWORD,
            'user_profile[user_infos][user_preferences][nb_image_page]' => '42',
        ]);

        $this->assertResponseRedirects('/profile');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="user_profile[user_infos][user_preferences][nb_image_page]"][value="42"]');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNumbers(): iterable
    {
        yield 'no photo per page' => ['nb_image_page', '0'];
        yield 'negative number of photos per page' => ['nb_image_page', '-5'];
        yield 'empty number of photos per page' => ['nb_image_page', ''];
        yield 'number of photos per page that is not a number' => ['nb_image_page', 'abc'];
        yield 'negative recent period' => ['recent_period', '-5'];
        yield 'empty recent period' => ['recent_period', ''];
        yield 'recent period that is not a number' => ['recent_period', 'abc'];
    }

    #[DataProvider('invalidNumbers')]
    public function testInvalidNumbersAreRefused(string $field, string $value): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->client->submitForm('user_profile[validate]', [
            'user_profile[user_fields][current_password]' => self::PASSWORD,
            sprintf('user_profile[user_infos][user_preferences][%s]', $field) => $value,
        ]);

        $this->assertSame(200, $this->client->getResponse()->getStatusCode()); // the form is displayed again
        $this->assertSelectorExists(sprintf('input[name="user_profile[user_infos][user_preferences][%s]"].is-invalid', $field));
        $userInfos = $this->getUserInfosFromDatabase($user);
        $this->assertSame([15, 7], [$userInfos->getNbImagePage(), $userInfos->getRecentPeriod()]);
    }

    public function testTheRecentPeriodCanBeZero(): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->client->submitForm('user_profile[validate]', [
            'user_profile[user_fields][current_password]' => self::PASSWORD,
            'user_profile[user_infos][user_preferences][recent_period]' => '0',
        ]);

        $this->assertResponseRedirects('/profile');
        $this->assertSame(0, $this->getUserInfosFromDatabase($user)->getRecentPeriod());
    }

    public function testProfileCanBeResetToDefault(): void
    {
        $this->createThemeAndLanguage();
        $this->client->loginUser($this->createUser(['nb_image_page' => 42]));

        $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();

        $this->client->submitForm('user_profile[resetToDefault]', [
            'user_profile[user_fields][current_password]' => self::PASSWORD,
        ]);

        $this->assertResponseRedirects('/profile');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="user_profile[user_infos][user_preferences][nb_image_page]"][value="15"]');
    }

    public function testProfileDoesNotExposeStatusAndLevel(): void
    {
        $this->createThemeAndLanguage();
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/profile');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('[name="user_profile[user_infos][user_preferences][status]"]');
        $this->assertSelectorNotExists('[name="user_profile[user_infos][user_preferences][level]"]');
    }

    public function testUserCannotChangeOwnStatusAndLevel(): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('user_profile[validate]')->form([
            'user_profile[user_fields][current_password]' => self::PASSWORD,
        ]);
        $values = $form->getPhpValues();
        $values['user_profile']['user_infos']['user_preferences']['status'] = UserStatusType::WEBMASTER->value;
        $values['user_profile']['user_infos']['user_preferences']['level'] = (string) UserPrivacyLevelType::ADMINS->value;

        $this->client->request($form->getMethod(), $form->getUri(), $values);

        $this->assertResponseIsSuccessful(); // form is redisplayed with an error, not saved
        $this->assertSelectorTextContains('form[name="user_profile"]', 'This form should not contain extra fields.');

        $userInfos = $this->getUserInfosFromDatabase($user);
        $this->assertSame(UserStatusType::NORMAL, $userInfos->getStatus());
        $this->assertSame(UserPrivacyLevelType::DEFAULT, $userInfos->getLevel());
    }

    public function testTheProfileHasNoPreferencesWhenCustomizationIsDisabled(): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $this->client->loginUser($user);
        $formWithPreferences = $this->client->request('GET', '/profile')->selectButton('user_profile[validate]')->form()->getPhpValues();
        $this->allowCustomization(false);

        $this->client->request('GET', '/profile');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('[name^="user_profile[user_infos]"]');
        $this->assertSelectorNotExists('[name="user_profile[resetToDefault]"]');

        $this->client->submitForm('user_profile[validate]', [
            'user_profile[user_fields][current_password]' => self::PASSWORD,
            'user_profile[user_fields][mail_address]' => 'new-address@example.org',
        ]);
        $this->assertResponseRedirects('/profile');
        $userInfos = $this->getUserInfosFromDatabase($user);
        $this->assertSame('new-address@example.org', $userInfos->getUser()->getMailAddress());
        $this->assertSame([15, 7, 'treflez', 'en_GB'], [$userInfos->getNbImagePage(), $userInfos->getRecentPeriod(), $userInfos->getTheme(), $userInfos->getLanguage()]);

        $formWithPreferences['user_profile']['user_fields']['current_password'] = self::PASSWORD;
        $formWithPreferences['user_profile']['user_infos']['user_preferences']['nb_image_page'] = '42';
        $this->client->request('POST', '/profile', $formWithPreferences);
        $this->assertSame(15, $this->getUserInfosFromDatabase($user)->getNbImagePage());
    }

    public function testAUserCannotChangeAnotherAccount(): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $webmaster = UserFactory::new(['username' => 'webmaster', 'mail_address' => 'webmaster@example.org'])
            ->withUserInfos(['theme' => 'treflez', 'language' => 'en_GB', 'status' => UserStatusType::WEBMASTER])
            ->create();
        $password = $webmaster->getPassword();
        $this->client->loginUser($user);

        $form = $this->client->request('GET', '/profile')->selectButton('user_profile[validate]')->form();
        $values = $form->getPhpValues();
        $values['user_profile']['id'] = (string) $webmaster->getId();
        $values['user_profile']['user_fields']['current_password'] = self::PASSWORD;
        $values['user_profile']['user_fields']['new_password'] = ['first' => 'an0ther-Passw0rd', 'second' => 'an0ther-Passw0rd'];
        $values['user_profile']['user_fields']['mail_address'] = 'john@example.org';
        $this->client->request($form->getMethod(), $form->getUri(), $values);

        $account = $this->getUserInfosFromDatabase($webmaster)->getUser();
        $this->assertSame('webmaster@example.org', $account->getMailAddress());
        $this->assertSame($password, $account->getPassword());
        $this->assertSelectorTextContains('form[name="user_profile"]', 'This form should not contain extra fields.');
    }

    public function testAUserCanChangeTheirPassword(): void
    {
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profile');
        $this->client->submitForm('user_profile[validate]', [
            'user_profile[user_fields][current_password]' => self::PASSWORD,
            'user_profile[user_fields][new_password][first]' => 'an0ther-Passw0rd',
            'user_profile[user_fields][new_password][second]' => 'an0ther-Passw0rd',
        ]);

        $this->assertResponseRedirects('/profile');
        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->assertTrue($passwordHasher->isPasswordValid($this->getUserInfosFromDatabase($user)->getUser(), 'an0ther-Passw0rd'));
    }

    public function testAdminCanStillEditStatusAndLevel(): void
    {
        $this->allowCustomization(false);
        $this->createThemeAndLanguage();
        $user = $this->createUser();
        $admin = UserFactory::new(['username' => 'admin'])
            ->withUserInfos(['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7, 'status' => UserStatusType::WEBMASTER])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_WEBMASTER'))
            ->create();
        $this->client->loginUser($admin);

        $this->client->request('GET', sprintf('/admin/users/%d/edit', $user->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('[name="user_profile[user_infos][user_preferences][status]"]');
        $this->assertSelectorExists('[name="user_profile[user_infos][user_preferences][level]"]');
    }

    private function allowCustomization(bool $allowed): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam('allow_user_customization', $allowed, ConfEnum::BOOLEAN);
    }

    private function getUserInfosFromDatabase(User $user): UserInfos
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        $userInfos = $entityManager->getRepository(UserInfos::class)->findOneBy(['user' => $user->getId()]);
        $this->assertInstanceOf(UserInfos::class, $userInfos);

        return $userInfos;
    }

    private function createThemeAndLanguage(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $entityManager->flush();
    }

    /**
     * @param array<string, mixed> $userInfos
     */
    private function createUser(array $userInfos = []): User
    {
        $defaultUserInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];

        UserFactory::new(['username' => 'guest'])->withUserInfos([...$defaultUserInfos, 'status' => UserStatusType::GUEST])->create();

        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = static::getContainer()->get(UserPasswordHasherInterface::class);

        return UserFactory::new(['username' => 'john'])
            ->withUserInfos([...$defaultUserInfos, ...$userInfos, 'status' => UserStatusType::NORMAL])
            ->afterInstantiate(static function (User $user) use ($passwordHasher): void {
                $user->setPassword($passwordHasher->hashPassword($user, self::PASSWORD));
                $user->addRole('ROLE_NORMAL');
            })
            ->create();
    }
}
