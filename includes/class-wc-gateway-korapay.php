<?php

namespace WC_KORAPAY;

defined( 'ABSPATH' ) || exit;

/**
 * Kora Pay Payment Gateway class.
 *
 * @class    WC_Gateway_Korapay
 * @extends  WC_Payment_Gateway
 * @version  1.0.0
 * @package  WC_Korapay
 * @category Payment
 */
class WC_Gateway_Korapay extends \WC_Payment_Gateway {
    
	/**
	 * Is test mode active?
	 *
	 * @var bool
	 */
	public $testmode;

	/**
	 * Korapay test public key.
	 *
	 * @var string
	 */
	public $test_public_key;

	/**
	 * Korapay test secret key.
	 *
	 * @var string
	 */
	public $test_secret_key;

	/**
	 * Korapay live public key.
	 *
	 * @var string
	 */
	public $live_public_key;

	/**
	 * Korapay live secret key.
	 *
	 * @var string
	 */
	public $live_secret_key;

	/**
	 * Should orders be marked as complete after payment?
	 * 
	 * @var bool
	 */
	public $autocomplete_order;

	/**
	 * Korapay payment page type.
	 *
	 * @var string
	 */
	public $payment_page_type;

	/**
	 * Should we save customer cards?
	 * 
	 * @TODO: Nope.
	 *
	 * @var bool
	 */
	public $saved_cards;

	/**
	 * Should the cancel & remove order button be removed on the pay for order page.
	 *
	 * @var bool
	 */
	public $remove_cancel_order_button;

	/**
	 * Who bears Korapay charges?
	 *
	 * @var string
	 */
	public $charges_account;

	/**
	 * A flat fee to charge the sub account for each transaction.
	 *
	 * @var string
	 */
	public $transaction_charges;

	/**
	 * Active public key
	 *
	 * @var string
	 */
	public $active_public_key;

	/**
	 * Active secret key
	 *
	 * @var string
	 */
	public $active_secret_key;

	/**
	 * Gateway disabled message
	 *
	 * @var string
	 */
	public $msg;

	/**
	 * Constructor.
	 */
    public function __construct() {
        $this->id                 = 'korapay';
        $this->icon               = ''; // URL to the icon that will be displayed on checkout. TODO
        $this->method_title       = __( 'Kora', 'woo-korapay' );
        $this->method_description = sprintf(
			// translators: 1: Kora signup URL, 2: Kora API keys URL.
			__( 'Accept online payments from local and international customers using Mastercard, Visa, Verve Cards and Bank Accounts. <a href="%1$s" target="_blank" rel="noopener noreferrer">Sign up</a> for a Kora account, and <a href="%2$s" target="_blank" rel="noopener noreferrer">get your API keys</a>.', 'woo-korapay' ),
			esc_url( 'https://korahq.com' ),
			esc_url( 'https://merchant.korapay.com/dashboard/settings/api-integrations' )
		);
        
        $this->payment_page_type = $this->get_option( 'payment_page_type' );

        $this->supported_features();

        // Get our settings field.
        $this->form_fields = WC_Korapay_Settings::get_settings_form_fields();

        // Settings loader.
        $this->init_settings();
        $this->load_settings_data();
            
		// Hooks law :).
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        add_action( 'admin_notices', array( $this, 'admin_notices' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'receipt_page' ) );

		// Payment listener.
		add_action( 'woocommerce_api_wc_gateway_korapay', array( $this, 'handle_transaction_verifaction' ) );

		// Webhook listener/API hook.
		add_action( 'woocommerce_api_wc_korapay_webhook', array( $this, 'process_webhook' ) );

        // Our scripts.
       // add_action( 'wp_enqueue_scripts', array( $this, 'frontend_scripts' ) );
    }

    /**
     * Load Settings data.
     */
    public function load_settings_data() {
        $this->title              = $this->get_option( 'title' );
		$this->description        = $this->get_option( 'description' );
		$this->enabled            = $this->get_option( 'enabled' );
		$this->testmode           = $this->get_option( 'testmode' ) === 'yes' ? true : false;
		$this->autocomplete_order = $this->get_option( 'autocomplete_order' ) === 'yes' ? true : false;

		$this->test_public_key = $this->get_option( 'test_public_key' );
		$this->test_secret_key = $this->get_option( 'test_secret_key' );

		$this->live_public_key = $this->get_option( 'live_public_key' );
		$this->live_secret_key = $this->get_option( 'live_secret_key' );

		$this->saved_cards = $this->get_option( 'saved_cards' ) === 'yes' ? true : false;

        // Custom metadata.
		$this->custom_metadata = $this->get_option( 'custom_metadata' ) === 'yes' ? true : false;

		$this->meta_order_id         = $this->get_option( 'meta_order_id' ) === 'yes' ? true : false;
		$this->meta_name             = $this->get_option( 'meta_name' ) === 'yes' ? true : false;
		$this->meta_email            = $this->get_option( 'meta_email' ) === 'yes' ? true : false;
		$this->meta_phone            = $this->get_option( 'meta_phone' ) === 'yes' ? true : false;
		$this->meta_billing_address  = $this->get_option( 'meta_billing_address' ) === 'yes' ? true : false;
		$this->meta_shipping_address = $this->get_option( 'meta_shipping_address' ) === 'yes' ? true : false;
		$this->meta_products         = $this->get_option( 'meta_products' ) === 'yes' ? true : false;

        // Let's set the api keys we will be using.
		$this->active_public_key = $this->testmode ? $this->test_public_key : $this->live_public_key;
		$this->active_secret_key = $this->testmode ? $this->test_secret_key : $this->live_secret_key;
    }

    /**
     * Support features.
     */
    public function supported_features() {
        $this->supports = array(
			'products',
			// 'refunds', // TODO
			// 'tokenization',
		);
    }

    /**
     * Whether the gateway should be offered for the current checkout context.
     *
     * Kora only supports a subset of currencies (WC_Korapay_Settings::get_currency_channel_map()).
     * The store's base currency isn't a reliable signal for this — multi-currency
     * stores let a customer check out in a currency other than the store default —
     * so this is checked per request via get_woocommerce_currency(), which
     * multi-currency plugins filter to whichever currency is active for the
     * current customer/session, rather than once at construction.
     *
     * @return bool
     */
    public function is_available() {
        if ( ! parent::is_available() ) {
            return false;
        }

        $supported_currencies = apply_filters(
            'wc_korapay_supported_currencies',
            array_keys( WC_Korapay_Settings::get_currency_channel_map() )
        );

        return in_array( $this->get_current_currency(), $supported_currencies, true );
    }

    /**
     * Currency for the checkout/order context currently being rendered.
     *
     * Falls back to get_woocommerce_currency() everywhere except the "Pay for
     * order" page, where the order's own currency (which may differ from
     * whatever currency is active in the current session) is what matters.
     *
     * @return string
     */
    protected function get_current_currency() {
        if ( is_wc_endpoint_url( 'order-pay' ) ) {
            $order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );

            if ( $order ) {
                return $order->get_currency();
            }
        }

        return get_woocommerce_currency();
    }

	/**
	 * Check if Merchant details is filled.
	 */
	public function admin_notices() {
		if ( 'no' === $this->enabled ) {
			return;
		}

		// Check required fields.
		if ( ! ( $this->active_public_key && $this->active_secret_key ) ) {
			$settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=korapay' );
			$notice       = sprintf(
				// translators: %s: Kora gateway settings URL.
				__( 'Please enter your Kora merchant details <a href="%s">here</a> to be able to use the Kora Gateway For WooCommerce plugin.', 'woo-korapay' ),
				esc_url( $settings_url )
			);

			echo '<div class="error"><p>' . wp_kses_post( $notice ) . '</p></div>';
			return;
		}
	}

	/**
	 * Display Korapay payment icon.
	 */
	public function get_icon() {
        $icon_alt = apply_filters( 'wc_korapay_icon_alt_txt', __( 'Kora Payment Options', 'woo-korapay' ) );
        $icon     = '<img src="' . esc_url( $this->get_logo_url() ) . '" alt="' . esc_attr( $icon_alt ) . '" width="100px">';
		return apply_filters( 'woocommerce_gateway_icon', $icon, $this->id );
	}


    /**
	 * Get payment icon URL.
     * 
     * Inspiration from Tubiz :).
	 */
	public function get_logo_url() {
		$url = \WC_HTTPS::force_https_url( plugins_url( 'assets/images/kora-wc.png', WC_KORAPAY_PLUGIN_FILE ) );

		return apply_filters( 'wc_gateway_korapay_icon_url', $url, $this->id );
	}

    /**
	 * Admin Panel Options.
	 */
	public function admin_options() {
		?>
		<h2><?php esc_html_e( 'Kora', 'woo-korapay' ); ?>
		<?php
		if ( function_exists( 'wc_back_link' ) ) {
			wc_back_link( __( 'Return to payments', 'woo-korapay' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) );
		}
		?>
		</h2>
		<h4>
			<strong>
				<?php
				echo wp_kses_post(
					sprintf(
						// translators: 1: Kora API integrations URL, 2: WooCommerce webhook URL.
						__( 'Optional: To avoid stories that touch in situations where bad network makes it impossible to verify transactions, set your webhook URL <a href="%1$s" target="_blank" rel="noopener noreferrer">here</a> to the URL below<span style="color: red"><pre><code>%2$s</code></pre></span>', 'woo-korapay' ),
						esc_url( 'https://merchant.korapay.com/dashboard/settings/api-integrations' ),
						esc_html( WC()->api_request_url( 'wc_korapay_webhook' ) )
					)
				);
				?>
			</strong>
		</h4>


		<?php
		echo '<table class="form-table">';
		$this->generate_settings_html();
		echo '</table>';
	}

    /**
	 * Displays the payment side.
	 *
	 * @param $order_id
	 */
	public function receipt_page( $order_id ) {
		$order = wc_get_order( $order_id );

		echo '<div id="wc-korapay-form">';

		echo '<p>' . esc_html__( 'Thank you for your order, please click the button below to pay with Kora.', 'woo-korapay' ) . '</p>';

		echo '<div id="wc_korapay_form"><form id="order_review" method="post" action="' . esc_url( WC()->api_request_url( 'wc_gateway_korapay' ) ) . '"></form><button class="button" id="wc-korapay-payment-btn">' . esc_html( apply_filters( 'wc_korapay_payment_btn_txt', __( 'Pay Now', 'woo-korapay' ), $order_id ) ) . '</button>';

		if ( ! $this->remove_cancel_order_button ) {
			echo '  <a class="button cancel" id="wc-korapay-cancel-payment-btn" href="' . esc_url( $order->get_cancel_order_url() ) . '">' . esc_html( apply_filters( 'wc_korapay_cancel_payment_btn_txt', __( 'Cancel order & restore your cart', 'woo-korapay' ), $order_id ) ) . '</a></div>';
		}

		echo '</div>';
	}


    /**
	 * Process the payment.
	 *
	 * @param int $order_id
	 *
	 * @return array|void
	 */
	public function process_payment( $order_id ) {
		if ( 'redirect' === $this->payment_page_type ) { // It will always be redirect, for now.
			return $this->process_redirect_payment( $order_id );
		}
	}

	/**
	 * Process a redirect payment.
	 *
	 * @param int $order_id
	 * @return array|void
	 */
	public function process_redirect_payment( $order_id ) {
		$order        = wc_get_order( $order_id );
		$amount       = $order->get_total();
		$txn_ref      = WC_Korapay_API::generate_reference( $order_id );
		$webhook_url  = WC()->api_request_url( 'wc_korapay_webhook' );
		$redirect_url = WC()->api_request_url( 'wc_gateway_korapay' );

		/**
		 * Filters allowed payment channels.
		 *
		 * @param int $order_id
		 * @return array
		 */
		$_channels = apply_filters( 'wc_korapay_allowed_payment_channels', $this->get_option( 'allowed_channels', array() ), $order_id );

		// get_option()/filters aren't guaranteed to return an array; normalize so
		// array_intersect() below never receives a non-array and fatals.
		$_channels = is_array( $_channels ) ? $_channels : array();

		/**
		 * Filters default payment channel
		 *
		 * @param int $order_id
		 * @return string
		 */
		$_default_channel = apply_filters( 'wc_korapay_default_payment_channels', $this->get_option( 'default_channel', '' ), $order_id );

		// Kora only supports a subset of channels for some currencies (e.g. GHS only
		// supports mobile_money). Strip out anything invalid for this order's currency
		// so we never send Kora a channel it will reject outright.
		$_valid_channels_for_currency = WC_Korapay_Settings::get_channels_for_currency( $order->get_currency() );

		if ( ! empty( $_channels ) ) {
			$_channels = array_values( array_intersect( $_channels, $_valid_channels_for_currency ) );
		}

		if ( ! empty( $_default_channel ) && ! in_array( $_default_channel, $_valid_channels_for_currency, true ) ) {
			$_default_channel = '';
		}

		// Kora requires the default channel to be one of the allowed channels. If a merchant
		// restricts channels without updating the default, fall back to the first allowed
		// channel rather than send Kora an inconsistent combination.
		if ( ! empty( $_channels ) && ! empty( $_default_channel ) && ! in_array( $_default_channel, $_channels, true ) ) {
			$_default_channel = reset( $_channels );
		}

		$order_narration = sprintf(
			apply_filters(
				'wc_korapay_order_narration_text',
				// translators: %s: WooCommerce order number.
				__( 'Payment for Order #%s', 'woo-korapay' )
			),
			$order->get_order_number()
		);

		$korapay_params = array(
            'amount'             => round( (float) $amount, wc_get_price_decimals() ),
            'currency'           => $order->get_currency(),
            'reference'          => $txn_ref,
            'redirect_url'       => $redirect_url,
            'notification_url'   => $webhook_url,
            'narration'          => $order_narration,
            'customer'           => array(
                'email' => $order->get_billing_email(),
                'name'  => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
			),
			// Kora allows up to 5 metadata keys; values must be numbers, booleans or strings of 50 characters or fewer.
			'metadata'           => array(
				'source' => 'woocommerce',
            ),
			/*'metadata'           => array( // Once length exceeds 50 Chars, causes issues.
                'meta_order_id'      => $order_id,
                'meta_customer_id'   => $order->get_user_id(),
                'meta_cancel_action' => wc_get_cart_url(),
            ),*/
            // 'merchant_bears_cost' => true, // TODO
        );

		if ( ! empty( $_channels ) ) {
			$korapay_params['channels'] = $_channels;
		}

		if ( ! empty( $_default_channel ) ) {
			$korapay_params['default_channel'] = $_default_channel;
		}

		// $korapay_params['metadata']['custom_fields'] = $this->get_custom_fields( $order_id );

		$order->update_meta_data( '_korapay_txn_ref', $txn_ref );
		$order->save();

		$response = WC_Korapay_API::send_request( 'charges/initialize', $korapay_params );

		if ( is_wp_error( $response ) ) {

            do_action( 'wc_korapay_redirect_payment_error', $response, $korapay_params, $order_id );

            $default_error_msg = __( 'Unable to process payment at this time, try again later.', 'woo-korapay' );
            $error_msg         = ( 'korapay_api_failed' === $response->get_error_code()
                && $response->get_error_message()
                && current_user_can( 'manage_woocommerce' ) )
                ? $response->get_error_message()
                : $default_error_msg;

            wc_add_notice( apply_filters( 'wc_korapay_redirect_payment_error_msg', $error_msg, $response, $order_id ), 'error' );

			return array(
				'result'   => 'fail',
				'redirect' => '',
			);
        }

        // All good! Empty cart and proceed.
        WC()->cart->empty_cart();

		return array(
			'result'   => 'success',
			'redirect' => $response['data']['checkout_url'],
		);
    }

	/**
	 * Process a token payment.
	 *
     * @TODO - not necessary.
     * 
	 * @param $token
	 * @param $order_id
	 *
	 * @return bool
	 */
	public function _process_token_payment( $token, $order_id ) {

	}

    /**
     * Verify our payment transaction
     * 
     * Verify Payment Transactiona and handle order.
	 * Let's avoid stories that touch abeg.
     */
    public function handle_transaction_verifaction() {
		// Kora redirects cannot include a WordPress nonce; the transaction reference is verified server-side before the order is updated.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_REQUEST['korapay_txn_ref'] ) ) {
			$txn_ref = sanitize_text_field( wp_unslash( $_REQUEST['korapay_txn_ref'] ) );
		} elseif ( isset( $_REQUEST['reference'] ) ) {
			$txn_ref = sanitize_text_field( wp_unslash( $_REQUEST['reference'] ) );
		} else {
			$txn_ref = false;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		@ob_clean(); // Inspo from Tubiz :).

        if ( ! $txn_ref ) { // No transaction reference.
            wp_safe_redirect( wc_get_page_permalink( 'cart' ) );
            exit;
        }

		// Only act on a reference this store issued for one of its own Kora orders.
		$order = $this->get_order_by_reference( $txn_ref );

		if ( ! $order ) {
			wp_safe_redirect( wc_get_page_permalink( 'cart' ) );
			exit;
		}

		$order_id = $order->get_id();

		// Never change the state of an order that has already been settled.
		if ( ! $order->has_status( array( 'pending', 'failed' ) ) ) {
			wp_safe_redirect( $this->get_safe_redirect_url( $order, $txn_ref, $this->get_return_url( $order ) ) );
			exit;
		}

        $response = WC_Korapay_API::verify_transaction( $txn_ref );

		// No usable answer from Kora. "Not found" or "unreachable" is not proof the payment failed, so leave the order alone.
		if ( is_wp_error( $response ) || empty( $response['status'] ) || empty( $response['data']['status'] ) ) {
			$order->add_order_note( __( 'An error occurred while verifying payment on Kora.', 'woo-korapay' ) );
			wc_add_notice( __( 'We could not confirm your payment yet. If you were charged, your order will update shortly.', 'woo-korapay' ), 'notice' );
			wp_safe_redirect( $this->get_safe_redirect_url( $order, $txn_ref, $this->get_return_url( $order ) ) );
			exit;
        }

		// Overview status of the transaction. It can be success, pending, processing, expired or failed.
		$kora_status = strtolower( (string) $response['data']['status'] );

		if ( 'success' !== $kora_status ) {
			if ( in_array( $kora_status, array( 'failed', 'expired' ), true ) ) {
				// Kora itself says this payment did not go through.
				if ( $order->has_status( 'pending' ) ) {
					// translators: %s: Kora transaction status.
					$order->update_status( 'failed', sprintf( __( 'Payment was not completed on Kora (status: %s).', 'woo-korapay' ), $kora_status ) );
				}

				wc_add_notice( __( 'Your payment was not successful. Please try again.', 'woo-korapay' ), 'error' );
				wp_safe_redirect( $this->get_safe_redirect_url( $order, $txn_ref, $order->get_checkout_payment_url() ) );
				exit;
			}

			// Still pending or processing (or a status we do not know): wait, do not change the order.
			// translators: %s: Kora transaction status.
			$order->add_order_note( sprintf( __( 'Kora reports this payment as "%s". The order was left unchanged.', 'woo-korapay' ), $kora_status ) );
			wc_add_notice( __( 'Your payment is still being processed. We will update your order once it is confirmed.', 'woo-korapay' ), 'notice' );
			wp_safe_redirect( $this->get_safe_redirect_url( $order, $txn_ref, $this->get_return_url( $order ) ) );
			exit;
        } else {
            if ( in_array( $order->get_status(), array( 'processing', 'completed', 'on-hold' ) ) ) {
                wp_safe_redirect( $this->get_safe_redirect_url( $order, $txn_ref, $this->get_return_url( $order ) ) );
                exit;
            }

            $order_total      = $order->get_total();
            $order_currency   = $order->get_currency();
            $currency_symbol  = get_woocommerce_currency_symbol( $order_currency );
            $amount_paid      = $response['data']['amount'];
            $korapay_ref      = $response['data']['reference'];
            $payment_currency = strtoupper( $response['data']['currency'] );
            $gateway_symbol   = get_woocommerce_currency_symbol( $payment_currency );

			if ( round( (float) $amount_paid, wc_get_price_decimals() ) < round( (float) $order_total, wc_get_price_decimals() ) ) {

                $order->update_status( 'on-hold', '' );

                $order->add_meta_data( '_transaction_id', $korapay_ref, true );

                // TODO: Make it a filter.
                // translators: 1-3: line breaks.
                $notice      = sprintf( __( 'Thank you for shopping with us.%1$sYour payment transaction was successful, but the amount paid is not the same as the total order amount.%2$sYour order is currently on hold.%3$sKindly contact us for more information regarding your order and payment status.', 'woo-korapay' ), '<br />', '<br />', '<br />' );
                $notice_type = 'notice';

                // Customer Order Note.
                $order->add_order_note( $notice, 1 );

                // Admin Order Note.
                // TODO: make it a filter.
                // translators: 1-3: line breaks, 4: amount paid currency symbol, 5: amount paid, 6: order total currency symbol, 7: order total, 8: line break, 9: Kora transaction reference.
                $admin_order_note = sprintf( __( '<strong>Issue! Look into this order</strong>%1$sThis order is currently on hold.%2$sReason: Amount paid is less than the total order amount.%3$sAmount Paid was <strong>%4$s (%5$s)</strong> while the total order amount is <strong>%6$s (%7$s)</strong>%8$s<strong>Kora Transaction Reference:</strong> %9$s', 'woo-korapay' ), '<br />', '<br />', '<br />', $currency_symbol, $amount_paid, $currency_symbol, $order_total, '<br />', $korapay_ref );
                $order->add_order_note( $admin_order_note );

                function_exists( 'wc_reduce_stock_levels' ) ? wc_reduce_stock_levels( $order_id ) : $order->reduce_order_stock();

                wc_add_notice( $notice, $notice_type );

            } else {

                if ( $payment_currency !== $order_currency ) { // How? anyways, Wahala!

                    $order->update_status( 'on-hold', '' );

                    $order->update_meta_data( '_transaction_id', $korapay_ref );

                    // translators: 1-3: line breaks.
                    $notice      = sprintf( __( 'Thank you for shopping with us.%1$sYour payment was successful, but the payment currency is different from the order currency.%2$sYour order is currently on-hold.%3$sKindly contact us for more information regarding your order and payment status.', 'woo-korapay' ), '<br />', '<br />', '<br />' );
                    $notice_type = 'notice';

                    // Add Customer Order Note
                    $order->add_order_note( $notice, 1 );

                    // Add Admin Order Note
                    // TODO: make this a filter.
                    // translators: 1-3: line breaks, 4: order currency code, 5: order currency symbol, 6: payment currency code, 7: payment currency symbol, 8: line break, 9: Kora transaction reference.
                    $admin_order_note = sprintf( __( '<strong>Issue! Look into this order</strong>%1$sThis order is currently on hold.%2$sReason: Order currency is different from the payment currency.%3$sOrder Currency is <strong>%4$s (%5$s)</strong> while the payment currency is <strong>%6$s (%7$s)</strong>%8$s<strong>Kora Transaction Reference:</strong> %9$s', 'woo-korapay' ), '<br />', '<br />', '<br />', $order_currency, $currency_symbol, $payment_currency, $gateway_symbol, '<br />', $korapay_ref );
                    $order->add_order_note( $admin_order_note );

                    function_exists( 'wc_reduce_stock_levels' ) ? wc_reduce_stock_levels( $order_id ) : $order->reduce_order_stock();

                    wc_add_notice( $notice, $notice_type );

                } elseif ( $korapay_ref !== $order->get_meta( '_korapay_txn_ref' ) ) { // If this isn't same, something was tampered with.

                    $order->update_status( 'on-hold', '' );

                    $order->update_meta_data( '_transaction_id', $korapay_ref );

                    // translators: 1-3: line breaks.
                    $notice      = sprintf( __( 'Thank you for shopping with us.%1$sYour payment was successful, but transaction reference comparison seems different.%2$sYour order is currently on-hold.%3$sKindly contact us for more information regarding your order and payment status.', 'woo-korapay' ), '<br />', '<br />', '<br />' );
                    $notice_type = 'notice';

                    // Add Customer Order Note.
                    $order->add_order_note( $notice, 1 );

                    // Add Admin Order Note.
                    // translators: 1-3: line breaks, 4: order transaction reference, 5: Kora transaction reference, 6: line break, 7: Kora transaction reference.
                    $admin_order_note = sprintf( __( '<strong>Issue! Look into this order</strong>%1$sThis order is currently on hold.%2$sReason: Transaction reference comparison failed.%3$sOrder Transaction reference is <strong>%4$s</strong> while the transaction reference from Kora is <strong>%5$s</strong>%6$s<strong>Kora Transaction Reference:</strong> %7$s', 'woo-korapay' ), '<br />', '<br />', '<br />', $order->get_meta( '_korapay_txn_ref' ), $korapay_ref, '<br />', $korapay_ref );
                    $order->add_order_note( $admin_order_note );

                    function_exists( 'wc_reduce_stock_levels' ) ? wc_reduce_stock_levels( $order_id ) : $order->reduce_order_stock();

                    wc_add_notice( $notice, $notice_type );

				} else {

                    $order->payment_complete( $korapay_ref );
                    // translators: %s: Kora transaction reference.
                    $order->add_order_note( sprintf( __( 'Payment via Kora successful! (Transaction Reference: %s)', 'woo-korapay' ), $korapay_ref ) );

                    if ( $this->is_autocomplete_order_enabled( $order ) ) {
                        $order->update_status( 'completed' );
                    }
                }
            }

            // Save and empty cart!
            $order->save();
            WC()->cart->empty_cart();
        }

		wp_safe_redirect( $this->get_safe_redirect_url( $order, $txn_ref, $this->get_return_url( $order ) ) );
        exit;
    }

/**
	 * Process a refund request from the Order details screen.
     * 
     * Kora doesn't have a refund endpoint, so this is dormant for now.
	 *
	 * @param int $order_id WC Order ID.
	 * @param float|null $amount Refund Amount.
	 * @param string $reason Refund Reason
	 *
	 * @return bool|WP_Error
	 */
	public function _process_refund( $order_id, $amount = null, $reason = '' ) {
        return false;

		if ( ! ( $this->active_public_key && $this->active_secret_key ) ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return false;
		}

		$currency = $order->get_currency();
		$txn_id   = $order->get_transaction_id(); // TODO: Confirm what this produces.

        // Get transaction details.
        $response = WC_Korapay_API::verify_transaction( $transaction_id );

		if ( false == $response ) {
            return false;
        }

		if ( 'success' === $response['data']['status'] ) {

			// translators: 1: WooCommerce order ID, 2: site URL.
			$merchant_note = sprintf( __( 'Refund for Order ID: #%1$s on %2$s', 'woo-korapay' ), $order_id, get_site_url() );

			$body = array(
				'transaction'   => $transaction_id,
				'amount'        => $amount * 100,
				'currency'      => $currency,
				'customer_note' => $reason,
				'merchant_note' => $merchant_note,
			);

			$headers = array(
				'Authorization' => 'Bearer ' . $this->active_secret_key,
			);

			$args = array(
				'headers' => $headers,
				'timeout' => 60,
				'body'    => $body,
			);

			$refund_endpoint = '/refund';
			$refund_response  = WC_Korapay_API::send_request( $refund_endpoint, $args );

			if ( ! is_wp_error( $refund_response ) ) {

				if ( $refund_response['status'] ) {
					$amount         = wc_price( $amount, array( 'currency' => $currency ) );
					$refund_id      = $refund_response['data']['id'];
					// translators: 1: refunded amount, 2: refund ID, 3: refund reason.
					$refund_message = sprintf( __( 'Refunded %1$s. Refund ID: %2$s. Reason: %3$s', 'woo-korapay' ), $amount, $refund_id, $reason );
					$order->add_order_note( $refund_message );

					return true;
				}

			} else {
				if ( isset( $refund_response->message ) ) {
					return new WP_Error( 'error', $refund_response['message'] );
				} else {
					return new WP_Error( 'error', __( 'Can&#39;t process refund at the moment. Try again later.', 'woo-korapay' ) );
				}
			}

		}

	}

	
	/**
	 * Process Webhook.
	 * 
	 * @TODO: STILL TEST AGAIN.
	 */
	public function process_webhook() {

		$request_method    = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		$korapay_signature = isset( $_SERVER['HTTP_X_KORAPAY_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_KORAPAY_SIGNATURE'] ) ) : '';
		$kora_signature    = isset( $_SERVER['HTTP_X_KORA_SIGNATURE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_KORA_SIGNATURE'] ) ) : '';

		if ( ( '' === $korapay_signature && '' === $kora_signature ) || 'POST' !== strtoupper( $request_method ) ) {
			exit;
		}

		$json = file_get_contents( 'php://input' );

		// Kora signs the "data" part of the webhook with HMAC-SHA256 and the secret key. See WC_Korapay_API::is_valid_webhook_signature().
		if ( ! is_string( $json ) || ! WC_Korapay_API::is_valid_webhook_signature( $json, (string) $this->active_secret_key, $korapay_signature, $kora_signature ) ) {
			exit;
		}

		$event = json_decode( $json, true );

		if ( ! is_array( $event ) || empty( $event['event'] ) || empty( $event['data']['reference'] ) ) {
			return;
		}

		$event_type      = sanitize_text_field( $event['event'] );
		$event_reference = sanitize_text_field( $event['data']['reference'] );

		if ( 'charge.success' !== strtolower( $event_type ) ) {
			return;
		}

		sleep( 10 );

		$korapay_response = WC_Korapay_API::verify_transaction( $event_reference );

		if ( is_wp_error( $korapay_response ) ) {
			// Only a network failure reaching Kora is worth a retry. Our own errors (invalid reference,
			// Kora answering with an error) will not change on a retry, so they get the default 200.
			if ( 0 !== strpos( (string) $korapay_response->get_error_code(), 'korapay_' ) ) {
				status_header( 503 );
			}
			exit;
		}

		if ( empty( $korapay_response['data']['reference'] ) ) {
			return;
		}

		// Only complete an order when Kora itself reports the payment as successful. The event name in the
		// webhook body is not enough, because the order is paid on what Kora's verify call returns.
		if ( 'success' !== strtolower( (string) ( $korapay_response['data']['status'] ?? '' ) ) ) {
			return;
		}

		// Only act on a reference this store issued for one of its own Kora orders.
		$order = $this->get_order_by_reference( $korapay_response['data']['reference'] );

		if ( ! $order ) {
			return;
		}

		$order_id = $order->get_id();

		http_response_code( 200 );

		if ( in_array( strtolower( $order->get_status() ), array( 'processing', 'completed', 'on-hold' ), true ) ) {
			exit;
		}

		$order_currency = $order->get_currency();

		$currency_symbol = get_woocommerce_currency_symbol( $order_currency );

		$order_total = $order->get_total();

		$amount_paid = $korapay_response['data']['amount'];

		$korapay_ref = $korapay_response['data']['reference'];

		$payment_currency = strtoupper( $korapay_response['data']['currency'] );

		$gateway_symbol = get_woocommerce_currency_symbol( $payment_currency );

		// check if the amount paid is equal to the order amount.
		if ( round( (float) $amount_paid, wc_get_price_decimals() ) < round( (float) $order_total, wc_get_price_decimals() ) ) {

			$order->update_status( 'on-hold', '' );

			$order->add_meta_data( '_transaction_id', $korapay_ref, true );

			// translators: 1-3: line breaks.
			$notice      = sprintf( __( 'Thank you for shopping with us.%1$sYour payment transaction was successful, but the amount paid is not the same as the total order amount.%2$sYour order is currently on hold.%3$sKindly contact us for more information regarding your order and payment status.', 'woo-korapay' ), '<br />', '<br />', '<br />' );

			// Add Customer Order Note.
			$order->add_order_note( $notice, 1 );

			// Add Admin Order Note.
			// translators: 1-3: line breaks, 4: amount paid currency symbol, 5: amount paid, 6: order total currency symbol, 7: order total, 8: line break, 9: Kora transaction reference.
			$admin_order_note = sprintf( __( '<strong>Issue! Look into this order</strong>%1$sThis order is currently on hold.%2$sReason: Amount paid is less than the total order amount.%3$sAmount Paid was <strong>%4$s (%5$s)</strong> while the total order amount is <strong>%6$s (%7$s)</strong>%8$s<strong>Kora Transaction Reference:</strong> %9$s', 'woo-korapay' ), '<br />', '<br />', '<br />', $currency_symbol, $amount_paid, $currency_symbol, $order_total, '<br />', $korapay_ref );
			$order->add_order_note( $admin_order_note );

			function_exists( 'wc_reduce_stock_levels' ) ? wc_reduce_stock_levels( $order_id ) : $order->reduce_order_stock();

		} else {

			if ( $payment_currency !== $order_currency ) {

				$order->update_status( 'on-hold', '' );

				$order->update_meta_data( '_transaction_id', $korapay_ref );

				// translators: 1-3: line breaks.
				$notice      = sprintf( __( 'Thank you for shopping with us.%1$sYour payment was successful, but the payment currency is different from the order currency.%2$sYour order is currently on-hold.%3$sKindly contact us for more information regarding your order and payment status.', 'woo-korapay' ), '<br />', '<br />', '<br />' );

				// Add Customer Order Note.
				$order->add_order_note( $notice, 1 );

				// Add Admin Order Note.
				// translators: 1-3: line breaks, 4: order currency code, 5: order currency symbol, 6: payment currency code, 7: payment currency symbol, 8: line break, 9: Kora transaction reference.
				$admin_order_note = sprintf( __( '<strong>Issue! Look into this order</strong>%1$sThis order is currently on hold.%2$sReason: Order currency is different from the payment currency.%3$sOrder Currency is <strong>%4$s (%5$s)</strong> while the payment currency is <strong>%6$s (%7$s)</strong>%8$s<strong>Kora Transaction Reference:</strong> %9$s', 'woo-korapay' ), '<br />', '<br />', '<br />', $order_currency, $currency_symbol, $payment_currency, $gateway_symbol, '<br />', $korapay_ref );
				$order->add_order_note( $admin_order_note );

				function_exists( 'wc_reduce_stock_levels' ) ? wc_reduce_stock_levels( $order_id ) : $order->reduce_order_stock();

			} else {

				$order->payment_complete( $korapay_ref );

				// translators: %s: Kora transaction reference.
				$order->add_order_note( sprintf( __( 'Payment via Kora successful (Transaction Reference: %s)', 'woo-korapay' ), $korapay_ref ) );

				if ( $this->is_autocomplete_order_enabled( $order ) ) {
					$order->update_status( 'completed' );
				}
			}
		}

		$order->save();
		exit;
	}

    // HELPER FUNCTIONS.


    /**
	 * Checks if autocomplete order is enabled for the payment method.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	protected function is_autocomplete_order_enabled( $order ) {
		$payment_method = $order->get_payment_method();
		$settings       = get_option( 'woocommerce_' . $payment_method . '_settings' );

		if ( isset( $settings['autocomplete_order'] ) && 'yes' === $settings['autocomplete_order'] ) {
			return true;
		}

		return false;
	}

	/**
	 * Find the order a Kora reference was issued for.
	 *
	 * Returns false unless the reference is well formed, belongs to an order paid through this
	 * gateway, and is the reference this store issued for that order.
	 *
	 * @param string $txn_ref Kora transaction reference.
	 * @return \WC_Order|false
	 */
	protected function get_order_by_reference( $txn_ref ) {
		$order_id = WC_Korapay_API::parse_reference( $txn_ref );

		if ( false === $order_id ) {
			return false;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order || $this->id !== $order->get_payment_method() ) {
			return false;
		}

		$issued_ref = (string) $order->get_meta( '_korapay_txn_ref' );

		if ( '' !== $issued_ref && hash_equals( $issued_ref, $txn_ref ) ) {
			return $order;
		}

		return false;
	}

	/**
	 * Where to send the customer once the return from Kora has been handled.
	 *
	 * Old-format references can be guessed, so they must never lead to a URL that contains the order
	 * key. Only the order's own logged-in customer is sent there; anyone else lands on the cart.
	 *
	 * @param \WC_Order $order      The order.
	 * @param string    $txn_ref    The reference the customer came back with.
	 * @param string    $target_url The URL we would normally redirect to.
	 * @return string
	 */
	protected function get_safe_redirect_url( $order, $txn_ref, $target_url ) {
		if ( WC_Korapay_API::is_legacy_reference( $txn_ref )
			&& ! ( is_user_logged_in() && (int) $order->get_customer_id() === get_current_user_id() ) ) {
			wc_add_notice( __( 'Please check your email for the status of your order.', 'woo-korapay' ), 'notice' );

			return wc_get_page_permalink( 'cart' );
		}

		return $target_url;
	}

}
