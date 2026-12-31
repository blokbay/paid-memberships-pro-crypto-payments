=== Blokbay Crypto Payment Gateway for Paid Memberships Pro – Decentralized USDT & USDC ===
Contributors: blokbay
Tags: crypto payment gateway, paid memberships pro, crypto subscriptions, usdt, bitcoin
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Decentralized Crypto Payment Gateway for Paid Memberships Pro: memberships in USDT, USDC, ETH, BTC and SOL to your wallet. 1% fee.

== Description ==

Decentralized Crypto Payment Gateway. Blokbay Crypto Payment Gateway for Paid Memberships Pro lets membership sites, communities, newsletters and course creators accept crypto for one-time and recurring membership levels. Members pay in USDT, USDC, ETH, Bitcoin or SOL on a Blokbay payment page with your site name, and the membership level is given as soon as the payment is confirmed.

Recurring levels work without automatic charges: before each renewal date the member receives an email with a "Pay now" link. If the renewal is not paid by the end of the grace period you choose, the membership expires.

= Why accept crypto for memberships with Blokbay =

* **The money arrives in your wallet right away.** When the member pays from a connected wallet, the payment is split in the same transaction by a public smart contract on the EVM networks: your share goes straight to your own wallet. When the member pays by address and QR code, they make two exact transfers, one of them to your address (Bitcoin always works this way).
* **Blokbay never holds your funds.** There is no balance on our side, so there is nothing to be held, frozen or released later.
* **No paperwork.** Open your Blokbay account with your email, add your wallet addresses and create your keys. No documents to send.
* **Simple pricing.** A fixed 1% of each payment, withheld automatically: your wallet receives 99%. No monthly fee, no setup fee. The member pays the network fee of their own transfer.
* **No chargebacks.** A confirmed blockchain transfer cannot be reversed by the payer.

= Facts =

* Works with: Paid Memberships Pro 3.5 or later (tested with 3.9.3), WordPress 6.7 or later, PHP 7.4 or later.
* Coins and networks: USDT and USDC on Ethereum, BNB Smart Chain (BSC), Arbitrum, Polygon and Solana; USDC on Base; ETH on Ethereum, Base and Arbitrum; SOL on Solana; Bitcoin (BTC) from the equivalent of 100 USD.
* Membership currencies: USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED. The member pays in crypto at the current exchange rate.
* Level types: one-time payment, recurring (any billing cycle), free first period followed by paid renewals, trial amounts, billing limits.
* Fee: 1% of each payment. No monthly cost.
* Ready for translation: the language packs come from translate.wordpress.org.
* License: GPLv2 or later.

= How renewals work =

1. At checkout the member pays the first period in crypto and gets the level.
2. A few days before the renewal date (7 by default) the member receives an email with a "Pay now" link. Opening the link creates the renewal order and opens the payment page.
3. On the renewal date, if the member has not paid yet, the renewal order is created as pending and reminders follow on the days you choose (on the renewal date and three days later by default).
4. If the renewal is still unpaid at the end of the grace period (7 days by default), the level expires and the member receives an email with the link to join again.
5. A payment that arrives after the level expired is still recorded, because the funds are already in your wallet: the level is given again for one period.

Members can cancel from their account page as usual: no further links are sent and the level stays active until the end of the period already paid.

= Optional: a private chat button =

Give your members a private way to write to you: turn on the chat button in Settings > Blokbay Chat, write your @nickname and a button on your site opens an end-to-end encrypted chat with you on [Blokbay Chat](https://chat.blokbay.com/). You and your members sign in with a crypto wallet such as MetaMask: no password, no email, no phone number. The button is off by default, it is a plain link and it never appears on the cart and checkout pages. Your members can also send you USDC or USDT in the chat; the fee is 1% and is paid by the person who receives.

= Security =

* Signed webhooks (HMAC SHA-256, 5 minute tolerance), checked in constant time, with amount, currency and order reference checked before a membership is given.
* Idempotent payment creation: a repeated attempt for the same order reuses the open payment.
* "Pay now" and return links are signed for their own order or subscription.
* The return to your site checks the payment status with the Blokbay API, so the membership is given even when the webhook is late.

= Limits =

* Renewals are never charged automatically: a crypto wallet cannot be charged without its owner, so each renewal is a payment link.
* Blokbay works as the primary payment gateway of Paid Memberships Pro. It cannot yet be offered next to another gateway on the same checkout.
* The payment method of a subscription cannot be "updated" from the billing page, because nothing is stored.
* Refunds are sent by you from your wallet; there is no refund button.

You remain responsible for your site, your memberships and your obligations towards your members and the authorities.

== External services ==

This plugin connects to the Blokbay payments service (https://blokbay.com), which is needed to create and confirm crypto payments. Nothing is sent until a member chooses to pay, or until an administrator presses one of the buttons of the settings page described below.

What is sent and when:

* Opening the plugin settings page sends nothing. In the admin area the plugin contacts Blokbay only when an administrator presses one of the buttons below.
* "Connect with Blokbay" (button in the settings): the plugin first asks `https://blokbay.com/api/v1/connect/status` whether the one-click connection is available (no site or user data is sent; the answer is cached for up to 6 hours). The browser is then sent to `https://blokbay.com/connect` with the address of the site, the address to come back to, the webhook address of the site, the platform name ("pmpro"), the language of the administrator, a random state and a code challenge. After the administrator confirms on blokbay.com, the plugin sends the one-time code and its code verifier to `https://blokbay.com/api/v1/connect/token` and receives the API keys of the account, which it saves in the plugin settings.
* "Start with just a wallet" (Activate button): the plugin sends to `https://blokbay.com/api/v1/connect/express` the address of the site, its webhook address, the platform name, the language, and the email and wallet address typed in the form. Blokbay creates an account for that email and answers with the API keys.
* "Check connection" (button in the Status panel of the settings; it also runs once right after a successful "Connect with Blokbay" or "Activate"): the plugin asks `https://blokbay.com/api/v1/connect/status` (no data is sent) and `https://blokbay.com/api/v1/account` with your secret key. Blokbay answers with yes/no flags (wallet set, webhook set and its host name), the coins the account can receive and the amount and date of the last payment received. No customer data is sent. The answer is kept for one day to show the panel.
* When a member checks out, or opens a "Pay now" link of a renewal, the plugin sends to `https://blokbay.com/api/v1/payments`, with your secret key: the order amount and currency, a reference (`pmpro-` followed by the order code), a description (level name and site name), the email of the member, the return address on your site (it contains the order code and a signed key) and the cancel address, with an `Idempotency-Key` header built from the order code and the amount. The member is then redirected to the Blokbay payment page `https://blokbay.com/pay/<payment id>`.
* When the member comes back, when a "Pay now" link is opened again, or when an admin rechecks a pending order, the plugin asks `https://blokbay.com/api/v1/payments/<payment id>` for the payment status (no member data is sent).
* Blokbay sends signed webhook requests to your site (`https://your-site/?blokbay-pmpro-listener=1`) when a payment is paid or expires. The plugin only reads them.

Blokbay Chat (https://chat.blokbay.com), only if you turn on the optional chat button:

* The chat button is off by default. When you turn it on in Settings > Blokbay Chat, the plugin puts on your site a link to `https://chat.blokbay.com/@your-nickname`. Blokbay Chat is a messaging service operated by Blokbay, the author of this plugin.
* The plugin itself sends no data to Blokbay Chat, neither from your site nor from your dashboard: no remote request, no script, font, image or iframe from outside, no cookie. It cannot check whether a nickname exists.
* When someone clicks the button, or a link to the chat in the settings page, their browser opens chat.blokbay.com in a new tab, as with any other link. The address contains your nickname and nothing about the visitor, the page or the product, and the button asks the browser not to tell the chat which page the visitor came from. From then on the visitor is using Blokbay Chat, under its own terms.
* Terms of use of Blokbay Chat: https://chat.blokbay.com/terms
* What Blokbay Chat stores and for how long: https://chat.blokbay.com/what-we-store

No data is sent to any other service, and the plugin does not collect usage statistics. The renewal emails are sent by your own WordPress site.

Terms and privacy of the Blokbay payments service:

* Terms of service: https://blokbay.com/terms
* Privacy policy: https://blokbay.com/privacy
* API documentation: https://blokbay.com/docs/api

== Installation ==

1. Install and activate Paid Memberships Pro (3.5 or later).
2. Install this plugin from Plugins > Add New (search "Blokbay Paid Memberships Pro"), or upload the zip in Plugins > Add New > Upload Plugin, then activate it.
3. Open your Blokbay dashboard at https://blokbay.com/dashboard/gateway ("Payments on your site"): add your wallet addresses, create the secret key (shown only once) and copy the public key and the webhook signing secret.
4. In Memberships > Settings > Payment Gateways, open "Crypto (Blokbay)", paste the three keys, check the renewal settings and save.
5. In the Blokbay dashboard set the webhook URL shown on the settings page (`https://your-site/?blokbay-pmpro-listener=1`) and press "Send a test event".
6. In Memberships > Settings > Payment Gateways choose "Crypto (Blokbay)" as the payment gateway, with the environment "Live/Production".
7. Test it: in the Blokbay dashboard, under Payments on your site, turn on Test mode, buy a level and press "Simulate payment" on the payment page: no money moves. While test mode is on, real memberships can also be activated without any payment, so turn it off before real sales.

== Frequently Asked Questions ==

= How do I accept crypto payments for memberships in WordPress? =

Install Paid Memberships Pro and this plugin, paste your Blokbay keys in Memberships > Settings > Payment Gateways > Crypto (Blokbay) and choose it as the payment gateway. Members then pay their level in USDT, USDC, ETH, BTC or SOL.

= Can I sell recurring subscriptions paid in crypto? =

Yes. Recurring levels are renewed with a "Pay now" link sent by email before each renewal date, with reminders and a grace period. Nothing is charged automatically, so members are never charged by surprise.

= What happens if a member does not pay the renewal? =

The membership stays active during the grace period you choose. At the end of the grace period the level expires and the member receives an email with the link to join again.

= Does Blokbay hold my money? =

No. Payments from a connected wallet are split in the same transaction and your share goes straight to your wallet. Payments by address and QR code are two exact transfers made by the member, one of them to your address. Blokbay has no balance in your name.

= How much does it cost? =

A fixed 1% of each payment, withheld automatically. There is no monthly fee and no fixed cost.

= Do I have to send documents to open an account? =

No. You open the account with your email and add your wallet addresses.

= Can members pay with Bitcoin? =

Yes, from the equivalent of 100 USD. Smaller amounts can be paid with USDT, USDC, ETH or SOL.

= Is Paid Memberships Pro still available after it left WordPress.org? =

Yes. The free core plugin is distributed by its authors from paidmembershipspro.com and from their GitHub repository. This gateway works with it.

= Can I use Blokbay together with Stripe or PayPal? =

Not on the same checkout yet: Blokbay must be the primary payment gateway of Paid Memberships Pro.

= Is there a test mode? =

Yes. In the Blokbay dashboard (https://blokbay.com/dashboard/gateway, "Payments on your site") turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real memberships on your site can also be activated without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.

= Can members write to me in private from my site? =

Yes, if you turn on the chat button. Open [chat.blokbay.com](https://chat.blokbay.com/), sign in with your crypto wallet and choose your @nickname, then go to Settings > Blokbay Chat in WordPress, write the nickname, turn the button on and save. Your members need a crypto wallet such as MetaMask to sign in. Messages are end-to-end encrypted: only you and your member can read them. If you also use the plugin Blokbay Chat Button, the button appears once.

= Where do I get support? =

Use the support forum of this plugin or write to mail@blokbay.com.

== Screenshots ==

1. The checkout with "Pay with crypto".
2. The Blokbay payment page: the member chooses the coin and pays from their wallet.
3. Memberships > Settings > Payment Gateways > Crypto (Blokbay): keys and renewal rules.
4. The renewal email with the "Pay now" link.

== Changelog ==

= 1.2.0 =
* New, optional and off by default: a chat button that opens an end-to-end encrypted chat with you on Blokbay Chat. Turn it on in Settings > Blokbay Chat with your @nickname. It is a plain link: no script, no request from your site, never on the cart and checkout pages.
* No change to how payments work. If you do not turn the button on, nothing changes on your site.
* Tested with WordPress 7.2.

= 1.1.1 =
* Privacy: opening the settings page no longer contacts Blokbay. The connection check runs only when you press "Check connection" (new button in the Status panel), "Connect with Blokbay" or "Activate".
* Translations are no longer bundled in the plugin: WordPress loads them from translate.wordpress.org. The .pot file stays in /languages.
* The "External services" section of this readme lists every request to blokbay.com, with what is sent and when.

= 1.1.0 =
* Connect with Blokbay in one click: a button in the settings signs you in to Blokbay, lets you confirm your wallet address and brings you back with the API keys and the webhook set up. Nothing to copy.
* Start with just a wallet: enter a wallet address and an email in the settings and press Activate; payments go straight to that wallet.
* New "Status" panel in the settings: connection, wallet, signed test event from Blokbay and last payment, with a link to fix what is missing.
* Customers only see the coins your account can really receive (Bitcoin and SOL only when you have added those addresses).
* Help box for store owners who do not have a wallet yet.
* Saved keys keep working: sites already set up need no action.

= 1.0.0 =
* First release: crypto payment gateway for Paid Memberships Pro with one-time and recurring levels, renewals with "Pay now" links, reminders, grace period and expiry, late payments recorded, signed webhooks, status check on return, translations in 15 languages.

== Upgrade Notice ==

= 1.2.0 =
New optional chat button, off by default. Payments and your saved settings do not change.

= 1.1.1 =
The settings page makes no request to Blokbay until you press a button. Translations now come from translate.wordpress.org.

= 1.1.0 =
One-click setup with "Connect with Blokbay", a wallet-only start and a status panel. Saved keys keep working.

= 1.0.0 =
First release.
