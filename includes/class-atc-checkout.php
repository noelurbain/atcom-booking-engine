<?php
/**
 * Checkout: the booking is created as soon as the traveler's contact details are in (so an abandoned
 * booking can still get its reminder), completed with flight and trip details, held for 15 minutes
 * while they pay with Stripe, and confirmed when Stripe says the payment succeeded.
 *
 * Prices are always worked out again on the server from the provider's price list; nothing the browser
 * sends about money is trusted. Travelers without an account reach their booking with its number and a
 * private key (only its hash is stored).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Checkout {

	const HOLD_MINUTES = 15;

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function now(): string {
		return current_time( 'mysql', true );
	}

	/* ---------- The offer, checked again ---------- */

	/**
	 * The offer the traveler chose, still valid for this search, with the provider's amount.
	 *
	 * @return array|WP_Error offer + search result (airport, destination, pickup) + provider_cents.
	 */
	/** Night, holiday and season rules of the provider: [ retail, provider_cents ] for this pickup. */
	private static function with_surcharge( array $res, int $party_id, int $type_id, int $retail, int $provider, string $dir ): array {
		if ( ! class_exists( 'ATC_Surcharges' ) ) {
			return array( $retail, $provider );
		}
		$rules = ATC_Surcharges::for_parties( array( $party_id ) );
		if ( empty( $rules[ $party_id ] ) ) {
			return array( $retail, $provider );
		}
		$local = ATC_Surcharges::local( $res['pickup']['utc'] ?? null, (string) ( $res['airport']['timezone'] ?? 'UTC' ) );
		[ $x, $px ] = ATC_Surcharges::extra( $rules[ $party_id ], $type_id, $local, $retail, $provider, 'round_trip' === $dir );
		return array( $retail + $x, $provider + $px );
	}

	/**
	 * The offer behind a booking: a booking made by our team from a quote keeps its agreed price
	 * (snap.fixed); every other booking is priced again from today's search.
	 */
	public static function priced( array $b, array $q ) {
		$f = $b['snap']['fixed'] ?? null;
		if ( is_array( $f ) && ! empty( $f['offer'] ) ) {
			$s                = $f['search'];
			$s['query']       = $q;
			return array( 'offer' => $f['offer'], 'search' => $s );
		}
		return self::offer( $q, (int) ( $b['legs'][0]['service_id'] ?? 0 ) );
	}

	public static function offer( array $q, int $service_id ) {
		global $wpdb;
		$res   = ATC_Search::run( $q );
		if ( ! empty( $res['p2p'] ) ) {
			// Hotel to hotel: the price comes from the point-to-point formula, not the price list.
			foreach ( $res['offers'] as $o ) {
				if ( (int) $o['service_id'] === $service_id ) {
					[ $o['retail'], $o['provider_cents'] ] = self::with_surcharge( $res, (int) $o['party_id'], (int) $o['vehicle_type_id'], (int) $o['retail'], (int) $o['provider_cents'], 'one_way' );
					return array( 'offer' => $o, 'search' => $res );
				}
			}
			return new WP_Error( 'atc_offer_gone', 'That vehicle is no longer available for this trip. Please choose again.', array( 'status' => 409 ) );
		}
		$combo = (string) ( $q['combo'] ?? '' );
		$dir   = 'round_trip' === $q['trip'] ? 'round_trip' : 'one_way';
		foreach ( $res['offers'] as $o ) {
			// Several vehicles of one provider (a group): every unit's price, summed.
			if ( '' !== $combo && ( $o['combo'] ?? '' ) === $combo ) {
				$o['provider_cents'] = 0;
				$o['retail']         = 0;
				foreach ( $o['units'] as &$u ) {
					$pr = ATC_Prices::lookup( (int) $u['service_id'], (int) ( $u['zone_id'] ?? $res['destination']['zone_id'] ), $dir );
					if ( ! $pr ) {
						break 2;
					}
					$u['retail']          = (int) $pr['retail_cents'];
					$u['provider_cents']  = (int) $pr['provider_cents'];
					[ $u['retail'], $u['provider_cents'] ] = self::with_surcharge( $res, (int) $o['party_id'], (int) ( $u['vehicle_type_id'] ?? 0 ), $u['retail'], $u['provider_cents'], $dir );
					$o['retail']         += $u['qty'] * $u['retail'];
					$o['provider_cents'] += $u['qty'] * $u['provider_cents'];
				}
				unset( $u );
				return array( 'offer' => $o, 'search' => $res );
			}
			if ( '' === $combo && empty( $o['combo'] ) && $o['service_id'] === $service_id ) {
				$price = ATC_Prices::lookup( $service_id, (int) ( $o['zone_id'] ?? $res['destination']['zone_id'] ), $dir );
				if ( ! $price ) {
					break;
				}
				$o['retail']   = (int) $price['retail_cents'];
				$o['provider_cents'] = (int) $price['provider_cents']; // the provider's name stays in 'provider'
				[ $o['retail'], $o['provider_cents'] ] = self::with_surcharge( $res, (int) $o['party_id'], (int) $o['vehicle_type_id'], $o['retail'], $o['provider_cents'], $dir );
				return array( 'offer' => $o, 'search' => $res );
			}
		}
		return new WP_Error( 'atc_offer_gone', 'That vehicle is no longer available for this trip. Please choose again.', array( 'status' => 409 ) );
	}

	/* ---------- Access ---------- */

	public static function key_hash_public( string $key ): string {
		return self::key_hash( $key );
	}

	private static function key_hash( string $key ): string {
		return hash_hmac( 'sha256', $key, wp_salt( 'auth' ) );
	}

	/** A booking by number and private key, or null. Our team can open any booking. */
	public static function load( string $number, string $key ): ?array {
		$b = self::find( $number );
		if ( ! $b ) {
			return null;
		}
		$ok = '' !== $key && ! empty( $b['snap']['key_hash'] ) && hash_equals( (string) $b['snap']['key_hash'], self::key_hash( $key ) );
		if ( ! $ok && ! current_user_can( 'atc_manage' ) && ! ( $b['user_id'] && (int) $b['user_id'] === get_current_user_id() ) ) {
			return null;
		}
		return $b;
	}

	/** The ride of a booking going one way: 'arrival' (airport to place) or 'departure' (place to airport); [] if none. */
	public static function leg( array $b, string $direction ): array {
		foreach ( (array) ( $b['legs'] ?? array() ) as $l ) {
			if ( $direction === $l['direction'] ) {
				return $l;
			}
		}
		return array();
	}

	/** A booking with its snapshot and legs, without any access check (server side only: emails, webhook, cron). */
	public static function find( string $number = '', int $id = 0, string $payment_intent = '' ): ?array {
		global $wpdb;
		$t = self::t( 'bookings' );
		if ( $id ) {
			$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		} elseif ( '' !== $payment_intent ) {
			$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE stripe_payment_intent = %s", $payment_intent ), ARRAY_A ); // phpcs:ignore
		} else {
			$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE number = %s", strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $number ) ) ), ARRAY_A ); // phpcs:ignore
		}
		if ( ! $b ) {
			return null;
		}
		$b['snap'] = json_decode( (string) $b['snapshot'], true ) ?: array();
		$b['legs'] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'booking_legs' ) . ' WHERE booking_id = %d ORDER BY id', (int) $b['id'] ), ARRAY_A );
		return $b;
	}

	/* The private key is also kept sealed (encrypted with the site's salt), so our emails can link to the booking. */
	private static function seal_key(): string {
		return hash( 'sha256', wp_salt( 'secure_auth' ), true );
	}

	public static function seal( string $key ): string {
		$iv = random_bytes( 16 );
		$ct = openssl_encrypt( $key, 'aes-256-cbc', self::seal_key(), OPENSSL_RAW_DATA, $iv );
		return false === $ct ? '' : base64_encode( $iv . $ct ); // phpcs:ignore
	}

	/** The booking's private key from its sealed copy, or '' (older bookings: a new key is made and saved). */
	public static function key_of( array $b ): string {
		$raw = base64_decode( (string) ( $b['snap']['key_enc'] ?? '' ), true ); // phpcs:ignore
		if ( $raw && strlen( $raw ) > 16 ) {
			$key = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::seal_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
			if ( is_string( $key ) && '' !== $key && hash_equals( (string) ( $b['snap']['key_hash'] ?? '' ), self::key_hash( $key ) ) ) {
				return $key;
			}
		}
		$key                     = wp_generate_password( 24, false );
		$b['snap']['key_hash']   = self::key_hash( $key );
		$b['snap']['key_enc']    = self::seal( $key );
		self::save_snapshot( (int) $b['id'], $b['snap'] );
		return $key;
	}

	/**
	 * Another booking by the same traveler for the same trip, for an unpaid one: the paid booking that replaced it
	 * ('paid'), or a newer unpaid try ('newer'). Same email or phone, same airport, first pickup within a day.
	 */
	public static function twin( array $b ): array {
		global $wpdb;
		$t     = self::t( 'bookings' );
		$l     = self::t( 'booking_legs' );
		$first = (string) ( $b['legs'][0]['pickup_at'] ?? $wpdb->get_var( $wpdb->prepare( "SELECT MIN(pickup_at) FROM {$l} WHERE booking_id = %d", (int) $b['id'] ) ) ); // phpcs:ignore
		$phone = preg_replace( '/\D/', '', (string) $b['phone'] );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT b.number, b.status, b.created_at, b.snapshot, (SELECT MIN(x.pickup_at) FROM {$l} x WHERE x.booking_id = b.id) first_pickup FROM {$t} b WHERE b.id <> %d AND b.status NOT IN ('cancelled','refunded') AND ( LOWER(b.email) = %s OR ( %s <> '' AND REPLACE(REPLACE(REPLACE(b.phone,' ',''),'+',''),'-','') = %s ) ) AND b.created_at >= DATE_SUB(%s, INTERVAL 30 DAY) ORDER BY b.created_at DESC LIMIT 20",
				(int) $b['id'],
				strtolower( (string) $b['email'] ),
				strlen( $phone ) >= 7 ? $phone : '',
				$phone,
				(string) $b['created_at']
			),
			ARRAY_A
		); // phpcs:ignore
		$iata  = (string) ( $b['snap']['iata'] ?? '' );
		$newer = null;
		foreach ( $rows as $r ) {
			$sn = json_decode( (string) $r['snapshot'], true ) ?: array();
			if ( (string) ( $sn['iata'] ?? '' ) !== $iata ) {
				continue;
			}
			if ( $first && $r['first_pickup'] && abs( strtotime( $r['first_pickup'] . ' UTC' ) - strtotime( $first . ' UTC' ) ) > DAY_IN_SECONDS ) {
				continue;
			}
			if ( 'held' !== $r['status'] ) {
				return array( 'kind' => 'paid', 'number' => $r['number'], 'status' => $r['status'] );
			}
			if ( ! $newer && $r['created_at'] > $b['created_at'] ) {
				$newer = array( 'kind' => 'newer', 'number' => $r['number'], 'status' => 'held' );
			}
		}
		return $newer ?: array();
	}

	public static function snapshot( int $id, array $snap ): void {
		self::save_snapshot( $id, $snap );
	}

	private static function save_snapshot( int $id, array $snap ): void {
		global $wpdb;
		// The currency a booking was charged in (ATC_Fx) is never lost by a save from an older copy of the booking.
		if ( ! isset( $snap['fx'] ) || ! isset( $snap['event'] ) ) {
			$old = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT snapshot FROM ' . self::t( 'bookings' ) . ' WHERE id = %d', $id ) ), true ); // phpcs:ignore
			foreach ( array( 'fx', 'event' ) as $k ) { // nor the group event it came through (ATC_Events)
				if ( ! isset( $snap[ $k ] ) && is_array( $old ) && isset( $old[ $k ] ) ) {
					$snap[ $k ] = $old[ $k ];
				}
			}
		}
		$wpdb->update( self::t( 'bookings' ), array( 'snapshot' => wp_json_encode( $snap ), 'updated_at' => self::now() ), array( 'id' => $id ) );
	}

	/* ---------- Clean input ---------- */

	private static function contact( array $in ) {
		$first = trim( sanitize_text_field( (string) ( $in['first_name'] ?? '' ) ) );
		$last  = trim( sanitize_text_field( (string) ( $in['last_name'] ?? '' ) ) );
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$pc    = explode( '|', (string) ( $in['phone_code'] ?? '' ) );
		$code  = preg_replace( '/[^0-9+]/', '', $pc[0] );
		$iso   = strtoupper( preg_replace( '/[^A-Za-z]/', '', $pc[1] ?? '' ) );
		$raw   = trim( (string) ( $in['phone'] ?? '' ) );
		$phone = preg_replace( '/[^0-9]/', '', $raw );
		// Typed in international form (+61…, 0061…): use it as typed, whatever the flag says.
		if ( '' !== $raw && ( '+' === $raw[0] || 0 === strpos( $phone, '00' ) ) ) {
			$phone = ltrim( $phone, '0' );
			$code  = '';
			$iso   = '';
			$phone = '+' . $phone;
		} elseif ( '+1' === $code && '' !== $phone && in_array( $phone[0], array( '0' ), true ) ) {
			// US/Canada numbers never start with 0: the traveler kept the default flag with a foreign number.
			return new WP_Error( 'atc_contact', 'That mobile number doesn’t look like a US or Canada number. Please pick your country code next to it (or type it with + and your country code).', array( 'status' => 400 ) );
		} elseif ( '' !== $code && '+1' !== $code && '+39' !== $code && '0' === ( $phone[0] ?? '' ) ) {
			$phone = ltrim( $phone, '0' ); // national trunk 0 (07… → +44 7…).
		}
		if ( '' === $first || '' === $last ) {
			return new WP_Error( 'atc_contact', 'Please type the lead traveler’s first and last name.', array( 'status' => 400 ) );
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'atc_contact', 'Please check the email: your confirmation goes there.', array( 'status' => 400 ) );
		}
		if ( strlen( $phone ) < 6 ) {
			return new WP_Error( 'atc_contact', 'Please type a mobile number your driver can reach on arrival day.', array( 'status' => 400 ) );
		}
		return array(
			'first_name' => mb_substr( $first, 0, 100 ),
			'last_name'  => mb_substr( $last, 0, 100 ),
			'email'      => mb_substr( $email, 0, 190 ),
			'phone'      => mb_substr( ( '' !== $code && '+' !== ( $phone[0] ?? '' ) ? ( '+' === $code[0] ? $code : '+' . $code ) . ' ' : '' ) . $phone, 0, 40 ),
			'whatsapp'   => ! empty( $in['whatsapp'] ),
			'country'    => strlen( $iso ) === 2 ? $iso : '',
		);
	}

	private static function utc( string $date, string $time, string $tz ): ?string {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! preg_match( '/^\d{1,2}:\d{2}$/', $time ) ) {
			return null;
		}
		try {
			$d = new DateTime( $date . ' ' . $time, new DateTimeZone( $tz ?: 'UTC' ) );
			$d->setTimezone( new DateTimeZone( 'UTC' ) );
			return $d->format( 'Y-m-d H:i:s' );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/* ---------- Start: contact details in, booking created ---------- */

	/**
	 * Create the booking (status held, not yet payable) from the search, the chosen vehicle and the contact.
	 *
	 * @return array|WP_Error {number, key}
	 */
	public static function start( array $in ) {
		global $wpdb;
		if ( empty( $in['_api'] ) && ! ATC_Partner::rate_ok( 'checkout_start', 30 ) ) { // API callers are limited by their key
			return new WP_Error( 'atc_slow', 'Too many attempts. Please wait a few minutes.', array( 'status' => 429 ) );
		}
		$q   = ATC_Search::parse( (array) ( $in['search'] ?? array() ) );
		$got = self::offer( $q, (int) ( $in['service'] ?? 0 ) );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$c = self::contact( $in );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$o      = $got['offer'];
		$s      = $got['search'];
		$key    = wp_generate_password( 24, false );
		$number = ATC_Codes::booking_number();
		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'bookings' ) . ' WHERE number = %s', $number ) ) ) {
			$number = ATC_Codes::booking_number();
		}
		$snap = array(
			'key_hash' => self::key_hash( $key ),
			'key_enc'  => self::seal( $key ),
			'search'   => $q,
			'site'     => wp_parse_url( home_url(), PHP_URL_HOST ),
			'iata'     => $s['airport']['iata'],
			'airport_id' => (int) $s['airport']['id'],
			'timezone' => $s['airport']['timezone'],
			'airport'  => $s['airport']['name'],
			'to'       => $s['destination']['label'],
			'from'     => ! empty( $s['p2p'] ) ? (string) ( $s['from']['label'] ?? $q['to'] ) : null,
			'p2p'      => ! empty( $s['p2p'] ),
			'zone'     => ! empty( $o['zone_id'] ) && (int) $o['zone_id'] !== (int) $s['destination']['zone_id'] ? (string) ( ATC_Catalog::zone( (int) $o['zone_id'] )['name'] ?? $s['destination']['zone'] ) : $s['destination']['zone'],
			'vehicle'  => $o['name'],
			'slug'     => $o['slug'],
			'units'    => ! empty( $o['units'] ) ? array_map( static fn( $u ) => array( 'service_id' => (int) $u['service_id'], 'name' => $u['name'], 'qty' => (int) $u['qty'] ), $o['units'] ) : null,
			'provider' => $o['provider'],
			'whatsapp' => $c['whatsapp'],
			'phone_country' => $c['country'],
			'step'     => 'contact',
			'visitor'  => ATC_Insights::visitor(),
			'from_country' => ATC_Insights::country(),
			'trail'    => ATC_Insights::trail(),
			'device'   => ATC_Insights::device(),
		);
		$total = (int) $o['retail'];
		if ( ! empty( $q['sid'] ) && ! ( is_user_logged_in() && current_user_can( 'atc_manage' ) ) ) {
			ATC_Insights::stage( (int) $q['sid'], 2 ); // filled in the details: the booking exists
		}
		$wpdb->insert(
			self::t( 'bookings' ),
			array(
				'number'       => $number,
				'status'       => 'held',
				'channel'      => 'web',
				'trip_type'    => 'round_trip' === $q['trip'] ? 'round_trip' : 'one_way',
				'user_id'      => get_current_user_id() ?: null,
				'first_name'   => $c['first_name'],
				'last_name'    => $c['last_name'],
				'email'        => $c['email'],
				'phone'        => $c['phone'],
				'adults'       => (int) $q['adults'],
				'children'     => (int) $q['children'],
				'lang'         => 'en',
				'currency'     => 'USD',
				'retail_cents' => $total,
				'total_cents'  => $total,
				'snapshot'     => wp_json_encode( $snap ),
				'service_code' => ATC_Codes::service_code( (int) ATC_Settings::get( 'service_code_length' ) ),
				'created_at'   => self::now(),
				'updated_at'   => self::now(),
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			return new WP_Error( 'atc_booking', 'We could not save your booking. Please try again.', array( 'status' => 500 ) );
		}
		self::write_legs( $id, $o, $s, $q, array() );
		ATC_Affiliates::attach( $id );
		ATC_Analytics::placed( self::find( '', $id ) );
		ATC_Install::log( 'booking', $id, 'started', array( 'service' => $o['service_id'], 'total' => $total ) );
		return array( 'number' => $number, 'key' => $key );
	}

	/** (Re)write the trip legs: arrival, and the return for a round trip. Money split half and half. */
	public static function write_legs( int $booking_id, array $o, array $s, array $q, array $d ): void {
		global $wpdb;
		$t   = self::t( 'booking_legs' );
		$tz  = (string) $s['airport']['timezone'];
		$air = (string) $s['airport']['name'];
		$to  = (string) ( $d['dropoff'] ?? $s['destination']['label'] );
		$wpdb->delete( $t, array( 'booking_id' => $booking_id ) );
		$dep  = static fn( string $from ) => array(
			'direction'      => 'departure',
			'pickup_at'      => self::utc( (string) ( $d['return_date'] ?? ( $q['return_date'] ?: $q['date'] ) ), (string) ( $d['return_pickup'] ?? '' ) ?: (string) ( $q['time'] ?: ATC_Search::DEFAULT_TIME ), $tz ),
			'flight_airline' => $d['return_airline'] ?? null,
			'flight_number'  => $d['return_flight'] ?? null,
			'flight_time'    => self::utc( (string) ( $d['return_date'] ?? ( $q['return_date'] ?: $q['date'] ) ), (string) ( $d['return_flight_time'] ?? '' ), $tz ),
			'from_place'     => (string) ( $d['return_from'] ?? $from ),
			'to_place'       => $air,
			'suitcases'      => (int) ( $d['suitcases'] ?? 0 ),
			'carry_ons'      => (int) ( $d['carry_ons'] ?? 0 ),
			'notes'          => $d['notes'] ?? null,
		);
		if ( 'p2p' === ( $q['mode'] ?? '' ) ) {
			// Hotel to hotel: one ride from the pickup (query.to) to the drop-off (destination), no airport.
			$leg               = $dep( (string) ( $s['from']['label'] ?? $q['to'] ) );
			$leg['from_place'] = (string) ( $s['from']['label'] ?? $q['to'] );
			$leg['to_place']   = (string) ( $s['destination']['label'] ?? $q['b_to'] );
			$leg['flight_time'] = null;
			$legs              = array( $leg );
		} elseif ( 'to_airport' === ( $q['dir'] ?? '' ) ) {
			$legs = array( $dep( $to ) );
		} else {
		$legs = array(
			array(
				'direction'      => 'arrival',
				'pickup_at'      => self::utc( (string) ( $d['landing_date'] ?? $q['date'] ), (string) ( $d['landing_time'] ?? ( $q['time'] ?: ATC_Search::DEFAULT_TIME ) ), $tz ),
				'flight_airline' => $d['airline'] ?? null,
				'flight_number'  => $d['flight'] ?? null,
				'flight_time'    => self::utc( (string) ( $d['landing_date'] ?? $q['date'] ), (string) ( $d['landing_time'] ?? $q['time'] ), $tz ),
				'from_place'     => $air,
				'to_place'       => $to,
				'suitcases'      => (int) ( $d['suitcases'] ?? 0 ),
				'carry_ons'      => (int) ( $d['carry_ons'] ?? 0 ),
				'notes'          => $d['notes'] ?? null,
			),
		);
		if ( 'round_trip' === $q['trip'] ) {
			$legs[] = $dep( $to );
		}
		}
		$n = count( $legs );
		// One set of rides per vehicle: a group in 3 minibuses is 3 rides each way, each with its own driver.
		$cars = array();
		if ( ! empty( $o['units'] ) ) {
			foreach ( $o['units'] as $u ) {
				for ( $k = 0; $k < (int) $u['qty']; $k++ ) {
					$cars[] = array( 'service_id' => (int) $u['service_id'], 'zone_id' => (int) ( $u['zone_id'] ?? 0 ), 'retail' => (int) $u['retail'], 'provider_cents' => (int) $u['provider_cents'] );
				}
			}
		} else {
			$cars[] = array( 'service_id' => (int) $o['service_id'], 'zone_id' => (int) ( $o['zone_id'] ?? 0 ), 'retail' => (int) $o['retail'], 'provider_cents' => (int) $o['provider_cents'] );
		}
		foreach ( $cars as $car ) {
			foreach ( $legs as $i => $l ) {
				$last = $i === $n - 1;
				$wpdb->insert(
					$t,
					$l + array(
						'booking_id'     => $booking_id,
						'service_id'     => $car['service_id'],
						'party_id'       => (int) $o['party_id'],
						'zone_id'        => ( $car['zone_id'] ?: (int) $s['destination']['zone_id'] ) ?: null,
						'retail_cents'   => $last ? $car['retail'] - intdiv( $car['retail'], $n ) * ( $n - 1 ) : intdiv( $car['retail'], $n ),
						'provider_cents' => $last ? $car['provider_cents'] - intdiv( $car['provider_cents'], $n ) * ( $n - 1 ) : intdiv( $car['provider_cents'], $n ),
						'status'         => 'held',
					)
				);
			}
		}
	}

	/* ---------- Details: flight and trip, then the payment ---------- */

	/** Car seats asked for where the provider has no priced seat extra: requested on the driver notes. */
	public static function seat_request( array $in ): array {
		// One free seat per booking: the dropdown (seat_kind), or the first of the old counters.
		$labels = array( 'infant' => 'infant seat', 'child' => 'child seat', 'booster' => 'booster seat' );
		$kind   = sanitize_key( (string) ( $in['seat_kind'] ?? '' ) );
		if ( ! isset( $labels[ $kind ] ) ) {
			$kind = '';
			foreach ( array_keys( $labels ) as $k ) {
				if ( (int) ( $in[ 'seat_' . $k ] ?? 0 ) > 0 ) {
					$kind = $k;
					break;
				}
			}
		}
		return '' === $kind ? array() : array( '1 ' . $labels[ $kind ] );
	}

	private static function notes_with_seats( array $in ): string {
		$notes = trim( preg_replace( '/^CAR SEATS REQUESTED:[^\n]*\n?/', '', sanitize_textarea_field( (string) ( $in['notes'] ?? '' ) ) ) );
		$seats = self::seat_request( $in );
		if ( $seats ) {
			$notes = 'CAR SEATS REQUESTED: ' . implode( ', ', $seats ) . '.' . ( '' !== $notes ? "\n" . $notes : '' );
		}
		return mb_substr( $notes, 0, 1000 );
	}

	private static function details( array $in, array $q ) {
		$s   = static fn( $k ) => trim( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) );
		if ( 'to_airport' === ( $q['dir'] ?? '' ) ) {
			// Hotel to airport: one ride, picked up at the hotel; the flight is optional.
			$d = array(
				'return_date'        => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'return_date' ) ) ? $s( 'return_date' ) : $q['date'],
				'return_pickup'      => preg_match( '/^\d{1,2}:\d{2}$/', $s( 'return_pickup' ) ) ? $s( 'return_pickup' ) : '',
				'return_flight_time' => preg_match( '/^\d{1,2}:\d{2}$/', $s( 'return_flight_time' ) ) ? $s( 'return_flight_time' ) : '',
				'return_airline'     => mb_substr( $s( 'return_airline' ), 0, 100 ) ?: null,
				'return_flight'      => mb_substr( strtoupper( preg_replace( '/\s+/', '', $s( 'return_flight' ) ) ), 0, 20 ) ?: null,
				'hotel_name'         => mb_substr( $s( 'hotel_name' ), 0, 100 ),
				'suitcases'          => max( 0, min( 60, (int) ( $in['suitcases'] ?? 0 ) ) ),
				'carry_ons'          => max( 0, min( 60, (int) ( $in['carry_ons'] ?? 0 ) ) ),
				'notes'              => self::notes_with_seats( $in ),
				'domestic'           => ! empty( $in['domestic'] ),
			);
			if ( '' === (string) $d['return_date'] || '' === $d['return_pickup'] ) {
				return new WP_Error( 'atc_pickup', 'Pick the date and the time your driver picks you up.', array( 'status' => 400 ) );
			}
			return $d;
		}
		$no  = ! empty( $in['no_flight'] );
		$d   = array(
			'no_flight'    => $no,
			'airline'      => $no ? null : mb_substr( $s( 'airline' ), 0, 100 ),
			'flight'       => $no ? null : mb_substr( strtoupper( preg_replace( '/\s+/', '', $s( 'flight' ) ) ), 0, 20 ),
			'landing_date' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'landing_date' ) ) ? $s( 'landing_date' ) : $q['date'],
			'landing_time' => preg_match( '/^\d{1,2}:\d{2}$/', $s( 'landing_time' ) ) ? $s( 'landing_time' ) : $q['time'],
			'dropoff'      => mb_substr( $s( 'dropoff' ), 0, 255 ),
			'hotel_name'   => mb_substr( $s( 'hotel_name' ), 0, 100 ),
			'suitcases'    => max( 0, min( 60, (int) ( $in['suitcases'] ?? 0 ) ) ),
			'carry_ons'    => max( 0, min( 60, (int) ( $in['carry_ons'] ?? 0 ) ) ),
			'notes'        => self::notes_with_seats( $in ),
			'domestic'     => ! empty( $in['domestic'] ),
		);
		if ( ! $no && ( '' === (string) $d['flight'] ) ) {
			return new WP_Error( 'atc_flight', 'Type your flight number, or tick “I don’t have my flight yet”.', array( 'status' => 400 ) );
		}
		if ( '' === (string) $d['landing_time'] ) {
			return new WP_Error( 'atc_flight', 'Type your landing time so your driver is there on time.', array( 'status' => 400 ) );
		}
		if ( 'round_trip' === $q['trip'] ) {
			$d['return_date']        = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $s( 'return_date' ) ) ? $s( 'return_date' ) : $q['return_date'];
			$d['return_airline']     = mb_substr( $s( 'return_airline' ), 0, 100 ) ?: null;
			$d['return_flight']      = mb_substr( strtoupper( preg_replace( '/\s+/', '', $s( 'return_flight' ) ) ), 0, 20 ) ?: null;
			$d['return_flight_time'] = preg_match( '/^\d{1,2}:\d{2}$/', $s( 'return_flight_time' ) ) ? $s( 'return_flight_time' ) : '';
			$d['return_pickup']      = preg_match( '/^\d{1,2}:\d{2}$/', $s( 'return_pickup' ) ) ? $s( 'return_pickup' ) : '';
			$d['return_from']        = mb_substr( $s( 'return_from' ), 0, 255 );
			if ( '' === (string) $d['return_date'] || '' === $d['return_pickup'] ) {
				return new WP_Error( 'atc_return', 'Pick the return date and the hotel pickup time.', array( 'status' => 400 ) );
			}
			if ( strtotime( $d['return_date'] ) < strtotime( $d['landing_date'] ) ) {
				return new WP_Error( 'atc_return', 'The return date is before your arrival.', array( 'status' => 400 ) );
			}
		}
		if ( '' === $d['dropoff'] ) {
			unset( $d['dropoff'] );
		}
		return $d;
	}

	/**
	 * Save the trip details, check the price again, hold the booking for 15 minutes and prepare the payment.
	 *
	 * @return array|WP_Error {pay_url}
	 */
	public static function details_save( string $number, string $key, array $in ) {
		global $wpdb;
		$b = self::load( $number, $key );
		if ( ! $b ) {
			return new WP_Error( 'atc_not_found', 'We could not find that booking. Please start again.', array( 'status' => 404 ) );
		}
		if ( 'held' !== $b['status'] ) {
			return new WP_Error( 'atc_done', 'This booking is already paid.', array( 'status' => 409 ) );
		}
		$snap = $b['snap'];
		$q    = ATC_Search::parse( (array) $snap['search'] );
		$c    = self::contact( $in );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$d = self::details( $in, $q );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		// The landing time the traveler typed is the real pickup time: check notice and price against it.
		if ( 'to_airport' === ( $q['dir'] ?? '' ) ) {
			$q['date'] = $d['return_date'];
			$q['time'] = $d['return_pickup'];
		} else {
			$q['date'] = $d['landing_date'];
			$q['time'] = $d['landing_time'];
		}
		if ( 'round_trip' === $q['trip'] ) {
			$q['return_date'] = $d['return_date'];
		}
		$got     = self::priced( $b, $q );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$o = $got['offer'];
		// Luggage over what the vehicle takes blocks the booking: the provider set these limits.
		$max_bags  = (int) ( $o['max_bags'] ?? 0 );
		$max_carry = isset( $o['max_carry_ons'] ) && null !== $o['max_carry_ons'] ? (int) $o['max_carry_ons'] : (int) ( $o['max_passengers'] ?? 0 );
		if ( ( $max_bags > 0 && (int) $d['suitcases'] > $max_bags ) || ( $max_carry > 0 && (int) $d['carry_ons'] > $max_carry ) ) {
			return new WP_Error( 'atc_luggage', sprintf( 'This vehicle takes up to %1$d suitcases and %2$d carry-ons. Go back to step 1 and pick a larger vehicle so all your luggage fits, or contact our team (WhatsApp +1 786 943 8732) and we will find the right vehicle for you.', $max_bags, $max_carry ), array( 'status' => 400 ) );
		}
		self::write_legs( (int) $b['id'], $o, $got['search'], $q, $d );
		$snap['search']   = $q;
		$snap['details']  = $d;
		$snap['seat_request'] = self::seat_request( $in );
		$snap['whatsapp'] = $c['whatsapp'];
		$snap['phone_country'] = $c['country'];
		$snap['step']     = 'payment';
		$snap['lang']     = class_exists( 'ATC_I18n' ) ? ATC_I18n::lang() : ''; // '' = English; traveler emails use it.
		$wpdb->update(
			self::t( 'bookings' ),
			array(
				'first_name'      => $c['first_name'],
				'last_name'       => $c['last_name'],
				'email'           => $c['email'],
				'phone'           => $c['phone'],
				'retail_cents'    => (int) $o['retail'],
				'total_cents'     => (int) $o['retail'],
				'hold_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 60 * self::HOLD_MINUTES ),
				'snapshot'        => wp_json_encode( $snap ),
				'updated_at'      => self::now(),
			),
			array( 'id' => (int) $b['id'] )
		);
		// Extras picked on this step (extra_<id> => qty), priced from the provider's offer.
		$picked = array();
		foreach ( $in as $k => $v ) {
			if ( preg_match( '/^extra_(\d+)$/', (string) $k, $m ) ) {
				$picked[ (int) $m[1] ] = (int) $v;
			}
		}
		ATC_Extras::save_choice( self::find( '', (int) $b['id'] ), $picked );
		ATC_Extras::refresh_totals( (int) $b['id'] );
		ATC_Coupons::reapply( (int) $b['id'] );
		ATC_Install::log( 'booking', (int) $b['id'], 'details_saved' );
		// A code typed on this step: applied now, so the payment page opens with the right total.
		$code = trim( (string) ( $in['coupon'] ?? '' ) );
		$had  = (string) ( $b['coupon_code'] ?? '' );
		if ( '' !== $code && strtoupper( $code ) !== $had ) {
			$res = ATC_Coupons::apply( $b['number'], $key, $code );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'atc_coupon', 'Discount code: ' . $res->get_error_message() . ' Remove it or try another to continue.', array( 'status' => 400 ) );
			}
		} elseif ( '' === $code && '' !== $had ) {
			ATC_Coupons::apply( $b['number'], $key, '' );
		}
		return array( 'pay_url' => self::pay_url( $b['number'], $key ) );
	}

	/**
	 * Hold the booking again when the 15 minutes ran out on the payment page: check the vehicle is still
	 * offered and take today's price for it.
	 *
	 * @return array|WP_Error the booking, loaded again.
	 */
	public static function rehold( array $b, string $key ) {
		global $wpdb;
		$q   = ATC_Search::parse( (array) ( $b['snap']['search'] ?? array() ) );
		$got = self::priced( $b, $q );
		if ( is_wp_error( $got ) ) {
			return $got;
		}
		$o = $got['offer'];
		if ( (int) $o['retail'] !== array_sum( array_map( static fn( $l ) => (int) $l['retail_cents'], $b['legs'] ) ) ) {
			self::write_legs( (int) $b['id'], $o, $got['search'], $q, (array) ( $b['snap']['details'] ?? array() ) );
		}
		$wpdb->update(
			self::t( 'bookings' ),
			array( 'retail_cents' => (int) $o['retail'], 'total_cents' => (int) $o['retail'], 'hold_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 60 * self::HOLD_MINUTES ), 'updated_at' => self::now() ),
			array( 'id' => (int) $b['id'] )
		);
		ATC_Extras::refresh_totals( (int) $b['id'] );
		ATC_Coupons::reapply( (int) $b['id'] );
		return self::load( $b['number'], $key );
	}

	/** Seconds left on the hold (0 when it ran out). */
	public static function hold_left( array $b ): int {
		return empty( $b['hold_expires_at'] ) ? 0 : max( 0, strtotime( $b['hold_expires_at'] . ' UTC' ) - time() );
	}

	/** The provider's name: from the ride itself (it can change), else the snapshot. */
	public static function provider_name( array $b ): string {
		$p = self::provider( $b );
		if ( $p ) {
			return (string) $p['name'];
		}
		$s = (string) ( $b['snap']['provider'] ?? '' );
		return is_numeric( $s ) ? '' : $s;
	}

	/**
	 * Bookings started before 0.25.6 kept the provider's pay (in cents) where its name belongs. Put the name
	 * back, once.
	 */
	public static function repair_provider_names(): void {
		if ( get_option( 'atc_fix_provider_names' ) ) {
			return;
		}
		update_option( 'atc_fix_provider_names', 1, false );
		global $wpdb;
		$t   = self::t( 'bookings' );
		$ids = $wpdb->get_col( "SELECT id FROM {$t} WHERE JSON_VALID(snapshot) AND JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.provider')) REGEXP '^[0-9]+$'" ); // phpcs:ignore
		foreach ( $ids as $id ) {
			$b = self::find( '', (int) $id );
			$n = $b ? self::provider_name( $b ) : '';
			if ( $b && '' !== $n ) {
				$b['snap']['provider'] = $n;
				$wpdb->update( $t, array( 'snapshot' => wp_json_encode( $b['snap'] ) ), array( 'id' => (int) $id ) );
			}
		}
	}

	/** The provider of a booking, for the confirmation card. */
	public static function provider( array $b ): ?array {
		global $wpdb;
		$pid = (int) ( $b['legs'][0]['party_id'] ?? 0 );
		if ( ATC_Estimates::is( $pid ) ) {
			return null; // estimated price: the real provider is not chosen yet
		}
		return $pid ? $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, phone, email, rating_avg, rating_count FROM ' . self::t( 'parties' ) . ' WHERE id = %d', $pid ), ARRAY_A ) : null;
	}

	public static function pay_url( string $number, string $key ): string {
		return add_query_arg( array( 'b' => $number, 'k' => $key ), home_url( '/checkout/pay/' ) );
	}

	public static function reservation_url( string $number, string $key ): string {
		return add_query_arg( array( 'k' => $key ), home_url( '/reservation/' . $number . '/' ) );
	}

	/* ---------- Stripe ---------- */

	public static function stripe( string $method, string $path, array $body = array() ) {
		$secret = ATC_Settings::stripe_secret();
		if ( '' === $secret ) {
			return new WP_Error( 'atc_stripe', 'Payments are not set up yet.', array( 'status' => 503 ) );
		}
		$res = wp_remote_request(
			'https://api.stripe.com/v1/' . ltrim( $path, '/' ),
			array(
				'method'  => $method,
				'timeout' => 20,
				'headers' => array(
					'Authorization'  => 'Bearer ' . $secret,
					'Stripe-Version' => '2024-06-20',
				),
				'body'    => $body ? $body : null,
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'atc_stripe', 'We could not reach the payment service. Please try again.', array( 'status' => 502 ) );
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( wp_remote_retrieve_response_code( $res ) >= 400 ) {
			ATC_Install::log( 'stripe', 0, 'error', array( 'path' => $path, 'error' => $data['error']['message'] ?? 'unknown' ) );
			return new WP_Error( 'atc_stripe', $data['error']['message'] ?? 'The payment service refused the request.', array( 'status' => 502 ) );
		}
		return $data;
	}

	/**
	 * The PaymentIntent for a held booking: created once, its amount kept in step with the booking.
	 *
	 * @return array|WP_Error Stripe PaymentIntent.
	 */
	public static function payment_intent( array $b, ?string $cur = null ) {
		global $wpdb;
		// The traveler's currency (EUR, GBP, CAD…): converted here, everything else stays in USD (ATC_Fx).
		$fx     = ATC_Fx::lock( $b, $cur );
		$b['snap']['fx'] = $fx;
		$amount = (int) $fx['minor'];
		$body   = array(
			'amount'      => $amount,
			'currency'    => strtolower( $fx['cur'] ),
			'description' => 'Airport transfer ' . $b['number'] . ' · ' . ( $b['snap']['vehicle'] ?? '' ),
			'receipt_email' => $b['email'],
			'metadata'    => array( 'booking' => $b['number'], 'booking_id' => (int) $b['id'], 'site' => (string) ( $b['snap']['site'] ?? '' ) ),
		);
		if ( ! empty( $b['stripe_payment_intent'] ) ) {
			$pi = self::stripe( 'GET', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) );
			if ( ! is_wp_error( $pi ) && in_array( $pi['status'], array( 'requires_payment_method', 'requires_confirmation', 'requires_action' ), true ) ) {
				if ( (int) $pi['amount'] !== $amount || strtolower( (string) $pi['currency'] ) !== $body['currency'] ) {
					$pi = self::stripe( 'POST', 'payment_intents/' . rawurlencode( $pi['id'] ), array( 'amount' => $amount, 'currency' => $body['currency'] ) );
				}
				return $pi;
			}
			if ( ! is_wp_error( $pi ) && in_array( $pi['status'], array( 'succeeded', 'processing', 'requires_capture' ), true ) ) {
				return $pi;
			}
		}
		$body['automatic_payment_methods'] = array( 'enabled' => 'true' );
		// Stripe Link: switch it off in the Stripe Dashboard (Settings → Payment methods). Stripe refuses 'link' in excluded_payment_method_types (broke every payment on 9–10 Dec 2026).
		// Estimated price: only hold the card; it is charged when our team gives the ride to a provider.
		if ( ATC_Estimates::is_booking( $b ) && empty( $b['snap']['quote_booking'] ) ) {
			$body['capture_method']       = 'manual';
			$body['metadata']['estimate'] = '1';
		} elseif ( class_exists( 'ATC_Cash' ) && ATC_Cash::chosen( $b ) && ATC_Cash::eligible( $b ) ) {
			// Cash to the driver: the card is only held as a guarantee.
			$body['capture_method']   = 'manual';
			$body['metadata']['cash'] = '1';
		}
		$pi = self::stripe( 'POST', 'payment_intents', $body );
		if ( ! is_wp_error( $pi ) ) {
			$wpdb->update( self::t( 'bookings' ), array( 'stripe_payment_intent' => $pi['id'] ), array( 'id' => (int) $b['id'] ) );
		}
		return $pi;
	}

	/** Back from Stripe (or the webhook later): if the payment succeeded, confirm the booking once. */
	public static function sync_payment( array $b ): string {
		if ( 'held' !== $b['status'] || empty( $b['stripe_payment_intent'] ) ) {
			return $b['status'];
		}
		$pi = self::stripe( 'GET', 'payment_intents/' . rawurlencode( $b['stripe_payment_intent'] ) . '?expand[]=latest_charge.balance_transaction' );
		if ( is_wp_error( $pi ) ) {
			return 'held';
		}
		if ( 'succeeded' === $pi['status'] && (int) $pi['amount_received'] >= ATC_Fx::charge_total( $b ) ) {
			self::mark_paid( $b, $pi );
			return 'confirmed';
		}
		// The card is held (estimated price): the booking stands, the charge comes later.
		if ( 'requires_capture' === $pi['status'] && (int) ( $pi['amount_capturable'] ?? 0 ) >= ATC_Fx::charge_total( $b ) ) {
			self::mark_paid( $b, $pi );
			return 'confirmed';
		}
		return 'processing' === $pi['status'] ? 'processing' : 'held';
	}

	/**
	 * Confirm a paid booking: status, legs waiting for the provider, the money lines (provider pending until
	 * the trip is completed, our share), and the card shown on the confirmation. Safe to call twice.
	 */
	public static function mark_paid( array $b, array $pi ): void {
		global $wpdb;
		$t = self::t( 'bookings' );
		// Only the first caller moves held → confirmed.
		$done = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'confirmed', hold_expires_at = NULL, updated_at = %s WHERE id = %d AND status = 'held'", self::now(), (int) $b['id'] ) ); // phpcs:ignore
		if ( ! $done ) {
			return;
		}
		$wpdb->update( self::t( 'booking_legs' ), array( 'status' => 'new' ), array( 'booking_id' => (int) $b['id'] ) );
		$card = $pi['latest_charge']['payment_method_details']['card'] ?? null;
		$snap = $b['snap'];
		unset( $snap['step'] );
		$snap['payment'] = 'paid';
		$cash = false;
		if ( 'requires_capture' === ( $pi['status'] ?? '' ) ) {
			// Held, not charged: Stripe says until when we can charge it (about 7 days).
			$cash               = ! empty( $snap['cash'] ) && '1' === (string) ( $pi['metadata']['cash'] ?? '' );
			$snap['payment']    = $cash ? 'cash_hold' : 'authorized';
			if ( ! $cash ) {
				$snap['estimate'] = true;
			}
			$before             = (int) ( $pi['latest_charge']['payment_method_details']['card']['capture_before'] ?? 0 );
			$snap['hold_until'] = $before ?: time() + 6 * DAY_IN_SECONDS;
		}
		$snap['method']  = $card ? 'card' : (string) ( $pi['payment_method_types'][0] ?? 'card' );
		$snap['card']    = $card ? array( 'brand' => $card['brand'] ?? '', 'last4' => $card['last4'] ?? '' ) : null;
		$snap['paid_at'] = self::now();
		// Stripe's fee, for the money report (comes out of our share).
		$bt = $pi['latest_charge']['balance_transaction'] ?? null;
		if ( is_array( $bt ) ) {
			$snap['stripe_fee'] = (int) ( $bt['fee'] ?? 0 );
			$snap['stripe_net'] = (int) ( $bt['net'] ?? 0 );
		}
		self::save_snapshot( (int) $b['id'], $snap );

		$l     = self::t( 'ledger' );
		$month = null;
		$prov  = 0;
		foreach ( $b['legs'] as $leg ) {
			$month = $leg['pickup_at'] ? substr( $leg['pickup_at'], 0, 7 ) : null;
			$prov += (int) $leg['provider_cents'];
			// Cash: the driver collects the whole price, so no payout; the provider owes us our share.
			$wpdb->insert( $l, array( 'booking_id' => (int) $b['id'], 'leg_id' => (int) $leg['id'], 'party_id' => (int) $leg['party_id'], 'role' => 'provider', 'amount_cents' => (int) $leg['provider_cents'], 'currency' => 'USD', 'status' => $cash ? 'cash' : 'pending', 'note' => $cash ? 'Paid in cash to the driver' : null, 'service_month' => $month, 'created_at' => self::now(), 'updated_at' => self::now() ) );
		}
		$b   = self::find( '', (int) $b['id'] );
		ATC_Coupons::used( $b );
		$prov += ATC_Extras::on_paid( $b );
		$aff = ATC_Affiliates::on_paid( $b );
		$wpdb->insert( $l, array( 'booking_id' => (int) $b['id'], 'party_id' => null, 'role' => 'platform', 'amount_cents' => (int) $b['total_cents'] - $prov - $aff, 'currency' => 'USD', 'status' => 'pending', 'service_month' => $month, 'note' => $cash ? 'Cash booking: the provider owes us this' : 'Before Stripe fees', 'created_at' => self::now(), 'updated_at' => self::now() ) );
		ATC_Install::log( 'booking', (int) $b['id'], 'cash_hold' === $snap['payment'] ? 'cash_hold' : ( 'authorized' === $snap['payment'] ? 'card_held' : 'paid' ), array( 'amount' => (int) ( $pi['amount_received'] ?: ( $pi['amount_capturable'] ?? 0 ) ), 'payment_intent' => $pi['id'] ) );
		do_action( 'atc_booking_confirmed', (int) $b['id'] );
	}

	/* ---------- Stripe webhook ---------- */

	/**
	 * Stripe tells us about payments even when the traveler closes the page before coming back:
	 * payment_intent.succeeded confirms the booking; charge.refunded (a refund made in Stripe) cancels it.
	 */
	public static function webhook( string $payload, string $signature ) {
		$secret = ATC_Settings::webhook_secret();
		if ( '' === $secret ) {
			return new WP_Error( 'atc_webhook', 'Webhook secret not set.', array( 'status' => 503 ) );
		}
		$parts = array();
		foreach ( explode( ',', $signature ) as $kv ) {
			$kv = explode( '=', trim( $kv ), 2 );
			if ( 2 === count( $kv ) ) {
				$parts[ $kv[0] ][] = $kv[1];
			}
		}
		$ts = (int) ( $parts['t'][0] ?? 0 );
		$ok = false;
		foreach ( (array) ( $parts['v1'] ?? array() ) as $sig ) {
			if ( hash_equals( hash_hmac( 'sha256', $ts . '.' . $payload, $secret ), $sig ) ) {
				$ok = true;
			}
		}
		if ( ! $ok || abs( time() - $ts ) > 600 ) {
			return new WP_Error( 'atc_webhook', 'Bad signature.', array( 'status' => 400 ) );
		}
		$event = json_decode( $payload, true );
		$obj   = $event['data']['object'] ?? array();
		switch ( $event['type'] ?? '' ) {
			case 'payment_intent.amount_capturable_updated':
				// An estimated-price booking: the card is held.
				$b = self::find( '', 0, (string) ( $obj['id'] ?? '' ) );
				if ( $b && 'held' === $b['status'] ) {
					self::sync_payment( $b );
				}
				break;
			case 'payment_intent.succeeded':
				if ( 'rebook' === ( $obj['metadata']['kind'] ?? '' ) ) {
					$b = self::find( '', (int) ( $obj['metadata']['booking_id'] ?? 0 ) );
					if ( $b ) {
						ATC_Rebook::mark_paid( $b, (string) ( $obj['metadata']['rebook'] ?? '' ), (string) $obj['id'], (int) ( $obj['amount_received'] ?? 0 ) );
					}
					break;
				}
				if ( 'extra' === ( $obj['metadata']['kind'] ?? '' ) ) {
					$b = self::find( '', (int) ( $obj['metadata']['booking_id'] ?? 0 ) );
					if ( $b ) {
						ATC_Charges::mark_paid( $b, (string) ( $obj['metadata']['charge'] ?? '' ), (string) $obj['id'], (int) ( $obj['amount_received'] ?? 0 ) );
					}
					break;
				}
				$b = self::find( '', 0, (string) ( $obj['id'] ?? '' ) );
				if ( $b && 'held' === $b['status'] ) {
					self::sync_payment( $b );
				}
				break;
			case 'charge.dispute.created':
			case 'charge.dispute.closed':
				ATC_Tickets::stripe_dispute( (string) $event['type'], (array) $obj );
				break;
			case 'charge.refunded':
				$b = self::find( '', 0, (string) ( $obj['payment_intent'] ?? '' ) );
				if ( $b ) {
					ATC_Analytics::refunded( $b, (string) $obj['payment_intent'], ATC_Fx::to_usd( $b, (string) $obj['payment_intent'], (int) ( $obj['amount_refunded'] ?? 0 ) ) );
					$b = self::find( '', (int) $b['id'] );
				}
				if ( $b && 'confirmed' === $b['status'] && ! empty( $obj['refunded'] ) ) {
					ATC_Manage::cancelled( $b, 'Refunded in Stripe' );
				}
				break;
		}
		return array( 'received' => true );
	}
}
