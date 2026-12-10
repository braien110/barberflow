# Repository Guidelines

## Project Structure

BarberFlow is a server-rendered PHP application for barbershops. Root PHP files handle public entry points. `pages/` holds dashboards and public booking routes. Put business logic in `backend/`, templates in `views/`, assets in `assets/`, CLI utilities in `scripts/`, schema and migrations in `docs/`, and automated checks in `tests/`.

## Local Development

Use PHP 8.2+ with `mysqli`, `mysqlnd`, and `mbstring`, plus MySQL or XAMPP MariaDB. Enable Apache rewrites and `.htaccess`, then serve at `/barbearia/`. Import `docs/database.sql` into a fresh database, configure `DB_HOST`, `DB_USER`, `DB_PASSWORD`, and `DB_NAME`, then run `/opt/lampp/bin/php scripts/migrar.php` from the repository root.

## Coding Style

Use four spaces in PHP and JavaScript. Use strict PHP types, typed signatures, and Portuguese `snake_case` function names. Write user-facing copy in Brazilian Portuguese. Reuse parameterized SQL helpers and escape dynamic HTML with `h()`.

## REST API Conventions

Apply this contract to new endpoints. Route `/barbearia/api/v1/` before the public slug rules in `.htaccess`. Keep handlers focused on HTTP and reuse business rules in `backend/`. Reserve new versions for breaking changes.

- Use plural Portuguese resource names such as `/api/v1/agendamentos/{id}`. Use `GET` for reads, `POST` for creation, `PUT` for full replacement, `PATCH` for partial updates, and `DELETE` when deletion is supported.
- Use `application/json` with `snake_case` fields and RFC 3339 timestamps in UTC. Return collections as `{"data": [], "meta": {"page": 1, "per_page": 20}}` with stable ordering and bounded page sizes.
- Return `200` for successful responses with data, `201` with `Location` for creation, and `204` without a body. Use `400` for malformed JSON, `401` for missing or invalid authentication, `403` for insufficient permissions, `404` for unavailable resources, `409` for booking conflicts, and `422` for invalid fields. Use `application/problem+json` with `type`, `title`, and `status`. [HTTP semantics](https://www.rfc-editor.org/rfc/rfc9110) · [Problem Details](https://www.rfc-editor.org/rfc/rfc9457)
- Derive `empresa_id` from the authenticated context and scope every tenant query to it. Check roles and resource access, and require CSRF protection for writes authenticated by cookies. Document each endpoint in OpenAPI and cover errors and cross-tenant access in HTTP tests.

## Testing

- `python3 -B -m unittest discover -s tests -v` checks syntax, routes, and assets. Name test methods `test_*`.
- `python3 -B tests/integration.py` runs HTTP tests with XAMPP PHP and a temporary local MariaDB database.

## Commits and Pull Requests

Use concise Portuguese commit subjects. Follow the existing `feat:` pattern for features. In PRs, summarize changes and checks, note migration steps, link issues, and attach screenshots for visible changes.
