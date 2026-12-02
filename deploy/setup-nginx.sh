#!/usr/bin/env bash
set -Eeuo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
PROJECT_DIR="$(cd -- "$SCRIPT_DIR/.." && pwd -P)"
SITE_NAME="wykresix"
SITE_AVAILABLE="/etc/nginx/sites-available/$SITE_NAME"
SITE_ENABLED="/etc/nginx/sites-enabled/$SITE_NAME"
WWW_USER="www-data"

fail() {
    printf 'Error: %s\n' "$*" >&2
    exit 1
}

if [[ "$EUID" -eq 0 ]]; then
    DEPLOY_USER="${SUDO_USER:-}"
    [[ -n "$DEPLOY_USER" ]] || fail "Run this script as your regular project user, not directly as root."
else
    DEPLOY_USER="$(id -un)"
fi

command -v sudo >/dev/null 2>&1 || fail "sudo is required."
command -v php >/dev/null 2>&1 || fail "PHP CLI is required."
[[ -f "$PROJECT_DIR/composer.json" ]] || fail "composer.json not found in $PROJECT_DIR."

sudo -v
sudo apt-get update
sudo apt-get install -y acl composer nginx php-fpm

if [[ "$EUID" -eq 0 ]]; then
    sudo -u "$DEPLOY_USER" -H composer install --working-dir="$PROJECT_DIR" --no-interaction --prefer-dist
else
    composer install --working-dir="$PROJECT_DIR" --no-interaction --prefer-dist
fi

read_dotenv_value() {
    local key="$1"
    [[ -f "$PROJECT_DIR/.env" ]] || return 0

    NGINX_SETUP_PROJECT_DIR="$PROJECT_DIR" NGINX_SETUP_KEY="$key" php -r '
        require getenv("NGINX_SETUP_PROJECT_DIR") . "/vendor/autoload.php";
        $dotenv = new Symfony\Component\Dotenv\Dotenv();
        $values = $dotenv->parse(
            file_get_contents(getenv("NGINX_SETUP_PROJECT_DIR") . "/.env")
        );
        echo $values[getenv("NGINX_SETUP_KEY")] ?? "";
    '
}

SERVER_NAME="${NGINX_SERVER_NAME:-$(read_dotenv_value NGINX_SERVER_NAME)}"
SERVER_NAME="${SERVER_NAME:-_}"
[[ "$SERVER_NAME" =~ ^[A-Za-z0-9._*-]+([[:space:]]+[A-Za-z0-9._*-]+)*$ ]] \
    || fail "NGINX_SERVER_NAME in .env must contain only hostnames, IPs, wildcards, or underscores."

PHP_FPM_SOCKET="${NGINX_PHP_FPM_SOCKET:-$(read_dotenv_value NGINX_PHP_FPM_SOCKET)}"
if [[ -z "$PHP_FPM_SOCKET" ]]; then
    if [[ -S /run/php/php-fpm.sock ]]; then
        PHP_FPM_SOCKET="/run/php/php-fpm.sock"
    else
        for candidate in /run/php/php*-fpm.sock; do
            if [[ -S "$candidate" ]]; then
                PHP_FPM_SOCKET="$candidate"
                break
            fi
        done
    fi
fi
[[ -n "$PHP_FPM_SOCKET" ]] || fail "No PHP-FPM socket found under /run/php. Check that PHP-FPM is installed and running."
[[ "$PHP_FPM_SOCKET" =~ ^/[A-Za-z0-9._/-]+$ && "$PHP_FPM_SOCKET" != *".."* ]] \
    || fail "NGINX_PHP_FPM_SOCKET must be a simple absolute socket path."
[[ -S "$PHP_FPM_SOCKET" ]] || fail "PHP-FPM socket is not available: $PHP_FPM_SOCKET"

FPM_SOCKET_REAL="$(readlink -f -- "$PHP_FPM_SOCKET")"
FPM_UNIT="${FPM_SOCKET_REAL##*/}"
FPM_UNIT="${FPM_UNIT%.sock}"
if [[ "$FPM_UNIT" =~ ^php[0-9.]+-fpm$ ]]; then
    sudo systemctl enable --now "$FPM_UNIT"
fi

for runtime_dir in public src config vendor; do
    [[ -d "$PROJECT_DIR/$runtime_dir" ]] || fail "Required project directory is missing: $runtime_dir"
done

parent="$PROJECT_DIR"
while [[ "$parent" != "/" ]]; do
    parent="$(dirname -- "$parent")"
    [[ "$parent" == "/" ]] && break
    sudo setfacl -m "u:$WWW_USER:--x" "$parent"
done

for runtime_dir in public src config vendor; do
    sudo setfacl -R -m "u:$WWW_USER:rX" "$PROJECT_DIR/$runtime_dir"
done

APP_ENV_VALUE="${APP_ENV:-$(read_dotenv_value APP_ENV)}"
APP_ENV_VALUE="${APP_ENV_VALUE:-dev}"
[[ "$APP_ENV_VALUE" =~ ^[A-Za-z0-9_-]+$ ]] || fail "APP_ENV must contain only letters, numbers, underscores, and hyphens."
for env_file in \
    "$PROJECT_DIR/.env" \
    "$PROJECT_DIR/.env.local" \
    "$PROJECT_DIR/.env.$APP_ENV_VALUE" \
    "$PROJECT_DIR/.env.$APP_ENV_VALUE.local" \
    "$PROJECT_DIR/.env.local.php"; do
    if [[ -f "$env_file" ]]; then
        sudo setfacl -m "u:$WWW_USER:r" "$env_file"
    fi
done

if [[ -d "$PROJECT_DIR/var" ]]; then
    sudo setfacl -R -m "u:$WWW_USER:rwX" "$PROJECT_DIR/var"
    sudo find "$PROJECT_DIR/var" -type d -exec setfacl -m "d:u:$WWW_USER:rwX" {} +
fi

escape_sed_replacement() {
    printf '%s' "$1" | sed 's/[&|\\]/\\&/g'
}

rendered_config="$(mktemp)"
trap 'rm -f -- "$rendered_config"' EXIT
sed \
    -e "s|@@PROJECT_ROOT@@|$(escape_sed_replacement "$PROJECT_DIR")|g" \
    -e "s|@@NGINX_SERVER_NAME@@|$(escape_sed_replacement "$SERVER_NAME")|g" \
    -e "s|@@PHP_FPM_SOCKET@@|$(escape_sed_replacement "$PHP_FPM_SOCKET")|g" \
    "$SCRIPT_DIR/nginx.conf" > "$rendered_config"

sudo install -o root -g root -m 0644 "$rendered_config" "$SITE_AVAILABLE"
sudo ln -sfn "$SITE_AVAILABLE" "$SITE_ENABLED"
if [[ -e /etc/nginx/sites-enabled/default || -L /etc/nginx/sites-enabled/default ]]; then
    sudo rm -f /etc/nginx/sites-enabled/default
fi

sudo nginx -t
if sudo systemctl is-active --quiet nginx; then
    sudo systemctl reload nginx
else
    sudo systemctl enable --now nginx
fi

printf 'Nginx is configured for %s.\n' "$PROJECT_DIR"
printf 'Open http://localhost/lucky/number\n'
