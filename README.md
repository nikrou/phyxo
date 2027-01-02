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

Set the public address of the gallery in `.env.local`. The password reset and comment emails use it for their links, instead
of the host name sent by the browser. The web installer writes it, change it when the address of the gallery changes. When it is
not set, a webmaster can save the address on the dashboard of the administration instead:

```sh
DEFAULT_URI=https://photos.example.com
```

## Upgrade

Replace the files with the new release (or `git pull` and `composer install`), then run:

```sh
./bin/console phyxo:upgrade
```

The database schema is also upgraded on the first request after the files changed, and from the admin area. An
installation older than Phyxo 5.0 must be upgraded to 5.0 first. See [CHANGELOG.md](CHANGELOG.md) for what changed.

## REST API

The REST API is under `/api`. A request acts as a user: it follows the visibility rules and permissions of that
user. A request without authentication acts as the guest, if the gallery is open to guests. The operations under
`/api/admin` need an administrator.

A script or another application authenticates with a personal token, sent in the `Authorization` header:

```sh
curl -H "Authorization: Bearer phyxo_..." https://example.com/api/me
```

A token belongs to one user. It is shown only once, when it is created, and it can have an expiration date.

- Its scopes limit what it can do, within the permissions of its user: `read` for the requests that only read, `write`
  for the requests that change data, and `admin`, in addition, for the operations under `/api/admin`. A token can only
  read by default. Its scopes cannot be changed after its creation.
- A logged in user creates their tokens with `POST /api/me/tokens` (`{"name": "backup", "scopes": ["read", "admin"]}`),
  lists them with `GET /api/me/tokens` and revokes one with `DELETE /api/me/tokens/{id}`.
- On the server, `./bin/console phyxo:api-token:create <username> --scope=read --scope=admin` creates a token, and the
  commands `phyxo:api-token:list` and `phyxo:api-token:revoke` list and revoke them.

The pages of Phyxo call the API with the session cookie of the browser. A request that sends cookies and changes
data (`POST`, `PUT`, `PATCH`, `DELETE`) must also send the header `X-Requested-With: phyxo`, otherwise the API
answers 403. This protects the session against cross-site requests. Requests with a token are not concerned.

The operations under `/api` are version 1 of the API. New operations, response fields and optional parameters can be
added to it: a client must ignore the fields it does not know. A change that breaks the existing clients goes into a
new version, under `/api/v2`, then `/api/v3`.

The documentation of every operation is in the admin area, at `/admin/api`: it lists the parameters and responses,
and it can send requests with the session of the administrator. The OpenAPI description is at
`/api/docs.jsonopenapi`.

## Extending Phyxo

- [Writing a theme](themes/README.md): `treflez`, the default theme, is the reference.
- [Writing a plugin](plugins/README.md): `LanguageSwitcher` is a small example.

## Documentation

- [Wiki](../../wiki) (work in progress)
- API documentation: `/admin/api` on your installation, see [REST API](#rest-api)

## Contributing

Bug reports, documentation and pull requests are welcome. [CONTRIBUTING.md](CONTRIBUTING.md) explains how to set
up a development environment and run the tests. To report a security issue, see [SECURITY.md](SECURITY.md).

## License

Phyxo is free software released under the [GNU General Public License v2.0](LICENSE).
