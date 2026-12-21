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
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminBatchManagerTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testDeletesTheChosenSizesOfTheSelectedPhotos(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez');
        $admin->getUserInfos()->setLanguage('en_GB');

        $album = $this->createAlbum('Travels');
        $peak = $this->createImage('Peak', [$album]);
        // its derivatives start with those of Peak: they must be kept
        $this->createImage('Peak-2', [$album]);
        $this->getEntityManager()->persist(new Caddie()->setUser($admin)->setImage($peak));
        $this->getEntityManager()->flush();
        // the page reads the caddie from the collection of the user, loaded before the caddie was added
        $this->getEntityManager()->clear();

        /** @var string $mediaCacheDir */
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $derivatives = ['peak-th.jpg', 'peak-me.jpg', 'peak-cu_e250x250.jpg', 'peak-2-th.jpg'];
        $fs = new Filesystem();
        foreach ($derivatives as $derivative) {
            $fs->dumpFile(sprintf('%s/upload/2026/01/01/%s', $mediaCacheDir, $derivative), 'derivative');
        }

        try {
            $client->loginUser($admin);
            $crawler = $client->request('GET', '/admin/batch/global');
            $this->assertResponseIsSuccessful();

            $form = $crawler->filter('#applyAction')->form();
            $form['selectAction'] = 'delete_derivatives';
            foreach ($form->all() as $name => $field) {
                if (str_starts_with($name, 'selection[')) {
                    $this->assertInstanceOf(ChoiceFormField::class, $field);
                    $field->tick();
                }
            }

            foreach ($form->all() as $name => $field) {
                if (!str_starts_with($name, 'del_derivatives_type[')) {
                    continue;
                }
                $this->assertInstanceOf(ChoiceFormField::class, $field);
                if (in_array($field->availableOptionValues()[0], ['thumb', 'custom'], true)) {
                    $field->tick();
                }
            }

            $client->submit($form);
            $this->assertResponseIsSuccessful();

            $kept = array_values(array_filter($derivatives, static fn (string $derivative): bool => is_file(sprintf('%s/upload/2026/01/01/%s', $mediaCacheDir, $derivative))));
            $this->assertSame(['peak-me.jpg', 'peak-2-th.jpg'], $kept);
        } finally {
            foreach ($derivatives as $derivative) {
                $fs->remove(sprintf('%s/upload/2026/01/01/%s', $mediaCacheDir, $derivative));
            }
        }
    }
}
