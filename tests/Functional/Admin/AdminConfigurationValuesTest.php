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
use App\Entity\Comment;
use App\Entity\Config;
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
use Phyxo\Image\DerivativeParams;
use Phyxo\Image\ImageStandardParams;
use Phyxo\Image\WatermarkParams;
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

        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $this->assertIsString($mediaCacheDir);
        new Filesystem()->mkdir($mediaCacheDir);
    }

    public function testResizingTheOriginalsFollowsTheCheckbox(): void
    {
        $this->assertFalse($this->savedValue('original_resize'));

        $this->saveSizes(['[originals][original_resize]' => false]);
        $this->assertFalse($this->savedValue('original_resize'));

        $this->saveSizes(['[originals][original_resize]' => true]);
        $this->assertTrue($this->savedValue('original_resize'));

        $this->saveSizes(['[originals][original_resize]' => false]);
        $this->assertFalse($this->savedValue('original_resize'));
    }

    public function testTheLastHitOfACustomSizeIsDisplayed(): void
    {
        // in English, PHP can read the word "today" as a date
        $this->getEntityManager()->persist(new Language()->setId('fr_FR')->setName('Français'));
        $this->saveCustomSizes(['e100x100' => time(), 'e200x200' => (int) strtotime('2026-01-15 12:00')]);
        $this->client->request('GET', '/?_locale=fr_FR');

        $crawler = $this->client->request('GET', '/admin/configuration/sizes');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString("aujourd'hui", $crawler->filter('label:contains("e100x100")')->text());
        $this->assertStringContainsString('15 janvier 2026', $crawler->filter('label:contains("e200x200")')->text());
    }

    public function testTheSizesAreSaved(): void
    {
        $this->saveSizes([
            '[originals][original_resize_maxwidth]' => '3000',
            '[photo_sizes][square][width]' => '100',
            '[photo_sizes][large][enabled]' => false,
            '[photo_sizes][xlarge][width]' => '1300',
            '[photo_sizes][xlarge][height]' => '1000',
            '[photo_sizes][xlarge][crop]' => true,
            '[image_quality][quality]' => '80',
        ]);

        $this->assertResponseRedirects('/admin/configuration/sizes');
        $sizes = $this->savedSizes();
        $this->assertSame([100, 100, true], $sizes['square']);
        $this->assertSame([792, 594, false], $sizes['medium']);
        $this->assertArrayNotHasKey('large', $sizes);
        $this->assertSame([1300, 1000, true], $sizes['xlarge']);
        $this->assertSame(3000, $this->savedValue('original_resize_maxwidth'));
        $derivatives = $this->savedValue('derivatives');
        $this->assertIsArray($derivatives);
        $this->assertSame(80, $derivatives['q']);
        $this->client->followRedirect();
        $this->assertSelectorExists('.alert-success');

        $this->saveSizes(['[photo_sizes][large][enabled]' => true]);
        $this->assertSame([1008, 756, false], $this->savedSizes()['large']);
        $this->assertSame(['square', 'thumb', '2small', 'xsmall', 'small', 'medium', 'large', 'xlarge', 'xxlarge'], array_keys($this->savedSizes()));
    }

    public function testOnlyTheImagesOfTheChangedSizesAreDeleted(): void
    {
        $this->client->request('GET', '/admin/configuration/sizes');
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $this->assertIsString($mediaCacheDir);
        $name = $mediaCacheDir . '/sizes-' . bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($name . '-me.jpg', '');
        $filesystem->dumpFile($name . '-la.jpg', '');

        try {
            $this->saveSizes(['[photo_sizes][large][width]' => '1010']);

            $this->assertFileExists($name . '-me.jpg');
            $this->assertFileDoesNotExist($name . '-la.jpg');
        } finally {
            $filesystem->remove([$name . '-me.jpg', $name . '-la.jpg']);
        }
    }

    #[TestWith(['square'])]
    #[TestWith(['thumb'])]
    #[TestWith(['medium'])]
    public function testASizeThatPhyxoNeedsStaysActive(string $size): void
    {
        $this->assertSame('medium', $this->savedValue('derivative_default_size'));
        $form = $this->client->request('GET', '/admin/configuration/sizes')->selectButton('Save Settings')->form();
        $this->assertSelectorExists(sprintf('input[name="sizes_configuration[photo_sizes][%s][enabled]"][disabled][checked]', $size));

        $this->client->submit($form);

        $this->assertArrayHasKey($size, $this->savedSizes());
    }

    #[TestWith(['[photo_sizes][medium][width]', '576'])]
    #[TestWith(['[photo_sizes][medium][height]', '100'])]
    #[TestWith(['[photo_sizes][medium][width]', ''])]
    #[TestWith(['[photo_sizes][medium][width]', 'large'])]
    #[TestWith(['[photo_sizes][xxlarge][width]', '10000'])]
    #[TestWith(['[photo_sizes][square][width]', '0'])]
    #[TestWith(['[photo_sizes][square][width]', '144'])]
    #[TestWith(['[image_quality][quality]', '49'])]
    #[TestWith(['[image_quality][quality]', '99'])]
    #[TestWith(['[originals][original_resize_maxwidth]', '499'])]
    #[TestWith(['[originals][original_resize_quality]', ''])]
    public function testAnInvalidSizeIsShownAndNothingIsSaved(string $field, string $value): void
    {
        $this->client->request('GET', '/admin/configuration/sizes');
        $before = $this->savedParameters();

        $this->saveSizes(['[originals][original_resize_maxheight]' => '3000', $field => $value]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorCount(1, '.settings-group .invalid-feedback');
        $this->assertSelectorNotExists('.collapse:not(.show) .invalid-feedback');
        $this->assertSame($before, $this->savedParameters());
    }

    public function testADisabledSizeIsNotComparedWithTheOthers(): void
    {
        $this->saveSizes(['[photo_sizes][small][enabled]' => false, '[photo_sizes][small][width]' => '5000']);

        $this->assertResponseRedirects('/admin/configuration/sizes');
        $this->assertArrayNotHasKey('small', $this->savedSizes());
    }

    public function testACheckedCustomSizeIsDeleted(): void
    {
        $this->saveCustomSizes(['e100x100' => time(), 'e200x200' => time()]);
        $form = $this->client->request('GET', '/admin/configuration/sizes')->selectButton('Save Settings')->form();
        $values = $form->getPhpValues();
        $values['sizes_configuration']['custom_sizes']['deleted_custom_sizes'] = ['e100x100'];

        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $this->assertIsString($mediaCacheDir);
        $image = $mediaCacheDir . '/custom-' . bin2hex(random_bytes(6));
        $files = ['deleted' => $image . '-cue100x100.jpg', 'kept' => $image . '-cue200x200.jpg'];
        $filesystem = new Filesystem();
        array_walk($files, static fn (string $file) => $filesystem->dumpFile($file, ''));

        try {
            $this->client->request('POST', $form->getUri(), $values);

            $this->assertResponseRedirects('/admin/configuration/sizes');
            $derivatives = $this->savedValue('derivatives');
            $this->assertIsArray($derivatives);
            $this->assertSame(['e200x200'], array_keys($derivatives['c']));
            $this->assertFileDoesNotExist($files['deleted']);
            $this->assertFileExists($files['kept']);
        } finally {
            $filesystem->remove($files);
        }
    }

    /**
     * @param array<string, int> $customSizes
     */
    private function saveCustomSizes(array $customSizes): void
    {
        $conf = static::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $imageStandardParams = static::getContainer()->get(ImageStandardParams::class);
        $this->assertInstanceOf(ImageStandardParams::class, $imageStandardParams);
        $conf->addOrUpdateParam('derivatives', ['d' => $imageStandardParams->getDefaultSizes(), 'c' => $customSizes], ConfEnum::BASE64);
        $this->getEntityManager()->flush();
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->client->loginUser($this->admin);
    }

    public function testAnAddedWatermarkIsSavedAndSelected(): void
    {
        $name = $this->createWatermark(false);

        try {
            $this->saveWatermark(['[placement][position]' => 'bottomright', '[placement][opacity]' => '60', '[marked_sizes][min_width]' => '300'], $this->temporaryFile($name));

            $this->assertResponseRedirects('/admin/configuration/watermark');
            $this->assertFileExists($this->watermarksDirectory() . $name);
            $watermark = $this->savedWatermark();
            $this->assertSame('upload/watermarks/' . $name, $watermark->getFile());
            $this->assertSame([100, 100, 60, [300, 500]], [$watermark->getXpos(), $watermark->getYpos(), $watermark->getOpacity(), $watermark->getMinSize()]);

            $crawler = $this->client->followRedirect();
            $this->assertSelectorExists('.alert-success');
            $selected = $crawler->filter('#watermark_configuration_image_file option[selected]');
            $this->assertSame('upload/watermarks/' . $name, $selected->attr('value'));

            $this->client->request('GET', (string) $selected->attr('data-preview'));
            $this->assertResponseIsSuccessful();
            $this->assertResponseHeaderSame('Content-Type', 'image/png');
        } finally {
            $this->deleteWatermark($name);
        }
    }

    public function testTheWatermarkCanBeRemoved(): void
    {
        $name = $this->createWatermark();

        try {
            $this->saveWatermark(['[image][file]' => 'upload/watermarks/' . $name]);
            $this->assertSame('upload/watermarks/' . $name, $this->savedWatermark()->getFile());

            $this->saveWatermark(['[image][file]' => '']);

            $this->assertResponseRedirects('/admin/configuration/watermark');
            $this->assertSame('', $this->savedWatermark()->getFile());
            $this->assertFileExists($this->watermarksDirectory() . $name);
        } finally {
            $this->deleteWatermark($name);
        }
    }

    public function testTheCoordinatesAreSavedForACustomPosition(): void
    {
        $this->saveWatermark(['[placement][position]' => 'custom', '[placement][xpos]' => '10', '[placement][ypos]' => '90', '[placement][xrepeat]' => '2']);

        $this->assertResponseRedirects('/admin/configuration/watermark');
        $watermark = $this->savedWatermark();
        $this->assertSame([10, 90, 2], [$watermark->getXpos(), $watermark->getYpos(), $watermark->getXrepeat()]);
        $this->client->followRedirect();
        $this->assertSelectorExists('.collapse.show #watermark_configuration_placement_xpos');
    }

    public function testOnlyTheImagesMarkedBeforeOrAfterTheChangeAreDeleted(): void
    {
        $name = $this->createWatermark();
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $this->assertIsString($mediaCacheDir);
        $image = $mediaCacheDir . '/watermark-' . bin2hex(random_bytes(6));
        $files = ['th' => $image . '-th.jpg', 'la' => $image . '-la.jpg', 'custom' => $image . '-cue900x900.jpg'];
        $filesystem = new Filesystem();

        try {
            foreach ([['[image][file]' => 'upload/watermarks/' . $name], ['[image][file]' => '']] as $values) {
                array_walk($files, static fn (string $file) => $filesystem->dumpFile($file, ''));

                $this->saveWatermark($values);

                $this->assertFileExists($files['th']);
                $this->assertFileDoesNotExist($files['la']);
                $this->assertFileDoesNotExist($files['custom']);
            }
        } finally {
            $filesystem->remove($files);
            $this->deleteWatermark($name);
        }
    }

    public function testReplacingTheFileOfTheWatermarkDeletesTheMarkedImages(): void
    {
        $name = $this->createWatermark();
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $this->assertIsString($mediaCacheDir);
        $file = $mediaCacheDir . '/watermark-' . bin2hex(random_bytes(6)) . '-la.jpg';

        try {
            $this->saveWatermark(['[image][file]' => 'upload/watermarks/' . $name]);
            new Filesystem()->dumpFile($file, '');

            $this->saveWatermark([], $this->temporaryFile($name));

            $this->assertFileDoesNotExist($file);
        } finally {
            new Filesystem()->remove($file);
            $this->deleteWatermark($name);
        }
    }

    #[TestWith(['[placement][opacity]', '0'])]
    #[TestWith(['[placement][opacity]', '101'])]
    #[TestWith(['[placement][xpos]', '101'])]
    #[TestWith(['[placement][ypos]', ''])]
    #[TestWith(['[placement][xrepeat]', '-1'])]
    #[TestWith(['[marked_sizes][min_width]', ''])]
    #[TestWith(['[marked_sizes][min_height]', 'large'])]
    public function testAnInvalidSettingOfTheWatermarkIsShownAndNotSaved(string $field, string $value): void
    {
        $this->client->request('GET', '/admin/configuration/watermark');
        $before = $this->savedParameters();

        $this->saveWatermark([$field => $value]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorCount(1, '.settings-group .invalid-feedback');
        $this->assertSelectorNotExists('.collapse:not(.show) .invalid-feedback');
        $this->assertSame($before, $this->savedParameters());
    }

    public function testAFileThatIsNotAPngIsRefused(): void
    {
        $name = 'watermark-' . bin2hex(random_bytes(6)) . '.png';
        $source = sys_get_temp_dir() . '/' . $name;
        file_put_contents($source, '<?php echo 1;');

        try {
            $this->saveWatermark([], $source);

            $this->assertResponseStatusCodeSame(422);
            $this->assertSelectorExists('.settings-group .invalid-feedback');
            $this->assertFileDoesNotExist($this->watermarksDirectory() . $name);
        } finally {
            new Filesystem()->remove($source);
        }
    }

    #[TestWith(['.env'])]
    #[TestWith(['upload/watermarks/%2e%2e/%2e%2e/.env'])]
    #[TestWith(['upload/watermarks/unknown.png'])]
    public function testOnlyTheWatermarksArePreviewed(string $file): void
    {
        $this->client->request('GET', '/admin/configuration/watermark/image/' . $file);

        $this->assertResponseStatusCodeSame(404);
    }

    private function watermarksDirectory(): string
    {
        $uploadDir = static::getContainer()->getParameter('upload_dir');
        $this->assertIsString($uploadDir);

        return $uploadDir . '/watermarks/';
    }

    private function temporaryFile(string $name): string
    {
        $path = sys_get_temp_dir() . '/' . $name;
        imagepng(imagecreatetruecolor(10, 10), $path);

        return $path;
    }

    private function createWatermark(bool $stored = true): string
    {
        $name = 'watermark-' . bin2hex(random_bytes(6)) . '.png';
        if ($stored) {
            new Filesystem()->copy($this->temporaryFile($name), $this->watermarksDirectory() . $name);
        }

        return $name;
    }

    private function deleteWatermark(string $name): void
    {
        new Filesystem()->remove([sys_get_temp_dir() . '/' . $name, $this->watermarksDirectory() . $name]);
    }

    /**
     * @param array<string, string> $values
     */
    private function saveWatermark(array $values, ?string $newFile = null): void
    {
        $form = $this->client->request('GET', '/admin/configuration/watermark')->selectButton('Save Settings')->form();
        foreach ($values as $field => $value) {
            $form->setValues(['watermark_configuration' . $field => $value]);
        }

        if ($newFile !== null) {
            $field = $form['watermark_configuration[image][new_file]'];
            $this->assertInstanceOf(FileFormField::class, $field);
            $field->upload($newFile);
        }

        $this->client->submit($form);
    }

    private function savedWatermark(): WatermarkParams
    {
        $derivatives = $this->savedValue('derivatives');
        $this->assertIsArray($derivatives);
        $this->assertInstanceOf(WatermarkParams::class, $derivatives['w']);

        return $derivatives['w'];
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

    /**
     * @param list<string>       $criteria
     * @param list<list<string>> $orderInsideAlbum
     * @param list<list<string>> $order
     */
    #[TestWith([['name ASC', 'id DESC'], [['name', 'ASC'], ['id', 'DESC']], [['name', 'ASC'], ['id', 'DESC']]])]
    #[TestWith([['rank ASC', '', 'name ASC'], [['rank', 'ASC'], ['name', 'ASC']], [['name', 'ASC']]])]
    #[TestWith([['rank ASC'], [['rank', 'ASC']], [['id', 'ASC']]])]
    public function testTheDefaultOrderOfThePhotosIsSaved(array $criteria, array $orderInsideAlbum, array $order): void
    {
        $this->saveGeneral('photos', ['order_by' => $criteria]);

        $this->assertResponseRedirects('/admin/configuration');
        $this->assertSame($orderInsideAlbum, $this->savedValue('order_by_inside_category'));
        $this->assertSame($order, $this->savedValue('order_by'));
        $crawler = $this->client->followRedirect();
        $this->assertCount(count($orderInsideAlbum), $crawler->filter('.order-criteria li'));
    }

    public function testTheGeneralSettingsAreSaved(): void
    {
        $this->assertTrue($this->savedValue('rate'));

        $this->saveGeneral('rating', []);
        $this->assertFalse($this->savedValue('rate'));
        $this->assertFalse($this->savedValue('rate_anonymous'));

        $this->saveGeneral('gallery', ['gallery_title' => 'Holidays']);
        $this->assertSame('Holidays', $this->savedValue('gallery_title'));

        $this->saveGeneral('mails', ['mail_theme' => 'dark']);
        $this->assertSame('dark', $this->savedValue('mail_theme'));
    }

    #[TestWith(['/admin/configuration', 'general_configuration'])]
    #[TestWith(['/admin/configuration/display', 'display_configuration'])]
    #[TestWith(['/admin/configuration/sizes', 'sizes_configuration'])]
    #[TestWith(['/admin/configuration/watermark', 'watermark_configuration'])]
    public function testSavingAPageWithoutAChangeKeepsTheValues(string $url, string $formName): void
    {
        $this->setGalleryTitle();
        $form = $this->client->request('GET', $url)->filter(sprintf('form[name="%s"]', $formName))->form();
        $before = $this->savedParameters();

        $this->client->submit($form);

        $this->assertResponseRedirects($url);
        // the sender of the mails is not in a new installation
        $this->assertSame([], array_filter(array_diff_key($this->savedParameters(), $before)));
        $this->assertSame($before, array_intersect_key($this->savedParameters(), $before));
    }

    /**
     * @param array<string, string|bool> $values
     * @param array<string, mixed>       $expected
     */
    #[TestWith(['/admin/configuration', 'general_configuration', 'gallery', ['allow_html_descriptions' => false], ['allow_html_descriptions' => false]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'albums', ['newcat_default_status' => 'private', 'inheritance_by_default' => true, 'newcat_default_visible' => false], ['newcat_default_status' => 'private', 'inheritance_by_default' => true, 'newcat_default_visible' => false]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'representatives', ['allow_random_representative' => true], ['allow_random_representative' => true]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'uploads', ['upload_form_automatic_rotation' => false, 'upload_form_all_types' => true, 'use_exif' => false, 'use_iptc' => true, 'allow_html_in_metadata' => true], ['upload_form_automatic_rotation' => false, 'upload_form_all_types' => true, 'use_exif' => false, 'use_iptc' => true, 'allow_html_in_metadata' => true]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'users', ['guest_access' => false, 'authorize_remembering' => false], ['guest_access' => false, 'authorize_remembering' => false]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'deletions', ['never_delete_originals' => true], ['never_delete_originals' => true]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'history', ['nb_logs_page' => '50'], ['nb_logs_page' => 50]])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'mails', ['mail_sender_name' => 'Holidays', 'mail_sender_email' => 'gallery@example.org'], ['mail_sender_name' => 'Holidays', 'mail_sender_email' => 'gallery@example.org']])]
    #[TestWith(['/admin/configuration/display', 'display_configuration', 'main_page', ['show_thumbnail_caption' => false, 'top_number' => '30', 'paginate_pages_around' => '3', 'level_separator' => ' > '], ['show_thumbnail_caption' => false, 'top_number' => 30, 'paginate_pages_around' => 3, 'level_separator' => ' > ']])]
    #[TestWith(['/admin/configuration/display', 'display_configuration', 'photo_page', ['derivative_default_size' => 'large', 'show_exif' => false, 'show_iptc' => true], ['derivative_default_size' => 'large', 'show_exif' => false, 'show_iptc' => true]])]
    #[TestWith(['/admin/configuration/display', 'display_configuration', 'tag_lists', ['tags_default_display_mode' => 'letters', 'full_tag_cloud_items_number' => '100', 'tag_letters_column_number' => '3', 'menubar_tag_cloud_items_number' => '10', 'content_tag_cloud_items_number' => '5'], ['tags_default_display_mode' => 'letters', 'full_tag_cloud_items_number' => 100, 'tag_letters_column_number' => 3, 'menubar_tag_cloud_items_number' => 10, 'content_tag_cloud_items_number' => 5]])]
    public function testTheSettingsOfTheOldConfigurationFileAreSaved(string $url, string $formName, string $group, array $values, array $expected): void
    {
        $this->submitSettings($url, $formName, $group, $values);

        $this->assertResponseRedirects($url);
        foreach ($expected as $param => $value) {
            $this->assertSame($value, $this->savedValue($param), $param);
        }
    }

    #[TestWith(['/admin/configuration', 'general_configuration', 'mails', 'mail_sender_email', 'not an address'])]
    #[TestWith(['/admin/configuration', 'general_configuration', 'history', 'nb_logs_page', '0'])]
    #[TestWith(['/admin/configuration/display', 'display_configuration', 'main_page', 'level_separator', '<script>'])]
    #[TestWith(['/admin/configuration/display', 'display_configuration', 'tag_lists', 'tag_letters_column_number', '0'])]
    #[TestWith(['/admin/configuration/display', 'display_configuration', 'tag_lists', 'menubar_tag_cloud_items_number', ''])]
    public function testAnInvalidSettingOfTheOldConfigurationFileIsNotSaved(string $url, string $formName, string $group, string $param, string $value): void
    {
        $before = $this->savedValue($param);

        $this->submitSettings($url, $formName, $group, [$param => $value]);

        $this->assertSelectorExists('.invalid-feedback');
        $this->assertSame($before, $this->savedValue($param));
    }

    /**
     * @param array<string, string|bool> $values
     */
    private function submitSettings(string $url, string $formName, string $group, array $values): void
    {
        $this->setGalleryTitle();
        $form = $this->client->request('GET', $url)->filter(sprintf('form[name="%s"]', $formName))->form();
        foreach ($values as $param => $value) {
            $form->setValues([sprintf('%s[%s][%s]', $formName, $group, $param) => $value]);
        }

        $this->client->submit($form);
    }

    /**
     * Set by the installer in a real gallery.
     */
    private function setGalleryTitle(): void
    {
        $conf = static::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $conf->addOrUpdateParam('gallery_title', 'Phyxo gallery', ConfEnum::STRING);
    }

    /**
     * @return array<string, mixed>
     */
    private function savedParameters(): array
    {
        $this->getEntityManager()->clear();
        $parameters = [];
        foreach ($this->getEntityManager()->getRepository(Config::class)->findAll() as $config) {
            $parameters[(string) $config->getParam()] = json_decode((string) $config->getValue(), true) ?? $config->getValue();
        }
        // PostgreSQL returns the updated rows last
        ksort($parameters);

        return $parameters;
    }

    #[TestWith(['/admin/configuration/default', 'user_infos[user_preferences]'])]
    #[TestWith(['/admin/users/%d/edit', 'user_profile[user_infos][user_preferences]'])]
    public function testTheDisplayPreferencesOfAUserFollowTheSwitches(string $url, string $fields): void
    {
        $guest = $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => 'guest']);
        $this->assertInstanceOf(User::class, $guest);

        foreach ([true, false] as $checked) {
            $crawler = $this->client->request('GET', sprintf($url, $guest->getId()));
            $form = $crawler->filter('form:has([name$="[nb_image_page]"])')->selectButton(strstr($fields, '[', true) . '[validate]')->form();
            $form->setValues([$fields . '[expand]' => $checked, $fields . '[show_nb_comments]' => $checked, $fields . '[show_nb_hits]' => !$checked]);
            $this->client->submit($form);

            $this->assertResponseRedirects();
            $this->getEntityManager()->clear();
            $userInfos = $this->getEntityManager()->find(User::class, $guest->getId())?->getUserInfos();
            $this->assertSame([$checked, $checked, !$checked], [$userInfos?->wantExpand(), $userInfos?->getShowNbComments(), $userInfos?->getShowNbHits()]);
        }
    }

    public function testTheNewAlbumsFollowTheSettingOfTheComments(): void
    {
        $this->saveGeneral('albums', ['newcat_default_status' => 'public']);
        $this->createAlbumFromTheAdmin('Without comments');

        $this->saveGeneral('albums', ['newcat_default_status' => 'public', 'newcat_default_commentable' => '1']);
        $this->createAlbumFromTheAdmin('With comments');

        $this->assertFalse($this->isCommentable('Without comments'));
        $this->assertTrue($this->isCommentable('With comments'));
    }

    private function createAlbumFromTheAdmin(string $name): void
    {
        $form = $this->client->request('GET', '/admin/albums')->filter('form:has(input[name="album_name"])')->form();
        $this->client->submit($form, ['album_name' => $name]);
        $this->assertResponseRedirects('/admin/albums');
    }

    private function isCommentable(string $name): bool
    {
        $this->getEntityManager()->clear();
        $album = $this->getEntityManager()->getRepository(Album::class)->findOneBy(['name' => $name]);
        $this->assertInstanceOf(Album::class, $album);

        return (bool) $album->isCommentable();
    }

    public function testTheTagsOfTheTitleAreRemovedWhenHtmlIsNotAllowed(): void
    {
        $conf = static::getContainer()->get(Conf::class);
        $this->assertInstanceOf(Conf::class, $conf);
        $conf->addOrUpdateParam('allow_html_descriptions', false, ConfEnum::BOOLEAN);

        $this->saveGeneral('gallery', ['gallery_title' => '<b>Holidays</b>']);
        $this->assertSame('Holidays', $this->savedValue('gallery_title'));

        $this->saveGeneral('gallery', ['gallery_title' => '<b></b>']);
        $this->assertResponseStatusCodeSame(422);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[TestWith(['gallery', ['gallery_title' => '']])]
    #[TestWith(['photos', ['order_by' => ['']]])]
    #[TestWith(['photos', ['order_by' => ['password ASC']]])]
    #[TestWith(['mails', ['mail_theme' => '../secret']])]
    public function testAnInvalidGeneralSettingIsShownAndNotSaved(string $group, array $values): void
    {
        $title = $this->savedValue('gallery_title');
        $order = $this->savedValue('order_by');

        $this->saveGeneral($group, $values);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('.settings-group .invalid-feedback');
        $this->assertSame($title, $this->savedValue('gallery_title'));
        $this->assertSame($order, $this->savedValue('order_by'));
        $this->assertSame('clear', $this->savedValue('mail_theme'));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function saveGeneral(string $group, array $values): void
    {
        $form = $this->client->request('GET', '/admin/configuration')->selectButton('Save Settings')->form();
        $data = $form->getPhpValues()['general_configuration'];
        // set by the installer in a real gallery
        $data['gallery']['gallery_title'] = 'Phyxo gallery';
        $data[$group] = $values;
        $this->client->request('POST', $form->getUri(), ['general_configuration' => $data]);
    }

    /**
     * @param array<string, string|bool> $values
     */
    private function saveSizes(array $values): void
    {
        $form = $this->client->request('GET', '/admin/configuration/sizes')->selectButton('Save Settings')->form();
        foreach ($values as $field => $value) {
            $form->setValues(['sizes_configuration' . $field => $value]);
        }

        $this->client->submit($form);
    }

    /**
     * @return array<string, array{int, int, bool}>
     */
    private function savedSizes(): array
    {
        $derivatives = $this->savedValue('derivatives');
        $this->assertIsArray($derivatives);

        return array_map(static fn (DerivativeParams $params): array => [...$params->getSizing()->getIdealSize(), $params->getSizing()->getMaxCrop() > 0], $derivatives['d']);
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
