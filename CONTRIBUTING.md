# Contributing

Phyxo is an open source project. If you'd like to contribute, you can send a pull request, or feel free to use any
other way you'd prefer. There are many ways to contribute:

- Report bugs
- Add documentation
- Translate (see [`translations/README.md`](translations/README.md))
- Fix bugs and add features

## Development environment

Install Phyxo [from source](README.md#from-source). The front-end assets are built per theme, in `admin/theme/`
(admin area) and `themes/treflez/` (default public theme):

```sh
make build-admin-assets build-public-assets   # or, in a theme directory: npm ci && npm run start
```

## Database schema

The schema is managed by [Doctrine Migrations](https://www.doctrine-project.org/projects/migrations.html)
(`src/Migrations`). A schema change is a new migration that must work on MySQL, PostgreSQL and SQLite, and the
entities must be updated in the same change. Table names depend on `DATABASE_PREFIX`: never hard-code `phyxo_`.

## Running tests

### Unit and functional tests

Unit and functional tests are run with [PHPUnit](https://phpunit.de/). They build their own database from the
entities:

```sh
composer phpunit
composer phpunit-fast       # without the tests of the database migrations, the slowest ones
make unit-tests-coverage    # with a coverage report (needs Xdebug)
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

## Before pushing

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
`FEATURE=features/web/xxx.feature` to run one feature) run a part of them.

When all the checks pass on a commit (no uncommitted change), `make checks` marks it as checked. The `pre-push`
hook `tools/pre-push` refuses to push a commit that is not marked, without running the checks again:

```sh
ln -s ../../tools/pre-push .git/hooks/pre-push
make checks
git push
```

Do not run `make checks` from the hook itself: git connects to the remote before running the hook, the remote
closes the connection while the checks run, and the push then fails with exit code 141 (SIGPIPE).

[PHPStan](https://phpstan.org) runs at level 7 (`phpstan.neon`); the goal is to raise that level, so new code should
pass a higher one. `reportUnmatchedIgnoredErrors` is on: remove the entries of `phpstan-baseline.neon` you fix.

## Continuous integration

[GitHub Actions](https://github.com/nikrou/phyxo/actions/workflows/phyxo.yml) installs Phyxo, then runs PHPStan,
PHPUnit and Behat with each supported PHP version (8.4, 8.5 and 8.6) and each database: MySQL, PostgreSQL and SQLite
(`sqlite:///%kernel.project_dir%/db/phyxo.db`). The jobs with PHP 8.6 and the jobs with SQLite are allowed to fail;
the others must pass.

To run the tests on SQLite as the CI does, without touching another database:

```sh
DATABASE_URL="sqlite:///$(pwd)/db/phyxo_test.db" php8.4 bin/phpunit
tools/behat.sh sqlite
```
