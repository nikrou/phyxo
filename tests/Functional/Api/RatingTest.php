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

namespace App\Tests\Functional\Api;

use App\Entity\Image;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use Symfony\Component\HttpFoundation\Response;

class RatingTest extends ApiTestCase
{
    private Image $sunset;
    private Image $secret;
    private string $johnToken;
    private string $maryToken;

    protected function setUp(): void
    {
        $this->createUser('guest', UserStatusType::GUEST);
        $john = $this->createUser('john');
        $mary = $this->createUser('mary');
        $travels = $this->createAlbum('Travels');
        $this->sunset = $this->createImage('Sunset', [$travels]);
        $this->secret = $this->createImage('Secret', [$travels], UserPrivacyLevelType::ADMINS);
        $this->getEntityManager()->flush();

        $this->setConf('rate', true);
        $this->setConf('rate_anonymous', false);
        [, $this->johnToken] = $this->createApiToken($john);
        [, $this->maryToken] = $this->createApiToken($mary);
    }

    public function testRateAnImage(): void
    {
        $data = $this->request('GET', $this->sunset);
        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $data['count']);
        $this->assertNull($data['score']);
        $this->assertNull($data['userRate']);
        $this->assertSame([0, 1, 2, 3, 4, 5], $data['allowedRates']);

        $data = $this->request('PUT', $this->sunset, $this->johnToken, 4);
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $data['count']);
        $this->assertEquals(4, $data['average']);
        $this->assertSame(4, $data['userRate']);
        $this->assertNotNull($data['score']);

        // a new rate replaces the previous one
        $data = $this->request('PUT', $this->sunset, $this->johnToken, 2);
        $this->assertSame(1, $data['count']);
        $this->assertSame(2, $data['userRate']);

        $data = $this->request('PUT', $this->sunset, $this->maryToken, 5);
        $this->assertSame(2, $data['count']);
        $this->assertEquals(3.5, $data['average']);
        $this->assertSame(5, $data['userRate']);

        $this->assertSame(2, $this->request('GET', $this->sunset, $this->johnToken)['userRate']);
        $this->assertNull($this->request('GET', $this->sunset)['userRate']);
    }

    public function testRemoveOwnRate(): void
    {
        $this->request('PUT', $this->sunset, $this->johnToken, 4);
        $this->request('PUT', $this->sunset, $this->maryToken, 2);

        $this->request('DELETE', $this->sunset, $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $data = $this->request('GET', $this->sunset, $this->maryToken);
        $this->assertSame(1, $data['count']);
        $this->assertSame(2, $data['userRate']);

        // removing the last rate also resets the score of the image
        $this->request('DELETE', $this->sunset, $this->maryToken);
        $data = $this->request('GET', $this->sunset);
        $this->assertSame(0, $data['count']);
        $this->assertNull($data['score']);
    }

    public function testInvalidRates(): void
    {
        $this->request('PUT', $this->sunset, $this->johnToken, 9);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->request('PUT', $this->secret, $this->johnToken, 3);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->request('GET', $this->secret);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->setConf('rate', false);
        $this->request('GET', $this->sunset);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->request('PUT', $this->sunset, $this->johnToken, 3);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testGuestRates(): void
    {
        $this->request('PUT', $this->sunset, null, 3);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->setConf('rate_anonymous', true);
        $data = $this->request('PUT', $this->sunset, null, 3);
        $this->assertResponseIsSuccessful();
        $this->assertSame(3, $data['userRate']);

        $data = $this->request('PUT', $this->sunset, $this->johnToken, 5);
        $this->assertSame(2, $data['count']);
        $this->assertSame(3, $this->request('GET', $this->sunset)['userRate']);
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $method, Image $image, ?string $token = null, ?int $rate = null): array
    {
        $response = static::createClient()->request($method, sprintf('/api/images/%d/rating', $image->getId()), array_filter([
            'json' => $rate === null ? null : ['rate' => $rate],
            'auth_bearer' => $token,
        ], fn (mixed $value): bool => $value !== null));

        return $response->getStatusCode() === Response::HTTP_NO_CONTENT ? [] : $response->toArray(false);
    }
}
