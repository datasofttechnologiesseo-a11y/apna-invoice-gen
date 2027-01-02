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
| 2027-01-02 | Admin panel: an Emails page that lists every email the site sent (`admin.emails.*`, table `email_logs`, codes and secret links never stored, kept 90 days), and a new design for all admin pages | No mobile impact: admin pages only. Emails sent through the API are recorded by the same mailer |
| 2027-01-02 | Fixes around 1 April and after corrections: an issued invoice keeps the business details and scheme it was issued with (`invoices.company_snapshot`), a supplier may reuse a bill or note number in a new financial year, GSTR-2B picks the right year's bill, credit past its time limit is left out for expenses and cash memos too, credit notes follow an amended invoice, the last months before the composition scheme keep their GSTR-1 and GSTR-3B, and a year can be refunded with an earned month waiting after it | No app change needed: same endpoints and fields. `DELETE /credit-notes/{id}` can now answer 422 with a message when a later note must be reversed first, which the app shows |
| 2027-01-02 | API: billing staff may read an item (`GET /products/{id}`), converting a quotation carries its cess total, and saving a quotation without `style` keeps the design chosen on the website | Fixed on the server, so the published app gets it too |
| 2027-01-02 | Phone app fixes: header buttons no longer covered by the hidden small header, edit forms ask the server for the latest copy first, the + sheet and the Vendors tab follow the role, customer and vendor pickers load every page, one decimal point in amounts, a cash memo line without a name is not dropped, a refused issue no longer warns about losing a saved draft, 12 px smallest text | Needs the next app build |
| 2027-01-02 | Cookie bar shows with the page and the choice made on the cookie settings page is kept; text contrast; `docs/nginx-speed.sh` for the server | No mobile impact: website only |
| 2027-01-02 | A new account comes with 20 invoices and 20 quotations instead of 5 and 5, with every feature; after them a subscription is needed (`config/billing.php`) | Fixed on the server: `GET /plan` sends the new numbers and the app shows them. Store listing text updated in `docs/mobile/store`; it must be changed in Play Console by hand |
| 2027-01-02 | The website can be installed as an app (PWA) from an "Install app" button in the header, menu and the signed-in menu, with a page of steps at `/install` | No mobile impact: website only. The wording is about the installed website, not the store app |
| 2027-01-02 | Accounting XML: advances on the day received, set-offs as journals, refunds as payments, old dues, cess on credit notes, customers named like a ledger. E-invoice and e-way bill files use the business details as at issue; an exempt-only bill of supply needs no e-invoice and goes as `BIL` | Same API, no app change. `einvoice` on an invoice is now false for a bill of supply |
| 2027-01-02 | GSTR-2B: same number from another financial year is no longer matched, amendments (B2BA, CDNRA) matched to the original (migration `2027_01_02_120000`). Bank: overlapping statements and files without balances, advances paid back are matched | Same API, no app change. The 2B and bank screens show the corrected results |
| 2027-01-02 | Website: the FAQ page is deleted (old `/faq` links open the questions on the home page), Subscribe is out of the site header and its phone menu, header re-aligned | No mobile impact: website only, the app never linked to `/faq` |
| 2027-01-02 | Sign-up and log in pages redesigned. One required tick covers the Terms, Privacy Policy, Cookie Policy and Refund Policy and being 18 or older; the optional news and offers box is gone from sign-up (still in Profile, Privacy) | Every field carries a red star. App sign-up has the same tick, stars and "Full name" (`mobile/src/app/(auth)/sign-up.tsx`, `LINKS.cookies`). API unchanged: `marketing_opt_in` stays optional and is off when not sent |
| 2027-01-02 | Public pages and long hints cut to what is needed; no claims about the user's data on the home page | App welcome slides, sign-up hint and the update screen shortened the same way. Text only, can go out with the next app build or update |
| 2027-01-02 | Website: "Install app" is shown only in the site header and on the home page (the header button opens `/install` where the browser has no install window). Out of the signed-in menus, dashboard bar, footer, search, features and guides. Lighter screen pictures on phones; a wrong camera scanner claim removed | No mobile change |
| 2027-01-02 | How to use page, handbook (18 chapters, readable print), quick start, presentation (`build-deck.cjs`, 20 slides), help and press pages rewritten. `GuidesTest` keeps the chapter count, slide count and price in step | No mobile change; the app opens the same pages |
| 2027-01-02 | Cookie message names analytics and ads; Google Analytics now waits for a yes, as Google Ads did. New cookie policy version, so every visitor is asked once more (`PolicyVersion::COOKIES`) | No mobile change; the app has no analytics or ad cookies |
| 2027-01-02 | Online payment: a request that never reached Razorpay (slow address lookup, a moment without internet) is tried again, up to three times; one that was sent is not. Razorpay's `refund.failed` message emails the admins. Checked with real test-mode payments (card, net banking) and a refund | No mobile change; the app shows plan status only |
| 2027-01-02 | E-way bill number: 14 digits from 1 January 2027, 12 for bills made before; the website and API already took both. Wording updated | App: the e-way bill screen said 12 digits and cut off a 14-digit number typed with spaces; now takes both. Needs the next Play build |
| 2027-01-02 | Two plans only: ₹199 a month and ₹1,999 a year (saves ₹389). 3 and 6 months are no longer sold; payments already made keep their price and period. Prices in `config/billing.php`, worked out by `PlanService::amount()` | None. `/api/plan` is unchanged and the app shows no price |
| 2027-01-02 | Website admin: a signed-in admin opens it without an emailed code (`ADMIN_EMAIL_CODE` is off unless set) | None. The app has no admin |
