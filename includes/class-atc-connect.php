<?php
/**
 * Stripe Connect payouts (Express accounts). Off until Settings → "Stripe Connect payouts" is on and Connect is
 * enabled in the Stripe dashboard.
 *
 * - Provider portal → Payout details: "Get paid by Stripe" opens Stripe's own onboarding (identity, bank).
 *   Outside the US the account is a "recipient" (transfers only), as Stripe requires for cross-border payouts.
 * - Control → Payouts: an approved payout to a provider whose Stripe account can receive payouts gets a
 *   "Send with Stripe" button: one transfer in USD from our Stripe balance, then the payout is marked paid
 *   with the transfer id (the usual statement email goes out). Nothing moves without that click.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Connect {

	const OPTION = 'atc_connect_accounts'; // party_id => acct_…

	public static function on(): bool {
		return (bool) ATC_Settings::get( 'connect_on' ) && '' !== ATC_Settings::stripe_secret();
	}

	public static function account_id( int $party_id ): string {
		return (string) ( ( (array) get_option( self::OPTION, array() ) )[ $party_id ] ?? '' );
	}

	private static function save_account( int $party_id, string $acct ): void {
		$all              = (array) get_option( self::OPTION, array() );
		$all[ $party_id ] = $acct;
		update_option( self::OPTION, $all, false );
	}

	/** What the portal and Control show: none | pending | ready, cached 10 minutes. */
	public static function status( int $party_id, bool $fresh = false ): array {
		$acct = self::account_id( $party_id );
		if ( '' === $acct ) {
			return array( 'state' => 'none', 'on' => self::on() );
		}
		$key = 'atc_connect_' . $party_id;
		$c   = $fresh ? false : get_transient( $key );
		if ( false === $c ) {
			$a = ATC_Checkout::stripe( 'GET', 'accounts/' . rawurlencode( $acct ) );
			if ( is_wp_error( $a ) ) {
				return array( 'state' => 'pending', 'on' => self::on(), 'error' => $a->get_error_message() );
			}
			$c = array(
				'state'    => ! empty( $a['payouts_enabled'] ) ? 'ready' : 'pending',
				'details'  => ! empty( $a['details_submitted'] ),
				'due'      => array_values( (array) ( $a['requirements']['currently_due'] ?? array() ) ),
				'currency' => strtoupper( (string) ( $a['default_currency'] ?? '' ) ),
			);
			set_transient( $key, $c, 10 * MINUTE_IN_SECONDS );
		}
		return $c + array( 'on' => self::on() );
	}

	/** Start or continue Stripe's onboarding: returns the Stripe URL to open. */
	public static function onboarding_url( int $party_id, string $back ) {
		if ( ! self::on() ) {
			return new WP_Error( 'atc_connect', 'Stripe payouts are not open yet.', array( 'status' => 409 ) );
		}
		$p = ATC_Catalog::party( $party_id );
		if ( ! $p ) {
			return new WP_Error( 'atc_not_found', 'Provider not found.', array( 'status' => 404 ) );
		}
		$acct = self::account_id( $party_id );
		if ( '' === $acct ) {
			$cc   = strtoupper( (string) ( $p['country'] ?? '' ) );
			$body = array(
				'type'                       => 'express',
				'email'                      => (string) $p['email'],
				'capabilities'               => array( 'transfers' => array( 'requested' => 'true' ) ),
				'business_profile'           => array( 'name' => (string) $p['name'], 'product_description' => 'Airport transfers sold on AirportTransportation.com' ),
				'metadata'                   => array( 'party_id' => $party_id ),
			);
			if ( preg_match( '/^[A-Z]{2}$/', $cc ) ) {
				$body['country'] = $cc;
				if ( 'US' !== $cc ) {
					$body['tos_acceptance'] = array( 'service_agreement' => 'recipient' );
				}
			}
			$a = ATC_Checkout::stripe( 'POST', 'accounts', $body );
			if ( is_wp_error( $a ) ) {
				return $a;
			}
			$acct = (string) $a['id'];
			self::save_account( $party_id, $acct );
			ATC_Install::log( 'party', $party_id, 'connect_account', array( 'account' => $acct ) );
		}
		$link = ATC_Checkout::stripe(
			'POST',
			'account_links',
			array(
				'account'     => $acct,
				'refresh_url' => add_query_arg( 'connect', 'again', $back ),
				'return_url'  => add_query_arg( 'connect', 'done', $back ),
				'type'        => 'account_onboarding',
			)
		);
		delete_transient( 'atc_connect_' . $party_id );
		return is_wp_error( $link ) ? $link : array( 'url' => (string) $link['url'] );
	}

	/** Control: send an approved payout with a Stripe transfer, then mark it paid. */
	public static function send( int $payout_id ) {
		global $wpdb;
		if ( ! self::on() ) {
			return new WP_Error( 'atc_connect', 'Stripe Connect payouts are off (Settings).', array( 'status' => 409 ) );
		}
		$p = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ATC_Schema::table( 'payouts' ) . ' WHERE id = %d', $payout_id ), ARRAY_A );
		if ( ! $p || 'paid' === $p['status'] ) {
			return new WP_Error( 'atc_connect', 'This payout is not waiting to be paid.', array( 'status' => 409 ) );
		}
		$st = self::status( (int) $p['party_id'], true );
		if ( 'ready' !== $st['state'] ) {
			return new WP_Error( 'atc_connect', 'This provider’s Stripe account can’t receive payouts yet.', array( 'status' => 409 ) );
		}
		$tr = ATC_Checkout::stripe(
			'POST',
			'transfers',
			array(
				'amount'         => (int) $p['amount_cents'],
				'currency'       => 'usd',
				'destination'    => self::account_id( (int) $p['party_id'] ),
				'transfer_group' => 'payout-' . $payout_id,
				'description'    => 'Airport Transportation payout ' . $p['period'],
				'metadata'       => array( 'payout_id' => $payout_id, 'party_id' => (int) $p['party_id'], 'period' => $p['period'] ),
			)
		);
		if ( is_wp_error( $tr ) ) {
			return new WP_Error( 'atc_connect', 'Stripe did not send it: ' . $tr->get_error_message() . ' Nothing was marked paid.', array( 'status' => 502 ) );
		}
		ATC_Install::log( 'payout', $payout_id, 'connect_transfer', array( 'transfer' => $tr['id'] ) );
		return ATC_Payouts::mark_paid( $payout_id, 'Stripe ' . $tr['id'] );
	}
}
