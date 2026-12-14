# WooCommerce Partner Program Plugin: Research & Plan

Working name: **Partner Program for WooCommerce**. Slug: `wc-partner-program`. Code prefix: `wcpp_`.

## 1. Goal

A self-contained WooCommerce extension where:

1. A customer (or anyone) can **apply to become a Partner**. Admins approve them, or approval is automatic.
2. A Partner gets a **referral link and code** and earns **commission** on orders they refer.
3. A Partner can **recruit other Partners (their downline, 1 level only)** and earns an **override commission** on their recruits' referred sales.
4. Admins and Partners get **reporting**: clicks, orders, revenue, commissions, payouts and the downline.
5. Admins handle **commission approval and payouts** (manual at first, automated later).

## 1a. Decisions confirmed (14 Dec 2026)
| # | Question | Decision |
|---|---|---|
| 1 | What the upline earns on | **Both** the recruit's referred sales and the recruit's own purchases |
| 2 | Rates | **5% default**, adjustable globally and per partner. Tiers are optional, in phase 3 |
| 3 | Payouts | **Malaysia first, MYR.** Bank transfer through a bulk-payment CSV, plus store credit |
| 4 | Distribution | **Own store only.** No licensing, updater or marketplace review; we build for your setup |

| 5 | Who can join | **Invite-only or admin-approved.** Anyone who signs up through a partner's recruit link is auto-approved (a setting). Anyone else can apply, but the application waits for admin approval. There is no fully open signup. |
| 6 | Hold period | **30 days** before a commission moves from pending to approved (a setting) |
| 7 | Lifetime customers | **Yes.** A referred customer stays linked to the partner, and the partner can see their linked customers (masked) |
| 8 | Bank / payout file | CIMB, but a **generic CSV** for now. A CIMB BizChannel template can be added later. |
| 9 | Stack | Hello theme (assumed Hello Elementor), **block Cart/Checkout**, no existing affiliate plugin (no data migration) |

Confirmed: the **override rate** defaults to **5%** and is adjustable globally and per partner.

## 2. Market research: build vs. buy

| Plugin | Multi-level | Notes |
|---|---|---|
| SliceWP | Yes ("Multi-level Affiliates" add-on), only on the higher license tiers | Free core on WordPress.org; paid tier from about $169/yr |
| YITH WooCommerce Affiliates | Yes (premium): tiered or MLM commissions | Premium about $140–180/yr |
| AffiliateWP | Not confirmed as a native feature (may need an add-on) | Most mature ecosystem; from about $149/yr |
| Solid Affiliate, Coupon Affiliates | Partial | Worth checking if you'd rather buy |

**What this means:** existing plugins can do 1-level downlines, but usually only in a paid tier or add-on. They also carry a lot of generic options that get in the way of a simple partner flow. Building our own makes sense if you want:
- a **branded, simple partner experience** (one My Account tab, no separate portal)
- **custom rules**, for example: does the upline earn on the recruit's *own* purchases or only on the recruit's referred sales?
- **regional payouts**, such as local bank transfer, e-wallets or store credit, which off-the-shelf plugins handle poorly
- **ownership**: no yearly licenses, and the code is ours to extend

If time to market matters more than any of these, buying SliceWP Pro or YITH Premium is the fallback. Section 10 lists what to decide either way.

## 3. Core concepts and business rules

### 3.1 Roles
- **Partner**: a WP user with a row in `wcpp_partners`.
  - Statuses: `pending`, `active`, `suspended`, `rejected`.
  - Gets a custom WP role or capability `wcpp_partner`, added alongside `customer`, not replacing it.
- **Upline (parent)**: the partner who recruited them, stored in `partners.parent_id`.
  - Depth is hard-limited to 1 level: only the direct parent earns an override, never the grandparent.
- **Referred customer**: a customer attributed to a partner.
  - Optional **lifetime link**: once a customer is referred, all their future orders credit the same partner.

### 3.2 Attribution (how an order gets credited)
Rules are checked in this priority order:
1. **Partner coupon code** used at checkout. This is the strongest signal and works offline and on social media.
2. **Referral cookie** from a `?ref=CODE` link (or `/ref/CODE/`). Cookie lifetime is configurable (default 30 days). Last-click wins by default; first-click is a setting.
3. **Lifetime customer link**, if enabled.

Guards against abuse:
- Block self-referral: same user, same billing email, or optionally same IP.
- Suspended partners earn nothing.

### 3.3 Commission types
| Type | Who earns | Default |
|---|---|---|
| **Direct (L0)** | The partner who referred the order | 5% of the commissionable amount |
| **Override (L1)** | That partner's upline, on sales the recruit referred | 5%, adjustable |
| **Downline own-purchase** | The upline, when a recruit buys for themselves | **On**, using the override rate. The recruit earns nothing on their own order. |
| **Recruitment bonus** (optional, later phase) | The upline, when a recruit makes their first sale | Fixed amount |

**Commission base**
- Order subtotal after discounts.
- Excludes tax, shipping and fees by default. Each exclusion is a setting.

**Rate resolution order** (most specific wins): per-product rate, then per-category rate, then per-partner rate (or per partner tier), then the global rate. Each rate can be a percentage or a fixed amount.

### 3.4 Commission lifecycle
```
order paid (processing/completed) → PENDING
   └─ after the hold period (e.g. 14–30 days, matching the refund window) → APPROVED   (Action Scheduler job)
        └─ included in a payout → PAID
order refunded/cancelled/failed → REJECTED (full) or reduced proportionally (partial refund)
refund after PAID → negative adjustment carried into the next payout
```

### 3.5 Payouts (Malaysia first)
- **Currency:** MYR. Amounts are rounded to 2 decimal places (sen).
- **Minimum payout threshold:** RM 50 (configurable). The payout cycle is monthly, e.g. paid on the 15th for commissions approved last month.
- **Partner payout details:**
  - Bank (from a dropdown of Malaysian banks), account number, and account holder name. The holder name must match the partner's name.
  - IC/passport number and income-tax number (TIN), needed for the CP58 statement (see §7).
  - Sensitive fields are encrypted.
- **Bulk-transfer export:** a CSV in your bank's bulk IBG/DuitNow format. The template is configurable, and we start with whichever bank you use (Maybank2u Biz, CIMB BizChannel, Public Bank, etc.).
- **Payout methods, phase 1:**
  - Manual bank transfer: the partner's bank details are stored, with sensitive fields encrypted.
  - Store credit: a coupon or wallet balance.
- **Admin flow:**
  1. Create a payout batch from all approved commissions above the threshold.
  2. Export it to CSV for the bank.
  3. Mark the batch as paid. Partners get an email.
- **Phase 3:** PayPal Payouts API, and Stripe Connect if needed.

## 4. Features by screen

### 4.1 Partner-facing (My Account, new "Partner" endpoint)
- **Apply form** for non-partners. Fields are configurable; there is a terms checkbox. If the person arrived through a recruit link, the form records it.
- **Dashboard:** clicks, referred orders, conversion rate, and earnings (pending, approved, paid). Date range filter and a simple chart.
- **Links:**
  - Referral link with a copy button and an optional custom slug.
  - QR code.
  - **Recruit link**, which signs new partners up under me.
  - Assigned coupon codes.
- **My customers:** customers linked to me for life. Each row shows a masked name/email (e.g. "Ah*** T***, a***@gmail.com"), the date they were linked, their order count, and the commission I've earned from them. No addresses or phone numbers.
- **Invite:** my recruit link, plus a form to send an email invite.
- **Downline:** a list of my direct recruits showing name (masked email), joined date, status, their sales volume, and my override earned from them.
- **Commissions:** a table of order number (no customer PII), date, type (direct/override), amount and status.
- **Payouts:** payout history and payout settings (method and details).
- **Shortcodes/blocks** to place these anywhere: `[wcpp_dashboard]`, `[wcpp_apply]`.

### 4.2 Admin (WooCommerce → Partners)
- **Overview:**
  - KPI tiles: referred revenue, commissions by status, active partners, new partners, conversion.
  - Trend chart.
  - Top partners table.
- **Partners:**
  - List with filters.
  - Approve or reject.
  - Edit rate or tier.
  - Change the upline (logged).
  - View a partner's downline and stats.
- **Commissions:** list with filters; bulk approve, reject or adjust; manual commission entry.
- **Payouts:** create a batch, CSV export, mark paid.
- **Reports:**
  - By partner, by product, by period, and downline performance (parent → children totals).
  - CSV export everywhere.
- **Settings:**
  - Rates, cookie, attribution, hold period, threshold, payout methods.
  - Application auto-approve.
  - Emails.
  - Data retention.
- **Order screen:** a meta box showing the attributed partner and its commissions, with manual re-assignment.

### 4.3 Emails (as `WC_Email` subclasses, so they appear in WooCommerce → Settings → Emails)
- Application received, approved and rejected.
- New referral sale (to the partner).
- New downline joined (to the upline).
- Commission approved.
- Payout sent.
- Admin: new application.

## 5. Data model (custom tables, created via `dbDelta`, schema-versioned)

```
wcpp_partners
  id, user_id (unique), parent_id (nullable, FK partners.id), code (unique), status,
  rate_type, rate_value (nullable = use global), tier_id, payout_method, payout_details (encrypted),
  created_at, approved_at

wcpp_clicks
  id, partner_id, landing_url, referrer, ip_hash, user_agent_hash, created_at, converted_order_id
  (aggregate into wcpp_click_stats_daily after N days to keep the table small)

wcpp_referrals            -- one row per attributed order
  id, order_id (unique), partner_id, customer_id, method (coupon|cookie|lifetime|manual),
  order_total, commissionable_base, currency, created_at

wcpp_commissions          -- 1..n rows per referral (L0 direct + L1 override)
  id, referral_id, order_id, partner_id, level (0|1), type (direct|override|bonus|adjustment),
  rate_type, rate_value, amount, currency, status (pending|approved|rejected|paid),
  payout_id (nullable), approve_after, created_at, updated_at

wcpp_payouts
  id, partner_id, amount, currency, method, reference, status (draft|processing|paid|failed),
  batch_id, created_at, paid_at

wcpp_customer_links       -- lifetime attribution
  customer_id / billing_email_hash, partner_id, created_at

wcpp_audit_log            -- upline changes, manual edits, status changes
```

Why custom tables rather than post meta: reporting runs aggregate SQL queries (SUM/GROUP BY per partner and period), which post meta handles badly at scale. Order data stays in WooCommerce. We only store `order_id` and read orders through the `wc_get_order()` CRUD API, so the plugin is HPOS-safe.

## 6. Technical architecture

**Platform targets**
- PHP 8.1+, WordPress 6.5+, WooCommerce 9.x+.
- Plugin headers: `WC requires at least` and `WC tested up to`.

**Compatibility declarations** (in `before_woocommerce_init`, via `FeaturesUtil::declare_compatibility`)
- `custom_order_tables` (HPOS).
- `cart_checkout_blocks`.

**Checkout hooks for both checkouts**
- Classic: `woocommerce_checkout_order_processed`.
- Block / Store API: `woocommerce_store_api_checkout_order_processed`.
- Commission creation itself hangs off `woocommerce_order_status_changed`, so it does not depend on which checkout was used.

**Refunds**
- `woocommerce_order_refunded` and `woocommerce_order_partially_refunded` adjust commissions proportionally.

**Background jobs** (Action Scheduler, which ships with WooCommerce)
- Delayed approval after the hold period.
- Click aggregation.
- Email batches.
- Report cache warmup.

**Code structure** (PSR-4 autoload via Composer, namespace `WCPP\`)
```
wc-partner-program/
  wc-partner-program.php        bootstrap, headers, compat declarations
  src/Install/                  Schema, Migrations, Uninstall
  src/Domain/                   Partner, Referral, Commission, Payout (entities + repositories)
  src/Tracking/                 ReferralCookie, ClickLogger, Attribution
  src/Commission/               RateResolver, Calculator, Lifecycle (approve/reverse)
  src/Payouts/                  BatchBuilder, CsvExporter, Methods/
  src/Admin/                    Menu, list tables, settings, order metabox, reports
  src/Frontend/                 MyAccount endpoint, shortcodes, blocks, apply form
  src/Emails/                   WC_Email subclasses + templates/
  src/Rest/                     /wcpp/v1/* endpoints (partner self-service + admin)
  src/Privacy/                  GDPR exporters/erasers
  assets/ (React admin reports via @wordpress/scripts) , templates/ (overridable in theme)
  tests/ (PHPUnit + WP test suite), e2e/ (Playwright)
```

**Reporting implementation**
- Phase 1: server-side SQL aggregates, cached in transients for 5–15 minutes. Rendered with a small React app using `@wordpress/components` plus a lightweight chart library.
- Phase 3 (optional): add a "Partners" report inside WooCommerce Analytics (wc-admin) using its report extension filters.

**REST API**
- Powers the partner dashboard and admin reports.
- Gives a clean path to a future mobile app or headless frontend.

**Security**
- Nonces and capability checks on every action; prepared SQL statements.
- IP addresses stored only as salted hashes.
- Bank details encrypted with libsodium and a key from `wp-config`.
- Rate limiting on the apply form and on click logging.

**Internationalisation and currency**
- Text domain `wc-partner-program`; translation-ready.
- Store currency is supported. Multi-currency: each commission is stored in the order's currency, and reports convert or group by currency.

## 7. Compliance and risk notes
- **MLM/pyramid rules.** Keeping it to **1 level**, and paying overrides only on **real product sales**, never on sign-up fees or recruitment itself, keeps this a referral/affiliate program rather than MLM. Still, check local rules: e.g. Malaysia's Direct Sales and Anti-Pyramid Scheme Act 1993, and FTC guidance in the US.
- **Disclosure:** partners must disclose affiliate links; put this in the partner terms.
- **Privacy (PDPA/GDPR):**
  - Partners never see referred customers' personal data, only order numbers and amounts.
  - Plug into WordPress's personal-data exporter and eraser tools.
  - The cookie needs a mention in the cookie policy.
- **Tax (Malaysia):**
  - A business that pays commissions to agents or dealers generally has to give each one a **CP58** statement of the year's payments (Income Tax Act s.83A).
  - The plugin will produce a per-partner annual statement and a CSV to help with this.
  - Check the CP58 obligation and any LHDN e-invoicing (MyInvois) requirements for commission payments with your accountant.
- **Privacy:** Malaysia's **PDPA 2010** applies. The partner terms need a consent clause for collecting IC and bank details.

## 8. Delivery phases

| Phase | Scope | Est. effort* |
|---|---|---|
| **0. Setup** | Repo, Composer, CI (PHPCS WordPress standards, PHPStan, PHPUnit), wp-env local stack | 2–3 days |
| **1. MVP** | Partner apply/approve, referral link + cookie + coupon attribution, L0 + L1 commissions (global/per-partner rates), lifecycle w/ hold period + refund reversal, My Account dashboard (stats, links, downline, commissions), admin partner/commission lists, basic overview report, core emails, HPOS + block checkout | 3–4 weeks |
| **2. Payouts & reports** | Payout batches, CSV export, store-credit payouts, thresholds, full reporting (by partner/product/period/downline), CSV exports, order metabox, manual adjustments, audit log | 2–3 weeks |
| **3. Growth** | Per-product/category rates, partner tiers, recruitment bonus, lifetime customers, QR codes, WC Analytics integration, PayPal Payouts, REST API docs, creatives/banners library | 3–4 weeks |
| **4. Hardening** | Load test sized to your store's volume, fraud rules, PDPA/privacy tools, admin docs | about 1 week (own store, so no marketplace work) |

\*For one experienced WordPress/WooCommerce developer. Phases 1 and 2 together are the usable product.

## 9. Testing strategy
- **Unit tests:** `RateResolver`, `Calculator` (rounding, partial refunds, multi-currency) and `Attribution` priority rules.
- **Integration tests** (WC test suite): full order → commission → approve → payout flow, run with HPOS both on and off.
- **E2E (Playwright, wp-env):**
  - Visit a ref link, then check out with both the classic and the block checkout; assert the commission rows are created.
  - Sign up through a recruit link; assert the `parent_id` is set.
  - Refund; assert the reversal.
- **Edge cases:**
  - Self-referral.
  - Suspended upline: their override is skipped while the recruit's direct commission is still paid.
  - Upline changed after an order: commissions use the tree as it was when the order was placed.
  - Order edited after commission.
  - Guest checkout.

## 10. Open questions (remaining)
1. ~~Override rate~~: confirmed 5%, adjustable.
2. Whether a linked customer who later becomes a partner should be unlinked from their old partner. Proposed default: they stay linked, and their old partner becomes their upline.

## 11. Stack-specific notes
- **Block checkout:** attribution runs on `woocommerce_store_api_checkout_order_processed`, and the coupon code arrives through the Store API.
  - The referral cookie is set on page load before the cart, so it survives the block checkout's AJAX requests.
  - E2E tests cover the block checkout first.
- **Hello Elementor:**
  - The partner area is a WooCommerce My Account endpoint (`/my-account/partner/`), which also renders on Elementor-built My Account pages.
  - Shortcodes (`[wcpp_apply]`, `[wcpp_dashboard]`) let you drop sections into any Elementor page.
  - Styling stays minimal and inherits the theme.
- **No migration needed:** this is a fresh install.

## Sources
- [SliceWP on WordPress.org](https://wordpress.org/plugins/slicewp)
- [StoreApps: WooCommerce affiliate plugins](https://www.storeapps.org/woocommerce-affiliate-plugins)
- [Wbcom: best WooCommerce affiliate plugins](https://wbcomdesigns.com/best-woocommerce-affiliate-plugins/)
- [Breakdance: AffiliateWP vs SliceWP](https://breakdance.com/affiliatewp-vs-slicewp/)
- [Hostinger: best WooCommerce affiliate plugins](https://www.hostinger.com/my/tutorials/best-woocommerce-affiliate-plugins/)
- [WooCommerce: HPOS extension recipe book](https://developer.woocommerce.com/docs/hpos-extension-recipe-book/)
- [WooCommerce: Cart and Checkout blocks](https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/)
- [WooCommerce: extension compatibility best practices](https://developer.woocommerce.com/docs/extensions/best-practices-extensions/compatibility/)
