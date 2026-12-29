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

Send `Accept: application/json` and `Authorization: Bearer <token>`.

## Useful commands

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan test
docker compose exec app composer require <package>
docker compose down        # stop (add -v to delete DB data)
```
