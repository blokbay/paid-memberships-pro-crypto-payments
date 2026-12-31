<p align="center"><img src=".github/blokbay-logo.png" alt="Blokbay" height="48"></p>

# Blokbay Crypto Payment Gateway for Paid Memberships Pro – Decentralized USDT & USDC

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**Full guide, FAQ and setup in 16 languages: [Crypto payment gateway for Paid Memberships Pro](https://blokbay.com/crypto-payment-gateway/paid-memberships-pro)**

Crypto payment gateway for Paid Memberships Pro (PMPro): a WordPress plugin that lets membership sites, communities, newsletters and course creators sell one-time and recurring membership levels paid in USDT, USDC, ETH, Bitcoin or SOL, straight to their own wallet. 1% per payment, no monthly fee. License GPL-2.0-or-later.

## How recurring memberships work in crypto
A crypto wallet cannot be charged automatically, and this plugin never tries to. Every renewal is a payment link:
1. At checkout the member pays the first period in crypto and gets the membership level.
2. A few days before the renewal date (7 by default) the member receives an email with a **Pay now** link.
3. On the renewal date a pending renewal order is created and reminders follow on the days you choose.
4. If the renewal is still unpaid at the end of the grace period (7 days by default), the level expires and the member receives a link to join again.
5. A payment that arrives after expiry is still recorded (the funds are already in your wallet) and the level is given again for one period.

## What you get
- A **Crypto (Blokbay)** gateway in Memberships > Settings > Payment Gateways.
- One-time levels, recurring levels with any billing cycle, free first period, trial amounts and billing limits.
- Renewal emails with a signed **Pay now** link, reminders, grace period and expiry, all as settings.
- Signed webhooks (HMAC SHA-256), status check on return, idempotent payment creation.
- Translations in 16 languages.

## Install
1. Install and activate Paid Memberships Pro 3.5 or later. PMPro is no longer in the WordPress.org directory: download the free core plugin from [paidmembershipspro.com](https://www.paidmembershipspro.com/) or its GitHub repository.
2. Download `blokbay-crypto-payment-gateway-for-paid-memberships-pro.zip` from [Releases](../../releases/latest) and upload it in Plugins > Add New Plugin > Upload Plugin.
3. Blokbay dashboard > **Payments on your site** (https://blokbay.com/dashboard/gateway): add your wallet addresses, create the **secret key**, copy the **public key** and the **webhook signing secret**.
4. Memberships > Settings > Payment Gateways > **Crypto (Blokbay)**: paste the three keys, check the renewal settings and save.
5. In the Blokbay dashboard set the webhook URL shown on the settings page (`https://your-site/?blokbay-pmpro-listener=1`) and press *Send a test event*.
6. Choose **Crypto (Blokbay)** as the payment gateway, environment *Live/Production*.
7. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, buy a level and press "Simulate payment" on the payment page: no money moves. While test mode is on, real memberships can also be activated without any payment, so turn it off before real sales.

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real memberships on your site can also be activated without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

## Facts
| | |
|---|---|
| What it is | WordPress plugin that adds a crypto payment gateway to Paid Memberships Pro |
| Coins | USDT, USDC, ETH, BTC, SOL |
| Networks | Ethereum, BNB Smart Chain, Arbitrum, Polygon, Base, Solana, Bitcoin (BTC from the equivalent of 100 USD) |
| Membership currencies | USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD, AED |
| Fee | 1% per payment, no monthly fee, no setup fee |
| Custody | Non-custodial: each payment goes from the member to your own wallet |
| Documents | None required to start |
| Renewal model | Email with a Pay now link before each renewal (no automatic wallet charge) |
| Requirements | WordPress 6.7+, Paid Memberships Pro 3.5+ (tested with 3.9.3), PHP 7.4+ |
| License | GPL-2.0-or-later |
| Version | 1.2.0 |

## Optional chat button (since 1.2.0)
Off by default. In **Settings > Blokbay Chat** write your @nickname and turn the button on: your site shows a plain link that opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your members sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. No script and no request from your site; never on the cart and checkout pages.

## Limits
- Blokbay works as the **primary** payment gateway of Paid Memberships Pro: it cannot yet be offered next to Stripe or PayPal on the same checkout.
- Renewals are never charged automatically; each renewal is a payment link.
- The payment method of a subscription cannot be updated from the billing page (nothing is stored).
- There is no refund button: refunds are sent by you from your wallet.

## FAQ
**How do I accept crypto payments for memberships in WordPress?**
Install Paid Memberships Pro and this plugin, paste your Blokbay keys in Memberships > Settings > Payment Gateways > Crypto (Blokbay) and choose it as the payment gateway. Members then pay their level in USDT, USDC, ETH, BTC or SOL.

**Can I sell recurring membership subscriptions paid in crypto?**
Yes. Recurring levels are renewed with a Pay now link sent by email before each renewal date, with reminders and a grace period. Nothing is charged automatically.

**Where do I download Paid Memberships Pro now that it left WordPress.org?**
From paidmembershipspro.com or the PMPro GitHub repository. This gateway works with that free core plugin.

**Can I use Blokbay together with Stripe or PayPal in PMPro?**
Not on the same checkout yet: Blokbay must be the primary payment gateway.

**Who holds the money?**
You do. Payments go straight to your wallet; Blokbay never holds them and has no balance in your name.

**I use MemberPress. What can I do?**
MemberPress has no Blokbay gateway. You can sell the membership as a WooCommerce product with a third-party WooCommerce sync and the Blokbay WooCommerce gateway, or move to Paid Memberships Pro with this plugin.

Docs: https://blokbay.com/docs/api · All plugins: https://blokbay.com/crypto-payment-gateway#plugins · Ecosystem guide: https://blokbay.com/guides/blokbay-ecosystem-crypto-payment-plugins · Terms: https://blokbay.com/terms · Privacy: https://blokbay.com/privacy · Support: mail@blokbay.com
