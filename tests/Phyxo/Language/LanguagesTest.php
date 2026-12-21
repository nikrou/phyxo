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

namespace App\Tests\Phyxo\Language;

use App\DataMapper\UserMapper;
use App\Entity\Language;
use App\Entity\User;
use App\Entity\UserInfos;
use App\Repository\LanguageRepository;
use App\Repository\UserInfosRepository;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Language\LanguageActionException;
use Phyxo\Language\Languages;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use ReflectionProperty;
use Symfony\Component\Filesystem\Filesystem;

class LanguagesTest extends TestCase
{
    use ProphecyTrait;
    final public const string LANGUAGES_PATH = __DIR__ . '/../../fixtures/translations/';

    private string $workspace;

    /** @var ObjectProphecy<LanguageRepository> */
    private ObjectProphecy $languageRepository;

    /** @var ObjectProphecy<UserInfosRepository> */
    private ObjectProphecy $userInfosRepository;

    private User $guest;

    #[Override]
    protected function setUp(): void
    {
        $this->workspace = __DIR__ . '/../../tmp/translations/' . bin2hex(random_bytes(8));
        new Filesystem()->mirror(self::LANGUAGES_PATH, $this->workspace);
        file_put_contents($this->workspace . '/admin+intl-icu.gg_GG.php', '<?php return [];');

        $this->languageRepository = $this->prophesize(LanguageRepository::class);
        $this->userInfosRepository = $this->prophesize(UserInfosRepository::class);
        $this->guest = new User();
        $this->guest->setUserInfos(new UserInfos()->setLanguage('en_GB'));
        new ReflectionProperty(User::class, 'id')->setValue($this->guest, 2);
    }

    #[Override]
    protected function tearDown(): void
    {
        new Filesystem()->remove(dirname($this->workspace));
    }

    public function testFsLanguages(): void
    {
        $languages = new Languages($this->languageRepository->reveal());
        $languages->setRootPath(self::LANGUAGES_PATH);

        $this->assertEquals($this->getLocalLanguages(), $languages->getFsLanguages());
    }

    public function testActivatingALanguageRecordsIt(): void
    {
        $languages = $this->createLanguages(['en_GB']);

        $languages->performAction('activate', 'gg_GG');

        $this->languageRepository->addLanguage(Argument::that(
            static fn (Language $language): bool => $language->getId() === 'gg_GG' && $language->getName() === 'GG Language [GG]' && $language->getVersion() === '3.0.0'
        ))->shouldHaveBeenCalledOnce();
        $this->assertArrayHasKey('gg_GG', $languages->getDbLanguages());
    }

    public function testActivatingAnActiveLanguageDoesNothing(): void
    {
        $this->createLanguages(['en_GB', 'gg_GG'])->performAction('activate', 'gg_GG');

        $this->languageRepository->addLanguage(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testAnUnknownLanguageCannotBeActivated(): void
    {
        $this->expectException(LanguageActionException::class);
        $this->expectExceptionMessageIsOrContains('The language zz_ZZ does not exist.');

        $this->createLanguages(['en_GB'])->performAction('activate', 'zz_ZZ');
    }

    public function testDeactivatingALanguageGivesItsUsersTheDefaultLanguage(): void
    {
        $languages = $this->createLanguages(['en_GB', 'gg_GG']);

        $languages->performAction('deactivate', 'gg_GG');

        $this->languageRepository->deleteById('gg_GG')->shouldHaveBeenCalledOnce();
        $this->userInfosRepository->updateLanguageForLanguages('en_GB', ['gg_GG'])->shouldHaveBeenCalledOnce();
        $this->assertArrayNotHasKey('gg_GG', $languages->getDbLanguages());
    }

    public function testTheDefaultLanguageCannotBeDeactivated(): void
    {
        $languages = $this->createLanguages(['en_GB', 'gg_GG']);

        try {
            $languages->performAction('deactivate', 'en_GB');
            $this->fail('The default language must not be deactivated.');
        } catch (LanguageActionException $exception) {
            $this->assertSame('Impossible to deactivate this language, first set another language as default.', $exception->getMessage());
        }

        $this->languageRepository->deleteById(Argument::any())->shouldNotHaveBeenCalled();
    }

    public function testTheLastLanguageCannotBeDeactivated(): void
    {
        $this->guest->getUserInfos()->setLanguage('gg_GG');

        $this->expectException(LanguageActionException::class);
        $this->expectExceptionMessageIsOrContains('Impossible to deactivate this language, you need at least one language.');

        $this->createLanguages(['en_GB'])->performAction('deactivate', 'en_GB');
    }

    public function testDeletingALanguageRemovesItsFilesOnly(): void
    {
        $languages = $this->createLanguages(['en_GB']);

        $languages->performAction('delete', 'gg_GG');

        $this->assertFileDoesNotExist($this->workspace . '/messages+intl-icu.gg_GG.php');
        $this->assertFileDoesNotExist($this->workspace . '/admin+intl-icu.gg_GG.php');
        $this->assertFileExists($this->workspace . '/messages+intl-icu.aa_AA.php');
        $this->assertArrayNotHasKey('gg_GG', $languages->getFsLanguages());
    }

    public function testDeletingAnActiveLanguageDeactivatesItFirst(): void
    {
        $this->createLanguages(['en_GB', 'gg_GG'])->performAction('delete', 'gg_GG');

        $this->languageRepository->deleteById('gg_GG')->shouldHaveBeenCalledOnce();
        $this->assertFileDoesNotExist($this->workspace . '/messages+intl-icu.gg_GG.php');
    }

    public function testTheDefaultLanguageIsNotDeleted(): void
    {
        try {
            $this->createLanguages(['en_GB', 'gg_GG'])->performAction('delete', 'en_GB');
            $this->fail('The default language must not be deleted.');
        } catch (LanguageActionException) {
        }

        $this->assertFileExists($this->workspace . '/messages+intl-icu.en_GB.php');
    }

    public function testSettingTheDefaultLanguageChangesTheLanguageOfTheGuest(): void
    {
        $languages = $this->createLanguages(['en_GB', 'gg_GG']);

        $languages->performAction('set_default', 'gg_GG');

        $this->userInfosRepository->updateFieldForUsers('language', 'gg_GG', [2])->shouldHaveBeenCalledOnce();
        $this->assertSame('gg_GG', $languages->getDefaultLanguage());
    }

    public function testAnInactiveLanguageCannotBeTheDefaultLanguage(): void
    {
        $this->expectException(LanguageActionException::class);
        $this->expectExceptionMessageIsOrContains('The language gg_GG must be activated first.');

        $this->createLanguages(['en_GB'])->performAction('set_default', 'gg_GG');
    }

    public function testUpdatingALanguageRecordsTheVersionOfItsFiles(): void
    {
        $languages = $this->createLanguages(['en_GB', 'gg_GG']);

        $languages->recordVersionOfFiles('gg_GG');

        $this->languageRepository->updateVersion('gg_GG', '3.0.0')->shouldHaveBeenCalledOnce();
        $this->assertSame('3.0.0', $languages->getDbLanguages()['gg_GG']->getVersion());
    }

    public function testUpdatingAnInactiveLanguageRecordsNothing(): void
    {
        $this->createLanguages(['en_GB'])->recordVersionOfFiles('gg_GG');

        $this->languageRepository->updateVersion(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    /**
     * @param list<string> $activeIds
     */
    private function createLanguages(array $activeIds): Languages
    {
        $this->languageRepository->findAll()->willReturn(array_map(
            static fn (string $id): Language => new Language()->setId($id)->setName($id)->setVersion('1.0.0'),
            $activeIds
        ));

        $userMapper = $this->prophesize(UserMapper::class);
        $guest = $this->guest;
        // the prophecy calls the callback bound to itself: the guest is captured, not read from $this
        $userMapper->getDefaultLanguage()->will(static fn (): string => $guest->getUserInfos()->getLanguage());
        $userMapper->getDefaultUser()->willReturn($this->guest);

        return new Languages($this->languageRepository->reveal(), $userMapper->reveal(), $this->userInfosRepository->reveal(), $this->workspace);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function getLocalLanguages(): array
    {
        return [
            'aa_AA' => [
                'name' => 'AA Language [AA]',
                'code' => 'aa_AA',
                'version' => '1.0.0',
                'uri' => 'http://ext.phyxo.net/extension_view.php?eid=16',
                'author' => 'Nicolas',
                'author uri' => 'http://www.phyxo.net/',
                'extension' => '16',
            ],
            'gg_GG' => [
                'name' => 'GG Language [GG]',
                'code' => 'gg_GG',
                'version' => '3.0.0',
                'uri' => 'http://ext.phyxo.net/extension_view.php?eid=61',
                'author' => 'Jean',
                'extension' => '61',
            ],
            'ss_SS' => [
                'name' => 'SS Language [SS]',
                'code' => 'ss_SS',
                'version' => '1.2.0',
                'uri' => 'http://ext.phyxo.net/extension_view.php?eid=33',
                'author' => 'Jean',
                'extension' => '33',
            ],
            'tt_TT' => [
                'name' => 'TT Language [TT]',
                'code' => 'tt_TT',
                'version' => '0.3.0',
                'uri' => 'http://ext.phyxo.net/extension_view.php?eid=99',
                'author' => 'Arthur',
                'author uri' => 'http://www.phyxo.net/',
                'extension' => '99',
            ],
            'en_GB' => [
                'name' => 'English [GB]',
                'code' => 'en_GB',
                'version' => '1.9.0',
                'uri' => 'http://ext.phyxo.net/extension_view.php?eid=61',
                'author' => 'Nicolas Roudaire',
                'author uri' => 'https://www.phyxo.net',
                'extension' => '61',
            ],
        ];
    }
}
