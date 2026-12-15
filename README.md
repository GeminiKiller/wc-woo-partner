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
  - Products, variations and product categories can have their own rates (the **Partner rate** and **Upline rate** fields). For each order line the rate is: the product's (a variation's own first, then its parent's), else its category's (the lowest if it is in several), else the partner's own, else the store default. Set 0 to pay nothing on a product or category.
  - Tax, shipping and fees are excluded by default.
- **Possible self-referral flags**
  - A referred order is flagged when it has the same email, phone number, address or internet connection (IP) as the referring partner or their upline. Phone numbers match in any format (012-345 6789 = +60123456789).
  - Flagged commissions stay pending past the hold period until you review them (WooCommerce → Partners → Commissions → *Needs review only*, then **Mark reviewed** or **Reject**). A notice and the order screen show the reason. You can turn holding off in the settings and keep the flag as information only.
  - Partner IPs are kept only as keyed hashes (the last 10, recorded at login and on the partner page).
- **Commission stages:** pending → approved after 30 days (a nightly job) → paid.
  - A cancelled order rejects its commissions.
  - A refund reduces them proportionally.
  - A refund after payout creates a negative adjustment that comes off the next payout.
- **Payouts (manual bank transfer)**
  - The Payouts tab lists every active partner with an approved balance of RM 50 or more and bank details on file. Each row has copy buttons for account number, name, amount and a recipient reference (`COMMyymm CODE`).
  - Make the DuitNow/IBG transfer in CIMB, paste the bank's transaction reference into the row and click **Mark paid**. The balance is cleared, the partner is emailed, and the payout is logged with the reference and the admin who recorded it.
  - If the balance changed since the page loaded, the payout is not recorded, so you can't record a different amount from the one you transferred.
  - Partners who aren't payable yet are listed with the reason.
  - CSV exports: the current to-pay list, and yearly totals per partner with IC/TIN (a starting point for CP58).
  - **CIMB bulk upload:** CIMB doesn't publish the BizChannel bulk file layout. It comes from the BizConverter Excel template or the sample file inside BizChannel. When you move to bulk payments, get that template and the CSV export can be mapped to it.
- **Partner area** (My Account → Partner Program, or the `[wcpp_dashboard]` shortcode). Tabs:
  - dashboard with stats
  - links and invite (including email invites), WhatsApp/Facebook/Telegram share buttons, and a product picker that shows the rate earned on each product
  - share kit: ready-made messages (English and Bahasa Melayu by default) with the partner's link filled in, and banners to download or embed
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
  - Share kit: edit the ready-made messages (placeholders `{link}`, `{code}`, `{coupon}`, `{name}`, `{store}`) and pick banners from the Media Library.
  - A partner box on each order, with manual re-assignment.
- **Emails** (all under WooCommerce → Settings → Emails): application received/approved/rejected, admin new application, new referral sale, new team member, commissions approved, invitation, payout sent.
- **Compatibility:** works with HPOS and the block Cart/Checkout. Personal-data export/erase tools and suggested privacy-policy text are included. WP-CLI commands: `wp wcpp approve-due|create|list`.

## Install

1. Run `bin/build-zip.sh` → `dist/wc-partner-program-<version>.zip`, then upload it under Plugins → Add New → Upload.
2. **Before** any partner enters bank details, add this to `wp-config.php` and never change it afterwards:
   ```php
   define( 'WCPP_ENCRYPTION_KEY', 'a-long-random-string' );
   ```
3. In **WooCommerce → Settings → Accounts & Privacy → Account creation**, tick **On "My account" page** and save. Invite links need it.
4. Check the defaults in **WooCommerce → Settings → Partners** and pick your Partner Terms page.
5. If you use permalinks other than "Post name", visit Settings → Permalinks once.

## Tests

Both suites run against a real WordPress + WooCommerce site and **wipe the plugin's tables**. Use a dev site only.

```bash
WCPP_ALLOW_DESTRUCTIVE_TESTS=1 wp eval-file tests/integration/run.php       # 95 checks: rules, rates, flags, refunds, payouts, reports, share kit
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
- `wcpp_product_rate`
- `wcpp_fraud_flags`
- `wcpp_attribution_result`
- `wcpp_banks`
- `wcpp_send_email`

Actions:
- `wcpp_partner_created`
- `wcpp_partner_approved`
- `wcpp_partner_status_changed`
- `wcpp_commissions_created`
- `wcpp_commissions_flagged`
- `wcpp_referral_click`

Themes can override templates in `yourtheme/wc-partner-program/`.

## License

MIT. See [LICENSE](LICENSE).
