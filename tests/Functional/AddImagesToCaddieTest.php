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

use App\Entity\Caddie;
use App\Enum\UserStatusType;
use App\Tests\Factory\ImageFactory;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AddImagesToCaddieTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    public function testAddImagesToCaddie(): void
    {
        $client = static::createClient();
        UserFactory::new(['username' => 'guest'])->withUserInfos(['status' => UserStatusType::GUEST])->create();
        $user = UserFactory::new()->withUserInfos()->create();
        $images = ImageFactory::createMany(2);

        $client->loginUser($user);

        $client->request('POST', '/api/caddy/add', server: ['CONTENT_TYPE' => 'application/ld+json', 'HTTP_ACCEPT' => 'application/ld+json'], content: json_encode([
            'userId' => $user->getId(),
            'imageIds' => [$images[0]->getId(), $images[1]->getId()],
        ], JSON_THROW_ON_ERROR));

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/ld+json');
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $caddieRepository = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Caddie::class);
        $caddies = $caddieRepository->findBy(['user' => $user->getId()]);

        $this->assertCount(2, $caddies);
        $this->assertSame($images[0]->getId(), $caddies[0]->getImage()->getId());
        $this->assertSame($images[1]->getId(), $caddies[1]->getImage()->getId());

        // don't know how to return message when using State processor
        // $this->assertJsonContains(['message' => 'Images added to caddie successfully']);
    }
}
