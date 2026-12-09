<?php

namespace WC_KORAPAY;

defined( 'ABSPATH' ) || exit;

/**
 * WC_Korapay_API class.
 *
 * Handles communication with the Korapay API, including transaction verification and refunds.
 */
class WC_Korapay_API {

    /**
     * The API base URL for Korapay.
     *
     * @var string
     */
    private static $api_url = 'https://api.korapay.com/merchant/api/v1/';

	/**
	 * Prefix of every reference issued for a WooCommerce order.
	 *
	 * @var string
	 */
	const REFERENCE_PREFIX = 'kpwc_';

    /**
     * Get the arguments for the API request.
     *
     * Prepares the necessary arguments for the API request, including headers and body.
     *
     * @param array $body The request body to send.
     * @param int $timeout If we need to set a timeout.
     * @param string $method The HTTP method to use (GET, POST, etc.).
     * @return array The arguments for the API request.
     */
    private static function get_request_args( $body = array(), $timeout = 0, $method = 'POST' ) {
        $secret_key = WC_Korapay_Settings::get_active_key( 'secret' );

        // Set up the request headers.
        $headers = array(
            'Authorization' => 'Bearer ' . $secret_key,
            'Content-Type'  => 'application/json',
        );

        // Prepare arguments for the request.
        $args = array(
            'headers' => $headers,
            'method'  => strtoupper( $method ),
        );

        // Include the body if it's a POST request.
        if ( ! empty( $body ) && 'POST' === strtoupper( $method ) ) {
            $args['body'] = wp_json_encode( $body );
        }

        // Check timeout.
        if ( 0 < (int) $timeout ) {
            $args['timeout'] = $timeout;
        }

        return $args;
    }

    /**
     * Send a request to the Korapay API.
     *
     * @param string $endpoint The API endpoint to call.
     * @param array $body The request body to send.
     * @param string $method The HTTP method to use (GET, POST, etc.).
     * @param bool $disable_base_url If true, the $endpoint is used completely.
     * @param int $timeout If we need to set a timeout.
     * @return array|WP_Error The processed response from the API or a WP_Error on failure.
     */
    public static function send_request( $endpoint, $body = array(), $method = 'POST', $disable_base_url = false, $timeout = 0 ) {
        $url =  ( ! $disable_base_url ? self::$api_url . ltrim( $endpoint, '/' ) : $endpoint );

        // Prepare the request arguments based on the method.
        $args = self::get_request_args( $body, $timeout, $method );

        // Send the request using appropriate WP HTTP function.
        $response = ( 'GET' === strtoupper( $method ) ) ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args );
       // var_dump($response);
        
        // Check for errors in the response.
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        // Decode the JSON response.
        $body = wp_remote_retrieve_body( $response );
        $data = json_decode( $body, true );

        // Check if the API call was successful.
        if ( isset( $data['status'] ) && ( true === $data['status'] || 'success' === $data['status'] ) ) {
            // Return the data on successful API call.
            return $data;
        }

        // Return an error if the API call failed.
        $error_message = ! empty( $data['message'] ) ? $data['message'] : __( 'Omo! API call to Korapay failed.', 'woo-korapay' );

        return new \WP_Error( 'korapay_api_failed', $error_message, $data );
    }

	/**
	 * Generate a new, hard to guess reference for a WooCommerce order.
	 *
	 * Format: kpwc_<order id>_<unix time><12 random letters/digits>. The kpwc prefix tells WooCommerce
	 * transactions apart from other Kora transactions, and the random part means the reference cannot
	 * be worked out from the order number and time.
	 *
	 * @param int $order_id The WooCommerce order ID.
	 * @return string
	 */
	public static function generate_reference( $order_id ) {
		return self::REFERENCE_PREFIX . (int) $order_id . '_' . time() . wp_generate_password( 12, false, false );
	}

	/**
	 * Is this an old-format reference (kp_<order id>_<unix time>, no random part)?
	 *
	 * Old references can be guessed from the order number and time.
	 *
	 * @param mixed $reference The reference to check.
	 * @return bool
	 */
	public static function is_legacy_reference( $reference ) {
		return is_string( $reference ) && 1 === preg_match( '/^kp_\d+_\d+$/D', $reference );
	}

	/**
	 * Get the order ID out of a reference this plugin could have issued.
	 *
	 * Accepts kpwc_<order id>_<time><random> and the two earlier formats (kp_<order id>_<time> and
	 * kp_<order id>_<time><random>), so payments started before an update still complete.
	 *
	 * @param mixed $reference The reference to parse.
	 * @return int|false The order ID, or false if the reference is not one of ours.
	 */
	public static function parse_reference( $reference ) {
		if ( is_string( $reference ) && 1 === preg_match( '/^kp(?:wc)?_(\d+)_[A-Za-z0-9]+$/D', $reference, $matches ) ) {
			return (int) $matches[1];
		}

		return false;
	}

    /**
     * Verify a transaction with the Korapay API.
     *
     * @param string $transaction_id The ID of the transaction to verify.
     * @return array|WP_Error The response from the Korapay API or a WP_Error on failure.
     */
    public static function verify_transaction( $transaction_id ) {
		// Only references this plugin could have issued go to the API, and whatever goes into the URL is encoded.
		if ( false === self::parse_reference( $transaction_id ) ) {
			return new \WP_Error( 'korapay_invalid_reference', __( 'Invalid transaction reference.', 'woo-korapay' ) );
		}

		$endpoint = 'charges/' . rawurlencode( $transaction_id );
        $response = self::send_request( $endpoint, array(), 'GET' );

        return $response;
    }

    /**
     * Process a refund with the Korapay API.
     *
     * This method sends a request to the Korapay API to process a refund.
     * @TODO: No refund api atm.
     *
     * @param string $transaction_id The ID of the transaction to refund.
     * @param float $amount The amount to refund.
     * @return array|WP_Error The response from the Korapay API or a WP_Error on failure.
     */
    public static function process_refund( $transaction_id, $amount ) {
        $endpoint = '/transactions/refund';

        // Prepare the request body.
        $body = array(
            'transaction_id' => $transaction_id,
            'amount'         => $amount,
        );

        $response = self::send_request( $endpoint, $body, 'POST' );

        return $response;
    }

}
