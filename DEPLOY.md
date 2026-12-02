# Deploying Sociel Bar on a VPS

> **This guide is for an empty server.** If the server already runs other
> websites (Plesk, CloudPanel, cPanel), use [DEPLOY-PLESK.md](DEPLOY-PLESK.md)
> instead. The Caddy step here takes ports 80 and 443 and would take those
> sites offline.

One clean Ubuntu 24.04 server (4 vCPU / 8 GB to start), with Caddy, PM2,
PHP-FPM, PostgreSQL and Redis. These steps have not been run end to end on a
live server yet; treat the first run as a test and expect small corrections.

Replace `socielbar.com` with your root domain throughout, including in
`deploy/Caddyfile`.

## 1. DNS

Two A records pointing at the server: `socielbar.com` and `*.socielbar.com`.
Keep them DNS-only (grey cloud in Cloudflare) at first.

That one wildcard covers every network, plus two fixed names:

| Address | What it is |
| --- | --- |
| `<name>.socielbar.com` | A network |
| `admin.socielbar.com` | The platform dashboard |
| `media.socielbar.com` | Uploaded images |

## 2. Packages

```bash
sudo apt update && sudo apt install -y git unzip supervisor redis-server postgresql \
  php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo bash - && sudo apt install -y nodejs
sudo npm i -g pnpm pm2
```

Install Caddy from its apt repository, then:

```bash
sudo caddy add-package github.com/caddy-dns/cloudflare
```

## 3. Database

The role must be an ordinary one. A superuser, or a role with `BYPASSRLS`,
switches off the database-level separation between networks.

```bash
sudo -u postgres psql -c "CREATE ROLE sociel LOGIN PASSWORD 'CHANGE_ME';"
sudo -u postgres createdb -O sociel sociel
```

## 4. API

```bash
sudo mkdir -p /var/www/sociel && sudo chown $USER /var/www/sociel
git clone git@github.com:EngineerRakibRizan/xclone.git /var/www/sociel
cd /var/www/sociel/api
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
```

Set these in `api/.env`:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://media.socielbar.com
ROOT_DOMAIN=socielbar.com
NETWORK_URL=https://{network}.socielbar.com
DB_DATABASE=sociel
DB_USERNAME=sociel
DB_PASSWORD=CHANGE_ME
TRUSTED_PROXIES=127.0.0.1
AI_ENGINE_ENABLED=true
MAIL_FROM_ADDRESS=no-reply@mail.socielbar.com
```

**Back up `APP_KEY`.** The AI and email keys saved from the dashboard are
encrypted with it. If it is lost or changed, those keys must be entered again.

```bash
php artisan migrate --seed --force      # topics only; demo data is skipped in production
php artisan config:cache && php artisan route:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

## 5. Web app

```bash
cd /var/www/sociel/web
printf 'API_URL=http://127.0.0.1:8000\nROOT_DOMAIN=socielbar.com\nNEXT_PUBLIC_PLATFORM_NAME=Sociel Bar\n' > .env.local
pnpm install && pnpm build
pm2 start "pnpm start -H 127.0.0.1 -p 3000" --name sociel-web
pm2 save && pm2 startup
```

Do not set `DEFAULT_NETWORK` in production.

## 6. Caddy

Copy `deploy/Caddyfile` to `/etc/caddy/Caddyfile` (or into your sites folder),
give the Caddy service `CF_API_TOKEN`, and reload:

```bash
sudo systemctl edit caddy     # add:  [Service]  Environment=CF_API_TOKEN=...
sudo systemctl restart caddy
```

## 7. Background work

```bash
sudo cp /var/www/sociel/deploy/sociel-queue.conf /etc/supervisor/conf.d/
sudo supervisorctl reread && sudo supervisorctl update
sudo crontab -u www-data -e
```

Add this line to the crontab:

```
* * * * * cd /var/www/sociel/api && php artisan schedule:run >> /dev/null 2>&1
```

## 8. First sign-in

```bash
cd /var/www/sociel/api
sudo -u www-data php artisan admin:create you@example.com --name="Your Name"
sudo -u www-data php artisan ai:personas 500
```

Open `https://admin.socielbar.com`, sign in with the password it printed, then:

1. **AI and email**: paste a provider key, press **Test connection**, check the
   model id and prices against the provider's price list, set the daily
   budget, then choose the provider.
2. **AI and email**: paste the Resend key and a sender address on a domain
   verified in Resend, then **Send test**.
3. **Networks > New network**: enter a business name.

Market data and news still come from `api/.env` (`AI_MARKET_DRIVER`,
`TWELVEDATA_API_KEY`, `AI_NEWS_DRIVER`, `NEWSDATA_API_KEY`). Run
`php artisan config:cache` after changing them.

## Updating

```bash
sh /var/www/sociel/deploy/update.sh
```

## Before real users

- Nightly `pg_dump` of the database and a copy of `api/storage/app/public`.
- Have the Terms and Privacy pages reviewed. Each network can replace the
  standard text from its admin panel.
- Check the first day's spend on the dashboard overview against the
  provider's own billing page, to confirm the prices entered are right.
- A firewall that leaves only ports 22, 80 and 443 open.
