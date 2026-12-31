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

    public function testTheBreadcrumbNamesThePage(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->createUser('guest', UserStatusType::GUEST);
        $john = $this->createUser('john');
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        foreach ([$admin, $john] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        $client->request('GET', sprintf('/admin/users/%d/edit', $john->getId()));
        $this->assertSelectorTextSame('.breadcrumb-item:last-child', 'Edit user');

        $client->request('GET', '/admin/users/add');
        $this->assertSelectorTextSame('.breadcrumb-item:last-child', 'Add new user');
    }

    public function testAnAdministratorCannotChangeAnotherAccountThanTheOneOfThePage(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->createUser('guest', UserStatusType::GUEST);
        $webmaster = $this->createUser('webmaster', UserStatusType::WEBMASTER)->setMailAddress('webmaster@example.org');
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $john = $this->createUser('john');
        foreach ([$admin, $john] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        $form = $client->request('GET', sprintf('/admin/users/%d/edit', $john->getId()))->selectButton('user_profile[validate]')->form();
        $values = $form->getPhpValues();
        $values['user_profile']['user_fields']['mail_address'] = 'john@example.org';
        $client->request('POST', $form->getUri(), array_replace_recursive($values, ['user_profile' => ['id' => (string) $webmaster->getId()]]));
        $this->assertSame('webmaster@example.org', $this->savedMailAddress($webmaster));

        $client->request('POST', $form->getUri(), $values);
        $this->assertResponseRedirects('/admin/users');
        $this->assertSame('john@example.org', $this->savedMailAddress($john));
    }

    private function savedMailAddress(User $user): ?string
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(User::class)->find($user->getId())?->getMailAddress();
    }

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
        foreach ([$admin, $john] as $user) {
            $user->getUserInfos()->setTheme('treflez');
            $user->getUserInfos()->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        $client->request('GET', sprintf('/admin/users/%d/edit', $webmaster->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $crawler = $client->request('GET', sprintf('/admin/users/%d/edit', $john->getId()));
        $this->assertResponseIsSuccessful();
        $statusField = (string) $crawler->filter('select[name$="[status]"]')->attr('name');
        $client->submitForm('user_profile[validate]', [$statusField => 'admin']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->getEntityManager()->clear();
        $repository = $this->getEntityManager()->getRepository(User::class);
        $this->assertSame(UserStatusType::ADMIN, $repository->find($admin->getId())?->getUserInfos()->getStatus());
        $this->assertSame(UserStatusType::NORMAL, $repository->find($john->getId())?->getUserInfos()->getStatus());
    }
}
