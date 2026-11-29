# Deployment — payment reconciliation and gate-pass release

This package contains the automatic Paystack reconciliation safety net, the
payment health cards on the admin dashboard, and the gate-pass fixes: the public
`/t/{code}` page now shows the admissions actually recorded for the booking,
group tickets include one bonus adult per ticket, check-in works through Inertia,
and each booking gets its own QR image.

**No database migration is required for this release.**

## What is included

- `app/Console/Commands/ReconcilePendingPayments.php` — new `payments:reconcile` command
- `app/Console/Commands/DiagnosePayment.php` — new read-only `payments:diagnose` command
- `app/Http/Controllers/PaymentManagementController.php` — recovers references with no local payment row
- `routes/console.php` — schedules reconciliation every five minutes
- `app/Http/Controllers/PagesController.php` — dashboard payment stats; gate page shows recorded admissions; check-in redirects through Inertia
- `app/Models/Booking.php` — check-in fields are fillable so check-in persists
- `app/Services/QrTicketMailer.php` — one QR file per booking code, so a repeat buyer no longer overwrites an older email
- `app/Mail/QrCode.php` + `resources/views/mail/qr-code.blade.php` — QR embedded in the email body only, no attachment
- `routes/web.php` — correct `PagesController` import so `/dashboard/check-in/{code}` resolves
- `resources/js/Pages/Dashboard.tsx` — payment cards (already compiled into `public/build`)
- `resources/js/Pages/TicketVerify.tsx` — gate page shows total admissions and bonus breakdown
- `docs/admin-payments.md` — recovery and gate-page documentation
- `vendor/` — included, so Composer is **not** required on the server
- `public/build/` — included, so `npm run build` is **not** required on the server

The **root of this zip is the application root**: `artisan`, `app/`, `vendor/`,
`public/` and so on sit directly at the top. There is no wrapper folder.

## Do not upload `.env`

This archive intentionally excludes `.env`. Keep the `.env` that is already on
the server. It holds the live database, Paystack and mail credentials.

If you need a reference, compare the server `.env` against `.env.example`. Never
paste real secrets into this file or into source control.

## Upload (Namecheap cPanel)

1. Back up the current application folder first (or at least `app/`, `routes/`,
   `resources/` and `public/build/`).
2. In cPanel File Manager, open the directory that **currently contains
   `artisan`** (the Laravel application root). This is not necessarily
   `public_html` — only use `public_html` if `artisan` already lives there.
3. Upload the zip into that directory and choose **Extract**. The archive
   overwrites `app/`, `routes/`, `resources/`, `public/build/`, `vendor/` and the
   other application files.
4. Keep the existing `.env`, uploaded files in `storage/app/` and the existing
   `public/images` content. The archive ships an empty `storage/` skeleton; do
   not delete files already on the server.
5. Make sure these are writable by PHP (usually `755`, sometimes `775`):
   - `storage/`
   - `storage/framework/`
   - `storage/logs/`
   - `bootstrap/cache/`
6. The web document root must point at `public/`. If it already does, nothing
   changes.

## Clear cached config/routes/views

The archive does not include `bootstrap/cache/*.php`, but the **server may still
have old cached files**. Run one of these:

```bash
php artisan optimize:clear
```

If you have no terminal access, delete these files through cPanel File Manager:

- `bootstrap/cache/config.php`
- `bootstrap/cache/routes-v7.php`
- `bootstrap/cache/events.php`
- everything inside `storage/framework/views/`

## Set up the cron job (required)

The reconciliation command only runs automatically if Laravel's scheduler is
called every minute. In cPanel → **Cron Jobs**, add:

```cron
* * * * * cd /home/USERNAME/path/to/app && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Replace the path with the real application directory (the one containing
`artisan`) and the PHP binary with the one cPanel provides (check "Select PHP
Version" for the binary path). The command must be able to write to
`storage/logs/`.

If you have SSH, confirm the schedule is registered:

```bash
php artisan schedule:list
```

You should see `payments:reconcile` with a `*/5` expression.

## Test the reconciliation (do this before trusting it)

Run from the application directory.

1. List candidates without contacting Paystack:

```bash
php artisan payments:reconcile --dry-run
```

2. Check a small batch (this calls Paystack and issues any missing QR):

```bash
php artisan payments:reconcile --days=7 --limit=10
```

3. Inspect a reference without changing anything (prints the local row or "no
   row", Paystack's answer, the recovered buyer, tickets and expected amount):

```bash
php artisan payments:diagnose FF2026_xxxxxxxxxx
```

4. Reconcile one known missing payment by its reference. This works even if the
   reference is older than the `--days` window **and even if no local payment
   row was ever stored** — the buyer is recovered from Paystack metadata and
   matched against the stored tickets:

```bash
php artisan payments:reconcile --reference=FF2026_xxxxxxxxxx
```

5. In the admin dashboard:

- **Payments** → the reference should now be `paid`.
- A confirmed buyer booking should exist with a code.
- The QR email column should show a send time.
- The main **Dashboard** cards should show successful payments, revenue,
  pending attempts and "Paid, QR not emailed".

6. Open the public gate page for a known booking (for example
   `https://your-domain/t/0004`). It should show the admissions recorded for that
   booking (two Standard tickets show **2 people**, not **1 person**). Sign in as
   the admin and press **Check In Guest**; the page should reload with a success
   message and then show the check-in time.

7. Check the buyer's inbox for the QR email. The QR should appear inside the
   email body; there should be no separate PNG attachment.

## Manual fallback

If a payment still does not reconcile, use **Payments → Reconcile a payment**
and enter the Paystack reference. The dashboard now contacts Paystack first, so
it can recover a reference that has no local `payments` row. It will only issue
a ticket after Paystack confirms the reference, buyer, amount and currency.

## Rollback

Restore the backed-up `app/`, `routes/`, `resources/` and `public/build/`
folders, then run `php artisan optimize:clear`. No database changes were made.
