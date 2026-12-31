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
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class RegistrationTest extends WebTestCase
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
        $this->createUser('guest', UserStatusType::GUEST)->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();
    }

    public function testAVisitorCanRegister(): void
    {
        $this->client->request('GET', '/identification');
        $this->assertSelectorExists('a.btn[href="/register"]');

        $this->client->submit($this->filledRegistrationForm());

        $this->assertResponseRedirects();
        $this->assertTrue($this->isRegistered());
    }

    public function testNobodyCanRegisterWhenRegistrationIsDisabled(): void
    {
        $form = $this->filledRegistrationForm();
        $this->changeSetting('allow_user_registration', false);

        $this->client->submit($form);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertFalse($this->isRegistered());

        $this->client->request('GET', '/register');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('GET', '/identification');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/register"]');
    }

    public function testTheAdministratorsAreToldAboutANewUser(): void
    {
        $this->createUser('boss', UserStatusType::WEBMASTER)->setMailAddress('boss@example.org');
        $this->createUser('helper', UserStatusType::ADMIN)->setMailAddress('helper@example.org');
        $this->createUser('member')->setMailAddress('member@example.org');
        $this->getEntityManager()->flush();
        $this->changeSetting('email_admin_on_new_user', true);

        $this->client->submit($this->filledRegistrationForm());

        $this->assertResponseRedirects();
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame(['boss@example.org', 'helper@example.org'], array_map(static fn ($address) => $address->getAddress(), $email->getTo()));
        $this->assertEmailSubjectContains($email, 'newcomer');
        $userId = $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => 'newcomer'])?->getId();
        foreach (['newcomer@example.org', sprintf('/admin/users/%d/edit', $userId)] as $expected) {
            $this->assertEmailHtmlBodyContains($email, $expected);
            $this->assertEmailTextBodyContains($email, $expected);
        }
    }

    #[TestWith([false, 'boss@example.org'])]
    #[TestWith([true, null])]
    public function testNoMailIsSentWithoutTheSettingOrWithoutARecipient(bool $setting, ?string $address): void
    {
        $this->createUser('boss', UserStatusType::WEBMASTER)->setMailAddress($address);
        $this->getEntityManager()->flush();
        $this->changeSetting('email_admin_on_new_user', $setting);

        $this->client->submit($this->filledRegistrationForm());

        $this->assertResponseRedirects();
        $this->assertTrue($this->isRegistered());
        $this->assertEmailCount(0);
    }

    public function testAVisitorCanRegisterWhenTheMailCannotBeSent(): void
    {
        $this->createUser('boss', UserStatusType::WEBMASTER)->setMailAddress('boss@example.org');
        $this->getEntityManager()->flush();
        $this->changeSetting('email_admin_on_new_user', true);
        $form = $this->filledRegistrationForm();
        $this->client->disableReboot();
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('No mail server'));
        static::getContainer()->set(MailerInterface::class, $mailer);

        $this->client->submit($form);

        $this->assertResponseRedirects();
        $this->assertTrue($this->isRegistered());
    }

    private function changeSetting(string $name, bool $value): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam($name, $value, ConfEnum::BOOLEAN);
    }

    private function filledRegistrationForm(): Form
    {
        $form = $this->client->request('GET', '/register')->filter('form[name="user_registration"]')->form();
        $form->setValues([
            'user_registration[username]' => 'newcomer',
            'user_registration[password][first]' => 'a-long-Passw0rd',
            'user_registration[password][second]' => 'a-long-Passw0rd',
            'user_registration[mail_address]' => 'newcomer@example.org',
        ]);

        return $form;
    }

    private function isRegistered(): bool
    {
        return $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => 'newcomer']) !== null;
    }
}
