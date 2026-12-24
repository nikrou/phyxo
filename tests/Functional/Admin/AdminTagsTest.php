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
use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\TagProposal;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\TagProposalAction;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminTagsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private Album $album;

    private User $contributor;

    public function testValidatesThePendingTagsOfEveryPhoto(): void
    {
        $client = $this->createAdminClient();
        $sunset = $this->createPendingTag('Sunset', 'Peak');
        $lake = $this->createPendingTag('Lake', 'Shore');

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Validate')->form();
        $this->tick($form, $sunset);
        $this->tick($form, $lake);
        $client->submit($form);

        $this->assertResponseRedirects('/admin/tags/pending');
        $crawler = $client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Tags have been validated');
        $this->assertCount(0, $crawler->filter('#pending-tags tbody tr'));
        $this->assertCount(2, $this->findImageTags());
        $this->assertSame([], $this->findProposals());
    }

    public function testRejectsThePendingTagsOfEveryPhoto(): void
    {
        $client = $this->createAdminClient();
        $sunset = $this->createPendingTag('Sunset', 'Peak');
        $lake = $this->createPendingTag('Lake', 'Shore');

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Reject')->form();
        $this->tick($form, $sunset);
        $this->tick($form, $lake);
        $client->submit($form);

        $this->assertResponseRedirects('/admin/tags/pending');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Tags have been rejected');
        $this->assertSame([], $this->findImageTags());
        $this->assertSame([], $this->findProposals());
    }

    public function testRejectsSeveralPendingTagsOfTheSamePhoto(): void
    {
        $client = $this->createAdminClient();
        $sunset = $this->createPendingTag('Sunset', 'Peak');
        $snow = $this->createPendingTag('Snow', image: $sunset->getImage());

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Reject')->form();
        $this->tick($form, $sunset);
        $this->tick($form, $snow);
        $client->submit($form);

        $this->assertResponseRedirects('/admin/tags/pending');
        $this->assertSame([], $this->findImageTags());
    }

    public function testRejectingARequestedDeletionKeepsTheTag(): void
    {
        $client = $this->createAdminClient();
        $sunset = $this->createPendingTag('Sunset', 'Peak', action: TagProposalAction::DELETE);

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Reject')->form();
        $this->tick($form, $sunset);
        $client->submit($form);

        $this->assertResponseRedirects('/admin/tags/pending');
        $imageTags = $this->findImageTags();
        $this->assertCount(1, $imageTags);
        $this->assertSame([], $this->findProposals());
    }

    public function testValidatingARequestedDeletionRemovesTheTag(): void
    {
        $client = $this->createAdminClient();
        $sunset = $this->createPendingTag('Sunset', 'Peak', action: TagProposalAction::DELETE);

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Validate')->form();
        $this->tick($form, $sunset);
        $client->submit($form);

        $this->assertResponseRedirects('/admin/tags/pending');
        $this->assertSame([], $this->findImageTags());
    }

    public function testRefusesPendingTagsSentWithAnInvalidToken(): void
    {
        $client = $this->createAdminClient();
        $sunset = $this->createPendingTag('Sunset', 'Peak');

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Validate')->form();
        $this->tick($form, $sunset);
        $form['_csrf_token'] = 'invalid';
        $client->submit($form);

        $this->assertResponseRedirects('/admin/tags/pending');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame([], $this->findImageTags());
        $this->assertCount(1, $this->findProposals());
    }

    public function testSavingThePermissionsRedirectsToThePermissions(): void
    {
        $client = $this->createAdminClient();
        $this->insertInstallationConfiguration();

        $crawler = $client->request('GET', '/admin/tags/permissions');
        $client->submit($crawler->selectButton('Submit')->form());

        $this->assertResponseRedirects('/admin/tags/permissions');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Your configuration settings have been updated');
    }

    public function testModeratedAdditionsWaitForTheAdministrator(): void
    {
        $client = $this->createAdminClient();
        $this->insertInstallationConfiguration();
        $john = $this->createUser('john');
        $peak = $this->createImage('Peak', [$this->createAlbum('Travels')]);
        $sea = $this->createTag('Sea', []);

        $crawler = $client->request('GET', '/admin/tags/permissions');
        $form = $crawler->selectButton('Submit')->form();
        $form['tag_permissions[who_add][tags_who_can_add]'] = UserStatusType::NORMAL->value;
        $form->setValues(['tag_permissions[who_add][tags_moderate_added]' => true]);
        $client->submit($form);
        $this->assertResponseRedirects('/admin/tags/permissions');

        $client->loginUser($john);
        $client->request(
            'PUT',
            sprintf('/api/images/%d/tags', $peak->getId()),
            server: ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json', 'HTTP_X_REQUESTED_WITH' => 'phyxo'],
            content: (string) json_encode(['tagIds' => [$sea->getId()]])
        );
        $this->assertResponseIsSuccessful();

        $this->assertSame([], $this->findImageTags());
        $proposals = $this->findProposals();
        $this->assertCount(1, $proposals);
        $this->assertSame(TagProposalAction::ADD, $proposals[0]->getAction());
    }

    public function testANewTagIsCreatedOnlyWhenItIsValidated(): void
    {
        $client = $this->createAdminClient();
        $john = $this->createUser('john');
        $travels = $this->createAlbum('Travels');
        $peak = $this->createImage('Peak', [$travels]);
        $shore = $this->createImage('Shore', [$travels]);
        $snow = TagProposal::additionOfNewTag($peak, 'Snow', $john);
        $snowAgain = TagProposal::additionOfNewTag($shore, 'Snow', $john);
        $typo = TagProposal::additionOfNewTag($peak, 'Snwo', $john);
        foreach ([$snow, $snowAgain, $typo] as $proposal) {
            $this->getEntityManager()->persist($proposal);
        }
        $this->getEntityManager()->flush();

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Reject')->form();
        $this->tick($form, $typo);
        $client->submit($form);
        $this->assertSame([], $this->getEntityManager()->getRepository(Tag::class)->findAll());

        $form = $client->request('GET', '/admin/tags/pending')->selectButton('Validate')->form();
        $this->tick($form, $snow);
        $this->tick($form, $snowAgain);
        $client->submit($form);

        $tags = $this->getEntityManager()->getRepository(Tag::class)->findAll();
        $this->assertSame(['Snow'], array_map(static fn (Tag $tag): ?string => $tag->getName(), $tags));
        $imageTags = $this->findImageTags();
        $this->assertCount(2, $imageTags);
        $this->assertSame('john', $imageTags[0]->getCreatedBy()?->getUsername());
        $this->assertSame([], $this->findProposals());
    }

    private function createPendingTag(string $tagName, string $imageName = '', ?Image $image = null, TagProposalAction $action = TagProposalAction::ADD): TagProposal
    {
        $this->album ??= $this->createAlbum('Travels');
        $this->contributor ??= $this->createUser('john');
        $image ??= $this->createImage($imageName, [$this->album]);
        $proposal = $action === TagProposalAction::DELETE
            ? TagProposal::deletion($image, $this->createTag($tagName, [$image]), $this->contributor)
            : TagProposal::addition($image, $this->createTag($tagName, []), $this->contributor);
        $this->getEntityManager()->persist($proposal);
        $this->getEntityManager()->flush();

        return $proposal;
    }

    private function tick(Form $form, TagProposal $proposal): void
    {
        foreach ($form->all() as $checkbox) {
            if ($checkbox instanceof ChoiceFormField && $checkbox->availableOptionValues() === [(string) $proposal->getId()]) {
                $checkbox->tick();
            }
        }
    }

    /**
     * @return list<TagProposal>
     */
    private function findProposals(): array
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(TagProposal::class)->findBy([], ['id' => 'ASC']);
    }

    /**
     * @return list<ImageTag>
     */
    private function findImageTags(): array
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(ImageTag::class)->findBy([], ['tag' => 'ASC']);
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
