<?php
/**
 * Settings of the Blokbay gateway (Memberships > Settings > Payment Gateways > Crypto (Blokbay)), saved in one option array.
 *
 * @package Blokbay_PMPro
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option array, "blokbay_pmpro": Blokbay keys, webhook secret and renewal rules.
 */
class Blokbay_PMPro_Settings {
	const OPTION = 'blokbay_pmpro';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'secret_key'     => '',
			'public_key'     => '',
			'webhook_secret' => '',
			'base_url'       => Blokbay_PMPro_API::DEFAULT_BASE,
			'lead_days'      => '7',
			'reminder_days'  => '0,3',
			'grace_days'     => '7',
		);
	}

	/**
	 * Saved setting.
	 *
	 * @param string $key Setting name.
	 * @return string
	 */
	public static function get( $key ) {
		$all      = get_option( self::OPTION, array() );
		$defaults = self::defaults();
		if ( is_array( $all ) && isset( $all[ $key ] ) && is_scalar( $all[ $key ] ) ) {
			return (string) $all[ $key ];
		}
		return isset( $defaults[ $key ] ) ? (string) $defaults[ $key ] : '';
	}

	/**
	 * True when the secret key is saved (payments can be created).
	 *
	 * @return bool
	 */
	public static function ready() {
		return '' !== self::get( 'secret_key' );
	}

	/**
	 * API client with the saved secret key.
	 *
	 * @return Blokbay_PMPro_API
	 */
	public static function api() {
		return new Blokbay_PMPro_API( self::get( 'secret_key' ), self::get( 'base_url' ) );
	}

	/**
	 * Webhook address of this site.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return add_query_arg( Blokbay_PMPro_Payments::Q_WEBHOOK, '1', home_url( '/' ) );
	}

	/**
	 * Days after the due date on which a reminder is sent, sorted, between 0 and 60.
	 *
	 * @param mixed $value Raw list ("0,3").
	 * @return int[]
	 */
	public static function clean_days( $value ) {
		$out = array();
		foreach ( explode( ',', is_scalar( $value ) ? (string) $value : '' ) as $part ) {
			$part = trim( $part );
			if ( '' !== $part && ctype_digit( $part ) && (int) $part <= 60 ) {
				$out[ (int) $part ] = (int) $part;
			}
		}
		ksort( $out );
		return array_slice( array_values( $out ), 0, 6 );
	}

	/**
	 * Sanitizes submitted values. Secret fields are never printed back: an empty field keeps the saved value.
	 *
	 * @param mixed $input Submitted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = get_option( self::OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$out   = self::defaults();
		foreach ( array( 'secret_key', 'webhook_secret' ) as $key ) {
			$value       = isset( $input[ $key ] ) ? Blokbay_PMPro_API::clean_key( $input[ $key ] ) : '';
			$out[ $key ] = '' !== $value ? $value : ( isset( $old[ $key ] ) ? Blokbay_PMPro_API::clean_key( $old[ $key ] ) : '' );
		}
		$out['public_key']    = isset( $input['public_key'] ) ? Blokbay_PMPro_API::clean_key( $input['public_key'] ) : '';
		$out['base_url']      = Blokbay_PMPro_API::clean_base_url( isset( $input['base_url'] ) ? $input['base_url'] : '' );
		$lead                 = isset( $input['lead_days'] ) ? absint( $input['lead_days'] ) : 7;
		$grace                = isset( $input['grace_days'] ) ? absint( $input['grace_days'] ) : 7;
		$out['lead_days']     = (string) min( 30, $lead );
		$out['grace_days']    = (string) min( 60, $grace );
		$out['reminder_days'] = implode( ',', self::clean_days( isset( $input['reminder_days'] ) ? $input['reminder_days'] : '' ) );
		return $out;
	}

	/**
	 * Keys and API address for the one-click connection (Blokbay_PMPro_Connect).
	 *
	 * @return array
	 */
	public static function connection_settings() {
		return array(
			'secret_key'     => self::get( 'secret_key' ),
			'public_key'     => self::get( 'public_key' ),
			'webhook_secret' => self::get( 'webhook_secret' ),
			'base_url'       => self::get( 'base_url' ),
		);
	}

	/**
	 * Saves the keys received from the one-click connection; every other setting stays as it is.
	 *
	 * @param array $keys secret_key, public_key, webhook_secret.
	 */
	public static function save_connection( array $keys ) {
		$all = get_option( self::OPTION, array() );
		$all = array_merge( self::defaults(), is_array( $all ) ? $all : array() );
		foreach ( array( 'secret_key', 'public_key', 'webhook_secret' ) as $name ) {
			if ( isset( $keys[ $name ] ) ) {
				$all[ $name ] = Blokbay_PMPro_API::clean_key( $keys[ $name ] );
			}
		}
		update_option( self::OPTION, $all, false );
	}

	/**
	 * Saves the values posted from the Paid Memberships Pro payment settings form (its nonce is checked by Paid Memberships Pro before
	 * the gateway save method runs).
	 */
	public static function save_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce pmpro_paymentsettings_nonce verified by Paid Memberships Pro in adminpages/paymentsettings.php before save_settings_fields() runs; values sanitized in sanitize().
		$raw = isset( $_POST[ self::OPTION ] ) && is_array( $_POST[ self::OPTION ] ) ? map_deep( wp_unslash( $_POST[ self::OPTION ] ), 'sanitize_text_field' ) : array();
		update_option( self::OPTION, self::sanitize( $raw ), false );
	}

	/**
	 * Settings fields, printed inside the Paid Memberships Pro payment settings form.
	 */
	public static function render() {
		$o = self::OPTION;
		$c = Blokbay_PMPro_API::supported( (string) get_option( 'pmpro_currency', 'USD' ) );
		echo Blokbay_PMPro_Connect::settings_top( self::api() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML built and escaped piece by piece in Blokbay_PMPro_Connect (it contains form fields, which wp_kses_post would remove).
		blokbay_pmpro_chat_row();
		?>
		<p><?php esc_html_e( 'Accept USDT, USDC, ETH, BTC and SOL for your memberships. Each payment goes straight to your wallet: Blokbay never holds the funds. Fixed fee of 1% per payment, no monthly cost, no documents to send.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p>
		<p>
			<?php
			printf(
				/* translators: %s: address of the Blokbay dashboard. */
				esc_html__( 'Create your keys in the Blokbay dashboard, "Payments on your site": %s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ),
				'<a href="https://blokbay.com/dashboard/gateway" target="_blank" rel="noopener noreferrer">https://blokbay.com/dashboard/gateway</a>'
			);
			?>
		</p>
		<?php if ( ! $c ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'The currency of your memberships is not accepted by Blokbay. Choose USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED in the Paid Memberships Pro settings.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p></div>
		<?php endif; ?>
		<h3><?php esc_html_e( 'Blokbay keys', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></h3>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="bbp-sk"><?php esc_html_e( 'Secret key', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="password" id="bbp-sk" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $o ); ?>[secret_key]" value="" placeholder="<?php echo esc_attr( self::ready() ? __( 'Saved. Leave empty to keep it.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) : 'sk_live_...' ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="bbp-pk"><?php esc_html_e( 'Public key', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="text" id="bbp-pk" class="regular-text" name="<?php echo esc_attr( $o ); ?>[public_key]" value="<?php echo esc_attr( self::get( 'public_key' ) ); ?>" placeholder="pk_live_...">
				<p class="description"><?php esc_html_e( 'Checked on every webhook.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="bbp-wh"><?php esc_html_e( 'Webhook signing secret', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="password" id="bbp-wh" class="regular-text" autocomplete="off" name="<?php echo esc_attr( $o ); ?>[webhook_secret]" value="" placeholder="<?php echo esc_attr( '' !== self::get( 'webhook_secret' ) ? __( 'Saved. Leave empty to keep it.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ) : 'whsec_...' ); ?>">
				<p class="description">
					<?php
					printf(
						/* translators: %s: webhook address of this site. */
						esc_html__( 'In Blokbay set the webhook URL to: %s', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ),
						'<code>' . esc_html( self::webhook_url() ) . '</code>'
					);
					?>
				</p></td>
			</tr>
			<tr>
				<th scope="row"><label for="bbp-base"><?php esc_html_e( 'API address', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="url" id="bbp-base" class="regular-text" name="<?php echo esc_attr( $o ); ?>[base_url]" value="<?php echo esc_attr( self::get( 'base_url' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Leave as it is.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p></td>
			</tr>
		</table>
		<h3><?php esc_html_e( 'Renewals', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></h3>
		<p><?php esc_html_e( 'A crypto wallet cannot be charged automatically. Before each renewal date the member receives an email with a "Pay now" link; if the renewal is not paid by the end of the grace period, the membership expires.', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="bbp-lead"><?php esc_html_e( 'Send the payment link', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="number" id="bbp-lead" min="0" max="30" class="small-text" name="<?php echo esc_attr( $o ); ?>[lead_days]" value="<?php echo esc_attr( self::get( 'lead_days' ) ); ?>">
				<?php esc_html_e( 'days before the renewal date', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="bbp-rem"><?php esc_html_e( 'Reminders', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="text" id="bbp-rem" class="regular-text" name="<?php echo esc_attr( $o ); ?>[reminder_days]" value="<?php echo esc_attr( self::get( 'reminder_days' ) ); ?>">
				<p class="description"><?php esc_html_e( 'Days after the renewal date, separated by commas. Example: 0,3 (on the renewal date and three days later).', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></p></td>
			</tr>
			<tr>
				<th scope="row"><label for="bbp-grace"><?php esc_html_e( 'Grace period', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></label></th>
				<td><input type="number" id="bbp-grace" min="0" max="60" class="small-text" name="<?php echo esc_attr( $o ); ?>[grace_days]" value="<?php echo esc_attr( self::get( 'grace_days' ) ); ?>">
				<?php esc_html_e( 'days after the renewal date, then the membership expires', 'blokbay-crypto-payment-gateway-for-paid-memberships-pro' ); ?></td>
			</tr>
		</table>
		<?php
	}
}
