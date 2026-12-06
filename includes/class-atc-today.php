<?php
/**
 * Control → Needs you today: the short list of what our team must look at, so nobody has to find it in
 * the inbox. Rides soon that the provider hasn't confirmed or that have no provider; paid rides whose
 * provider we may not reach (never signed in, no payout details, email bouncing); documents to review,
 * expiring or missing; tickets waiting for us; the payout run when it is due; travelers who started a
 * booking and didn't pay; new provider sign-ups. Reads only, except the "email bounces" mark.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Today {

	const BOUNCED = 'atc_email_bounced'; // party_id => array( email, date ): a mark our team sets when mail to that address comes back

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function local( ?string $utc, string $tz, string $fmt = 'D j M, H:i' ): string {
		if ( ! $utc ) {
			return '';
		}
		try {
			$d = new DateTime( $utc, new DateTimeZone( 'UTC' ) );
			$d->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) );
			return $d->format( $fmt );
		} catch ( Exception $e ) {
			return $utc . ' UTC';
		}
	}

	const BOUNCED_EMAILS = 'atc_bounced_emails'; // email => array( date, why ): every address mail came back from

	/** Is mail to this address known to bounce? */
	public static function is_bounced( string $email ): bool {
		$email = strtolower( trim( $email ) );
		return '' !== $email && isset( ( (array) get_option( self::BOUNCED_EMAILS, array() ) )[ $email ] );
	}

	/**
	 * Bounces seen in the hello@ inbox, in one call (AT Mails, every inbox pass): each address is remembered,
	 * providers using it (company or bookings email) get the bounced mark and show in "Needs you today",
	 * affiliates not yet invited are taken off the list, and invitations never go to it again.
	 * $rows: [{email, why?}] (why: "address not found", "domain gone", "mailbox full"...).
	 */
	public static function record_bounces( array $rows ): array {
		global $wpdb;
		$all = (array) get_option( self::BOUNCED_EMAILS, array() );
		$out = array( 'saved' => 0, 'providers' => array(), 'affiliates' => array() );
		foreach ( $rows as $row ) {
			$email = strtolower( trim( (string) ( is_array( $row ) ? ( $row['email'] ?? '' ) : $row ) ) );
			if ( ! is_email( $email ) ) {
				continue;
			}
			$why            = mb_substr( sanitize_text_field( (string) ( is_array( $row ) ? ( $row['why'] ?? '' ) : '' ) ), 0, 120 );
			$all[ $email ]  = array( 'date' => gmdate( 'Y-m-d' ), 'why' => $why );
			++$out['saved'];
			$parties = $wpdb->get_results( $wpdb->prepare( 'SELECT id, type, status, name, invited_at FROM ' . ATC_Schema::table( 'parties' ) . ' WHERE LOWER(email) = %s OR LOWER(booking_email) = %s', $email, $email ), ARRAY_A );
			foreach ( (array) $parties as $p ) {
				if ( 'provider' === $p['type'] ) {
					self::mark_bounced( (int) $p['id'], true );
					$out['providers'][] = $p['name'];
				} elseif ( 'affiliate' === $p['type'] && 'pending' === $p['status'] && empty( $p['invited_at'] ) ) {
					$wpdb->update( ATC_Schema::table( 'parties' ), array( 'status' => 'declined' ), array( 'id' => (int) $p['id'] ) );
					ATC_Install::log( 'party', (int) $p['id'], 'affiliate_dead_email', array( 'email' => $email, 'why' => 'bounced: ' . $why ) );
					$out['affiliates'][] = $p['name'];
				}
			}
		}
		update_option( self::BOUNCED_EMAILS, $all, false );
		return $out;
	}

	/** Providers marked as bouncing whose address hasn't changed since. */
	public static function bounced(): array {
		$all = (array) get_option( self::BOUNCED, array() );
		$out = array();
		foreach ( $all as $pid => $m ) {
			$p = ATC_Catalog::party( (int) $pid );
			if ( $p && strtolower( (string) $p['email'] ) === strtolower( (string) ( $m['email'] ?? '' ) ) ) {
				$out[ (int) $pid ] = (string) ( $m['date'] ?? '' );
			}
		}
		return $out;
	}

	public static function mark_bounced( int $party_id, bool $on ) {
		$p = ATC_Catalog::party( $party_id );
		if ( ! $p ) {
			return new WP_Error( 'atc_not_found', 'Provider not found.', array( 'status' => 404 ) );
		}
		$all = (array) get_option( self::BOUNCED, array() );
		if ( $on ) {
			$all[ $party_id ] = array( 'email' => (string) $p['email'], 'date' => gmdate( 'Y-m-d' ) );
		} else {
			unset( $all[ $party_id ] );
		}
		update_option( self::BOUNCED, $all, false );
		return array( 'ok' => true, 'bounced' => $on );
	}

	/**
	 * Our team confirmed a ride with the provider outside the portal (phone, WhatsApp, email): the ride counts as
	 * confirmed and leaves "may not reach". The note is required and saved on the booking.
	 */
	public static function confirm_reach( string $number, int $leg_id, string $note ) {
		global $wpdb;
		$note = trim( sanitize_textarea_field( $note ) );
		if ( '' === $note ) {
			return new WP_Error( 'atc_note', 'Write how you confirmed it (who, how, when).', array( 'status' => 400 ) );
		}
		$l = $wpdb->get_row( $wpdb->prepare( 'SELECT l.*, p.name provider FROM ' . self::t( 'booking_legs' ) . ' l JOIN ' . self::t( 'bookings' ) . ' b ON b.id = l.booking_id LEFT JOIN ' . self::t( 'parties' ) . ' p ON p.id = l.party_id WHERE l.id = %d AND b.number = %s', $leg_id, strtoupper( $number ) ), ARRAY_A ); // phpcs:ignore
		if ( ! $l ) {
			return new WP_Error( 'atc_not_found', 'Ride not found.', array( 'status' => 404 ) );
		}
		$set = array( 'acknowledged_at' => $l['acknowledged_at'] ?: gmdate( 'Y-m-d H:i:s' ) );
		if ( 'new' === $l['status'] ) {
			$set['status'] = 'accepted';
		}
		$wpdb->update( self::t( 'booking_legs' ), $set, array( 'id' => $leg_id ) );
		ATC_Install::log( 'leg', $leg_id, 'acknowledged', array( 'by' => get_current_user_id(), 'for_provider' => (int) $l['party_id'], 'how' => 'team: ' . mb_substr( $note, 0, 50 ) ) );
		ATC_Bookings::add_note( $number, 'Confirmed with ' . ( $l['provider'] ?: 'the provider' ) . ': ' . $note );
		return array( 'ok' => true );
	}

	public static function data(): array {
		global $wpdb;
		$b   = self::t( 'bookings' );
		$l   = self::t( 'booking_legs' );
		$p   = self::t( 'parties' );
		$s   = self::t( 'services' );
		$z   = self::t( 'zones' );
		$a   = self::t( 'airports' );
		$v   = self::t( 'vehicle_types' );
		$now = time();
		$nowsql = gmdate( 'Y-m-d H:i:s', $now );
		$bounced = self::bounced();

		$legs_sql = "SELECT l.id, l.direction, l.status, l.pickup_at, l.party_id, l.from_place, l.to_place, l.acknowledged_at,
				b.number, b.first_name, b.last_name, b.snapshot, b.adults + b.children pax,
				p.name provider, p.status pstatus, p.email pemail, p.phone pphone,
				a.iata, a.timezone, v.name vehicle
			FROM {$l} l JOIN {$b} b ON b.id = l.booking_id
			LEFT JOIN {$p} p ON p.id = l.party_id
			LEFT JOIN {$s} s ON s.id = l.service_id LEFT JOIN {$v} v ON v.id = s.vehicle_type_id
			LEFT JOIN {$z} z ON z.id = l.zone_id
			LEFT JOIN {$a} a ON a.id = COALESCE(s.airport_id, z.airport_id)
			WHERE b.status IN ('confirmed','completed') AND l.status IN ('new','accepted') AND l.pickup_at BETWEEN %s AND %s
			ORDER BY l.pickup_at";
		$soon = $wpdb->get_results( $wpdb->prepare( $legs_sql, $nowsql, gmdate( 'Y-m-d H:i:s', $now + 14 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore

		$ride = static function ( array $r ): array {
			$snap = json_decode( (string) $r['snapshot'], true ) ?: array();
			$tz   = (string) ( $r['timezone'] ?: ( $snap['timezone'] ?? 'UTC' ) );
			$left = (int) round( ( strtotime( $r['pickup_at'] . ' UTC' ) - time() ) / HOUR_IN_SECONDS );
			return array(
				'number'   => $r['number'],
				'when'     => self::local( $r['pickup_at'], $tz ),
				'in_hours' => $left,
				'airport'  => (string) ( $r['iata'] ?: ( $snap['iata'] ?? '' ) ),
				'place'    => 'arrival' === $r['direction'] ? (string) $r['to_place'] : (string) $r['from_place'],
				'traveler' => trim( $r['first_name'] . ' ' . $r['last_name'] ),
				'pax'      => (int) $r['pax'],
				'vehicle'  => (string) $r['vehicle'],
				'provider' => (string) $r['provider'],
				'party_id' => (int) $r['party_id'],
				'legacy'   => ! empty( $snap['legacy'] ),
				'leg'      => (int) $r['id'],
			);
		};

		// 1. Next 48 hours: no provider, or the provider hasn't confirmed.
		$unconfirmed = array();
		// 2. Next 14 days: a provider we may not reach.
		$reach = array();
		$state_cache = array();
		foreach ( $soon as $r ) {
			$pid  = (int) $r['party_id'];
			$in48 = strtotime( $r['pickup_at'] . ' UTC' ) <= $now + 2 * DAY_IN_SECONDS;
			if ( $in48 && ( ! $pid || 'new' === $r['status'] ) ) {
				$x           = $ride( $r );
				$x['why']    = ATC_Estimates::is( $pid ) ? 'Estimated price: no provider yet' : ( $pid ? 'Not confirmed by the provider' : 'No provider' );
				$unconfirmed[] = $x;
			}
			if ( ! $pid || ATC_Estimates::is( $pid ) ) {
				continue; // estimated-price rides have their own list
			}
			if ( ! empty( $r['acknowledged_at'] ) ) {
				continue; // the provider confirmed this ride (or our team confirmed it with them): we reached them
			}
			if ( ! isset( $state_cache[ $pid ] ) ) {
				$why = array();
				if ( 'live' !== $r['pstatus'] ) {
					$why[] = 'Provider ' . $r['pstatus'];
				}
				if ( 'active' !== ATC_Partner::portal_state( $pid )['state'] ) {
					$why[] = 'Never signed in to the portal';
				}
				if ( ! ATC_Partner::payout_summary( $pid )['set'] ) {
					$why[] = 'No payout details';
				}
				if ( isset( $bounced[ $pid ] ) ) {
					$why[] = 'Email bounces (' . $r['pemail'] . ')';
				}
				if ( '' === trim( (string) $r['pphone'] ) ) {
					$why[] = 'No phone';
				}
				$state_cache[ $pid ] = $why;
			}
			if ( $state_cache[ $pid ] ) {
				$x        = $ride( $r );
				$x['why'] = implode( ' · ', $state_cache[ $pid ] );
				$reach[]  = $x;
			}
		}

		// 3. Documents.
		$d       = self::t( 'documents' );
		$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$d} WHERE status = 'pending'" ); // phpcs:ignore
		$expiring = $wpdb->get_results( $wpdb->prepare( "SELECT d.id, d.type, d.expires_on, p.id party_id, p.name FROM {$d} d JOIN {$p} p ON p.id = d.party_id AND p.status = 'live' WHERE d.status = 'approved' AND d.expires_on IS NOT NULL AND d.expires_on <= %s ORDER BY d.expires_on LIMIT 20", gmdate( 'Y-m-d', $now + 30 * DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		$required = array_keys( array_filter( ATC_Partner::doc_types(), static fn( $t ) => $t[2] ) );
		$types    = ATC_Partner::doc_types();
		$missing  = array();
		$rides_by = array();
		foreach ( $soon as $r ) {
			$rides_by[ (int) $r['party_id'] ] = ( $rides_by[ (int) $r['party_id'] ] ?? 0 ) + 1;
		}
		$live = $wpdb->get_results( "SELECT p.id, p.name, GROUP_CONCAT(CASE WHEN d.status = 'approved' THEN d.type END) ok FROM {$p} p LEFT JOIN {$d} d ON d.party_id = p.id WHERE p.type = 'provider' AND p.status = 'live' GROUP BY p.id", ARRAY_A ); // phpcs:ignore
		foreach ( $live as $r ) {
			$ok   = array_filter( explode( ',', (string) $r['ok'] ) );
			$lack = array_diff( $required, $ok );
			if ( $lack ) {
				$missing[] = array( 'party_id' => (int) $r['id'], 'name' => $r['name'], 'missing' => array_values( array_map( static fn( $k ) => $types[ $k ][0], $lack ) ), 'rides' => (int) ( $rides_by[ (int) $r['id'] ] ?? 0 ) );
			}
		}
		usort( $missing, static fn( $x, $y ) => $y['rides'] <=> $x['rides'] ?: strcasecmp( $x['name'], $y['name'] ) );

		// 4. Tickets waiting for us.
		$tk      = self::t( 'tickets' );
		$tickets = $wpdb->get_results( $wpdb->prepare( "SELECT id, subject, status, urgent, due_at, created_at FROM {$tk} WHERE status IN ('open','waiting_us') ORDER BY urgent DESC, (due_at IS NOT NULL AND due_at < %s) DESC, created_at LIMIT 15", $nowsql ), ARRAY_A ); // phpcs:ignore
		foreach ( $tickets as &$t ) {
			$t['id']      = (int) $t['id'];
			$t['urgent']  = (bool) $t['urgent'];
			$t['overdue'] = $t['due_at'] && $t['due_at'] < $nowsql;
			$t['opened']  = self::local( $t['created_at'], 'Europe/Paris', 'D j M' );
			unset( $t['due_at'], $t['created_at'] );
		}
		unset( $t );

		// 5. The payout run, from 3 days before payout day until it is paid.
		$payout = null;
		$day    = (int) ATC_Settings::get( 'payout_day' );
		if ( $day && (int) gmdate( 'j' ) >= max( 1, $day - 3 ) ) {
			$period = gmdate( 'Y-m', strtotime( 'first day of last month' ) );
			$run    = ATC_Payouts::run( $period );
			$rows   = (array) ( $run['rows'] ?? array() );
			$todo   = array_filter( $rows, static fn( $x ) => in_array( $x['status'], array( 'Ready', 'Approved, to pay', 'No payout details' ), true ) );
			if ( $todo ) {
				$payout = array(
					'period'     => $period,
					'label'      => (string) ( $run['label'] ?? $period ),
					'pay_date'   => (string) ( $run['pay_date'] ?? '' ),
					'providers'  => count( $todo ),
					'amount'     => (int) array_sum( array_column( $todo, 'to_pay' ) ),
					'no_details' => count( array_filter( $todo, static fn( $x ) => 'No payout details' === $x['status'] ) ),
				);
			}
		}

		// 6. Travelers who gave their details in the last 48 hours and didn't pay.
		$unpaid = $wpdb->get_results( $wpdb->prepare( "SELECT number, first_name, last_name, email, phone, total_cents, created_at, snapshot FROM {$b} WHERE status = 'held' AND created_at >= %s AND snapshot NOT LIKE %s ORDER BY created_at DESC LIMIT 15", gmdate( 'Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS ), '%"legacy":true%' ), ARRAY_A ); // phpcs:ignore
		foreach ( $unpaid as &$u ) {
			$bk        = ATC_Checkout::find( (string) $u['number'] );
			$u['twin'] = $bk ? ATC_Checkout::twin( $bk ) : array();
		}
		unset( $u );
		$unpaid = array_map(
			static function ( $r ) {
				$snap = json_decode( (string) $r['snapshot'], true ) ?: array();
				return array(
					'number'   => $r['number'],
					'traveler' => trim( $r['first_name'] . ' ' . $r['last_name'] ),
					'email'    => (string) $r['email'],
					'phone'    => (string) $r['phone'],
					'total'    => (int) $r['total_cents'],
					'route'    => trim( ( $snap['iata'] ?? '' ) . ' → ' . ( $snap['to'] ?? '' ) ),
					'when'     => ! empty( $snap['search']['date'] ) ? $snap['search']['date'] . ( ! empty( $snap['search']['time'] ) ? ' ' . $snap['search']['time'] : '' ) : '',
					'started'  => self::local( $r['created_at'], 'Europe/Paris', 'D j M, H:i' ),
					'twin'     => $r['twin'],
					'reminded' => ! empty( $snap['reminded'] ) && 0 !== strpos( (string) $snap['reminded'], 'skipped' ),
				);
			},
			$unpaid
		);

		// 7. New sign-ups waiting for us.
		$legacy_t = self::t( 'legacy' );
		$signups  = $wpdb->get_results( "SELECT p.id, p.name, p.country, p.created_at FROM {$p} p WHERE p.type = 'provider' AND p.status = 'pending' AND p.created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 14 DAY) AND NOT EXISTS (SELECT 1 FROM {$legacy_t} g WHERE g.object_type = 'party' AND g.new_id = p.id) ORDER BY p.created_at DESC LIMIT 10", ARRAY_A ); // phpcs:ignore

		$estimates = ATC_Estimates::waiting();
		$count = count( $unconfirmed ) + count( $reach ) + ( $pending ? 1 : 0 ) + count( $expiring ) + count( $tickets ) + ( $payout ? 1 : 0 ) + count( $estimates );

		return array(
			'now'         => self::local( $nowsql, 'Europe/Paris', 'l j F, H:i' ) . ' (Paris)',
			'count'       => $count,
			'unconfirmed' => $unconfirmed,
			'estimates'   => $estimates,
			'reach'       => $reach,
			'documents'   => array( 'pending' => $pending, 'expiring' => $expiring, 'missing' => array_slice( $missing, 0, 25 ), 'missing_total' => count( $missing ) ),
			'tickets'     => $tickets,
			'payout'      => $payout,
			'unpaid'      => $unpaid,
			'signups'     => $signups,
			'bounced'     => array_map( static fn( $pid, $date ) => array( 'party_id' => $pid, 'name' => ATC_Catalog::party( $pid )['name'] ?? '', 'since' => $date ), array_keys( $bounced ), array_values( $bounced ) ),
		);
	}
}
