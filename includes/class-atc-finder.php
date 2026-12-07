<?php
/**
 * Finds local transport companies for an airport where we have nobody, so a quote request is never left
 * with "nobody to ask" (Monterrey, 6 Dec 2026).
 *
 * Google Places (server key) → companies near the airport with a website → their email from the website
 * (home, contact page) → directory profiles (ATC_Companies::setup, no prices) → the quote asks them for a price.
 * Booking platforms that sell like us are skipped (Noel, 30 Nov). Runs in the background a few seconds after
 * the quote is saved; our team can run it again from Control (POST /control/quotes/{id}/find).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Finder {

	const HOOK = 'atc_quote_find';

	/** Platforms that sell like us, or aren't local companies: never profiled or invited. */
	const SKIP = array( 'suntransfers', 'welcomepickups', 'kiwitaxi', 'getyourguide', 'viator', 'booking.com', 'uber.', 'lyft.', 'didi', 'cabify', 'hoppa', 'holidaytaxis', 'gotransfer', 'airportshuttles', 'goairportshuttle', 'shuttledirect', 'blacklane', 'mozio', 'tripadvisor', 'expedia', 'rentalcars', 'hertz', 'avis', 'europcar', 'sixt', 'enterprise', 'budget', 'facebook.com', 'instagram.com', 'etransfers', 'transfers.dv', 'sacbetransfers' );

	/** Google Maps types and name words of businesses that aren't transport companies for travelers. */
	const NOT_TYPES = array( 'airport', 'car_rental', 'parking', 'moving_company', 'storage', 'car_dealer', 'car_repair', 'gas_station', 'lodging', 'hotel', 'resort_hotel', 'airstrip', 'bus_station', 'transit_station', 'train_station', 'subway_station', 'department_store', 'shopping_mall', 'cafe', 'restaurant', 'store' );
	const NOT_NAMES = '/\\b(rent|rental|rentals|renta|car hire|alquiler|aluguel|locadora|parking|parq|estacionamiento|estacionamento|aviation|aviación|aviação|fbo|flights?|airlines?|moving|mudanzas?|mudanças|storage|courier|cargo|freight|fletes|acarreos|vuelos?|terminal|autobus(es)?|omnibus|bus station|tren|toll(booth)?|capufe|caseta|heli\\w*|ambulance|care)\\b/iu';

	private static function km( float $a, float $b, float $c, float $d ): float {
		$r = M_PI / 180;
		$x = sin( ( $c - $a ) * $r / 2 ) ** 2 + cos( $a * $r ) * cos( $c * $r ) * sin( ( $d - $b ) * $r / 2 ) ** 2;
		return 12742 * asin( min( 1, sqrt( $x ) ) );
	}

	/** Free mailboxes a small company may use as its business email. */
	const FREE_MAIL = array( 'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'yahoo.com.mx', 'live.com', 'live.com.mx', 'icloud.com', 'hotmail.es', 'outlook.es', 'prodigy.net.mx', 'aol.com', 'msn.com', 'yandex.ru', 'mail.ru', 'gmx.de', 'web.de', 'orange.fr', 'free.fr', 'libero.it', 'qq.com', '163.com' );

	/** Link pages and social profiles: not the company's own site, never read for an email. */
	const LINK_HUBS = array( 'linktr.ee', 'wa.me', 'whatsapp.com', 'facebook.com', 'instagram.com', 'tiktok.com', 'linkin.bio', 'beacons.ai', 'bio.link', 'msha.ke', 'taplink' );

	const BATCH   = 'atc_find_batch';      // airports queued for "find 5 companies" (coverage), worked one at a time
	const BATCH_Q = 'atc_find_batch_queue';
	const INVITES = 'atc_invite_at_9';      // airport id => queued at: claim invites go out at 9:00 airport time
	const LOG     = 'atc_find_batch_log';

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( self::BATCH, array( __CLASS__, 'batch_step' ) );
		add_action( 'atc_hourly', array( __CLASS__, 'invites_at_9' ) );
	}

	/* ---------- Coverage: 5 companies per airport (Noel, 7 Dec 2026) ---------- */

	/** Queue airports (ids or IATA codes): each gets up to $want local companies with a directory profile. */
	public static function queue( array $airports, int $want = 5, bool $invite = true ): array {
		global $wpdb;
		$q = (array) get_option( self::BATCH_Q, array() );
		$n = 0;
		foreach ( $airports as $a ) {
			$id = is_numeric( $a ) ? (int) $a : (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . ATC_Schema::table( 'airports' ) . ' WHERE iata = %s', strtoupper( (string) $a ) ) ); // phpcs:ignore
			if ( $id && ! isset( $q[ $id ] ) ) {
				$q[ $id ] = array( 'want' => max( 1, min( 10, $want ) ), 'invite' => $invite );
				++$n;
			}
		}
		update_option( self::BATCH_Q, $q, false );
		if ( $q && ! wp_next_scheduled( self::BATCH ) ) {
			wp_schedule_single_event( time() + 5, self::BATCH );
		}
		return array( 'queued' => $n, 'waiting' => count( $q ) );
	}

	/** One airport per run, then the next in 20 seconds. */
	public static function batch_step(): void {
		$q = (array) get_option( self::BATCH_Q, array() );
		if ( ! $q ) {
			return;
		}
		$aid = (int) array_key_first( $q );
		$job = $q[ $aid ];
		unset( $q[ $aid ] );
		update_option( self::BATCH_Q, $q, false );
		$res = self::for_airport( $aid, (int) $job['want'], ! empty( $job['invite'] ) );
		$log = (array) get_option( self::LOG, array() );
		array_unshift( $log, array( 'at' => current_time( 'mysql', true ) ) + $res );
		update_option( self::LOG, array_slice( $log, 0, 200 ), false );
		if ( $q ) {
			wp_schedule_single_event( time() + 20, self::BATCH );
		}
	}

	/**
	 * Up to $want local companies for this airport from Google Maps (those with an email first), as directory
	 * profiles (no prices). Companies already in the directory for it count toward $want. With $invite, their
	 * claim invitation goes out at 9:00 airport time (invites_at_9).
	 */
	public static function for_airport( int $aid, int $want = 5, bool $invite = true ): array {
		$air = ATC_Catalog::airport( $aid );
		if ( ! $air ) {
			return array( 'airport' => $aid, 'error' => 'unknown airport' );
		}
		$have  = count( ATC_Companies::ids_for( $aid ) );
		$need  = max( 0, $want - $have );
		$found = $need ? self::companies( $air ) : array();
		$pick  = array_slice( $found, 0, $need ); // sorted: with an email first, then most reviews
		foreach ( $pick as &$c ) {
			// Same name elsewhere ("Taxis Aeropuerto" in San Luis Potosí and Montevideo, 7 Dec): a different company,
			// so it gets its own profile instead of being linked to the other one.
			$other = get_page_by_title( html_entity_decode( $c['name'] ), OBJECT, 'atc_provider' ); // phpcs:ignore
			if ( $other && ! in_array( (string) $aid, explode( ',', (string) get_post_meta( $other->ID, '_atc_airport', true ) ), true ) ) {
				$c['name'] .= ' · ' . $air['city'];
			}
		}
		unset( $c );
		if ( $pick ) {
			ATC_Companies::setup(
				array(
					'airport_id' => $aid,
					'apply'      => false,
					'companies'  => array_map(
						static fn( $c ) => array(
							'name'     => $c['name'],
							'summary'  => 'Private transfers and airport transportation in ' . $air['city'] . '.',
							'location' => (string) $air['city'],
							'phone'    => $c['phone'],
							'email'    => $c['email'],
							'website'  => $c['website'],
						),
						$pick
					),
				)
			);
		}
		$with = count( array_filter( $pick, static fn( $c ) => '' !== $c['email'] ) );
		if ( $invite ) {
			$inv         = (array) get_option( self::INVITES, array() );
			$inv[ $aid ] = time();
			update_option( self::INVITES, $inv, false );
			self::warm_invite( $aid, (string) $air['country'] );
		}
		return array(
			'airport'    => (string) ( $air['iata'] ?: $air['name'] ),
			'had'        => $have,
			'found'      => count( $found ),
			'added'      => count( $pick ),
			'with_email' => $with,
			'names'      => array_map( static fn( $c ) => $c['name'] . ( $c['email'] ? '' : ' (no email)' ), $pick ),
		);
	}

	/** Render one invitation in the airport's language so its texts are queued for the translator before 9:00. */
	private static function warm_invite( int $aid, string $country ): void {
		$l    = ATC_I18n::country_lang( $country );
		$rows = '' !== $l ? ATC_Directory::claim_batch( array( $aid ) ) : array();
		if ( $rows ) {
			$m = ATC_Directory::claim_mail( (int) $rows[0]['id'], (string) $rows[0]['airport'] );
			ATC_I18n::mail( (string) $m['subject'], (string) $m['html'], $l );
		}
	}

	/** Hourly: claim invitations for queued airports where it is now 9 in the morning (Mon–Sat). */
	public static function invites_at_9(): void {
		$inv = (array) get_option( self::INVITES, array() );
		if ( ! $inv ) {
			return;
		}
		$log = (array) get_option( self::LOG, array() );
		foreach ( array_keys( $inv ) as $aid ) {
			$air = ATC_Catalog::airport( (int) $aid );
			if ( ! $air ) {
				unset( $inv[ $aid ] );
				continue;
			}
			try {
				$now = new DateTimeImmutable( 'now', new DateTimeZone( (string) $air['timezone'] ?: 'UTC' ) );
			} catch ( Exception $e ) {
				$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
			}
			if ( 9 !== (int) $now->format( 'G' ) || '7' === $now->format( 'N' ) ) {
				continue;
			}
			$r = ATC_Directory::send_claim_invites( 20, '', array( (int) $aid ) );
			unset( $inv[ $aid ] );
			array_unshift( $log, array( 'at' => current_time( 'mysql', true ), 'airport' => (string) ( $air['iata'] ?: $air['name'] ), 'invites' => is_wp_error( $r ) ? $r->get_error_message() : (int) ( $r['sent'] ?? 0 ), 'local' => $now->format( 'D H:i' ) ) );
		}
		update_option( self::INVITES, $inv, false );
		update_option( self::LOG, array_slice( $log, 0, 200 ), false );
	}

	public static function batch_status(): array {
		$inv = (array) get_option( self::INVITES, array() );
		return array(
			'queued'          => array_keys( (array) get_option( self::BATCH_Q, array() ) ),
			'invites_waiting' => array_keys( $inv ),
			'log'             => array_slice( (array) get_option( self::LOG, array() ), 0, 120 ),
		);
	}

	public static function schedule( int $quote_id ): void {
		if ( '' !== ATC_Settings::maps_server_key() && ! wp_next_scheduled( self::HOOK, array( $quote_id ) ) ) {
			wp_schedule_single_event( time() + 5, self::HOOK, array( $quote_id ) );
		}
	}

	/** Find, profile and ask. Returns what happened (also used by Control). */
	public static function run( int $quote_id ): array {
		$q = ATC_Quotes::get_by_id( $quote_id );
		if ( ! $q || empty( $q['airport_id'] ) ) {
			return array( 'found' => 0, 'why' => 'quote has no airport in our list' );
		}
		$air = ATC_Catalog::airport( (int) $q['airport_id'] );
		if ( ! $air ) {
			return array( 'found' => 0, 'why' => 'unknown airport' );
		}
		$found = self::companies( $air );
		$with  = array_values( array_filter( $found, static fn( $c ) => '' !== $c['email'] ) );
		if ( $with ) {
			ATC_Companies::setup(
				array(
					'airport_id' => (int) $air['id'],
					'apply'      => false,
					'companies'  => array_map(
						static fn( $c ) => array(
							'name'     => $c['name'],
							'summary'  => 'Private transfers and airport transportation in ' . $air['city'] . '.',
							'location' => (string) $air['city'],
							'phone'    => $c['phone'],
							'email'    => $c['email'],
							'website'  => $c['website'],
						),
						array_slice( $with, 0, 5 )
					),
				)
			);
		}
		$asked = ATC_Quotes::ask_again( $quote_id );
		ATC_Install::log( 'quote', $quote_id, 'companies_found', array( 'found' => count( $found ), 'with_email' => count( $with ), 'asked' => count( $asked ) ) );
		$lines = array_map( static fn( $c ) => $c['name'] . ' · ' . ( $c['email'] ?: 'no email found' ) . ( $c['phone'] ? ' · ' . $c['phone'] : '' ) . ( $c['website'] ? ' · ' . $c['website'] : '' ), $found );
		ATC_Mail::send(
			(string) ATC_Settings::get( 'from_email' ),
			'🔎 COMPANIES FOUND · ' . $air['iata'] . ' · ' . count( $asked ) . ' asked · ' . $q['number'],
			ATC_Mail::wrap( 'Local companies for quote ' . $q['number'], ATC_Mail::p( 'Nobody was linked to ' . ATC_Mail::e( (string) $air['name'] ) . ', so we looked on Google Maps. Those with an email got a directory profile and the price request. The others: call or WhatsApp them.' ) . ATC_Mail::box( nl2br( ATC_Mail::e( $lines ? implode( "\n", $lines ) : 'Nothing found on Google Maps.' ) ) ), 'Open in Control', home_url( '/control/quotes/' ) ),
			array( 'kind' => 'team' )
		);
		return array( 'found' => count( $found ), 'with_email' => count( $with ), 'asked' => count( $asked ), 'companies' => $found );
	}

	/** Up to 10 local companies near the airport: name, phone, website, email (from the website). */
	public static function companies( array $air ): array {
		$key = ATC_Settings::maps_server_key();
		if ( '' === $key ) {
			return array();
		}
		$seen = array();
		$out  = array();
		$city = (string) ( $air['city'] ?: $air['name'] );
		$dlng  = 0.45 / max( 0.2, cos( deg2rad( (float) $air['lat'] ) ) );
		$local = in_array( strtoupper( (string) $air['country'] ), array( 'BR', 'PT' ), true ) ? 'transfer privativo aeroporto ' . $city : 'transporte privado aeropuerto ' . $city;
		foreach ( array( 'private airport transfer ' . $city, 'airport transportation ' . $air['name'], $local ) as $text ) {
			$res = wp_remote_post(
				'https://places.googleapis.com/v1/places:searchText',
				array(
					'timeout' => 10,
					'headers' => array(
						'Content-Type'     => 'application/json',
						'X-Goog-Api-Key'   => $key,
						'X-Goog-FieldMask' => 'places.id,places.displayName,places.websiteUri,places.internationalPhoneNumber,places.rating,places.userRatingCount,places.businessStatus,places.types,places.location',
					),
					'body'    => wp_json_encode(
						array(
							'textQuery'    => $text,
							'pageSize'     => 10,
							'languageCode' => 'en',
							// Restricted to ~50 km around the airport: a bias let Los Mochis get Los Cabos companies (7 Dec).
							'locationRestriction' => array( 'rectangle' => array( 'low' => array( 'latitude' => (float) $air['lat'] - 0.45, 'longitude' => (float) $air['lng'] - $dlng ), 'high' => array( 'latitude' => (float) $air['lat'] + 0.45, 'longitude' => (float) $air['lng'] + $dlng ) ) ),
						)
					),
				)
			);
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				continue;
			}
			foreach ( (array) ( json_decode( wp_remote_retrieve_body( $res ), true )['places'] ?? array() ) as $p ) {
				$id   = (string) ( $p['id'] ?? '' );
				$name = trim( (string) ( $p['displayName']['text'] ?? '' ) );
				$web  = esc_url_raw( (string) ( $p['websiteUri'] ?? '' ) );
				if ( '' === $id || isset( $seen[ $id ] ) || '' === $name || 'OPERATIONAL' !== ( $p['businessStatus'] ?? 'OPERATIONAL' ) || array_intersect( self::NOT_TYPES, (array) ( $p['types'] ?? array() ) ) || preg_match( self::NOT_NAMES, $name ) ) {
					continue; // car rentals, parking, FBOs, movers… (7 Dec)
				}
				if ( isset( $p['location']['latitude'] ) && self::km( (float) $air['lat'], (float) $air['lng'], (float) $p['location']['latitude'], (float) $p['location']['longitude'] ) > 60 ) {
					continue;
				}
				$seen[ $id ] = true;
				$hay         = strtolower( $name . ' ' . $web );
				foreach ( self::SKIP as $s ) {
					if ( false !== strpos( $hay, $s ) ) {
						continue 2;
					}
				}
				if ( (int) ( $p['userRatingCount'] ?? 0 ) > 0 && (float) ( $p['rating'] ?? 5 ) < 3.5 ) {
					continue; // badly rated: not someone we want to send travelers to
				}
				$out[] = array( 'name' => mb_substr( $name, 0, 120 ), 'phone' => (string) ( $p['internationalPhoneNumber'] ?? '' ), 'website' => $web, 'email' => '', 'rating' => (float) ( $p['rating'] ?? 0 ), 'reviews' => (int) ( $p['userRatingCount'] ?? 0 ) );
				if ( count( $out ) >= 10 ) {
					break 2;
				}
			}
		}
		foreach ( $out as &$c ) {
			$hub = false;
			foreach ( self::LINK_HUBS as $l ) {
				$hub = $hub || false !== stripos( $c['website'], $l );
			}
			if ( '' !== $c['website'] && ! $hub ) {
				$c['email'] = self::email_from_site( $c['website'] );
			}
		}
		unset( $c );
		usort( $out, static fn( $a, $b ) => ( '' === $a['email'] ) <=> ( '' === $b['email'] ) ?: $b['reviews'] <=> $a['reviews'] );
		return $out;
	}

	/** The first real email on the home page or a contact page of the site. */
	public static function email_from_site( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		$base = ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'];
		$host = preg_replace( '/^www\./', '', strtolower( $parts['host'] ) );
		foreach ( array( $url, $base . '/contact', $base . '/contacto', $base . '/contact-us', $base . '/contactanos' ) as $page ) {
			$r = wp_remote_get( $page, array( 'timeout' => 6, 'redirection' => 3, 'user-agent' => 'Mozilla/5.0 (compatible; AirportTransportationBot/1.0; +https://airporttransportation.com)' ) );
			if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
				continue;
			}
			$html = substr( (string) wp_remote_retrieve_body( $r ), 0, 600000 );
			$html = str_replace( array( '&#64;', '[at]', '(at)', '&#46;' ), array( '@', '@', '@', '.' ), $html );
			if ( ! preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $html, $m ) ) {
				continue;
			}
			$best = '';
			foreach ( array_unique( array_map( static fn( $x ) => strtolower( trim( rawurldecode( $x ) ) ), $m[0] ) ) as $e ) {
				if ( preg_match( '/\.(png|jpe?g|gif|webp|svg|css|js)$/', $e ) || preg_match( '/(example|sentry|wixpress|domain\.com|email\.com|yourcompany|noreply|no-reply|godaddy|wordpress)/', $e ) || ! is_email( $e ) ) {
					continue;
				}
				if ( class_exists( 'ATC_Today' ) && ATC_Today::is_bounced( $e ) ) {
					continue;
				}
				$dom = substr( strrchr( $e, '@' ), 1 );
				// The company's own domain (or a sister domain sharing its name) wins at once.
				if ( $dom === $host || str_ends_with( $host, '.' . $dom ) || str_ends_with( $dom, '.' . $host ) ) {
					return $e;
				}
				// Otherwise only a free mailbox (small companies use Gmail): another company's address is the
				// web designer, the site builder or a link page (micah@micahrich.com, press@linktr.ee, 6 Dec).
				if ( in_array( $dom, self::FREE_MAIL, true ) ) {
					$best = $best ?: $e;
				}
			}
			if ( '' !== $best ) {
				return $best;
			}
		}
		return '';
	}
}
