<?php
/**
 * Price rules on top of a provider's price list: a night surcharge (pickups between two times, e.g. 22:00–06:00)
 * and date surcharges (holidays, high season: from one date to another). Each rule is a percentage and/or a fixed
 * amount, for every vehicle category or one. Times and dates are the airport's local time.
 *
 * The traveler price and the provider's share go up by the same proportion, so our commission stays the same.
 * Search shows the higher price; checkout charges it; the label goes on the booking.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Surcharges {

	const MAX_PERCENT = 100;

	private static function t(): string {
		return ATC_Schema::table( 'surcharges' );
	}

	/** A provider's rules, for the portal and Control. */
	public static function list( int $party_id ): array {
		global $wpdb;
		$types = array();
		foreach ( ATC_Catalog::vehicle_types() as $v ) {
			$types[ (int) $v['id'] ] = $v['name'];
		}
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t() . ' WHERE party_id = %d AND ( date_to IS NULL OR date_to >= %s ) ORDER BY kind, date_from, time_from', $party_id, gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		return array_map(
			static function ( $r ) use ( $types ) {
				$when = 'night' === $r['kind'] ? 'Every day, pickups from ' . $r['time_from'] . ' to ' . $r['time_to'] : 'Pickups from ' . $r['date_from'] . ' to ' . $r['date_to'];
				$amt  = array_filter( array( (int) $r['percent'] ? '+' . (int) $r['percent'] . '%' : '', (int) $r['fixed_cents'] ? '+USD ' . number_format( $r['fixed_cents'] / 100, 2 ) : '' ) );
				return array(
					'id'       => (int) $r['id'],
					'kind'     => $r['kind'],
					'label'    => (string) $r['label'],
					'when'     => $when,
					'amount'   => implode( ' and ', $amt ),
					'category' => $r['vehicle_type_id'] ? ( $types[ (int) $r['vehicle_type_id'] ] ?? 'One category' ) : 'All categories',
				);
			},
			$rows
		);
	}

	public static function add( int $party_id, array $in ) {
		global $wpdb;
		$kind  = 'night' === ( $in['kind'] ?? '' ) ? 'night' : 'dates';
		$pct   = max( 0, min( self::MAX_PERCENT, (int) ( $in['percent'] ?? 0 ) ) );
		$fixed = max( 0, (int) round( (float) ( $in['fixed'] ?? 0 ) * 100 ) );
		if ( ! $pct && ! $fixed ) {
			return new WP_Error( 'atc_surcharge', 'Type a percentage or an amount.', array( 'status' => 400 ) );
		}
		$row = array( 'party_id' => $party_id, 'kind' => $kind, 'percent' => $pct, 'fixed_cents' => $fixed, 'created_at' => gmdate( 'Y-m-d H:i:s' ) );
		if ( 'night' === $kind ) {
			$from = (string) ( $in['time_from'] ?? '' );
			$to   = (string) ( $in['time_to'] ?? '' );
			if ( ! preg_match( '/^\d{2}:\d{2}$/', $from ) || ! preg_match( '/^\d{2}:\d{2}$/', $to ) || $from === $to ) {
				return new WP_Error( 'atc_surcharge', 'Pick a start and an end time.', array( 'status' => 400 ) );
			}
			$row['time_from'] = $from;
			$row['time_to']   = $to;
			$row['label']     = mb_substr( sanitize_text_field( (string) ( $in['label'] ?? '' ) ), 0, 80 ) ?: 'Night surcharge';
		} else {
			$from = (string) ( $in['date_from'] ?? '' );
			$to   = (string) ( $in['date_to'] ?? '' );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) || $to < $from ) {
				return new WP_Error( 'atc_surcharge', 'Pick a start date and an end date (the end on or after the start).', array( 'status' => 400 ) );
			}
			if ( strtotime( $to ) - strtotime( $from ) > 366 * DAY_IN_SECONDS ) {
				return new WP_Error( 'atc_surcharge', 'A date rule can last up to one year.', array( 'status' => 400 ) );
			}
			$row['date_from'] = $from;
			$row['date_to']   = $to;
			$row['label']     = mb_substr( sanitize_text_field( (string) ( $in['label'] ?? '' ) ), 0, 80 ) ?: 'High season';
		}
		$type = (int) ( $in['vehicle_type_id'] ?? 0 );
		if ( $type && in_array( $type, array_map( static fn( $v ) => (int) $v['id'], ATC_Catalog::vehicle_types() ), true ) ) {
			$row['vehicle_type_id'] = $type;
		}
		$wpdb->insert( self::t(), $row );
		ATC_Install::log( 'party', $party_id, 'surcharge_added', $row );
		return self::list( $party_id );
	}

	public static function delete( int $party_id, int $id ) {
		global $wpdb;
		if ( ! $wpdb->delete( self::t(), array( 'id' => $id, 'party_id' => $party_id ) ) ) {
			return new WP_Error( 'atc_not_found', 'Rule not found.', array( 'status' => 404 ) );
		}
		ATC_Install::log( 'party', $party_id, 'surcharge_removed', array( 'id' => $id ) );
		return self::list( $party_id );
	}

	/** Rules of these providers, loaded once per search: party_id => rows. */
	public static function for_parties( array $party_ids ): array {
		static $memo = array();
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $party_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$key = implode( ',', $ids );
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		global $wpdb;
		$out = array();
		foreach ( (array) $wpdb->get_results( 'SELECT * FROM ' . self::t() . " WHERE party_id IN ({$key})", ARRAY_A ) as $r ) { // phpcs:ignore
			$out[ (int) $r['party_id'] ][] = $r;
		}
		return $memo[ $key ] = $out;
	}

	/**
	 * The extra for one offer: [ retail_extra_cents, provider_extra_cents, labels ].
	 * $local is the pickup in the airport's time ('Y-m-d H:i'); a night rule on a round trip counts once (one leg).
	 */
	public static function extra( array $rules, int $type_id, string $local, int $retail, int $provider, bool $round_trip ): array {
		if ( ! $rules || '' === $local || $retail <= 0 ) {
			return array( 0, 0, array() );
		}
		$date  = substr( $local, 0, 10 );
		$time  = substr( $local, 11, 5 );
		$pct   = 0;
		$fixed = 0;
		$night_pct = 0;
		$labels = array();
		foreach ( $rules as $r ) {
			if ( $r['vehicle_type_id'] && (int) $r['vehicle_type_id'] !== $type_id ) {
				continue;
			}
			if ( 'night' === $r['kind'] ) {
				$from = (string) $r['time_from'];
				$to   = (string) $r['time_to'];
				$in   = $from < $to ? ( $time >= $from && $time < $to ) : ( $time >= $from || $time < $to );
				if ( ! $in ) {
					continue;
				}
				$night_pct += (int) $r['percent'];
			} else {
				if ( $date < (string) $r['date_from'] || $date > (string) $r['date_to'] ) {
					continue;
				}
				$pct += (int) $r['percent'];
			}
			$fixed   += (int) $r['fixed_cents'];
			$labels[] = (string) $r['label'];
		}
		if ( ! $labels ) {
			return array( 0, 0, array() );
		}
		$base_night = $round_trip ? intdiv( $retail, 2 ) : $retail;
		$extra      = (int) round( $retail * min( self::MAX_PERCENT, $pct ) / 100 + $base_night * min( self::MAX_PERCENT, $night_pct ) / 100 ) + $fixed;
		$prov_extra = (int) round( $extra * ( $provider > 0 ? $provider / $retail : 0.75 ) );
		return array( $extra, $prov_extra, array_values( array_unique( $labels ) ) );
	}

	/** Local pickup ('Y-m-d H:i') from a UTC time and an airport time zone; '' when unknown. */
	public static function local( ?string $utc, string $tz ): string {
		if ( ! $utc ) {
			return '';
		}
		try {
			return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( new DateTimeZone( $tz ?: 'UTC' ) )->format( 'Y-m-d H:i' );
		} catch ( Exception $e ) {
			return '';
		}
	}
}
