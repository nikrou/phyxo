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

use App\Entity\Comment;
use App\Entity\Image;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use DateTime;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comments on images: "Sunset" in the public "Travels" album, "Secret" only visible to admins, "Closed" in an album that does not accept comments.
 */
class CommentTest extends ApiTestCase
{
    private Image $sunset;
    private Image $secret;
    private Image $closed;
    private User $guest;
    private User $john;
    private string $johnToken;
    private string $adminToken;

    protected function setUp(): void
    {
        $this->guest = $this->createUser('guest', UserStatusType::GUEST);
        $this->john = $this->createUser('john');
        $this->john->setMailAddress('john@example.org');
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setLevel(UserPrivacyLevelType::ADMINS);

        $travels = $this->createAlbum('Travels');
        $noComments = $this->createAlbum('No comments');
        $noComments->setCommentable(false);
        $this->sunset = $this->createImage('Sunset', [$travels]);
        $this->secret = $this->createImage('Secret', [$travels], UserPrivacyLevelType::ADMINS);
        $this->closed = $this->createImage('Closed', [$noComments]);
        $this->getEntityManager()->flush();

        $this->setConf('activate_comments', true);
        [, $this->johnToken] = $this->createApiToken($this->john);
        [, $this->adminToken] = $this->createApiToken($admin);
    }

    public function testListsValidatedCommentsOfVisibleImages(): void
    {
        $this->createComment($this->sunset, $this->john, 'First', true, '2026-01-01');
        $this->createComment($this->sunset, $this->john, 'Waiting', false, '2026-01-02');
        $this->createComment($this->sunset, $this->guest, 'Second', true, '2026-01-03');
        $secretComment = $this->createComment($this->secret, $this->john, 'Hidden', true, '2026-01-01');

        $response = static::createClient()->request('GET', sprintf('/api/images/%d/comments', $this->sunset->getId()));
        $this->assertResponseIsSuccessful();
        $data = $response->toArray();
        $this->assertSame(2, $data['totalItems']);
        $this->assertSame(['First', 'Second'], array_column($data['member'], 'content'));
        $this->assertSame('john', $data['member'][0]['author']);
        $this->assertArrayNotHasKey('email', $data['member'][0]);

        // administrators also see comments waiting for validation
        $response = static::createClient()->request('GET', sprintf('/api/images/%d/comments', $this->sunset->getId()), ['auth_bearer' => $this->adminToken]);
        $this->assertSame(['First', 'Waiting', 'Second'], array_column($response->toArray()['member'], 'content'));

        // image above the privacy level of the user
        static::createClient()->request('GET', sprintf('/api/images/%d/comments', $this->secret->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        static::createClient()->request('GET', sprintf('/api/comments/%d', $secretComment->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        static::createClient()->request('GET', sprintf('/api/comments/%d', $secretComment->getId()), ['auth_bearer' => $this->adminToken]);
        $this->assertResponseIsSuccessful();
    }

    public function testCommentsCanBeDisabled(): void
    {
        $this->setConf('activate_comments', false);

        static::createClient()->request('GET', sprintf('/api/images/%d/comments', $this->sunset->getId()));
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->postComment($this->sunset, ['content' => 'Hello'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testUserPostsAComment(): void
    {
        $data = $this->postComment($this->sunset, ['content' => '  Nice picture ', 'author' => 'somebody else'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('Nice picture', $data['content']);
        $this->assertSame('john', $data['author']);
        $this->assertTrue($data['validated']);
        $this->assertSame($this->sunset->getId(), $data['imageId']);

        $comment = $this->getEntityManager()->getRepository(Comment::class)->find($data['id']);
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame('john@example.org', $comment->getEmail());

        // anti-flood: a second comment right after the first one is rejected
        $data = $this->postComment($this->sunset, ['content' => 'Again'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertStringContainsString('Anti-flood', $data['violations'][0]['message']);
    }

    public function testModeratedComment(): void
    {
        $this->setConf('comments_validation', true);

        $data = $this->postComment($this->sunset, ['content' => 'To be checked'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertFalse($data['validated']);

        $response = static::createClient()->request('GET', sprintf('/api/images/%d/comments', $this->sunset->getId()), ['auth_bearer' => $this->johnToken]);
        $this->assertSame(0, $response->toArray()['totalItems']);
    }

    public function testInvalidComments(): void
    {
        $this->postComment($this->sunset, ['content' => '   '], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->postComment($this->sunset, ['content' => 'Hello', 'websiteUrl' => 'not a url at all'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->postComment($this->secret, ['content' => 'Hello'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->postComment($this->closed, ['content' => 'Hello'], $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testGuestComments(): void
    {
        $this->postComment($this->sunset, ['content' => 'Hello']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->setConf('comments_forall', true);

        // a guest cannot use the name of a registered user
        $this->postComment($this->sunset, ['content' => 'Hello', 'author' => 'john']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);

        $data = $this->postComment($this->sunset, ['content' => 'Hello', 'author' => 'Visitor', 'email' => 'visitor@example.org']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('Visitor', $data['author']);

        $comment = $this->getEntityManager()->getRepository(Comment::class)->find($data['id']);
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame('visitor@example.org', $comment->getEmail());
        $this->assertSame($this->guest->getId(), $comment->getUser()?->getId());
    }

    public function testModeration(): void
    {
        $this->setConf('comments_validation', true);
        $pending = $this->createComment($this->sunset, $this->john, 'Pending', false, '2026-01-01');
        $validated = $this->createComment($this->sunset, $this->john, 'Validated', true, '2026-01-02');
        [, $maryToken] = $this->createApiToken($this->createUser('mary'));
        $url = sprintf('/api/comments/%d', $validated->getId());

        // authors can only edit or delete their comments when the gallery allows it
        $this->jsonRequest('PATCH', $url, $this->johnToken, ['content' => 'Edited']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('DELETE', $url, $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->setConf('user_can_edit_comment', true);
        $data = $this->jsonRequest('PATCH', $url, $this->johnToken, ['content' => 'Edited']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('Edited', $data['content']);
        // to be validated again
        $this->assertFalse($data['validated']);

        $this->jsonRequest('PATCH', sprintf('/api/comments/%d', $pending->getId()), $this->johnToken, ['validated' => true]);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND); // pending comments are only seen by administrators
        $this->jsonRequest('PATCH', $url, $maryToken, ['content' => 'Not mine']);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->jsonRequest('PATCH', $url, null, ['content' => 'Anonymous']);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $data = $this->jsonRequest('PATCH', sprintf('/api/comments/%d', $pending->getId()), $this->adminToken, ['validated' => true]);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($data['validated']);

        $this->jsonRequest('PATCH', sprintf('/api/comments/%d', $pending->getId()), $this->johnToken, ['validated' => false]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('PATCH', sprintf('/api/comments/%d', $pending->getId()), $maryToken, ['content' => 'Not mine']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->setConf('user_can_delete_comment', true);
        $this->jsonRequest('DELETE', sprintf('/api/comments/%d', $pending->getId()), $maryToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('DELETE', sprintf('/api/comments/%d', $pending->getId()), $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $commentId = $pending->getId();
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->getRepository(Comment::class)->find($commentId));
    }

    public function testTheWebmasterIsNotifiedOfTheChangesOfAnAuthor(): void
    {
        $this->createUser('webmaster', UserStatusType::WEBMASTER)->setMailAddress('webmaster@example.org');
        $this->getEntityManager()->flush();
        $this->setConf('mail_theme', 'clear', ConfEnum::STRING);
        $this->setConf('gallery_title', 'My gallery', ConfEnum::STRING);
        $url = sprintf('/api/comments/%d', $this->createComment($this->sunset, $this->john, 'First', true, '2026-01-02')->getId());
        foreach (['user_can_edit_comment', 'user_can_delete_comment', 'email_admin_on_comment_edition', 'email_admin_on_comment_deletion'] as $param) {
            $this->setConf($param, true);
        }

        $this->jsonRequest('PATCH', $url, $this->adminToken, ['validated' => true]);
        $this->assertEmailCount(0);

        $this->jsonRequest('PATCH', $url, $this->johnToken, ['content' => 'Edited']);
        $this->assertResponseIsSuccessful();
        $this->assertEmailCount(1);

        $this->jsonRequest('DELETE', $url, $this->johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertEmailCount(1);
    }

    /**
     * @param array<string, string> $body
     *
     * @return array<string, mixed>
     */
    private function postComment(Image $image, array $body, ?string $token = null): array
    {
        $response = static::createClient()->request('POST', sprintf('/api/images/%d/comments', $image->getId()), array_filter([
            'json' => $body,
            'auth_bearer' => $token,
        ]));

        return $response->toArray(false);
    }

    private function createComment(Image $image, User $user, string $content, bool $validated, string $date): Comment
    {
        $comment = new Comment();
        $comment->setImage($image);
        $comment->setUser($user);
        $comment->setAuthor($user->getUsername());
        $comment->setContent($content);
        $comment->setDate(new DateTime($date));
        $comment->setValidated($validated);
        $this->getEntityManager()->persist($comment);
        $this->getEntityManager()->flush();

        return $comment;
    }
}
