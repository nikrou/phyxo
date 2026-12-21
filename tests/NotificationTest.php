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

namespace App\Tests;

use App\Entity\Image;
use App\Entity\User;
use App\Entity\UserCache;
use App\Notification;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Override;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The news and the recent post dates of the RSS feeds.
 */
class NotificationTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private Notification $notification;
    private User $john;

    #[Override]
    protected function setUp(): void
    {
        $this->john = $this->createUser('john');
        $userCache = new UserCache();
        $userCache->setUser($this->john);
        $this->getEntityManager()->persist($userCache);

        // two photos posted on 2026-01-01 in two albums, one photo posted later in the first album
        $travels = $this->createAlbum('Travels');
        $this->createImage('Peak', [$travels]);
        $this->createImage('Lake', [$this->createAlbum('Home')]);
        $this->createImage('Forest', [$travels])->setDateAvailable(new DateTime('2026-02-01 10:00:00'));
        $this->getEntityManager()->flush();

        /** @var Notification $notification */
        $notification = static::getContainer()->get(Notification::class);
        $this->notification = $notification;
    }

    public function testEachRecentPostDateShowsThePhotosPostedThatDay(): void
    {
        $dates = $this->notification->get_recent_post_dates($this->john, 2, 5, 5);

        $this->assertCount(2, $dates);
        $this->assertSame(['Forest'], $this->names($dates[0]['elements'] ?? []));
        $this->assertEqualsCanonicalizing(['Peak', 'Lake'], $this->names($dates[1]['elements'] ?? []));
    }

    public function testTheDescriptionOfARecentPostDateCountsTheUpdatedAlbums(): void
    {
        $dates = $this->notification->get_recent_post_dates($this->john, 2, 5, 5);

        $description = $this->notification->get_html_description_recent_post_date($dates[1]);

        $this->assertStringContainsString('2 albums updated', $description);
    }

    public function testTheNewsCountTheUpdatedAlbumsAndNotThePhotos(): void
    {
        $this->assertSame(3, $this->notification->nb_new_elements($this->john));
        $this->assertSame(2, $this->notification->nb_updated_albums($this->john));
    }

    /**
     * @param list<Image> $images
     *
     * @return list<string>
     */
    private function names(array $images): array
    {
        return array_map(static fn (Image $image): string => (string) $image->getName(), $images);
    }
}
