# Writing a Phyxo theme

A theme changes the public side of the gallery: its Twig templates, its stylesheets and scripts, its translations
and, if it wants, settings the administrator can change. The admin area has its own theme (`admin/theme`), which is
not covered here.

`treflez`, the default theme, is the reference implementation: copy what you need from it.

## Layout of a theme

A theme is a directory of `themes/`. Its name is the theme id (`treflez`, `mytheme`…): lowercase, no spaces.

```
themes/mytheme/
├── config.yaml              # required: makes the directory a theme
├── screenshot.png           # optional: shown in the themes list of the admin area
├── Mytheme.php              # optional: theme class, needed for settings
├── MythemeSettings.php      # optional: settings
├── Form/
│   └── MythemeSettingsType.php
├── template/                # Twig templates of the public pages
├── admin/
│   └── template/            # template of the settings page
├── translations/
├── src/                     # sources of the assets (Sass, JavaScript…), built into build/
└── build/                   # built assets and their manifest.json
```

## config.yaml

Only directories with a readable `config.yaml` are listed in the admin area (*Themes*).

```yaml
name: My theme
version: 1.0.0
author: Jane Doe
author_uri: https://example.org/
uri: https://ext.phyxo.net/extension_view.php?eid=NNN
description: A short description shown in the themes list.
parent: treflez        # optional, see "Templates"
admin_uri: true        # optional: adds a link to the settings page of the theme
```

## Templates

When a page of the public side is displayed, Phyxo looks for its template in `template/` of the current theme, then
in `template/` of its `parent` theme if it has one. A child theme of `treflez` only has to contain the templates it
changes.

The names of the templates of the main pages are set in [`config/packages/phyxo.yaml`](../config/packages/phyxo.yaml)
(`album: thumbnails` means the album page is rendered with `thumbnails.html.twig`). The other templates are included
by those ones: look at `treflez/template` for the complete list, starting with `__layout.html.twig`.

For a theme with settings, the global Twig variable `theme_config` holds them (see "Settings").

While the gallery is locked (admin maintenance page), visitors who are not administrators get the template
`gallery_locked` (HTTP 503); for the administrators, the request attribute `_gallery_locked` is set, so that
`__layout.html.twig` can remind them (`app.request.attributes.get('_gallery_locked')`).

### Dropdowns of links in the menu

The template `menubar_dropdown` lays out a dropdown of links of the menubar: the links of `$conf['links']`, and the
dropdowns added by plugins (`LanguageSwitcher` adds one). It is included with `block`: `block.title` is the title to
translate, and `block.data.links` the links, each with a `name`, a `url` and sometimes a `title` and `new_window`
(boolean). A theme without `treflez` as parent must have this template.

### Zones for plugins

A zone is a place of a template where plugins add content (a map, a button…). The Twig function `template_zone()`
takes the name of the zone and a context for the plugins, and returns the contents the active plugins added. Each
content has a `title` (can be empty) and an `html`. The theme lays them out in its own markup and outputs the HTML
with `raw`:

```twig
{% for content in template_zone('picture_info', {image: current.image, album: album}) %}
  <div class="imageInfo">
    <dt>{{content.title}}</dt>
    <dd>{{content.html|raw}}</dd>
  </div>
{% endfor %}
```

Plugins rely on the zones of `treflez`, so a theme should offer them with the same names and context:

| Zone | Template | Context |
| --- | --- | --- |
| `picture_info` | the informations of a photo (`_picture_info_sidebar`, `_picture_info_cards`, `_picture_info_tabs`) | `image` (`App\Entity\Image`), `album` (`App\Entity\Album` or `null`) |
| `thumbnails_before` | above the albums and photos of a list (`thumbnails`) | `album` (`App\Entity\Album`, `null` outside an album), `items` (ids of all the photos of the list) |
| `thumbnails_after` | below them | same as `thumbnails_before` |

## Assets

Assets are built into `build/`, with a `manifest.json` giving the public path of each file, for example with
webpack and [webpack-assets-manifest](https://github.com/webdeveric/webpack-assets-manifest) (see
`treflez/webpack.config.js`). Paths in the manifest are relative to the root of the gallery: `themes/mytheme/…`.

When the theme is activated, `build/` is linked (or copied when links are not possible) to `public/themes/mytheme`.
The directory `public/themes/` only holds the active themes and their parents.
In templates, get the URL of an asset from the manifest with `phyxo_asset()`:

```twig
<link rel="stylesheet" href="{{ phyxo_asset('theme.css', 'mytheme/manifest.json') }}">
<script src="{{ phyxo_asset('theme.js', 'mytheme/manifest.json') }}"></script>
```

A file of the theme that is not built (an image, for instance) goes into the directory `public/` of the theme. The
route `theme_asset` serves it: `{{ path('theme_asset', {id: 'mytheme', path: 'public/img/logo.png'}) }}`. The files
outside `public/` and the PHP files are not served.

## Translations

Translations are PHP files in `translations/`, one per domain and locale:

- `messages+intl-icu.<locale>.php` for the public pages;
- `admin+intl-icu.<locale>.php` for the settings page.

```php
<?php
$lang['Full width layout'] = 'Pleine largeur';
```

The keys are the English texts used in the templates (`{{ 'Full width layout'|trans }}`). They complete or replace
the translations of Phyxo for the current theme.

## Settings

Plugins have settings too, in the same way (see [`plugins/README.md`](../plugins/README.md)). A theme with settings
needs three classes. The namespace is `Themes\<theme id>` and the theme class is named after
the theme id with an uppercase first letter: `Themes\mytheme\Mytheme`.

### The settings class

It extends `Phyxo\Extension\AbstractExtensionSettings`. Each setting is a public typed property with its default value;
[Validator constraints](https://symfony.com/doc/current/reference/constraints.html) give the allowed values.

```php
namespace Themes\mytheme;

use Phyxo\Extension\AbstractExtensionSettings;
use Symfony\Component\Validator\Constraints as Assert;

class MythemeSettings extends AbstractExtensionSettings
{
    public bool $fluid_width = false;

    #[Assert\Choice(choices: ['cards', 'tabs'])]
    public string $picture_info = 'cards';

    #[Assert\Range(min: 1000, max: 50000)]
    public int $slideshow_interval = 3500;
}
```

Phyxo stores the settings as JSON in the configuration parameter `theme_<theme id>` and completes them with the
default values: a new setting needs nothing more than a new property. A stored value that no longer respects the
constraints is replaced by its default value.

When stored settings must be changed (a setting renamed, a value converted), increase `VERSION` and convert them in
`migrate()`, which receives the stored values and their version:

```php
public const int VERSION = 2;

public static function migrate(array $values, int $fromVersion): array
{
    if ($fromVersion < 2 && isset($values['interval'])) {
        $values['slideshow_interval'] = $values['interval'];
        unset($values['interval']);
    }

    return $values;
}
```

### The form

A [Symfony form type](https://symfony.com/doc/current/forms.html) whose `data_class` is the settings class. It gets
CSRF protection and validation for free.

```php
namespace Themes\mytheme\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Themes\mytheme\MythemeSettings;

class MythemeSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fluid_width', CheckboxType::class, ['label' => 'Full width layout', 'required' => false])
            ->add('picture_info', ChoiceType::class, [
                'label' => 'Picture info display position',
                'choices' => ['Card grid below the image' => 'cards', 'Tabs below the image' => 'tabs'],
            ])
            ->add('slideshow_interval', IntegerType::class, ['label' => 'Autoplay interval']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MythemeSettings::class, 'translation_domain' => 'admin']);
    }
}
```

Put form types in a subdirectory (`Form/`): the PHP files at the root of the theme are registered as services.

### The theme class

It extends `Phyxo\Extension\AbstractTheme` and names the two classes above:

```php
namespace Themes\mytheme;

use Phyxo\Extension\AbstractTheme;
use Themes\mytheme\Form\MythemeSettingsType;

class Mytheme extends AbstractTheme
{
    public function getSettingsClass(): string
    {
        return MythemeSettings::class;
    }

    public function getSettingsFormType(): string
    {
        return MythemeSettingsType::class;
    }
}
```

The theme class is a service: its constructor can ask for other services, which are injected automatically.
Clear the cache (`./bin/console cache:clear`) after adding a theme class, so that the container knows it.

### The settings page

With `admin_uri: true` in `config.yaml`, the themes list links to `/admin/theme/<theme id>`. By default, this page
displays the whole form. To lay it out yourself (tabs, groups…), return the path of your template, relative to the
theme directory, from `getAdminTemplate()`:

```php
public function getAdminTemplate(): string
{
    return 'admin/template/settings.html.twig';
}
```

The template extends the layout of the admin area, which uses Bootstrap 5, and receives the form in `form` (`U_PAGE`
is the URL of the themes list). Apply the form theme of the admin area, `_form_theme.html.twig`: the default form
theme is the one of the public themes.

```twig
{% trans_default_domain 'admin' %}
{% extends "__layout.html.twig" %}
{% form_theme form '_form_theme.html.twig' %}

{% block content %}
  {{ form_start(form) }}
    <h3>{{ 'Picture page display'|trans }}</h3>
    {{ form_row(form.picture_info) }}
    {{ form_row(form.slideshow_interval) }}
    <button class="btn btn-submit" type="submit">{{ 'Save Settings'|trans }}</button>
  {{ form_end(form) }}
{% endblock %}
```

### Using the settings in templates

`theme_config` is the settings object of the current theme:

```twig
<div class="container{% if theme_config.fluid_width %}-fluid{% endif %}">
```

## Activation, deactivation, deletion

These actions are done from the themes list of the admin area.

- **Activation** records the theme in the database, so that it can be chosen as the default theme or by users.
  It is refused when the `parent` theme is missing. `build/` is then linked to `public/themes/<theme id>`
  (see "Assets").
- **Deactivation** removes the theme from the database, and `public/themes/<theme id>` unless the theme is the parent
  of an active theme. The last active theme cannot be deactivated. The users who chose the theme get the default theme.
- **Deletion** is only possible for an inactive theme that no other theme uses as `parent`. It removes the theme
  directory and the settings of the theme.

The settings of a theme are kept when it is deactivated, and used again if it is activated later.

## Licence

Phyxo is distributed under the GPL version 2 only. A theme shipped with Phyxo must use code under a compatible
licence: code under the Apache 2.0 licence, for instance, cannot be included.
