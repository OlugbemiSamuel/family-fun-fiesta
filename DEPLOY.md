# Deployment — per-ticket QR/PDF, attendee toggle, accreditation

This release changes how tickets are issued (one QR + one PDF page per
admission), adds the optional per-attendee details step at checkout, and adds the
staff-only `/accreditation` page.

**One database migration is required.** It only **adds nullable columns** to
`bookings`; no existing column, row or relationship is changed or removed.

## What is in the package

| File | Purpose |
| --- | --- |
| `app/Services/QrTicketMailer.php` | QR PNG + per-ticket PDF generation, attendee routing |
| `app/Mail/QrTicket.php` | Ticket email with PDF attachments |
| `resources/views/pdf/ticket.blade.php` | PDF layout, `Ticket N of Group M` |
| `resources/views/mail/qr-code.blade.php` | Email body copy |
| `app/Http/Controllers/PaymentController.php` | One booking row per ticket unit |
| `app/Http/Controllers/AccreditationController.php` | Staff search + check-in |
| `resources/js/Pages/Accreditation.tsx` | Scanner, search, recent check-ins |
| `resources/js/Pages/Ticket.tsx` | Checkout + attendee toggle |
| `resources/js/Pages/TicketVerify.tsx` | Gate modal + already-checked-in state |
| `database/migrations/2026_11_29_000001_add_per_ticket_booking_columns.php` | **New columns** |
| `public/build/` | **Compiled frontend — included, do not delete** |
| `vendor/` | Not in the app zip; use `family-fun-fiesta-vendor-*.zip` |

Root of the app zip is the application root (`artisan`, `app/`, `public/`, ...).
There is no wrapper folder.

## 1. Upload

1. Back up `app/`, `routes/`, `resources/`, `database/migrations/` and
   `public/build/` first.
2. Open the folder that currently contains `artisan` in cPanel File Manager.
3. Upload `family-fun-fiesta-app-*.zip` there and **Extract** (overwrite).
4. Upload `family-fun-fiesta-vendor-*.zip` and extract it in the same folder, so
   `vendor/` is refreshed. This is required: the new PDF tickets use `dompdf`,
   which older `vendor/` folders do not contain.
5. Keep the existing `.env`, `storage/app/` files and `public/images` content.

**Do not upload `.env`.** The zip excludes it on purpose.

## 2. Remove the old `public/tickets` folder

Earlier builds wrote PDFs into `public/tickets/`. On Apache that real folder
shadows the `/tickets` route and returns **403 Forbidden**. If
`public/tickets/` exists on the server, delete or rename it. This release writes
PDFs to `storage/app/tickets/` instead, so the problem cannot come back.

## 3. Run the migration

Preferred (additive only, safe to run on live data):

```bash
php artisan migrate --force
```

No terminal? Run this once in phpMyAdmin **SQL** tab instead:

```sql
ALTER TABLE bookings
  ADD COLUMN order_id VARCHAR(255) NULL AFTER code,
  ADD COLUMN ticket_number SMALLINT UNSIGNED NULL AFTER order_id,
  ADD COLUMN group_label VARCHAR(255) NULL AFTER ticket_number,
  ADD COLUMN attendee_name VARCHAR(255) NULL AFTER group_label,
  ADD COLUMN attendee_email VARCHAR(255) NULL AFTER attendee_name,
  ADD COLUMN notified_at TIMESTAMP NULL AFTER attendee_email;
```

then record the migration so Laravel does not try to run it again:

```sql
INSERT INTO migrations (migration, batch)
SELECT '2026_11_29_000001_add_per_ticket_booking_columns', MAX(batch) + 1 FROM migrations;
```

Existing bookings keep working. Old rows simply have `NULL` in the new columns
and their QR still opens `/t/{code}`.

## 4. Clear caches

```bash
php artisan optimize:clear
```

No terminal? Delete via File Manager:

- `bootstrap/cache/config.php`
- `bootstrap/cache/routes-v7.php`
- `bootstrap/cache/events.php`
- everything inside `storage/framework/views/`

## 5. Permissions

Writable by PHP (`755`, sometimes `775`):

- `storage/`
- `storage/app/`
- `storage/framework/`
- `storage/logs/`
- `bootstrap/cache/`

## 6. `.env` additions

Add these to the server `.env` (keep existing values):

```env
PAYMENTS_TRACKING_KEY=some-long-random-string
ADMIN_EMAIL=your-admin-email@example.com
```

`PAYMENTS_TRACKING_KEY` is the bearer token for
`GET /api/v1/payments/track?reference=...`. `ADMIN_EMAIL` is the account allowed
into `/accreditation`.

## 7. Verify

1. `https://your-domain/tickets` loads the new card layout, with the "Send
   tickets to each attendee" toggle under the buyer fields.
2. Pick Group of 3 → total QRs should read **4**; Group of 5 → **6**; Standard
   → **1**.
3. Complete a test payment. One email arrives with a multi-page PDF
   (`Ticket 1 of Group 1`, `Ticket 2 of Group 1`, ...).
4. With the attendee toggle on, each attendee gets their own email and the buyer
   does not get a summary email.
5. Open `/accreditation` as the admin: search a buyer, open a ticket, press
   **Verify**. Press it again — it must show "Already checked in" on a red
   background with the button disabled.
6. `curl -H "Authorization: Bearer <PAYMENTS_TRACKING_KEY>" \
   "https://your-domain/api/v1/payments/track?reference=FF2026_xxx"`

## Rollback

Restore the backed-up folders, then `php artisan optimize:clear`. The new
`bookings` columns are nullable and harmless to leave in place — nothing else
reads the database differently if you roll back the code.

## Cron (unchanged)

```cron
* * * * * cd /home/USERNAME/path/to/app && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```
