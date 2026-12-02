# Deploying Sociel Bar on a server that already runs other sites (Plesk)

Use this guide, not `DEPLOY.md`, when the server already hosts websites.
`DEPLOY.md` installs its own web server on ports 80 and 443, which would take
those sites offline.

Here everything runs in Docker containers, kept apart from the rest of the
server. Plesk keeps serving all traffic and only forwards `socielbar.com` and
`*.socielbar.com` to one local port.

**What this touches on the server:** Docker, one folder (`/opt/sociel`), one
local port (`127.0.0.1:8088`), and the Plesk settings of the `socielbar.com`
domain only. No other domain's settings change. It installs no PHP, Node,
PostgreSQL or Redis on the server itself.

**What was tested:** the containers were built and run behind a stand-in for
Plesk's forwarding: sign-in, sign-up, uploads, email, the dashboard and the
AI engine all worked. The Plesk screens and the Cloudflare certificate (steps
6 and 7) follow their documentation and were not run by the author, so menu
names may differ slightly in your Plesk version.

## 1. Check the server

```bash
free -h                 # want about 2 GB free memory
df -h /                 # want about 10 GB free disk
ss -ltn | grep ':8088'  # should print nothing (the port is free)
docker --version && docker compose version
```

If Docker is missing, install it from Plesk (**Extensions > Docker**), or with
Docker's own install script. If only `docker compose` is missing:
`apt install docker-compose-plugin`.

The containers have memory limits that add up to about 3.7 GB at the very
most; idle they use about 300 MB. They cannot take more than their limits
from the other sites.

## 2. Get the code

```bash
sudo mkdir -p /opt/sociel && sudo chown $USER /opt/sociel
git clone git@github.com:EngineerRakibRizan/xclone.git /opt/sociel
```

The repository is private. Add the server's SSH key to it as a deploy key
(GitHub > the repository > Settings > Deploy keys), read-only.

## 3. Settings

```bash
cd /opt/sociel/deploy/docker
cp .env.example .env
echo "APP_KEY=base64:$(openssl rand -base64 32)"   # paste into .env
openssl rand -hex 24                               # DB_PASSWORD
openssl rand -hex 24                               # DB_ADMIN_PASSWORD
nano .env
chmod 600 .env
```

**Copy `.env` somewhere safe.** `APP_KEY` encrypts the provider keys saved
from the dashboard. If it is lost they must be entered again.

## 4. Start

```bash
docker compose up -d --build        # the first build takes several minutes
docker compose ps                   # seven services, all "running"
docker compose exec -u www-data api php artisan system:check
```

`system:check` must end with "No problems found." It confirms, among other
things, that the app's database role cannot bypass the separation between
networks.

## 5. Test it before touching Plesk

```bash
curl -s -o /dev/null -w "%{http_code}\n" \
  -H "Host: admin.socielbar.com" -H "X-Forwarded-Host: admin.socielbar.com" \
  -H "X-Forwarded-Proto: https" http://127.0.0.1:8088/login
```

This must print `200`. Until it does, do not go on: nothing public has
changed yet.

## 6. Cloudflare certificate

The DNS records are already proxied through Cloudflare, so Cloudflare needs a
certificate on the server that it trusts.

1. Cloudflare > `socielbar.com` > **SSL/TLS > Origin Server > Create
   Certificate**. Keep the two default hostnames, `socielbar.com` and
   `*.socielbar.com`. Choose 15 years.
2. Copy the **Origin Certificate** and the **Private Key**. The key is shown
   once.
3. After step 7 is finished, set **SSL/TLS > Overview** to **Full (strict)**.
   This setting belongs to `socielbar.com` only.

## 7. Plesk

1. **Websites & Domains > Add Domain**: `socielbar.com`. It needs no mail and
   no database. If Plesk offers "Preferred domain", choose **None**.
2. **Add Subdomain** on it, with the name `*` (a wildcard subdomain).
3. **SSL/TLS Certificates > Add SSL/TLS Certificate** on `socielbar.com`:
   paste the certificate and key from step 6. Then in **Hosting Settings** of
   both `socielbar.com` and `*.socielbar.com`, select that certificate.
4. For **both** `socielbar.com` and `*.socielbar.com`, open
   **Hosting & DNS > Apache & nginx Settings**:
   1. Untick **Proxy mode**, press **Apply**.
   2. Paste the contents of `deploy/docker/plesk-nginx-directives.conf` into
      **Additional nginx directives**, press **Apply**.

Plesk tests the web server configuration before applying it. If something is
wrong it shows an error and keeps the previous configuration, so the other
sites carry on. The usual error is `duplicate location "/"`, which means
Proxy mode was still on when the directives were pasted.

Then open https://admin.socielbar.com.

## 8. First sign-in

```bash
cd /opt/sociel/deploy/docker
docker compose exec -u www-data api php artisan admin:create you@example.com --name="Your Name"
docker compose exec -u www-data api php artisan ai:personas 500
```

Sign in at https://admin.socielbar.com with the password it printed, then:

1. **AI and email**: paste a provider key, **Test connection**, check the
   model id and prices, set the daily budget, then choose the provider.
2. **AI and email**: paste the Resend key and sender address, **Send test**.
3. **Networks > New network**.

## Day to day

| To do this | Run this in `/opt/sociel/deploy/docker` |
| --- | --- |
| Update to the latest code | `sh update.sh` |
| Back up database and images | `sh backup.sh` (add it to cron, nightly) |
| See what is running | `docker compose ps` |
| Read errors | `docker compose logs --tail=100 api queue web` |
| Stop everything (data is kept) | `docker compose down` |
| Start again | `docker compose up -d` |
| Run an app command | `docker compose exec -u www-data api php artisan <command>` |

To take Sociel Bar off the server completely: `docker compose down`, remove
the domain in Plesk, then `docker volume rm sociel_db sociel_redis
sociel_media` (this deletes all its data) and delete `/opt/sociel`.

## If something is wrong

| You see | Likely cause |
| --- | --- |
| Cloudflare error 521 or 522 | The server is not answering on 443 for this domain: the Plesk domain or wildcard subdomain is missing. |
| Cloudflare error 525 or 526 | The origin certificate is not selected for the domain or the wildcard subdomain, or Full (strict) was switched on before step 7. |
| 502 Bad Gateway | The containers are not running, or the port in the Plesk directives does not match `EDGE_PORT`. |
| "There is no community at this address" | Normal for a subdomain with no network yet. |
| A network's page works but images do not | The wildcard subdomain in Plesk is missing the directives (images use `media.socielbar.com`). |
| Other sites slow after launch | Lower the limits in `docker-compose.yml`, or reduce AI activity on the dashboard budget. |

## Later, for more safety

- Cloudflare **Authenticated Origin Pulls**, or a firewall rule that only
  lets Cloudflare reach ports 80 and 443 for this domain, so nobody can reach
  the app around Cloudflare.
- Moving to its own server needs only `backup.sh`, the `.env` file and a
  change of the Cloudflare records.
