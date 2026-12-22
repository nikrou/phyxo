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
use App\Entity\Theme;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use App\Events\TemplateZoneEvent;
use App\Tests\Twig\TemplateZoneRecorder;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TemplateZoneTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Album $album;
    private Image $image;

    #[Override]
    protected function setUp(): void
    {
        TemplateZoneRecorder::reset();
        $this->client = static::createClient();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $this->album = $this->createAlbum('Travels');
        $this->image = $this->createImage('Lake', [$this->album]);
        $this->getEntityManager()->flush();
    }

    #[Override]
    protected function tearDown(): void
    {
        TemplateZoneRecorder::reset();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pictureInfoLayouts(): iterable
    {
        yield 'sidebar' => ['sidebar', '#sidebar .imageInfo dt'];
        yield 'cards' => ['cards', '#theImageInfos .card-title'];
        yield 'tabs' => ['tabs', '#tab_info th'];
    }

    #[DataProvider('pictureInfoLayouts')]
    public function testThePicturePageShowsTheContentsOfTheZoneInEachLayout(string $layout, string $titleSelector): void
    {
        $this->getEntityManager()->persist(
            new Config()->setParam('theme_treflez')->setType(ConfEnum::JSON)->setValue(json_encode(['version' => 1, 'values' => ['picture_info' => $layout]], JSON_THROW_ON_ERROR))
        );
        $this->getEntityManager()->flush();
        TemplateZoneRecorder::$contentsByZone[TemplateZoneEvent::PICTURE_INFO] = ['title' => 'Location', 'html' => '<div id="plugin-map"></div>'];

        $crawler = $this->client->request('GET', sprintf('/picture/%d/album/%d', $this->image->getId(), $this->album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertSame('Location', $crawler->filter($titleSelector)->last()->text());
        $this->assertSelectorExists('#plugin-map');
        $this->assertSame($this->image->getId(), TemplateZoneRecorder::$contextsByZone[TemplateZoneEvent::PICTURE_INFO]['image']->getId());
        $this->assertSame($this->album->getId(), TemplateZoneRecorder::$contextsByZone[TemplateZoneEvent::PICTURE_INFO]['album']->getId());
    }

    public function testTheAlbumPageShowsTheContentsOfTheZonesAroundTheThumbnails(): void
    {
        TemplateZoneRecorder::$contentsByZone[TemplateZoneEvent::THUMBNAILS_BEFORE] = ['title' => 'Before', 'html' => '<div id="plugin-before"></div>'];
        TemplateZoneRecorder::$contentsByZone[TemplateZoneEvent::THUMBNAILS_AFTER] = ['title' => '', 'html' => '<div id="plugin-after"></div>'];

        $crawler = $this->client->request('GET', sprintf('/album/%d', $this->album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h5', 'Before');
        $this->assertCount(1, $crawler->filterXPath('//div[@id="plugin-before"]/following::div[@id="content"]'));
        $this->assertCount(1, $crawler->filterXPath('//div[@id="content"]/following::div[@id="plugin-after"]'));
        $this->assertSame($this->album->getId(), TemplateZoneRecorder::$contextsByZone[TemplateZoneEvent::THUMBNAILS_BEFORE]['album']->getId());
        $this->assertSame([$this->image->getId()], TemplateZoneRecorder::$contextsByZone[TemplateZoneEvent::THUMBNAILS_AFTER]['items']);
    }
}
