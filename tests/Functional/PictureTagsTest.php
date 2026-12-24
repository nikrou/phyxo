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

use App\Entity\Album;
use App\Entity\Config;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\TagProposal;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PictureTagsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Album $album;
    private Image $image;
    private User $john;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $this->john = $this->createUser('john');
        $this->john->getUserInfos()->setTheme('treflez');
        $this->john->getUserInfos()->setLanguage('en_GB');
        $this->album = $this->createAlbum('Travels');
        $this->image = $this->createImage('Lake', [$this->album]);
        $this->getEntityManager()->flush();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pictureInfoLayouts(): iterable
    {
        yield 'sidebar' => ['sidebar'];
        yield 'cards' => ['cards'];
        yield 'tabs' => ['tabs'];
    }

    #[DataProvider('pictureInfoLayouts')]
    public function testTheNameOfATagIsNotHtml(string $layout): void
    {
        $this->useLayout($layout);
        $this->createTag('<img src="x" id="injected">', [$this->image]);

        $crawler = $this->requestPicture();

        $this->assertSelectorNotExists('#injected');
        $this->assertStringContainsString('<img src="x" id="injected">', $crawler->filter('#Tags')->text());
    }

    #[DataProvider('pictureInfoLayouts')]
    public function testOnlyTheirAuthorSeesTheChangesWaitingForValidation(string $layout): void
    {
        $this->useLayout($layout);
        $beach = $this->createTag('Beach', [$this->image]);
        $this->getEntityManager()->persist(TagProposal::deletion($this->image, $beach, $this->john));
        $this->getEntityManager()->persist(TagProposal::additionOfNewTag($this->image, 'Dusk', $this->john));
        $this->getEntityManager()->flush();

        $crawler = $this->requestPicture();
        $this->assertStringContainsString('Beach', $crawler->filter('#Tags')->text());
        $this->assertStringNotContainsString('Dusk', $crawler->filter('#Tags')->text());
        $this->assertSelectorNotExists('#Tags .pending');

        $this->client->loginUser($this->john);
        $this->requestPicture();
        $this->assertSelectorTextSame('#Tags .pending.deleted', 'Beach');
        $this->assertSelectorTextSame('#Tags .pending.added', 'Dusk');
    }

    private function useLayout(string $layout): void
    {
        $this->getEntityManager()->persist(
            new Config()->setParam('theme_treflez')->setType(ConfEnum::JSON)->setValue(json_encode(['version' => 1, 'values' => ['picture_info' => $layout]], JSON_THROW_ON_ERROR))
        );
        $this->getEntityManager()->flush();
    }

    private function requestPicture(): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/picture/%d/album/%d', $this->image->getId(), $this->album->getId()));
        $this->assertResponseIsSuccessful();

        return $crawler;
    }
}
