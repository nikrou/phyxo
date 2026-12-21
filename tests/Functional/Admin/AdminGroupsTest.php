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

use App\Entity\Group;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminGroupsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testAddingAGroupRedirectsToTheGroups(): void
    {
        $client = $this->createAdminClient();

        $crawler = $client->request('GET', '/admin/groups');
        $client->submit($crawler->selectButton('Add')->form(['groupname' => 'Family']));

        $this->assertResponseRedirects('/admin/groups');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'group "Family" added');
    }

    public function testMergingIntoAnExistingNameKeepsTheGroups(): void
    {
        $client = $this->createAdminClient();
        $family = $this->createGroup('Family');
        $friends = $this->createGroup('Friends');

        $crawler = $client->request('GET', '/admin/groups');
        $form = $crawler->filter('form[name="groups-action"]')->form();
        $form['group_selection'][0]->tick();
        $form['group_selection'][1]->tick();
        $form['merge'] = 'Family';
        // the script of the page sets the action of the form to the selected action
        $mergeUrl = (string) $crawler->filter('#action_merge')->attr('data-action');
        $client->request('POST', $mergeUrl, $form->getPhpValues());

        $this->assertResponseRedirects('/admin/groups');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-error, .alert-danger', 'This name is already used by another group.');
        $this->getEntityManager()->clear();
        $this->assertSame(
            ['Family', 'Friends'],
            array_map(fn (Group $group): string => $group->getName(), $this->getEntityManager()->getRepository(Group::class)->findBy([], ['name' => 'ASC']))
        );
        $this->assertNotNull($this->getEntityManager()->find(Group::class, $family->getId()));
        $this->assertNotNull($this->getEntityManager()->find(Group::class, $friends->getId()));
    }

    private function createGroup(string $name): Group
    {
        $group = new Group();
        $group->setName($name);
        $this->getEntityManager()->persist($group);
        $this->getEntityManager()->flush();

        return $group;
    }

    private function createAdminClient(): KernelBrowser
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez');
        $admin->getUserInfos()->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $client->loginUser($admin);

        return $client;
    }
}
