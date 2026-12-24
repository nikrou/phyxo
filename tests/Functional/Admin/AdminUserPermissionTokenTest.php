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

use App\Entity\Album;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminUserPermissionTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testAFormOfAnotherSiteDoesNotGiveAccessToAnAlbum(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $john = $this->createUser('john');
        $private = $this->createAlbum('Private')->setStatus('private');
        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        $url = sprintf('/admin/users/%d/perm', $john->getId());
        $client->request('POST', $url, ['trueify' => '1', 'cat_false' => [$private->getId()], '_csrf_token' => 'forged']);

        $this->assertResponseRedirects($url);
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->getEntityManager()->clear();
        $this->assertCount(0, $this->getEntityManager()->find(Album::class, $private->getId())->getUserAccess());
    }
}
