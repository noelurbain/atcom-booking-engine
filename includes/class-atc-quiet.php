<?php
/**
 * Quiet providers: live providers with live prices who haven't opened their portal in 21 days (or never).
 * They can still get bookings, so we want them to check their prices and zones and to confirm rides.
 * Control → Needs you today lists them with a preview and a "send reminder" button; when the setting
 * "quiet_reminders" is on, the hourly job also sends the reminder by itself on Mondays, at most once every
 * 14 days per provider and 20 per run, only to providers who are our only outside partner at an airport.
 * Noel's own companies and placeholders on our own mailbox are never reminded.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Quiet {

	/** Noel's own companies: CAT, Puerto Vallarta Airport Transportation, Los Cabos Airport Transportation. */
	const OWN      = array( 313, 341, 328 );
	const DAYS     = 21;
	const EVERY    = 14;
	const REMINDED = 'atc_quiet_reminded'; // party_id => Y-m-d

	public static function init(): void {
		add_action( 'atc_hourly', array( __CLASS__, 'hourly' ) );
	}

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	public static function own( int $party_id ): bool {
		return in_array( $party_id, (array) apply_filters( 'atc_own_providers', self::OWN ), true );
	}

	/** Placeholder entries that use our own mailbox ("Local partner"): never real supply, never reminded. */
	private static function placeholder( string $email ): bool {
		return (bool) preg_match( '/@airporttransportation\.com$/i', trim( $email ) );
	}

	/** party_id => [iata, …]: airports where this provider is the only outside company with live prices. */
	public static function sole_map(): array {
		global $wpdb;
		$p    = self::t( 'parties' );
		$s    = self::t( 'services' );
		$a    = self::t( 'airports' );
		$rows = $wpdb->get_results(
			"SELECT DISTINCT s.party_id, p.email, a.iata FROM {$s} s JOIN {$p} p ON p.id = s.party_id AND p.type = 'provider' AND p.status = 'live'
			JOIN {$a} a ON a.id = s.airport_id WHERE s.status = 'live'", // phpcs:ignore
			ARRAY_A
		);
		$by = array();
		foreach ( $rows as $r ) {
			$id = (int) $r['party_id'];
			if ( self::own( $id ) || self::placeholder( (string) $r['email'] ) ) {
				continue;
			}
			$by[ (string) $r['iata'] ][ $id ] = true;
		}
		$out = array();
		foreach ( $by as $iata => $ids ) {
			if ( 1 === count( $ids ) ) {
				$out[ (int) array_key_first( $ids ) ][] = $iata;
			}
		}
		foreach ( $out as &$list ) {
			sort( $list );
		}
		return $out;
	}

	/** The list, quietest first. */
	public static function list(): array {
		global $wpdb;
		$p   = self::t( 'parties' );
		$s   = self::t( 'services' );
		$l   = self::t( 'booking_legs' );
		$a   = self::t( 'airports' );
		$rows = $wpdb->get_results(
			"SELECT p.id, p.name, p.email, p.invited_at, COUNT(DISTINCT s.airport_id) airports, GROUP_CONCAT(DISTINCT a.iata ORDER BY a.iata) iatas,
				MAX(h.city) hcity, MAX(h.country) hcountry, MIN(a.city) acity, MIN(a.country) acountry
			FROM {$p} p JOIN {$s} s ON s.party_id = p.id AND s.status = 'live' LEFT JOIN {$a} a ON a.id = s.airport_id LEFT JOIN {$a} h ON h.id = p.home_airport_id
			WHERE p.type = 'provider' AND p.status = 'live' GROUP BY p.id", // phpcs:ignore
			ARRAY_A
		);
		$rides = array();
		foreach ( $wpdb->get_results( "SELECT party_id, COUNT(*) n FROM {$l} WHERE status IN ('new','accepted') AND pickup_at >= UTC_TIMESTAMP() GROUP BY party_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$rides[ (int) $r['party_id'] ] = (int) $r['n'];
		}
		$reminded = (array) get_option( self::REMINDED, array() );
		$sole     = self::sole_map();
		$limit    = time() - self::DAYS * DAY_IN_SECONDS;
		$out      = array();
		foreach ( $rows as $r ) {
			$id = (int) $r['id'];
			if ( self::own( $id ) || self::placeholder( (string) $r['email'] ) ) {
				continue;
			}
			$seen = ATC_Partner::last_seen( $id );
			if ( $seen && strtotime( $seen . ' UTC' ) >= $limit ) {
				continue;
			}
			$state = ATC_Partner::portal_state( $id );
			$out[] = array(
				'party_id'  => $id,
				'name'      => (string) $r['name'],
				'email'     => (string) $r['email'],
				'last_seen' => $seen ? substr( $seen, 0, 10 ) : '',
				'days'      => $seen ? (int) floor( ( time() - strtotime( $seen . ' UTC' ) ) / DAY_IN_SECONDS ) : null,
				'signed_up' => 'active' === $state['state'],
				'airports'  => (string) $r['iatas'],
				'city'      => trim( (string) ( $r['hcity'] ?: $r['acity'] ) ),
				'country'   => ( static fn( $c ) => 2 === strlen( $c ) ? ATC_Directory::country_name( $c ) : $c )( trim( (string) ( $r['hcountry'] ?: $r['acountry'] ) ) ),
				'rides'     => (int) ( $rides[ $id ] ?? 0 ),
				'reminded'  => (string) ( $reminded[ $id ] ?? '' ),
				'sole'      => implode( ',', $sole[ $id ] ?? array() ),
			);
		}
		usort( $out, static fn( $x, $y ) => $y['rides'] <=> $x['rides'] ?: ( '' !== $y['sole'] ) <=> ( '' !== $x['sole'] ) ?: ( ( $y['days'] ?? 9999 ) <=> ( $x['days'] ?? 9999 ) ) ?: strcasecmp( $x['name'], $y['name'] ) );
		return $out;
	}

	/** The reminder: subject and HTML body. */
	public static function mail( int $party_id ) {
		$row = null;
		foreach ( self::list() as $r ) {
			if ( $r['party_id'] === $party_id ) {
				$row = $r;
			}
		}
		if ( ! $row ) {
			return new WP_Error( 'atc_not_quiet', 'This provider is not on the quiet list (signed in recently, not live, or one of our own companies).', array( 'status' => 400 ) );
		}
		$p     = ATC_Catalog::party( $party_id );
		$name  = trim( (string) ( $p['contact_name'] ?? '' ) ) ?: (string) $row['name'];
		$where = $row['airports'] ? str_replace( ',', ', ', $row['airports'] ) : '';
		$body  = ATC_Mail::p( 'Hi ' . esc_html( $name ) . ',' );
		$body .= ATC_Mail::p( esc_html( $row['name'] ) . ' is live on Airport Transportation' . ( $where ? ' at ' . esc_html( $where ) : '' ) . ': travelers can book your prices on our site and through our affiliates.' );
		$body .= ATC_Mail::p(
			$row['signed_up']
				? 'We haven’t seen you in your portal ' . ( $row['days'] ? 'for ' . (int) $row['days'] . ' days' : 'for a while' ) . '. Please sign in and check that your prices, zones and vehicles are still right, so every booking you get is one you want.'
				: 'You haven’t set up your portal password yet. Please do it now: in the portal you check your prices, zones and vehicles, confirm bookings and see your payouts.'
		);
		if ( '' !== $row['sole'] ) {
			$body .= ATC_Mail::p( '<strong>Right now you are the only company we work with at ' . esc_html( str_replace( ',', ', ', $row['sole'] ) ) . '.</strong> Every traveler who books a private transfer there with us today is a ride for you, so we want your portal ready. (This is not an exclusive agreement: we never work with exclusivity, and other companies may join later.)' );
		}
		if ( $row['rides'] ) {
			$body .= ATC_Mail::p( '<strong>You have ' . (int) $row['rides'] . ' upcoming ride' . ( 1 === $row['rides'] ? '' : 's' ) . '.</strong> Please open each one and confirm it, so the traveler knows you have it.' );
		}
		$body .= ATC_Mail::provider_help_html();
		$body .= ATC_Mail::p( 'Noel<br>Airport Transportation' );
		return array(
			'to'      => (string) $row['email'],
			'subject' => $row['rides'] ? 'Please confirm your upcoming rides · Airport Transportation' : 'Please check your prices on Airport Transportation',
			'html'    => ATC_Mail::wrap( $row['rides'] ? 'Your upcoming rides' : 'Is everything still right?', $body, 'Open my portal', home_url( '/portal/' ) ),
		);
	}

	public static function preview( int $party_id ) {
		$m = self::mail( $party_id );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		return array( 'to' => $m['to'], 'subject' => $m['subject'], 'text' => trim( html_entity_decode( wp_strip_all_tags( str_replace( array( '</p>', '<br>' ), "\n", $m['html'] ) ) ) ) );
	}

	public static function send( int $party_id ) {
		$m = self::mail( $party_id );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		$ok = ATC_Mail::send( $m['to'], $m['subject'], $m['html'] );
		if ( $ok ) {
			$all              = (array) get_option( self::REMINDED, array() );
			$all[ $party_id ] = gmdate( 'Y-m-d' );
			update_option( self::REMINDED, $all, false );
			ATC_Install::log( 'party', $party_id, 'quiet_reminder', array() );
		}
		return array( 'sent' => $ok, 'to' => $m['to'] );
	}

	/** Mondays, once a day, when the setting is on. */
	public static function hourly(): void {
		if ( ! ATC_Settings::get( 'quiet_reminders' ) || '1' !== gmdate( 'N' ) || (int) gmdate( 'G' ) < 13 ) {
			return;
		}
		$today = gmdate( 'Y-m-d' );
		if ( get_option( 'atc_quiet_day' ) === $today ) {
			return;
		}
		update_option( 'atc_quiet_day', $today, false );
		$limit = gmdate( 'Y-m-d', time() - self::EVERY * DAY_IN_SECONDS );
		$sent  = 0;
		foreach ( self::list() as $r ) {
			if ( $sent >= 20 ) {
				break;
			}
			if ( '' === $r['sole'] || ( $r['reminded'] && $r['reminded'] > $limit ) ) {
				continue;
			}
			$res = self::send( $r['party_id'] );
			if ( ! is_wp_error( $res ) && $res['sent'] ) {
				++$sent;
			}
		}
	}
}
