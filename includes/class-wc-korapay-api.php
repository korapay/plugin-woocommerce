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
	 * Characters that sort before digits and letters, in the order Kora's server sorts them.
	 *
	 * @var string
	 */
	const KEY_PUNCTUATION_ORDER = " _-,;:!?.'\"()[]{}@*/\\&#%`^+<=>|~$";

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
	 * Check the signature on a webhook sent by Kora.
	 *
	 * Kora signs only the "data" part of the webhook, with HMAC-SHA256 and the merchant's secret key, and
	 * sends the result in one of two headers. x-korapay-signature signs the data exactly as it appears in
	 * the body. x-kora-signature signs the data as canonical JSON (keys sorted at every level). Either one
	 * being valid is enough.
	 *
	 * @param string $body              Raw request body.
	 * @param string $secret_key        The merchant's secret key.
	 * @param string $korapay_signature Value of the x-korapay-signature header (empty if not sent).
	 * @param string $kora_signature    Value of the x-kora-signature header (empty if not sent).
	 * @return bool
	 */
	public static function is_valid_webhook_signature( $body, $secret_key, $korapay_signature, $kora_signature ) {
		if ( ! is_string( $body ) || '' === $body || ! is_string( $secret_key ) || '' === $secret_key ) {
			return false;
		}

		if ( '' !== $korapay_signature ) {
			$raw_data = self::get_raw_webhook_data( $body );

			if ( null !== $raw_data && hash_equals( hash_hmac( 'sha256', $raw_data, $secret_key ), strtolower( $korapay_signature ) ) ) {
				return true;
			}
		}

		if ( '' !== $kora_signature ) {
			$event = json_decode( $body );

			if ( $event instanceof \stdClass && property_exists( $event, 'data' )
				&& hash_equals( hash_hmac( 'sha256', self::to_canonical_json( $event->data ), $secret_key ), strtolower( $kora_signature ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the "data" part of a webhook body exactly as it was sent.
	 *
	 * Kora sends {"event":"...","data":{...}}, so the data is everything after "data": up to the final
	 * closing brace. It is cut out of the text, not decoded and encoded again, because encoding it again
	 * could change the bytes that were signed.
	 *
	 * @param string $body Raw request body.
	 * @return string|null The data text, or null if the body is not in that shape.
	 */
	protected static function get_raw_webhook_data( $body ) {
		if ( 1 === preg_match( '/^\{"event":"(?:[^"\\\\]|\\\\.)*","data":(.*)\}$/Ds', $body, $matches ) ) {
			return $matches[1];
		}

		return null;
	}

	/**
	 * Encode a decoded JSON value the way Kora does for the x-kora-signature header.
	 *
	 * @param mixed $value Value decoded with json_decode() (objects, not arrays).
	 * @return string
	 */
	protected static function to_canonical_json( $value ) {
		// Print numbers in their shortest exact form, as Kora's server does, whatever the PHP setting is.
		$previous_precision = ini_set( 'serialize_precision', '-1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		$json = wp_json_encode( self::sort_keys( $value ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS );

		if ( false !== $previous_precision ) {
			ini_set( 'serialize_precision', $previous_precision ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		}

		return (string) $json;
	}

	/**
	 * Sort the keys of every object inside a decoded JSON value. Lists keep their order.
	 *
	 * @param mixed $value Decoded JSON value.
	 * @return mixed
	 */
	protected static function sort_keys( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'sort_keys' ), $value );
		}

		if ( ! $value instanceof \stdClass ) {
			return $value;
		}

		$properties = get_object_vars( $value );

		uksort( $properties, array( __CLASS__, 'compare_keys' ) );

		$sorted = new \stdClass();

		foreach ( $properties as $key => $property ) {
			$sorted->{ (string) $key } = self::sort_keys( $property );
		}

		return $sorted;
	}

	/**
	 * Compare two object keys the way Kora's server does (JavaScript localeCompare, English).
	 *
	 * Punctuation sorts before digits, digits before letters, letters ignore case first, and a lowercase
	 * letter comes before the same uppercase letter. Keys with characters outside ASCII are compared by
	 * their bytes.
	 *
	 * @param string|int $first  First key.
	 * @param string|int $second Second key.
	 * @return int
	 */
	protected static function compare_keys( $first, $second ) {
		$first  = (string) $first;
		$second = (string) $second;
		$length = min( strlen( $first ), strlen( $second ) );
		$case   = 0;

		for ( $i = 0; $i < $length; $i++ ) {
			if ( $first[ $i ] === $second[ $i ] ) {
				continue;
			}

			$weight_first  = self::get_key_character_weight( $first[ $i ] );
			$weight_second = self::get_key_character_weight( $second[ $i ] );

			if ( $weight_first !== $weight_second ) {
				return $weight_first < $weight_second ? -1 : 1;
			}

			// Same letter, different case: remember the first difference and keep comparing.
			if ( 0 === $case ) {
				$case = ctype_lower( $first[ $i ] ) ? -1 : 1;
			}
		}

		if ( strlen( $first ) !== strlen( $second ) ) {
			return strlen( $first ) < strlen( $second ) ? -1 : 1;
		}

		return $case;
	}

	/**
	 * Sort weight of one character of an object key.
	 *
	 * @param string $character A single byte.
	 * @return int
	 */
	protected static function get_key_character_weight( $character ) {
		if ( ctype_alpha( $character ) ) {
			return 1000 + ord( strtolower( $character ) );
		}

		if ( ctype_digit( $character ) ) {
			return 500 + (int) $character;
		}

		$position = strpos( self::KEY_PUNCTUATION_ORDER, $character );

		return false === $position ? 2000 + ord( $character ) : $position;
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
