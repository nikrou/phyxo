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

use App\Entity\Comment;
use App\Enum\UserStatusType;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Comments can only be changed from the gallery pages by administrators, or by their authors when allowed.
 */
class CommentPermissionTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testOtherUsersCannotChangeAComment(): void
    {
        $client = static::createClient();
        $this->createUser('guest', UserStatusType::GUEST);
        $john = $this->createUser('john');
        $mary = $this->createUser('mary');
        $image = $this->createImage('Sunset', [$this->createAlbum('Travels')]);

        $comment = new Comment();
        $comment->setImage($image);
        $comment->setUser($john);
        $comment->setAuthor('john');
        $comment->setContent('Mine');
        $comment->setDate(new DateTime());
        $comment->setValidated(false);
        $this->getEntityManager()->persist($comment);
        $this->getEntityManager()->flush();
        $commentId = $comment->getId();

        foreach (['update', 'validate', 'delete'] as $action) {
            $client->request('POST', sprintf('/comments/%s/%d', $action, $commentId));
            // guests are asked to log in
            $this->assertResponseRedirects('/identification', null, $action . ' by a guest');
        }

        $client->loginUser($mary);
        foreach (['update', 'validate', 'delete'] as $action) {
            $client->request('POST', sprintf('/comments/%s/%d', $action, $commentId));
            $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, $action . ' by another user');
        }

        $this->getEntityManager()->clear();
        $this->assertInstanceOf(Comment::class, $this->getEntityManager()->getRepository(Comment::class)->find($commentId));
    }
}
