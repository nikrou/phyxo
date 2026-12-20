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
}
