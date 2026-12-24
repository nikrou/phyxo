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
use App\Entity\Tag;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminTagActionsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private int $sea;
    private int $ocean;
    private int $empty;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        $album = $this->createAlbum('Holidays');
        $beach = $this->createImage('Beach', [$album]);
        $boat = $this->createImage('Boat', [$album]);
        $wave = $this->createImage('Wave', [$album]);
        $this->sea = $this->createTag('Sea', [$beach, $boat])->getId();
        $this->ocean = $this->createTag('Ocean', [$boat, $wave])->getId();
        $this->empty = $this->createTag('Empty', [])->getId();
        $this->client->loginUser($admin);
    }

    public function testSeveralTagsAreRenamed(): void
    {
        $this->apply('edit', [$this->sea, $this->ocean], ['tag_name-' . $this->sea => 'Mer', 'tag_name-' . $this->ocean => 'Océan']);

        $this->assertTags(['Empty' => [], 'Mer' => ['Beach', 'Boat'], 'Océan' => ['Boat', 'Wave']]);
    }

    public function testATagIsNotRenamedWithTheNameOfAnotherTag(): void
    {
        $this->apply('edit', [$this->sea], ['tag_name-' . $this->sea => 'Ocean']);

        $this->assertSelectorTextContains('.alert-error', 'Tag "Ocean" already exists');
        $this->assertTags(['Empty' => [], 'Ocean' => ['Boat', 'Wave'], 'Sea' => ['Beach', 'Boat']]);
    }

    public function testTwoTagsAreNotRenamedWithTheSameName(): void
    {
        $this->apply('edit', [$this->sea, $this->ocean], ['tag_name-' . $this->sea => 'Water', 'tag_name-' . $this->ocean => 'Water']);

        $this->assertSelectorTextContains('.alert-error', 'Tag "Water" already exists');
        $this->assertTags(['Empty' => [], 'Ocean' => ['Boat', 'Wave'], 'Water' => ['Beach', 'Boat']]);
    }

    public function testADuplicateHasThePhotosOfItsSourceWhichKeepsThem(): void
    {
        $this->apply('duplicate', [$this->sea, $this->empty], ['duplicate_name-' . $this->sea => 'Water', 'duplicate_name-' . $this->empty => 'Void']);

        $this->assertSelectorTextContains('.alert-success', 'is now a duplicate of');
        $this->assertTags(['Empty' => [], 'Ocean' => ['Boat', 'Wave'], 'Sea' => ['Beach', 'Boat'], 'Void' => [], 'Water' => ['Beach', 'Boat']]);
    }

    public function testMergedTagsGiveTheirPhotosToTheDestination(): void
    {
        $this->apply('merge', [$this->sea, $this->ocean, $this->empty], ['destination_tag' => $this->ocean]);

        $this->assertSelectorTextContains('.alert-success', 'merged into tag "Ocean"');
        $this->assertTags(['Ocean' => ['Beach', 'Boat', 'Wave']]);
    }

    public function testMergingKeepsAnAcceptedTagWhenTheDestinationIsOnlyProposed(): void
    {
        $photo = $this->createImage('Sunset', [$this->createAlbum('Evening')]);
        $accepted = $this->createTag('Dusk', [$photo])->getId();
        $proposed = $this->createTag('Twilight', [$photo], false)->getId();

        $this->apply('merge', [$accepted, $proposed], ['destination_tag' => $proposed]);

        $this->getEntityManager()->clear();
        $imageTags = $this->getEntityManager()->find(Tag::class, $proposed)->getImageTags();
        $this->assertCount(1, $imageTags);
        $this->assertTrue($imageTags->first()->isValidated());
    }

    public function testOneTagIsNotMerged(): void
    {
        $this->apply('merge', [$this->sea], ['destination_tag' => $this->ocean]);

        $this->assertSelectorTextContains('.alert-error', 'Select at least two tags for merging');
        $this->assertTags(['Empty' => [], 'Ocean' => ['Boat', 'Wave'], 'Sea' => ['Beach', 'Boat']]);
    }

    /**
     * The script of the page adds the fields of the chosen action.
     *
     * @param int[]                     $tagIds
     * @param array<string, int|string> $fields
     */
    private function apply(string $action, array $tagIds, array $fields): void
    {
        $form = $this->client->request('GET', '/admin/tags')->selectButton('Apply action')->form();
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'action' => $action, 'tags' => $tagIds, ...$fields]);

        $this->assertResponseRedirects('/admin/tags');
        $this->client->followRedirect();
    }

    /**
     * @param array<string, string[]> $expected
     */
    private function assertTags(array $expected): void
    {
        $this->getEntityManager()->clear();
        $photosByTag = [];
        foreach ($this->getEntityManager()->getRepository(Tag::class)->findAll() as $tag) {
            $photos = [];
            foreach ($tag->getImageTags() as $imageTag) {
                $photos[] = $imageTag->getImage()->getName();
            }

            sort($photos);
            $photosByTag[$tag->getName()] = $photos;
        }

        ksort($photosByTag);
        $this->assertSame($expected, $photosByTag);
    }
}
