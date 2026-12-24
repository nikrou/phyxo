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

use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TagModerationTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $webmaster;
    private User $john;
    private Image $lake;
    private Tag $sea;
    private Tag $sun;

    protected function setUp(): void
    {
        $_SERVER['SERVER_PROTOCOL'] ??= 'HTTP/1.1';
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->webmaster = $this->createUser('webmaster', UserStatusType::WEBMASTER);
        $this->webmaster->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->john = $this->createUser('john');
        $this->john->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->lake = $this->createImage('Lake', [$this->createAlbum('Holidays')]);
        $this->sea = $this->createTag('sea', [$this->lake]);
        $this->sun = $this->createTag('sun', []);
        $this->getEntityManager()->flush();
    }

    protected function tearDown(): void
    {
        $_POST = [];
        parent::tearDown();
    }

    public function testChangesArePublishedImmediatelyByDefault(): void
    {
        $this->configure([]);

        $this->setTags([$this->sun]);

        $this->assertSame(['sun' => 'accepted'], $this->savedTags());
    }

    public function testAddedTagsAreModerated(): void
    {
        $this->configure(['who_add' => ['tags_publish_immediately']]);

        $this->setTags([$this->sea, $this->sun]);

        $this->assertSame(['sea' => 'accepted', 'sun' => 'addition proposed'], $this->savedTags());
    }

    public function testDeletedTagsAreModerated(): void
    {
        $this->configure(['who_delete' => ['tags_delete_immediately']]);

        $this->setTags([$this->sun]);

        $this->assertSame(['sea' => 'deletion proposed', 'sun' => 'accepted'], $this->savedTags());
    }

    public function testRemovingEveryTagIsModerated(): void
    {
        $this->configure(['who_delete' => ['tags_delete_immediately']]);

        $this->setTags([]);

        $this->assertSame(['sea' => 'deletion proposed'], $this->savedTags());
    }

    public function testPendingTagsAreShownToTheirAuthor(): void
    {
        $this->configure(['who_add' => ['tags_publish_immediately'], 'who_delete' => ['tags_delete_immediately'], 'display_pending' => ['tags_show_pending_added', 'tags_show_pending_deleted']]);

        $this->setTags([$this->sun]);

        $this->assertSame(['sea', 'sun'], $this->shownTags());
    }

    public function testPendingAddedTagsAreHiddenByDefault(): void
    {
        $this->configure(['who_add' => ['tags_publish_immediately']]);

        $this->setTags([$this->sea, $this->sun]);

        $this->assertSame(['sea'], $this->shownTags());
    }

    public function testOnlyExistingTagsCanBeChosen(): void
    {
        $this->configure(['who_add' => ['tags_existing_only']]);

        $this->client->request('GET', $this->pictureUrl());

        $this->assertResponseIsSuccessful();
        $this->assertTrue(str_contains((string) $this->client->getResponse()->getContent(), 'user_tags.allow_creation = 0;'));
    }

    /**
     * An installation upgraded from an old version has the previous parameters only.
     */
    #[DataProvider('previousParameters')]
    public function testThePreviousParameterIsUsedUntilThePermissionsAreSaved(string $value, string $expected): void
    {
        $this->configure([]);
        foreach (['tags_publish_immediately', 'tags_delete_immediately'] as $parameter) {
            $this->getEntityManager()->getConnection()->executeStatement(
                sprintf('DELETE FROM %sconfig WHERE param = ?', $_SERVER['DATABASE_PREFIX'] ?? 'phyxo_'),
                [$parameter]
            );
        }
        static::getContainer()->get(Conf::class)->addOrUpdateParam('publish_tags_immediately', $value, ConfEnum::STRING);

        $this->setTags([$this->sea, $this->sun]);

        $this->assertSame(['sea' => 'accepted', 'sun' => $expected], $this->savedTags());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function previousParameters(): iterable
    {
        yield 'moderated' => ['0', 'addition proposed'];
        yield 'published immediately' => ['1', 'accepted'];
    }

    public function testTheProposalOfAnotherUserIsNotChanged(): void
    {
        $this->configure(['who_add' => ['tags_publish_immediately'], 'who_delete' => ['tags_delete_immediately']]);
        $this->propose($this->sun, $this->lake, ImageTag::STATUS_TO_ADD);

        $this->setTags([$this->sea]);

        $this->assertSame(['sea' => 'accepted', 'sun' => 'addition proposed'], $this->savedTags());
    }

    public function testAProposedAdditionIsWithdrawnWithoutModeration(): void
    {
        $this->configure(['who_add' => ['tags_publish_immediately'], 'who_delete' => ['tags_delete_immediately'], 'display_pending' => ['tags_show_pending_added']]);
        $this->setTags([$this->sea, $this->sun]);

        $this->setTags([$this->sea]);

        $this->assertSame(['sea' => 'accepted'], $this->savedTags());
    }

    public function testRejectedAdditionIsRemovedAndRejectedDeletionKeepsTheTag(): void
    {
        $this->requestDeletion($this->sea, $this->lake);
        $this->propose($this->sun, $this->lake, ImageTag::STATUS_TO_ADD);

        $this->decide('reject', [(int) $this->lake->getId() => [$this->sea->getId(), $this->sun->getId()]]);

        $this->assertSame(['sea' => 'accepted'], $this->savedTags());
    }

    public function testProposalsOfSeveralPhotosAreValidated(): void
    {
        $beach = $this->createImage('Beach', [$this->lake->getImageAlbums()->first()->getAlbum()]);
        $this->propose($this->sun, $beach, ImageTag::STATUS_TO_ADD);
        $this->propose($this->sun, $this->lake, ImageTag::STATUS_TO_ADD);
        $this->requestDeletion($this->sea, $this->lake);

        $this->decide('validate', [(int) $beach->getId() => [$this->sun->getId()], (int) $this->lake->getId() => [$this->sun->getId(), $this->sea->getId()]]);

        $this->assertSame(['sun' => 'accepted'], $this->savedTags());
    }

    private function propose(Tag $tag, Image $image, int $status): void
    {
        $entityManager = $this->getEntityManager();
        $entityManager->persist(
            new ImageTag()
                ->setTag($entityManager->find(Tag::class, $tag->getId()))
                ->setImage($entityManager->find(Image::class, $image->getId()))
                ->setCreatedBy($entityManager->find(User::class, $this->webmaster->getId()))
                ->setStatus($status)
                ->setValidated(false)
        );
        $entityManager->flush();
    }

    private function requestDeletion(Tag $tag, Image $image): void
    {
        $imageTag = $this->getEntityManager()->getRepository(ImageTag::class)->findOneBy(['tag' => $tag->getId(), 'image' => $image->getId()]);
        $imageTag->setStatus(ImageTag::STATUS_TO_DELETE)->setValidated(false)->setCreatedBy($this->getEntityManager()->find(User::class, $this->webmaster->getId()));
        $this->getEntityManager()->flush();
    }

    /**
     * @param array<int, list<?int>> $tagIds
     */
    private function decide(string $decision, array $tagIds): void
    {
        $this->client->loginUser($this->webmaster);
        $token = $this->client->request('GET', '/admin/tags/pending')->filter('input[name="_csrf_token"]')->attr('value');
        $this->client->request('POST', '/admin/tags/pending', [$decision => 'Submit', 'tag_ids' => $tagIds, '_csrf_token' => $token]);
        $this->assertTrue($this->client->getResponse()->isSuccessful(), (string) $this->client->getResponse()->headers->get('X-Debug-Exception'));
    }

    /**
     * @param array<string, list<string>> $checked
     */
    private function configure(array $checked): void
    {
        $this->client->loginUser($this->webmaster);
        $crawler = $this->client->request('GET', '/admin/tags/permissions');
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="tag_permissions"]')->form();
        $form['tag_permissions[who_add][tags_permission_add]'] = UserStatusType::NORMAL->value;
        $form['tag_permissions[who_delete][tags_permission_delete]'] = UserStatusType::NORMAL->value;
        foreach ($checked as $group => $names) {
            foreach ($names as $name) {
                $form[sprintf('tag_permissions[%s][%s]', $group, $name)]->tick();
            }
        }
        $this->client->submit($form);
        $this->assertResponseIsSuccessful();
        $this->client->loginUser($this->john);
    }

    /**
     * @param list<Tag> $tags
     */
    private function setTags(array $tags): void
    {
        $_POST = ['method' => 'pwg.images.setRelatedTags', 'image_id' => (int) $this->lake->getId(), 'tags' => array_map(static fn (Tag $tag): string => '~~' . $tag->getId() . '~~', $tags)];
        $this->client->request('POST', '/ws', $_POST);
        $this->assertResponseIsSuccessful();
        $this->assertSame('ok', json_decode((string) $this->client->getResponse()->getContent(), true)['stat'], (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return array<string, string>
     */
    private function savedTags(): array
    {
        $this->getEntityManager()->clear();
        $tags = [];
        foreach ($this->getEntityManager()->getRepository(ImageTag::class)->findBy(['image' => $this->lake->getId()]) as $imageTag) {
            $proposal = $imageTag->getStatus() === ImageTag::STATUS_TO_ADD ? 'addition proposed' : 'deletion proposed';
            $tags[(string) $imageTag->getTag()->getName()] = $imageTag->isValidated() ? 'accepted' : $proposal;
        }
        ksort($tags);

        return $tags;
    }

    /**
     * @return list<string>
     */
    private function shownTags(): array
    {
        $crawler = $this->client->request('GET', $this->pictureUrl());
        $this->assertResponseIsSuccessful();
        $names = $crawler->filter('#Tags a[href*="/tags/"]')->each(static fn ($link): string => trim($link->text()));
        sort($names);

        return array_values(array_unique($names));
    }

    private function pictureUrl(): string
    {
        return sprintf('/picture/%d/album/%d', $this->lake->getId(), $this->lake->getImageAlbums()->first()->getAlbum()->getId());
    }
}
