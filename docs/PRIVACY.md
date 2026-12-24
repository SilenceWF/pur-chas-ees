# Privacy and personal data

Not legal advice. The company is the controller; its DPO and accountant decide the legal bases and periods.

## What is kept

Name, work email, job title, departments; requests made and signed, with comments; attached quotes, invoices and
receipts; notifications; an audit trail with user numbers, record numbers and shortened IP addresses.
No bank details. Tell people not to attach documents that reveal health or other sensitive data, and do not add
form fields that ask for it: a company's own fields are stored, exported and printed with the request.
The HR manager sees the reimbursements they sign and pay; Procurement sees purchases, not reimbursements.

## Periods (`retention:` in pack.yaml)

| Key | Default | What goes |
| --- | --- | --- |
| `draft_days` | 90 | Drafts never submitted |
| `rejected_months` | 12 | Rejected, returned, withdrawn or cancelled requests, with their files |
| `accounting_years` | 6 | Closed and paid requests with their files, counted from the start of the year |
| `notification_days` | 90 | Notifications |
| `leaver_months` | 12 (`0` = never) | Deactivated people are anonymised, once no kept record names them |

`php artisan privacy:prune` applies them nightly. Greek Law 4308/2014 art. 7 is reported by secondary sources as at
least five years, longer in some cases: **have the accountant confirm**, and whether scanned documents are enough.
Approved requests not yet closed or paid are never deleted automatically. Backups keep deleted data until they expire.

## Requests from people

- **Access and portability:** *My profile → Download my data*.
- **Erasure:** deactivate the person; records the law requires keep their name until their period ends.
