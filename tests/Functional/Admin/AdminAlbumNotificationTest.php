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

use App\Entity\Group;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminAlbumNotificationTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testGroupMembersReceiveTheInformationMail(): void
    {
        $client = static::createClient();
        $entityManager = $this->getEntityManager();
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $entityManager->flush();

        $this->createUserWithMail('guest', UserStatusType::GUEST, null);
        $admin = $this->createUserWithMail('admin', UserStatusType::WEBMASTER, 'admin@example.com');
        $john = $this->createUserWithMail('john', UserStatusType::NORMAL, 'john@example.com');
        $jane = $this->createUserWithMail('jane', UserStatusType::NORMAL, 'jane@example.com');
        // a member without mail address cannot receive it
        $paul = $this->createUserWithMail('paul', UserStatusType::NORMAL, null);
        $this->createUserWithMail('bob', UserStatusType::NORMAL, 'bob@example.com');
        $family = $this->createGroup('Family', [$john, $jane, $paul]);
        $album = $this->createAlbum('Holidays');

        $client->loginUser($admin);
        $crawler = $client->request('GET', sprintf('/admin/album/%d/notification', $album->getId()));
        $this->assertResponseIsSuccessful();

        $form = $crawler->selectButton('Send')->form();
        $form['group'] = (string) $family->getId();
        $form['mail_content'] = 'Photos of the summer';
        $client->submit($form);

        $this->assertResponseRedirects(sprintf('/admin/album/%d/notification', $album->getId()));
        $this->assertEmailCount(1);

        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame([], $email->getTo());
        $this->assertEqualsCanonicalizing(['john@example.com', 'jane@example.com'], array_map(static fn (Address $address): string => $address->getAddress(), $email->getBcc()));
        $this->assertEmailAddressContains($email, 'from', 'admin@example.com');
        $this->assertEmailSubjectContains($email, 'Visit album Holidays');
        $this->assertEmailTextBodyContains($email, 'Discover album: Holidays');
        $this->assertEmailTextBodyContains($email, sprintf('http://localhost/album/%d', $album->getId()));
        $this->assertEmailTextBodyContains($email, 'Photos of the summer');
        $this->assertEmailHtmlBodyContains($email, 'Photos of the summer');
    }

    private function createUserWithMail(string $username, UserStatusType $status, ?string $mailAddress): User
    {
        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7, 'status' => $status];

        return UserFactory::new(['username' => $username, 'mail_address' => $mailAddress])
            ->withUserInfos($userInfos)
            ->afterInstantiate(static fn (User $user) => $user->addRole(User::getRoleFromStatus($status)))
            ->create();
    }

    /**
     * @param list<User> $users
     */
    private function createGroup(string $name, array $users): Group
    {
        $group = new Group();
        $group->setName($name);
        $group->setLastModified(new DateTime());
        foreach ($users as $user) {
            $user->addGroup($group);
        }

        $this->getEntityManager()->persist($group);
        $this->getEntityManager()->flush();

        return $group;
    }
}
