# Company pack guide

A **company pack** is a folder that makes the application yours. Start from `packs/_skeleton` (minimal) or
`packs/demo` (fictional, complete). Keep yours private: `packs/*` is git-ignored here.

```
packs/my-company/
├── pack.yaml          required
├── departments.yaml   teams; must include the ones flow.yaml names
├── categories.yaml    optional
├── flow.yaml          optional: who signs
├── forms.yaml         optional: what the two forms ask
├── people.csv         at least one administrator on a new installation
└── branding/logo.svg
```

```bash
php artisan pack:install packs/my-company --validate-only   # lists every problem, changes nothing
php artisan pack:install packs/my-company                   # installs or updates
```

A zipped folder can be uploaded on the first-run screen or in **Admin → Settings**. Installing again updates by key
and deletes no requests. **What an admin changed under Admin → Forms or Admin → Lists is kept**, not overwritten by the pack
(a form's *Reset to standard* hands it back to the pack).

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
| `payment_methods`, `return_methods` | Lists of `{ key, name }`. Return methods default to cash and salary. |
| `retention` | See [PRIVACY.md](PRIVACY.md). |

## categories.yaml

`key`, `name`, and optionally `code` (accounting account, in the export), `limit` (per request; going over asks for a
reason, it does not block), `quote_required` (a purchase needs a quote attached).

## flow.yaml

```yaml
purchase:
  - { key: manager, name: { el: "Προϊστάμενος Τμήματος", en: "Department manager" }, approver: department_lead }
  - { key: procurement, name: { el: "Προμήθειες", en: "Procurement" }, approver: "department:procurement" }
  - { key: management, name: { el: "Διοίκηση", en: "Management" }, approver: "department:management" }
reimbursement:
  - { key: manager, name: { el: "Προϊστάμενος Τμήματος", en: "Department manager" }, approver: department_lead }
  - { key: hr, name: { el: "Διευθυντής HR", en: "HR Manager" }, approver: "lead:hr" }
ordering_department: procurement
payout_department: hr
fallback: "department:management"
```

- `approver`: `department_lead` (the lead of the requester's own department), `lead:<key>` (the lead of that department) or
  `department:<key>` (any one member).
- A step may apply only to some requests: `categories: [it]`, `min_amount: 1000`.
- A step whose only possible signer is the requester is skipped and shown as such. If that leaves no step, `fallback`
  signs.
- `ordering_department` sees submitted purchases and marks them ordered and received. The lead of
  `payout_department` sees approved reimbursements and marks them paid; so can the requester and Finance.
- A change applies to requests submitted afterwards.

## forms.yaml

Name only what differs from the standard forms.

```yaml
purchase:
  title: { el: "Αίτηση υλικών", en: "Materials request" }
  columns: { monthly_consumption: false }
  fields:                     # in the order to show them; standard fields not listed follow
    - { key: supplier, label: { el: "Προμηθευτής ή κατάστημα", en: "Supplier or shop" } }
    - { key: notes, enabled: false }
    - { key: cost_centre, type: select, required: true, label: { el: "Κέντρο κόστους", en: "Cost centre" },
        options: [ { key: line1, name: { el: "Γραμμή 1", en: "Line 1" } } ] }
reimbursement:
  summary: { en: "Send the receipt and get your money back." }
```

Standard fields: `department`, `category`, `supplier`, `needed_by`, `justification`, `notes`, `payment_method`
(purchase), `return_method` (reimbursement). `department` and `supplier` cannot be switched off. `department` offers
every department with the person's own preselected (`own_only: true` offers only theirs); the requester's own manager
signs whichever is chosen. Field types: `text`, `textarea`,
`number`, `date`, `select` (with `options`, or `source: departments`), `checkbox`.

## people.csv

`name,email,role,departments,job_title,password`. Roles: `member` (default), `finance`, `auditor`, `admin`.
Departments are keys separated by `;`; a trailing `*` marks the manager. `password` is only for local sign-in.
