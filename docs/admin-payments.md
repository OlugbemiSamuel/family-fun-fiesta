# Admin payments and QR delivery

## Set up the administrator account

Configure `ADMIN_EMAIL` in the server's environment with the email address that should have admin access. Do not put an administrator password in `.env`.

From the application directory, clear cached configuration and run the setup command:

```powershell
php artisan config:clear
php artisan admin:setup
```

The command creates or resets the account for the configured email. It prompts for the administrator name and asks for a password twice without echoing it to the terminal. Passwords must be at least 12 characters. Sign in at `/login`; only the verified account matching `ADMIN_EMAIL` can access the dashboard and payment/customer records.

To change the administrator email, update `ADMIN_EMAIL` on the server and run the setup command again. The former email will no longer have dashboard access.

## Review a payment and resend a QR

Open **Payments** from the admin dashboard. Search by payment reference, customer name, or email, or filter by payment status. A resend is available only for a successful payment with an existing confirmed buyer booking. Resending uses that booking's existing code; it does not create another booking or QR identity. The QR image is embedded in the email body (no separate attachment), and the last accepted send time is shown on the payment.

If there is no linked booking, the dashboard will not invent one. Review the payment and booking records before taking any recovery action.

## Ticket admissions and the gate page

`bookings.quantity` stores the total admissions for that booking, not the category default:

- Standard × 2 → 2 admissions.
- Group of 3 × 1 → 3 guests + 1 bonus adult = 4.
- Group of 5 × 4 → 20 guests + 4 bonus adults = 24.

The public gate page at `/t/{code}` shows this recorded total, so staff scanning a QR see the same number as the payment dashboard even when they have no dashboard access. A second scan of an already-used code shows the check-in time instead of admitting the group again.

Each booking gets its own QR file at `public/qrcode/{email}/{booking-code}.png`. A repeat purchase from the same email therefore no longer overwrites the inline QR in an older email. Older booking codes remain valid.

## Configure email delivery

The development mailer is commonly configured as `MAIL_MAILER=log`; that writes messages to application logs instead of delivering them. QR sends are treated as failed in this mode. Configure the production mail transport using the mail provider's credentials in the server environment, then clear or rebuild Laravel's config cache as appropriate. Never place real mail credentials in source control or share them in support requests.

`payments.notified_at` records that Laravel accepted the email for sending; it is not a guarantee that the recipient's provider delivered it to the inbox.

## Automatic payment recovery (required)

A payment can succeed at Paystack while this application never records it: the buyer closes the browser before the callback runs, the callback JavaScript fails, or a webhook is missed. Relying on the webhook alone is not enough.

The `payments:reconcile` command is the safety net. Every run it:

1. finds **pending** payment attempts created in the last `--days` days (default 2);
2. finds **paid** payments whose QR email was never accepted (`notified_at` is null);
3. finds **paid** payments with no confirmed buyer booking;
4. re-verifies each reference directly against the Paystack API and, when Paystack confirms success, records the payment, creates the booking and sends the QR.

Because it talks to Paystack directly, it works even when no webhook arrives and the buyer never returns. Verification is idempotent, so repeated runs never create duplicate bookings or codes.

Run it manually:

```powershell
php artisan payments:reconcile --dry-run   # list what would be checked, no API calls
php artisan payments:reconcile             # check up to 25 payments
php artisan payments:reconcile --days=7 --limit=100
php artisan payments:reconcile --reference=FF2026_xxxxxxxxxx
```

## Recover a payment that has no local record

A successful Paystack payment can be missing from the local `payments` table
entirely, usually because an older build only stored the payment after the
callback ran. Both recovery paths now contact Paystack first and reconstruct the
buyer from the payment metadata, so they no longer refuse a reference just
because no local row exists.

Inspect a reference without changing anything:

```powershell
php artisan payments:diagnose FF2026_xxxxxxxxxx
```

This prints the local payment row (or "no row"), Paystack's status, amount and
currency, the buyer recovered from the metadata, the stored tickets, the
expected order amount and whether a confirmed buyer booking exists. It never
changes data and never prints the Paystack secret.

Then recover it:

```powershell
php artisan payments:reconcile --reference=FF2026_xxxxxxxxxx
```

The same check runs from **Payments → Reconcile a payment**. A ticket is only
issued when Paystack reports `success`, the reference matches, the buyer exists,
the amount equals the stored order (or, when no row exists, the stored tickets ×
category price) and the currency is `NGN`.

It is scheduled every five minutes in `routes/console.php`. **The schedule only runs if the server executes Laravel's scheduler.** Add this cron entry on the production server (replace the path and PHP binary):

```cron
* * * * * cd /path/to/app && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

On shared hosting use the host's "Cron Jobs" panel with the same command and a one-minute interval. Confirm the schedule is registered with:

```powershell
php artisan schedule:list
```

Without that cron entry the command exists but never runs automatically, and you are back to depending on the webhook and the buyer's browser.

## What the dashboard shows

The admin dashboard displays successful payment count, collected revenue, pending attempts from the last two days, and paid payments whose QR email has not been sent. Use **Payment management** to search a reference, reconcile it manually, or resend an existing QR.

