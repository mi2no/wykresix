Projekt aplikacji gromadzącej pomiary dowolnych kategorii. Realizowany w ramach przedmiotu Aplikacje Internetowe.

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