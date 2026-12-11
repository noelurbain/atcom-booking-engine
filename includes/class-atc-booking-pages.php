<?php
/**
 * Booking pages built from a short spec (label, airport, copy, tips, FAQs, meta), so a new airport's
 * /{label}-airport-transportation page has the same layout as the others. Used by Control (Coverage → No booking page).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Booking_Pages {

	public static function init(): void {
		add_action( 'atc_hourly', array( __CLASS__, 'maybe_sync' ) );
	}

	/** Once every 6 hours: keep every booking page in its country and give it a "from" price. */
	public static function maybe_sync(): void {
		if ( get_transient( 'atc_bp_sync' ) ) {
			return;
		}
		set_transient( 'atc_bp_sync', 1, 6 * HOUR_IN_SECONDS );
		self::sync();
	}

	/**
	 * Booking pages made from Control had no country term (so they were missing from /airports-in-{country}/
	 * and sat under "Other" on /destinations/) and no "from" price. This puts each page in its country
	 * (from its meta, or the airport's country, only when that country page exists) and fills a missing "from" with today's lowest live one-way price.
	 * Existing "from" prices are left as they are.
	 */
	public static function sync(): array {
		global $wpdb;
		$air   = array();
		$codes = array();
		foreach ( $wpdb->get_results( 'SELECT id, iata, country FROM ' . $wpdb->prefix . "atc_airports WHERE iata <> ''", ARRAY_A ) as $a ) { // phpcs:ignore
			$air[ strtoupper( $a['iata'] ) ] = (int) $a['id'];
			$codes[ strtoupper( $a['iata'] ) ] = strtoupper( (string) $a['country'] );
		}
		$est  = (int) ATC_Estimates::party_id();
		$from = array();
		foreach ( $wpdb->get_results( "SELECT s.airport_id a, MIN(x.retail_cents) n FROM {$wpdb->prefix}atc_services s JOIN {$wpdb->prefix}atc_parties p ON p.id = s.party_id AND p.status = 'live' JOIN {$wpdb->prefix}atc_prices x ON x.service_id = s.id AND x.valid_from IS NULL AND x.direction = 'one_way' WHERE s.status = 'live' AND s.party_id <> {$est} GROUP BY s.airport_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$from[ (int) $r['a'] ] = (int) $r['n'];
		}
		$termed = 0;
		$priced = 0;
		$left   = array();
		foreach ( get_posts( array( 'post_type' => 'atc_booking', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) ) as $b ) {
			$m    = get_post_meta( $b->ID, '_atc', true );
			$m    = is_array( $m ) ? $m : array();
			$iata = strtoupper( (string) ( $m['iata'] ?? '' ) );
			$t    = get_the_terms( $b->ID, 'atc_country' );
			if ( ! $t || is_wp_error( $t ) ) {
				$cname = trim( (string) ( $m['country'] ?? '' ) );
				if ( '' === $cname && $iata && ! empty( $codes[ $iata ] ) ) {
					$cname = ATC_Directory::country_name( $codes[ $iata ] );
				}
				$alias = array( 'United States' => 'United States of America', 'USA' => 'United States of America', 'United Kingdom' => 'England', 'UK' => 'England' );
				$cname = $alias[ $cname ] ?? $cname;
				$term  = '' !== $cname ? get_term_by( 'name', $cname, 'atc_country' ) : false;
				if ( $term ) {
					wp_set_object_terms( $b->ID, (int) $term->term_id, 'atc_country' );
					++$termed;
				} elseif ( '' !== $cname ) {
					// No country page with that name yet: listed for our team, never created on its own (avoids duplicates).
					$left[] = $b->post_name . ' (country "' . $cname . '" has no country page)';
				} else {
					$left[] = $b->post_name . ' (no country)';
				}
			}
			if ( empty( $m['from'] ) && $iata && isset( $air[ $iata ], $from[ $air[ $iata ] ] ) ) {
				$m['from'] = round( $from[ $air[ $iata ] ] / 100, 2 );
				update_post_meta( $b->ID, '_atc', $m );
				++$priced;
			}
		}
		if ( $termed || $priced ) {
			delete_transient( 'atc_coverage_v1' );
		}
		return array( 'country_added' => $termed, 'from_added' => $priced, 'left' => $left );
	}

	const STEPS = <<<'HTML'
<h2>How {L} Airport pickup works</h2>
<ol><li><p>1</p><h4>Clear arrivals</h4><p>Immigration, baggage claim, then customs. Representatives can't enter those areas.</p></li><li><p>2</p><h4>Meet your representative</h4><p>At the meeting point in your confirmation. Check the company name before getting in.</p></li><li><p>3</p><h4>Go straight there</h4><p>No other stops, no other passengers.</p></li></ol>
<p>At {I}</p>
<p>Meet in arrivals</p>
<p>Pre-booked drivers wait in the arrivals hall after customs, holding a sign with your name.</p>
<p>Don't accept a ride from someone claiming to know your booking.</p>
<p>Check the company name and reservation details before getting in.</p>
<h2>Return trips and flight changes</h2>
<p>One-way arrival</p>
<p><span>{I}</span> <span>Hotel</span></p>
<p>From the airport to your hotel, resort or rental.</p>
<p>One-way departure</p>
<p><span>Hotel</span> <span>{I}</span></p>
<p>From where you're staying back to {A}.</p>
<p>Round trip</p>
<p><span>{I}</span> <span>Hotel</span></p>
<p>Both journeys on one reservation. Give both flights, the return pickup address and the passengers for each. Staying at more than one hotel? Give the full itinerary.</p>
<h3>Going back to the airport</h3>
<p>Transportation can also be booked from your hotel, resort or vacation rental to {A}. Your pickup time covers the drive plus check-in, security and border procedures, and your airline's instructions come first. Give the correct departure time when you book.</p>
<p>2 h</p>
<p>before a domestic flight</p>
<p>3 h</p>
<p>before an international flight</p>
<h3>If your flight changes</h3>
<p>We monitor the arrival of the flight on your reservation, but can't find you on a different one. If any of these change, update them in <a href="/manage-booking/">Manage your booking</a>:</p>
<ul><li><span>Flight number</span></li><li><span>Arrival date</span></li><li><span>Airline</span></li><li><span>Missed connection</span></li><li><span>Canceled flight</span></li><li><span>Arrival airport</span></li><li><span>You decide not to travel</span></li><li><span>Long delay after customs</span></li></ul>
<h2>What's included</h2>
<h3>Included</h3>
<ul><li><span>A private vehicle for your party</span></li><li><span>Transportation between the confirmed locations</span></li><li><span>Direct service, no shared hotel stops</span></li><li><span>Airport meeting instructions</span></li><li><span>Flight-arrival monitoring</span></li><li><span>A professional driver</span></li><li><span>An air-conditioned vehicle</span></li><li><span>Room for your party and standard luggage</span></li><li><span>Customer-service support</span></li></ul>
<h3>Confirmed separately</h3>
<ul><li><span>Child seats</span></li><li><span>Additional stops</span></li><li><span>Extra waiting time</span></li><li><span>Oversized luggage or equipment</span></li><li><span>Special requests</span></li></ul>
<h2>Luggage, child seats and special requests</h2>
<h3>Luggage</h3>
<p>About one checked suitcase and one carry-on each; the right vehicle depends on the total volume. Tell us about golf clubs, surfboards, bikes, strollers or extra bags.</p>
<h3>Child seats</h3>
<p>Request them when booking, with the child's age and size. Availability and any fee are confirmed on your reservation.</p>
<h3>Accessibility</h3>
<p>Give the wheelchair's size, weight and whether it folds, so a suitable vehicle is assigned.</p>
<h3>Pets</h3>
<p>Ask for authorization before booking and tell us about the animal and its carrier.</p>
HTML;

	const TAIL = <<<'HTML'
<h2>Groups and events</h2>
<p>Traveling with a large group, planning a destination wedding, or organizing transportation for a corporate retreat or conference? We offer larger vehicles and multi-vehicle coordination for groups of any size, including multiple pickup points and scheduled transfers timed around your event. Contact us with your group size and itinerary and we'll put together transportation that keeps everyone moving together.</p>
<ul><li>Destination weddings</li><li>Conferences</li><li>Corporate retreats</li><li>Sports teams</li><li>Multi-vehicle arrivals</li></ul>
<h2>Booking, changes and cancellations</h2>
<p>24 h</p>
<p>Free cancellation up to 24 hours before pickup, with a full refund. Later cancellations aren't refundable.</p>
<p>Changes</p>
<p>Contact us to change the flight, hotel or pickup time. Deadlines are in the reservation policies.</p>
<p>No-shows</p>
<p>Waiting time, no-shows and extra stops follow the reservation policies you accept at checkout.</p>
<p><a href="/reservation-policies">Read the reservation policies →</a></p>
HTML;

	private static function p( $s ): string {
		return '<p>' . wp_kses_post( (string) $s ) . '</p>';
	}

	public static function html( array $d ): string {
		$L = esc_html( $d['label'] );
		$I = esc_html( $d['iata'] );
		$A = esc_html( $d['airport'] );
		$o = array( "<h2>Airport Transportation in {$L}</h2>" );
		foreach ( (array) $d['intro'] as $x ) { $o[] = self::p( $x ); }
		$o[] = "<h2>{$L} Airport Transfers</h2>";
		foreach ( (array) $d['transfers'] as $x ) { $o[] = self::p( $x ); }
		$o[] = "<h2>{$L} Airport Shuttle</h2>";
		$o[] = self::p( $d['shuttle'] );
		$o[] = "<h2>{$L} Airport transfer prices</h2>";
		$o[] = '<p>Prices depend on the destination, the vehicle category, its passenger capacity, and whether you book one way or round trip. The price the booking system gives for your route and travel date is your final quote.</p>';
		$o[] = '<p>All prices in USD, per vehicle rather than per passenger.</p>';
		$o[] = "<h2>Landing at {$L} Airport</h2>";
		foreach ( (array) $d['landing'] as $x ) { $o[] = self::p( $x ); }
		$o[] = '<h3>Entry requirements and local notes</h3>';
		foreach ( (array) $d['tips'] as $t ) { $o[] = '<p><strong>' . esc_html( $t[0] ) . ':</strong> ' . wp_kses_post( $t[1] ) . '</p>'; }
		$o[] = strtr( self::STEPS, array( '{L}' => $L, '{I}' => $I, '{A}' => $A ) );
		$o[] = "<h3>Before you fly to {$L}</h3>";
		$li = '';
		foreach ( (array) $d['before'] as $t ) { $li .= '<li><div><p>' . esc_html( $t[0] ) . '</p><div><p>' . wp_kses_post( $t[1] ) . "</p>\n</div></div></li>"; }
		$o[] = '<ul>' . $li . '</ul>';
		$o[] = self::TAIL;
		$o[] = "<h2>{$L} Airport Transportation FAQs</h2>";
		foreach ( (array) $d['faqs'] as $f ) { $o[] = '<details><summary><span>' . esc_html( $f[0] ) . '</span></summary><div><div><p>' . wp_kses_post( $f[1] ) . "</p>\n</div></div></details>"; }
		$o[] = '<p></p>';
		$o[] = "<h2>Book your {$L} Airport Transportation</h2>";
		$o[] = '<p>Choose the vehicle for your party and luggage, add your flight, and review the full reservation before you pay.</p>';
		$h = implode( "\n", $o );
		if ( ! empty( $d['domestic'] ) ) {
			$h = strtr( $h, array(
				"Immigration, baggage claim, then customs. Representatives can't enter those areas." => "Collect your bags at baggage claim. Representatives can't enter the secure area.",
				'Pre-booked drivers wait in the arrivals hall after customs, holding a sign with your name.' => 'Pre-booked drivers wait at baggage claim, holding a sign with your name.',
				'check-in, security and border procedures' => 'check-in and security',
			) );
		}
		if ( ! empty( $d['private'] ) ) {
			$h = strtr( $h, array(
				"<h4>Clear arrivals</h4><p>Immigration, baggage claim, then customs. Representatives can't enter those areas.</p>" => '<h4>Step off the aircraft</h4><p>Your handler or FBO staff walk you and your bags into the lounge.</p>',
				"<h4>Clear arrivals</h4><p>Collect your bags at baggage claim. Representatives can't enter the secure area.</p>" => '<h4>Step off the aircraft</h4><p>Your handler or FBO staff walk you and your bags into the lounge.</p>',
				"<p>Meet in arrivals</p>\n<p>Pre-booked drivers wait at baggage claim, holding a sign with your name.</p>" => "<p>Meet at your FBO</p>\n<p>Your driver waits at the FBO (private terminal) named in your booking, at the door or at the planeside gate where the FBO allows it.</p>",
				"<p>Meet in arrivals</p>\n<p>Pre-booked drivers wait in the arrivals hall after customs, holding a sign with your name.</p>" => "<p>Meet at your FBO</p>\n<p>Your driver waits at the FBO (private terminal) named in your booking, at the door or at the planeside gate where the FBO allows it.</p>",
			) );
		}
		return $h;
	}

	/** Create (or, with the same slug, update) a booking page and its meta. */
	public static function save( array $d ) {
		foreach ( array( 'label', 'iata', 'airport', 'country', 'slug', 'seo_title', 'seo_desc', 'subtitle', 'intro', 'transfers', 'shuttle', 'landing', 'tips', 'before', 'faqs' ) as $k ) {
			if ( empty( $d[ $k ] ) ) {
				return new WP_Error( 'atc_bp', 'Missing ' . $k . '.', array( 'status' => 400 ) );
			}
		}
		$d['iata'] = strtoupper( (string) $d['iata'] );
		if ( ! preg_match( '/^[A-Z]{3}$/', $d['iata'] ) ) {
			return new WP_Error( 'atc_bp', 'Bad IATA code.', array( 'status' => 400 ) );
		}
		$n = count( (array) $d['faqs'] );
		if ( $n < 10 || $n > 15 ) {
			return new WP_Error( 'atc_bp', 'A booking page has 10 to 15 FAQs (got ' . $n . ').', array( 'status' => 400 ) );
		}
		$tl = mb_strlen( $d['seo_title'] );
		$dl = mb_strlen( $d['seo_desc'] );
		if ( $tl < 50 || $tl > 60 || $dl < 140 || $dl > 160 ) {
			return new WP_Error( 'atc_bp', "Meta title must be 50-60 characters (got {$tl}) and description 140-160 (got {$dl}).", array( 'status' => 400 ) );
		}
		$slug     = sanitize_title( $d['slug'] ) . '-airport-transportation';
		$existing = get_page_by_path( $slug, OBJECT, 'atc_booking' );
		$post     = array(
			'post_type'    => 'atc_booking',
			'post_status'  => in_array( $d['status'] ?? 'publish', array( 'publish', 'draft' ), true ) ? ( $d['status'] ?? 'publish' ) : 'publish',
			'post_title'   => $d['label'] . ' Airport Transportation',
			'post_name'    => $slug,
			'post_content' => self::html( $d ),
		);
		if ( $existing ) {
			$post['ID'] = $existing->ID;
		}
		$id = $existing ? wp_update_post( wp_slash( $post ), true ) : wp_insert_post( wp_slash( $post ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$old  = get_post_meta( $id, '_atc', true );
		$meta = array_merge(
			is_array( $old ) ? $old : array(),
			array(
				'seo_title' => $d['seo_title'],
				'seo_desc'  => $d['seo_desc'],
				'og_image'  => 'https://airporttransportation.com/wp-content/uploads/2026/10/airport-transportation-pickup.webp',
				'h1'        => $d['label'] . ' Airport Transportation',
				'eyebrow'   => 'Airport Transfers',
				'subtitle'  => $d['subtitle'],
				'image'     => 'https://airporttransportation.com/wp-content/uploads/2026/10/vehicle-sedan-1.webp',
				'chips'     => array( 'Private, never shared', 'Priced per vehicle', 'Flight monitored', 'Free cancellation up to 24 h before pickup' ),
				'iata'      => $d['iata'],
				'country'   => $d['country'],
			)
		);
		update_post_meta( $id, '_atc', $meta );
		$cterm = get_term_by( 'name', (string) $d['country'], 'atc_country' );
		if ( $cterm ) {
			wp_set_object_terms( $id, (int) $cterm->term_id, 'atc_country' );
		}
		delete_transient( 'atc_coverage_v1' );
		ATC_Install::log( 'booking_page', (int) $id, $existing ? 'updated' : 'created', array( 'iata' => $d['iata'] ) );
		return array( 'id' => (int) $id, 'url' => get_permalink( $id ), 'status' => get_post_status( $id ), 'updated' => (bool) $existing, 'faqs' => $n, 'title_len' => $tl, 'desc_len' => $dl );
	}
}
