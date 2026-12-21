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
use App\Entity\Image;
use App\Entity\User;
use App\Entity\UserFeed;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use DateTime;
use DateTimeInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * A feed reader has no session: the identifier of the feed gives the rights of its owner, as in Piwigo.
 */
class FeedTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private User $john;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::mockTime('2026-03-04 05:06:07');

        $this->john = $this->createUser('john');
    }

    public function testTheNewsAreTitledWithTheTimeOfTheRequest(): void
    {
        $feed = $this->createFeed($this->john, new DateTime('2026-03-01 10:00:00'));
        $this->comment($this->createImage('Peak', [$this->createAlbum('Travels')]), true);

        $this->assertContains('New on 2026-03-04 05:06:07', $this->texts($this->requestFeed($feed), '//item/title'));
    }

    public function testTheFeedShowsWhatItsOwnerSees(): void
    {
        $this->john->getUserInfos()->setLevel(UserPrivacyLevelType::FAMILY);
        $feed = $this->createFeed($this->john, new DateTime('2026-03-01 10:00:00'));
        $this->comment($this->createImage('Family secret', [$this->createAlbum('Home')], UserPrivacyLevelType::FAMILY), true);

        $crawler = $this->requestFeed($feed);

        $this->assertStringContainsString('(as john)', $crawler->filterXPath('//channel/title')->text());
        $this->assertStringContainsString('one new comment', implode(' ', $this->texts($crawler, '//item/description')));
    }

    public function testTheFeedOfAnAdministratorCountsTheCommentsToValidate(): void
    {
        $feed = $this->createFeed($this->createUser('admin', UserStatusType::ADMIN), new DateTime('2026-03-01 10:00:00'));
        $this->comment($this->createImage('Peak', [$this->createAlbum('Travels')]), false);

        $descriptions = implode(' ', $this->texts($this->requestFeed($feed), '//item/description'));

        $this->assertStringContainsString('one new comment to validate', $descriptions);
    }

    public function testTheLastCheckOfAFeedWithoutNewsIsRenewedAfterThirtyDays(): void
    {
        $feed = $this->createFeed($this->john, new DateTime('2026-01-01 10:00:00'));

        $this->requestFeed($feed);

        $this->assertSame('2026-03-04 05:06:07', $this->lastCheck($feed)?->format('Y-m-d H:i:s'));
    }

    public function testTheLastCheckOfAFeedWithoutNewsIsKeptBeforeThirtyDays(): void
    {
        $feed = $this->createFeed($this->john, new DateTime('2026-02-20 10:00:00'));

        $this->requestFeed($feed);

        $this->assertSame('2026-02-20 10:00:00', $this->lastCheck($feed)?->format('Y-m-d H:i:s'));
    }

    private function createFeed(User $owner, DateTimeInterface $lastCheck): UserFeed
    {
        $feed = new UserFeed();
        $feed->setUser($owner);
        $feed->setLastCheck($lastCheck);
        $this->getEntityManager()->persist($feed);
        $this->getEntityManager()->flush();

        return $feed;
    }

    private function comment(Image $image, bool $validated): void
    {
        $comment = new Comment();
        $comment->setImage($image);
        $comment->setDate(new DateTime('2026-03-02 10:00:00'));
        $comment->setValidated($validated);
        if ($validated) {
            $comment->setValidationDate(new DateTime('2026-03-02 10:00:00'));
        }
        $comment->setContent('Nice');
        $this->getEntityManager()->persist($comment);
        $this->getEntityManager()->flush();
    }

    private function requestFeed(UserFeed $feed): Crawler
    {
        $crawler = $this->client->request('GET', '/feed/' . $feed->getUuid());

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/rss+xml; charset=UTF-8');

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private function texts(Crawler $crawler, string $xpath): array
    {
        return $crawler->filterXPath($xpath)->each(static fn (Crawler $node): string => $node->text());
    }

    private function lastCheck(UserFeed $feed): ?DateTimeInterface
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(UserFeed::class)->findOneBy(['uuid' => $feed->getUuid()])?->getLastCheck();
    }
}
