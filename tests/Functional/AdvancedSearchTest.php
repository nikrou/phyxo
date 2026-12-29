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
use App\Entity\Language;
use App\Entity\Search;
use App\Entity\Tag;
use App\Entity\Theme;
use DateTime;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdvancedSearchTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $john = $this->createUser('john');
        $john->getUserInfos()->setTheme('treflez');
        $john->getUserInfos()->setLanguage('en_GB');

        $holidays = $this->createAlbum('Holidays');
        $this->createImage('Last of February', [$holidays])->setDateAvailable(new DateTime('2023-02-28 18:00:00'));
        $march = $this->createImage('First of March', [$holidays]);
        $march->setDateAvailable(new DateTime('2023-03-01 10:00:00'));
        $march->setAuthor('Alice');
        $this->createTag('Sea', [$march]);
        $this->getEntityManager()->flush();
        $this->client->loginUser($john);
    }

    /**
     * @param array<string, string> $dates
     */
    #[TestWith([['start_year' => '2023', 'end_year' => '2023'], 2])]
    #[TestWith([['end_year' => '2023', 'end_month' => '2'], 1])]
    #[TestWith([['end_year' => '2023', 'end_month' => '2', 'end_day' => '31'], 1])]
    #[TestWith([['start_year' => '2023', 'start_month' => '3'], 1])]
    #[TestWith([['start_year' => '2023', 'start_month' => '2', 'start_day' => '28', 'end_year' => '2023', 'end_month' => '2', 'end_day' => '28'], 1])]
    public function testSearchByDate(array $dates, int $photos): void
    {
        $this->submitSearch(['date_type' => 'date_available', ...$dates]);

        $this->assertResponseIsSuccessful();
        $this->assertCount($photos, $this->client->getCrawler()->filter('img[data-photo-id]'));
    }

    public function testAYearThatIsNotANumberIsNotACriterion(): void
    {
        $this->client->request('GET', '/search');
        $this->client->submit($this->client->getCrawler()->filter('form:has([name="date_type"])')->form(), ['end_year' => 'abc']);

        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $this->getEntityManager()->getRepository(Search::class)->count());
    }

    /**
     * @param array<string, string> $dates
     */
    #[TestWith([['start_year' => '2023', 'end_year' => '2023', 'end_month' => '2'], 'posted between Sunday 01 Jan 2023 (included) and Tuesday 28 Feb 2023 (included)'])]
    #[TestWith([['start_year' => '2023'], 'posted after Sunday 01 Jan 2023 (included)'])]
    #[TestWith([['end_year' => '2023'], 'posted before Sunday 31 Dec 2023 (included)'])]
    public function testTheRulesPageShowsTheDates(array $dates, string $expected): void
    {
        $this->submitSearch(['date_type' => 'date_available', ...$dates]);
        $this->client->request('GET', str_replace('/search/', '/search_rules/', $this->client->getRequest()->getPathInfo()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', $expected);
    }

    public function testAnEmptySearchShowsAnError(): void
    {
        $crawler = $this->client->request('GET', '/search');
        $this->assertSelectorNotExists('.alert-danger');

        $this->client->submit($crawler->filter('form:has([name="date_type"])')->form());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-danger', 'Empty query. No criteria has been entered.');
    }

    public function testTheTodayButtonsFillTheirDate(): void
    {
        $buttons = $this->client->request('GET', '/search')->filter('button.date_today');

        $this->assertCount(2, $buttons);
        foreach (['start', 'end'] as $i => $prefix) {
            $this->assertMatchesRegularExpression(
                sprintf("/^document\\.getElementById\\('%1\$s_day'\\)\\.value=\\d{1,2};document\\.getElementById\\('%1\$s_month'\\)\\.value=\\d{1,2};document\\.getElementById\\('%1\$s_year'\\)\\.value=\\d{4};return false;$/", $prefix),
                (string) $buttons->eq($i)->attr('onclick')
            );
        }
    }

    public function testTheRulesPageShowsTheWordsTheAuthorsAndTheTags(): void
    {
        $tag = $this->getEntityManager()->getRepository(Tag::class)->findOneBy(['name' => 'Sea']);
        $this->submitSearch(['search_allwords' => 'march first', 'authors' => ['Alice'], 'tags' => [(string) $tag?->getId()]]);
        $this->client->request('GET', str_replace('/search/', '/search_rules/', $this->client->getRequest()->getPathInfo()));

        $this->assertResponseIsSuccessful();
        $this->assertAnySelectorTextSame('li', 'searched words : march, first');
        $this->assertAnySelectorTextSame('li', 'author(s) : Alice');
        $this->assertAnySelectorTextSame('li li', 'Sea');
    }

    public function testTheRulesPageShowsTheWordsOfAQuickSearch(): void
    {
        $this->client->request('GET', '/qsearch', ['q' => 'march']);
        $this->client->followRedirect();
        $this->client->request('GET', str_replace('/search/', '/search_rules/', $this->client->getRequest()->getPathInfo()));

        $this->assertResponseIsSuccessful();
        $this->assertAnySelectorTextSame('li', 'march');
    }

    public function testTheRulesPageShowsOnlyTheAlbumsAndTheTagsTheVisitorCanSee(): void
    {
        $family = $this->createAlbum('Family', null, Album::STATUS_PRIVATE);
        $birthday = $this->createAlbum('Birthday', $family, Album::STATUS_PRIVATE);
        $travels = $this->createAlbum('Travels');
        $this->createImage('Rome', [$travels]);
        $secret = $this->createTag('Secret', [$this->createImage('Hidden', [$family])]);
        $shared = $this->createTag('Shared', [$this->createImage('Cake', [$birthday])]);

        $mary = $this->createUser('mary');
        $mary->getUserInfos()->setTheme('treflez');
        $mary->getUserInfos()->setLanguage('en_GB');
        $birthday->addUserAccess($mary);

        $search = new Search();
        $search->setLastSeen(new DateTime());
        $search->setRules(base64_encode(serialize(['mode' => 'AND', 'fields' => [
            'cat' => ['words' => [(string) $family->getId(), (string) $birthday->getId(), (string) $travels->getId()], 'sub_inc' => false],
            'tags' => ['words' => [(string) $secret->getId(), (string) $shared->getId()], 'mode' => 'AND'],
        ]])));
        $this->getEntityManager()->persist($search);
        $this->getEntityManager()->flush();
        $searchId = $search->getId();

        $this->assertSame(['Travels'], $this->getRulesPageItems($searchId));

        $this->client->loginUser($mary);
        $this->assertSame(['Shared', 'Birthday', 'Travels'], $this->getRulesPageItems($searchId));
    }

    public function testTheRulesPageShowsTheSubAlbumsOnce(): void
    {
        $travels = $this->createAlbum('Travels');
        $this->createImage('Rome', [$travels]);
        $italy = $this->createAlbum('Italy', $travels);
        $this->createImage('Florence', [$italy]);
        $this->submitSearch(['cat' => [(string) $travels->getId(), (string) $italy->getId()], 'subcats-included' => '1']);

        $this->assertSame(['Travels', 'Italy'], $this->getRulesPageItems((int) basename($this->client->getRequest()->getPathInfo())));
    }

    /**
     * @return list<string>
     */
    private function getRulesPageItems(int $searchId): array
    {
        $crawler = $this->client->request('GET', '/search_rules/' . $searchId);
        $this->assertResponseIsSuccessful();

        return array_values($crawler->filter('ul li ul li')->each(static fn (Crawler $item): string => trim($item->text())));
    }

    /**
     * @param array<string, string|list<string>> $values
     */
    private function submitSearch(array $values): void
    {
        $this->client->request('GET', '/search');
        $this->client->submit($this->client->getCrawler()->filter('form:has([name="date_type"])')->form(), $values);
        $this->assertResponseRedirects();
        $this->client->followRedirect();
    }
}
