Projekt aplikacji gromadzącej pomiary dowolnych kategorii. Realizowany w ramach przedmiotu Aplikacje Internetowe.

## Demo data

The `app:demo-data` command adds sample categories with measurements to a user's account,
useful for testing the charts:

```bash
php bin/console app:demo-data
```

Before running it, register an account in the application and run the migrations
(`php bin/console doctrine:migrations:migrate`).

The category names are created in Polish, as the application UI is in Polish:

| Category | Measurements | Goal |
|---|---|---|
| Waga (weight, kg) | 100, every morning with gaps, over 120 days | decrease to 80 kg by 2027-03-31 |
| Bieganie (running, km) | 74, three times a week, over six months | increase to 12 km, no deadline |
| Sen (sleep, h) | 60, daily | none |
| Temperatura w pokoju (room temperature, °C) | 336, hourly over 14 days | none |

Options:

- `--email=user@example.com` – the account that receives the data. Can be omitted when the
  database has only one user.
- `--end-date=YYYY-MM-DD` – the last day of the data; `--end-date=today` makes it end today.
  Defaults to `2026-12-09`.
- `--force` – adds the data even if the user already has categories with these names
  (this creates duplicates). Without it, the command fails and changes nothing.

Values are generated with a fixed random seed, so every run with the same end date produces
identical data. Existing user data is never modified. To remove the demo data, delete these
categories in the application – their measurements and goals are deleted with them.

## Nginx setup on Ubuntu

Run the setup script from the project directory:

```bash
./deploy/setup-nginx.sh
```

The script installs the required Ubuntu packages, runs `composer install`, grants
the `www-data` user access to the application runtime files, installs and enables
the Nginx site, validates the configuration, and starts or reloads Nginx. It
reads the optional `NGINX_SERVER_NAME` and `NGINX_PHP_FPM_SOCKET` settings from
`.env` using Symfony Dotenv; it does not source `.env` as shell code. By default,
the server name is `_` and the script detects the active PHP-FPM socket.

For example, optional `.env` settings can be:

```dotenv
NGINX_SERVER_NAME=localhost
NGINX_PHP_FPM_SOCKET=/run/php/php-fpm.sock
```

After setup, open `http://localhost/lucky/number`.