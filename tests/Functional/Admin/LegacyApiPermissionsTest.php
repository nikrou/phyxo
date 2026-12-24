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
use App\Entity\Group;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class LegacyApiPermissionsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $john;
    private User $mary;
    private Group $family;
    private Group $friends;
    private Album $album;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->insertInstallationConfiguration();
        $this->john = $this->createUser('john');
        $this->mary = $this->createUser('mary');
        $this->family = new Group()->setName('family');
        $this->friends = new Group()->setName('friends');
        $this->getEntityManager()->persist($this->family);
        $this->getEntityManager()->persist($this->friends);
        $this->album = $this->createAlbum('Private', null, Album::STATUS_PRIVATE);
        $this->client->loginUser($this->createUser('admin', UserStatusType::WEBMASTER));
    }

    protected function tearDown(): void
    {
        $_POST = [];
        parent::tearDown();
    }

    public function testAddAllowsOnlyTheGivenUsersAndGroups(): void
    {
        $this->call('pwg.permissions.add', ['user_id' => [$this->john->getId()]]);
        $this->assertAccess(['john'], []);

        $this->call('pwg.permissions.add', ['group_id' => [$this->family->getId()]]);
        $this->assertAccess(['john'], ['family']);
    }

    public function testRemoveOnlyTheGivenUsersAndGroups(): void
    {
        foreach ([$this->john, $this->mary] as $user) {
            $this->album->addUserAccess($user);
        }

        foreach ([$this->family, $this->friends] as $group) {
            $this->album->addGroupAccess($group);
        }

        $this->getEntityManager()->flush();

        $this->call('pwg.permissions.remove', ['user_id' => [$this->john->getId()]]);
        $this->assertAccess(['mary'], ['family', 'friends']);

        $this->call('pwg.permissions.remove', ['group_id' => [$this->friends->getId()]]);
        $this->assertAccess(['mary'], ['family']);
    }

    /**
     * @param array<string, list<int|null>> $parameters
     */
    private function call(string $method, array $parameters): void
    {
        $parameters = ['method' => $method, 'cat_id' => [$this->album->getId()], ...$parameters];
        // read by Server::isPost()
        $_POST = $parameters;
        $this->client->request('POST', '/ws', $parameters);
        $this->assertResponseIsSuccessful();
    }

    /**
     * @param list<string> $users
     * @param list<string> $groups
     */
    private function assertAccess(array $users, array $groups): void
    {
        $this->getEntityManager()->clear();
        $album = $this->getEntityManager()->find(Album::class, $this->album->getId());
        $this->assertInstanceOf(Album::class, $album);
        $userNames = $album->getUserAccess()->map(static fn (User $user): string => $user->getUsername())->getValues();
        $groupNames = $album->getGroupAccess()->map(static fn (Group $group): string => $group->getName())->getValues();
        sort($userNames);
        sort($groupNames);
        $this->assertSame($users, $userNames);
        $this->assertSame($groups, $groupNames);
    }
}
