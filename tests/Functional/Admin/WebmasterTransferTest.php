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
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class WebmasterTransferTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $webmaster;
    private User $admin;
    private User $john;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $guest = $this->createUser('guest', UserStatusType::GUEST);
        $this->webmaster = $this->createUser('webmaster', UserStatusType::WEBMASTER);
        $this->admin = $this->createUser('admin', UserStatusType::ADMIN);
        $this->john = $this->createUser('john');
        foreach ([$guest, $this->webmaster, $this->admin, $this->john] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $this->client->loginUser($this->webmaster);
    }

    public function testTheWebmasterGivesTheirStatusToAnAdministrator(): void
    {
        $crawler = $this->client->request('GET', $this->editUrl($this->admin));
        $this->client->submit($crawler->selectButton('Make this user the webmaster')->form());

        $this->assertResponseRedirects('/identification');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[name="_username"]');
        $this->assertSame(UserStatusType::WEBMASTER, $this->savedStatus($this->admin));
        $this->assertSame(UserStatusType::ADMIN, $this->savedStatus($this->webmaster));
    }

    public function testTheTransferNeedsAToken(): void
    {
        $this->client->request('POST', $this->transferUrl($this->admin), ['_token' => 'forged']);

        $this->assertResponseRedirects($this->editUrl($this->admin));
        $this->assertSame(UserStatusType::ADMIN, $this->savedStatus($this->admin));
        $this->assertSame(UserStatusType::WEBMASTER, $this->savedStatus($this->webmaster));
    }

    public function testOnlyAnAdministratorCanBecomeTheWebmaster(): void
    {
        $token = $this->client->request('GET', $this->editUrl($this->admin))->filter('form[action$="/webmaster"] input[name="_token"]')->attr('value');
        $crawler = $this->client->request('GET', $this->editUrl($this->john));
        $this->assertCount(0, $crawler->selectButton('Make this user the webmaster'));

        $this->client->request('POST', $this->transferUrl($this->john), ['_token' => $token]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertSame(UserStatusType::NORMAL, $this->savedStatus($this->john));
        $this->assertSame(UserStatusType::WEBMASTER, $this->savedStatus($this->webmaster));
    }

    public function testAnAdministratorCannotTakeTheStatus(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $this->editUrl($this->admin));
        $this->assertCount(0, $crawler->selectButton('Make this user the webmaster'));

        $this->client->request('POST', $this->transferUrl($this->admin));

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertSame(UserStatusType::ADMIN, $this->savedStatus($this->admin));
    }

    public function testTheStatusCannotBeGivenWithTheFormOfTheUser(): void
    {
        $crawler = $this->client->request('GET', $this->editUrl($this->admin));
        $this->assertCount(0, $crawler->filter('select[name$="[status]"] option[value="webmaster"]'));
        $form = $crawler->selectButton('user_profile[validate]')->form();
        $values = $form->getPhpValues();
        array_walk_recursive($values, static function (mixed &$value, string|int $key): void {
            if ($key === 'status') {
                $value = 'webmaster';
            }
        });

        $this->client->request('POST', $form->getUri(), $values);

        $this->assertSame(UserStatusType::ADMIN, $this->savedStatus($this->admin));
        $this->assertCount(0, $this->client->request('GET', '/admin/users')->filter('[data-action-field="status"] option[value="webmaster"]'));
    }

    public function testTheDashboardWarnsAboutSeveralWebmasters(): void
    {
        $this->client->request('GET', '/admin/');
        $this->assertSelectorNotExists('#several-webmasters');

        $second = $this->createUser('second', UserStatusType::WEBMASTER);
        $second->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/admin/');
        $this->assertSelectorExists('#several-webmasters');
        $this->assertSame(['webmaster', 'second'], $crawler->filter('#several-webmasters a')->each(static fn ($link): string => $link->text()));

        $crawler = $this->client->request('GET', $this->editUrl($second));
        $statusField = (string) $crawler->filter('select[name$="[status]"]')->attr('name');
        $this->client->submitForm('user_profile[validate]', [$statusField => 'admin']);
        $this->assertSame(UserStatusType::ADMIN, $this->savedStatus($second));
        $this->client->request('GET', '/admin/');
        $this->assertSelectorNotExists('#several-webmasters');
    }

    private function editUrl(User $user): string
    {
        return sprintf('/admin/users/%d/edit', $user->getId());
    }

    private function transferUrl(User $user): string
    {
        return sprintf('/admin/users/%d/webmaster', $user->getId());
    }

    private function savedStatus(User $user): ?UserStatusType
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(User::class)->find($user->getId())?->getUserInfos()->getStatus();
    }
}
