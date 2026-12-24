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
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Rate;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserPrivacyLevelType;
use PHPUnit\Framework\Attributes\DataProvider;
use Phyxo\Conf;
use Phyxo\Ws\Error;
use Phyxo\Ws\Server;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class LegacyApiTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $john;
    private Album $holidays;
    private Image $beach;
    private Image $mountain;
    private Image $secret;
    private Tag $sea;

    protected function setUp(): void
    {
        $_SERVER['SERVER_PROTOCOL'] ??= 'HTTP/1.1';
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->john = $this->createUser('john');
        $this->john->getUserInfos()->setTheme('treflez')->setLanguage('en_GB')->setNbImagePage(15)->setEnabledHigh(true);

        $this->holidays = $this->createAlbum('Holidays');
        $this->beach = $this->createImage('Sunny Beach', [$this->holidays, $this->createAlbum('Summer')]);
        $this->beach->setComment('A walk along the shore, 100% sand');
        $this->beach->setRatingScore(4.5);
        $this->mountain = $this->createImage('Mountain', [$this->holidays]);
        $this->secret = $this->createImage('Secret beach', [$this->holidays], UserPrivacyLevelType::FAMILY);
        $this->sea = $this->createTag('sea', [$this->beach, $this->secret]);
        $this->getEntityManager()->flush();
        $this->client->loginUser($this->john);
    }

    /**
     * @param array<string, string|int> $parameters
     */
    #[DataProvider('refusedCalls')]
    public function testAnErrorIsReportedAsAFailure(array $parameters, int $code, string $message): void
    {
        $parameters = array_map(fn (string|int $value): string|int => $value === '{secret}' ? (int) $this->secret->getId() : $value, $parameters);

        $this->assertSame(['stat' => 'fail', 'err' => $code, 'message' => $message], $this->call($parameters));
    }

    /**
     * @return iterable<string, array{array<string, string|int>, int, string}>
     */
    public static function refusedCalls(): iterable
    {
        yield 'photo not visible' => [['method' => 'pwg.images.getInfo', 'image_id' => '{secret}'], 401, 'Access denied'];
        yield 'method for administrators' => [['method' => 'pwg.permissions.getList'], 401, 'Access denied'];
        yield 'unknown method' => [['method' => 'pwg.unknown'], 501, 'Method name is not valid'];
        yield 'no method' => [[], 501, 'Missing "method" name'];
        yield 'parameter missing' => [['method' => 'pwg.images.getInfo'], 1002, 'Missing parameters: image_id'];
        yield 'parameter of the wrong type' => [['method' => 'pwg.images.getInfo', 'image_id' => 'abc'], 1003, 'image_id must be an positive and not null integer'];
        yield 'action on a plugin by a link' => [['method' => 'pwg.plugins.performAction'], 405, 'This method requires HTTP POST'];
        yield 'action on a theme by a link' => [['method' => 'pwg.themes.performAction'], 405, 'This method requires HTTP POST'];
        yield 'update of an extension by a link' => [['method' => 'pwg.extensions.update'], 405, 'This method requires HTTP POST'];
        yield 'ignored update by a link' => [['method' => 'pwg.extensions.ignoreUpdate'], 405, 'This method requires HTTP POST'];
    }

    public function testInformationOfAPhotoWithTags(): void
    {
        $response = $this->call(['method' => 'pwg.images.getInfo', 'image_id' => (int) $this->beach->getId()]);

        $this->assertSame('ok', $response['stat'], json_encode($response));
        $image = $response['result']['image'];
        $this->assertSame('Sunny Beach', $image['name']);
        $this->assertCount(2, $image['categories']);
        $this->assertContains(sprintf('/album/%d', $this->holidays->getId()), array_column($image['categories'], 'url'));
        $this->assertCount(1, $image['tags']);
        $this->assertSame($this->sea->getId(), $image['tags'][0]['id']);
        $this->assertSame('sea', $image['tags'][0]['name']);
        $this->assertSame('/tags/' . $this->sea->toUrl(), $image['tags'][0]['url']);
        $this->assertSame(sprintf('/picture/%d/tags/%s', $this->beach->getId(), $this->sea->toUrl()), $image['tags'][0]['page_url']);
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('quickSearches')]
    public function testQuickSearch(string $words, array $expected): void
    {
        $response = $this->call(['method' => 'pwg.images.search', 'query' => $words]);
        $this->assertSame('ok', $response['stat'], json_encode($response));
        $names = array_column($response['result']['images'], 'name');
        sort($names);
        $this->assertSame($expected, $names);

        foreach ($response['result']['images'] as $image) {
            $this->assertSame(sprintf('/download/%d', $image['id']), $image['element_url']);
            $this->assertStringStartsWith('/media/upload/', $image['derivatives']['medium']['url']);
        }

        $this->client->request('GET', '/qsearch', ['q' => $words]);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $ids = $this->client->getCrawler()->filter('img[data-photo-id]');
        $this->assertCount(count($expected), $ids);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function quickSearches(): iterable
    {
        yield 'name, another case' => ['BEACH', ['Sunny Beach']];
        yield 'comment' => ['shore', ['Sunny Beach']];
        yield 'words in the name and in the comment' => ['walk sunny', ['Sunny Beach']];
        yield 'one of the words is missing' => ['walk mountain', []];
        yield 'file name' => ['.jpg', ['Mountain', 'Sunny Beach']];
        yield 'percent sign is not a wildcard' => ['100%', ['Sunny Beach']];
        yield 'percent sign only' => ['%unny', []];
        yield 'nothing' => ['dog', []];
    }

    /**
     * @param array<string, mixed>        $parameters
     * @param array<string, list<string>> $expected
     */
    #[DataProvider('imagesOfTags')]
    public function testImagesOfTags(array $parameters, array $expected): void
    {
        $tags = ['sea' => $this->sea, 'sun' => $this->createTag('sun', [$this->beach, $this->mountain])];
        $tags['Blue sky'] = $this->createTag('Blue sky', [$this->mountain])->setUrlName('blue_sky');
        $this->getEntityManager()->flush();
        if (isset($parameters['tag_id'])) {
            $parameters['tag_id'] = array_map(fn (string $name): int => (int) $tags[$name]->getId(), $parameters['tag_id']);
        }

        $response = $this->call(['method' => 'pwg.tags.getImages', ...$parameters]);

        $this->assertSame('ok', $response['stat'], json_encode($response));
        $images = $response['result']['images'];
        $found = [];
        foreach ($images as $image) {
            $found[$image['name']] = [];
            $this->assertSame(sprintf('/download/%d', $image['id']), $image['element_url']);
            foreach ($image['tags'] as $imageTag) {
                $tag = array_find($tags, fn (Tag $tag): bool => $tag->getId() === $imageTag['id']);
                $this->assertSame('/tags/' . $tag->toUrl(), $imageTag['url']);
                $this->assertSame(sprintf('/picture/%d/tags/%s', $image['id'], $tag->toUrl()), $imageTag['page_url']);
                $found[$image['name']][] = $tag->getName();
            }
            sort($found[$image['name']]);
        }
        $this->assertSame($expected, $found);
        $this->assertSame(['page' => 0, 'per_page' => 100, 'count' => count($expected), 'total_count' => count($expected)], $response['result']['paging']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, list<string>>}>
     */
    public static function imagesOfTags(): iterable
    {
        yield 'photo not visible left out' => [['tag_id' => ['sea']], ['Sunny Beach' => ['sea']]];
        yield 'any of the tags' => [['tag_id' => ['sea', 'sun']], ['Sunny Beach' => ['sea', 'sun'], 'Mountain' => ['sun']]];
        yield 'all the tags' => [['tag_id' => ['sea', 'sun'], 'tag_mode_and' => 'true'], ['Sunny Beach' => ['sea', 'sun']]];
        yield 'tag name' => [['tag_name' => 'Blue sky'], ['Mountain' => ['Blue sky']]];
        yield 'name used in the address' => [['tag_url_name' => 'blue_sky'], ['Mountain' => ['Blue sky']]];
        yield 'unknown tag' => [['tag_name' => 'dog'], []];
        yield 'no tag' => [[], []];
    }

    public function testImagesOfTagsArePaged(): void
    {
        $sun = $this->createTag('sun', [$this->beach, $this->mountain]);

        $names = [];
        foreach ([0, 1, 2] as $page) {
            $result = $this->call(['method' => 'pwg.tags.getImages', 'tag_id' => (int) $sun->getId(), 'per_page' => 1, 'page' => $page])['result'];
            $this->assertSame(2, $result['paging']['total_count']);
            $names[] = array_column($result['images'], 'name');
        }

        $this->assertSame([['Sunny Beach'], ['Mountain'], []], $names);
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('rates')]
    public function testARateIsSavedAsSent(string $rate, string $stat, array $expected): void
    {
        $response = $this->post(['method' => 'pwg.images.rate', 'image_id' => (int) $this->beach->getId(), 'rate' => $rate]);

        $this->assertSame($stat, $response['stat'], json_encode($response));
        $this->getEntityManager()->clear();
        $saved = $this->getEntityManager()->getRepository(Rate::class)->findBy(['image' => $this->beach->getId()]);
        $this->assertSame($expected, array_map(fn (Rate $rate): ?int => $rate->getRate(), $saved));
        if ($stat === 'ok') {
            $this->assertEquals(['score' => $expected[0], 'average' => $expected[0], 'count' => 1], $response['result']);
        }
    }

    /**
     * @return iterable<string, array{string, string, list<int>}>
     */
    public static function rates(): iterable
    {
        yield 'highest rate' => ['5', 'ok', [5]];
        yield 'rate' => ['4', 'ok', [4]];
        yield 'zero' => ['0', 'ok', [0]];
        yield 'rate that does not exist' => ['9', 'fail', []];
        yield 'not a number' => ['abc', 'fail', []];
    }

    #[DataProvider('guestRates')]
    public function testAGuestRatesOnlyWhenAllowed(bool $allowed, string $stat, int $saved): void
    {
        static::getContainer()->get(Conf::class)->addOrUpdateParam('rate_anonymous', $allowed, ConfEnum::BOOLEAN);
        $this->client->getCookieJar()->clear();

        $response = $this->post(['method' => 'pwg.images.rate', 'image_id' => (int) $this->beach->getId(), 'rate' => '4']);

        $this->assertSame($stat, $response['stat'], json_encode($response));
        $this->assertSame($saved, $this->getEntityManager()->getRepository(Rate::class)->count());
    }

    /**
     * @return iterable<string, array{bool, string, int}>
     */
    public static function guestRates(): iterable
    {
        yield 'allowed' => [true, 'ok', 1];
        yield 'not allowed' => [false, 'fail', 0];
    }

    /**
     * @param list<string>|string $value
     * @param list<float>|float   $expected
     */
    #[DataProvider('floats')]
    public function testFloatParametersKeepTheirValue(array|string $value, int $type, array|float $expected): void
    {
        $this->assertNotInstanceOf(Error::class, Server::checkType($value, $type, 'number'));
        $this->assertSame($expected, $value);
    }

    /**
     * @return iterable<string, array{list<string>|string, int, list<float>|float}>
     */
    public static function floats(): iterable
    {
        yield 'float' => ['4.5', Server::WS_TYPE_FLOAT, 4.5];
        yield 'negative' => ['-1.5', Server::WS_TYPE_FLOAT, -1.5];
        yield 'positive' => ['1.5', Server::WS_TYPE_FLOAT | Server::WS_TYPE_POSITIVE, 1.5];
        yield 'list' => [['0', '2.5'], Server::WS_TYPE_FLOAT | Server::WS_TYPE_POSITIVE, [0.0, 2.5]];
    }

    /**
     * @param list<string>|string $value
     */
    #[DataProvider('refusedFloats')]
    public function testInvalidFloatParametersAreRefused(array|string $value): void
    {
        $this->assertInstanceOf(Error::class, Server::checkType($value, Server::WS_TYPE_FLOAT | Server::WS_TYPE_POSITIVE, 'number'));
    }

    /**
     * @return iterable<string, array{list<string>|string}>
     */
    public static function refusedFloats(): iterable
    {
        yield 'negative' => ['-1.5'];
        yield 'not a number' => ['abc'];
        yield 'negative in a list' => [['2.5', '-1.5']];
        yield 'not a number in a list' => [['2.5', 'abc']];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return array<string, mixed>
     */
    private function call(array $parameters): array
    {
        $this->client->request('GET', '/ws', $parameters);
        $this->assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, string|int> $parameters
     *
     * @return array<string, mixed>
     */
    private function post(array $parameters): array
    {
        $_POST = $parameters;

        try {
            $this->client->request('POST', '/ws', $parameters);
        } finally {
            $_POST = [];
        }
        $this->assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }
}
