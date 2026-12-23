# pur-chas-ees

**Purchase and expense requests, signed online.** Two forms for two purposes: **ask before you buy** (department
manager → Procurement → Management) and **get back what you paid yourself** (department manager → HR manager → back
to you). The invoice or receipt is kept with the request and accounting gets an export. Each company runs it with its
own logo, departments, fields, lists and approval steps, changed in **Admin** or shipped as a **company pack**.

[Ελληνικά](README.el.md) · [Company pack guide](docs/PACK_GUIDE.md) · [Privacy (GDPR)](docs/PRIVACY.md) ·
[Security](SECURITY.md) · [Contributing](CONTRIBUTING.md)

## What it does

- **Two forms, each with its own chain:** a purchase request and an "I paid for something" claim, offered as two
  explained cards on the home page.
- **Forms you can change (Admin → Forms):** titles; rename, hide, require and reorder fields; add your own (text,
  long text, number, date, drop-down, yes/no; drop-downs can list your departments); the signing steps and who signs
  them. Requests already sent keep what they were asked and signed with.
- **Lists you can change (Admin → Lists):** categories with account codes and limits, payment methods, return methods
  (cash, with the salary), VAT rates. Departments are under **Admin → Departments**.
- **VAT where the paper has it:** with an invoice, prices are without VAT and VAT has its own row; with a retail
  receipt there is only the price paid.
- **Signing in order:** each signer can approve, return for changes or reject. Nobody signs their own request; if
  nobody else in the chain could, Management signs. A substitute can sign during holidays.
- **Status flows back:** the requester and everyone who already signed are told of each step, in the app and by
  email (Outlook, through Microsoft Graph). Approvers are reminded after a day.
- **After approval:** purchases go ordered → received → invoice attached → closed. A reimbursement comes back to the
  requester, who confirms the money arrived (the HR manager or Finance can record it too).
- **PDF** laid out like the paper form, with the company's letterhead and the signatures.
- **Export for accounting:** Excel plus a zip of the documents, in numbered batches.
- **Microsoft Entra ID** sign-in and nightly directory sync, roles, English and Greek, light and dark.
- **Evidence and privacy:** append-only hash-chained audit trail without names or emails, retention periods,
  `/me/data` and `/privacy`.

Not in this version: OCR, company cards, payments, currency conversion, myDATA, ERP posting, alerts in the Hub.

## Try it

PHP 8.3+ with `intl`, `zip`, `xml`, `gd`, `exif`, `mbstring`, `fileinfo`, `pdo_sqlite` (or `pdo_mysql`);
Composer; Node 20+.

```bash
composer install && npm install && npm run build
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan pack:install packs/demo
php artisan serve
```

Open http://localhost:8000. Demo accounts, password `password`, all `@helios-foods.example`:

| Sign in as | Is |
| --- | --- |
| `operator` | an employee in Production |
| `production` | the Production manager (first signature) |
| `procurement` | Procurement (second for purchases; marks orders) |
| `director` | Management (third) |
| `hr` | the HR manager (second signature of reimbursements) |
| `finance` | closes purchases, exports |
| `admin`, `auditor` | administrator, read-only auditor |

The demo company and every person in it are fictional.

## Production

1. Make your pack: copy `packs/_skeleton`, fill it in ([guide](docs/PACK_GUIDE.md)), keep it private, then
   `php artisan pack:install packs/<your-company>`.
2. In the Entra admin centre register a **new app**: redirect URI (Web) `<APP_URL>/auth/microsoft/callback`, a client
   secret, delegated `User.Read`. Put `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET` and `MICROSOFT_TENANT_ID` in
   `.env`, and set `ENABLE_LOCAL_AUTH=false` once it works.
3. Email: `MAIL_MAILER=graph`, `MAIL_FROM_ADDRESS=<one shared mailbox>`. Restrict the app to that mailbox with
   Exchange Online *RBAC for Applications* (never grant `Mail.Send` for the whole organisation). Then
   **Admin → Settings**: send a test and turn sending on.
4. Directory sync (optional): the Graph application permission `User.Read.All`, then **Admin → Settings**.
5. Run the scheduler every minute (`php artisan schedule:run`): reminders, retention, directory sync.
6. Serve over HTTPS (`APP_URL`, `FORCE_HTTPS=true`). With Docker: `docker compose up -d --build`.
7. Back up the database **and** `storage/app/` together: the invoices and receipts are in the latter.

**Before people use it:** in **Admin**, every department needs a manager ("Lead"), including HR, and the Procurement
and Management departments need members. **Admin → Overview** lists what is missing.

**In the Hub:** change the *Expense requests* tile from "coming soon" to a link to this app's address.

## Tech

Laravel 13, PHP 8.3, Blade with Alpine.js, Tailwind CSS 4, Dompdf, PhpSpreadsheet, Laravel Socialite.
Everything is bundled; nothing is loaded from a CDN.

## License

[Apache License 2.0](LICENSE). See [NOTICE](NOTICE).
