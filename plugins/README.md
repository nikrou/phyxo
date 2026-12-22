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
├── public/                  # files served to browsers (scripts, stylesheets, images)
├── templates/               # Twig templates of the plugin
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

A listener can add stylesheets and scripts to the page (`addPluginCss()`, `addPluginScript()`) and templates
(`$this->getThemeLoader()->addPath(__DIR__ . '/templates')`).

The stylesheets and scripts must be in the directory `public/` of the plugin:
`$this->addPluginCss('MyPlugin', 'public/css/map.css')`. The files outside `public/` and the PHP files are not served.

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
    // called when the files of the plugin have been replaced by a new version
}

#[Override]
public function uninstall(): void
{
    // remove what install() created; the settings of the plugin are removed by Phyxo
}
```

An exception thrown by `install()` stops the installation; its message is displayed in the admin area.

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
