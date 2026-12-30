# Production Manager

Web system for recording and reviewing agro-industrial production at an educational institution, replacing paper records.

## Status

**Version 2.0.0 can record, view and edit productions.** It runs on a local computer: it has not been published on a server yet, and the features listed as planned are still missing.

Version 2 is a full rewrite. Version 1 is kept under the `v1.0.0` tag. See the [roadmap](docs/ruta-y-riesgos.md) for the build order and the [changelog](CHANGELOG.md) for what has changed.

## Features

### Available in 2.0.0

- **Sign-in:** email and password, with a limit on failed attempts and sessions that expire after 30 minutes without use.
- **Accounts:** create, edit, activate and deactivate accounts, and issue temporary passwords that expire after 72 hours. Each person can change their own password.
- **Catalogs:** products with their usual unit, units of measure, and class sections by school year. They are deactivated, never deleted.
- **Productions:** each one has a unique code that never changes.
  - Record a production, or start from one of the last four.
  - List them by page and filter by date, product, section, status and person.
  - View all the details of one and edit it, if the role allows it.

Every production recorded or edited is already saved in a change history: who did it, with which role, when, and the old and new values. **There is no screen to view that history yet.**

### Planned

- **Voiding:** void a production with a reason, without deleting it.
- **Change history:** a screen to view the changes already being saved.
- **Search:** by product, code, section, person responsible or date.
- **Reports:** by week, month, semester, year or custom dates, without adding up different units.
- **Export:** Excel and PDF files with the same totals shown on screen.
- **Month closing:** once a month is closed, only Admin can change its records, and must give a reason.
- **Home page:** summary, calendar and latest records.
- **Demo mode:** a public demonstration with fictional data.

## Roles

| Action                                                      | Admin | Professor                | Administration |
| ----------------------------------------------------------- | ----- | ------------------------ | -------------- |
| View productions                                            | All   | All                      | All            |
| Record productions                                          | Yes   | Yes                      | Yes            |
| Edit productions                                            | All   | Only those they recorded | All            |
| Manage products, units, sections and accounts               | Yes   | No                       | No             |
| Void productions _(planned)_                                | All   | Only those they recorded | All            |
| Close a month _(planned)_                                   | Yes   | No                       | No             |
| Change records in a closed month, with a reason _(planned)_ | Yes   | No                       | No             |
| View and export reports _(planned)_                         | Yes   | No                       | Yes            |

The API checks permissions on every request and denies by default. The interface only hides what a person cannot use. Details in [permissions by role](docs/permisos.md).

## Architecture and tech stack

Each choice links to the decision record that explains it.

| Part               | Choice                                     | Why                                                                                                                                |
| ------------------ | ------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------- |
| Frontend           | HTML, CSS and JavaScript, built with Vite  | Only compiled files are uploaded, so the server does not need Node ([0002](docs/decisiones/0002-vite-varias-paginas.md))           |
| API                | PHP 8.2 or later, no framework             | Rules and permissions live in one place and can be tested without a screen ([0001](docs/decisiones/0001-api-php-sin-framework.md)) |
| Database           | MySQL or MariaDB, with numbered migrations | One command sets up a new installation or updates an existing one ([0006](docs/decisiones/0006-migraciones.md))                    |
| PHP packages       | Composer, for development only             | The server has no third-party PHP libraries to keep updated ([0003](docs/decisiones/0003-composer-solo-desarrollo.md))             |
| Export _(planned)_ | Excel in the browser, PDF through printing | Files will come from the same data shown on screen, so totals match ([0005](docs/decisiones/0005-excel-y-pdf.md))                  |

## Getting started

These steps run the system on a development computer. The [local setup guide](docs/api/setup-local.md), in Spanish, explains each one and the most common errors.

Requirements: Node (version in [`.nvmrc`](.nvmrc)), PHP 8.2 or later with `pdo_mysql` and `mbstring`, and MySQL or MariaDB. Composer is only needed for the [checks](#checks-and-tests).

Run every command from the project root.

1. Install the frontend dependencies:

   ```bash
   npm ci
   ```

2. Create an empty database:

   ```sql
   CREATE DATABASE production_manager CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Copy the configuration template:

   ```bash
   cp backend/config.example.php backend/config.php
   ```

   In `backend/config.php`, fill in the database `name`, `user` and `password`, and set `cookie_secure` to `false`, because there is no HTTPS locally. On a server it must stay `true`. Git ignores this file; never commit it.

4. Create the tables:

   ```bash
   php backend/migrate.php
   ```

5. Create the first administrator:

   ```bash
   php backend/create-admin.php --email=person@example.com --name="Example Person"
   ```

   It shows a temporary password only once. The system asks to change it at the first sign-in.

6. Start the API and leave it running:

   ```bash
   npm run dev:api
   ```

7. In a second terminal, start the frontend and open the address it shows, usually `http://localhost:5173`:

   ```bash
   npm run dev
   ```

## Checks and tests

From the project root:

```bash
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

The PHPUnit tests cover the API:

- **Unit tests:** data validation, sessions, routing, error responses and which roles can use each route. They do not need a database.
- **Integration tests:** migrations, sign-in, accounts, catalogs and productions against a real database, including requests that arrive at the same time.

Integration tests need their own empty database, with a name ending in `_test`, set through `TEST_DB_*` environment variables. **They delete tables, so never use the working database.** Without `TEST_DB_NAME` they are skipped. See the [setup guide](docs/api/setup-local.md#9-verificación-de-código).

The frontend has no automated tests yet, only the format, lint and build checks. Every pull request to `main` runs all of these checks, with the integration tests against MariaDB.

## Project structure

```text
.github/       Pull request checks, issue forms and pull request template
.vscode/       Shared editor settings
app/           Pages used after signing in
backend/       PHP API
  migrations/  Numbered SQL files that create the tables and the initial units
  public/      Entry point, the only backend folder the web should reach
  src/         Rules, permissions and database access, by topic
  tests/       Unit and integration tests
docs/          Scope, requirements, permissions, data model and roadmap
  api/         API routes and local setup
  decisiones/  Technical decision records
public/        Files copied as they are, such as the icon
src/           Frontend code
  api/         Requests to the API
  components/  Forms, lists and dialogs shared by the pages
  core/        Routes, access, menus, dates and other shared helpers
  css/         Styles
  pages/       One script per page
index.html     Sign-in page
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
