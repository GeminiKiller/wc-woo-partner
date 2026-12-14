# Partner Program for WooCommerce

A partner (affiliate) program for WooCommerce. Partners earn commission on the sales they refer. They can also recruit one level of partners into their own team and earn on that team's sales and purchases. Reports and payouts are included.

Built for a single Malaysian store: MYR payouts, Malaysian banks, PDPA consent, and the IC/TIN details needed for CP58.

## Features

- **Partners**
  - Customers can apply, and you approve or reject them. You can also turn applications off so the program is invite-only.
  - Invite links (`/join/CODE/`) sign new partners up straight into the inviter's team, approved automatically by default.
  - Admins can also add partners themselves.
- **Tracking**, in this order of priority:
  1. The buyer is a partner: their upline earns the team rate and the buyer earns nothing.
  2. Partner coupon.
  3. Referral link (`?ref=CODE` or `/ref/CODE/`), with a 30-day cookie.
  4. Lifetime customer link: the first partner to refer a customer keeps them.
- **Commissions**
  - Default rates: 5% direct, plus 5% team commission for the upline (one level only).
  - Both rates can be changed store-wide or per partner.
  - Tax, shipping and fees are excluded by default.
- **Commission stages:** pending → approved after 30 days (a nightly job) → paid.
  - A cancelled order rejects its commissions.
  - A refund reduces them proportionally.
  - A refund after payout creates a negative adjustment that comes off the next payout.
- **Payouts**
  - Approved balances above RM 50.
  - Exported as a generic bank CSV that you fill into a CIMB (or other bank) bulk transfer.
  - Then you mark them as paid, and the partner is emailed.
- **Partner area** (My Account → Partner Program, or the `[wcpp_dashboard]` shortcode). Tabs:
  - dashboard with stats
  - links and invite (including email invites)
  - my customers (masked names and emails)
  - my team
  - commissions
  - payouts, with bank/IC/TIN details stored encrypted
- **Admin screens** (WooCommerce → Partners)
  - Overview: KPIs, daily chart, top partners.
  - Partner list with bulk approve.
  - Partner page: status, code, upline, rates, team, audit log.
  - Commission list with filters, bulk actions, CSV export and manual adjustments.
  - Payouts.
  - A partner box on each order, with manual re-assignment.
- **Emails** (all under WooCommerce → Settings → Emails): application received/approved/rejected, admin new application, new referral sale, new team member, commissions approved, invitation, payout sent.
- **Compatibility:** works with HPOS and the block Cart/Checkout. Personal-data export/erase tools and suggested privacy-policy text are included. WP-CLI commands: `wp wcpp approve-due|create|list`.

## Install

1. Run `bin/build-zip.sh` → `dist/wc-partner-program-<version>.zip`, then upload it under Plugins → Add New → Upload.
2. **Before** any partner enters bank details, add this to `wp-config.php` and never change it afterwards:
   ```php
   define( 'WCPP_ENCRYPTION_KEY', 'a-long-random-string' );
   ```
3. Turn on **WooCommerce → Settings → Accounts & Privacy → "Allow customers to create an account on the My account page"**. Invite links need it.
4. Check the defaults in **WooCommerce → Settings → Partners** and pick your Partner Terms page.
5. If you use permalinks other than "Post name", visit Settings → Permalinks once.

## Tests

Both suites run against a real WordPress + WooCommerce site and **wipe the plugin's tables**. Use a dev site only.

```bash
WCPP_ALLOW_DESTRUCTIVE_TESTS=1 wp eval-file tests/integration/run.php       # 61 checks: rules, refunds, payouts, reports
BASE_URL=http://localhost:8080 WP_PATH=/path/to/site node tests/e2e/run.cjs  # browser: block checkout + invite signup + screens
```

The browser test expects:
- Cash on delivery enabled
- registration enabled
- the partners created by the integration test
- a product with the ID in `PRODUCT_ID` (default 10)

## Extending

Filters:
- `wcpp_rate_direct`
- `wcpp_rate_override`
- `wcpp_commission_base`
- `wcpp_item_is_commissionable` (use it to exclude products or categories)
- `wcpp_attribution_result`
- `wcpp_banks`
- `wcpp_send_email`

Actions:
- `wcpp_partner_created`
- `wcpp_partner_approved`
- `wcpp_partner_status_changed`
- `wcpp_commissions_created`
- `wcpp_referral_click`

Themes can override templates in `yourtheme/wc-partner-program/`.
