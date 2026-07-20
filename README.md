# Networx Content Service

A small JSON HTTP API for managing content items (articles, blog posts,
experiences, cost guides) and their authors. Plain PHP 8.2+ with PDO/MySQL — no
framework, PSR-4 autoloading, thin controllers over a service layer.

## Requirements

- **PHP 8.2+** with `pdo_mysql` and `json` extensions
- **Composer**
- **Docker** + Docker Compose (for MySQL)

## Setup

```bash
# 1. Install dependencies (autoloader + PHPUnit)
composer install

# 2. Start MySQL (dev on :3307, test on :3308)
composer db:up        # == docker compose up -d --wait
```

The schema in `db/migrations/` is applied **automatically** the first time each
database container boots (via MySQL's `docker-entrypoint-initdb.d`). There is no
separate migrate step.

Two databases are started:

| Service      | Host port | Database                | Purpose                          |
|--------------|-----------|-------------------------|----------------------------------|
| `mysql`      | **3307**  | `content_service`       | The app (persistent volume)      |
| `mysql_test` | **3308**  | `content_service_test`  | Test suite (tmpfs, disposable)   |

## Running the app

The front controller is `public/index.php`. Serve it with PHP's built-in server:

```bash
php -S localhost:8000 -t public
```

The API is now at `http://localhost:8000`. It connects to the dev database
(`127.0.0.1:3307`) by default.

> **Note:** use a PHP **8.2+** binary — the code uses enums, readonly properties,
> and constructor promotion. If `php` on your `PATH` is older, invoke the newer
> binary explicitly (e.g. `php8.4 -S localhost:8000 -t public`).

### Connection settings

`Database::connect()` reads these environment variables, falling back to the
docker-compose dev defaults:

| Var       | Default           |
|-----------|-------------------|
| `DB_HOST` | `127.0.0.1`       |
| `DB_PORT` | `3307`            |
| `DB_NAME` | `content_service` |
| `DB_USER` | `content`         |
| `DB_PASS` | `content`         |

## API

| Method   | Path                     | Description                                              |
|----------|--------------------------|---------------------------------------------------------|
| `POST`   | `/content`               | Create a content item → `201 {id, slug}`                |
| `GET`    | `/content`               | List items (published only). Filter with `?type=`       |
| `GET`    | `/content/{id}`          | Fetch one item by id                                    |
| `PUT`    | `/content/{id}`          | Full-replace update (type is immutable)                 |
| `DELETE` | `/content/{id}`          | Soft-delete → `204`                                     |
| `PUT`    | `/content/{id}/slug`     | Change the slug; the old one is retired and redirects   |
| `GET`    | `/r/{type}/{slug}`       | Resolve a URL → serve `200` / `301` / `404` / `410`     |
| `POST`   | `/authors`               | Create an author → `201`                                |
| `GET`    | `/authors/{id}`          | Fetch an author by id                                   |

**Content types:** `article`, `blog_post`, `experience`, `cost_guide`
**Statuses:** `draft`, `published` (drafts are hidden from the list and from
public reads)
**URL prefixes** (for `/r/{type}/{slug}`): `articles`, `blog-posts`,
`experiences`, `cost-guides`

Per-type fields on create/update:

- `blog_post` → `industry` (name string; created on demand if new)
- `experience` → `contractor_id`
- `cost_guide` → `min_cost`, `max_cost`

### Examples

```bash
# Create an author
curl -s -X POST localhost:8000/authors \
  -H 'Content-Type: application/json' \
  -d '{"name":"Jane Writer"}'

# Create a published article
curl -s -X POST localhost:8000/content \
  -H 'Content-Type: application/json' \
  -d '{"type":"article","title":"How to Paint a Wall","author_id":1,"status":"published"}'
# -> {"id":1,"slug":"how-to-paint-a-wall"}

# Create a cost guide
curl -s -X POST localhost:8000/content \
  -H 'Content-Type: application/json' \
  -d '{"type":"cost_guide","title":"Roof Replacement","author_id":1,"status":"published","min_cost":5000,"max_cost":12000}'

# List published items (optionally by type)
curl -s localhost:8000/content
curl -s 'localhost:8000/content?type=article'

# Resolve a URL (serves the item)
curl -s localhost:8000/r/articles/how-to-paint-a-wall

# Change the slug — the old URL now 301-redirects to the new one
curl -s -X PUT localhost:8000/content/1/slug \
  -H 'Content-Type: application/json' \
  -d '{"slug":"painting-a-wall-guide"}'
curl -si localhost:8000/r/articles/how-to-paint-a-wall   # -> 301, Location: /r/articles/painting-a-wall-guide
```

## Tests

PHPUnit is configured (`phpunit.xml`) to run against the **test** database
(`127.0.0.1:3308`), which is tmpfs-backed and truncated between tests.

```bash
composer db:up      # ensure the test DB (:3308) is up
composer test       # == phpunit
```

`tests/Integration/DatabaseTestCase.php` provides a real-MySQL base class
(connect, truncate, seed reference data) for integration tests — by design, since
the invariants worth testing (unique-index behaviour, `FOR UPDATE`, CHECK
constraints, transaction rollback) live in the database.

> **Status:** the base harness is in place but the concrete test cases are not
> written yet, so `composer test` currently reports no tests. Endpoint behaviour
> has been verified manually against the `:3308` database.

## Resetting the databases

The dev volume persists across restarts. To wipe everything and re-apply the
schema from scratch:

```bash
composer db:down    # == docker compose down -v  (removes volumes)
composer db:up
```


## Key Decisions

Since content items share many data fields, we decided to create a base `content` table, and then child tables for each specific content type. Any query on the data would either need to join the primary and secondary tables, or have the code make two fetches and combine the data.

Slugs would originally be based off of the title of the content item, with the ability to edit the slug. Slugs need to be unique per content type, and so a `content_slugs` table was created to maintain the history of the slugs. This way, an old slug can redirect to a current one.

It was decided to do a full update on a content item for simplicity. Meaning, a consumer would have to all fields necessary, even if they weren't being updated.

For this demonstration, only admins were allowed to see `drafts` so a fake check was put in to limit the results of the query to `published` if the user was not an admin.

For the general GET of all content items, I limited the data to just the primary table's data. If it was a requirement (or if I had more time), I would have fully built up the data by joining the secondary tables.

Also if there was more time, I proabably would have added pagination.
