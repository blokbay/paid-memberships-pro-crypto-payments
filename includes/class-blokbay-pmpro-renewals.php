<?php
/**
 * Renewals of recurring memberships paid with Blokbay. A wallet cannot be charged automatically, so before each renewal date the
 * plugin creates a pending renewal order and emails the member a "Pay now" link; reminders follow on the chosen days; when the grace
 * period ends without payment the membership expires. Runs every hour (WP-Cron event blokbay_pmpro_renewals).
 *
 * @package Blokbay_PMPro
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renewal links, reminders and expiry.
 */
class Blokbay_PMPro_Renewals {
	const HOOK = 'blokbay_pmpro_renewals';
	const DAY  = 86400;

	/**
	 * Single instance.
	 *
	 * @var Blokbay_PMPro_Renewals|null
	 */
	private static $instance = null;

	/**
	 * Returns the single instance and registers the hooks once.
	 *
	 * @return Blokbay_PMPro_Renewals
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			add_action( self::HOOK, array( __CLASS__, 'run' ) );
			add_action( 'init', array( __CLASS__, 'schedule' ) );
		}
		return self::$instance;
	}

	/**
	 * Makes sure the hourly event exists (also after a database restore).
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * Subscriptions of this gateway with the given status.
	 *
	 * @param string $status Subscription status.
	 * @return PMPro_Subscription[]
	 */
	private static function subscriptions( $status ) {
		$all    = array();
		$offset = 0;
		do {
			$page   = PMPro_Subscription::get_subscriptions(
				array(
					'gateway' => PMProGateway_blokbay::ID,
					'status'  => $status,
					'limit'   => 200,
					'offset'  => $offset,
					'orderby' => '`id` ASC',
				)
			);
			$all    = array_merge( $all, $page );
			$offset += 200;
		} while ( count( $page ) === 200 && $offset < 20000 );
		return $all;
	}

	/**
	 * Hourly check. Returns a summary (used by the tests).
	 *
	 * @param int|null $now Current time (tests).
	 * @return array
	 */
	public static function run( $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$done = array(
			'notices'   => 0,
			'created'   => 0,
			'reminders' => 0,
			'expired'   => 0,
			'closed'    => 0,
		);
		if ( ! class_exists( 'PMPro_Subscription' ) ) {
			return $done;
		}
		$lead  = (int) Blokbay_PMPro_Settings::get( 'lead_days' );
		$grace = (int) Blokbay_PMPro_Settings::get( 'grace_days' );
		$days  = Blokbay_PMPro_Settings::clean_days( Blokbay_PMPro_Settings::get( 'reminder_days' ) );
		foreach ( self::subscriptions( 'active' ) as $sub ) {
			$pending = $sub->get_orders(
				array(
					'status'  => 'pending',
					'orderby' => '`timestamp` ASC, `id` ASC',
					'limit'   => 5,
				)
			);
			if ( ! $pending ) {
				$next = (int) $sub->get_next_payment_date( 'timestamp', false );
				if ( ! $next || $sub->billing_limit_reached() ) {
					continue;
				}
				$noticed = (int) get_pmpro_subscription_meta( $sub->get_id(), 'blokbay_notice_due', true ) === $next;
				if ( $now >= $next ) {
					// Renewal date reached: the pending order is created now (Paid Memberships Pro reads it as a payment due).
					if ( self::create_renewal( $sub, $next, ! $noticed ) ) {
						++$done['created'];
					}
				} elseif ( $next - $lead * self::DAY <= $now && ! $noticed ) {
					// Early notice with the "Pay now" link; the order is created only when the member opens the link or on the date.
					update_pmpro_subscription_meta( $sub->get_id(), 'blokbay_notice_due', $next );
					self::email_subscription( $sub, $next, 'renewal' );
					++$done['notices'];
				}
				continue;
			}
			foreach ( $pending as $order ) {
				$due = (int) get_pmpro_membership_order_meta( $order->id, 'blokbay_due', true );
				$due = $due ? $due : $order->getTimestamp( true );
				if ( $now >= $due + $grace * self::DAY ) {
					self::expire( $order );
					++$done['expired'];
					continue;
				}
				$sent = array_filter( explode( ',', (string) get_pmpro_membership_order_meta( $order->id, 'blokbay_reminders', true ) ), 'strlen' );
				foreach ( $days as $d ) {
					if ( $now >= $due + $d * self::DAY && ! in_array( (string) $d, $sent, true ) ) {
						$sent[] = (string) $d;
						update_pmpro_membership_order_meta( $order->id, 'blokbay_reminders', implode( ',', $sent ) );
						self::email( $order, 'reminder' );
						++$done['reminders'];
						break; // At most one email per order and run.
					}
				}
			}
		}
		// Cancelled subscriptions: their pending renewal orders can no longer be paid.
		foreach ( self::subscriptions( 'cancelled' ) as $sub ) {
			foreach ( $sub->get_orders( array( 'status' => 'pending' ) ) as $order ) {
				$order->status = 'error';
				$order->add_order_note( __( 'Blokbay: renewal closed because the subscription was cancelled.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) );
				$order->saveOrder();
				++$done['closed'];
			}
		}
		return $done;
	}

	/**
	 * Amount of the next renewal: the trial amount for the first trial_limit renewals, then the billing amount.
	 *
	 * @param PMPro_Subscription $sub Subscription.
	 * @return float
	 */
	private static function renewal_amount( $sub ) {
		$trial = (int) $sub->get_trial_limit();
		if ( $trial > 0 ) {
			$paid = count(
				$sub->get_orders(
					array(
						'status' => 'success',
						'limit'  => $trial + 1,
					)
				)
			);
			if ( $paid <= $trial ) {
				return (float) $sub->get_trial_amount();
			}
		}
		return (float) $sub->get_billing_amount();
	}

	/**
	 * Creates the pending renewal order of a subscription (idempotent: an existing pending order is returned).
	 *
	 * @param PMPro_Subscription $sub   Subscription.
	 * @param int                $next  Renewal date (UTC timestamp).
	 * @param bool               $email True to email the payment link.
	 * @return MemberOrder|null
	 */
	public static function create_renewal( $sub, $next, $email = true ) {
		$open = $sub->get_orders(
			array(
				'status' => 'pending',
				'limit'  => 1,
			)
		);
		if ( $open ) {
			return current( $open );
		}
		$order                              = new MemberOrder();
		$order->user_id                     = (int) $sub->get_user_id();
		$order->membership_id               = (int) $sub->get_membership_level_id();
		$order->gateway                     = PMProGateway_blokbay::ID;
		$order->gateway_environment         = $sub->get_gateway_environment();
		$order->subscription_transaction_id = $sub->get_subscription_transaction_id();
		$order->payment_type                = 'Blokbay';
		$order->billing                     = new stdClass();
		foreach ( array( 'name', 'street', 'street2', 'city', 'state', 'zip', 'country', 'phone' ) as $f ) {
			$order->billing->$f = '';
		}
		$order->subtotal  = pmpro_round_price( self::renewal_amount( $sub ) );
		$order->tax       = 0;
		$order->total     = $order->subtotal;
		$order->status    = $order->total > 0 ? 'pending' : 'success';
		$order->timestamp = $next;
		$order->datetime  = gmdate( 'Y-m-d H:i:s', $next );
		$order->setGateway( PMProGateway_blokbay::ID );
		if ( false === $order->saveOrder() || empty( $order->id ) ) {
			return null;
		}
		update_pmpro_membership_order_meta( $order->id, 'blokbay_renewal', 1 );
		update_pmpro_membership_order_meta( $order->id, 'blokbay_due', $next );
		if ( 'success' === $order->status ) {
			$order->payment_transaction_id = 'BLOKBAY-' . $order->code;
			$order->saveOrder();
			do_action( 'pmpro_subscription_payment_completed', $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook of Paid Memberships Pro: moves the subscription to the next period.
			return $order;
		}
		$order->add_order_note( __( 'Blokbay: renewal order created, waiting for the crypto payment.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) );
		$order->saveOrder();
		$sub->update();
		if ( $email ) {
			self::email( $order, 'renewal' );
		}
		return $order;
	}

	/**
	 * Order opened by the "Pay now" link of a subscription: its pending renewal, a new one when the renewal date is within the notice
	 * period, or the last paid renewal (the member then sees the paid order). Null when the subscription is no longer active.
	 *
	 * @param int $sub_id Subscription id.
	 * @return MemberOrder|null
	 */
	public static function order_for_link( $sub_id ) {
		$sub = new PMPro_Subscription( $sub_id );
		if ( empty( $sub->get_id() ) || PMProGateway_blokbay::ID !== $sub->get_gateway() ) {
			return null;
		}
		if ( 'active' !== $sub->get_status() ) {
			return null;
		}
		$next = (int) $sub->get_next_payment_date( 'timestamp', false );
		$lead = (int) Blokbay_PMPro_Settings::get( 'lead_days' );
		if ( $next && $next - max( 1, $lead ) * self::DAY <= time() ) {
			return self::create_renewal( $sub, $next, false );
		}
		$paid = $sub->get_orders(
			array(
				'status' => 'success',
				'limit'  => 1,
			)
		);
		return $paid ? current( $paid ) : null;
	}

	/**
	 * Ends the membership of an unpaid renewal after the grace period.
	 *
	 * @param MemberOrder $order Pending renewal order.
	 */
	public static function expire( $order ) {
		$order->status = 'error';
		$order->add_order_note( __( 'Blokbay: renewal not paid by the end of the grace period, the membership expired.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) );
		$order->saveOrder();
		if ( pmpro_hasMembershipLevel( $order->membership_id, $order->user_id ) ) {
			pmpro_cancelMembershipLevel( (int) $order->membership_id, (int) $order->user_id, 'expired' );
		}
		self::email( $order, 'expired' );
	}

	/**
	 * Sends a renewal email about a pending order.
	 *
	 * @param MemberOrder $order Renewal order.
	 * @param string      $kind  renewal, reminder or expired.
	 * @return bool
	 */
	public static function email( $order, $kind ) {
		$due = (int) get_pmpro_membership_order_meta( $order->id, 'blokbay_due', true );
		$sub = $order->get_subscription();
		$link = $sub ? Blokbay_PMPro_Payments::renew_link( (int) $sub->get_id() ) : Blokbay_PMPro_Payments::link( Blokbay_PMPro_Payments::Q_PAY, $order->code );
		return self::send( (int) $order->user_id, (int) $order->membership_id, (float) $order->total, $due, $link, $kind );
	}

	/**
	 * Sends the early renewal notice of a subscription (before its pending order exists).
	 *
	 * @param PMPro_Subscription $sub  Subscription.
	 * @param int                $due  Renewal date (UTC timestamp).
	 * @param string             $kind renewal.
	 * @return bool
	 */
	public static function email_subscription( $sub, $due, $kind ) {
		return self::send( (int) $sub->get_user_id(), (int) $sub->get_membership_level_id(), self::renewal_amount( $sub ), $due, Blokbay_PMPro_Payments::renew_link( (int) $sub->get_id() ), $kind );
	}

	/**
	 * Sends a renewal email in the language of the member.
	 *
	 * @param int    $user_id  Member.
	 * @param int    $level_id Membership level.
	 * @param float  $total    Amount.
	 * @param int    $due      Renewal date (UTC timestamp).
	 * @param string $link     "Pay now" link.
	 * @param string $kind     renewal, reminder or expired.
	 * @return bool
	 */
	private static function send( $user_id, $level_id, $total, $due, $link, $kind ) {
		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return false;
		}
		$switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( $user->ID );
		$level    = pmpro_getLevel( $level_id );
		$name     = $level ? $level->name : __( 'Membership', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
		$site     = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$date     = date_i18n( get_option( 'date_format' ), $due ? $due + (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) : time() );
		$amount   = html_entity_decode( wp_strip_all_tags( pmpro_formatPrice( $total ) ), ENT_QUOTES, 'UTF-8' );
		$hello = __( 'Hello,', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
		$pay   = Blokbay_PMPro_Connect::only_my_coins( __( 'Pay now in crypto (USDT, USDC, ETH, BTC or SOL) with this link:', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) ) . "\n" . $link;
		$free  = __( 'Nothing is charged automatically: if you do not want to renew, simply do not pay.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' );
		/* translators: %d: number of days of the grace period. */
		$grace = sprintf( __( 'If the renewal is not paid within %d days of the renewal date, the membership expires.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), (int) Blokbay_PMPro_Settings::get( 'grace_days' ) );
		/* translators: %s: amount to pay. */
		$amt = sprintf( __( 'Amount: %s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $amount );
		if ( 'expired' === $kind ) {
			/* translators: 1: membership level name, 2: site name. */
			$subject = sprintf( __( 'Your %1$s membership at %2$s has expired', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name, $site );
			$lines   = array(
				$hello,
				/* translators: %s: membership level name. */
				sprintf( __( 'The renewal of your %s membership was not paid, so the membership has expired.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name ),
				/* translators: %s: address of the membership levels page. */
				sprintf( __( 'You can join again at any time: %s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), pmpro_url( 'levels' ) ),
			);
		} elseif ( 'reminder' === $kind ) {
			/* translators: 1: membership level name, 2: site name. */
			$subject = sprintf( __( 'Reminder: renew your %1$s membership at %2$s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name, $site );
			$lines   = array(
				$hello,
				/* translators: 1: membership level name, 2: renewal date. */
				sprintf( __( 'The renewal of your %1$s membership was due on %2$s and has not been paid yet.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name, $date ) . ' ' . $amt,
				$pay,
				$free . ' ' . $grace,
			);
		} else {
			/* translators: 1: membership level name, 2: site name. */
			$subject = sprintf( __( 'Renew your %1$s membership at %2$s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name, $site );
			$lines   = array(
				$hello,
				/* translators: 1: membership level name, 2: renewal date. */
				sprintf( __( 'Your %1$s membership renews on %2$s.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ), $name, $date ) . ' ' . $amt,
				$pay,
				$free . ' ' . $grace,
			);
		}
		$body = implode( "\n\n", $lines );
		$sent = wp_mail( $user->user_email, $subject, $body . "\n\n" . $site . "\n" . home_url( '/' ) );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $sent;
	}
}
