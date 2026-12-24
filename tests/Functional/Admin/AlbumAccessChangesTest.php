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
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The albums forbidden to each user are cached: a change made in the administration must apply to the next page of the user.
 */
class AlbumAccessChangesTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $admin;
    private User $john;
    private User $mary;
    private Group $family;
    private Album $holidays;
    private Album $summer;
    private Album $private;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();

        $this->admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $this->john = $this->createUser('john');
        $this->mary = $this->createUser('mary');
        foreach ([$this->admin, $this->john, $this->mary] as $user) {
            $user->getUserInfos()->setTheme('treflez');
            $user->getUserInfos()->setLanguage('en_GB');
        }

        $this->family = new Group();
        $this->family->setName('Family');
        $this->getEntityManager()->persist($this->family);

        $this->holidays = $this->createAlbum('Holidays');
        $this->summer = $this->createAlbum('Summer', $this->holidays);
        $this->private = $this->createAlbum('Private', null, Album::STATUS_PRIVATE);
        foreach ([$this->holidays, $this->summer, $this->private] as $album) {
            $this->createImage('Photo of ' . $album->getName(), [$album]);
        }

        $this->getEntityManager()->flush();
    }

    public function testAnAlbumMadePrivateOnTheOptionsPageIsForbidden(): void
    {
        $this->assertAllowed($this->john, $this->holidays);
        $this->submit('/admin/albums/options/status', ['falsify' => '1', 'cat_true' => [$this->holidays->getId()]]);
        $this->assertForbidden($this->john, $this->holidays);
        $this->assertForbidden($this->john, $this->summer);

        $this->submit('/admin/albums/options/status', ['trueify' => '1', 'cat_false' => [$this->holidays->getId()]]);
        $this->assertAllowed($this->john, $this->holidays);
    }

    public function testAnAlbumLockedOnTheOptionsPageIsForbidden(): void
    {
        $this->assertAllowed($this->john, $this->holidays);
        $this->submit('/admin/albums/options/lock', ['falsify' => '1', 'cat_true' => [$this->holidays->getId()]]);
        $this->assertForbidden($this->john, $this->holidays);
    }

    public function testAnAlbumLockedOnItsPageIsForbidden(): void
    {
        $this->assertAllowed($this->john, $this->holidays);
        $this->submit(sprintf('/admin/album/%d/edit', $this->holidays->getId()), ['submit' => '1', 'name' => 'Holidays', 'visible' => 'true']);
        $this->assertForbidden($this->john, $this->holidays);
    }

    public function testAnAlbumMovedIntoAPrivateOneIsForbiddenWithItsSubAlbums(): void
    {
        $this->allow($this->john, $this->summer);
        $this->assertAllowed($this->john, $this->holidays);
        $this->assertAllowed($this->john, $this->summer);

        $this->submit('/admin/albums/move', ['selection' => [$this->holidays->getId()], 'parent' => $this->private->getId()]);

        $this->assertForbidden($this->john, $this->holidays);
        $this->assertForbidden($this->john, $this->summer);
    }

    public function testMakingAnAlbumPrivateKeepsItsPermissionsAndRemovesTheInconsistentOnesOfItsSubAlbums(): void
    {
        $this->allow($this->john, $this->holidays);
        $this->allow($this->john, $this->summer);
        $this->allow($this->mary, $this->summer);

        $this->submit('/admin/albums/options/status', ['falsify' => '1', 'cat_true' => [$this->holidays->getId()]]);

        $this->assertAllowed($this->john, $this->holidays);
        $this->assertAllowed($this->john, $this->summer);
        $this->assertForbidden($this->mary, $this->summer);
    }

    public function testTheAccessOfAUserIsGrantedThenRevoked(): void
    {
        $url = sprintf('/admin/users/%d/perm', $this->john->getId());
        $this->assertForbidden($this->john, $this->private);

        $this->submit($url, ['trueify' => '1', 'cat_false' => [$this->private->getId()]], $url);
        $this->assertAllowed($this->john, $this->private);

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter(sprintf('select[name="cat_true[]"] option[value="%d"]', $this->private->getId())));

        $this->submit($url, ['falsify' => '1', 'cat_true' => [$this->private->getId()]], $url);
        $this->assertForbidden($this->john, $this->private);
    }

    public function testTheAccessOfAGroupIsGrantedThenRevoked(): void
    {
        $this->john->addGroup($this->family);
        $this->getEntityManager()->flush();
        $url = sprintf('/admin/groups/%d/permissions', $this->family->getId());
        $this->assertForbidden($this->john, $this->private);

        $this->submit($url, ['trueify' => '1', 'cat_false' => [$this->private->getId()]], $url);
        $this->assertAllowed($this->john, $this->private);

        $this->submit($url, ['falsify' => '1', 'cat_true' => [$this->private->getId()]], $url);
        $this->assertForbidden($this->john, $this->private);
    }

    public function testDeletingAGroupRevokesTheAccessOfItsUsers(): void
    {
        $this->john->addGroup($this->family);
        $this->private->addGroupAccess($this->family);
        $this->getEntityManager()->flush();
        $this->assertAllowed($this->john, $this->private);

        $this->submit('/admin/groups/delete', ['group_selection' => [$this->family->getId()], 'confirm_deletion' => '1'], '/admin/groups');
        $this->assertForbidden($this->john, $this->private);
    }

    public function testAUserOrAGroupRemovedFromThePermissionsOfAnAlbumLosesItsAccess(): void
    {
        $this->mary->addGroup($this->family);
        $this->getEntityManager()->flush();
        $url = sprintf('/admin/album/%d/permissions', $this->private->getId());

        $this->submit($url, ['status' => 'private', 'users' => [$this->john->getId()], 'groups' => [$this->family->getId()]]);
        $this->assertAllowed($this->john, $this->private);
        $this->assertAllowed($this->mary, $this->private);

        $this->submit($url, ['status' => 'private', 'users' => [$this->admin->getId()]]);
        $this->assertForbidden($this->john, $this->private);
        $this->assertForbidden($this->mary, $this->private);
    }

    public function testTheStatusChosenOnThePermissionsPageAppliesAtOnce(): void
    {
        $url = sprintf('/admin/album/%d/permissions', $this->holidays->getId());
        $this->assertAllowed($this->mary, $this->holidays);

        $this->submit($url, ['status' => 'private', 'users' => [$this->john->getId()], 'apply_on_sub' => 'on']);
        $this->assertAllowed($this->john, $this->holidays);
        $this->assertAllowed($this->john, $this->summer);
        $this->assertForbidden($this->mary, $this->holidays);
        $this->assertForbidden($this->mary, $this->summer);

        $this->submit($url, ['status' => 'public']);
        $this->assertAllowed($this->mary, $this->holidays);
    }

    public function testALowerPrivacyLevelAppliesAtOnce(): void
    {
        $secret = $this->createAlbum('Secret');
        $this->createImage('Hidden', [$secret], UserPrivacyLevelType::FAMILY);
        $this->john->getUserInfos()->setLevel(UserPrivacyLevelType::FAMILY);
        $this->getEntityManager()->flush();
        $this->assertAllowed($this->john, $secret);

        $this->getEntityManager()->clear();
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', sprintf('/admin/users/%d/edit', $this->john->getId()));
        $levelField = (string) $crawler->filter('select[name$="[level]"]')->attr('name');
        $this->client->submitForm('user_profile[validate]', [$levelField => (string) UserPrivacyLevelType::DEFAULT->value]);
        $this->assertResponseRedirects('/admin/users');

        $this->assertForbidden($this->john, $secret);
    }

    private function allow(User $user, Album $album): void
    {
        $album->addUserAccess($user);
        $this->getEntityManager()->flush();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function submit(string $url, array $data, ?string $pageWithToken = null): void
    {
        $this->getEntityManager()->clear();
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', $pageWithToken ?? $url);
        foreach (['_csrf_token', '_token'] as $name) {
            $field = $crawler->filter(sprintf('input[name="%s"]', $name));
            if ($field->count() > 0) {
                $data[$name] = $field->attr('value');
            }
        }

        $this->client->request('POST', $url, $data);
        $this->assertLessThan(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
    }

    private function assertAllowed(User $user, Album $album): void
    {
        $this->assertSame(Response::HTTP_OK, $this->requestAlbum($user, $album));
    }

    private function assertForbidden(User $user, Album $album): void
    {
        $this->assertSame(Response::HTTP_FORBIDDEN, $this->requestAlbum($user, $album));
    }

    private function requestAlbum(User $user, Album $album): int
    {
        $this->getEntityManager()->clear();
        $this->client->loginUser($user);
        $this->client->request('GET', sprintf('/album/%d', $album->getId()));

        return $this->client->getResponse()->getStatusCode();
    }
}
