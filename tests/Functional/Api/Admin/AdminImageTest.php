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

namespace App\Tests\Functional\Api\Admin;

use App\Entity\Album;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class AdminImageTest extends ApiTestCase
{
    private Album $travels;
    private Album $family;
    private Image $peak;
    private Image $secret;
    private Tag $nature;
    private Tag $sea;
    private User $admin;
    private string $adminToken;

    protected function setUp(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $this->admin = $this->createUser('admin', UserStatusType::ADMIN);
        $this->travels = $this->createAlbum('Travels');
        // private album not granted to the administrator
        $this->family = $this->createAlbum('Family', null, Album::STATUS_PRIVATE);
        $this->peak = $this->createImage('Peak', [$this->travels]);
        $this->secret = $this->createImage('Secret', [$this->family], UserPrivacyLevelType::ADMINS);
        $this->peak->setMd5sum('aaa');
        $this->secret->setMd5sum('bbb');
        $this->nature = $this->createTag('Nature', [$this->peak]);
        $this->sea = $this->createTag('Sea', []);
        [, $this->adminToken] = $this->createApiToken($this->admin);
    }

    /** @var list<string> files added to the test upload directory */
    private array $uploadedFiles = [];

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->uploadedFiles);

        parent::tearDown();
    }

    public function testListsAllImages(): void
    {
        $data = $this->request('GET', '/api/admin/images');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['Peak', 'Secret'], array_column($data['member'], 'name'));
        $this->assertSame([[$this->travels->getId()], [$this->family->getId()]], array_column($data['member'], 'albumIds'));
        $this->assertSame([0, 8], array_column($data['member'], 'level'));

        $this->assertSame(['Secret'], array_column($this->request('GET', sprintf('/api/admin/images?album=%d', $this->family->getId()))['member'], 'name'));
        $this->assertSame(['Peak'], array_column($this->request('GET', '/api/admin/images?md5sum=aaa,zzz')['member'], 'name'));
        $this->assertSame(['Secret'], array_column($this->request('GET', '/api/admin/images?file=secret.jpg')['member'], 'name'));
    }

    public function testUpdateImage(): void
    {
        $this->setConf('allow_html_descriptions', false);
        $url = sprintf('/api/admin/images/%d', $this->peak->getId());
        $data = $this->request('PATCH', $url, [
            'name' => 'Mont Blanc',
            'author' => 'Alice',
            'description' => '<b>High</b>',
            'dateCreation' => '2020-07-14T12:00:00+00:00',
            'level' => 4,
            'albumIds' => [$this->family->getId()],
            'tagIds' => [$this->sea->getId()],
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame('Mont Blanc', $data['name']);
        $this->assertSame('Alice', $data['author']);
        $this->assertSame('High', $data['description']);
        $this->assertSame(4, $data['level']);
        $this->assertSame([$this->family->getId()], $data['albumIds']);
        $this->assertSame([$this->sea->getId()], $data['tagIds']);
        $this->assertStringStartsWith('2020-07-14', $data['dateCreation']);

        // only the given properties change
        $data = $this->request('PATCH', $url, ['author' => 'Bob']);
        $this->assertSame('Mont Blanc', $data['name']);
        $this->assertSame([$this->family->getId()], $data['albumIds']);

        $this->request('PATCH', $url, ['albumIds' => [9999]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->request('PATCH', $url, ['albumIds' => []]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->request('PATCH', $url, ['level' => 3]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->request('PATCH', $url, ['tagIds' => [9999]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testDeleteImage(): void
    {
        $this->request('DELETE', sprintf('/api/admin/images/%d', $this->secret->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->request('GET', sprintf('/api/admin/images/%d', $this->secret->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUploadImage(): void
    {
        $data = $this->upload(['albumIds' => [$this->travels->getId()], 'name' => 'Sample', 'level' => '2']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('Sample', $data['name']);
        $this->assertSame('sample.jpg', $data['file']);
        $this->assertSame(2, $data['level']);
        $this->assertSame([$this->travels->getId()], $data['albumIds']);
        $this->assertSame(md5_file(dirname(__DIR__, 3) . '/fixtures/media/sample.jpg'), $data['md5sum']);
        $this->assertGreaterThan(0, $data['width']);

        $image = $this->getEntityManager()->getRepository(Image::class)->find($data['id']);
        $this->assertInstanceOf(Image::class, $image);
        $path = (string) $image->getPath();
        $this->assertStringStartsWith('./upload/' . date('Y/m/d/'), $path);
        $this->assertStringEndsWith(substr((string) md5_file(dirname(__DIR__, 3) . '/fixtures/media/sample.jpg'), 0, 8) . '.jpg', $path);
        $this->uploadedFiles[] = dirname(__DIR__, 3) . substr($path, 1);
        $this->assertFileExists(dirname(__DIR__, 3) . substr($path, 1));
    }

    public function testUploadImageInChunks(): void
    {
        $sample = (string) file_get_contents(dirname(__DIR__, 3) . '/fixtures/media/sample.jpg');
        $chunks = str_split($sample, (int) ceil(strlen($sample) / 3));
        $this->assertCount(3, $chunks);
        $fields = ['albumIds' => [$this->travels->getId()], 'uploadId' => 'o_1abc-2', 'chunks' => '3', 'fileName' => 'sample.jpg'];
        $imageCount = $this->getEntityManager()->getRepository(Image::class)->count([]);

        // out of order
        $this->upload([...$fields, 'chunk' => '1'], $this->chunkFile($chunks[1]), 'blob');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->upload([...$fields, 'chunk' => '0'], $this->chunkFile($chunks[0]), 'blob');
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->upload([...$fields, 'chunk' => '1'], $this->chunkFile($chunks[1]), 'blob');
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        $this->assertSame($imageCount, $this->getEntityManager()->getRepository(Image::class)->count([]));

        $data = $this->upload([...$fields, 'chunk' => '2'], $this->chunkFile($chunks[2]), 'blob');
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('sample.jpg', $data['file']);
        $this->assertSame(md5($sample), $data['md5sum']);

        $image = $this->getEntityManager()->getRepository(Image::class)->find($data['id']);
        $this->assertInstanceOf(Image::class, $image);
        $this->uploadedFiles[] = dirname(__DIR__, 3) . substr((string) $image->getPath(), 1);
        $this->assertSame([], glob(dirname(__DIR__, 3) . '/upload/buffer/chunks-*') ?: []);
    }

    public function testChunksOfAnotherUserAreNotMixed(): void
    {
        $fields = ['albumIds' => [$this->travels->getId()], 'uploadId' => 'shared-id', 'chunks' => '2'];
        $this->upload([...$fields, 'chunk' => '0'], $this->chunkFile('first part'), 'blob');
        $this->assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);

        [, $otherToken] = $this->createApiToken($this->createUser('other admin', UserStatusType::ADMIN));
        $this->upload([...$fields, 'chunk' => '1'], $this->chunkFile('second part'), 'blob', $otherToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->upload([...$fields, 'uploadId' => '../etc', 'chunk' => '0'], $this->chunkFile('first part'), 'blob');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        new Filesystem()->remove(glob(dirname(__DIR__, 3) . '/upload/buffer/chunks-*') ?: []);
    }

    public function testInvalidUploads(): void
    {
        $this->upload([]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->upload(['albumIds' => [9999]]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->upload(['albumIds' => [$this->travels->getId()], 'level' => '3']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        // not an image
        $this->upload(['albumIds' => [$this->travels->getId()]], __FILE__, 'script.php');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function upload(array $fields, ?string $source = null, string $name = 'sample.jpg', ?string $token = null): array
    {
        // the uploaded file is moved into the gallery: send a copy
        $copy = (string) tempnam(sys_get_temp_dir(), 'phyxo');
        copy($source ?? dirname(__DIR__, 3) . '/fixtures/media/sample.jpg', $copy);

        $response = static::createClient()->request('POST', '/api/admin/images', [
            'auth_bearer' => $token ?? $this->adminToken,
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => [
                'parameters' => $fields,
                'files' => ['file' => new UploadedFile($copy, $name, null, null, true)],
            ],
        ]);

        return $response->getStatusCode() === Response::HTTP_ACCEPTED ? [] : $response->toArray(false);
    }

    private function chunkFile(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'phyxo');
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $url, ?array $body = null): array
    {
        return $this->jsonRequest($method, $url, $this->adminToken, $body);
    }
}
