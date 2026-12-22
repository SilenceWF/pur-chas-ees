# pur-chas-ees: plan for the first version (proposal)

Status: proposal, nothing is built yet. It replaces a paper "material order request" form with an online request,
approvals and a record. In the Hub the tile stays **Expense requests / Αιτήματα δαπανών**.

## The request

A request asks for approval **before** something is bought.

| Field (as on the paper form) | In the app |
| --- | --- |
| Expense number | Given on submit, format set by the company pack (e.g. `001`, `2027-001`), never reused |
| Department | From the requester's departments |
| Request date, requester | Filled in by the app |
| Supplier | Typed, with suggestions from earlier requests |
| Desired delivery date | Date |
| Justification of need | Required |
| Agreed payment method | List from the pack |
| Notes | Free text |
| Lines: description, product code, quantity, unit price, monthly consumption, price | Line price and grand total are calculated; monthly consumption is optional |
| (not on the form) Category, attachments | Category drives limits and accounting code; attach the quote, later the invoice |

Amounts are in the company's currency (EUR by default). Whether prices include VAT is a pack setting.

## Approvals

The paper form has five signature places: requester, purchasing, IT director, department director, final approval.
The steps are **defined in the company pack** (`flow.yaml`): who signs, in what order, and when a step applies
(department, category, amount). Proposed default:

1. Requester submits.
2. Purchasing checks supplier and price.
3. IT director, only for IT categories.
4. Department director.
5. Final approval.

- The department director is the department's lead, set in the app, with the Microsoft 365 manager as a suggestion.
- Nobody approves their own request: that step goes to a named stand-in.
- An approver can name a substitute for holidays.
- Changing lines, supplier or amount after a signature restarts the approvals.
- Each signature records person, time and the version signed. A saved drawn signature (as in in-spec-tor) is optional.

## States

`draft → submitted → in approval → approved → ordered → received → closed`

Side paths: returned with a question, rejected (reason required), withdrawn, cancelled after approval.
Purchasing marks "ordered"; the requester or purchasing marks "received"; finance attaches the invoice and closes.

## Categories and limits

`categories.yaml`: name (el/en), accounting code, optional limit per request, whether a quote is required.
Going over a limit warns, asks for a reason and can add an approval step. It does not block.

## Attachments

PDF and photos, stored privately and served only after a permission check. Photo metadata (including location) is
removed, each file gets a SHA-256, and size and type are limited. No OCR or outside service reads them.

## Notifications

In the app and by email through Microsoft Graph (Outlook) from one shared mailbox: waiting for you, returned,
approved, rejected, ordered. One daily reminder for what still waits.

## PDF and export

- PDF of each request, laid out like the paper form, with the pack's letterhead and the signatures.
- Excel and CSV for accounting (columns and codes from the pack) with a zip of attachments. Exported requests are
  marked with a batch number and can be downloaded again.
- No direct posting into an ERP or payment system in this version. No bank details are stored.

## Roles

Employee, purchasing, finance, auditor (read-only), administrator. "Approver" comes from the flow. People see their
own requests, those waiting for or signed by them, and what their role covers. Checked on the server.

## Retention and GDPR

| What | Default, changeable |
| --- | --- |
| Drafts never submitted | 90 days |
| Rejected or withdrawn | 12 months |
| Approved, with invoice | 6 years after the end of the year |
| Notifications | 90 days |

Greek Law 4308/2014 art. 7 is reported by secondary sources as at least five years, with longer periods in some
cases. The company's accountant and DPO must confirm the periods, and whether scanned invoices are enough.
People who leave are deactivated; their name stays on records that must still be kept and is removed afterwards.
`/privacy` notice, `/me/data` download, an append-only hash-chained audit log without names or emails.
ISO 27001 records are not kept here: they live only in edu-cate-ees.

## Connection to the Hub

- The Hub's "coming soon" tile becomes a link (a change in the company's Hub pack or in Hub Admin).
- Same Microsoft Entra tenant, its own app registration; the hop from the Hub is normally silent.
- "Waiting for you" alerts: off by default, built once the Hub's signed alerts endpoint (0.1.11) is published.
  Send the least possible: who, how many, a link. No amounts, suppliers or descriptions.

## Stack

As in the sibling apps: PHP 8.3, Laravel 13, Blade and Alpine.js, Tailwind CSS 4, Socialite (Entra ID), SQLite or
MySQL 8, Docker and Windows hosting, company packs, English and Greek, no CDNs, Apache-2.0.
IT problems with the app go to the company's helpdesk (a link set in the pack).

## Build order

1. Skeleton, Entra and local sign-in, roster and directory sync, company pack, audit log.
2. Request form with lines and attachments.
3. Approval flow, notifications, PDF.
4. Ordered / received / invoice, export.
5. Privacy tools, Docker, install guide, tests, demo pack (fictional company).

Later: reimbursement of money employees paid themselves (receipts, mileage), Hub alerts, ERP lookup.
Not planned now: OCR, company cards, payments, currency conversion, myDATA.
