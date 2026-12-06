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

	/** Free mailboxes a small company may use as its business email. */
	const FREE_MAIL = array( 'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'yahoo.com.mx', 'live.com', 'live.com.mx', 'icloud.com', 'hotmail.es', 'outlook.es', 'prodigy.net.mx', 'aol.com', 'msn.com', 'yandex.ru', 'mail.ru', 'gmx.de', 'web.de', 'orange.fr', 'free.fr', 'libero.it', 'qq.com', '163.com' );

	/** Link pages and social profiles: not the company's own site, never read for an email. */
	const LINK_HUBS = array( 'linktr.ee', 'wa.me', 'whatsapp.com', 'facebook.com', 'instagram.com', 'tiktok.com', 'linkin.bio', 'beacons.ai', 'bio.link', 'msha.ke', 'taplink' );

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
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
		foreach ( array( 'private airport transfer ' . $city, 'airport transportation ' . $air['name'], 'transporte privado aeropuerto ' . $city ) as $text ) {
			$res = wp_remote_post(
				'https://places.googleapis.com/v1/places:searchText',
				array(
					'timeout' => 10,
					'headers' => array(
						'Content-Type'     => 'application/json',
						'X-Goog-Api-Key'   => $key,
						'X-Goog-FieldMask' => 'places.id,places.displayName,places.websiteUri,places.internationalPhoneNumber,places.rating,places.userRatingCount,places.businessStatus,places.types',
					),
					'body'    => wp_json_encode(
						array(
							'textQuery'    => $text,
							'pageSize'     => 10,
							'languageCode' => 'en',
							'locationBias' => array( 'circle' => array( 'center' => array( 'latitude' => (float) $air['lat'], 'longitude' => (float) $air['lng'] ), 'radius' => 50000.0 ) ),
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
				if ( '' === $id || isset( $seen[ $id ] ) || '' === $name || 'OPERATIONAL' !== ( $p['businessStatus'] ?? 'OPERATIONAL' ) || in_array( 'airport', (array) ( $p['types'] ?? array() ), true ) ) {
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
