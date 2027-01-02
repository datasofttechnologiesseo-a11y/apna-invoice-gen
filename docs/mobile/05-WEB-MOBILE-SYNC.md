# 05 — Web ↔ Mobile Sync

The web app moves fast. This file is how the mobile app keeps up, and the **parity matrix**
is the single record of where each module stands. The `mobile-sync` skill
(`.claude/skills/mobile-sync/SKILL.md`) follows this process and edits this file.

## The rule

> Any change to a **business rule, data field, status, permission or endpoint** on the web
> is also a mobile change until proven otherwise.

The change is not done until one of these is true and written in the change log below:

- **API updated** — the `Api\*` controller/resource/test was changed in the same PR, and
- **Mobile updated** — the app code was changed in the same PR, **or**
- **Mobile follow-up** — a row was added to "Pending mobile work" with what to do, **or**
- **No mobile impact** — with a one-line reason (e.g. "web-only admin page", "CSS only").

## How to tell what a change affects

| If you changed… | Check on the API side | Check in the app |
|---|---|---|
| `app/Services/*` (GST math, numbering, aging, P&L…) | API controller uses the same service? API test still passes? | Any client-side *preview* that copies the rule |
| `app/Models/*` / a migration (new column) | Matching `app/Http/Resources/*Resource` exposes it? Validation in `Api\*Controller` accepts it? | `src/api/types/<module>.ts`, the form schema, the detail screen |
| A web controller's validation rules | Same rules in `Api\*Controller` | zod schema in `src/features/<module>/` |
| Status values / lifecycle (draft → issued …) | Resource returns the new status | Status chips, badges, allowed actions |
| `CompanyMember::RULES` (team roles) | Route names for API covered? | Action visibility per role |
| A new web route / feature | Is there an API route? If not → add to `03-API-MAP.md` as ❌ | Parity matrix row |
| PDF Blade templates | `/pdf` endpoints render the same view | Nothing (app shows server PDF) |
| Text only / CSS / landing page / SEO / admin | — | Usually no impact |

Module name mapping (keep 1:1): web `InvoiceController` ↔ `Api\InvoiceController` ↔
`mobile/src/features/invoices/` ↔ `mobile/src/api/endpoints/invoices.ts`.

## Parity matrix

Legend: ✅ done · 🟡 partial · ❌ not started · ⛔ web-only by decision

| Module | Web | API | Mobile | Phase | Notes |
|---|---|---|---|---|---|
| Auth (email/password, sign-up) | ✅ | 🟡 | ✅ | 1 | API sign-up lacks email-code verification |
| Auth (Google, reset) | ✅ | ❌ | 🟡 | 4 | Forgot password opens the web page; Google behind `FEATURES.googleSignIn` |
| Account deletion | ✅ | ✅ | ✅ | 1 | Store requirement |
| Company / multi-company | ✅ | ✅ | ✅ | 1–2 | settings/* (profile, invoice numbering, bank, logo/signature), business switcher |
| Dashboard | ✅ | ✅ | ✅ | 1 | `DashboardSummary` shared: charts, status mix, aging, top dues, GST dates, action items |
| Customers + ledger | ✅ | ✅ | ✅ | 1–2 | List, search, ledger, quick-add in invoice |
| Products | ✅ | ✅ | ✅ | 1 | items/* with stock fields, low-stock filter (`ProductRules`) |
| Invoices | ✅ | ✅ | ✅ | 1 | + duplicate, edit issued details, thermal print (expo-print) |
| Payments | ✅ | ✅ | ✅ | 1 | Record payment, receipt PDF |
| Credit notes | ✅ | ✅ | ✅ | 2 | invoices/[id]/credit-note |
| Quotations | ✅ | ✅ | ✅ | 1 | Create/edit, PDF, send/accept/decline/convert |
| Expenses | ✅ | ✅ | ✅ | 2 | List/filters/exports, create/edit; linked entries read-only |
| Cash memos | ✅ | ✅ | ✅ | 2 | Create/edit/PDF |
| Finance reports (P&L, aging, GSTR-1/3B, HSN, registers) | ✅ | ✅ | ✅ | 2 | GSTR-1 JSON/XLSX/CSV; registers from GET /reports |
| GSTR-2B | ✅ | ✅ | ✅ | 3 | Upload, match, CSV export (`Gstr2bBook`) |
| Purchase bills / vendors | ✅ | ✅ | ✅ | 3 | Same `PurchaseBook` / `VendorBook` as web |
| Inventory / stock | ✅ | ✅ | ✅ | 3 | Stock ledger, adjust/count, restore (`StockLedger`) |
| Bank reconciliation | ✅ | ❌ | ❌ | 3 | |
| Team | ✅ | ✅ | ✅ | 3 | Roles from `/me.can`; server enforces |
| Notifications / search | ✅ | ✅ | ✅ | 3 | `NotificationFeed`, `SearchSuggestions` |
| Import | ✅ | ❌ | ❌ | 3 | |
| Reminders | ✅ | ✅ | ❌ | 2 | |
| Referrals | ✅ | ✅ | ✅ | 4 | Refer a friend screen |
| Monthly plan | ✅ | ✅ | 🟡 | 4 | App shows status only (`GET /plan`); payment stays on the web |
| Backups | ✅ | ✅ | ❌ | 4 | |
| Blog (read) | ✅ | ✅ | ❌ | 4 | |
| Admin panel, blog authoring, breaches | ✅ | ⛔ | ⛔ | — | Web-only |

## Pending mobile work

Items created by web changes that the app still has to absorb.

| Date | Web change | What the app needs | Status |
|---|---|---|---|
| 2026-11-13 | API for vendors, purchase bills + payments, GSTR-2B, stock ledger/adjust, product restore | Screens for these modules (endpoints in 03-API-MAP) | ✅ Done (vendors/, purchases/, gst/gstr2b, items/[id]/stock) |
| 2026-11-13 | API for team, notifications, search suggest, reports (JSON + xlsx/csv/pdf), GSTR-1 JSON/XLSX + HSN rows, invoice duplicate / thermal print (HTML) / templates, receipt / quotation / expense PDFs, cash memo edit, company lut_number / next_invoice_number / logo + signature (`POST companies/{id}/branding`) | Screens and actions for these (routes in `routes/api/workspace.php`); role visibility follows the web route names | ✅ Done (settings/*, notifications, search, reports/[report], invoice actions) |

## Change log

| Date | Change (PR / commit) | Mobile impact |
|---|---|---|
| 2026-11-13 | Old `mobile/` removed; docs created | Fresh start |
| 2026-11-13 | New `mobile/` app (Expo SDK 58): Phase 1 screens on the existing API | Mobile updated |
| 2026-11-13 | API: vendors, purchases (+payments), GSTR-2B, product stock/restore; web logic moved to `VendorBook`, `PurchaseBook`, `Gstr2bBook`, `StockLedger` | API updated; Mobile follow-up |
| 2026-11-13 | API: team, notifications, search, reports, GSTR-1 files, documents, cash memo edit, company settings/branding (`routes/api/workspace.php`); web logic moved to `TeamManager`, `NotificationFeed`, `SearchSuggestions`, `CompanySettings`, `InvoiceDuplicator`, `CashMemoBook`, `ReportExporter::screen` | API updated; Mobile follow-up |
| 2026-11-13 | Dashboard data moved to `DashboardSummary` (web + `/api/dashboard` charts, aging, GST, action items); `ProductRules` shared by web + API (stock fields, `?stock=low`, `GET /units`); `/me` returns `role` + `can`; `GET /expenses/{id}`; expense/cash-memo resources add `purchase_bill_id`, `itc_eligible`, `gst_rate` | API updated; Mobile updated (new Home, More hub, all web modules) |
| 2026-12-14 | Merged main (PRs #15, #17) into the mobile branch. Main's new rules now live in the shared services the API uses: purchase bill types (import of goods/services, ISD, bill of entry), Rule 42 per-line ITC use, s.16(4) past-limit booking, delete refused while payments or supplier notes exist, duplicate-payment guard (`confirm_duplicate`), list filter by booked date (`PurchaseBook`); vendor opening balances and unchanged GSTIN not re-checked (`VendorBook`); item tax category and cess (`ProductRules`); company composition scheme, e-invoice, default due days, ask payment on issue (`CompanySettings`); overdue = `Invoice::overdueOn` (no due date → invoice date) and cancelled bills left out of "recently issued" (`NotificationFeed`, `DashboardSummary`); last-month comparison, opening balances, CMP-08 and "marked filed" GST reminders (`DashboardSummary`; app target `gst`); duplicate invoice via `InvoiceCopier`. Old Expo app files edited on main (spoken bill card, SMS-premium notice) dropped with the old app | API updated; Mobile follow-up: purchase form fields for bill type / bill of entry / ITC use, item tax category & cess, company due days & e-invoice, voice bill entry, "confirm duplicate" prompt on purchase payments |
| 2026-12-26 | Search finds everything: `GET /search/suggest?scope=all` adds quotations, items, vendors and purchase invoices (types `quotation`, `item`, `vendor`, `purchase`), limited by role; `invoices` and `customers` scopes unchanged for installed apps. Bill and quotation PDFs re-laid, UPI link keeps a plain `@` | API updated; Mobile updated: one search over screens and records (`navigation/destinations.ts`, `utils/find.ts`), search bar on Home and More. A new screen needs a line in `destinations.ts` |
| 2026-12-26 | Merged `feature/seo-brand-pages` (PR #18) into main: monthly plan and 5 + 5 limit (`PlanService`, `GET /plan`), one place per login (`OnePlace`, older app tokens end), repeat-safe saves (`Idempotency-Key`, middleware `once`), amount limits (`AmountLimits`), cess and tax category in the invoice resources, opening dues counted in dashboard and aging, `state_id` in `active_company`, referral codes checked on sign-up | API updated; Mobile already updated by PR #16 (plan status, signed-out notice, offline outbox, cess fields, refer a friend) |
| 2026-12-31 | Admin Subscriptions page, months added by hand (`PlanService::addByHand`), renewal reminders kept in `plan_reminders`, new tutorial video in `config/tutorial.php` | No mobile impact: admin is web-only, `GET /plan` is unchanged and the app opens `/tutorial` |
| 2026-12-31 | New look: one teal colour family with an amber accent, `<x-section-head>`, retaken product pictures | Mobile updated: `theme.ts` hero colours, home tiles and quick actions. Needs a new store build. No API change |
| 2026-12-31 | Even spacing on every page, "register by 31 December" offer removed from all pages (accounts that have it keep it), code screen double-press fix | Mobile updated: one icon colour on More, Reports and Items. Needs a new store build. No API change |
| 2026-12-31 | Admin asks for an emailed code, sign-up shows Confirm password and survives an old form, Subscribe on the public and signed-in pages (`PlanService::offerTo`), refunds with GST credit notes, new refund rule (1 month none; 3, 6 and 12 months within 7 days) | Mobile updated: Confirm password with show/hide, Subscription screen with status only. The app must not show a price or a payment link (Google Play rules). Needs a new store build. No API change |
| 2026-12-31 | Admin Messages page: email or WhatsApp to all or chosen users (`messages:send`, tables `broadcasts` and `broadcast_recipients`), unsubscribe link, separate WhatsApp consent `marketing_whatsapp` on the web sign-up and privacy pages | No mobile impact: admin is web-only, no API change. The app's sign-up has no WhatsApp tick yet |
| 2027-01-01 | Shorter phone pages, SMS link in place of the "Soon" button, last month's figures on the dashboard, one line for the optional news choices, search button beside Subscribe on phones | No mobile impact: website screens only. No API route or field rule changed |
| 2027-01-01 | Subscription paid on the website through Razorpay and started by itself (`plan.checkout`, `api/razorpay/webhook`, `plan:orders`, table `plan_orders`); a sign-up code sent twice no longer ends at Start again | Mobile updated: the plan is read again every time the app is opened, and the Subscription screen says in words that it is bought on the website. No payment, price or link in the app: Google Play allows that only through its own billing. `GET /plan` unchanged |
| 2027-01-01 | Fixes from a review of the online payment: GST invoice for the business shown when paying, payments to look at in the admin (`admin.plan-orders.update`, new columns on `plan_orders`), refunds and disputes made in Razorpay are emailed to us; Excel uploads refuse harmful number formats | No mobile impact. `GET /plan` unchanged |
| 2027-01-01 | FAQ: SMS reminders are available on phones | No mobile impact: website text only |
| 2027-01-02 | Online payment: a calm message when signed out while paying, and an admin refund above the Razorpay balance says how much is missing | No mobile impact: website and admin pages only |
