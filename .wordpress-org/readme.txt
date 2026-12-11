=== Kora Payment Gateway for WooCommerce ===
Contributors: Kora
Tags: payment gateway, WooCommerce, Kora, e-commerce, African payments
Requires at least: 6.0
Tested up to: 7.0
WC requires at least: 7.0.0
WC tested up to: 9.3.0
Stable tag: 1.2.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Accept card, bank transfer, mobile money and other local payment methods in WooCommerce using Kora.

== Description ==

The **Kora Payment Gateway for WooCommerce** allows you to accept payments directly on your WooCommerce store using Mastercard, Visa, Verve, Mobile Money, Bank Account, Direct Debit (Pay with Bank) and more, making it perfect for businesses looking to reach customers across Africa.

Get up and running in minutes with Kora's easy integration. Whether it's secure card payments or mobile money transactions, your store can effortlessly manage them all!

= Plugin Features: =

* Accept payments via Mastercard, Visa, Verve, Mobile Money, Bank Account, EFT, and more.
* Multiple currency support, including Nigerian Naira (NGN), Ghanaian Cedi (GHS), Kenyan Shilling (KES), US Dollar (USD), Egyptian Pound (EGP), Central African CFA Franc (XAF), West African CFA Franc (XOF), and Tanzanian Shilling (TZS).
* Seamless integration with WooCommerce checkout — customers can pay right on your site.
* Test mode for easy testing before going live.

== Note ==

This plugin supports merchants operating in the countries covered by Kora's supported currencies (NGN, GHS, KES, USD, EGP, XAF, XOF, TZS).

== Installation ==

1. Go to **WordPress Admin** > **Plugins** > **Add New** from the left-hand menu.
2. In the search box, type **Kora Payment Gateway for WooCommerce**.
3. Click **Install Now** when you find **Kora Payment Gateway for WooCommerce**.
4. After installation, **activate** the plugin.

== Kora Setup and Configuration ==

1. Go to **WooCommerce > Settings** and click on the **Payments** tab.
2. You will see **Kora** listed with other payment methods. Click **Set Up** to configure the plugin.
3. On the configuration page, you'll find several options to adjust:

    1. **Enable/Disable**: Check this box to enable Kora on your store’s checkout page.
    2. **Title**: This title appears on the payment options during checkout (default: "Kora").
    3. **Description**: Add a custom description under the payment fields, guiding customers on the available payment methods.
    4. **Test Mode**: Toggle this to enable test mode, allowing you to use Kora's test API keys for payment simulation.
    5. **Payment Page Type**: Choose whether the customer stays on your site (Popup) or gets redirected for payment (Redirect).
    6. **API Keys**: Input your API keys—either live or test keys depending on your test mode selection. You can retrieve these from your Kora dashboard.
    7. **Additional Settings**: Optional settings such as adding custom metadata for transactions or configuring the Webhook URL for seamless order status updates.

4. After configuring your settings, click **Save Changes** to apply.

== Webhook Setup ==

To avoid network issues from affecting order updates, we recommend setting up a Webhook URL. This will ensure that your store is notified when payments are completed. You can copy the Webhook URL provided on the settings page and paste it into your Kora dashboard under **Settings > API Keys & Webhooks**.

== Frequently Asked Questions ==

= What currencies are supported? =

Kora supports NGN, GHS, KES, USD, EGP, XAF, XOF, and TZS.

= How do I test Kora before going live? =

Simply toggle **Test Mode** in the Kora settings, and use the test API keys provided by Kora to simulate transactions. This allows you to ensure everything works smoothly before accepting real payments.

= What do I need to use this plugin? =

* A Kora merchant account. [Sign up here](https://merchant.korapay.com/auth/signup) if you don’t have one.
* An active [WooCommerce installation](https://woocommerce.com/).
* A valid SSL certificate for secure payments.

= Why can’t I see Kora in the checkout? =

Please make sure that you’ve enabled Kora in the WooCommerce settings and correctly entered your API keys. Also, ensure that the settings have been saved.

== Screenshots ==

1. Kora Payment Gateway Settings Page.
   ![Settings Screenshot Placeholder](https://via.placeholder.com/800x400)

2. Customer Checkout Experience using Kora.
   ![Checkout Screenshot Placeholder](https://via.placeholder.com/800x400)

3. WooCommerce Order Page showing Kora Transactions.
   ![Order Screenshot Placeholder](https://via.placeholder.com/800x400)

== Upgrade Notice ==

= 1.2.1 =
* Security hardening of the payment return flow and webhook handling. Update recommended.

= 1.2.0 =
* Stop restricting checkout to a fixed payment-channel list; all channels enabled on the merchant's Kora account are now available.
* Expand supported store currencies to EGP, XAF, XOF, and TZS.

= 1.1.3 =
* Address WordPress.org Plugin Check compliance issues with gateway security, escaping, and i18n improvements.
* Update plugin metadata, readme payment details, and WordPress 7.0 compatibility notes.

= 1.1.2 =
* Misc: Update to the image assets

= 1.1.1 =
* General improvements to the plugin

= 1.1.0 =
* Major improvements to the plugin.

= 1.0.0 =
* Initial release of Kora Payment Gateway for WooCommerce.
