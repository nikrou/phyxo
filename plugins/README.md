# Writing a Phyxo plugin

A plugin adds features to Phyxo: it reacts to events of the application, adds console commands, and can have
settings the administrator changes in the admin area. `LanguageSwitcher`, shipped with Phyxo, is a small example.

## Layout of a plugin

A plugin is a directory of `plugins/`. Its name is the plugin id (`LanguageSwitcher`, `MyPlugin`…) and the PHP
namespace of its classes is `Plugins\<plugin id>`.

```
plugins/MyPlugin/
├── config.yaml              # required: makes the directory a plugin
├── MyPlugin.php             # optional: plugin class (events, install, settings)
├── MyPluginSettings.php     # optional: settings
├── Form/
│   └── MyPluginSettingsType.php
├── Command/                 # optional: console commands
│   └── ExportCommand.php
├── Controller/              # optional: pages of the plugin
│   └── MapController.php
├── Service/                 # optional: services of the plugin, injected in its classes
│   └── MarkerFinder.php
├── Migrations/              # optional: tables of the plugin
│   └── Version20261222000000.php
├── public/                  # files served to browsers (scripts, stylesheets, images)
├── templates/               # Twig templates of the plugin, the Twig namespace @MyPlugin
└── translations/
```

Every part is optional but `config.yaml`: a plugin can be made only of a console command.

## config.yaml

```yaml
name: My plugin
version: 1.0.0
author: Jane Doe
author_uri: https://example.org/
uri: https://ext.phyxo.net/extension_view.php?eid=NNN
description: A short description shown in the plugins list.
```

## States of a plugin

The plugins list of the admin area (*Plugins*) shows each plugin in one of these states:

- **not installed**: its files are there. *Activate* installs it, then activates it.
- **active**: its listeners and commands are used.
- **inactive**: installed but not used; its data and settings are kept. *Uninstall* removes them.
- **missing**: installed, but its files are gone: uninstall it.

*Delete* uninstalls the plugin if needed, then removes its directory.

## The plugin class

The class `Plugins\<plugin id>\<plugin id>` extends `Phyxo\Extension\AbstractPlugin`. It is a service of the
container: its constructor can ask for other services, which are injected automatically (call the parent
constructor with the `AssetsManager` and the `ThemeLoader` it receives).

```php
namespace Plugins\MyPlugin;

use App\Events\BlockEvent;
use Override;
use Phyxo\Extension\AbstractPlugin;

class MyPlugin extends AbstractPlugin
{
    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            BlockEvent::class => 'addBlock',
        ];
    }

    public function addBlock(BlockEvent $event): void
    {
        // ...
    }
}
```

The container is built from the files: clear the cache (`./bin/console cache:clear`) after adding a plugin by
hand.

### Events

`getSubscribedEvents()` returns the events the plugin listens to, in any form Symfony accepts (`'method'`,
`['method', priority]`, a list of them, or `['method' => 'onEvent', 'priority' => 10]`). The listeners are called
only while the plugin is active. The events of Phyxo are in `src/Events`; the events of Symfony (`KernelEvents`…)
can be used too.

A listener can add stylesheets and scripts to the page (`addPluginCss()`, `addPluginScript()`). These files must
be in the directory `public/` of the plugin: `$this->addPluginCss('MyPlugin', 'public/css/map.css')`. The files outside
`public/` and the PHP files are not served.

The templates of the plugin are in the Twig namespace of the plugin: `@MyPlugin/map.html.twig` is
`plugins/MyPlugin/templates/map.html.twig`.

### Data about albums

A plugin that stores data about albums deletes the data of the deleted albums by listening to `AlbumsDeletedEvent`.
`getAlbumIds()` returns the ids of the deleted albums, sub-albums included. The event is not received while the plugin
is inactive.

### A link in the menu

A plugin adds a link to the block "Menu" of the menubar by listening to `MenuLinksEvent`:

```php
public function addMenuLink(MenuLinksEvent $event): void
{
    $event->addLink('my_plugin_map', 'World map', $this->urlGenerator->generate('plugin_my_plugin_map'));
}
```

The links of Phyxo keep their place: a link with the id of one of them (`tags`, `search`, `comments`, `about`,
`rss`) is ignored.

### A dropdown in the menu

A plugin adds a dropdown of links to the menubar by listening to `BlockEvent`, as `LanguageSwitcher` does. The theme
lays it out (template `menubar_dropdown`), and the administrator can move or hide it (*Menu Management*):

```php
public function addPlacesMenu(BlockEvent $event): void
{
    $event->addDropdown('mbMyPluginPlaces', 'Places', [
        ['name' => 'Lakes', 'url' => $this->urlGenerator->generate('plugin_my_plugin_map', ['place' => 'lakes'])],
        ['name' => 'Mountains', 'url' => $this->urlGenerator->generate('plugin_my_plugin_map', ['place' => 'mountains'])],
    ], self::getPluginId());
}
```

The first argument is the id of the block, unique in the menubar. The title is translated by the theme; the names of
the links are displayed as they are. A link can also have a `title` (its tooltip) and `new_window` (`true` opens it
in a new window). A dropdown without link is not displayed.

For anything else than links, register a block with its own template: `$event->getMenu()->registerBlock()`. That template
is named without namespace, so add its directory first: `$this->getThemeLoader()->addPath(__DIR__ . '/templates')`.

### Zones of the templates

A plugin adds content to a page through the zones of the theme (the list is in
[`themes/README.md`](../themes/README.md), "Zones for plugins"). Each zone dispatches a `TemplateZoneEvent` under the
name `TemplateZoneEvent::eventName('<zone>')`: the plugin listens to the zones it needs, reads the context, and adds a
content with a title and some HTML. The theme outputs the HTML as is: escape what comes from users, for example by
rendering a Twig template. The zones of `treflez` have constants in `TemplateZoneEvent`; name a zone that only another
theme has with a string.

```php
use App\Events\TemplateZoneEvent;
use Twig\Environment;

class MyPlugin extends AbstractPlugin
{
    public function __construct(AssetsManager $assetsManager, ThemeLoader $themeLoader, private readonly Environment $twig)
    {
        parent::__construct($assetsManager, $themeLoader);
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            TemplateZoneEvent::eventName(TemplateZoneEvent::PICTURE_INFO) => 'addPictureInfo',
        ];
    }

    public function addPictureInfo(TemplateZoneEvent $event): void
    {
        $image = $event->getContext()['image'];
        $event->addContent($this->twig->render('@MyPlugin/picture_info.html.twig', ['image' => $image]), 'My plugin');
    }
}
```

### Installation, update, uninstallation

Override these methods when the plugin needs to prepare something (a directory, a table…) or to remove it:

```php
#[Override]
public function install(): void
{
    // called once, before the first activation
}

#[Override]
public function update(string $previousVersion, string $newVersion): void
{
    // called after the files of the plugin were replaced by a new version, with the code of the new version
}

#[Override]
public function uninstall(): void
{
    // remove what install() created; the settings of the plugin are removed by Phyxo
}
```

An exception thrown by `install()` stops the installation; its message is displayed in the admin area.

`update()` is called when the `version` of `config.yaml` is higher than the recorded version: on the first request after
the files were replaced, or when the plugin is activated if it was inactive. An exception thrown by `update()` or by a
migration deactivates the plugin and is logged. Activating the plugin again retries the update.

After replacing the files of a plugin by hand, clear the cache (`./bin/console cache:clear`).

### Tables of the plugin

A plugin creates its tables with Doctrine migrations: classes of `Plugins\<plugin id>\Migrations`, in `Migrations/`,
extending `App\Doctrine\Migrations\AbstractPhyxoMigration`. `$this->table('my_plugin_places')` adds the table prefix of
the installation: use it for the names of the tables, and for the names of their indexes. The migrations must work on
MySQL, PostgreSQL and SQLite: build the SQL with `$this->platform`, as the migrations of `src/Migrations` do.

- The migrations not applied yet are applied when the plugin is installed (before `install()`), activated, or updated
  (before `update()`). During the development of an active plugin, deactivate the plugin and activate it again to apply
  a new migration without changing the version.
- `down()` is required: it is called when the plugin is uninstalled (after `uninstall()`), and removes the tables with
  their data.
- Never change a migration already released: add a new one.

Read and write these tables with the DBAL connection (`Doctrine\DBAL\Connection`), in a class of `Service/`. The
argument `string $prefix` of a constructor receives the table prefix. The entities of a plugin are not supported.

## Console commands

A command is a class of `Plugins\<plugin id>\Command`, a Symfony command like any other:

```php
namespace Plugins\MyPlugin\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'my-plugin:export', description: 'Exports something')]
class ExportCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return Command::SUCCESS;
    }
}
```

While the plugin is not active, its commands are hidden from `./bin/console list` and cannot be run.

## Pages

A controller is a class of `Plugins\<plugin id>\Controller`, with `#[Route]` attributes like the controllers of
Phyxo. Its actions can ask for services as arguments.

```php
namespace Plugins\MyPlugin\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MapController extends AbstractController
{
    #[Route('/my-plugin/map', name: 'plugin_my_plugin_map')]
    public function map(): Response
    {
        return $this->render('@MyPlugin/map.html.twig');
    }

    #[Route('/admin/my-plugin/places', name: 'plugin_my_plugin_admin_places')]
    public function places(): Response
    {
        // ...
    }
}
```

- Start the name of a route with `plugin_<plugin id>_` and its path with a prefix of the plugin, so that it does
  not replace a route of Phyxo or of another plugin.
- A path that starts with `/admin` is only for administrators, as the pages of the admin area.
- While the plugin is not active, its pages answer 404.
- Clear the cache after adding or changing a route by hand (`./bin/console cache:clear`).

### A tab on the pages of a photo

The pages of a photo in the admin area (properties, center of interest, orientation) have tabs. A plugin adds its
tab by listening to `AdminTabsEvent::eventName(AdminPhotoTabs::TABS)`; the context of the event has the `image_id`
and the `album_id` (`null` when the photo is not edited from an album). Its page shows the same tabs with
`AdminPhotoTabs::create()`:

```php
public function addPhotoTab(AdminTabsEvent $event): void
{
    $context = $event->getContext();
    $url = $this->urlGenerator->generate('plugin_my_plugin_photo', ['image_id' => $context['image_id'], 'album_id' => $context['album_id']]);
    $event->getTabSheet()->add('my_plugin', 'Location', $url, 'fa-map');
}
```

```php
#[Route('/admin/my-plugin/photo/{image_id}/{album_id}', name: 'plugin_my_plugin_photo', defaults: ['album_id' => null])]
public function photo(int $image_id, ?int $album_id, AdminPhotoTabs $adminPhotoTabs): Response
{
    return $this->render('@MyPlugin/photo.html.twig', [
        'tabsheet' => $adminPhotoTabs->create($image_id, $album_id, 'my_plugin'),
    ]);
}
```

The template extends `__layout.html.twig` of the admin area, which shows the `tabsheet`.

### A tab on the pages of an album

The pages of an album in the admin area (properties, photo ranks, permissions, notification) work the same way: listen
to `AdminTabsEvent::eventName(AdminAlbumTabs::TABS)`, whose context has the `album_id` and the `parent_id` (the album
whose list of sub-albums led to the page, or `null`), and show the tabs with `AdminAlbumTabs::create()`:

```php
$adminAlbumTabs->create($album_id, $parent_id, 'my_plugin');
```

## Settings

Settings work as for themes (see [`themes/README.md`](../themes/README.md), "Settings"): a settings class extending
`Phyxo\Extension\AbstractExtensionSettings`, a Symfony form type, and the plugin class naming them:

```php
#[Override]
public function getSettingsClass(): string
{
    return MyPluginSettings::class;
}

#[Override]
public function getSettingsFormType(): string
{
    return Form\MyPluginSettingsType::class;
}
```

Phyxo stores them as JSON in the configuration parameter `plugin_<plugin id>`. Once the plugin is installed, the
plugins list links to its settings page, `/admin/plugin/<plugin id>`, which displays the whole form; return your own
template from `getAdminTemplate()` to lay it out (path relative to the plugin directory, see the themes guide). To
read the settings, ask for the `App\Services\ExtensionSettingsManager` service:

```php
$settings = $extensionSettingsManager->load(ExtensionType::PLUGIN, self::getPluginId());
```

## Translations

Translations are PHP files in `translations/`, as for themes (`messages+intl-icu.<locale>.php` for the public pages,
`admin+intl-icu.<locale>.php` for the admin area). They are loaded only while the plugin is active, and complete or
replace the translations of Phyxo; the current theme can in turn replace those of the plugins.

## Licence

Phyxo is distributed under the GPL version 2 only. A plugin shipped with Phyxo must use code under a compatible
licence.
