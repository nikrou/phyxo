# ![logo](/public/imgs/favicon-96.png) Phyxo

Simply share your images.

![alt tag](https://www.phyxo.net/demo-home.png 'Phyxo screenshot')

## Requirements

This project use severals librairies that need at least PHP 8.4.0

[![Phyxo](https://github.com/nikrou/phyxo/actions/workflows/phyxo.yml/badge.svg)](https://github.com/nikrou/phyxo/actions/workflows/phyxo.yml)
![PHPSTan level](https://img.shields.io/badge/PHPStan-level%207-brightgreen.svg?style=flat)
![PHP 8](./tools/php-8-ready.svg)

This project uses a database and support all database engines managed by [DBAL](https://www.doctrine-project.org/projects/doctrine-dbal/en/latest/reference/platforms.html#platforms) like Mysql, PostgreSQL and SQLite engines.

## Installation

### From web browser

[Download](https://download.phyxo.net/?C=M;O=A) the latest stable version and unarchive it.
Transfer the content to your web space with any FTP client.
Open your website (https://example.com/phyxo/public/index.php or your domain name) and install database and first user through web interface.

You can found more informations on [Installation from source page](../../wiki/Installation-from-source#finish-installation-in-your-favorite-browser)

### From source

Clone this repository:

```sh
git clone git@github.com:nikrou/phyxo.git
```

Download the [`composer.phar`](https://getcomposer.org/composer.phar) executable or use the installer.

```sh
curl -sS https://getcomposer.org/installer | php
mv composer.phar composer
```

Update dependencies via composer:

```sh
composer install
```

Install Phyxo through web interface.

For both methods you can make installation process from command line:

```sh
./bin/console phyxo:install
```

And create first user:

```sh
./bin/console phyxo:user:create
```

## Contributing

If you'd like to contribute, please read the [CONTRIBUTING.md file](CONTRIBUTING.md). You can submit
a pull request, or feel free to use any other way you'd prefer.

## Running tests

### Unit and functional tests

Unit and functional tests are run with [PHPUnit](https://phpunit.de/). They build their own database from the entities:

```sh
composer phpunit
```

You can also get a coverage report by running:

```sh
composer phpunit -- --coverage-html=coverage
```

### Behat

Phyxo is also tested with a BDD framework, [Behat](https://behat.org), against a running server
(`base_url` in `behat.dist.php`, `http://localhost:1080/` by default).

`tools/behat.sh` runs the suite on a test database (MySQL, PostgreSQL or SQLite): it drops all the tables of that
database, creates the schema with the migrations, then runs Behat; the data is inserted by the Behat contexts before
each scenario. Extra arguments are given to Behat:

```sh
tools/behat.sh sqlite
tools/behat.sh mysql
tools/behat.sh pgsql features/album.feature
```

The databases are read in `.env.test.local` (ignored by git):

| Variable           | Database                                                                                 |
| ------------------ | ---------------------------------------------------------------------------------------- |
| `BEHAT_MYSQL_URL`  | MySQL; `DATABASE_URL` when it is not defined and `DATABASE_URL` is a MySQL one           |
| `BEHAT_PGSQL_URL`  | PostgreSQL; `DATABASE_URL` when it is not defined and `DATABASE_URL` is a PostgreSQL one |
| `BEHAT_SQLITE_URL` | SQLite; `db/phyxo_test.db` by default                                                    |
| `DATABASE_PREFIX`  | prefix of the tables; `phyxo_` by default                                                |

For instance:

```sh
BEHAT_MYSQL_URL="mysql://phyxo:phyxo@localhost/phyxo_test?serverVersion=11.8.9-MariaDB"
BEHAT_PGSQL_URL="pgsql://phyxo:phyxo@localhost/phyxo_test?serverVersion=17"
```

The databases must exist. As all their tables are dropped, their names (or the name of the SQLite file) must
contain `test`: otherwise `tools/behat.sh` stops without touching them.

`composer behat` runs the suite on the database of `DATABASE_URL`, as it is.

### Before pushing

All these checks must pass, PHPStan and PHPUnit with each supported PHP version (8.4, 8.5 and 8.6):

```sh
composer php-cs-fixer -- --dry-run --diff
composer rector -- --dry-run
./bin/console lint:twig themes/treflez/template/ admin/theme/template/
php8.4 bin/phpstan analyse    # then php8.5, php8.6
php8.4 bin/phpunit            # then php8.5, php8.6
tools/behat.sh sqlite         # then mysql, pgsql
```

`make checks` runs them all, in that order, and stops at the first failure; `make lint`, `make phpstan`,
`make unit-tests` and `make behat` (or `make behat-sqlite`, `behat-mysql`, `behat-pgsql`, with
`FEATURE=features/web/xxx.feature` to run one feature) run a part of them. A git `pre-push` hook
(`.git/hooks/pre-push`, executable) can run `make checks` to stop a push when a check fails.

### Continuous integration

[GitHub Actions](https://github.com/nikrou/phyxo/actions/workflows/phyxo.yml) installs Phyxo, then runs PHPStan,
PHPUnit and Behat with each supported PHP version (8.4, 8.5 and 8.6) and each database: MySQL, PostgreSQL and SQLite
(`sqlite:///%kernel.project_dir%/db/phyxo.db`). The jobs with PHP 8.6 and the jobs with SQLite are allowed to fail;
the others must pass.

To run the tests on SQLite as the CI does, without touching another database:

```sh
DATABASE_URL="sqlite:///$(pwd)/db/phyxo_test.db" php8.4 bin/phpunit
tools/behat.sh sqlite
```

## Static code analysis

Analysis is made using [PHPStan](https://github.com/phpstan/phpstan) :

```sh
composer phpstan
```

The analysis is made with level 7 but the idea is to increase that level and fix more and more possible issues.

## Demo

You can find, discover and play with a [demo](https://demo.phyxo.net/)

## Documentation

Documentation is available on the [wiki](../../wiki). Work in progress...

## Todo

- Add more tests
- See [TODO file](TODO.md).
