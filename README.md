# Personal Expense Backend

A REST API for managing personal expenses. The service provides endpoints for
users, expense categories, and expenses, and is designed to work with the
[Personal Expense frontend](https://github.com/abdoun/personal-expense-frontend).

## Technology

- PHP 8.4.28
- Symfony 5.1
- Doctrine ORM
- MySQL

## API routes

The base URL is `http://localhost` when running with the default Docker Compose
ports. Read endpoints use `GET`; write endpoints use `POST`, `PATCH` or `DELETE`
with a JSON request body. All protected endpoints require a JWT in the
`Authorization: Bearer <token>` header. `GET /` is a public health check that
returns `personal-expense-backend works well`.

### Authentication

`POST /users/signin` accepts `username` and `password` as JSON and returns
`{"token":"<jwt>","expires_in":3600}`. Pass that token as a Bearer token on
every other request. Tokens expire after one hour; sign in again to get a new
one. Missing, invalid or expired tokens produce HTTP 401 with an empty JSON
object (`{}`) as the body.

Sign in:

```sh
curl -X POST http://localhost/users/signin \
  -H 'Content-Type: application/json' \
  -d '{"username":"YOUR_USERNAME","password":"YOUR_PASSWORD"}'
```

Set `JWT_SECRET` in `.env` to a random string before issuing tokens (Docker
Compose ignores `.env.local`). Passwords are stored as bcrypt hashes; existing
md5 hashes are verified once at sign-in and transparently upgraded to bcrypt.
The sample users in `migrations/personal_expense.sql` have the password `123456`.

Sign up (public, creates an active user):

```sh
curl -X POST http://localhost/users/signup \
  -H 'Content-Type: application/json' \
  -d '{"username":"NEW_USER","password":"YOUR_PASSWORD","email":"user@example.com"}'
```

Returns `{"id":<new user id>}` with HTTP 201. Missing fields return HTTP 400;
a duplicate username or email returns HTTP 409. Sign in afterwards to get a JWT.

### Users

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/users/login` | Display the sign-in form |
| `POST` | `/users/signup` | Create a user (public); returns the new ID |
| `POST` | `/users/signin` | Sign in; returns a JWT |
| `GET` | `/users/` | List users (requires token) |
| `GET` | `/users/{id}` | Get a user and their categories (own user only) |

### Categories

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/categories/` | List categories for the authenticated user |
| `POST` | `/categories/add` | Create a category |
| `GET` | `/categories/{id}` | Get a category |
| `PATCH` | `/categories/update/{id}` | Update a category |
| `DELETE` | `/categories/delete/{id}` | Delete a category |
| `GET` | `/categories/user/{id}` | List categories for the authenticated user ID |

### Expenses

| Method | Path | Purpose |
| --- | --- | --- |
| `GET` | `/expenses/` | List expenses |
| `POST` | `/expenses/add` | Create an expense |
| `GET` | `/expenses/{id}` | Get an expense |
| `PATCH` | `/expenses/update/{id}` | Update an expense |
| `DELETE` | `/expenses/delete/{id}` | Delete an expense |
| `GET` | `/expenses/category/{id}` | List expenses for a category |
| `GET` | `/expenses/category/{id}/count` | Count expenses for a category |
| `GET` | `/expenses/user/{id}` | List expenses for a user |
| `GET` | `/expenses/user/{id}/count` | Count expenses for a user |

### Request examples

Category creation and updates use `name` and `notes`. Expense creation and
updates use `qty`, `date_time` (`YYYY-MM-DD HH:MM:SS`), `notes`, and `category`
(the category ID).

List categories:

```sh
curl -H 'Authorization: Bearer YOUR_TOKEN' http://localhost/categories/
```

Create an expense:

```sh
curl -X POST http://localhost/expenses/add \
  -H 'Authorization: Bearer YOUR_TOKEN' \
  -H 'Content-Type: application/json' \
  -d '{"qty":-12,"date_time":"2026-11-08 10:00:00","notes":"Lunch","category":1}'
```

Protected endpoints return HTTP 401 with an empty JSON object (`{}`) when the
token is missing or invalid. See `src/Controller` for response shapes and the exact
behavior of each route.

## Docker Compose setup

The repository includes a Docker Compose stack with an Apache/PHP application
container, MySQL 8, and Redis. The image installs the PHP dependencies itself,
and MySQL seeds itself from `migrations/personal_expense.sql` on first start, so
a fresh deployment needs only one command after configuring `.env`.

1. Copy `.env.example` to `.env` (`.env` and `.env.local` are gitignored). On
   the Debian server set `APP_ENV=prod` and replace `APP_SECRET`, `JWT_SECRET`
   and the MySQL passwords with random values. Compose passes `APP_ENV`,
   `APP_DEBUG`, `APP_SECRET`, `JWT_SECRET` and `DATABASE_URL` into the app
   container; `DATABASE_URL` uses the Compose service name `database`, not
   `127.0.0.1`. Use `APP_ENV=dev` for local development.
2. Build and start the services:

   ```sh
   docker compose up -d --build
   ```

   On a fresh `mysql_data` volume, MySQL automatically imports
   `migrations/personal_expense.sql`; existing volumes are not re-seeded.
3. Check service status and logs:

   ```sh
   docker compose ps
   docker compose logs -f webserver database
   ```

The application code and `vendor/` are baked into the image, so rebuild after
changing code: `docker compose up -d --build`.

With the default `.env.example` values, the API is served at
`http://localhost:8090` and MySQL is published on `127.0.0.1:3308`. Change the
corresponding host port values in `.env` if those ports are already in use;
the application connects to MySQL using the Compose service name `database`
regardless of the published host port.

Stop the stack while keeping its database with:

```sh
docker compose down
```

MySQL data lives in the Compose-managed named volume `mysql_data`. `docker compose down -v`
deletes it; the next `up -d --build` re-seeds from the SQL file automatically.

## Local setup without Docker

1. Install PHP 8.4.28, Composer, and MySQL.
2. Configure `DATABASE_URL` for your local database in `.env.local`.
3. Install the project dependencies:

   ```sh
   composer install
   ```

4. Configure your web server to serve the `public/` directory and route requests
   through `public/index.php`.

Do not commit local database credentials. The SQL schema and sample data are in
`migrations/personal_expense.sql`; import them only into a development database,
as the script drops and recreates tables.
