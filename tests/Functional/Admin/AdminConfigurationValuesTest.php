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

use App\Entity\Comment;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Phyxo\Conf;
use Phyxo\Image\ImageStandardParams;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminConfigurationValuesTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $admin;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $guest = $this->createUser('guest', UserStatusType::GUEST);
        $this->admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        foreach ([$guest, $this->admin] as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $this->getEntityManager()->flush();
        $this->client->loginUser($this->admin);
    }

    public function testResizingTheOriginalsFollowsTheCheckbox(): void
    {
        $this->assertFalse($this->savedValue('original_resize'));

        $this->saveSizes(false);
        $this->assertFalse($this->savedValue('original_resize'));

        $this->saveSizes(true);
        $this->assertTrue($this->savedValue('original_resize'));

        $this->saveSizes(false);
        $this->assertFalse($this->savedValue('original_resize'));
    }

    public function testTheLastHitOfACustomSizeIsDisplayed(): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        /** @var ImageStandardParams $imageStandardParams */
        $imageStandardParams = static::getContainer()->get(ImageStandardParams::class);
        $conf->addOrUpdateParam('derivatives', [
            'd' => $imageStandardParams->getDefaultSizes(),
            'c' => ['e100x100' => time(), 'e200x200' => (int) strtotime('2026-01-15 12:00')],
        ], ConfEnum::BASE64);
        // in English, PHP can read the word "today" as a date
        $this->getEntityManager()->persist(new Language()->setId('fr_FR')->setName('Français'));
        $this->getEntityManager()->flush();
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/?_locale=fr_FR');

        $crawler = $this->client->request('GET', '/admin/configuration/sizes');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString("aujourd'hui", $crawler->filter('label:contains("e100x100")')->text());
        $this->assertStringContainsString('15 janvier 2026', $crawler->filter('label:contains("e200x200")')->text());
    }

    public function testAWatermarkIsSavedInTheUploadDirectory(): void
    {
        $uploadDir = static::getContainer()->getParameter('upload_dir');
        $this->assertIsString($uploadDir);
        $name = 'watermark-' . bin2hex(random_bytes(6)) . '.png';
        $source = sys_get_temp_dir() . '/' . $name;
        imagepng(imagecreatetruecolor(10, 10), $source);

        try {
            $form = $this->client->request('GET', '/admin/configuration/watermark')->filter('form.watermark')->form();
            $field = $form['watermarkImage'];
            $this->assertInstanceOf(FileFormField::class, $field);
            $field->upload($source);
            $this->client->submit($form);

            $this->assertResponseRedirects('/admin/configuration/watermark');
            $this->assertFileExists($uploadDir . '/watermarks/' . $name);
            $crawler = $this->client->followRedirect();
            $this->assertSelectorNotExists('.alert-error');
            $this->assertCount(1, $crawler->filter(sprintf('option[value="upload/watermarks/%s"]', $name)));
        } finally {
            new Filesystem()->remove([$source, $uploadDir . '/watermarks/' . $name]);
        }
    }

    public function testCommentsOfAPhotoFollowTheChosenOrder(): void
    {
        $album = $this->createAlbum('Holidays');
        $beach = $this->createImage('Beach', [$album]);
        // one more than the number of comments a page: the oldest one is not displayed
        for ($day = 1; $day <= 6; $day++) {
            $comment = new Comment();
            $comment->setImage($beach)->setUser($this->admin)->setAuthor('admin')->setAnonymousId('127.0.0.1');
            $comment->setContent('Comment of day ' . $day)->setDate(new DateTime('2026-01-0' . $day))->setValidated(true);
            $this->getEntityManager()->persist($comment);
        }

        $this->getEntityManager()->flush();
        $url = sprintf('/picture/%d/album/%d', $beach->getId(), $album->getId());
        // the collections of the entities kept in memory do not hold the new rows
        $this->getEntityManager()->clear();

        $this->saveCommentsOrder('ASC');
        $this->assertSame(['2', '3', '4', '5', '6'], $this->displayedDays($url));

        $this->saveCommentsOrder('DESC');
        $this->assertSame('DESC', $this->savedValue('comments_order'));
        $this->assertSame(['6', '5', '4', '3', '2'], $this->displayedDays($url));

        $this->saveCommentsOrder('ASC');
        $this->assertSame('ASC', $this->savedValue('comments_order'));
    }

    public function testTheSettingsOfTheCommentsAreSaved(): void
    {
        $form = $this->client->request('GET', '/admin/configuration/comments')->selectButton('Save Settings')->form();
        $values = $form->getPhpValues()['comments_configuration'];
        $this->assertSame('10', $values['display']['comments_page_nb_comments']);
        $this->assertSame('60', $values['rules']['anti_flood_time']);
        $this->assertArrayHasKey('comments_enable_website', $values['rules']);
        $this->assertArrayNotHasKey('comments_forall', $values['rules']);

        unset($values['rules']['comments_enable_website']);
        $values['rules']['comments_forall'] = '1';
        $values['rules']['anti_flood_time'] = '0';
        $values['display']['comments_page_nb_comments'] = '25';
        $this->client->request('POST', $form->getUri(), ['comments_configuration' => $values]);

        $this->assertResponseRedirects('/admin/configuration/comments');
        $this->assertFalse($this->savedValue('comments_enable_website'));
        $this->assertTrue($this->savedValue('comments_forall'));
        $this->assertSame(0, $this->savedValue('anti-flood_time'));
        $this->assertSame(25, $this->savedValue('comments_page_nb_comments'));
    }

    #[TestWith(['display', 'nb_comment_page', '4'])]
    #[TestWith(['display', 'nb_comment_page', '51'])]
    #[TestWith(['display', 'nb_comment_page', ''])]
    #[TestWith(['display', 'comments_page_nb_comments', '0'])]
    #[TestWith(['rules', 'anti_flood_time', '-1'])]
    public function testAnInvalidSettingOfTheCommentsIsShownAndNotSaved(string $group, string $field, string $value): void
    {
        $form = $this->client->request('GET', '/admin/configuration/comments')->selectButton('Save Settings')->form();
        $checkbox = $form['comments_configuration[activation][activate_comments]'];
        $this->assertInstanceOf(ChoiceFormField::class, $checkbox);
        $checkbox->untick();
        $this->client->submit($form, [sprintf('comments_configuration[%s][%s]', $group, $field) => $value]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('.comments-settings.show .invalid-feedback');
        $this->assertTrue($this->savedValue('activate_comments'));
    }

    private function saveSizes(bool $resizeOriginals): void
    {
        $form = $this->client->request('GET', '/admin/configuration/sizes')->selectButton('Save Settings')->form();
        $checkbox = $form['original_resize'];
        $this->assertInstanceOf(ChoiceFormField::class, $checkbox);
        if ($resizeOriginals) {
            $checkbox->tick();
        } else {
            $checkbox->untick();
        }

        $this->client->submit($form);
        $this->assertResponseRedirects('/admin/configuration/sizes');
    }

    private function saveCommentsOrder(string $order): void
    {
        $form = $this->client->request('GET', '/admin/configuration/comments')->selectButton('Save Settings')->form();
        $this->client->submit($form, [
            'comments_configuration[display][comments_order]' => $order,
            'comments_configuration[display][nb_comment_page]' => '5',
        ]);
        $this->assertResponseRedirects('/admin/configuration/comments');
    }

    /**
     * @return string[]
     */
    private function displayedDays(string $url): array
    {
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        preg_match_all('/Comment of day (\d)/', (string) $this->client->getResponse()->getContent(), $matches);

        return $matches[1];
    }

    private function savedValue(string $param): mixed
    {
        $conf = static::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $conf->loadFromDB();

        return $conf[$param];
    }
}
