# Security policy

## Reporting a vulnerability

Please report vulnerabilities privately through GitHub's private vulnerability reporting: https://github.com/vivace-project/demo/security/advisories/new

Do not open public issues or pull requests for security problems.

We acknowledge reports as soon as possible, agree on a disclosure date with the reporter and publish fixes together with an advisory.

The demo is a showcase with public users and passwords, not an application to run in production. If the vulnerability lies in a Vivace package the demo uses, report it in that package's repository: [vivace-project/core](https://github.com/vivace-project/core/security/advisories/new) for the core packages (admin-bundle, admin-orm-bundle, block-bundle, exporter, form-extensions, twig-extensions), or the repository of adminlte-theme-bundle, admin-lock-bundle, feature-flag-bundle or html-min. If you are unsure, report it here; we move it if necessary.

## Supported versions

The demo has no releases. Only `main` is supported; it follows the newest releases of the Vivace packages.
