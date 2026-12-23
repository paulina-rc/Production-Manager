# Production Manager

Web system for recording and reviewing agro-industrial production at an educational institution, replacing paper records.

## Status

**Version 2 is in development and cannot be used to record productions yet.** It is a full rewrite, built branch by branch and merged into `main` through pull requests. Version 1 is kept under the `v1.0.0` tag.

What exists today:

- Project documentation: scope, requirements, permissions, data model and technical decisions.
- Formatting, linting and testing tools for the frontend and the backend.
- Automated checks on every pull request to `main`.

The features, roles and architecture below describe the planned system. See the [roadmap](docs/ruta-y-riesgos.md) for the build order and the [changelog](CHANGELOG.md) for what has changed.

## Planned features

- **Sign-in:** email and password, with a limit on failed attempts.
- **Accounts:** create, activate and deactivate accounts, and issue temporary passwords that expire after 72 hours.
- **Catalogs:** products with their usual unit, units of measure, and class sections by school year.
- **Productions:** record, list, filter, view and edit, each with a unique code that never changes.
- **Voiding:** productions are voided with a reason, never deleted.
- **Change history:** who made each change, with which role, when, and the old and new values.
- **Search:** by product, code, section, person responsible or date.
- **Reports:** by week, month, semester, year or custom dates, without adding up different units.
- **Export:** Excel and PDF files with the same totals shown on screen.
- **Month closing:** once a month is closed, only Admin can change its records, and must give a reason.
- **Home page:** summary, calendar and latest records.

## Roles

| Action                                          | Admin | Professor                | Administration |
| ----------------------------------------------- | ----- | ------------------------ | -------------- |
| View productions                                | All   | All                      | All            |
| Record productions                              | Yes   | Yes                      | Yes            |
| Edit and void productions                       | All   | Only those they recorded | All            |
| Close a month                                   | Yes   | No                       | No             |
| Change records in a closed month, with a reason | Yes   | No                       | No             |
| View and export reports                         | Yes   | No                       | Yes            |
| Manage products, units, sections and accounts   | Yes   | No                       | No             |

The API will check permissions on every request and deny by default. The interface only hides what a person cannot use. Details in [permissions by role](docs/permisos.md).

## Architecture and tech stack

Each choice links to the decision record that explains it.

| Part         | Choice                                     | Why                                                                                                                                |
| ------------ | ------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------- |
| Frontend     | HTML, CSS and JavaScript, built with Vite  | Only compiled files are uploaded, so the server does not need Node ([0002](docs/decisiones/0002-vite-varias-paginas.md))           |
| API          | PHP 8.2 or later, no framework             | Rules and permissions live in one place and can be tested without a screen ([0001](docs/decisiones/0001-api-php-sin-framework.md)) |
| Database     | MySQL or MariaDB, with numbered migrations | One command sets up a new installation or updates an existing one ([0006](docs/decisiones/0006-migraciones.md))                    |
| PHP packages | Composer, for development only             | The server has no third-party PHP libraries to keep updated ([0003](docs/decisiones/0003-composer-solo-desarrollo.md))             |
| Export       | Excel in the browser, PDF through printing | Files come from the same data shown on screen, so totals match ([0005](docs/decisiones/0005-excel-y-pdf.md))                       |

## Getting started

There is no working application to run yet. These steps install the development tools and run the checks.

Requirements: Node (version in [`.nvmrc`](.nvmrc)), PHP 8.2 or later, and Composer.

From the project root:

```bash
npm ci
npm run format:check
npm run lint
npm run build
```

From `backend/`:

```bash
composer install
composer cs:check
composer test
```

## Project structure

```text
.github/       Pull request checks, issue forms and pull request template
.vscode/       Shared editor settings
backend/       Base for the PHP API: class loading, code style and tests
docs/          Scope, requirements, permissions, data model and roadmap
  decisiones/  Technical decision records
index.html     Placeholder for the sign-in page
```

## Documentation

Start with the [documentation index](docs/README.md). The documents in `docs/`, the changelog and the guides below are written in Spanish.

## Contributing and security

- [Contributing guide](CONTRIBUTING.md): branches, commits and pull requests.
- [Security policy](SECURITY.md): how to report a vulnerability privately.

## Author

**Paulina Rojas**: [github.com/paulina-rc](https://github.com/paulina-rc)

## License

MIT. See [LICENSE](LICENSE).
