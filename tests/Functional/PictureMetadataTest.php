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

use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PictureMetadataTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testShowsTheExifDataOfTheFile(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        // without it the picture page cannot be displayed; show_exif and its fields come from include/config_default.inc.php
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $album = $this->createAlbum('Travels');
        $image = $this->createImage('Lake', [$album]);
        // relative to the project directory, as stored on upload
        $image->setPath('./tests/fixtures/media/img2.jpg');
        $this->getEntityManager()->flush();

        $projectDir = (string) getcwd();
        // the web server runs PHP from public/, where the relative path of the image leads nowhere
        chdir($projectDir . '/public');

        try {
            $client->request('GET', sprintf('/picture/%d/album/%d', $image->getId(), $album->getId()));
        } finally {
            chdir($projectDir);
        }

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('DMC-FZ38', (string) $client->getResponse()->getContent());
    }
}
