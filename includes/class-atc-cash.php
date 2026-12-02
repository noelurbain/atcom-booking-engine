<?php
/**
 * Cash on arrival: the traveler pays the driver in cash; the card is only held as a guarantee (Stripe manual
 * capture). Settings → Cash on arrival: off by default, for the listed airports (CUN) and providers (CAT) only.
 *
 * - Offered on the payment page for pickups within 6 days (a card hold lasts about 7 days).
 * - Booking: payment "cash_hold". The provider's ledger line is "cash" (they collect the money, no payout);
 *   our share is owed by the provider.
 * - When the ride is completed the hold is released. For a no-show our team can charge it in Control.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Cash {

	const MAX_DAYS = 6;

	public static function init(): void {
		add_action( 'atc_booking_completed', array( __CLASS__, 'on_completed' ) );
		add_action( 'atc_hourly', array( __CLASS__, 'hourly' ) );
	}

	private static function list_of( string $key ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) ATC_Settings::get( $key ) ) ) ) );
	}

	/** Can this booking be paid in cash? */
	public static function eligible( array $b ): bool {
		if ( ! ATC_Settings::get( 'cash_on' ) || ATC_Estimates::is_booking( $b ) ) {
			return false;
		}
		if ( ! in_array( strtoupper( (string) ( $b['snap']['iata'] ?? '' ) ), self::list_of( 'cash_airports' ), true ) ) {
			return false;
		}
		$parties = array_map( 'intval', self::list_of( 'cash_parties' ) );
		foreach ( (array) $b['legs'] as $l ) {
			if ( ! in_array( (int) $l['party_id'], $parties, true ) ) {
				return false;
			}
		}
		$first = $b['legs'][0]['pickup_at'] ?? null;
		$last  = end( $b['legs'] )['pickup_at'] ?? null;
		if ( ! $first || ! $last ) {
			return false;
		}
		return strtotime( $last . ' UTC' ) - time() <= self::MAX_DAYS * DAY_IN_SECONDS;
	}

	public static function chosen( array $b ): bool {
		return ! empty( $b['snap']['cash'] );
	}

	/** The traveler picked cash (or card) on the payment page. */
	public static function choose( array $b, bool $cash ) {
		if ( $cash && ! self::eligible( $b ) ) {
			return new WP_Error( 'atc_cash', 'Cash is not available for this booking.', array( 'status' => 409 ) );
		}
		$snap = $b['snap'];
		if ( $cash ) {
			$snap['cash'] = true;
		} else {
			unset( $snap['cash'] );
		}
		ATC_Checkout::snapshot( (int) $b['id'], $snap );
		// A payment form already opened: switch it between "charge now" and "hold only".
		if ( ! empty( $b['stripe_payment_intent'] ) ) {
			$pi = ATC_Checkout::stripe( 'GET', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) );
			if ( ! is_wp_error( $pi ) && in_array( $pi['status'], array( 'requires_payment_method', 'requires_confirmation' ), true ) ) {
				ATC_Checkout::stripe( 'POST', 'payment_intents/' . rawurlencode( $pi['id'] ), array( 'capture_method' => $cash ? 'manual' : 'automatic', 'metadata' => array( 'cash' => $cash ? '1' : '' ) ) );
			}
		}
		return array( 'cash' => $cash );
	}

	public static function on_hold( array $b ): bool {
		return 'cash_hold' === ( $b['snap']['payment'] ?? '' ) && ! empty( $b['stripe_payment_intent'] );
	}

	/** Ride done: the driver collected the cash, let the card go. */
	public static function on_completed( int $booking_id ): void {
		$b = ATC_Checkout::find( '', $booking_id );
		if ( $b && self::on_hold( $b ) ) {
			self::release( $b, 'Ride completed, paid in cash' );
		}
	}

	public static function release( array $b, string $why ) {
		if ( ! self::on_hold( $b ) ) {
			return new WP_Error( 'atc_cash', 'This booking has no cash guarantee on hold.', array( 'status' => 409 ) );
		}
		$pi = ATC_Checkout::stripe( 'POST', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) . '/cancel', array( 'cancellation_reason' => 'requested_by_customer' ) );
		if ( is_wp_error( $pi ) ) {
			$st = ATC_Checkout::stripe( 'GET', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) );
			if ( is_wp_error( $st ) || 'canceled' !== ( $st['status'] ?? '' ) ) {
				return new WP_Error( 'atc_cash', 'Stripe did not release the hold: ' . $pi->get_error_message(), array( 'status' => 502 ) );
			}
		}
		$b['snap']['payment']     = 'cash';
		$b['snap']['released_at'] = gmdate( 'Y-m-d H:i:s' );
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		ATC_Install::log( 'booking', (int) $b['id'], 'cash_released', array( 'why' => $why ) );
		return array( 'released' => true );
	}

	/** No-show or unpaid: charge the held card (all of it, or an amount up to it). */
	public static function charge( array $b, int $cents = 0 ) {
		if ( ! self::on_hold( $b ) ) {
			return new WP_Error( 'atc_cash', 'This booking has no cash guarantee on hold.', array( 'status' => 409 ) );
		}
		$body = array( 'expand' => array( 'latest_charge.balance_transaction' ) );
		if ( $cents > 0 && $cents < (int) $b['total_cents'] ) {
			$body['amount_to_capture'] = $cents;
		}
		$pi = ATC_Checkout::stripe( 'POST', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) . '/capture', $body );
		if ( is_wp_error( $pi ) ) {
			return new WP_Error( 'atc_cash', 'The card could not be charged: ' . $pi->get_error_message(), array( 'status' => 502 ) );
		}
		$b['snap']['payment']     = 'paid';
		$b['snap']['cash_charged'] = (int) ( $pi['amount_received'] ?? 0 );
		$bt = $pi['latest_charge']['balance_transaction'] ?? null;
		if ( is_array( $bt ) ) {
			$b['snap']['stripe_fee'] = (int) ( $bt['fee'] ?? 0 );
			$b['snap']['stripe_net'] = (int) ( $bt['net'] ?? 0 );
		}
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		ATC_Install::log( 'booking', (int) $b['id'], 'cash_charged', array( 'amount' => (int) ( $pi['amount_received'] ?? 0 ) ) );
		return array( 'charged' => (int) ( $pi['amount_received'] ?? 0 ) );
	}

	/** Every hour: a cash hold close to running out on a ride not completed yet → tell our team. */
	public static function hourly(): void {
		global $wpdb;
		$ids = $wpdb->get_col( 'SELECT id FROM ' . ATC_Schema::table( 'bookings' ) . " WHERE status IN ('confirmed','completed') AND snapshot LIKE '%\"payment\":\"cash_hold\"%' LIMIT 50" ); // phpcs:ignore
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$b = ATC_Checkout::find( '', $id );
			if ( ! $b || ! self::on_hold( $b ) || ! empty( $b['snap']['cash_warned'] ) ) {
				continue;
			}
			$until = (int) ( $b['snap']['hold_until'] ?? 0 );
			if ( $until && $until - 18 * HOUR_IN_SECONDS <= time() ) {
				$b['snap']['cash_warned'] = gmdate( 'Y-m-d H:i:s' );
				ATC_Checkout::snapshot( $id, $b['snap'] );
				ATC_Mail::send( (string) ATC_Settings::get( 'from_email' ), '💵 CASH HOLD ENDS SOON · ' . $b['number'], ATC_Mail::wrap( 'Cash booking ' . $b['number'], ATC_Mail::p( 'The card hold of this cash booking runs out within 18 hours and the ride is not marked completed. If the traveler did not show up or did not pay, charge the card in Control now; otherwise release it.' ), 'Open in Control', home_url( '/control/bookings/' . $b['number'] . '/' ) ), array( 'kind' => 'team' ) );
			}
		}
	}
}
