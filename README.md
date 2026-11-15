# Product Management System: Backend (Laravel API)

REST API for an e-commerce product management system with registration, login, logout and role-based access (admin and customer), built with Laravel and Sanctum token authentication.

- **Group:** <group name>
- **Members:** <name> (@github-username), <name> (@github-username)
- **Frontend repository:** https://github.com/<owner>/<frontend-repository>

## Prerequisites

- PHP 8.3 or newer, Composer
- MySQL
- Git

## Installation

```bash
git clone https://github.com/<owner>/<backend-repository>.git
cd <backend-repository>
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty MySQL database, then fill in the database values in `.env`.

## Environment variables

`.env.example` contains placeholders only. Never commit your real `.env`.

```env
APP_NAME="Product Management"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password

# Optional: password for the seeded admin. If empty, a random one is generated and printed once.
ADMIN_PASSWORD=
```

## Database and run

```bash
php artisan migrate --seed
php artisan serve
```

The API runs at `http://localhost:8000/api`.

## Authentication endpoints

| Method | Endpoint | Auth | Result |
| --- | --- | --- | --- |
| POST | `/api/register` | No | 201 with user and token. 422 on invalid data or a duplicate email. The role is always `customer` |
| POST | `/api/login` | No | 200 with token and safe user fields (id, name, email, role). 401 on bad credentials |
| POST | `/api/logout` | Bearer token | 200 and the current token is revoked |

Send `Authorization: Bearer <token>` and `Accept: application/json` on protected requests.

## Product API and permissions

| Action | Route | Guest | Customer | Admin |
| --- | --- | --- | --- | --- |
| List products | `GET /api/products` | Allowed (see note) | Allowed | Allowed |
| View a product | `GET /api/products/{id}` | Allowed (see note) | Allowed | Allowed |
| Create | `POST /api/products` | 401 | 403 | Allowed |
| Update | `PUT or PATCH /api/products/{id}` | 401 | 403 | Allowed |
| Delete | `DELETE /api/products/{id}` | 401 | 403 | Allowed |

**Policy note:** the product catalog (list and details) is public so guests can browse the shop. This differs from the activity baseline, where guests get 401. <state here that the instructor approved this policy, or change the routes>.

Other routes:
- **Public:** `GET /categories`, `GET /categories/{id}`
- **Logged in:** `POST /orders` (checkout), `GET /my-orders`, product reviews
- **Admin only:** user, category and review management, `GET /orders` (all orders), `PUT /orders/{id}` (status), `GET /admin/trending-products`

## Roles and sample accounts

- `admin`: can manage products, categories, orders, users and reviews.
- `customer`: can browse, order and review.
- Roles are stored in the `users.role` column and are never accepted from public registration.
- Admin account: `admin@gocart.com`. The password comes from `ADMIN_PASSWORD` in your `.env` (or is printed once when seeding). Customer accounts are created through `/register`.

## Testing with Postman

Add the header `Accept: application/json` to every request. Without it, Laravel redirects unauthenticated requests instead of returning 401.

| Test | Expected |
| --- | --- |
| Register with valid data | 201, no password in the response |
| Register with an existing email | 422 |
| Login with wrong password | 401 |
| `POST /products` as a customer | 403 |
| `POST /products` with no token | 401 |
| `POST /products` as admin | 201 |
| Use a token after `/logout` | 401 |

## Known limitations

- Catalog browsing is public (see the policy note above).
- Tokens do not expire unless you set `expiration` in `config/sanctum.php`.
- <add any other differences from the example API contract>