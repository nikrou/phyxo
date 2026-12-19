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

namespace App\Tests\Update;

use App\DataMapper\UserMapper;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\ExtensionCategory;
use App\Update\ExtensionCatalog;
use App\Update\ExtensionServer;
use App\Update\ServerRevision;
use Override;
use PHPUnit\Framework\TestCase;
use Phyxo\Conf;
use Phyxo\Language\Languages;
use Phyxo\Plugin\Plugins;
use Phyxo\Theme\Themes;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;

class ExtensionCatalogTest extends TestCase
{
    use ProphecyTrait;

    /** @var ObjectProphecy<ExtensionServer> */
    private ObjectProphecy $server;

    /** @var ObjectProphecy<Plugins> */
    private ObjectProphecy $plugins;

    /** @var ObjectProphecy<Themes> */
    private ObjectProphecy $themes;

    /** @var ObjectProphecy<Languages> */
    private ObjectProphecy $languages;

    /** @var ObjectProphecy<Conf> */
    private ObjectProphecy $conf;

    #[Override]
    protected function setUp(): void
    {
        $this->server = $this->prophesize(ExtensionServer::class);
        $this->plugins = $this->prophesize(Plugins::class);
        $this->themes = $this->prophesize(Themes::class);
        $this->languages = $this->prophesize(Languages::class);
        $this->conf = $this->prophesize(Conf::class);
        $this->conf->offsetGet('updates_ignored')->willReturn(['plugins' => ['Ignored'], 'themes' => [], 'languages' => []]);
    }

    public function testUpdatesAreTheNewerRevisionsOfTheInstalledExtensions(): void
    {
        $this->plugins->getFsPlugins()->willReturn([
            'Outdated' => $this->localExtension(10, 'Outdated plugin', '1.0.0'),
            'UpToDate' => $this->localExtension(11, 'Up to date', '2.0.0'),
            'Ignored' => $this->localExtension(12, 'Ignored plugin', '1.0.0'),
            'Unknown' => $this->localExtension(13, 'Not on the site', '1.0.0'),
            'Local' => ['name' => 'Local plugin', 'version' => '1.0.0'],
        ]);
        $this->server->getLastRevisions(ExtensionCategory::PLUGINS, 'fr', [10, 11, 12, 13])->willReturn([
            10 => $this->serverRevision(10, '1.1.0'),
            11 => $this->serverRevision(11, '2.0.0'),
            12 => $this->serverRevision(12, '1.5.0'),
        ]);

        $updates = $this->createCatalog()->getUpdates(ExtensionCategory::PLUGINS);

        $this->assertCount(2, $updates);
        $this->assertSame('Outdated', $updates[0]->id);
        $this->assertSame('Outdated plugin', $updates[0]->name);
        $this->assertSame('1.0.0', $updates[0]->currentVersion);
        $this->assertSame('1.1.0', $updates[0]->revision->revisionName);
        $this->assertFalse($updates[0]->ignored);
        $this->assertSame('Ignored', $updates[1]->id);
        $this->assertTrue($updates[1]->ignored);
    }

    public function testNoRequestWhenNoExtensionComesFromTheSite(): void
    {
        $this->themes->getFsThemes()->willReturn(['local' => ['name' => 'Local', 'version' => '1.0.0']]);
        $this->server->getLastRevisions(Argument::cetera())->shouldNotBeCalled();

        $this->assertSame([], $this->createCatalog()->getUpdates(ExtensionCategory::THEMES));
    }

    public function testNewLanguagesAreLanguagePackagesSortedByName(): void
    {
        $this->languages->getFsLanguages()->willReturn(['fr_FR' => $this->localExtension(1, 'Français', '6.0.0')]);
        $this->server->getLastRevisions(ExtensionCategory::LANGUAGES, 'fr', [], [1])->willReturn([
            5 => $this->serverRevision(5, '6.0.0', 'Español [ES]'),
            6 => $this->serverRevision(6, '6.0.0', 'Deutsch [DE]'),
            7 => $this->serverRevision(7, '6.0.0', 'Not a language'),
        ]);

        $names = array_map(fn (ServerRevision $revision): string => $revision->extensionName, $this->createCatalog()->getNewExtensions(ExtensionCategory::LANGUAGES));

        $this->assertSame(['Deutsch [DE]', 'Español [ES]'], $names);
    }

    public function testIncompatiblePluginsHaveAVersionNotPublishedForThisVersionOfPhyxo(): void
    {
        $this->plugins->getFsPlugins()->willReturn([
            'Compatible' => $this->localExtension(10, 'Compatible', '1.0.0'),
            'Incompatible' => $this->localExtension(11, 'Incompatible', '1.0.0'),
            'Absent' => $this->localExtension(12, 'Absent', '3.0.0'),
            'Auto' => $this->localExtension(13, 'Auto', 'auto'),
        ]);
        $this->server->getAllRevisions(ExtensionCategory::PLUGINS, [10, 11, 12])->willReturn([
            $this->serverRevision(10, '0.9.0'),
            $this->serverRevision(10, '1.0.0'),
            $this->serverRevision(11, '1.1.0'),
        ]);

        $this->assertSame(['Incompatible' => '1.0.0', 'Absent' => '3.0.0'], $this->createCatalog()->getPluginsNotPublishedForThisVersion());
    }

    public function testIgnoreAddsTheExtensionToItsCategory(): void
    {
        $this->createCatalog()->ignore(ExtensionCategory::PLUGINS, 'Other');

        $this->conf->addOrUpdateParam('updates_ignored', ['plugins' => ['Ignored', 'Other'], 'themes' => [], 'languages' => []], ConfEnum::JSON)->shouldHaveBeenCalledOnce();
    }

    public function testIgnoringAnIgnoredExtensionChangesNothing(): void
    {
        $this->createCatalog()->ignore(ExtensionCategory::PLUGINS, 'Ignored');

        $this->conf->addOrUpdateParam(Argument::cetera())->shouldNotHaveBeenCalled();
    }

    public function testResetIgnoredEmptiesOnlyItsCategory(): void
    {
        $this->conf->offsetGet('updates_ignored')->willReturn(null);

        $this->createCatalog()->resetIgnored(ExtensionCategory::THEMES);

        $this->conf->addOrUpdateParam('updates_ignored', ['plugins' => [], 'themes' => [], 'languages' => []], ConfEnum::JSON)->shouldHaveBeenCalledOnce();
    }

    private function createCatalog(): ExtensionCatalog
    {
        $user = $this->prophesize(User::class);
        $user->getLang()->willReturn('fr');
        $userMapper = $this->prophesize(UserMapper::class);
        $userMapper->getUser()->willReturn($user->reveal());

        return new ExtensionCatalog($this->server->reveal(), $this->plugins->reveal(), $this->themes->reveal(), $this->languages->reveal(), $this->conf->reveal(), $userMapper->reveal());
    }

    /**
     * @return array<string, string>
     */
    private function localExtension(int $extensionId, string $name, string $version): array
    {
        return ['name' => $name, 'version' => $version, 'extension' => (string) $extensionId, 'uri' => 'https://ext.example.org/extension_view.php?eid=' . $extensionId];
    }

    private function serverRevision(int $extensionId, string $revisionName, string $name = 'Extension'): ServerRevision
    {
        return new ServerRevision($extensionId, $name, '', $extensionId * 100, $revisionName, '', '2026-12-01 10:00:00', 'Author', 0, '', '');
    }
}
