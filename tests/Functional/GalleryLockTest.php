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

use App\Entity\Config;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class GalleryLockTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string LOCKED_MESSAGE = 'The gallery is locked for maintenance. Please, come back later.';

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();

        UserFactory::new(['username' => 'guest'])->withUserInfos([...$this->userInfos(), 'status' => UserStatusType::GUEST])->create();
        $this->createImage('Sunset', [$this->createAlbum('Holidays')]);
    }

    public function testVisitorsSeeOnlyTheLockedPage(): void
    {
        $this->lockGallery();

        $this->client->request('GET', '/');

        $this->assertResponseStatusCodeSame(503);
        $this->assertSelectorTextContains('.card-body', self::LOCKED_MESSAGE);
        $this->assertSelectorExists('a[href="/identification"]');
        $this->assertStringNotContainsString('Holidays', (string) $this->client->getResponse()->getContent());
    }

    public function testVisitorsCanStillLogIn(): void
    {
        $this->lockGallery();

        $this->client->request('GET', '/identification');

        $this->assertResponseIsSuccessful();
    }

    public function testUsersWhoAreNotAdministratorsAreLockedOut(): void
    {
        $this->lockGallery();
        $this->client->loginUser($this->createUserWithStatus('john', UserStatusType::NORMAL, 'ROLE_NORMAL'));

        $this->client->request('GET', '/albums');

        $this->assertResponseStatusCodeSame(503);
        $this->assertSelectorNotExists('a[href="/identification"]');
    }

    public function testAdministratorsSeeTheGallery(): void
    {
        $this->lockGallery();
        $this->client->loginUser($this->createUserWithStatus('admin', UserStatusType::ADMIN, 'ROLE_ADMIN'));

        $this->client->request('GET', '/albums');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Holidays');
        $this->assertSelectorTextContains('.gallery-locked', 'The gallery is locked: only administrators can see it.');
        $this->assertSelectorExists('.gallery-locked a[href="/admin/maintenance"]');
    }

    public function testNoReminderForAdministratorsWhileTheGalleryIsOpen(): void
    {
        $this->client->loginUser($this->createUserWithStatus('admin', UserStatusType::ADMIN, 'ROLE_ADMIN'));

        $this->client->request('GET', '/albums');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.gallery-locked');
    }

    public function testDataIsNotServedEither(): void
    {
        $this->lockGallery();

        $this->client->request('GET', '/feed/some-feed');

        $this->assertResponseStatusCodeSame(503);
        $this->assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        $this->assertSame(self::LOCKED_MESSAGE, $this->client->getResponse()->getContent());
    }

    public function testAnUnlockedGalleryIsOpenToVisitors(): void
    {
        $this->client->request('GET', '/albums');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Holidays');
    }

    private function lockGallery(): void
    {
        $config = new Config();
        $config->setParam('gallery_locked');
        $config->setValue('true');
        $config->setType(ConfEnum::BOOLEAN);
        $this->getEntityManager()->persist($config);
        $this->getEntityManager()->flush();
    }

    private function createUserWithStatus(string $username, UserStatusType $status, string $role): User
    {
        return UserFactory::new(['username' => $username])
            ->withUserInfos([...$this->userInfos(), 'status' => $status])
            ->afterInstantiate(static fn (User $user) => $user->addRole($role))
            ->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function userInfos(): array
    {
        return ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
    }
}
