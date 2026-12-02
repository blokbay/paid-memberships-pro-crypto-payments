<?php
/**
 * Paid Memberships Pro gateway "blokbay": the member pays in crypto on the Blokbay payment page and comes back to the site.
 *
 * @package Blokbay_PMPro
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- method names are defined by the Paid Memberships Pro gateway API.

/**
 * Gateway class. Paid Memberships Pro builds the class name from the gateway id ("PMProGateway_" . $gateway), so it cannot carry
 * the plugin prefix.
 */
class PMProGateway_blokbay extends PMProGateway { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound,PEAR.NamingConventions.ValidClassName.Invalid -- class name required by Paid Memberships Pro.
	const ID = 'blokbay';

	/**
	 * Constructor.
	 *
	 * @param string|null $gateway Gateway id.
	 */
	public function __construct( $gateway = null ) {
		$this->gateway = $gateway;
	}

	/**
	 * Registers the gateway and, when it is the gateway of this checkout, removes the card and billing address fields.
	 */
	public static function init() {
		add_filter( 'pmpro_gateways', array( __CLASS__, 'pmpro_gateways' ) );
		add_action( 'pmpro_checkout_after_payment_information_fields', array( __CLASS__, 'checkout_notice' ) );
		if ( self::ID === pmpro_getGateway() ) {
			add_filter( 'pmpro_include_billing_address_fields', '__return_false' );
			add_filter( 'pmpro_include_payment_information_fields', '__return_false' );
			add_filter( 'pmpro_required_billing_fields', array( __CLASS__, 'required_billing_fields' ) );
		}
	}

	/**
	 * Adds the gateway to the list of Paid Memberships Pro.
	 *
	 * @param array $gateways Gateways.
	 * @return array
	 */
	public static function pmpro_gateways( $gateways ) {
		$gateways[ self::ID ] = __( 'Crypto (Blokbay)', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
		return $gateways;
	}

	/**
	 * Features supported by this gateway. Renewals are sent as payment links, so the payment method cannot be "updated".
	 *
	 * @param string $feature Feature.
	 * @return bool
	 */
	public static function supports( $feature ) {
		return false;
	}

	/**
	 * Description in the list of gateways.
	 *
	 * @return string
	 */
	public static function get_description_for_gateway_settings() {
		return esc_html__( 'Members pay in USDT, USDC, ETH, BTC or SOL, straight to your wallet. Renewals are paid with a "Pay now" link sent by email; unpaid memberships expire after the grace period. 1% per payment.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
	}

	/**
	 * Settings fields (Paid Memberships Pro 3.5 and later).
	 */
	public static function show_settings_fields() {
		pmpro_build_settings_section(
			array(
				'id'     => 'pmpro_blokbay',
				'title'  => __( 'Settings', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ),
				'fields' => array(
					array(
						'type'     => 'callback',
						'callback' => array( 'Blokbay_PMPro_Settings', 'render' ),
					),
				),
			)
		);
	}

	/**
	 * Saves the settings fields.
	 */
	public static function save_settings_fields() {
		Blokbay_PMPro_Settings::save_from_request();
	}

	/**
	 * No card or billing address fields are needed.
	 *
	 * @param array $fields Required fields.
	 * @return array
	 */
	public static function required_billing_fields( $fields ) {
		foreach ( array( 'bfirstname', 'blastname', 'baddress1', 'bcity', 'bstate', 'bzipcode', 'bphone', 'bemail', 'bcountry', 'CardType', 'AccountNumber', 'ExpirationMonth', 'ExpirationYear', 'CVV' ) as $key ) {
			unset( $fields[ $key ] );
		}
		return $fields;
	}

	/**
	 * Short explanation on the checkout page.
	 */
	public static function checkout_notice() {
		global $gateway, $pmpro_level;
		if ( self::ID !== $gateway || empty( $pmpro_level ) || pmpro_isLevelFree( $pmpro_level ) ) {
			return;
		}
		?>
		<div id="pmpro_payment_information_fields" class="<?php echo esc_attr( pmpro_get_element_class( 'pmpro_form_fieldset', 'pmpro_payment_information_fields' ) ); ?>">
			<div class="<?php echo esc_attr( pmpro_get_element_class( 'pmpro_card' ) ); ?>">
				<h2 class="<?php echo esc_attr( pmpro_get_element_class( 'pmpro_card_title pmpro_font-large' ) ); ?>">
					<img src="<?php echo esc_url( plugins_url( 'assets/images/blokbay-badge-64.png', BLOKBAY_PMPRO_FILE ) ); ?>" width="24" height="24" alt="" style="vertical-align:middle;margin-right:6px">
					<?php esc_html_e( 'Pay with crypto', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?>
				</h2>
				<div class="<?php echo esc_attr( pmpro_get_element_class( 'pmpro_card_content' ) ); ?>">
					<p><?php echo esc_html( Blokbay_PMPro_Connect::only_my_coins( __( 'After you press the button you choose the coin (USDT, USDC, ETH, BTC or SOL) and pay from your wallet or exchange, then you come back here.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) ) ); ?></p>
					<?php if ( pmpro_isLevelRecurring( $pmpro_level ) ) : ?>
						<p><?php esc_html_e( 'Renewals are never charged automatically: before each renewal you receive an email with a "Pay now" link.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Processes the checkout: saves the order as "token" with the checkout data, creates the Blokbay payment and sends the member to
	 * the payment page. The membership is given when the signed webhook (or the return check) confirms the payment.
	 *
	 * @param MemberOrder $order Order.
	 * @return bool
	 */
	public function process( &$order ) {
		if ( empty( $order->code ) ) {
			$order->code = $order->getRandomCode();
		}
		$order->payment_type = 'Blokbay';
		$order->cardtype     = '';
		$recurring           = ! empty( $order->membership_level ) && pmpro_isLevelRecurring( $order->membership_level );
		if ( $recurring ) {
			$order->subscription_transaction_id = 'BLOKBAY-' . $order->code;
		}
		if ( (float) $order->total <= 0 ) {
			// Free first period of a recurring level: nothing to pay now, the first renewal is sent as a payment link.
			$order->payment_transaction_id = 'BLOKBAY-' . $order->code;
			$order->status                 = 'success';
			return true;
		}
		if ( ! Blokbay_PMPro_Settings::ready() ) {
			$order->error = __( 'Crypto payments are not configured yet. Please contact the site owner.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
			return false;
		}
		if ( ! Blokbay_PMPro_API::supported( Blokbay_PMPro_Payments::currency() ) ) {
			$order->error = __( 'This currency cannot be paid in crypto. Please contact the site owner.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
			return false;
		}
		$order->status = 'token';
		$order->saveOrder();
		pmpro_save_checkout_data_to_order( $order );
		$url = Blokbay_PMPro_Payments::start( $order );
		if ( '' === $url ) {
			$order->error = __( 'The crypto payment could not be created. Please try again in a moment.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
			return false;
		}
		Blokbay_PMPro_Payments::redirect( $url );
		return false; // Not reached: redirect() exits.
	}

	/**
	 * "Recheck payment" of a token order in the admin: asks Blokbay for the payment status.
	 *
	 * @param MemberOrder $order Order.
	 * @return true|string
	 */
	public function check_token_order( $order ) {
		if ( 'token' !== $order->status ) {
			return __( 'This order is not waiting for a payment.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
		}
		$result = Blokbay_PMPro_Payments::check( $order );
		return 'paid' === $result ? true : __( 'The crypto payment has not been received yet.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
	}

	/**
	 * Cancelling a subscription only stops the payment links: nothing is ever charged, so there is nothing to cancel at Blokbay.
	 * Pending renewal orders of the subscription are closed by the next renewal check.
	 *
	 * @param PMPro_Subscription $subscription Subscription.
	 * @return bool
	 */
	public function cancel_subscription( $subscription ) {
		return true;
	}

	/**
	 * Keeps the next payment date of a subscription in line with its orders: the oldest pending renewal, or one period after the
	 * latest paid order.
	 *
	 * @param PMPro_Subscription $subscription Subscription.
	 * @return string|null
	 */
	public function update_subscription_info( $subscription ) {
		$update  = array();
		$oldest  = $subscription->get_orders(
			array(
				'limit'   => 1,
				'orderby' => '`timestamp` ASC, `id` ASC',
			)
		);
		$first   = $oldest ? current( $oldest ) : null;
		$pending = $subscription->get_orders(
			array(
				'status'  => 'pending',
				'orderby' => '`timestamp` ASC, `id` ASC',
				'limit'   => 1,
			)
		);
		if ( $pending ) {
			$update['next_payment_date'] = gmdate( 'Y-m-d H:i:s', current( $pending )->getTimestamp( true ) );
		} else {
			$paid = $subscription->get_orders(
				array(
					'status' => 'success',
					'limit'  => 1,
				)
			);
			if ( $paid ) {
				$last  = current( $paid );
				$is_first = $first && (int) $last->id === (int) $first->id;
				if ( ! $is_first || empty( $subscription->get_next_payment_date() ) ) {
					$update['next_payment_date'] = gmdate( 'Y-m-d H:i:s', strtotime( '+ ' . $subscription->get_cycle_number() . ' ' . $subscription->get_cycle_period(), $last->getTimestamp( true ) ) );
				}
			}
		}
		if ( $update ) {
			$subscription->set( $update );
		}
		return null;
	}
}
