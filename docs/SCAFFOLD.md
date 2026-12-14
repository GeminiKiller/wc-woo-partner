# Scaffold Plan: Partner Program for WooCommerce (Phase 0 + Phase 1)

This plan is based on `PLAN.md`. It fixes the file layout, the class responsibilities, the database schema, the WooCommerce hooks, the settings, and the order in which things get built. Nothing is coded yet.

## 0. Conventions

| Item | Value |
|---|---|
| Plugin folder / main file | `wc-partner-program/wc-partner-program.php` |
| PHP namespace | `WCPP\` (PSR-4 → `src/`) |
| Text domain | `wc-partner-program` |
| DB table prefix | `{$wpdb->prefix}wcpp_` |
| Option / meta / hook prefix | `wcpp_` |
| Requires | PHP 8.1, WP 6.5, WC 9.0; tested with the latest WC |
| Currency | Store currency (MYR); amounts stored as `DECIMAL(19,4)` and rounded to 2 decimal places when paid |
| Coding standard | WordPress Coding Standards (PHPCS) + PHPStan level 6 |
| Front-end build | **None in phase 1.** Server-rendered PHP plus a small vanilla JS file; Chart.js is bundled locally, not loaded from a CDN. React/wc-admin comes in phase 3. |

## 1. Directory tree

```
wc-partner-program/
├── wc-partner-program.php          # headers, constants, autoload, compat declarations, boot
├── uninstall.php                   # drops tables/options ONLY if "delete data on uninstall" is ticked
├── composer.json                   # autoload + dev deps (phpunit, phpcs, wpcs, phpstan, yoast/phpunit-polyfills)
├── package.json                    # only for @wordpress/env + playwright (dev)
├── .wp-env.json                    # local WP + WooCommerce + Hello Elementor
├── phpcs.xml.dist  phpstan.neon.dist  phpunit.xml.dist
├── .github/workflows/ci.yml        # lint + phpstan + phpunit (+ e2e later)
├── README.md  CHANGELOG.md
│
├── src/
│   ├── Plugin.php                  # service container-lite: builds & registers all modules
│   ├── Settings.php                # typed getters over the single `wcpp_settings` option
│   │
│   ├── Install/
│   │   ├── Installer.php           # activation: dbDelta, roles/caps, rewrite flush, default settings
│   │   ├── Schema.php              # CREATE TABLE statements (one method per table)
│   │   └── Migrations.php          # compares `wcpp_db_version`, runs upgrades
│   │
│   ├── Domain/                     # plain PHP entities + repositories (only place with SQL)
│   │   ├── Partner.php             PartnerRepository.php
│   │   ├── Referral.php            ReferralRepository.php
│   │   ├── Commission.php          CommissionRepository.php
│   │   ├── CustomerLink.php        CustomerLinkRepository.php
│   │   ├── Click.php               ClickRepository.php
│   │   ├── Payout.php              PayoutRepository.php     # table created now, UI in phase 2
│   │   ├── AuditLog.php
│   │   └── Enums/                  PartnerStatus.php CommissionStatus.php CommissionType.php AttributionMethod.php
│   │
│   ├── Partners/
│   │   ├── PartnerService.php      # apply(), approve(), reject(), suspend(), setUpline(), generateCode()
│   │   ├── Invitations.php         # recruit link handling, email invites, auto-approve rule
│   │   └── Roles.php               # `wcpp_partner` capability + `wcpp_manage` for admins/shop managers
│   │
│   ├── Tracking/
│   │   ├── ReferralRouter.php      # ?ref=CODE and /ref/CODE/ → validate → cookie → redirect (strip param)
│   │   ├── Cookie.php              # wcpp_ref (referral) + wcpp_recruiter (invite); HttpOnly, SameSite=Lax, Secure
│   │   ├── ClickLogger.php         # rate-limited insert into wcpp_clicks (hashed IP/UA)
│   │   └── Attribution.php         # decides partner for an order (priority rules, self-referral guard)
│   │
│   ├── Commission/
│   │   ├── RateResolver.php        # per-partner override → global (product/category hooks reserved for phase 3)
│   │   ├── BaseCalculator.php      # commissionable base from order items (excl. tax/shipping/fees per settings)
│   │   ├── CommissionCreator.php   # builds L0 / L1 / own-purchase rows for a referral
│   │   └── Lifecycle.php           # pending → approved (Action Scheduler), reject/reduce on refund/cancel
│   │
│   ├── Integration/
│   │   ├── Checkout.php            # hooks for block checkout (Store API) + classic fallback
│   │   ├── OrderStatus.php         # woocommerce_order_status_changed → create/approve/reject
│   │   ├── Refunds.php             # full/partial refund adjustments
│   │   ├── Coupons.php             # partner-coupon mapping (coupon meta `_wcpp_partner_id`)
│   │   └── Compat.php              # FeaturesUtil::declare_compatibility (HPOS + cart_checkout_blocks)
│   │
│   ├── Frontend/
│   │   ├── MyAccount.php           # `partner` endpoint + sub-tabs, menu item
│   │   ├── Shortcodes.php          # [wcpp_apply] [wcpp_dashboard] [wcpp_referral_link]
│   │   ├── ApplyForm.php           # form handler (nonce, validation, PDPA consent)
│   │   └── Assets.php
│   │
│   ├── Admin/
│   │   ├── Menu.php                # WooCommerce → Partners (tabs: Overview, Partners, Commissions, Settings link)
│   │   ├── SettingsPage.php        # WC_Settings_Page subclass: WooCommerce → Settings → Partners
│   │   ├── Overview.php            # KPI tiles + 30-day chart
│   │   ├── ListTables/             PartnersTable.php CommissionsTable.php  (WP_List_Table)
│   │   ├── PartnerEdit.php         # approve/reject/suspend, rate override, upline change (audited)
│   │   ├── OrderMetaBox.php        # HPOS-aware metabox: partner + commissions, manual re-assign
│   │   ├── UserProfile.php         # link on WP user screen → partner record
│   │   └── Notices.php
│   │
│   ├── Reports/
│   │   └── ReportQuery.php         # aggregate SQL (by status, by partner, by day), transient-cached
│   │
│   ├── Emails/
│   │   ├── EmailsRegistry.php      # adds classes to `woocommerce_email_classes`
│   │   ├── ApplicationReceived.php ApplicationApproved.php ApplicationRejected.php
│   │   ├── NewReferralSale.php     NewDownlineJoined.php    CommissionApproved.php
│   │   ├── PartnerInvite.php       AdminNewApplication.php
│   │
│   ├── Privacy/
│   │   └── Privacy.php             # WP personal-data exporter/eraser + suggested privacy-policy text
│   │
│   └── Support/
│       ├── Crypto.php              # libsodium secretbox for IC/TIN/bank (key: WCPP_ENCRYPTION_KEY in wp-config)
│       ├── Mask.php                # "Ah*** T***", "a***@gmail.com"
│       ├── Money.php               # rounding helpers, wc_price wrapper
│       └── Template.php            # locate/override templates (theme/woocommerce/wcpp/…)
│
├── templates/                      # overridable via yourtheme/wc-partner-program/
│   ├── myaccount/  partner-dashboard.php  links.php  customers.php  downline.php
│   │               commissions.php  payout-details.php  apply.php  pending.php
│   └── emails/     (html + plain for each email)
│
├── assets/
│   ├── css/  partner.css  admin.css
│   └── js/   partner.js (copy-to-clipboard, QR)  admin-overview.js  vendor/chart.umd.min.js  vendor/qrcode.min.js
│
├── languages/wc-partner-program.pot
│
└── tests/
    ├── bootstrap.php
    ├── Unit/          RateResolverTest BaseCalculatorTest AttributionTest MaskTest CryptoTest
    ├── Integration/   OrderFlowTest RefundTest OwnPurchaseTest InviteFlowTest HposTest
    └── e2e/           referral-block-checkout.spec.ts  invite-signup.spec.ts  refund.spec.ts
```

## 2. Database schema (v1)

```sql
wcpp_partners (
  id BIGINT UNSIGNED AUTO_INCREMENT PK,
  user_id BIGINT UNSIGNED NOT NULL UNIQUE,
  parent_id BIGINT UNSIGNED NULL,              -- upline partner id (1 level used)
  code VARCHAR(32) NOT NULL UNIQUE,            -- referral code, lowercase a-z0-9-
  status VARCHAR(20) NOT NULL,                 -- pending|active|suspended|rejected
  rate_direct DECIMAL(7,4) NULL,               -- NULL = use global
  rate_override DECIMAL(7,4) NULL,
  join_method VARCHAR(20) NOT NULL,            -- invite|application|admin
  payout_details LONGTEXT NULL,                -- encrypted JSON {bank, acct_no, acct_name, ic, tin}
  note TEXT NULL,
  created_at DATETIME NOT NULL, approved_at DATETIME NULL,
  KEY parent_id, KEY status
)

wcpp_referrals (
  id PK, order_id BIGINT UNSIGNED NOT NULL UNIQUE,
  partner_id BIGINT UNSIGNED NULL,             -- direct partner (NULL for pure own-purchase)
  customer_user_id BIGINT UNSIGNED NULL, customer_email_hash CHAR(64) NULL,
  method VARCHAR(20) NOT NULL,                 -- coupon|cookie|lifetime|own_purchase|manual
  order_total DECIMAL(19,4), base_amount DECIMAL(19,4), currency CHAR(3),
  created_at DATETIME, KEY partner_id, KEY created_at
)

wcpp_commissions (
  id PK, referral_id BIGINT UNSIGNED NOT NULL, order_id BIGINT UNSIGNED NOT NULL,
  partner_id BIGINT UNSIGNED NOT NULL,         -- who earns (snapshot at order time)
  level TINYINT NOT NULL,                      -- 0 direct, 1 upline
  type VARCHAR(20) NOT NULL,                   -- direct|override|own_purchase|adjustment
  base_amount DECIMAL(19,4), rate DECIMAL(7,4), amount DECIMAL(19,4), currency CHAR(3),
  status VARCHAR(20) NOT NULL,                 -- pending|approved|rejected|paid
  approve_after DATETIME NULL, payout_id BIGINT UNSIGNED NULL,
  created_at DATETIME, updated_at DATETIME,
  KEY partner_status (partner_id, status), KEY order_id, KEY created_at
)

wcpp_customer_links (
  id PK, partner_id BIGINT UNSIGNED NOT NULL,
  customer_user_id BIGINT UNSIGNED NULL UNIQUE, customer_email_hash CHAR(64) NOT NULL UNIQUE,
  first_order_id BIGINT UNSIGNED NULL, created_at DATETIME, KEY partner_id
)

wcpp_clicks (
  id PK, partner_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(10),  -- ref|invite
  landing_url VARCHAR(255), referrer VARCHAR(255), ip_hash CHAR(64), created_at DATETIME,
  converted_order_id BIGINT UNSIGNED NULL, KEY partner_created (partner_id, created_at)
)

wcpp_payouts (                                 -- created now, used in phase 2
  id PK, partner_id, amount DECIMAL(19,4), currency CHAR(3), method VARCHAR(20),
  reference VARCHAR(64), status VARCHAR(20), batch_id VARCHAR(32), created_at, paid_at
)

wcpp_audit_log (
  id PK, object_type VARCHAR(20), object_id BIGINT UNSIGNED, action VARCHAR(40),
  before_json LONGTEXT NULL, after_json LONGTEXT NULL, user_id BIGINT UNSIGNED, created_at DATETIME,
  KEY object (object_type, object_id)
)
```

Email hashes use `hash_hmac('sha256', strtolower(email), wp_salt())`, so a lifetime link still matches a guest checkout without storing the raw email twice.

## 3. Business rules, written as code-level decisions

### 3.1 Who gets credited for an order (`Attribution::resolve(WC_Order)`)
1. **The customer is an active partner.** This is an own purchase.
   - Create a referral with `method = own_purchase` and no direct partner.
   - The partner's upline, if any, earns an `own_purchase` commission at the override rate.
   - Any cookie or coupon on the order is ignored, so partners can't route their own purchases through someone else's link.
2. **A partner coupon was used.** That coupon's partner is credited.
3. **A `wcpp_ref` cookie is present and valid.** The cookie's partner is credited (last click wins).
4. **A lifetime link exists** for this customer (matched by user ID or email hash). The linked partner is credited.
5. **Otherwise** nothing is created.

Guards:
- The direct partner must be `active`.
- The direct partner's user ID and email must not match the customer's.
- An `active` upline is required for an override. If the upline is suspended or rejected, their override is skipped; the direct commission is still paid.

When steps 2–4 credit a partner and no lifetime link exists yet, one is created. The first partner to bring a customer in keeps them; a later cookie earns that partner commission on that order only and does **not** steal the lifetime link.

### 3.2 Which commission rows are created
| Scenario | L0 row | L1 row |
|---|---|---|
| Referred sale by partner P | P · `direct` · P.rate_direct or global (5%) | P.parent · `override` · parent.rate_override or global (5%) |
| Own purchase by partner R | none | R.parent · `own_purchase` · parent.rate_override or global (5%) |

- **Commissionable base:** the sum of line totals after discounts. Tax, shipping and fees are excluded; each exclusion is a setting.
- **Snapshots:** the rate and the upline at order time are stored on the row. Changing someone's upline later doesn't change past commissions.

### 3.3 Commission stages
- **When rows are created:** the first time the order reaches a "paid" status. These statuses are configurable (default `processing`, `completed`). Rows start as `pending`, with `approve_after = now + 30 days`.
- **Approval:** an Action Scheduler job runs daily (`wcpp_approve_due`) and sets due `pending` rows to `approved`. Each row is checked again at that moment: the order must still be in a paid status and not fully refunded.
- **Order cancelled, failed or fully refunded:** `pending`/`approved` rows become `rejected`.
- **Partial refund:** the base is recalculated from the order after the refund, and the change is recorded as an `adjustment` row with a negative amount and the same status rules.
- **Already paid (phase 2):** the negative adjustment carries over into the next payout.
- **Idempotency:** a unique `order_id` on referrals, plus a creation guard keyed on order meta `_wcpp_processed`.

## 4. Hook map

| Hook | Handler | Purpose |
|---|---|---|
| `before_woocommerce_init` | `Compat` | Declare HPOS + `cart_checkout_blocks` compatibility |
| `plugins_loaded` (after WC) | `Plugin::boot` | Abort with an admin notice if WC is missing |
| `init` | `ReferralRouter`, `MyAccount` | Rewrite `/ref/{code}/` and `/join/{code}/`; `partner` endpoint |
| `template_redirect` | `ReferralRouter` | Handle `?ref=`; set cookie; log click; 302 to the clean URL |
| `woocommerce_store_api_checkout_order_processed` | `Checkout` | **Block checkout:** run Attribution, save `_wcpp_*` order meta |
| `woocommerce_checkout_order_processed` | `Checkout` | Classic fallback (same handler) |
| `woocommerce_order_status_changed` | `OrderStatus` | Create commissions on paid statuses; reject on cancel/fail |
| `woocommerce_order_refunded` / `woocommerce_order_partially_refunded` | `Refunds` | Adjust or reject |
| `wcpp_approve_due` (Action Scheduler, daily) | `Lifecycle` | Pending → approved after 30 days |
| `user_register` / `woocommerce_created_customer` | `Invitations` | If `wcpp_recruiter` cookie and "join as partner" ticked → partner with parent |
| `woocommerce_account_menu_items`, `woocommerce_account_partner_endpoint` | `MyAccount` | Partner area |
| `woocommerce_get_settings_pages` | `SettingsPage` | Settings tab |
| `woocommerce_email_classes` | `EmailsRegistry` | Register emails |
| `add_meta_boxes` (HPOS screen id via `wc_get_page_screen_id('shop-order')`) | `OrderMetaBox` | Partner info on the order |
| `wp_privacy_personal_data_exporters` / `_erasers` | `Privacy` | PDPA/GDPR tools |

## 5. Settings (`wcpp_settings`, WooCommerce → Settings → Partners)

| Key | Default |
|---|---|
| `rate_direct` | `5` (%) |
| `rate_override` | `5` (%) |
| `exclude_tax` / `exclude_shipping` / `exclude_fees` | yes / yes / yes |
| `paid_statuses` | `processing, completed` |
| `hold_days` | `30` |
| `cookie_days` | `30` |
| `attribution_model` | `last_click` |
| `lifetime_links` | yes |
| `invite_auto_approve` | yes |
| `open_applications` | yes (pending → admin approval) |
| `require_pdpa_consent` | yes; with a terms page ID |
| `payout_min` | `50` (used in phase 2) |
| `delete_data_on_uninstall` | no |

## 6. My Account → Partner (sub-tabs)

| Visitor state | Sees |
|---|---|
| Not a partner | The apply form, or "Invited by X: Join" if an invite cookie is present |
| Pending | "Application under review" |
| Active | **Dashboard** · **Links** · **Customers** · **Downline** · **Commissions** · **Payout details** |
| Suspended/rejected | A status message |

Sub-tab URLs look like `/my-account/partner/?tab=customers`, so only one rewrite endpoint is needed.

## 7. Admin (WooCommerce → Partners)

**Overview**
- KPI tiles for a selectable period: referred revenue, commissions pending / approved / paid, active partners, new applications.
- A 30-day chart of referred revenue and commissions.
- Top 10 partners.

**Partners**
- A list with status filters, search, and bulk approve/reject.
- A partner's edit screen: status, rates, upline (with search), payout details (unmasked only for users with the `wcpp_manage` capability), downline list, recent commissions, and audit log.

**Commissions**
- A list with filters (status, partner, type, date) and bulk approve/reject.
- A manual adjustment row with a reason.
- CSV export.

**Order screen:** a meta box showing the attributed partner and its commissions, with a re-assign control (audited).

**Settings:** a link to the WooCommerce settings tab.

## 8. Dev environment & tooling

The network here allows GitHub, Packagist, npm and Docker Hub, but not wordpress.org. So:

- **Local WordPress:** `@wordpress/env` (Docker). `.wp-env.json` points:
  - core at the `WordPress/WordPress` GitHub zip
  - WooCommerce at the `woocommerce/woocommerce` GitHub release zip
  - Hello Elementor at the `elementor/hello-theme` GitHub zip
  - Elementor itself is optional for testing.
- **PHP tests:** PHPUnit with the WordPress test library from `WordPress/wordpress-develop` on GitHub, with WooCommerce loaded. HPOS is switched on in the test bootstrap.
- **E2E tests:** Playwright (pre-installed Chromium) against wp-env, with a seed script that sets up products, a block Cart/Checkout, and Cash on Delivery for test orders.
- **CI:** a GitHub Actions workflow running `composer lint`, `composer stan`, `composer test`, and later `npm run e2e`.

On your staging site you just upload the plugin zip (`composer install --no-dev` + `zip`, via a `bin/build-zip.sh` script).

## 9. Build order (each step ends green)

| # | Step | Done when |
|---|---|---|
| 1 | Repo, composer/npm, PHPCS/PHPStan/PHPUnit config, wp-env, CI | `composer test` passes a smoke test; the site boots with WC + the theme |
| 2 | Bootstrap, compat declarations, Installer + Schema + Migrations, Settings | Activating creates 7 tables; the WC Features page shows the plugin as compatible |
| 3 | Domain entities + repositories, Mask, Crypto, Money | Unit tests for repositories, masking and encryption round-trip |
| 4 | PartnerService, Roles, ApplyForm, Invitations, emails (application/approved/invite/downline) | Applying → pending; invite signup → active partner with parent |
| 5 | ReferralRouter, Cookie, ClickLogger, Coupons | Visiting `/ref/abc/` sets the cookie and logs a click |
| 6 | Attribution, BaseCalculator, RateResolver, CommissionCreator, Checkout/OrderStatus hooks | Block checkout order → referral + L0/L1 rows (integration + E2E) |
| 7 | Lifecycle (Action Scheduler), Refunds, own-purchase rule | 30-day approval; refund/cancel/partial refund tests pass |
| 8 | My Account partner area (all tabs), shortcodes, QR, copy link | The partner sees stats, links, masked customers, downline and commissions |
| 9 | Admin: menu, Overview + ReportQuery, list tables, partner edit, order metabox, audit log | The admin can run the whole MVP without touching the DB |
| 10 | Privacy exporter/eraser, POT file, README, build-zip | Installable zip; checklist passes on a fresh site |

## 10. Phase 1 acceptance checklist
- [ ] Works with HPOS **on** and **off**; no direct `wp_posts` order queries
- [ ] Block checkout: link, coupon and lifetime attribution all credit the right partner
- [ ] 5% direct and 5% upline by default; per-partner overrides respected
- [ ] Own purchase by a recruit → the upline earns 5% and the recruit earns 0
- [ ] Self-referral blocked; suspended upline skipped
- [ ] Pending → approved after 30 days; cancel or full refund → rejected; partial refund → proportional adjustment
- [ ] Invite link → auto-approved partner under the inviter; open application → pending
- [ ] Partners see only masked customer data; IC, TIN and bank details are encrypted at rest
- [ ] All forms nonce-protected and capability-checked; PHPCS and PHPStan clean
