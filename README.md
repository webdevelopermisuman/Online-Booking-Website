# Garden Spot — verbatim HTML/CSS/JS + PHP

Fresh PHP project that serves the **rendered HTML/CSS/JS** of the published
React app verbatim, with a PHP backend behind the forms.

## What was crawled

From `https://garden-spot-book.lovable.app` (public, no login):

- `/`     → `public/home.html`  (hero + multi-step booking form, SSR snapshot)
- `/auth` → `public/auth.html`  (sign-in / sign-up screen)
- All `/assets/*` (CSS, JS bundles, hero + service photos, logo)

Auth-gated routes (`/account`, `/admin/*`, `/admin/bookings/:id`,
`/admin/customers/:id`) could not be crawled — the published site requires a
session to render them. Those pages are served by the PHP scaffold equivalents
already in `public/` (`account.php`, `booking.php`, etc.).

## Run locally

    cd public && php -S 127.0.0.1:8000 index.php

Open <http://127.0.0.1:8000/>.

## Backend

`includes/` and `schema.sql` come unchanged from the previous PHP scaffold:
MySQL + PDO, CSRF-protected forms, password-reset flow, booking status events.
Run `schema.sql` then `migrations/*.sql` against your MySQL instance and edit
`includes/config.php`.

## Caveats

- The home page's booking form is React-driven (Tailwind/shadcn checkboxes
  rendered as `<button role="checkbox">`). Without the JS bundle running,
  selection is non-interactive. The bundle is shipped verbatim under
  `public/assets/*.js` — but its `_serverFn` HTTP calls point at TanStack
  Start endpoints that do **not** exist in this PHP project. If you need
  the interactive form working end-to-end via PHP, use `public/book.php`
  (the scaffold form) which posts to PHP directly.
- The `auth.html` snapshot's form is wired to `POST /auth` in `index.php`,
  which calls `login()` / `signup()` from `includes/auth.php`.

## TanStack `_serverFn` endpoints

The bundled React app calls hashed RPC URLs like `/_serverFn/<sha256>`. These
are now routed through `public/_serverfn.php` which decodes the seroval-encoded
POST body via `includes/seroval.php` and dispatches by ID. Mapped functions:

| ID prefix     | Method | Function              | Status                                |
|---------------|--------|-----------------------|---------------------------------------|
| d5d1516d…     | POST   | createBooking         | Implemented — writes to `bookings`    |
| 9c074d15…     | POST   | getBookingPdfUrl      | Returns `/booking.php?id=…&print=1`   |
| 002f2d96…     | POST   | getBookingReceiptUrl  | Returns `/booking.php?id=…&receipt=1` |
| 58001628…     | GET    | getCurrentRole        | Implemented from `user_roles`         |
| 3532c04f… +6  | mixed  | admin* / dashboard    | 501 — use the PHP admin pages         |

The `/auth` route now redirects to `/login.php`. The captured React auth page
talked directly to a hosted Supabase Auth URL from the browser, which the PHP
backend can't intercept.
