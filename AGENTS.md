# AGENT INSTRUCTIONS: TICKET, FORM, & API MODERNIZATION

This file is the source of truth for any agent working on the ticket purchase flow, checkout form, and payment tracking API in this repository. Read it fully before editing code. If a requirement conflicts with the current code, document the conflict instead of silently changing business logic.

---

## Project Architecture & Tech Stack

- **Backend:** Laravel 11 (PHP 8.3), SQLite database (`database/database.sqlite`).
- **Frontend:** Inertia.js with **React + TypeScript** (`.tsx`) in `resources/js/Pages/`.
- **Styling:** Tailwind CSS 3.
- **Payment Gateway:** Paystack, initialized and verified in `app/Http/Controllers/PaymentController.php`.
- **Build tooling:** Vite 5. TypeScript is checked by `npm run build`.

### Key files (verified in this repository)

| Concern | File |
| --- | --- |
| Ticket selection page | `resources/js/Pages/Ticket.tsx` |
| Checkout form fields | `resources/js/Components/CheckoutForm.tsx` |
| "Reserve" page (currently a contact/phone page) | `resources/js/Pages/Reserve.tsx` |
| Ticket page controller | `app/Http/Controllers/PagesController.php` (`tickets()`) |
| Booking + Paystack logic | `app/Http/Controllers/PaymentController.php` (`init`, `verify`) |
| Web routes | `routes/web.php` |
| API routes | `routes/api.php` |
| Paystack config | `config/paystack.php` |
| Models | `app/Models/{Category,Booking,Booker,Payment,Ticket,Invitee}.php` |

> The checkout UI currently lives **inside `Ticket.tsx`** and posts directly to `/bookings`. `Reserve.tsx` is not a checkout page today; it displays reservation phone numbers. Treat `Ticket.tsx` + `CheckoutForm.tsx` as the "equivalent" checkout surface unless the product owner explicitly asks to move checkout to `/reserve`.

---

## Existing Database Schema & Models

### `categories`
`id`, `name`, `amount`, `image`, `created_at`, `updated_at`, `description`, `admits`, `capacity`, `is_active`, `event`, `slug`, `sort_order`

- `amount` is stored in **major currency units (NGN)**, not kobo.
- `image` values currently look like `images/2026/tickets/standard.jpg`; that directory is empty in this checkout. Use a graceful fallback (for example `images/standard.jpg`, `images/group3.jpg`, `images/group5.jpg`, then a placeholder) instead of hardcoding a broken path.
- `PagesController@tickets` filters `is_active = true` and `event = 'ff'`.

### `bookers`
`id`, `name`, `email`, `phone`, `confirmed`, `created_at`, `updated_at`, `is_buyer`

### `bookings`
`id`, `code`, `confirmed`, `booker_id`, `category_id`, `created_at`, `updated_at`, `payment_id`, `quantity`, `status`, `checked_in_at`, `checked_in_by`, `qr_path`

### `payments`
`id`, `tx_id`, `tx_ref`, `amount`, `booker_id`, `created_at`, `updated_at`, `status`, `currency`, `amount_minor`, `expected_amount_minor`, `paid_at`, `channel`, `metadata`, `notified_at`

- `payments.amount` is in **major units**. `amount_minor` / `expected_amount_minor` are in **kobo**.
- Existing `payments.status` values are `paid`, `failed`, and potentially `pending`. Normalize `paid` → `success` in API responses; do not rename stored values.
- `payments.booker_id` links to `bookers`. Multiple `bookings` rows can share one `payment_id`.

### Other tables
- `tickets`: `id`, `total`, `booker_id`, `category_id`, `payment_id`, timestamps.
- `invitees`: `id`, `booker_id`, `inviter_id`, timestamps.

### Relationships
- `Booking belongsTo Booker`, `Booking belongsTo Category`, `Category hasMany Booking`.
- `Booker hasMany Ticket`.
- `Payment` currently has **no** `booker()` / `bookings()` relation; adding one is safe and additive.

> **Schema drift warning:** the migration files under `database/migrations/` do not contain all columns present in the live SQLite database (for example `payments.status`, `bookings.payment_id`, `categories.description`). Always inspect the real database before writing migrations:
> `php artisan db:table payments`
> **Never** run `migrate:fresh`, `db:wipe`, or seeders against the existing database. Do not edit `database/database.sqlite` by hand.

---

## Scope of Work (3 Core Tasks)

### Task 1: Fix Frontend Crash & Modernize Ticket Page (`Ticket.tsx`)

**Fix:**
- Inspect the props received from `PagesController@tickets`: `status`, `categories`, `bookings`, `event`.
- `Ticket.tsx` currently destructures only `{ categories = [], bookings = [] }` and ignores `event`. Any access to `event.images`, `event.venue`, `event.title`, or `event.faqs` must be guarded with safe defaults. `event` currently has the shape:
  ```ts
  { venue: 'Lagos', title: 'FamilyFunFiesta', images: ['images/banner.jpg'], faqs: [] }
  ```
- Fix the state mutation during render: `getTicket(item)` currently calls `setTickets` from inside the render body. Replace it with derived lookup helpers and initialize ticket state once (for example in `useEffect` or a lazy initializer). Avoid React "Cannot update a component while rendering" warnings and render loops.
- Guard against missing/empty `categories`, missing images, missing `bookings`, and `undefined` numeric values. Never render `NaN` or `undefined` prices.
- Keep the existing single-ticket-type-per-order rule unless the product owner confirms otherwise. The backend supports multiple ticket rows, but this is current business behaviour.

**Redesign:**
- Update the ticket selection layout with Tailwind CSS to match the provided category pictures and event logo.
- Use a responsive card/grid layout rather than the current full-width stacked cards.
- Clean up: ticket cards, tier name, price, description badges (`description`, `admits`, `capacity`), category image with fallback, quantity selector, subtotal, sold-out state, and continue CTA.
- Quantity controls must be real `<button type="button">` elements with `aria-label`s, disabled states, and keyboard/focus styles. Do not use clickable `<i>` icons as the only control.
- Show total quantity and grand total in a sticky summary (desktop) or bottom summary (mobile).
- Keep `event.title` / `event.venue` in the hero if available, with safe fallbacks.
- Do not remove the `/reserve` contact page unless explicitly asked.

### Task 2: Redesign Ticket Buyer Form / Checkout (`Ticket.tsx` + `CheckoutForm.tsx`)

**Redesign:**
- Build a sleek, modern, user-friendly checkout form for buyer details: first name, last name, email, phone, and any custom fields already supported by the backend. Keep invitee fields (`name`, `email`) if the invitee flow is enabled.
- Include an order summary beside/below the form: selected tier(s), quantity, unit price, subtotal, total, and event name.
- Provide inline validation messages from Inertia `errors`, loading/disabled states while `processing`, and a clear back/edit-tickets action.
- Make it fully responsive and accessible: labels, `autocomplete`, input types (`email`, `tel`), error `aria-describedby`, and visible focus states.

**Integration (must preserve):**
- Continue posting through Inertia `useForm` to `POST /bookings` → `PaymentController@init`; the server redirects to Paystack via `Inertia::location(...)`.
- Preserve the existing payload contract:
  ```ts
  {
    firstname: string,
    lastname: string,
    email: string,
    phone: string,
    quantity: number,          // total tickets
    category_id: string,       // currently present in the form state
    tickets: Array<{ total: number, model: { id: number, amount: number, ... } }>,
    amount: number,            // integer, major units (NGN)
    coupon: string,
    invitees: Array<{ name: string, email: string }>
  }
  ```
- `amount` is validated as `integer|min:10`; calculate with `Math.round(sum(total × model.amount))`.
- Keep CSRF/XSRF handling in Inertia; do not replace the booking post with raw `fetch`/`axios`.
- Display backend error-bag messages with toasts or inline errors. Do not swallow errors silently.
- Do **not** change the `/bookings` route, its name, or `PaymentController@init`'s validation/payment behaviour.

### Task 3: Build Secure Paystack Payment Tracking API Endpoint

**Endpoint:** `GET /api/v1/payments/track` in `routes/api.php`.

**Functionality:**
- Accept a Paystack reference as a query parameter, e.g. `GET /api/v1/payments/track?reference=FF2026_xxxxxxxxxx`.
- Query `payments` by `tx_ref`, and eager-load the related booker and bookings.
- Return a clean, structured JSON response:
  ```json
  {
    "success": true,
    "data": {
      "status": "success",
      "raw_status": "paid",
      "reference": "FF2026_xxxxxxxxxx",
      "amount": 15000,
      "amount_minor": 1500000,
      "currency": "NGN",
      "customer": {
        "name": "Ada Obi",
        "email": "ada@example.com",
        "phone": "+2348012345678"
      },
      "bookings": [
        {
          "code": "FF26-ZMPZY9",
          "category": "Standard",
          "quantity": 1,
          "status": "valid"
        }
      ],
      "paid_at": "2026-10-25T12:31:10+01:00",
      "created_at": "2026-10-25T12:31:09+01:00",
      "updated_at": "2026-10-25T12:31:10+01:00"
    }
  }
  ```
- Normalize statuses as: `paid` → `success`, `failed` → `failed`, `pending`/missing → `pending`, and unknown stored values passed through as-is in `raw_status` only.
- Return `404` with a JSON error for an unknown reference, `422` for a missing/invalid reference, and `401` for missing/invalid credentials.
- Use API Resources or a dedicated controller (`PaymentTrackingController`) — do not add tracking logic to `PaymentController`'s payment methods.
- Consider `->middleware('throttle:60,1')` and pagination/limits on `bookings` only if needed; never return the whole table.

**Security:**
- Protect the endpoint with a bearer token or API key check, e.g. `Authorization: Bearer <token>`.
- Read the expected value from config/env (`PAYMENTS_TRACKING_KEY`), not from a hardcoded string. Add it to `config/services.php` and `.env.example`; never commit a real secret to `.env`.
- Compare tokens with `hash_equals()` and return JSON `401` responses. Do not leak whether the reference exists when unauthenticated.
- Never log tokens or full customer records. Do not expose `tx_id`, `metadata`, or internal IDs in the response unless required.

**Existing API route:** `routes/api.php` already contains `GET api/payments/verify/{id}` pointing at `PaymentController@verify`. Leave it intact unless separately instructed; add the new route alongside it. Note there is currently **no Paystack webhook handler** in this repository, despite occasional references to one — do not invent webhook behaviour in this task.

---

## Strict Constraints

1. **Do NOT touch or break** existing Paystack payment initialization, verification, or webhook handling logic in `PaymentController`. Do not modify `createPayment`, `init`, `verify`, `sendTickets`, or `genCode` unless the task explicitly requires it.
2. **Preserve database columns and relationships** so existing backend reports, exports (`BookersExport`), dashboard stats, and QR/email flows continue to work seamlessly. No renames, drops, or destructive migrations. Additive changes only, and inspect the live schema first.
3. **Follow Laravel & Inertia best practices** for clean, maintainable code:
   - Controllers stay thin; use Form Requests/Resources where they reduce duplication.
   - Validate all API input; never interpolate user input into SQL.
   - TypeScript for new/changed React code; avoid adding new `any`.
   - Reuse existing components and Tailwind conventions; run `vendor/bin/pint` on PHP changes.
4. **No secrets in source.** Do not print `.env` values, API keys, Paystack keys, or tokens in logs or responses.
5. **Preserve existing behaviour by default.** If a redesign would change the single-tier rule, the `/reserve` page, or the booking payload, stop and ask rather than guessing.
6. **No database resets.** Do not run `migrate:fresh`, `db:wipe`, or destructive seeders against the existing SQLite database.

---

## Verification Checklist

Run from the repository root. If `php` is not on `PATH` in this environment, use `C:\laragon\bin\php\php-8.3.36-Win32-vs16-x64\php.exe`.

```powershell
# Backend
php artisan route:list --path=api
php artisan test
vendor/bin/pint --test

# Frontend (includes tsc)
npm run build

# Inspect real schema before any migration
php artisan db:table payments
php artisan db:table bookings
```

**Definition of done:**
- Ticket page renders without console errors when `event`, `categories`, `bookings`, or images are missing/empty.
- Checkout validates required fields, shows server errors, posts to `/bookings`, and reaches Paystack checkout.
- New API endpoint returns `401` without a valid bearer token, `200` with one, `404` for an unknown reference, and normalized statuses/amounts/customer data.
- `npm run build` and the test suite pass.
- No changes to existing payment verification behaviour or existing database columns/relationships.
