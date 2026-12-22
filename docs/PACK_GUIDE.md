# Company pack guide

A **company pack** is a folder that makes the application yours. Start from `packs/_skeleton` (minimal) or
`packs/demo` (fictional, complete). Keep yours private: `packs/*` is git-ignored here.

```
packs/my-company/
├── pack.yaml          required
├── departments.yaml   teams; must include the ones flow.yaml names
├── categories.yaml    optional
├── flow.yaml          optional: who signs
├── people.csv         at least one administrator on a new installation
└── branding/logo.svg
```

```bash
php artisan pack:install packs/my-company --validate-only   # lists every problem, changes nothing
php artisan pack:install packs/my-company                   # installs or updates
```

A zipped folder can be uploaded on the first-run screen or in **Admin → Settings**. Installing again updates by key
and deletes no requests.

## pack.yaml

| Key | Meaning |
| --- | --- |
| `slug`, `company.name`, `locales` | Required. |
| `company.legal_name`, `company.letterhead` | Footer; the lines printed at the top right of the PDF. |
| `company.contact_email`, `company.privacy_contact`, `company.frameworks` | Help address, DPO, footer line. |
| `default_locale`, `timezone` | `el` or `en`; defaults to `Europe/Athens`. |
| `branding.logo`, `favicon`, `font`, `colors.light/dark` | As in the other apps of the family. Emails show only PNG/JPG logos. |
| `currency` | Default `EUR`. One currency. |
| `vat_rates` | Percentages offered on invoices; the first is the default. |
| `numbering.format`, `numbering.start` | e.g. `"{year}-{seq:3}"` (restarts each year) or `"{seq:3}"` (never restarts). `start` continues your paper numbering. |
| `payment_methods` | List of `{ key, name }`. |
| `retention` | See [PRIVACY.md](PRIVACY.md). |

## categories.yaml

`key`, `name`, and optionally `code` (accounting account, in the export), `limit` (per request; going over asks for a
reason, it does not block), `quote_required` (a purchase needs a quote attached).

## flow.yaml

```yaml
steps:
  - { key: manager, name: { el: "Προϊστάμενος Τμήματος", en: "Department manager" }, approver: department_lead }
  - { key: procurement, name: { el: "Προμήθειες", en: "Procurement" }, approver: "department:procurement" }
  - { key: management, name: { el: "Διοίκηση", en: "Management" }, approver: "department:management" }
ordering_department: procurement
```

- `approver`: `department_lead` (the lead of the request's department) or `department:<key>` (any one member).
- A step may apply only to some requests: `types: [purchase]`, `categories: [it]`, `min_amount: 1000`.
- A step whose only possible signer is the requester is skipped and shown as such. At least one other person must sign.
- `ordering_department` sees every submitted request and marks purchases as ordered and received.
- A change applies to requests submitted afterwards.

## people.csv

`name,email,role,departments,job_title,password`. Roles: `member` (default), `finance`, `auditor`, `admin`.
Departments are keys separated by `;`; a trailing `*` marks the manager. `password` is only for local sign-in.
