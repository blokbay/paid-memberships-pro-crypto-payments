<?php
/**
 * Blokbay payments for Paid Memberships Pro orders: creation of the payment, webhook, return check and "Pay now" links.
 *
 * Addresses on this site (all answered on init and then stopped):
 *   ?blokbay-pmpro-listener=1                      webhook sent by Blokbay (authenticated by its HMAC signature)
 *   ?blokbay-pmpro-return=<order code>&k=<key>     return from the payment page (checks the payment, then shows the confirmation)
 *   ?blokbay-pmpro-pay=<order code>&k=<key>        "Pay now" link of a renewal order (creates a fresh payment and opens the payment page)
 *   ?blokbay-pmpro-renew=<subscription id>&k=<key> "Pay now" link of the renewal emails: creates the renewal order if needed, then as above
 * The key is an HMAC of the order code (or subscription id) with a secret of this site, so a link works only for its own order.
 *
 * @package Blokbay_PMPro
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Payments for orders of the "blokbay" gateway.
 */
class Blokbay_PMPro_Payments {
	const Q_WEBHOOK = 'blokbay-pmpro-listener';
	const Q_RETURN  = 'blokbay-pmpro-return';
	const Q_PAY     = 'blokbay-pmpro-pay';
	const Q_RENEW   = 'blokbay-pmpro-renew';
	const META_PAY  = 'blokbay_payment_id';
	const META_TRY  = 'blokbay_attempts';

	/**
	 * Single instance.
	 *
	 * @var Blokbay_PMPro_Payments|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance and registers the hooks once.
	 *
	 * @return Blokbay_PMPro_Payments
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			add_action( 'init', array( self::$instance, 'listen' ), 30 );
			add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allowed_hosts' ) );
		}
		return self::$instance;
	}

	/**
	 * Currency of the memberships.
	 *
	 * @return string
	 */
	public static function currency() {
		global $pmpro_currency;
		$code = ! empty( $pmpro_currency ) ? $pmpro_currency : get_option( 'pmpro_currency', 'USD' );
		return strtoupper( (string) $code );
	}

	/**
	 * Lets wp_safe_redirect() open the Blokbay payment page.
	 *
	 * @param string[] $hosts Allowed hosts.
	 * @return string[]
	 */
	public static function allowed_hosts( $hosts ) {
		$host = wp_parse_url( Blokbay_PMPro_Settings::get( 'base_url' ), PHP_URL_HOST );
		if ( $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Redirects and stops.
	 *
	 * @param string $url Address.
	 */
	public static function redirect( $url ) {
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Key of the links of an order.
	 *
	 * @param string $code Order code.
	 * @return string
	 */
	public static function key( $code ) {
		return substr( hash_hmac( 'sha256', 'blokbay-pmpro|' . $code, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Link of an order: return from the payment page or "Pay now".
	 *
	 * @param string $query Q_RETURN or Q_PAY.
	 * @param string $code  Order code.
	 * @return string
	 */
	public static function link( $query, $code ) {
		return add_query_arg(
			array(
				$query => rawurlencode( $code ),
				'k'    => self::key( $code ),
			),
			home_url( '/' )
		);
	}

	/**
	 * "Pay now" link of the renewal emails of a subscription.
	 *
	 * @param int $sub_id Subscription id.
	 * @return string
	 */
	public static function renew_link( $sub_id ) {
		return add_query_arg(
			array(
				self::Q_RENEW => (int) $sub_id,
				'k'           => self::key( 'sub' . (int) $sub_id ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Fields of the Blokbay payment for an order.
	 *
	 * @param MemberOrder $order Order.
	 * @return array
	 */
	public static function fields( $order ) {
		$currency = self::currency();
		$level    = pmpro_getLevel( $order->membership_id );
		$name     = $level ? $level->name : __( 'Membership', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
		$renewal  = 'pending' === $order->status || 'error' === $order->status;
		$fields   = array(
			'amount'      => Blokbay_PMPro_API::amount( $order->total, $currency ),
			'currency'    => $currency,
			'reference'   => 'pmpro-' . $order->code,
			/* translators: 1: membership level name, 2: site name. */
			'description' => substr( sprintf( __( '%1$s - %2$s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name, wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ), 0, 200 ),
			'url_success' => self::link( self::Q_RETURN, $order->code ),
			'url_cancel'  => $renewal ? pmpro_url( 'account' ) : pmpro_url( 'checkout', '?pmpro_level=' . (int) $order->membership_id ),
		);
		$user = get_userdata( (int) $order->user_id );
		if ( $user && is_email( $user->user_email ) ) {
			$fields['customer_email'] = $user->user_email;
		}
		return $fields;
	}

	/**
	 * Address of the payment page for an order: the payment already open at Blokbay if it is still payable, otherwise a new one.
	 * A payment already received completes the order and returns the confirmation address.
	 *
	 * @param MemberOrder $order Order ("token" at checkout, "pending" for a renewal).
	 * @return string Empty string on error.
	 */
	public static function start( $order ) {
		$api    = Blokbay_PMPro_Settings::api();
		$fields = self::fields( $order );
		$old    = (string) get_pmpro_membership_order_meta( $order->id, self::META_PAY, true );
		if ( Blokbay_PMPro_API::valid_payment_id( $old ) ) {
			$p = Blokbay_PMPro_API::clean_payment( $api->get_payment( $old ) );
			if ( isset( $p['status'] ) && 'paid' === $p['status'] && Blokbay_PMPro_API::matches( $p, $fields ) ) {
				self::apply_paid( $order, $p );
				return self::after_url( $order );
			}
			$url = isset( $p['url'] ) ? Blokbay_PMPro_API::payment_page_url( $p['url'], Blokbay_PMPro_Settings::get( 'base_url' ) ) : '';
			if ( isset( $p['status'] ) && 'pending' === $p['status'] && $url && Blokbay_PMPro_API::matches( $p, $fields ) ) {
				return $url;
			}
		}
		$try = (int) get_pmpro_membership_order_meta( $order->id, self::META_TRY, true ) + 1;
		update_pmpro_membership_order_meta( $order->id, self::META_TRY, $try );
		$res = Blokbay_PMPro_API::clean_payment( $api->create_payment( $fields, 'pmpro-' . $order->code . '-' . $fields['amount'] . '-' . $try ) );
		$url = isset( $res['url'] ) ? Blokbay_PMPro_API::payment_page_url( $res['url'], Blokbay_PMPro_Settings::get( 'base_url' ) ) : '';
		if ( empty( $res['id'] ) || '' === $url ) {
			$order->add_order_note( __( 'Blokbay: the crypto payment could not be created (check the secret key and the currency).', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) );
			$order->saveOrder();
			return '';
		}
		update_pmpro_membership_order_meta( $order->id, self::META_PAY, $res['id'] );
		return $url;
	}

	/**
	 * Asks Blokbay for the status of the last payment of an order and completes the order when it is paid.
	 *
	 * @param MemberOrder $order Order.
	 * @return string "paid", "pending", "expired" or "unknown".
	 */
	public static function check( $order ) {
		$id = (string) get_pmpro_membership_order_meta( $order->id, self::META_PAY, true );
		if ( ! Blokbay_PMPro_API::valid_payment_id( $id ) ) {
			return 'unknown';
		}
		$p = Blokbay_PMPro_API::clean_payment( Blokbay_PMPro_Settings::api()->get_payment( $id ) );
		if ( empty( $p['status'] ) ) {
			return 'unknown';
		}
		if ( 'paid' === $p['status'] ) {
			list( $code ) = self::apply_paid( $order, $p );
			return 200 === $code ? 'paid' : 'unknown';
		}
		return in_array( $p['status'], array( 'pending', 'expired' ), true ) ? $p['status'] : 'unknown';
	}

	/**
	 * Where the member goes after the payment: the confirmation page for a checkout, the order page for a renewal.
	 *
	 * @param MemberOrder $order Order.
	 * @return string
	 */
	public static function after_url( $order ) {
		if ( (int) get_pmpro_membership_order_meta( $order->id, 'blokbay_renewal', true ) ) {
			return pmpro_url( 'invoice', '?invoice=' . rawurlencode( $order->code ) );
		}
		return pmpro_url( 'confirmation', '?pmpro_level=' . (int) $order->membership_id );
	}

	/**
	 * Order of a Blokbay payment, from its reference "pmpro-<order code>".
	 *
	 * @param array $p Payment (clean_payment()).
	 * @return MemberOrder|null
	 */
	public static function order_of( array $p ) {
		if ( empty( $p['reference'] ) || ! preg_match( '/^pmpro-([A-Za-z0-9]{1,32})$/', $p['reference'], $m ) ) {
			return null;
		}
		$order = new MemberOrder( $m[1] );
		return ( ! empty( $order->id ) && PMProGateway_blokbay::ID === $order->gateway ) ? $order : null;
	}

	/**
	 * Applies a paid Blokbay payment to its order (idempotent).
	 *
	 * - Checkout order ("token"): the checkout is completed and the member gets the level.
	 * - Renewal order ("pending"): the order is marked paid and the subscription moves to the next period.
	 * - Renewal paid after the membership expired ("error"): the funds are already in the wallet, so the order is marked paid and
	 *   the level is given again for one period, without new payment links.
	 *
	 * @param MemberOrder $order Order.
	 * @param array       $p     Paid payment (clean_payment()).
	 * @return array{0: int, 1: string}
	 */
	public static function apply_paid( $order, array $p ) {
		$fields = array(
			'reference' => 'pmpro-' . $order->code,
			'amount'    => Blokbay_PMPro_API::amount( $order->total, self::currency() ),
			'currency'  => self::currency(),
		);
		if ( ! Blokbay_PMPro_API::matches( $p, $fields ) ) {
			return array( 400, 'amount mismatch' );
		}
		if ( 'success' === $order->status ) {
			return array( 200, 'already paid' );
		}
		$tx = ! empty( $p['tx'] ) ? $p['tx'] : $p['id'];
		/* translators: 1: coin, 2: network, 3: transaction hash or payment id. */
		$note = sprintf( __( 'Blokbay: paid in %1$s on %2$s, transaction %3$s.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), isset( $p['coin'] ) ? $p['coin'] : '-', isset( $p['network'] ) ? $p['network'] : '-', $tx );
		$order->payment_transaction_id = $p['id']; // The transaction hash is in the order note (it is longer than the column).
		if ( 'token' === $order->status ) {
			$order->add_order_note( $note );
			$order->saveOrder();
			pmpro_pull_checkout_data_from_order( $order );
			return pmpro_complete_async_checkout( $order ) ? array( 200, 'checkout completed' ) : array( 500, 'checkout failed' );
		}
		if ( 'pending' !== $order->status && 'error' !== $order->status ) {
			return array( 200, 'nothing to do' );
		}
		$late           = 'error' === $order->status;
		$order->status  = 'success';
		$order->add_order_note( $note );
		$order->saveOrder();
		if ( $late || ! pmpro_hasMembershipLevel( $order->membership_id, $order->user_id ) ) {
			self::give_one_period( $order );
		} else {
			do_action( 'pmpro_subscription_payment_completed', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook of Paid Memberships Pro: moves the subscription to the next period.
		}
		$user = get_userdata( (int) $order->user_id );
		if ( $user && class_exists( 'PMProEmail' ) ) {
			$email = new PMProEmail();
			$email->sendInvoiceEmail( $user, $order );
		}
		return array( 200, $late ? 'late renewal applied' : 'renewal paid' );
	}

	/**
	 * Gives the level again for one paid period after a late renewal payment (no subscription, so no further payment links).
	 *
	 * @param MemberOrder $order Paid renewal order.
	 */
	private static function give_one_period( $order ) {
		$level = pmpro_getLevel( $order->membership_id );
		if ( ! $level ) {
			return;
		}
		$number = ! empty( $level->cycle_number ) ? (int) $level->cycle_number : 1;
		$period = ! empty( $level->cycle_period ) ? $level->cycle_period : 'Month';
		pmpro_changeMembershipLevel(
			array(
				'user_id'         => (int) $order->user_id,
				'membership_id'   => (int) $level->id,
				'initial_payment' => $order->total,
				'billing_amount'  => 0,
				'cycle_number'    => 0,
				'cycle_period'    => '',
				'billing_limit'   => 0,
				'trial_amount'    => 0,
				'trial_limit'     => 0,
				'startdate'       => current_time( 'mysql' ),
				'enddate'         => gmdate( 'Y-m-d H:i:s', strtotime( '+' . $number . ' ' . $period, current_time( 'timestamp' ) ) ), // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Paid Memberships Pro stores membership dates in local time.
			),
			(int) $order->user_id
		);
		$order->add_order_note( __( 'Blokbay: renewal paid after the membership had expired; the level was given again for one period.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) );
		$order->saveOrder();
	}

	/**
	 * Answers the addresses of this plugin and stops.
	 */
	public function listen() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the webhook is authenticated by its HMAC signature; return and pay links by the HMAC key of their order.
		if ( isset( $_GET[ self::Q_WEBHOOK ] ) ) {
			list( $code, $msg ) = self::handle_webhook( Blokbay_PMPro_API::raw_body(), Blokbay_PMPro_API::signature_header() );
			status_header( $code );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html( $msg );
			exit;
		}
		if ( isset( $_GET[ self::Q_RENEW ] ) ) {
			nocache_headers();
			$sub_id = absint( wp_unslash( $_GET[ self::Q_RENEW ] ) );
			$key    = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : '';
			if ( ! $sub_id || ! hash_equals( self::key( 'sub' . $sub_id ), $key ) ) {
				wp_die( esc_html__( 'This link is not valid.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), '', array( 'response' => 403 ) );
			}
			$order = Blokbay_PMPro_Renewals::order_for_link( $sub_id );
			if ( ! $order ) {
				wp_die( esc_html__( 'This renewal can no longer be paid. Please sign up again from the membership page.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), '', array( 'response' => 410 ) );
			}
			$_GET[ self::Q_PAY ] = $order->code;
			$_GET['k']           = self::key( $order->code );
		}
		foreach ( array( self::Q_RETURN, self::Q_PAY ) as $q ) {
			if ( ! isset( $_GET[ $q ] ) ) {
				continue;
			}
			$code = preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET[ $q ] ) ) );
			$key  = isset( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : '';
			nocache_headers();
			if ( '' === $code || ! hash_equals( self::key( $code ), $key ) ) {
				wp_die( esc_html__( 'This link is not valid.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), '', array( 'response' => 403 ) );
			}
			$order = new MemberOrder( $code );
			if ( empty( $order->id ) || PMProGateway_blokbay::ID !== $order->gateway ) {
				wp_die( esc_html__( 'This link is not valid.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), '', array( 'response' => 404 ) );
			}
			if ( self::Q_RETURN === $q ) {
				if ( 'success' !== $order->status ) {
					self::check( $order );
				}
				self::redirect( self::after_url( $order ) );
			}
			if ( 'success' === $order->status ) {
				self::redirect( self::after_url( $order ) );
			}
			if ( 'pending' !== $order->status ) {
				wp_die( esc_html__( 'This renewal can no longer be paid. Please sign up again from the membership page.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), '', array( 'response' => 410 ) );
			}
			$url = self::start( $order );
			if ( '' === $url ) {
				wp_die( esc_html__( 'The crypto payment could not be created. Please try again in a moment.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), '', array( 'response' => 503 ) );
			}
			self::redirect( $url );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Checks a webhook event and applies it to its order.
	 *
	 * @param string   $raw    Raw body.
	 * @param string   $header Blokbay-Signature header.
	 * @param int|null $now    Current time (tests).
	 * @return array{0: int, 1: string}
	 */
	public static function handle_webhook( $raw, $header, $now = null ) {
		if ( ! Blokbay_PMPro_API::verify_signature( $raw, $header, Blokbay_PMPro_Settings::get( 'webhook_secret' ), $now ) ) {
			return array( 400, 'bad signature' );
		}
		$ev = Blokbay_PMPro_API::decode_event( $raw );
		if ( null === $ev ) {
			return array( 400, 'bad payload' );
		}
		$pk = Blokbay_PMPro_Settings::get( 'public_key' );
		if ( '' !== $pk && ! hash_equals( $pk, $ev['account'] ) ) {
			return array( 400, 'other account' );
		}
		Blokbay_PMPro_Connect::webhook_seen();
		if ( 'ping' === $ev['type'] ) {
			return array( 200, 'pong' );
		}
		$p = $ev['payment'];
		if ( empty( $p['id'] ) ) {
			return array( 400, 'no payment' );
		}
		$order = self::order_of( $p );
		if ( ! $order ) {
			return array( 200, 'unknown payment' ); // A payment of another site or plugin on the same Blokbay account.
		}
		if ( 'payment.paid' === $ev['type'] ) {
			return self::apply_paid( $order, $p );
		}
		if ( 'payment.expired' === $ev['type'] ) {
			if ( in_array( $order->status, array( 'token', 'pending' ), true ) ) {
				$order->add_order_note( __( 'Blokbay: the crypto payment expired without being paid. The member can pay again with a new payment.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) );
				$order->saveOrder();
			}
			return array( 200, 'expired noted' );
		}
		return array( 200, 'ignored' );
	}
}
