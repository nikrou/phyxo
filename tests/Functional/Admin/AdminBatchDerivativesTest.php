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

use App\Entity\Caddie;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminBatchDerivativesTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string DIRECTORY = 'tests/upload/batch-derivatives';

    private KernelBrowser $client;
    private string $cacheDirectory;
    private int $beachId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        $album = $this->createAlbum('Holidays');
        foreach (['Beach', 'Forest'] as $name) {
            $image = $this->createImage($name, [$album]);
            $image->setPath(sprintf('./%s/%s', self::DIRECTORY, $image->getFile()));
            $caddie = new Caddie();
            $caddie->setUser($admin);
            $caddie->setImage($image);
            $this->getEntityManager()->persist($caddie);
            if ($name === 'Beach') {
                $this->beachId = $image->getId();
            }
        }

        $this->getEntityManager()->flush();
        // the collections of the entities kept in memory do not hold the new rows
        $this->getEntityManager()->clear();
        $this->client->loginUser($admin);

        /** @var string $mediaCacheDir */
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $this->cacheDirectory = $mediaCacheDir . '/' . self::DIRECTORY;
        foreach (['beach-th.jpg', 'beach-me.jpg', 'beach-cue520x360.jpg', 'forest-th.jpg'] as $file) {
            new Filesystem()->dumpFile($this->cacheDirectory . '/' . $file, '');
        }
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->cacheDirectory);
        parent::tearDown();
    }

    public function testOnlyTheChosenSizesOfTheSelectedPhotosAreDeleted(): void
    {
        $this->deleteDerivatives(['thumb']);

        $this->assertResponseIsSuccessful();
        $this->assertSame(['beach-cue520x360.jpg', 'beach-me.jpg', 'forest-th.jpg'], $this->cachedFiles());
    }

    public function testCustomSizesCanBeDeleted(): void
    {
        $crawler = $this->deleteDerivatives(['custom']);

        $this->assertCount(1, $crawler->filter('input[name="del_derivatives_type[]"][value="custom"]'));
        $this->assertCount(0, $crawler->filter('input[name="generate_derivatives_type[]"][value="custom"]'));
        $this->assertSame(['beach-me.jpg', 'beach-th.jpg', 'forest-th.jpg'], $this->cachedFiles());
    }

    /**
     * @param string[] $types
     */
    private function deleteDerivatives(array $types): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/batch/global/0/caddie');
        $form = $crawler->selectButton('Apply action')->form();
        $this->client->request('POST', $form->getUri(), [
            ...$form->getPhpValues(), 'selection' => [$this->beachId], 'selectAction' => 'delete_derivatives', 'del_derivatives_type' => $types,
        ]);

        return $crawler;
    }

    /**
     * @return string[]
     */
    private function cachedFiles(): array
    {
        $files = array_map(basename(...), (array) glob($this->cacheDirectory . '/*'));
        sort($files);

        return $files;
    }
}
