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
use App\Entity\ImageTag;
use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminTagAndGroupTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private int $tagId;
    private int $proposedTagId;
    private int $imageId;
    private int $groupId;
    private int $albumId;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        $private = $this->createAlbum('Private')->setStatus('private');
        $family = new Group();
        $family->setName('Family');
        $this->getEntityManager()->persist($family);
        $this->getEntityManager()->flush();

        $this->tagId = $this->createTag('Unused', [])->getId();
        $beach = $this->createImage('Beach', [$private]);
        $this->imageId = $beach->getId();
        $this->proposedTagId = $this->createTag('Proposed', [$beach], false)->getId();
        $this->groupId = $family->getId();
        $this->albumId = $private->getId();
        $this->client->loginUser($admin);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function actions(): iterable
    {
        yield 'add a tag' => ['/admin/tags/add', ['add_tag' => 'Forged']];
        yield 'delete a tag' => ['/admin/tags/actions', ['action' => 'delete', 'tags' => ['TAG'], 'confirm_deletion' => '1']];
        yield 'validate a proposed tag' => ['/admin/tags/pending', ['tag_ids' => ['IMAGE' => ['PROPOSED']], 'validate' => 'Validate']];
        yield 'reject a proposed tag' => ['/admin/tags/pending', ['tag_ids' => ['IMAGE' => ['PROPOSED']], 'reject' => 'Reject']];
        yield 'add a group' => ['/admin/groups', ['groupname' => 'Forged']];
        yield 'rename a group' => ['/admin/groups/rename', ['group_selection' => ['GROUP'], 'rename_GROUP' => 'Forged']];
        yield 'duplicate a group' => ['/admin/groups/duplicate', ['group_selection' => ['GROUP'], 'duplicate_GROUP' => 'Forged']];
        yield 'toggle the default group' => ['/admin/groups/toggle_default', ['group_selection' => ['GROUP']]];
        yield 'delete a group' => ['/admin/groups/delete', ['group_selection' => ['GROUP'], 'confirm_deletion' => '1']];
        yield 'give access to an album' => ['/admin/groups/GROUP/permissions', ['trueify' => '1', 'cat_false' => ['ALBUM']]];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('actions')]
    public function testAFormOfAnotherSiteChangesNothing(string $url, array $data): void
    {
        $ids = ['TAG' => (string) $this->tagId, 'PROPOSED' => (string) $this->proposedTagId, 'IMAGE' => (string) $this->imageId, 'GROUP' => (string) $this->groupId, 'ALBUM' => (string) $this->albumId];
        $data = json_decode(strtr(json_encode($data, JSON_THROW_ON_ERROR), $ids), true, flags: JSON_THROW_ON_ERROR);

        $this->client->request('POST', strtr($url, $ids), [...$data, '_csrf_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertNothingChanged();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function links(): iterable
    {
        yield 'add a tag' => ['/admin/tags/add'];
        yield 'change tags' => ['/admin/tags/actions'];
        yield 'delete a group' => ['/admin/groups/delete'];
    }

    #[DataProvider('links')]
    public function testALinkIsRefused(string $url): void
    {
        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    public function testALinkDoesNotDeleteTheOrphanTags(): void
    {
        $this->client->request('GET', '/admin/tags/delete_orphans');

        $this->assertNothingChanged();
    }

    public function testATagIsAddedFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/admin/tags');
        $this->client->submit($crawler->selectButton('Submit')->form(['add_tag' => 'Sea']));

        $this->assertResponseRedirects('/admin/tags');
        $this->assertSame(['Proposed', 'Sea', 'Unused'], $this->findNames(Tag::class));
    }

    public function testATagIsDeletedFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/admin/tags');
        $form = $crawler->selectButton('Apply action')->form();
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'action' => 'delete', 'tags' => [$this->tagId], 'confirm_deletion' => '1']);

        $this->assertResponseRedirects('/admin/tags');
        $this->assertSame(['Proposed'], $this->findNames(Tag::class));
    }

    public function testAGroupIsRenamedFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/admin/groups');
        $values = $crawler->filter('form[name="groups-action"]')->form()->getPhpValues();
        // the script of the page sets the action of the form to the selected action
        $renameUrl = (string) $crawler->filter('#action_rename')->attr('data-action');
        $this->client->request('POST', $renameUrl, [...$values, 'group_selection' => [$this->groupId], 'rename_' . $this->groupId => 'Friends']);

        $this->assertResponseRedirects('/admin/groups');
        $this->assertSame(['Friends'], $this->findNames(Group::class));
    }

    private function assertNothingChanged(): void
    {
        $this->assertSame(['Proposed', 'Unused'], $this->findNames(Tag::class));
        $imageTags = $this->getEntityManager()->getRepository(ImageTag::class)->findAll();
        $this->assertCount(1, $imageTags);
        $this->assertFalse($imageTags[0]->isValidated());
        $this->assertSame(['Family'], $this->findNames(Group::class));
        $family = $this->getEntityManager()->find(Group::class, $this->groupId);
        $this->assertFalse($family->isDefault());
        $this->assertCount(0, $family->getGroupAccess());
    }

    /**
     * @param class-string<Tag|Group> $class
     *
     * @return string[]
     */
    private function findNames(string $class): array
    {
        $this->getEntityManager()->clear();

        return array_map(fn (Tag|Group $entity): string => $entity->getName(), $this->getEntityManager()->getRepository($class)->findBy([], ['name' => 'ASC']));
    }
}
