# Install and update

## What you need
Docker with the Compose plugin (or Portainer). Nothing else — PHP, MariaDB, nginx and phpMyAdmin all run in containers.

## Install
```bash
cp .env.example .env        # optional: every value has a default (admin / admin)
docker compose up -d --build
```
Open `http://<server>:8080/admin`, sign in with **admin / admin**, choose a new password, then follow the setup wizard.
The database tables are created automatically on first start (and upgraded automatically on later starts).

### Portainer
Create a stack from `docker-compose.yml`. Add any variable from `.env.example` under *Environment variables* — all optional.
Use *Pull and redeploy* to update.

### Ports
`WEB_PORT` (default 8080) is the store, `PMA_PORT` (default 8081) is phpMyAdmin. Remove the `phpmyadmin` block, or firewall
its port, before going public.

## Before going live
* Set `DB_PASS`, `DB_ROOT_PASS` and (if you use the accounting link) `ERP_SECRET_KEY` — once, before pairing.
* Set `SITE_URL` (or fill *Admin → Store settings → Details & email → Public address*) so emails and link previews use your domain.
* Put the store behind HTTPS (a reverse proxy such as Caddy, nginx or Cloudflare Tunnel) and keep `APP_DEBUG=0`.
* Review the sample policy pages (Terms, Privacy, Refund, Shipping, Cookie) — they are not legal advice.

## Icons
Every icon is loaded from the TechZeeLand Icons service (`https://icons.rayaz.org`). To use your own mirror set
`ICONS_BASE_URL` (for example `https://icons.example.com`). `python3 tools/check-icons.py <icons-docs.md>` lists every
icon name the store uses and tells you if one is missing from the service.

## Update
Pull or copy the new version, then `docker compose up -d --build` (or *Pull and redeploy* in Portainer).
Back up the `db_data` and `uploads_data` volumes first.

## Back up
```bash
docker compose exec db sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > backup.sql
docker run --rm -v <project>_uploads_data:/u -v "$PWD":/b alpine tar czf /b/uploads.tgz -C /u .
```
