# Translating Phyxo

Phyxo ships with British English (`en_GB`, the reference language) and French (`fr_FR`). This guide explains how
to translate it into another language, or how to complete an existing translation.

## The files

A language is a set of PHP files in this directory, one per domain, named `<domain>+intl-icu.<locale>.php`:

| File                             | Texts of                                                  |
| -------------------------------- | --------------------------------------------------------- |
| `messages+intl-icu.<locale>.php` | the public pages of the gallery and the emails it sends   |
| `admin+intl-icu.<locale>.php`    | the administration area                                   |
| `install+intl-icu.<locale>.php`  | the installer                                             |

The locale is a language code and a country code, `xx_XX`: `de_DE`, `pt_BR`, `es_ES`… Any other form is refused
when the language is installed from an archive.

The public theme can have its own texts, in `themes/<theme>/translations/` (`messages+intl-icu.<locale>.php` and
`admin+intl-icu.<locale>.php` for its settings page): translate them too, for the default theme
`themes/treflez/translations/`. A plugin has its texts in `plugins/<plugin>/translations/`, with the same two files.

## Starting a new language

Copy the English files and translate the values:

```sh
cd translations
for domain in messages admin install; do cp "$domain+intl-icu.en_GB.php" "$domain+intl-icu.de_DE.php"; done
```

The comment at the top of `messages+intl-icu.<locale>.php` describes the language; Phyxo reads it to list the
languages in the administration area. Change it, and keep the GPL header above it:

```php
/*
Language Name: Deutsch [DE]
Version: 6.0.0
Author: Your name
Author URI: https://your.site
 */
```

`Language Name` is shown to the users, `Version` is compared to the version of the
[extensions site](https://ext.phyxo.net) to offer updates. `Language URI` (the page of the language on the
[extensions site](https://ext.phyxo.net)) is left out of the languages shipped with Phyxo.

## Translating

Each file returns an array: the key on the left is the text used by the code, the translation is on the right.

```php
return [
    'Home' => 'Startseite',
    'first photo added on {date}' => 'erstes Foto am {date} hinzugefügt',
    'number_of_photos' => '{count, plural, =0 {keine Fotos} one {ein Foto} other {# Fotos}}',
];
```

- **Never change a key**, only the value. Most keys are the English text; some are identifiers
  (`number_of_photos`): read their English value to know what to translate.
- **Keep the placeholders** between braces as they are (`{date}`, `{username}`, `{count}`…): Phyxo replaces them.
  You may move them in the sentence.
- **Plurals** use the [ICU MessageFormat](https://unicode-org.github.io/icu/userguide/format_parse/messages/):
  `{count, plural, one {…} other {…}}`, where `#` is the number. Use the plural categories of your language
  (`zero`, `one`, `two`, `few`, `many`, `other`, see the
  [CLDR plural rules](https://www.unicode.org/cldr/charts/latest/supplemental/language_plural_rules.html)); `=0`
  matches exactly zero. `other` is required.
- **A literal brace or apostrophe** next to a brace must be quoted in ICU: write `'{'`, and `''` for an apostrophe
  that touches a placeholder.
- **`%d` and `%s`** in some texts of the administration area are replaced by the scripts of the page: keep them, in
  the same order.
- **HTML tags** in a value (`<strong>`, `<a href="…">`) must be kept.
- **PHP quotes**: in a value between single quotes, write an apostrophe `\'` (`'Système d\'exploitation'`), or put
  the value between double quotes.
- Files are encoded in UTF-8.

## Checking a translation

From the root of Phyxo:

```sh
php -l translations/messages+intl-icu.de_DE.php                     # PHP syntax
./bin/console lint:translations --locale=de_DE                      # ICU syntax of every message
./bin/console debug:translation de_DE --domain=admin --only-missing  # texts not yet translated
```

`debug:translation` compares the texts used by the templates and the code to your files. To find the keys of the
English files that your files lack, compare them with the English ones.

Then see the result in the gallery:

1. Clear the cache: `./bin/console cache:clear`.
2. In the administration area, **Configuration › Languages**: activate the language (you can also make it the
   default one).
3. Choose the language in your profile, or with the `LanguageSwitcher` plugin when it is active.

A missing translation is displayed in English.

## Sharing your translation

- To include it in Phyxo, send a pull request with the files on
  [GitHub](https://github.com/nikrou/phyxo) (see [`CONTRIBUTING.md`](../CONTRIBUTING.md)).
- To publish it as a language package on the [extensions site](https://ext.phyxo.net), put the files of the
  language (at least `messages+intl-icu.<locale>.php`) in a ZIP archive, in the same directory of the archive; add
  `Language URI` to the header once the extension page exists, and raise `Version` at each release so that the
  galleries are offered the update.
