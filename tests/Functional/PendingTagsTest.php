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

namespace App\Tests\Functional;

use App\Entity\Image;
use App\Entity\ImageTag;
use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\Theme;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PendingTagsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Tag $sea;
    private Tag $sun;

    protected function setUp(): void
    {
        $_SERVER['SERVER_PROTOCOL'] ??= 'HTTP/1.1';
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $john = $this->createUser('john');
        $john->getUserInfos()->setTheme('treflez')->setLanguage('en_GB')->setNbImagePage(15);

        $holidays = $this->createAlbum('Holidays');
        $beach = $this->createImage('Beach', [$holidays]);
        $lake = $this->createImage('Lake', [$holidays]);
        $harbour = $this->createImage('Harbour', [$holidays]);
        $this->sea = $this->createTag('sea', [$beach]);
        $this->sun = $this->createTag('sun', [$beach, $lake, $harbour]);
        $this->propose($this->sea, $lake, ImageTag::STATUS_TO_ADD);
        $this->propose($this->sea, $harbour, ImageTag::STATUS_TO_DELETE);
        $this->getEntityManager()->flush();
        $this->client->loginUser($john);
    }

    public function testTheTagPageLeavesOutPhotosWhoseTagIsNotAccepted(): void
    {
        $this->client->request('GET', '/tags/' . $this->sea->toUrl());

        $this->assertPhotos(['Beach', 'Harbour']);
    }

    public function testTheTagPageOfSeveralTagsLeavesOutPhotosWithATagNotAccepted(): void
    {
        $this->client->request('GET', '/tags/' . $this->sea->toUrl() . '/' . $this->sun->toUrl());

        $this->assertPhotos(['Beach', 'Harbour']);
    }

    public function testTheSearchLeavesOutPhotosWhoseTagIsNotAccepted(): void
    {
        $this->client->request('POST', '/search', ['tags' => [$this->sea->getId()], 'tag_mode' => 'AND']);
        $this->client->followRedirect();

        $this->assertPhotos(['Beach', 'Harbour']);
    }

    public function testTheLegacyApiLeavesOutTagsNotAccepted(): void
    {
        $this->client->request('GET', '/ws', ['method' => 'pwg.tags.getImages', 'tag_id' => [$this->sea->getId(), $this->sun->getId()]]);

        $response = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $tags = [];
        foreach ($response['result']['images'] as $image) {
            $tags[$image['name']] = array_column($image['tags'], 'id');
            sort($tags[$image['name']]);
        }
        ksort($tags);
        $both = [$this->sea->getId(), $this->sun->getId()];
        $this->assertSame(['Beach' => $both, 'Harbour' => $both, 'Lake' => [$this->sun->getId()]], $tags);
    }

    private function propose(Tag $tag, Image $image, int $status): void
    {
        $this->getEntityManager()->persist(new ImageTag()->setTag($tag)->setImage($image)->setStatus($status)->setValidated(false));
    }

    /**
     * @param list<string> $expected
     */
    private function assertPhotos(array $expected): void
    {
        $this->assertResponseIsSuccessful();
        $ids = $this->client->getCrawler()->filter('img[data-photo-id]')->each(static fn ($img): int => (int) $img->attr('data-photo-id'));
        $names = array_map(static fn (Image $image): ?string => $image->getName(), $this->getEntityManager()->getRepository(Image::class)->findBy(['id' => $ids]));
        sort($names);
        $this->assertSame($expected, $names);
    }
}
