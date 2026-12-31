# api-pixel

Links Messenger, WhatsApp and phone call orders to the ads they came from, and reports them to Meta.

New here? Start with the [project goal](docs/README.md), written in simple language.

## Folders

| Folder | What is inside |
|---|---|
| [`api-p/`](api-p/README.md) | Laravel 13 REST API, with its Docker setup and modules (`api-p/Modules`) |
| [`docs/`](docs/README.md) | Project goal and technical design |

## Quick start

Run all `docker compose` commands from the `api-p` folder:

```bash
cd api-p
docker compose up -d --build
```

Then open [http://localhost:8000/api](http://localhost:8000/api) in your browser to check that the API is running.

See the [API README](api-p/README.md) for setup, endpoints and useful commands.

## Docs

- [Project goal](docs/README.md)
- [ARCHITECTURE.md](docs/ARCHITECTURE.md): system design and the order-attribution flow (Messenger, WhatsApp, phone call)
- [MESSENGER.md](docs/modules/MESSENGER.md): design of the Messenger module (`api-p/Modules/Messenger`)
