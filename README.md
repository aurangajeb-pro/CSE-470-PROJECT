# JhutLedgerBD — CSE470 Group 5

Digital marketplace and business management platform for Bangladesh's textile leftovers (jhut).

## Shared foundation

This repository integrates the team's existing prototype through scoped feature branches and pull requests. The initial foundation contains the Laravel application, authentication and roles, shared material/listing data primitives, and asset/tooling setup. Marketplace workflows and other assessed features will be integrated separately.

## Local setup

Requirements: PHP 8.4, Composer 2, PostgreSQL 17, Node.js 24/npm. Enable bcmath, pdo_pgsql, pgsql, mbstring, DOM and XMLWriter.

1. Copy `.env.example` to `.env` and set local PostgreSQL database credentials for an empty database.
2. Run `composer install`, `php artisan key:generate`, `npm ci`, and `npm run build`.
3. Run `php artisan migrate --seed` to initialize the database and roles.
4. Run `php artisan serve` (or use Laravel Herd) and register a trading account.

Never commit `.env`, secrets, real user data, `vendor`, `node_modules`, or generated builds. Use a separate disposable database for tests.

## Collaboration

Use feature branches and PRs with the SRS feature IDs. The shared foundation is not a separately assessed feature. Credit the existing prototype when integrating functionality and record AI assistance honestly.
