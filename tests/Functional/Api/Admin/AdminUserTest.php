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

use App\DataMapper\RateMapper;
use App\Entity\Album;
use App\Entity\Comment;
use App\Entity\Group;
use App\Entity\History;
use App\Entity\Image;
use App\Entity\Rate;
use App\Entity\User;
use App\Enum\PictureSectionType;
use App\Enum\UserStatusType;
use App\Tests\Functional\Api\ApiTestCase;
use DateTime;
use Symfony\Component\HttpFoundation\Response;

class AdminUserTest extends ApiTestCase
{
    private User $guest;
    private User $admin;
    private User $webmaster;
    private User $john;
    private string $adminToken;
    private string $webmasterToken;

    protected function setUp(): void
    {
        $this->guest = $this->createUser('guest', UserStatusType::GUEST);
        $this->webmaster = $this->createUser('webmaster', UserStatusType::WEBMASTER);
        $this->admin = $this->createUser('admin', UserStatusType::ADMIN);
        $this->john = $this->createUser('john');
        [, $this->adminToken] = $this->createApiToken($this->admin);
        [, $this->webmasterToken] = $this->createApiToken($this->webmaster);
    }

    public function testListsUsers(): void
    {
        $group = $this->createGroup('Family', [$this->john]);
        [, $johnToken] = $this->createApiToken($this->john);

        $data = $this->jsonRequest('GET', '/api/admin/users', $this->adminToken);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['guest', 'webmaster', 'admin', 'john'], array_column($data['member'], 'username'));
        $this->assertArrayNotHasKey('password', $data['member'][0]);

        $data = $this->jsonRequest('GET', '/api/admin/users?status=admin,webmaster', $this->adminToken);
        $this->assertSame(['webmaster', 'admin'], array_column($data['member'], 'username'));
        $data = $this->jsonRequest('GET', '/api/admin/users?username=JO', $this->adminToken);
        $this->assertSame(['john'], array_column($data['member'], 'username'));
        $data = $this->jsonRequest('GET', sprintf('/api/admin/users?group=%d', $group->getId()), $this->adminToken);
        $this->assertSame(['john'], array_column($data['member'], 'username'));
        $this->assertSame([$group->getId()], $data['member'][0]['groupIds']);

        $this->jsonRequest('GET', '/api/admin/users', $johnToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testCreateUser(): void
    {
        $family = $this->createGroup('Family', [], default: true);

        $data = $this->jsonRequest('POST', '/api/admin/users', $this->adminToken, ['username' => 'mary', 'password' => 'secret', 'email' => 'mary@example.org']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('normal', $data['status']);
        $this->assertSame([$family->getId()], $data['groupIds']);

        $this->getEntityManager()->clear();
        $mary = $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => 'mary']);
        $this->assertInstanceOf(User::class, $mary);
        $this->assertNotSame('secret', $mary->getPassword());

        foreach ([['username' => 'mary'], ['username' => 'Other', 'email' => 'mary@example.org'], ['username' => '<b>bold</b>'], ['username' => 'x', 'status' => 'guest'], ['username' => ' ']] as $body) {
            $this->jsonRequest('POST', '/api/admin/users', $this->adminToken, $body);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, (string) json_encode($body));
        }

        $this->jsonRequest('POST', '/api/admin/users', $this->adminToken, ['username' => 'boss', 'status' => 'admin']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $data = $this->jsonRequest('POST', '/api/admin/users', $this->webmasterToken, ['username' => 'boss', 'status' => 'admin']);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertSame('admin', $data['status']);
    }

    public function testTheWebmasterStatusIsTransferred(): void
    {
        $johnUrl = sprintf('/api/admin/users/%d', $this->john->getId());
        $adminUrl = sprintf('/api/admin/users/%d', $this->admin->getId());

        $this->jsonRequest('POST', '/api/admin/users', $this->webmasterToken, ['username' => 'second', 'status' => 'webmaster']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('PATCH', $johnUrl, $this->webmasterToken, ['status' => 'webmaster']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        // nothing is saved when another value is not valid
        $this->jsonRequest('PATCH', $adminUrl, $this->webmasterToken, ['status' => 'webmaster', 'theme' => 'unknown']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSame('webmaster', $this->jsonRequest('GET', sprintf('/api/admin/users/%d', $this->webmaster->getId()), $this->adminToken)['status']);

        $data = $this->jsonRequest('PATCH', $adminUrl, $this->webmasterToken, ['status' => 'webmaster']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('webmaster', $data['status']);
        $data = $this->jsonRequest('GET', '/api/admin/users?status=webmaster', $this->adminToken);
        $this->assertSame(['admin'], array_column($data['member'], 'username'));
        $this->jsonRequest('PATCH', $johnUrl, $this->webmasterToken, ['status' => 'admin']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUpdateUser(): void
    {
        $family = $this->createGroup('Family', []);
        $url = sprintf('/api/admin/users/%d', $this->john->getId());

        $data = $this->jsonRequest('PATCH', $url, $this->adminToken, [
            'username' => 'johnny',
            'email' => 'johnny@example.org',
            'level' => 4,
            'groupIds' => [$family->getId()],
            'nbImagePage' => 30,
            'enabledHigh' => false,
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertSame('johnny', $data['username']);
        $this->assertSame('johnny@example.org', $data['email']);
        $this->assertSame(4, $data['level']);
        $this->assertSame([$family->getId()], $data['groupIds']);
        $this->assertSame(30, $data['nbImagePage']);
        $this->assertFalse($data['enabledHigh']);

        $data = $this->jsonRequest('PATCH', $url, $this->adminToken, ['groupIds' => [], 'email' => '']);
        $this->assertSame([], $data['groupIds']);
        $this->assertNull($data['email']);

        foreach ([['username' => 'admin'], ['level' => 3], ['groupIds' => [999]], ['language' => 'xx_XX'], ['theme' => 'unknown'], ['email' => 'not an email']] as $body) {
            $this->jsonRequest('PATCH', $url, $this->adminToken, $body);
            $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY, (string) json_encode($body));
        }

        // the guest user holds the default preferences
        $guestUrl = sprintf('/api/admin/users/%d', $this->guest->getId());
        $data = $this->jsonRequest('PATCH', $guestUrl, $this->adminToken, ['nbImagePage' => 12]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(12, $data['nbImagePage']);
        $this->jsonRequest('PATCH', $guestUrl, $this->adminToken, ['password' => 'secret']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->jsonRequest('PATCH', $guestUrl, $this->webmasterToken, ['status' => 'normal']);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testOnlyWebmastersManageAdministrators(): void
    {
        $johnUrl = sprintf('/api/admin/users/%d', $this->john->getId());
        $adminUrl = sprintf('/api/admin/users/%d', $this->admin->getId());
        $webmasterUrl = sprintf('/api/admin/users/%d', $this->webmaster->getId());

        $this->jsonRequest('PATCH', $johnUrl, $this->adminToken, ['status' => 'admin']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('PATCH', $webmasterUrl, $this->adminToken, ['password' => 'taken']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('PATCH', $adminUrl, $this->adminToken, ['status' => 'webmaster']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->jsonRequest('DELETE', $webmasterUrl, $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // administrators can change their own account, but not their status
        $data = $this->jsonRequest('PATCH', $adminUrl, $this->adminToken, ['email' => 'admin@example.org', 'status' => 'admin']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('admin@example.org', $data['email']);
        $this->jsonRequest('PATCH', $webmasterUrl, $this->webmasterToken, ['status' => 'normal']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $data = $this->jsonRequest('PATCH', $johnUrl, $this->webmasterToken, ['status' => 'admin']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('admin', $data['status']);
        $data = $this->jsonRequest('PATCH', $adminUrl, $this->webmasterToken, ['status' => 'normal']);
        $this->assertSame('normal', $data['status']);

        // the former administrator lost the access to the administration
        $this->jsonRequest('GET', '/api/admin/users', $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testLastVisitAndSessionAuthentication(): void
    {
        foreach (['2026-03-01 10:00:00', '2026-03-02 08:30:15'] as $date) {
            $history = new History();
            $history->setUser($this->john);
            $history->setDate(new DateTime($date));
            $history->setTime(new DateTime($date));
            $history->setIp('127.0.0.1');
            $history->setSection(PictureSectionType::ALBUMS);
            $this->getEntityManager()->persist($history);
        }

        $this->getEntityManager()->flush();

        // the administration pages call the API with the session cookie
        $client = static::createClient();
        $client->loginUser($this->admin);
        $data = $client->request('GET', '/api/admin/users?username=john', ['headers' => ['Accept' => 'application/ld+json']])->toArray();
        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('2026-03-02T08:30:15', $data['member'][0]['lastVisit']);
        $this->assertNull($this->jsonRequest('GET', sprintf('/api/admin/users/%d', $this->admin->getId()), $this->adminToken)['lastVisit']);
        $this->assertStringStartsWith('2026-03-02T08:30:15', $this->jsonRequest('GET', sprintf('/api/admin/users/%d', $this->john->getId()), $this->adminToken)['lastVisit']);
    }

    public function testDeleteUser(): void
    {
        $album = $this->createAlbum('Private', status: Album::STATUS_PRIVATE);
        $peak = $this->createImage('Peak', [$album]);
        $lake = $this->createImage('Lake', [$album]);
        $this->createGroup('Family', [$this->john]);
        $album->addUserAccess($this->john);
        $mary = $this->createUser('mary');
        $this->rate($this->john, $peak, 5);
        $this->rate($this->john, $lake, 1);
        $this->rate($mary, $lake, 3);

        $comment = new Comment();
        $comment->setImage($peak);
        $comment->setUser($this->john);
        $comment->setAuthor('john');
        $comment->setContent('Nice');
        $comment->setDate(new DateTime());
        $this->getEntityManager()->persist($comment);

        $history = new History();
        $history->setUser($this->john);
        $history->setDate(new DateTime());
        $history->setTime(new DateTime());
        $history->setIp('127.0.0.1');
        $history->setSection(PictureSectionType::ALBUMS);
        $this->getEntityManager()->persist($history);
        $this->getEntityManager()->flush();
        $this->createApiToken($this->john);

        $this->jsonRequest('DELETE', sprintf('/api/admin/users/%d', $this->john->getId()), $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $em = $this->getEntityManager();
        $em->clear();
        $this->assertNull($em->getRepository(User::class)->findOneBy(['username' => 'john']));
        $this->assertSame([], $em->getRepository(Comment::class)->findAll());
        $this->assertCount(1, $em->getRepository(Rate::class)->findAll());
        $this->assertSame($this->guest->getId(), $em->getRepository(History::class)->findAll()[0]->getUser()->getId());
        $this->assertNull($em->getRepository(Image::class)->find($peak->getId())?->getRatingScore());
        $this->assertSame(3.0, $em->getRepository(Image::class)->find($lake->getId())?->getRatingScore());
        $this->assertSame([], $em->getRepository(Group::class)->findAll()[0]->getUsers()->toArray());

        foreach ([$this->guest, $this->admin] as $protected) {
            $this->jsonRequest('DELETE', sprintf('/api/admin/users/%d', $protected->getId()), $this->adminToken);
            $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        }
    }

    public function testDeleteRates(): void
    {
        $album = $this->createAlbum('Travels');
        $peak = $this->createImage('Peak', [$album]);
        $lake = $this->createImage('Lake', [$album]);
        $this->rate($this->john, $peak, 5);
        $this->rate($this->john, $lake, 1);
        $this->rate($this->guest, $lake, 4, 'abc');
        $this->rate($this->guest, $peak, 2, 'def');
        $url = sprintf('/api/admin/users/%d/rates', $this->john->getId());

        $this->assertSame(2, $this->jsonRequest('GET', $url, $this->adminToken)['count']);
        $this->jsonRequest('DELETE', $url . '?image=' . $lake->getId(), $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->assertSame(1, $this->jsonRequest('GET', $url, $this->adminToken)['count']);

        $guestUrl = sprintf('/api/admin/users/%d/rates', $this->guest->getId());
        $this->jsonRequest('DELETE', $guestUrl . '?anonymousId=abc', $this->adminToken);
        $this->assertSame(1, $this->jsonRequest('GET', $guestUrl, $this->adminToken)['count']);

        $this->jsonRequest('DELETE', $url, $this->adminToken);
        $this->assertSame(0, $this->jsonRequest('GET', $url, $this->adminToken)['count']);
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->getRepository(Image::class)->find($lake->getId())?->getRatingScore());
        $this->assertNotNull($this->getEntityManager()->getRepository(Image::class)->find($peak->getId())?->getRatingScore());

        $this->jsonRequest('GET', '/api/admin/users/999/rates', $this->adminToken);
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @param list<User> $users
     */
    private function createGroup(string $name, array $users, bool $default = false): Group
    {
        $group = new Group();
        $group->setName($name);
        $group->setIsDefault($default);
        $group->setLastModified(new DateTime());
        foreach ($users as $user) {
            $user->addGroup($group);
        }

        $this->getEntityManager()->persist($group);
        $this->getEntityManager()->flush();

        return $group;
    }

    private function rate(User $user, Image $image, int $value, string $anonymousId = ''): void
    {
        $rate = new Rate();
        $rate->setUser($user);
        $rate->setImage($image);
        $rate->setRate($value);
        $rate->setAnonymousId($anonymousId);
        $rate->setDate(new DateTime());
        $this->getEntityManager()->persist($rate);
        $this->getEntityManager()->flush();
        /** @var RateMapper $rateMapper */
        $rateMapper = static::getContainer()->get(RateMapper::class);
        $rateMapper->updateRatingScore();
    }
}
