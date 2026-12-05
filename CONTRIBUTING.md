# Contributing

Thank you for helping to improve Vivace.

## Where to contribute

The demo is developed in this repository; its issues and pull requests belong here. A problem of a Vivace package
belongs in the package's repository: the core packages (`admin-bundle`, `admin-orm-bundle`, `block-bundle`, `exporter`,
`form-extensions`, `twig-extensions`) are developed in [vivace-project/core](https://github.com/vivace-project/core),
the other packages in their own repositories. How decisions are made is described in the
[governance of the Vivace project](https://github.com/vivace-project/core/blob/main/GOVERNANCE.md).

## Branches and versions

The demo is an application without releases: `main` is the only branch, and it follows the newest releases of the
Vivace packages.

## Pull requests

Keep a pull request focused on one change and include tests. Every feature the README describes works and is covered
by a test, so a change to a feature updates `README.md` and the tests in the same pull request. Before you push, load
the demo data and run the tests, the static analysis, the coding standard check and the lints:

```bash
composer install
php bin/console app:demo:reset -n
vendor/bin/phpunit
vendor/bin/phpstan analyse
php-cs-fixer fix --dry-run --diff
php bin/console lint:container
php bin/console lint:twig templates
php bin/console lint:yaml config translations
```

php-cs-fixer is not a Composer dependency of the demo; install it globally or use its PHAR. CI runs these checks on
every pull request.

Commit messages follow the Symfony convention without a component prefix, because the demo is a single application: a
capitalized, imperative sentence without a trailing period, for example `Show the overdue invoices on the dashboard`.
After a blank line, the body explains why, in plain text wrapped at 72 characters, without Markdown headings. The pull
request title is the subject of the commit.

## File headers

New PHP files start with:

```php
/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */
```

php-cs-fixer adds and checks it.

## Security

Report vulnerabilities privately, see [.github/SECURITY.md](.github/SECURITY.md).
