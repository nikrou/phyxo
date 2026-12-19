# ![logo](/public/imgs/favicon-96.png) Phyxo

Simply share your images.

[![Phyxo](https://github.com/nikrou/phyxo/actions/workflows/phyxo.yml/badge.svg)](https://github.com/nikrou/phyxo/actions/workflows/phyxo.yml)
![PHP >= 8.4](https://img.shields.io/badge/PHP-%E2%89%A5%208.4-777bb4.svg?style=flat)
![PHPStan level](https://img.shields.io/badge/PHPStan-level%207-brightgreen.svg?style=flat)
![License GPL-2.0](https://img.shields.io/badge/license-GPL--2.0-blue.svg?style=flat)

Phyxo is a self-hosted photo gallery: upload your pictures, organize them in albums and tags, and choose who sees
what. It is built on [Symfony](https://symfony.com) and [Doctrine](https://www.doctrine-project.org).

![Phyxo screenshot](https://www.phyxo.net/demo-home.png)

Try it on the [demo](https://demo.phyxo.net/).

## Features

- Albums and sub-albums, tags, calendar views by date taken or date posted, search
- Private albums and privacy levels, with permissions by user and by group
- Thumbnails and resized images generated on demand, in several sizes
- Comments, ratings, favorites and RSS feeds
- Batch manager to edit many pictures at once
- Themes and plugins, with settings editable in the admin area
- A REST API (`/api`)
- English and French translations

## Requirements

- PHP 8.4 or later, with the GD, Imagick or Gmagick extension
- A database supported by [Doctrine DBAL](https://www.doctrine-project.org/projects/doctrine-dbal/en/latest/reference/platforms.html#platforms):
  MySQL/MariaDB, PostgreSQL or SQLite
- A web server whose document root is the `public/` directory

## Installation

### From a release archive

1. [Download](https://download.phyxo.net/?C=M;O=A) the latest stable version and unpack it.
2. Copy its content to your web space.
3. Open your site in a browser (`https://example.com/` or `https://example.com/phyxo/public/index.php`): the installer
   creates the database schema and the first user.

More details on the [wiki](../../wiki/Installation-from-source#finish-installation-in-your-favorite-browser).

### From source

You need [Composer](https://getcomposer.org) and, to build the assets of the themes, [Node.js](https://nodejs.org)
with npm.

```sh
git clone https://github.com/nikrou/phyxo.git
cd phyxo
composer install
make build-admin-assets build-public-assets
```

Then install from the browser as above, or from the command line:

```sh
./bin/console phyxo:install       # database schema and configuration (writes .env.local)
./bin/console phyxo:user:create   # first user
```

## Upgrade

Replace the files with the new release (or `git pull` and `composer install`), then run:

```sh
./bin/console phyxo:upgrade
```

The database schema is also upgraded on the first request after the files changed, and from the admin area. An
installation older than Phyxo 5.0 must be upgraded to 5.0 first. See [CHANGELOG.md](CHANGELOG.md) for what changed.

## Extending Phyxo

- [Writing a theme](themes/README.md): `treflez`, the default theme, is the reference.
- [Writing a plugin](plugins/README.md): `LanguageSwitcher` is a small example.

## Documentation

- [Wiki](../../wiki) (work in progress)
- API documentation: `/api/docs` on your installation

## Contributing

Bug reports, documentation and pull requests are welcome. [CONTRIBUTING.md](CONTRIBUTING.md) explains how to set
up a development environment and run the tests. To report a security issue, see [SECURITY.md](SECURITY.md).

## License

Phyxo is free software released under the [GNU General Public License v2.0](LICENSE).
