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

namespace App\Tests\Functional\Admin;

use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Only webmasters manage administrators and webmasters.
 */
class AdminUserEditTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testAdministratorsCannotEscalate(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();

        $this->createUser('guest', UserStatusType::GUEST);
        $webmaster = $this->createUser('webmaster', UserStatusType::WEBMASTER);
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $john = $this->createUser('john');
        foreach ([$webmaster, $admin, $john] as $user) {
            $user->getUserInfos()->setTheme('treflez');
            $user->getUserInfos()->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        $client->request('GET', sprintf('/admin/users/%d/edit', $webmaster->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        foreach ([[$admin, 'webmaster'], [$john, 'admin']] as [$user, $status]) {
            $crawler = $client->request('GET', sprintf('/admin/users/%d/edit', $user->getId()));
            $this->assertResponseIsSuccessful();
            $statusField = (string) $crawler->filter('select[name$="[status]"]')->attr('name');
            $client->submitForm('user_profile[validate]', [$statusField => $status]);
            $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $status);
        }

        $this->getEntityManager()->clear();
        $repository = $this->getEntityManager()->getRepository(User::class);
        $this->assertSame(UserStatusType::ADMIN, $repository->find($admin->getId())?->getUserInfos()->getStatus());
        $this->assertSame(UserStatusType::NORMAL, $repository->find($john->getId())?->getUserInfos()->getStatus());
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function refusedChanges(): iterable
    {
        yield 'webmaster status to a user' => ['john', ['status' => 'webmaster']];
        yield 'administrator status to a user' => ['john', ['status' => 'admin']];
        yield 'password of a webmaster' => ['webmaster', ['password' => 'stolen']];
        yield 'email of a webmaster' => ['webmaster', ['email' => 'stolen@example.com']];
        yield 'status of a webmaster' => ['webmaster', ['status' => 'normal']];
        yield 'password of another administrator' => ['other', ['password' => 'stolen']];
    }

    /**
     * @param array<string, string> $changes
     */
    #[DataProvider('refusedChanges')]
    public function testAdministratorsCannotEscalateWithTheLegacyApi(string $username, array $changes): void
    {
        $client = static::createClient();
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $this->createUser('webmaster', UserStatusType::WEBMASTER);
        $this->createUser('other', UserStatusType::ADMIN);
        $this->createUser('john');
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $user = $this->findUser($username);
        $before = [$user->getPassword(), $user->getMailAddress(), $user->getUserInfos()->getStatus()];

        $client->loginUser($admin);
        $response = $this->setInfo($client, ['user_id' => $user->getId(), ...$changes]);

        $this->assertSame('fail', $response['stat']);
        $this->assertSame(403, $response['err']);
        $user = $this->findUser($username);
        $this->assertSame($before, [$user->getPassword(), $user->getMailAddress(), $user->getUserInfos()->getStatus()]);
    }

    public function testAdministratorsStillChangeUsersAndWebmastersChangeAdministratorsWithTheLegacyApi(): void
    {
        $client = static::createClient();
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $webmaster = $this->createUser('webmaster', UserStatusType::WEBMASTER);
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $john = $this->createUser('john');
        foreach ([$webmaster, $admin] as $user) {
            $user->getUserInfos()->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();

        $client->loginUser($admin);
        $this->assertSame('ok', $this->setInfo($client, ['user_id' => $john->getId(), 'level' => 4, 'email' => 'john@example.com'])['stat']);
        $this->assertSame(UserPrivacyLevelType::FAMILY, $this->findUser('john')->getUserInfos()->getLevel());
        $this->assertSame('john@example.com', $this->findUser('john')->getMailAddress());
        $this->assertSame('ok', $this->setInfo($client, ['user_id' => $admin->getId(), 'email' => 'admin@example.com'])['stat']);

        $client->loginUser($webmaster);
        $this->assertSame('ok', $this->setInfo($client, ['user_id' => $john->getId(), 'status' => 'admin'])['stat']);
        $this->assertSame(UserStatusType::ADMIN, $this->findUser('john')->getUserInfos()->getStatus());
        $this->assertSame('ok', $this->setInfo($client, ['user_id' => $admin->getId(), 'status' => 'normal'])['stat']);
        $this->assertSame(UserStatusType::NORMAL, $this->findUser('admin')->getUserInfos()->getStatus());
    }

    private function findUser(string $username): User
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => $username]);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function setInfo(KernelBrowser $client, array $parameters): array
    {
        // the legacy API reads the superglobals
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $_POST = ['method' => 'pwg.users.setInfo', ...$parameters];
        try {
            $client->request('POST', '/ws', $_POST);
        } finally {
            $_POST = [];
            unset($_SERVER['SERVER_PROTOCOL']);
        }

        $this->assertJson((string) $client->getResponse()->getContent());

        return json_decode((string) $client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
