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

use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Entity\UserMailNotification;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class MailNotificationTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string JOHN_KEY = 'johnjohnjohnjohn';

    private const string MARY_KEY = 'marymarymarymary';

    private KernelBrowser $client;
    private User $admin;
    private Image $lake;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->admin = $this->createMember('admin', UserStatusType::WEBMASTER);
        foreach (['john' => self::JOHN_KEY, 'mary' => self::MARY_KEY] as $name => $key) {
            $subscription = new UserMailNotification();
            $subscription->setUser($this->createMember($name))->setCheckKey($key)->setEnabled(false);
            $this->getEntityManager()->persist($subscription);
        }

        $this->lake = $this->createImage('Lake', [$this->createAlbum('Travels')]);
        $this->createImage('Secret', [$this->createAlbum('Hidden garden')], UserPrivacyLevelType::ADMINS);
        $this->getEntityManager()->flush();
    }

    public function testAnAdministratorSubscribesThenUnsubscribesAUser(): void
    {
        $this->client->loginUser($this->admin);

        $this->submit('/admin/notification/subscribe', 'input[name="trueify"]', ['cat_false' => [self::JOHN_KEY]]);

        $this->assertResponseRedirects('/admin/notification/subscribe');
        $email = $this->sentEmail();
        $this->assertEmailAddressContains($email, 'to', 'john@example.com');
        $this->assertEmailHtmlBodyContains($email, 'The webmaster has subscribed you');
        $this->client->followRedirect();
        $this->assertAnySelectorTextContains('.alert-success', 'User john [john@example.com] was added to the subscription list.');
        $this->assertTrue($this->isSubscribed(self::JOHN_KEY));
        $this->assertFalse($this->isSubscribed(self::MARY_KEY));

        $this->submit('/admin/notification/subscribe', 'input[name="falsify"]', ['cat_true' => [self::JOHN_KEY]]);

        // the mails of both requests are counted
        $this->assertEmailHtmlBodyContains($this->sentEmail(2), 'The webmaster has unsubscribed you');
        $this->assertFalse($this->isSubscribed(self::JOHN_KEY));
    }

    public function testTheSelectedSubscribersReceiveTheNews(): void
    {
        $this->subscribe(self::JOHN_KEY, self::MARY_KEY);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/notification/send');
        $this->assertSame([self::JOHN_KEY, self::MARY_KEY], $crawler->filter('input[name="send_selection[]"]')->extract(['value']));
        $form = $crawler->filter('input[name="send_submit"]')->form();
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'send_selection' => [self::JOHN_KEY], 'send_customize_mail_content' => 'Happy new year']);

        $this->assertResponseRedirects('/admin/notification/send');
        $email = $this->sentEmail();
        $this->assertEmailAddressContains($email, 'to', 'john@example.com');
        $this->assertEmailHtmlBodyContains($email, 'Happy new year');
        $this->client->followRedirect();
        $this->assertAnySelectorTextContains('.alert-success', 'Mail sent to john [john@example.com].');
        $this->assertSelectorNotExists(sprintf('input[value="%s"]', self::JOHN_KEY));
        $this->assertSelectorExists(sprintf('input[value="%s"]', self::MARY_KEY));
    }

    public function testNothingIsSentWithoutASelection(): void
    {
        $this->subscribe(self::JOHN_KEY);
        $this->client->loginUser($this->admin);

        $form = $this->client->request('GET', '/admin/notification/send')->filter('input[name="send_submit"]')->form();
        $values = $form->getPhpValues();
        unset($values['send_selection']);
        $this->client->request('POST', $form->getUri(), $values);

        $this->assertEmailCount(0);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'No user to send notifications by mail.');
    }

    public function testTheMailShowsOnlyWhatItsRecipientSees(): void
    {
        $email = $this->sendNewsToJohn();

        $html = (string) $email->getHtmlBody();
        $this->assertStringContainsString('one new photo', $html);
        $this->assertStringContainsString('Travels', $html);
        $this->assertStringNotContainsString('Hidden garden', $html);
        $this->assertStringNotContainsString('secret', $html);
    }

    public function testTheLinksOfTheMailCanBeFollowed(): void
    {
        $email = $this->sendNewsToJohn();

        $html = (string) $email->getHtmlBody();
        $photoUrl = sprintf('http://localhost/picture/%1$d/list/%1$d', $this->lake->getId());
        $this->assertStringContainsString('<a href="' . $photoUrl . '"', $html);
        $this->assertStringContainsString('<img src="http://localhost/media/', $html);
        $this->assertStringContainsString('http://localhost/notification/unsubscribe/' . self::JOHN_KEY, $html);
        $this->assertStringContainsString('http://localhost/notification/subscribe/' . self::JOHN_KEY, $html);
        $this->client->request('GET', $photoUrl);
        $this->assertResponseIsSuccessful();
    }

    public function testTheTextOfTheMailHasNoHtml(): void
    {
        $text = (string) $this->sendNewsToJohn()->getTextBody();

        $this->assertStringContainsString('one new photo', $text);
        $this->assertMatchesRegularExpression('/^\s*Travels \(one new photo\)$/m', $text);
        $this->assertDoesNotMatchRegularExpression('/<\/?[a-z]|&lt;|&quot;/', $text);
    }

    public function testAMailWithoutHtmlIsSentWhenTheGalleryAsksForIt(): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            sprintf("UPDATE %sconfig SET value = 'false' WHERE param = 'nbm_send_html_mail'", $_SERVER['DATABASE_PREFIX'] ?? 'phyxo_')
        );

        $this->assertNull($this->sendNewsToJohn()->getHtmlBody());
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function publicActions(): iterable
    {
        yield 'unsubscribe' => ['/notification/unsubscribe/', true, 'You have unsubscribed'];
        yield 'subscribe' => ['/notification/subscribe/', false, 'You have subscribed'];
    }

    #[DataProvider('publicActions')]
    public function testARecipientChangesTheSubscriptionWithoutBeingConnected(string $path, bool $subscribedBefore, string $message): void
    {
        if ($subscribedBefore) {
            $this->subscribe(self::JOHN_KEY, self::MARY_KEY);
        }

        $this->client->request('GET', $path . self::JOHN_KEY);
        $this->assertResponseIsSuccessful();
        // a mail scanner that opens the links must not change the subscription
        $this->assertSame($subscribedBefore, $this->isSubscribed(self::JOHN_KEY));

        $this->submit($path . self::JOHN_KEY, 'form.notification-subscription button');

        $this->assertResponseRedirects($path . self::JOHN_KEY);
        $this->assertEmailHtmlBodyContains($this->sentEmail(), $message);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.card-body', $message);
        $this->assertSelectorNotExists('form.notification-subscription');
        $this->assertSame(!$subscribedBefore, $this->isSubscribed(self::JOHN_KEY));
        $this->assertSame($subscribedBefore, $this->isSubscribed(self::MARY_KEY));
    }

    public function testAnUnknownKeyIsNotFound(): void
    {
        foreach ([['GET', 'subscribe'], ['POST', 'subscribe'], ['GET', 'unsubscribe'], ['POST', 'unsubscribe']] as [$method, $action]) {
            $this->client->request($method, sprintf('/notification/%s/unknown', $action));
            $this->assertResponseStatusCodeSame(404);
        }
    }

    private function sendNewsToJohn(): Email
    {
        $this->subscribe(self::JOHN_KEY);
        $this->client->loginUser($this->admin);
        $this->submit('/admin/notification/send', 'input[name="send_submit"]');

        return $this->sentEmail();
    }

    private function sentEmail(int $expectedCount = 1): Email
    {
        $this->assertEmailCount($expectedCount);
        $email = $this->getMailerMessage($expectedCount - 1);
        $this->assertInstanceOf(Email::class, $email);

        return $email;
    }

    private function createMember(string $name, UserStatusType $status = UserStatusType::NORMAL): User
    {
        $user = $this->createUser($name, $status);
        $user->setMailAddress($name . '@example.com');
        $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        return $user;
    }

    private function subscribe(string ...$keys): void
    {
        foreach ($keys as $key) {
            $this->findSubscription($key)->setEnabled(true);
        }

        $this->getEntityManager()->flush();
    }

    private function isSubscribed(string $key): bool
    {
        $this->getEntityManager()->clear();

        return (bool) $this->findSubscription($key)->getEnabled();
    }

    private function findSubscription(string $key): UserMailNotification
    {
        return $this->getEntityManager()->getRepository(UserMailNotification::class)->findOneBy(['check_key' => $key]) ?? $this->fail('No subscription');
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submit(string $page, string $buttonSelector, array $values = []): void
    {
        $crawler = $this->client->request('GET', $page);
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter($buttonSelector)->form(), $values);
    }
}
