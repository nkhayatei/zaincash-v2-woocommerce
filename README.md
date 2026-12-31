# ZainCash Payment Gateway v2 for WooCommerce

An open-source WooCommerce payment gateway plugin integrating directly with **ZainCash Payment Gateway API v2** (`https://docs.zaincash.iq`), built without third-party payment aggregators.

- **Author:** Nader Abdulla Al-Jaf
- **Contact:** `+9647507408879`
- **Email:** `eng.nadirabdulla@gmail.com`
- **License:** GPLv2 or later

## Features

- **ZainCash API v2 Flow:**
  - OAuth2 `client_credentials` token generation & caching (`POST /oauth2/token`)
  - Transaction initialization (`POST /api/v2/payment-gateway/transaction/init`) with UUID v4 `externalReferenceId`
  - Pure-PHP `HS256` JWT signature verification on callback & webhook tokens (zero external dependencies)
  - Server-side confirmation via Transaction Inquiry API (`GET /api/v2/payment-gateway/transaction/inquiry/{transactionId}`)
  - Production Webhook handler (`?wc-api=wc_zaincash_v2_webhook` / `/wc-api/wc_zaincash_v2_webhook/`) with `eventId` idempotency
- **WooCommerce Compatibility:**
  - Classic Checkout & **WooCommerce Checkout Blocks**
  - **HPOS** (High-Performance Order Storage) compatible
  - Direct **IQD** support + optional **USD ($) to IQD** automatic conversion with configurable exchange rate and rounding (`1 IQD`, nearest `250 IQD`, or ceil `250 IQD`)
- **Branding & Diagnostics:**
  - Selectable ZainCash SVG/PNG icons and custom *Pay with ZainCash* buttons (Primary, Secondary, Disabled states)
  - Optional Zain brand webfont (`WOFF2` / `WOFF`) scoped to the ZainCash checkout section
  - Built-in **Test OAuth2 Connection** diagnostic button and WooCommerce logger (`zaincash-v2`)

## Installation

1. Download `zaincash-v2-woocommerce.zip` from the [Releases](https://github.com/nkhayatei/zaincash-v2-woocommerce/releases) page (or zip the plugin folder).
2. In WordPress Admin, go to **Plugins > Add Plugin > Upload Plugin** and upload the `.zip` file.
3. Activate the plugin.
4. Go to **WooCommerce > Settings > Payments > ZainCash (Gateway v2) > Manage**.

## Configuration

1. **Test / UAT First:**
   - Set **Environment** to `Test / UAT (Sandbox)`.
   - **Test (UAT) API Link:** `https://pg-api-uat.zaincash.iq`
   - **Production API Link:** `https://pg-api.zaincash.iq`
   - Enter your `Client ID`, `Client Secret / API Key` (single line, no spaces), and `MSISDN`.
   - If your store prices are in USD (`$`), keep **Convert USD ($) orders to IQD automatically** checked and set your **USD to IQD Exchange Rate**.
   - Click **Save changes** and test connectivity with **Test OAuth2 Connection**.
2. **Going Live (Production):**
   - Switch **Environment** to `Production (Live)` and enter your Production `Client ID`, `Client Secret / API Key`, and `MSISDN`.
   - Share your **Production Webhook URL** (shown on the plugin settings page, e.g. `https://yourdomain.com/wc-api/wc_zaincash_v2_webhook/`) with the ZainCash onboarding team.

## UAT Sandbox Test Credentials & Wallets (`docs.zaincash.iq`)

- **UAT Base URL:** `https://pg-api-uat.zaincash.iq`
- **Test Merchant Credentials:**
  - **MSISDN:** `9647829744545`
  - **Client ID:** `758055f4a8044779a35f6ceb69f858b3`
  - **Client Secret:** `bibLCGTxVAig5To3OLLKPJQMlRR7Pefp`
- **Test Customer Wallets** (PIN: `1111`, OTP: `111111`):
  - `9647802999569`
  - `9647829744432`
  - `9647829744464`
  - `9647829744474`

## Troubleshooting

- **Cloudflare `HTTP 403 (Attention Required!)` on `/oauth2/token`:**
  ZainCash's API edge uses Cloudflare WAF. If your hosting server's outbound IP is blocked, copy the **URL** and **`CF-Ray`** shown by **Test OAuth2 Connection** (or in **WooCommerce > Status > Logs > zaincash-v2**) and ask ZainCash Technical Support to allowlist your server's outbound IP.
- **Behind your own Cloudflare proxy?**
  Add a Cloudflare WAF Skip rule on your domain for paths containing `wc-api/wc_zaincash_v2` so Production webhooks from ZainCash are never challenged.
