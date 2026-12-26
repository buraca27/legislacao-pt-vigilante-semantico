# Legislação PT: Vigilante Semântico

[![CI](https://github.com/buraca27/legislacao-pt-vigilante-semantico/actions/workflows/ci.yml/badge.svg)](https://github.com/buraca27/legislacao-pt-vigilante-semantico/actions/workflows/ci.yml)

Semantic alerts for new Portuguese legislation. You describe what you care about in plain text, and the app notifies you when a new publication is close in **meaning**, not just when it contains the same words.

The official *Diário da República* alerts match text, so subscribing to "transporte" returns everything that mentions the word. This project compares embeddings of your description with embeddings of each new law instead.

## Features

- **Interest profiles:** several per user, each with its own similarity threshold.
- **Notifications:** by email or web push, with an optional daily digest. The same law is never sent twice for the same profile.
- **Law history:** a diff view of every change detected since the system started following a law.
- **Legal assistant (RAG):** answers questions using only the indexed laws and cites its sources. If nothing is close enough, it says it does not know.
- **Search:** filters by type and date, favourites, side-by-side comparison, citation graph and PDF export.
- **Operations:** job metrics, status page, admin audit log and database backups. Installable as a PWA.

## Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.4, Laravel 13, queues and scheduler |
| Frontend | React 18, Inertia.js, Tailwind CSS |
| Database | PostgreSQL 16 with pgvector |
| Embeddings | Python, FastAPI, sentence-transformers (`multilingual-e5-base`) |
| LLM | Ollama, or any OpenAI-compatible server for the assistant |
| Tests and CI | Pest, pytest, Playwright, GitHub Actions |
| Local environment | Docker Compose |

## How it works

```
legalize-pt (Git repository)
   │  hourly fetch
   ▼
Laravel: parse each law, save it and record what changed
   │  queued jobs
   ▼
FastAPI service: text → 768-dimension vector
   │
   ▼
PostgreSQL + pgvector: compare new laws with each interest profile
   │
   ▼
Email or push notification, with a short explanation from the LLM
```

If the LLM or the mail server fails, the failure is recorded and the rest of the pipeline keeps running.

## Running it locally

You need Docker, Docker Compose and OpenSSL.

```bash
git clone https://github.com/buraca27/legislacao-pt-vigilante-semantico.git
cd legislacao-pt-vigilante-semantico
cp app/.env.example app/.env

# Local HTTPS certificate, required by nginx (never committed)
openssl req -x509 -newkey rsa:2048 -nodes -days 365 \
  -subj "/CN=localhost" -addext "subjectAltName=DNS:localhost" \
  -keyout docker/nginx/certs/legislacao-local-key.pem \
  -out docker/nginx/certs/legislacao-local.pem

docker compose up -d --build
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
```

Load a small sample of real laws:

```bash
docker compose exec app php artisan legislacao:ingerir --limite=20
docker compose exec app php artisan legislacao:gerar-embeddings-pendentes
docker compose exec app php artisan legislacao:notificar-perfis
```

The app runs at https://localhost:8443 (your browser will warn about the self-signed certificate) and test emails arrive at http://localhost:8025. The first import clones a large repository (about 500 MB), so it takes a few minutes.

## Tests

```bash
cd app && php artisan test              # Pest, needs PostgreSQL with pgvector
cd embeddings-service && pytest -v      # downloads the model on first run
cd app && npm run test:e2e              # Playwright
```

## Limitations

- It covers only Series I of the *Diário da República*, through a community project with no official status.
- Generating embeddings for the full archive (about 110,000 laws) takes hours on a CPU.
- There is no public demo. It has only run locally.

## Credits

The legislation comes from [`legalize-dev/legalize-pt`](https://github.com/legalize-dev/legalize-pt), which versions Portuguese laws as a Git repository.

Detailed engineering notes, in Portuguese: [docs/NOTAS.md](docs/NOTAS.md).
