# Calendar Generator

A web application for generating calendars.

## Tech Stack

- **PHP** 8.2+
- **Symfony** 7.4 (LTS)
- **Doctrine DBAL** — database interactions (only DBAL, no ORM)
- **MySQL** 8.4
- **FrankenPHP** — application server
- **Twig** — server-side templating
- **AssetMapper** — frontend asset management
- **Stimulus** & **Symfony UX Turbo** — enhanced interactivity via native JavaScript

## Development

The project uses Docker Compose for local development. All commands (tests, composer, console) should be run inside the PHP container using `docker compose exec php`.

## Reverse proxies and client IPs

The calendar generation rate limit uses Symfony's resolved client IP. Requests are treated as direct connections by default, and only the `X-Forwarded-For` header is trusted when the immediate proxy is listed in `SYMFONY_TRUSTED_PROXIES`.

When deploying behind a reverse proxy, set `SYMFONY_TRUSTED_PROXIES` to the exact proxy IP addresses or CIDR ranges. Configure the proxy to overwrite or safely append `X-Forwarded-For`. Do not trust all proxies or a network range that also contains untrusted clients. For direct deployments, leave the setting empty.

## Public legal pages and data retention

The legal pages read operator and hosting details from environment variables. Set `APP_OPERATOR_NAME`, `APP_OPERATOR_EMAIL`, `APP_HOSTING_PROVIDER_NAME`, and `APP_HOSTING_REGION` in the hosting environment. Set `APP_HOSTING_BACKUP_RETENTION` and `APP_HOSTING_LOG_RETENTION` after confirming the periods for the selected hosting plan. For local development, use `.env.local`; do not put actual values in the tracked `.env` file.

Expired calendar records and files are removed by `php bin/console app:cleanup-expired-calendars --env=prod`. Configure the hosting scheduler to run this command every 15 minutes using the same production environment as the web application. The cleanup command does not run automatically until that schedule is configured.

## Disclaimer

This software is provided "as is", without warranty of any kind. Use it at your own risk. The authors are not responsible for any data loss, system damage, financial loss, or other consequences resulting from the use of this software.
