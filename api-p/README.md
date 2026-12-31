# api-pixel API

Sample Laravel 13 REST API (PHP 8.4, MySQL 8.4, Sanctum token auth) running in Docker.

New here? Start with the [project goal](../docs/README.md), written in simple language.

See [ARCHITECTURE.md](../docs/ARCHITECTURE.md) for the system design and the order-attribution flow (Messenger, WhatsApp, phone call).
See [MESSENGER.md](../docs/modules/MESSENGER.md) for the design of the Messenger module (`Modules/Messenger`).

## Run

Run every command in this file from the `api` folder.

```bash
docker compose up -d --build
curl http://localhost:8000/api
```

The first start installs dependencies (if `vendor/` is missing), creates `.env` and runs migrations.

The Messenger module has its own settings file. Create it once, then fill in the values:

```bash
cp -n Modules/Messenger/.env.example Modules/Messenger/.env
```

## Endpoints

| Method | URL | Auth |
|---|---|---|
| GET | /api | – |
| POST | /api/auth/register | – |
| POST | /api/auth/login | – |
| GET | /api/auth/me | Bearer |
| POST | /api/auth/logout | Bearer |
| GET/POST | /api/pixels | Bearer |
| GET/PUT/PATCH/DELETE | /api/pixels/{id} | Bearer |
| GET | /api/commands/{name} | Command token |

Send `Accept: application/json` and `Authorization: Bearer <token>`.

## Useful commands

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan test
docker compose exec app composer require <package>
docker compose down        # stop (add -v to delete DB data)
```

## Run commands by URL (shared hosting)

For hosting without a terminal. Set `COMMAND_TOKEN` in the server's `.env` to at least 32 random characters, for
example from `openssl rand -hex 32`, then open:

```
https://YOUR-DOMAIN/api/commands/deploy?token=YOUR_TOKEN
```

| Name | What it does |
|---|---|
| `deploy` | Clears the config, event, route and view caches, runs migrations, then builds the caches again. Use after every upload |
| `migrate` | Runs new migrations |
| `migrate-status` | Lists the migrations and whether they ran |
| `optimize` | Builds the config, event, route and view caches |
| `optimize-clear` | Removes those caches |
| `cache-clear` | Clears the application cache |
| `queue-work` | Processes waiting jobs for about 20 seconds. For testing; use cron for regular work |
| `queue-failed` | Lists failed jobs |
| `queue-retry` | Puts all failed jobs back in the queue |

The JSON reply has `success`, `message` and the output of each command. Status `200` means it worked, `500` means a
command failed, and `403` means the token is wrong or not set.

- After changing a `.env` file, open `optimize-clear` first, then `deploy`. Cached settings are used until then.
- If `COMMAND_TOKEN` was added while the config was cached, delete `bootstrap/cache/config.php` by hand once.
- The URL contains the token, so don't share it. Tools can send it as `Authorization: Bearer <token>` instead,
  which keeps it out of the server's access log.
