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

use App\Entity\Album;
use App\Entity\Comment;
use App\Entity\Favorite;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Search;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Repository\CommentRepository;
use App\Repository\ImageRepository;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * "beach" can be seen by everybody, "secret" is above the privacy level of john, "hidden" is in a private album.
 */
class ImageVisibilityTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $john;
    private User $mary;
    private Album $holidays;
    private Album $private;
    private Tag $sea;

    /** @var array<string, Image> */
    private array $images = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');
        // as in production: the templates of the picture page read variables that are not always defined
        $twig->disableStrictVariables();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();

        $this->john = $this->createVisitor('john', UserPrivacyLevelType::DEFAULT);
        $this->mary = $this->createVisitor('mary', UserPrivacyLevelType::FAMILY);

        $this->holidays = $this->createAlbum('Holidays');
        $this->private = $this->createAlbum('Private', null, Album::STATUS_PRIVATE);
        $this->private->addUserAccess($this->mary);
        $this->images = [
            'beach' => $this->createImage('beach', [$this->holidays]),
            'secret' => $this->createImage('secret', [$this->holidays], UserPrivacyLevelType::FAMILY),
            'hidden' => $this->createImage('hidden', [$this->private]),
        ];

        foreach ($this->images as $name => $image) {
            $image->setHit(3);
            $image->setAuthor('author-' . $name);
            $image->setDateAvailable(new DateTime('today 10:00'));
            foreach ([$this->john, $this->mary] as $user) {
                $favorite = new Favorite();
                $favorite->setUser($user);
                $favorite->setImage($image);
                $this->getEntityManager()->persist($favorite);
            }

            $comment = new Comment();
            $comment->setImage($image);
            $comment->setUser($this->mary);
            $comment->setAuthor('mary');
            $comment->setContent('about ' . $name);
            $comment->setDate(new DateTime());
            $comment->setValidated(true);
            $comment->setValidationDate(new DateTime());
            $comment->setAnonymousId('');
            $comment->setEmail('');
            $comment->setWebsiteUrl('');
            $this->getEntityManager()->persist($comment);
        }

        $this->sea = $this->createTag('sea', array_values($this->images));
        $this->getEntityManager()->flush();
    }

    #[DataProvider('pagesWithPhotos')]
    public function testPagesShowOnlyTheVisiblePhotos(string $url, bool $showsPrivateAlbum = true): void
    {
        foreach ($this->images as $image) {
            $image->setRatingScore(4.5);
        }

        $this->getEntityManager()->flush();

        $this->assertPhotosOfPage(['beach'], $url, $this->john);
        $this->assertPhotosOfPage($showsPrivateAlbum ? ['beach', 'hidden', 'secret'] : ['beach', 'secret'], $url, $this->mary);
    }

    /**
     * @return iterable<string, array{0: string, 1?: bool}>
     */
    public static function pagesWithPhotos(): iterable
    {
        yield 'album' => ['/album/{album}', false];
        yield 'most visited' => ['/most_visited'];
        yield 'best rated' => ['/best_rated'];
        yield 'recent photos' => ['/recent_pics'];
        yield 'list given in the URL' => ['/list/{beach},{secret},{hidden}'];
        yield 'random' => ['/random'];
        yield 'favorites' => ['/favorites'];
        yield 'tag' => ['/tags/{tag}'];
        yield 'day of the calendar' => ['/calendar/posted/{day}'];
        yield 'search on a word' => ['/search/{search}'];
        yield 'comments' => ['/comments'];
        yield 'comments of an album' => ['/comments?album={album}', false];
    }

    /**
     * john sees one photo, mary sees the three.
     */
    #[DataProvider('calendarPages')]
    public function testTheCalendarCountsOnlyTheVisiblePhotos(string $url): void
    {
        foreach ([[$this->john, 'one photo'], [$this->mary, '3 photos']] as [$user, $expected]) {
            $this->request($user, $url);
            $this->assertResponseIsSuccessful();
            $content = (string) $this->client->getResponse()->getContent();
            $this->assertStringContainsString($expected, $this->client->getCrawler()->filter('h1')->last()->text());
            if ($user === $this->john) {
                $this->assertDoesNotMatchRegularExpression('/(secret|hidden)-\w+\.jpg/', $content);
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function calendarPages(): iterable
    {
        yield 'years' => ['/calendar/posted'];
        yield 'months' => ['/calendar/posted/{year}'];
        yield 'days' => ['/calendar/posted/{month}'];
    }

    public function testTheSearchFormShowsOnlyTheAuthorsOfVisiblePhotos(): void
    {
        $this->request($this->john, '/search');

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('author-beach', $content);
        $this->assertDoesNotMatchRegularExpression('/author-(secret|hidden)/', $content);
    }

    #[DataProvider('accessesToOnePhoto')]
    public function testAPhotoThatIsNotVisibleIsRefused(string $url, string $method = 'GET'): void
    {
        foreach (['secret', 'hidden'] as $name) {
            $this->request($this->john, str_replace('{photo}', '{' . $name . '}', $url), $method);
            $this->assertResponseStatusCodeSame(403, $name);
        }

        $this->request($this->john, str_replace('{photo}', '{beach}', $url), $method);
        $this->assertNotSame(403, $this->client->getResponse()->getStatusCode());
        $this->request($this->mary, str_replace('{photo}', '{secret}', $url), $method);
        $this->assertNotSame(403, $this->client->getResponse()->getStatusCode());
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}>
     */
    public static function accessesToOnePhoto(): iterable
    {
        yield 'page of the photo in an album' => ['/picture/{photo}/album/{album}'];
        yield 'page of the photo in a list' => ['/picture/{photo}/list/{beach}'];
        yield 'page of the photo in the calendar' => ['/picture/{photo}/calendar/posted/{day-path}'];
        yield 'add to favorites' => ['/add-to-favorites/{photo}', 'POST'];
    }

    public function testDownload(): void
    {
        $file = $this->createFileOfImage($this->images['beach']);
        $shared = $this->createImage('shared', [$this->holidays, $this->createAlbum('Summer')]);
        $shared->setPath((string) $this->images['beach']->getPath());
        $this->getEntityManager()->flush();
        $this->images['shared'] = $shared;

        try {
            foreach (['secret' => 403, 'hidden' => 403, 'beach' => 200, 'shared' => 200] as $name => $status) {
                $this->request($this->john, '/download/{' . $name . '}');
                $this->assertResponseStatusCodeSame($status, $name);
            }
        } finally {
            unlink($file);
        }
    }

    public function testTheFileOfAPhotoAboveThePrivacyLevelIsRefused(): void
    {
        foreach (['/media/upload/2026/01/01/secret.jpg', '/media/upload/2026/01/01/secret-me.jpg', '/media/upload/2026/01/01/hidden-me.jpg'] as $url) {
            $this->request($this->john, $url);
            $this->assertResponseStatusCodeSame(403, $url);
        }
    }

    public function testThePageOfAPhotoDoesNotNameItsPrivateAlbums(): void
    {
        $this->images['shared'] = $this->createImage('shared', [$this->holidays, $this->private]);

        $this->request($this->john, '/picture/{shared}/album/{album}');

        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString(sprintf('/album/%d"', $this->private->getId()), (string) $this->client->getResponse()->getContent());
    }

    public function testNotificationsCountOnlyTheVisiblePhotos(): void
    {
        $entityManager = $this->getEntityManager();
        /** @var ImageRepository $images */
        $images = $entityManager->getRepository(Image::class);
        /** @var CommentRepository $comments */
        $comments = $entityManager->getRepository(Comment::class);
        $yesterday = new DateTime('yesterday');

        foreach ([[[$this->private->getId()], UserPrivacyLevelType::DEFAULT, 1], [[], UserPrivacyLevelType::DEFAULT, 2], [[], UserPrivacyLevelType::FAMILY, 3]] as [$forbidden, $level, $expected]) {
            $this->assertSame($expected, $images->getNewElements($forbidden, $level, $yesterday, null, true));
            $this->assertSame($expected, $images->getUpdatedAlbums($forbidden, $level, $yesterday, null, true));
            $this->assertSame($expected, $comments->getNewComments($forbidden, $level, $yesterday, null, true));
            $this->assertSame($expected, $comments->countAvailableComments($forbidden, $level));
            $this->assertCount($expected, $images->findRandomImages(10, $forbidden, $level));
            $this->assertSame([$expected], array_map(intval(...), array_column($images->getRecentPostedImages(5, $forbidden, $level), 'nb_elements')));
            $this->assertSame($expected, (int) array_sum(array_column($images->getRecentImages(5, new DateTime('today 10:00'), $forbidden, $level), 'img_count')));
        }
    }

    public function testTheLegacyApiRefusesAPhotoThatIsNotVisible(): void
    {
        $_SERVER['SERVER_PROTOCOL'] ??= 'HTTP/1.1';
        // without tags: the method fails on them
        $this->createImage('secret2', [$this->holidays], UserPrivacyLevelType::FAMILY);
        $this->createImage('hidden2', [$this->private]);
        foreach ($this->getEntityManager()->getRepository(Image::class)->findBy(['name' => ['secret2', 'hidden2']]) as $image) {
            $image->setRatingScore(4.5);
            $this->getEntityManager()->flush();
            $this->client->loginUser($this->john);
            $this->client->request('GET', '/ws', ['method' => 'pwg.images.getInfo', 'image_id' => $image->getId()]);
            $this->assertResponseIsSuccessful();
            $this->assertStringNotContainsString((string) $image->getName(), (string) $this->client->getResponse()->getContent());
        }
    }

    private function createVisitor(string $name, UserPrivacyLevelType $level): User
    {
        $user = $this->createUser($name, UserStatusType::NORMAL);
        $user->getUserInfos()
            ->setTheme('treflez')
            ->setLanguage('en_GB')
            ->setLevel($level)
            ->setNbImagePage(15)
            ->setRecentPeriod(7)
            ->setEnabledHigh(true);

        return $user;
    }

    private function createFileOfImage(Image $image): string
    {
        /** @var string $projectDir */
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        $file = sprintf('%s/%s', $projectDir, $image->getPath());
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o777, true);
        }

        file_put_contents($file, 'content');

        return $file;
    }

    private function request(User $user, string $url, string $method = 'GET'): void
    {
        $parameters = [
            '{album}' => $this->holidays->getId(),
            '{tag}' => $this->sea->toUrl(),
            '{year}' => date('Y'),
            '{month}' => date('Y-m'),
            '{day}' => date('Y-m-d'),
            '{day-path}' => date('Y/m/d'),
        ];
        foreach ($this->images as $name => $image) {
            $parameters['{' . $name . '}'] = $image->getId();
        }

        if (str_contains($url, '{search}')) {
            $search = new Search();
            $search->setRules(base64_encode(serialize(['mode' => 'OR', 'fields' => ['allwords' => ['words' => ['.jpg'], 'mode' => 'OR', 'fields' => ['file']]]])));
            $search->setLastSeen(new DateTime());
            $this->getEntityManager()->persist($search);
            $this->getEntityManager()->flush();
            $parameters['{search}'] = $search->getId();
        }

        $this->client->loginUser($user);
        $this->client->request($method, strtr($url, array_map(strval(...), $parameters)));
        if ($url === '/random') {
            $this->client->followRedirect();
        }
    }

    /**
     * @param list<string> $expected
     */
    private function assertPhotosOfPage(array $expected, string $url, User $user): void
    {
        $this->request($user, $url);
        $this->assertResponseIsSuccessful();

        preg_match_all('#(beach|secret|hidden)-\w+\.jpg#', (string) $this->client->getResponse()->getContent(), $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);
        $this->assertSame($expected, $names);
    }
}
