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

use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;

class MissingDerivativeTest extends ApiTestCase
{
    public function testListsSizesNotGeneratedYet(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        [, $token] = $this->createApiToken($this->createUser('admin', UserStatusType::ADMIN));
        $peak = $this->createImage('Peak', [$this->createAlbum('Travels')]);

        /** @var string $mediaCacheDir */
        $mediaCacheDir = static::getContainer()->getParameter('media_cache_dir');
        $cached = $mediaCacheDir . '/upload/2026/01/01/peak-th.jpg';
        $fs = new Filesystem();
        $fs->dumpFile($cached, 'thumbnail');

        try {
            $data = $this->jsonRequest('GET', sprintf('/api/admin/missing-derivatives?images=%d&types=thumb,medium', $peak->getId()), $token);
            $this->assertResponseIsSuccessful();
            $this->assertSame(['medium'], array_column($data['member'], 'type'));
            $this->assertStringEndsWith('/admin/media/upload/2026/01/01/peak-me.jpg', $data['member'][0]['url']);
        } finally {
            $fs->remove($cached);
        }

        $this->jsonRequest('GET', '/api/admin/missing-derivatives?images=1&types=huge', $token);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('GET', '/api/admin/missing-derivatives?images=abc', $token);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('GET', '/api/admin/missing-derivatives', $token);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
