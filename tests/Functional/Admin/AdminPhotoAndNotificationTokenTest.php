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
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Entity\UserMailNotification;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * An administrator who follows a link or opens a page of another site must not change a photo, the caddie or the subscriptions.
 */
class AdminPhotoAndNotificationTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string PHOTO_PATH = './var/photo-form-test.jpg';

    private const string CHECK_KEY = 'abcdefghijklmnop';

    private KernelBrowser $client;
    private string $photoFile;
    private int $adminId;
    private int $imageId;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $admin->setMailAddress('admin@example.com');
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        /** @var string $projectDir */
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $this->photoFile = $projectDir . '/' . self::PHOTO_PATH;
        copy($projectDir . '/tests/fixtures/media/img2.jpg', $this->photoFile);
        $image = $this->createImage('Lake', [$this->createAlbum('Travels')])->setPath(self::PHOTO_PATH);

        $subscription = new UserMailNotification();
        $subscription->setUser($admin)->setCheckKey(self::CHECK_KEY)->setEnabled(false);
        $this->getEntityManager()->persist($subscription);
        $this->getEntityManager()->flush();

        $this->adminId = (int) $admin->getId();
        $this->imageId = (int) $image->getId();
        $this->client->loginUser($admin);
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->photoFile);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function forgedForms(): iterable
    {
        yield 'properties' => ['/admin/photo/PHOTO', ['name' => 'Forged', 'level' => '0']];
        yield 'metadata' => ['/admin/photo/PHOTO/sync', []];
        yield 'center of interest' => ['/admin/photo/PHOTO/coi', ['l' => '0.1', 't' => '0.1', 'r' => '0.5', 'b' => '0.5']];
        yield 'rotation' => ['/admin/photo/PHOTO/rotate', ['rotation' => '6']];
        yield 'caddie' => ['/admin/photos/batch', ['batch' => 'PHOTO']];
        yield 'subscription' => ['/admin/notification/subscribe', ['trueify' => '1', 'cat_false' => [self::CHECK_KEY]]];
        yield 'sending' => ['/admin/notification/send', ['send_selection' => [self::CHECK_KEY]]];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('forgedForms')]
    public function testAFormOfAnotherSiteChangesNothing(string $url, array $data): void
    {
        $data = array_map(fn (mixed $value): mixed => $value === 'PHOTO' ? (string) $this->imageId : $value, $data);
        $state = $this->savedState();

        $this->client->request('POST', str_replace('PHOTO', (string) $this->imageId, $url), [...$data, '_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->assertEmailCount(0);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame($state, $this->savedState());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actionsWithoutPage(): iterable
    {
        yield 'metadata' => ['/admin/photo/PHOTO/sync'];
        yield 'caddie' => ['/admin/photos/batch'];
    }

    #[DataProvider('actionsWithoutPage')]
    public function testALinkChangesNothing(string $url): void
    {
        $this->addPhotoToCaddie();
        $state = $this->savedState();

        $this->client->request('GET', str_replace('PHOTO', (string) $this->imageId, $url));

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertSame($state, $this->savedState());
    }

    public function testThePropertiesOfAPhotoAreSaved(): void
    {
        $this->submit('/admin/photo/' . $this->imageId, 'Save Settings', ['name' => 'Mountain lake']);

        $this->assertResponseRedirects();
        $this->assertSame('Mountain lake', $this->savedState()['name']);
    }

    public function testTheMetadataOfAPhotoAreSynchronized(): void
    {
        $this->submit('/admin/photo/' . $this->imageId, 'Synchronize metadata');

        $this->assertResponseRedirects('/admin/photo/' . $this->imageId);
        $this->assertNotNull($this->savedState()['metadata']);
    }

    public function testTheCenterOfInterestIsSaved(): void
    {
        $this->submit(sprintf('/admin/photo/%d/coi', $this->imageId), 'Submit', ['l' => '0.1', 't' => '0.1', 'r' => '0.5', 'b' => '0.5']);

        $this->assertResponseRedirects();
        $this->assertNotEmpty($this->savedState()['coi']);
    }

    public function testTheCenterOfInterestPageShowsOnlyTheCroppedSizes(): void
    {
        $crawler = $this->client->request('GET', sprintf('/admin/photo/%d/coi', $this->imageId));

        $this->assertSame(['/media/var/photo-form-test-sq.jpg'], $crawler->filter('.fieldset img:not(#jcrop)')->extract(['src']));
        $this->assertSame(['{"idealSize":[120,120],"minSize":[120,120],"maxCrop":1}'], $crawler->filter('canvas.crop-preview')->extract(['data-sizing']));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function photoPages(): iterable
    {
        yield 'properties' => ['/admin/photo/%d'];
        yield 'center of interest' => ['/admin/photo/%d/coi'];
        yield 'rotation' => ['/admin/photo/%d/rotate'];
    }

    #[DataProvider('photoPages')]
    public function testThePagesOfAnUnknownPhotoAreNotFound(string $page): void
    {
        $this->client->request('GET', sprintf($page, $this->imageId + 1));

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAPhotoIsRotated(): void
    {
        $before = $this->savedState();

        $this->submit(sprintf('/admin/photo/%d/rotate', $this->imageId), 'Change orientation', ['rotation' => '6']);

        $this->assertResponseIsSuccessful();
        $this->assertNotSame($before['file'], $this->savedState()['file']);
    }

    public function testUploadedPhotosAreAddedToTheCaddie(): void
    {
        $crawler = $this->client->request('GET', '/admin/photos/add');
        // the button of this form is shown by the script of the page
        $this->client->submit($crawler->filter('#batch_photos')->closest('form')?->form() ?? $this->fail('No form'), ['batch' => (string) $this->imageId]);

        $this->assertResponseRedirects();
        $this->assertSame(1, $this->savedState()['caddie']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notificationPages(): iterable
    {
        yield 'subscriptions' => ['/admin/notification/subscribe'];
        yield 'sending' => ['/admin/notification/send'];
    }

    #[DataProvider('notificationPages')]
    public function testTheFormsOfTheNotificationsHaveAValidToken(string $url): void
    {
        $crawler = $this->client->request('GET', $url);
        $token = $crawler->filter('#notification_by_mail input[name="_token"]')->attr('value');

        $this->client->request('POST', $url, ['_token' => $token]);

        $this->client->followRedirect();
        $this->assertStringNotContainsString('Invalid security token', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed> $values
     */
    private function submit(string $page, string $button, array $values = []): void
    {
        $crawler = $this->client->request('GET', $page);
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->selectButton($button)->form(), $values);
    }

    private function addPhotoToCaddie(): void
    {
        $caddie = new Caddie();
        $caddie->setUser($this->getEntityManager()->getReference(User::class, $this->adminId) ?? $this->fail('No user'));
        $caddie->setImage($this->getEntityManager()->getReference(Image::class, $this->imageId) ?? $this->fail('No photo'));
        $this->getEntityManager()->persist($caddie);
        $this->getEntityManager()->flush();
    }

    /**
     * @return array<string, mixed>
     */
    private function savedState(): array
    {
        $this->getEntityManager()->clear();
        $image = $this->getEntityManager()->find(Image::class, $this->imageId);

        return [
            'name' => $image?->getName(),
            'coi' => $image?->getCoi(),
            'rotation' => $image?->getRotation(),
            'metadata' => $image?->getDateMetadataUpdate()?->format('c'),
            'file' => md5_file($this->photoFile),
            'caddie' => $this->getEntityManager()->getRepository(Caddie::class)->count([]),
            'subscribed' => $this->getEntityManager()->getRepository(UserMailNotification::class)->findOneBy(['check_key' => self::CHECK_KEY])?->getEnabled(),
        ];
    }
}
