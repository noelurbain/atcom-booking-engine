<?php
/**
 * Coverage: one row per airport, "people want it and can we sell it?".
 * For each airport: live providers, local companies found (and how many publish prices, were invited, joined),
 * estimated prices, the booking page, our own searches (people and searches with nothing to sell) and the
 * Google search volume we noted. Ranked by a mix of our searches and Google volume (Noel, 30 Nov).
 * Rules (Noel, 30 Nov): estimated prices can go on with 1 company price; when we research an airport we look
 * for at least 5 companies with prices, create their directory profiles and invite them to join.
 * Built in one pass and cached for 30 minutes ("Refresh" rebuilds it).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Coverage {

	const CACHE  = 'atc_coverage_v1';
	const VOLUME = 'atc_coverage_volume'; // IATA => monthly Google searches for "{label} airport transportation" (+ transfer, shuttle, taxi)
	const TARGET = 5;
	const PARKED = 'atc_coverage_parked'; // IATA => [reason, note, at, by, zones]: airports we leave aside for now (Noel, 30 Nov)

	/** Why an airport is parked. A low-demand airport comes back by itself when someone searches it on our site or a provider adds zones there; the others stay parked until brought back. */
	const PARK_REASONS = array(
		'low_demand' => 'Low demand',
		'covered'    => 'Covered by another airport',
		'private'    => 'Private aviation only',
	);

	/** Why a search found nothing (ATC_Search reasons), in words. */
	const REASONS = array(
		'coverage'       => 'Outside every zone drawn at this airport',
		'none'           => 'In a zone, but no provider prices that area for this trip',
		'notice'         => 'Pickup too soon for the providers\' minimum notice',
		'party'          => 'More passengers than any vehicle offered',
		'blocked'        => 'Providers blocked that date or time',
		'no_destination' => 'Destination not found on the map',
		'no_airport'     => 'The airport was not in our system yet (it is now)',
	);                     // companies with prices we look for at each airport

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	public static function report( bool $fresh = false ): array {
		if ( ! $fresh ) {
			$c = get_transient( self::CACHE );
			if ( is_array( $c ) ) {
				return $c;
			}
		}
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$vol   = (array) get_option( self::VOLUME, array() );

		// What Content already knows (booking page, providers, sellable, estimated), by airport id.
		$content            = array();
		$content_pages_only = array();
		foreach ( ATC_Content::overview() as $r ) {
			if ( $r['airport_id'] ) {
				$content[ (int) $r['airport_id'] ] = $r;
			} elseif ( ! empty( $r['page'] ) && 'publish' === $r['page']['status'] && ! get_post_meta( (int) $r['page']['id'], ATC_Noindex::REDIRECT, true ) ) {
				$content_pages_only[] = $r;
			}
		}
		// Our searches, last 30 days, people only.
		$search = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT airport_id, COUNT(DISTINCT visitor) people, COUNT(*) n, SUM(results = 0) none FROM ' . self::t( 'searches' ) . ' WHERE human = 1 AND created_at >= %s AND airport_id > 0 GROUP BY airport_id', $since ), ARRAY_A ) as $s ) { // phpcs:ignore
			$search[ (int) $s['airport_id'] ] = $s;
		}
		// Why searches found nothing, per airport: the cause and a few of the places people typed.
		$fails = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT airport_id, COALESCE(reason, \'none\') reason, COUNT(*) n, GROUP_CONCAT(DISTINCT dest SEPARATOR \'||\') dests, MAX(pax) pax, MIN(lead_days) lead FROM ' . self::t( 'searches' ) . ' WHERE human = 1 AND created_at >= %s AND airport_id > 0 AND results = 0 GROUP BY airport_id, reason ORDER BY n DESC', $since ), ARRAY_A ) as $f ) { // phpcs:ignore
			$d = array_values( array_filter( array_map( static fn( $x ) => trim( preg_replace( '/^g:[^~]*~/', '', $x ) ), explode( '||', (string) $f['dests'] ) ) ) );
			$fails[ (int) $f['airport_id'] ][] = array(
				'reason' => $f['reason'],
				'label'  => self::REASONS[ $f['reason'] ] ?? $f['reason'],
				'n'      => (int) $f['n'],
				'dests'  => array_slice( $d, 0, 4 ),
				'pax'    => (int) $f['pax'],
			);
		}
		// Bookings, last 30 days.
		$books = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT sv.airport_id a, COUNT(DISTINCT b.id) n FROM ' . self::t( 'bookings' ) . ' b JOIN ' . self::t( 'booking_legs' ) . ' l ON l.booking_id = b.id JOIN ' . self::t( 'services' ) . " sv ON sv.id = l.service_id WHERE b.status IN ('confirmed','completed') AND b.created_at >= %s AND b.number NOT LIKE 'DEMO%%' GROUP BY sv.airport_id", $since ), ARRAY_A ) as $b ) { // phpcs:ignore
			$books[ (int) $b['a'] ] = (int) $b['n'];
		}

		$rows = array();
		foreach ( $wpdb->get_results( 'SELECT id, iata, name, city, country FROM ' . self::t( 'airports' ) . " WHERE status <> 'closed' ORDER BY iata", ARRAY_A ) as $a ) { // phpcs:ignore
			$id  = (int) $a['id'];
			$c   = $content[ $id ] ?? array();
			$ids = ATC_Companies::ids_for( $id );
			if ( $ids ) {
				update_meta_cache( 'post', $ids );
			}
			$priced  = 0;
			$invited = 0;
			$joined  = 0;
			foreach ( $ids as $pid ) {
				$pr = get_post_meta( $pid, ATC_Companies::PRICES, true );
				if ( is_array( $pr ) && ! empty( $pr['rows'] ) ) {
					++$priced;
				}
				if ( get_post_meta( $pid, ATC_Directory::LINK, true ) ) {
					++$joined;
				} elseif ( get_post_meta( $pid, ATC_Directory::CLAIM_INVITED, true ) ) {
					++$invited;
				}
			}
			$s      = $search[ $id ] ?? array( 'people' => 0, 'n' => 0, 'none' => 0 );
			$iata   = strtoupper( (string) $a['iata'] );
			$v      = isset( $vol[ $iata ] ) ? (int) $vol[ $iata ] : null;
			$sell   = (int) ( $c['sellable'] ?? 0 );
			$est    = (int) ( $c['estimated'] ?? 0 );
			$page   = $c['page'] ?? null;
			$people = (int) $s['people'];
			$none   = (int) $s['none'];
			// Mix: our own searchers weigh most, then searches that found nothing, then Google volume.
			$score  = $people * 3 + $none * 2 + ( null === $v ? 0 : (int) round( sqrt( max( 0, $v ) ) ) );
			$state  = $sell ? 'sells' : ( $est ? 'estimated' : 'cant_sell' );
			$rows[] = array(
				'id'        => $id,
				'iata'      => $iata,
				'name'      => $a['name'],
				'city'      => $a['city'],
				'country'   => $a['country'],
				'state'     => $state,
				'providers' => (int) ( $c['providers'] ?? 0 ),
				'sellable'  => $sell,
				'estimated' => $est,
				'zones'     => (int) ( $c['zones'] ?? 0 ),
				'companies' => count( $ids ),
				'priced'    => $priced,
				'invited'   => $invited,
				'joined'    => $joined,
				'page'      => $page ? array( 'id' => $page['id'], 'url' => $page['url'], 'status' => $page['status'] ) : null,
				'people'    => $people,
				'searches'  => (int) $s['n'],
				'none'      => $none,
				'bookings'  => $books[ $id ] ?? 0,
				'fails'     => $fails[ $id ] ?? array(),
				'volume'    => $v,
				'score'     => $score,
				'next'      => self::next( $state, $priced, count( $ids ), $invited + $joined, (bool) $page, $page['status'] ?? '' ),
			);
		}
		// Parked airports: left aside on purpose, back in the list on the first search after parking or when zones are added.
		$parked = (array) get_option( self::PARKED, array() );
		$pchg   = false;
		foreach ( $rows as &$x ) {
			$p = $parked[ $x['iata'] ] ?? null;
			if ( ! $p ) {
				continue;
			}
			$since_park = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT visitor) FROM ' . self::t( 'searches' ) . ' WHERE human = 1 AND airport_id = %d AND created_at > %s', $x['id'], gmdate( 'Y-m-d H:i:s', (int) $p['at'] ) ) ); // phpcs:ignore
			$zones_now  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'zones' ) . ' WHERE airport_id = %d', $x['id'] ) ); // phpcs:ignore
			// Only "low demand" comes back by itself; "covered" and "private" stay parked until someone brings them back.
			if ( 'low_demand' === $p['reason'] && ( $since_park > 0 || $zones_now > (int) ( $p['zones'] ?? 0 ) || 'sells' === $x['state'] ) ) {
				unset( $parked[ $x['iata'] ] );
				$pchg          = true;
				$x['unparked'] = $since_park > 0 ? 'Back from Parked: ' . $since_park . ' searched it on our site' : 'Back from Parked: a provider added zones';
				ATC_Install::log( 'airport', (int) $x['id'], 'unparked', array( 'why' => $x['unparked'] ) );
				continue;
			}
			$x['state']  = 'parked';
			$x['parked'] = array(
				'reason' => $p['reason'],
				'label'  => self::PARK_REASONS[ $p['reason'] ] ?? $p['reason'],
				'note'   => (string) ( $p['note'] ?? '' ),
				'at'     => gmdate( 'Y-m-d', (int) $p['at'] ),
			);
			$x['next']   = '';
		}
		unset( $x );
		if ( $pchg ) {
			update_option( self::PARKED, $parked, false );
		}
		// Booking pages for airports the engine doesn't have yet: nobody can book there.
		foreach ( $content_pages_only as $r ) {
			// A hub: a city page that sends travelers to two or more airport pages ("Choose your London airport").
			preg_match_all( '#href="/([a-z0-9-]+-airport-transportation)/?"#', (string) get_post_field( 'post_content', (int) $r['page']['id'] ), $hm );
			$links  = array_values( array_unique( $hm[1] ?? array() ) );
			$is_hub = count( $links ) >= 2;
			$iata   = strtoupper( (string) $r['iata'] );
			$key    = $is_hub || '' === $iata ? 'HUB' . (int) $r['page']['id'] : $iata;
			$v      = isset( $vol[ $key ] ) ? (int) $vol[ $key ] : null;
			$rows[] = array(
				'key'       => $key,
				'id'        => 0,
				'iata'      => $iata,
				'name'      => (string) ( $r['page']['title'] ?? $iata ),
				'city'      => preg_replace( '/\s*Airport Transportation.*$/i', '', (string) ( $r['page']['title'] ?? '' ) ),
				'country'   => (string) $r['country'],
				'state'     => $is_hub ? 'hub' : 'no_airport',
				'links'     => $links,
				'providers' => 0,
				'sellable'  => 0,
				'estimated' => 0,
				'zones'     => 0,
				'companies' => 0,
				'priced'    => 0,
				'invited'   => 0,
				'joined'    => 0,
				'page'      => array( 'id' => $r['page']['id'], 'url' => $r['page']['url'], 'status' => $r['page']['status'] ),
				'people'    => 0,
				'searches'  => 0,
				'none'      => 0,
				'bookings'  => 0,
				'volume'    => $v,
				'score'     => null === $v ? 0 : (int) round( sqrt( max( 0, $v ) ) ),
				'next'      => $is_hub ? '' : 'Add the airport, then find ' . self::TARGET . ' companies with prices',
			);
		}
		// Hubs: how many of their airports can be booked, and their searchers and searches added up.
		$by_slug = array();
		foreach ( $rows as $i => $x ) {
			if ( ! empty( $x['page']['url'] ) ) {
				$by_slug[ trim( (string) wp_parse_url( $x['page']['url'], PHP_URL_PATH ), '/' ) ] = $i;
			}
		}
		foreach ( $rows as &$x ) {
			if ( 'hub' !== $x['state'] ) {
				continue;
			}
			$air = array();
			foreach ( $x['links'] as $slug ) {
				if ( isset( $by_slug[ $slug ] ) ) {
					$y     = $rows[ $by_slug[ $slug ] ];
					$air[] = array( 'iata' => $y['iata'], 'id' => $y['id'], 'state' => $y['state'] );
					$x['people'] += $y['people'];
					$x['none']   += $y['none'];
				}
			}
			$sell          = count( array_filter( $air, static fn( $a ) => in_array( $a['state'], array( 'sells', 'estimated' ), true ) ) );
			$x['airports'] = $air;
			$x['sellable'] = $sell;
			$x['next']     = $sell < count( $air ) ? 'Make its airports bookable (' . $sell . ' of ' . count( $air ) . ' can be booked)' : '';
			$x['score']   += $x['people'] * 3 + $x['none'] * 2;
		}
		unset( $x );
		$done_row = static fn( $r ) => 'sells' === $r['state'] || 'parked' === $r['state'] || ( 'hub' === $r['state'] && '' === $r['next'] );
		usort( $rows, static fn( $x, $y ) => $done_row( $x ) <=> $done_row( $y ) ?: $y['score'] <=> $x['score'] ?: strcmp( $x['iata'], $y['iata'] ) );

		// Airports people searched that we don't have at all.
		self::relink_searches();
		$missing = $wpdb->get_results( $wpdb->prepare( 'SELECT airport_text name, COUNT(DISTINCT visitor) people, COUNT(*) n FROM ' . self::t( 'searches' ) . " WHERE human = 1 AND created_at >= %s AND airport_id = 0 AND airport_text <> '' GROUP BY airport_text ORDER BY people DESC, n DESC LIMIT 40", $since ), ARRAY_A ); // phpcs:ignore
		foreach ( $missing as &$m ) {
			$m['place']  = preg_match( '/^g:([^~]+)~/', (string) $m['name'], $pm ) ? $pm[1] : '';
			$m['name']   = preg_replace( '/^g:[^~]*~/', '', (string) $m['name'] );
			$m['people'] = (int) $m['people'];
			$m['n']      = (int) $m['n'];
		}
		unset( $m );

		$count = static fn( $st ) => count( array_filter( $rows, static fn( $r ) => $r['state'] === $st ) );
		$out   = array(
			'built'   => current_time( 'mysql', true ),
			'target'  => self::TARGET,
			'totals'  => array(
				'airports'  => count( $rows ),
				'sells'     => $count( 'sells' ),
				'estimated' => $count( 'estimated' ),
				'cant_sell' => $count( 'cant_sell' ),
				'no_airport' => $count( 'no_airport' ),
				'hubs'       => $count( 'hub' ),
				'parked'     => $count( 'parked' ),
				'no_page'   => count( array_filter( $rows, static fn( $r ) => 'parked' !== $r['state'] && ( ! $r['page'] || 'publish' !== $r['page']['status'] ) ) ),
				'wanted'    => count( array_filter( $rows, static fn( $r ) => 'sells' !== $r['state'] && $r['people'] > 0 ) ),
			),
			'rows'    => $rows,
			'missing' => $missing,
		);
		set_transient( self::CACHE, $out, 30 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** Park an airport (leave it aside for now) or, with an empty reason, bring it back. */
	public static function park( string $iata, string $reason, string $note = '' ) {
		global $wpdb;
		$iata = strtoupper( trim( $iata ) );
		$id   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'airports' ) . ' WHERE iata = %s', $iata ) ); // phpcs:ignore
		if ( ! $id ) {
			return new WP_Error( 'atc_park', 'No airport with the code ' . $iata . '.', array( 'status' => 404 ) );
		}
		$parked = (array) get_option( self::PARKED, array() );
		if ( '' === $reason ) {
			unset( $parked[ $iata ] );
			ATC_Install::log( 'airport', $id, 'unparked', array( 'by' => get_current_user_id() ) );
		} else {
			if ( ! isset( self::PARK_REASONS[ $reason ] ) ) {
				return new WP_Error( 'atc_park', 'Pick a reason.', array( 'status' => 400 ) );
			}
			$zones = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'zones' ) . ' WHERE airport_id = %d', $id ) ); // phpcs:ignore
			$parked[ $iata ] = array( 'reason' => $reason, 'note' => sanitize_text_field( $note ), 'at' => time(), 'by' => get_current_user_id(), 'zones' => $zones );
			ATC_Install::log( 'airport', $id, 'parked', array( 'reason' => $reason, 'note' => $note ) );
		}
		update_option( self::PARKED, $parked, false );
		delete_transient( self::CACHE );
		return array( 'iata' => $iata, 'parked' => isset( $parked[ $iata ] ) );
	}

	/** The one next step for an airport. */
	private static function next( string $state, int $priced, int $companies, int $contacted, bool $page, string $page_status ): string {
		if ( 'cant_sell' === $state ) {
			if ( $priced >= 1 ) {
				return 'Set estimated prices from the ' . $priced . ' compan' . ( 1 === $priced ? 'y' : 'ies' ) . ' with prices';
			}
			return $companies ? 'Find their prices (' . $companies . ' found, none with prices yet)' : 'Find ' . self::TARGET . ' companies with prices';
		}
		if ( ! $page ) {
			return 'Build the booking page';
		}
		if ( 'publish' !== $page_status ) {
			return 'Publish the booking page';
		}
		if ( 'estimated' === $state ) {
			if ( $priced < self::TARGET ) {
				return 'Find ' . ( self::TARGET - $priced ) . ' more compan' . ( 1 === self::TARGET - $priced ? 'y' : 'ies' ) . ' with prices';
			}
			if ( $contacted < $companies ) {
				return 'Invite the companies to join';
			}
			return 'Wait for a company to join';
		}
		return '';
	}

	/**
	 * Set up the airports that have a booking page but are missing from the engine: find each one with Google
	 * (its IATA code and the page's name), add it (or link the one we have nearby) and give it the page's IATA code.
	 * Runs in batches; returns what it did per airport so a person can check the names.
	 */
	public static function add_missing_airports( int $limit = 30 ): array {
		global $wpdb;
		$t    = self::t( 'airports' );
		$done = array();
		$n    = 0;
		foreach ( ATC_Content::overview() as $r ) {
			if ( $r['airport_id'] || empty( $r['page'] ) || 'publish' !== $r['page']['status'] || get_post_meta( (int) $r['page']['id'], ATC_Noindex::REDIRECT, true ) ) {
				continue;
			}
			$iata = strtoupper( (string) $r['iata'] );
			if ( ! preg_match( '/^[A-Z]{3}$/', $iata ) ) {
				$done[] = array( 'iata' => $iata, 'page' => $r['page']['title'], 'result' => 'skipped', 'why' => 'The page has no airport code' );
				continue;
			}
			if ( $n >= $limit ) {
				break;
			}
			++$n;
			if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE iata = %s", $iata ) ) ) { // phpcs:ignore
				$done[] = array( 'iata' => $iata, 'page' => $r['page']['title'], 'result' => 'skipped', 'why' => 'Code already used' );
				continue;
			}
			$label        = trim( preg_replace( '/\s*Airport Transportation.*$/i', '', (string) $r['page']['title'] ) );
			[ $found, $e ] = ATC_Geo::search_airports( $iata . ' ' . $label . ' airport' );
			if ( ! $found ) {
				[ $found, $e ] = ATC_Geo::search_airports( $iata . ' airport' );
			}
			if ( ! $found ) {
				$done[] = array( 'iata' => $iata, 'page' => $r['page']['title'], 'result' => 'failed', 'why' => $e ?: 'Google found no airport' );
				continue;
			}
			$a = ATC_Catalog::airport_from_google( (string) $found[0]['google_place_id'] );
			if ( is_wp_error( $a ) ) {
				$done[] = array( 'iata' => $iata, 'page' => $r['page']['title'], 'result' => 'failed', 'why' => $a->get_error_message() );
				continue;
			}
			if ( ! empty( $a['iata'] ) && strtoupper( $a['iata'] ) !== $iata ) {
				$done[] = array( 'iata' => $iata, 'page' => $r['page']['title'], 'result' => 'check', 'why' => 'Google matched ' . $a['name'] . ', which we already have as ' . $a['iata'] );
				continue;
			}
			$wpdb->update( $t, array( 'iata' => $iata ), array( 'id' => (int) $a['id'] ) );
			ATC_Install::log( 'airport', (int) $a['id'], 'set_up_from_booking_page', array( 'iata' => $iata, 'page' => (int) $r['page']['id'] ) );
			$done[] = array( 'iata' => $iata, 'page' => $r['page']['title'], 'result' => $a['is_new'] ? 'added' : 'linked', 'id' => (int) $a['id'], 'name' => $a['name'], 'city' => $a['city'], 'country' => $a['country'] );
		}
		delete_transient( self::CACHE );
		$left = 0;
		foreach ( ATC_Content::overview() as $r ) {
			if ( ! $r['airport_id'] && ! empty( $r['page'] ) && 'publish' === $r['page']['status'] && preg_match( '/^[A-Z]{3}$/', strtoupper( (string) $r['iata'] ) ) ) {
				++$left;
			}
		}
		return array( 'done' => $done, 'left' => $left );
	}

	/**
	 * Searches typed before an airport existed in the engine ("g:{google place id}~{name}") are linked to it once
	 * we have it (same Google place, or same name), so they count for that airport.
	 */
	public static function relink_searches(): int {
		global $wpdb;
		$st    = self::t( 'searches' );
		$at    = self::t( 'airports' );
		$texts = $wpdb->get_col( "SELECT DISTINCT airport_text FROM {$st} WHERE airport_id = 0 AND airport_text <> '' LIMIT 500" ); // phpcs:ignore
		$n     = 0;
		foreach ( $texts as $txt ) {
			$place = preg_match( '/^g:([^~]+)~/', (string) $txt, $m ) ? $m[1] : '';
			$name  = trim( preg_replace( '/^g:[^~]*~/', '', (string) $txt ) );
			$id    = $place ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$at} WHERE google_place_id = %s LIMIT 1", $place ) ) : 0; // phpcs:ignore
			if ( ! $id && '' !== $name ) {
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$at} WHERE name = %s OR iata = %s LIMIT 1", $name, strtoupper( $name ) ) ); // phpcs:ignore
			}
			if ( $id ) {
				$n += (int) $wpdb->query( $wpdb->prepare( "UPDATE {$st} SET airport_id = %d WHERE airport_id = 0 AND airport_text = %s", $id, $txt ) ); // phpcs:ignore
			}
		}
		return $n;
	}

	/** Add an airport people searched for, from its Google place (its IATA code is set in Airports). */
	public static function add_from_place( string $place_id ) {
		$a = ATC_Catalog::airport_from_google( $place_id );
		if ( is_wp_error( $a ) ) {
			return $a;
		}
		self::relink_searches();
		delete_transient( self::CACHE );
		return array( 'id' => (int) $a['id'], 'name' => $a['name'], 'is_new' => ! empty( $a['is_new'] ) );
	}

	/** Note Google volume for airports: array( IATA => number ), or null to clear one. */
	public static function save_volume( array $in ) {
		$vol = (array) get_option( self::VOLUME, array() );
		foreach ( $in as $iata => $n ) {
			$iata = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $iata ) );
			if ( ! preg_match( '/^([A-Z]{3}|HUB\d+)$/', $iata ) ) {
				continue;
			}
			if ( null === $n || '' === $n ) {
				unset( $vol[ $iata ] );
			} else {
				$vol[ $iata ] = max( 0, (int) $n );
			}
		}
		update_option( self::VOLUME, $vol, false );
		delete_transient( self::CACHE );
		return array( 'saved' => count( $in ) );
	}
}
