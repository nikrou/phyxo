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
use App\Entity\Image;
use App\Entity\ImageAlbum;
use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class LegacyApiUploadTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private const string PHOTO = __DIR__ . '/../fixtures/media/img1.jpg';
    private const string OTHER_PHOTO = __DIR__ . '/../fixtures/media/sample.jpg';

    private KernelBrowser $client;
    private Album $holidays;
    private Album $summer;
    private Tag $sea;
    private string $uploadDir;

    #[Override]
    protected function setUp(): void
    {
        $_SERVER['SERVER_PROTOCOL'] ??= 'HTTP/1.1';
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->holidays = $this->createAlbum('Holidays');
        $this->summer = $this->createAlbum('Summer');
        $this->sea = $this->createTag('sea', []);
        $this->getEntityManager()->flush();
        $this->client->loginUser($admin);

        /** @var string $uploadDir */
        $uploadDir = static::getContainer()->getParameter('upload_dir');
        $this->uploadDir = $uploadDir;
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = [$this->uploadDir . '/buffer'];
        foreach ($this->getEntityManager()->getRepository(Image::class)->findAll() as $image) {
            $files[] = $this->getFile($image);
        }

        new Filesystem()->remove($files);
        parent::tearDown();
    }

    public function testAdd(): void
    {
        $sum = $this->sendChunks(self::PHOTO);
        $parameters = [
            'method' => 'pwg.images.add',
            'original_sum' => $sum,
            'original_filename' => 'beach.jpg',
            'name' => 'Beach',
            'categories' => $this->holidays->getId() . ',12;' . $this->summer->getId(),
            'tag_ids' => (string) $this->sea->getId(),
        ];
        $response = $this->post($parameters);

        $this->assertSame('ok', $response['stat'], (string) json_encode($response));
        $image = $this->getOnlyImage();
        $this->assertSame($image->getId(), $response['result']['image_id']);
        $this->assertSame(sprintf('/picture/%d/album/%d', $image->getId(), $this->holidays->getId()), $response['result']['url']);
        $this->assertSame('Beach', $image->getName());
        $this->assertSame($sum, $image->getMd5sum());
        // the photo is saved again, resized when it is too large
        $this->assertFileExists($this->getFile($image));
        $this->assertSame($image->getWidth(), (getimagesize($this->getFile($image)) ?: [])[0] ?? null);
        $this->assertCount(1, $image->getImageTags());
        $this->assertSame([$this->holidays->getId() => 12, $this->summer->getId() => 0], $this->getRanks($image));

        $this->sendChunks(self::PHOTO);
        $this->assertSame(['stat' => 'fail', 'err' => 500, 'message' => 'file already exists'], $this->post($parameters));
    }

    public function testAddFileReplacesTheFile(): void
    {
        $this->sendChunks(self::PHOTO);
        $this->post(['method' => 'pwg.images.add', 'original_sum' => md5_file(self::PHOTO), 'original_filename' => 'beach.jpg']);
        $image = $this->getOnlyImage();

        $this->sendChunks(self::OTHER_PHOTO, (string) $image->getMd5sum(), 'high');
        $response = $this->post(['method' => 'pwg.images.addFile', 'image_id' => (int) $image->getId(), 'type' => 'high', 'sum' => 'unused']);

        $this->assertSame('ok', $response['stat'], (string) json_encode($response));
        $this->assertFileEquals(self::OTHER_PHOTO, $this->getFile($this->getOnlyImage()));
    }

    public function testAddSimple(): void
    {
        $response = $this->upload(self::PHOTO, [
            'method' => 'pwg.images.addSimple',
            'category' => (int) $this->holidays->getId(),
            'name' => 'Beach',
            'level' => UserPrivacyLevelType::FAMILY->value,
            'tags' => 'sea,sun',
        ]);

        $this->assertSame('ok', $response['stat'], (string) json_encode($response));
        $image = $this->getOnlyImage();
        $this->assertSame(sprintf('/picture/%d/album/%d', $image->getId(), $this->holidays->getId()), $response['result']['url']);
        $this->assertSame('Beach', $image->getName());
        $this->assertSame(UserPrivacyLevelType::FAMILY, $image->getLevel());
        $this->assertCount(2, $image->getImageTags());
        $this->assertSame([$this->holidays->getId()], array_keys($this->getRanks($image)));
    }

    public function testAddSimpleWithoutAlbumThenReplaceTheFile(): void
    {
        $response = $this->upload(self::PHOTO, ['method' => 'pwg.images.addSimple']);
        $this->assertSame('ok', $response['stat'], (string) json_encode($response));
        $image = $this->getOnlyImage();
        $this->assertSame(sprintf('/picture/%d/file/photo.jpg', $image->getId()), $response['result']['url']);

        $response = $this->upload(self::OTHER_PHOTO, ['method' => 'pwg.images.addSimple', 'image_id' => (int) $image->getId()]);

        $this->assertSame('ok', $response['stat'], (string) json_encode($response));
        $this->assertSame($image->getId(), $response['result']['image_id']);
        $this->assertFileEquals(self::OTHER_PHOTO, $this->getFile($this->getOnlyImage()));
    }

    public function testSetInfoAddsOrReplacesTheAlbums(): void
    {
        $image = $this->createImage('Beach', [$this->holidays]);
        $this->getEntityManager()->clear();
        $parameters = ['method' => 'pwg.images.setInfo', 'image_id' => (int) $image->getId(), 'categories' => (string) $this->summer->getId()];

        $this->assertSame('ok', $this->post([...$parameters, 'multiple_value_mode' => 'append'])['stat']);
        $this->assertSame([$this->holidays->getId(), $this->summer->getId()], array_keys($this->getRanks($image)));

        $this->assertSame('ok', $this->post([...$parameters, 'multiple_value_mode' => 'replace'])['stat']);
        $this->assertSame([$this->summer->getId()], array_keys($this->getRanks($image)));
    }

    /**
     * @param list<string> $expected
     */
    #[TestWith(['no_delete', ['Beach', 'Shared']])]
    #[TestWith(['delete_orphans', ['Shared']])]
    #[TestWith(['force_delete', []])]
    public function testDeleteAnAlbumWithItsPhotos(string $mode, array $expected): void
    {
        $this->createImage('Beach', [$this->holidays]);
        $this->createImage('Shared', [$this->holidays, $this->summer]);
        $this->getEntityManager()->clear();

        $response = $this->post([
            'method' => 'pwg.categories.delete',
            'category_id' => (int) $this->holidays->getId(),
            'photo_deletion_mode' => $mode,
        ]);

        $this->assertSame('ok', $response['stat'], (string) json_encode($response));
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->getRepository(Album::class)->findOneBy(['name' => 'Holidays']));
        $this->assertSame($expected, array_map(
            static fn (Image $image): ?string => $image->getName(),
            $this->getEntityManager()->getRepository(Image::class)->findBy([], ['id' => 'ASC'])
        ));
    }

    private function sendChunks(string $file, ?string $sum = null, string $type = 'file'): string
    {
        $content = (string) file_get_contents($file);
        $sum ??= md5($content);
        foreach (str_split($content, (int) ceil(strlen($content) / 2)) as $position => $chunk) {
            $response = $this->post(['method' => 'pwg.images.addChunk', 'data' => base64_encode($chunk), 'original_sum' => $sum, 'type' => $type, 'position' => $position]);
            $this->assertSame('ok', $response['stat']);
        }

        return $sum;
    }

    /**
     * @param array<string, string|int> $parameters
     *
     * @return array<string, mixed>
     */
    private function upload(string $file, array $parameters): array
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'phyxo');
        copy($file, $copy);
        $_FILES = ['image' => ['name' => 'photo.jpg', 'tmp_name' => $copy, 'error' => UPLOAD_ERR_OK]];

        try {
            return $this->post($parameters);
        } finally {
            $_FILES = [];
            new Filesystem()->remove($copy);
        }
    }

    /**
     * @param array<string, string|int|false> $parameters
     *
     * @return array<string, mixed>
     */
    private function post(array $parameters): array
    {
        $_POST = $parameters;

        try {
            $this->client->request('POST', '/ws', $parameters);
        } finally {
            $_POST = [];
        }

        $this->assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function getOnlyImage(): Image
    {
        $this->getEntityManager()->clear();
        $images = $this->getEntityManager()->getRepository(Image::class)->findAll();
        $this->assertCount(1, $images);

        return $images[0];
    }

    private function getFile(Image $image): string
    {
        return dirname($this->uploadDir) . '/' . $image->getPath();
    }

    /**
     * @return array<int, int|null> rank of the photo in each album
     */
    private function getRanks(Image $image): array
    {
        $this->getEntityManager()->clear();
        $ranks = [];
        foreach ($this->getEntityManager()->getRepository(ImageAlbum::class)->findBy(['image' => $image->getId()], ['album' => 'ASC']) as $imageAlbum) {
            $ranks[(int) $imageAlbum->getAlbum()->getId()] = $imageAlbum->getRank();
        }

        return $ranks;
    }
}
