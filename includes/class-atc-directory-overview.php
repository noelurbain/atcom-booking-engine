<?php
/**
 * Control → Directory (Noel, 3 Dec 2026): every company listed in our directory on one page, with where we are
 * with each one: only listed, invited to claim, signed up, live, selling, with bookings, and whether its website
 * links back to us. Booking platforms (price reference only) are left out.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Directory_Overview {

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	public static function data(): array {
		global $wpdb;
		$posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_status, post_date FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','pending') ORDER BY post_title", ATC_Directory::PT ), ARRAY_A ); // phpcs:ignore
		$ids   = array_map( 'intval', array_column( $posts, 'ID' ) );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
		}

		// Providers (signed-up companies) by party id.
		$parties = array();
		foreach ( (array) $wpdb->get_results( "SELECT id, name, email, status, country, website, home_airport_id, created_at, agreement_accepted_at FROM " . self::t( 'parties' ) . " WHERE type = 'provider'", ARRAY_A ) as $p ) { // phpcs:ignore
			$parties[ (int) $p['id'] ] = $p;
		}
		// Live prices per provider (live services only) and the airports they sell at.
		$priced = array();
		$sells  = array();
		foreach ( (array) $wpdb->get_results( 'SELECT s.party_id, s.airport_id, COUNT(p.id) n FROM ' . self::t( 'services' ) . ' s JOIN ' . self::t( 'prices' ) . " p ON p.service_id = s.id WHERE s.status = 'live' AND p.retail_cents > 0 GROUP BY s.party_id, s.airport_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$priced[ (int) $r['party_id'] ]           = ( $priced[ (int) $r['party_id'] ] ?? 0 ) + (int) $r['n'];
			$sells[ (int) $r['party_id'] ][]          = (int) $r['airport_id'];
		}
		// Bookings per provider: confirmed or completed bookings with at least one leg of theirs.
		$books = array();
		foreach ( (array) $wpdb->get_results( 'SELECT l.party_id, COUNT(DISTINCT b.id) n, COUNT(DISTINCT CASE WHEN b.status = \'completed\' THEN b.id END) done, MAX(b.created_at) last FROM ' . self::t( 'booking_legs' ) . ' l JOIN ' . self::t( 'bookings' ) . " b ON b.id = l.booking_id WHERE b.status IN ('confirmed','completed') AND l.party_id IS NOT NULL GROUP BY l.party_id", ARRAY_A ) as $r ) { // phpcs:ignore
			$books[ (int) $r['party_id'] ] = array( 'n' => (int) $r['n'], 'done' => (int) $r['done'], 'last' => substr( (string) $r['last'], 0, 10 ) );
		}
		// Airport labels.
		$alabel = array();
		foreach ( (array) $wpdb->get_results( 'SELECT id, iata, city, name, country FROM ' . self::t( 'airports' ), ARRAY_A ) as $a ) { // phpcs:ignore
			$alabel[ (int) $a['id'] ] = array( trim( $a['iata'] . ' · ' . ( $a['city'] ?: $a['name'] ) ), (string) $a['country'] );
		}

		$rows = array();
		$seen = array();
		foreach ( $posts as $p ) {
			$pid = (int) $p['ID'];
			if ( get_post_meta( $pid, ATC_Companies::REFERENCE, true ) ) {
				continue; // platform: price reference only
			}
			$party = (int) get_post_meta( $pid, ATC_Directory::LINK, true );
			$pr    = $party && isset( $parties[ $party ] ) ? $parties[ $party ] : null;
			if ( $pr ) {
				$seen[ $party ] = true;
			}
			$m       = (array) get_post_meta( $pid, '_atc', true );
			$contact = (array) get_post_meta( $pid, ATC_Directory::CLAIM_CONTACT, true );
			$aids    = array_filter( array_map( 'intval', explode( ',', (string) get_post_meta( $pid, ATC_Companies::AIRPORT, true ) ) ) );
			if ( $pr ) {
				$aids = array_merge( $aids, $sells[ $party ] ?? array(), array( (int) $pr['home_airport_id'] ) );
			}
			$aids = array_values( array_unique( array_filter( $aids ) ) );
			$bl   = (string) get_post_meta( $pid, '_atc_bl_status', true );
			$site = ATC_Directory::site( $pid );
			$rows[] = self::row(
				array(
					'id'       => $pid,
					'name'     => html_entity_decode( (string) $p['post_title'], ENT_QUOTES, 'UTF-8' ),
					'url'      => 'publish' === $p['post_status'] ? (string) get_permalink( $pid ) : '',
					'edit'     => admin_url( 'post.php?post=' . $pid . '&action=edit' ),
					'online'   => 'publish' === $p['post_status'] && ! get_post_meta( $pid, ATC_Directory::HIDDEN, true ),
					'location' => (string) ( $m['location'] ?? '' ),
					'added'    => substr( (string) $p['post_date'], 0, 10 ),
					'email'    => (string) ( $pr['email'] ?? ( $contact['email'] ?? '' ) ),
					'phone'    => (string) ( $contact['phone'] ?? ( $m['phone'] ?? '' ) ),
					'invited'  => substr( (string) get_post_meta( $pid, ATC_Directory::CLAIM_INVITED, true ), 0, 10 ),
					'claim'    => (int) get_post_meta( $pid, ATC_Directory::CLAIM_PENDING, true ),
					'website'  => $site,
					'backlink' => $site ? ( $bl ?: 'unchecked' ) : 'no_site',
					'bl_page'  => (string) get_post_meta( $pid, '_atc_bl_page', true ),
					'bl_check' => substr( (string) get_post_meta( $pid, '_atc_bl_checked', true ), 0, 10 ),
					'airports' => array_map( static fn( $a ) => array( 'id' => $a, 'label' => $alabel[ $a ][0] ?? ( '#' . $a ) ), $aids ),
					'country'  => (string) ( $pr['country'] ?? ( $aids ? ( $alabel[ $aids[0] ][1] ?? '' ) : '' ) ),
				),
				$pr,
				$priced[ $party ] ?? 0,
				$books[ $party ] ?? null
			);
		}
		// Signed-up providers without a directory profile yet.
		foreach ( $parties as $id => $pr ) {
			if ( isset( $seen[ $id ] ) || in_array( $pr['status'], array( 'closed' ), true ) ) {
				continue;
			}
			$aids   = array_values( array_unique( array_filter( array_merge( $sells[ $id ] ?? array(), array( (int) $pr['home_airport_id'] ) ) ) ) );
			$rows[] = self::row(
				array(
					'id'       => 0,
					'name'     => (string) $pr['name'],
					'url'      => '',
					'edit'     => '',
					'online'   => false,
					'location' => '',
					'added'    => substr( (string) $pr['created_at'], 0, 10 ),
					'email'    => (string) $pr['email'],
					'phone'    => '',
					'invited'  => '',
					'claim'    => 0,
					'website'  => (string) $pr['website'],
					'backlink' => 'no_profile',
					'bl_page'  => '',
					'bl_check' => '',
					'airports' => array_map( static fn( $a ) => array( 'id' => $a, 'label' => $alabel[ $a ][0] ?? ( '#' . $a ) ), $aids ),
					'country'  => (string) $pr['country'],
				),
				$pr,
				$priced[ $id ] ?? 0,
				$books[ $id ] ?? null
			);
		}
		$order = array( 'working' => 0, 'selling' => 1, 'live' => 2, 'signed_up' => 3, 'invited' => 4, 'listed' => 5, 'paused' => 6 );
		usort( $rows, static fn( $a, $b ) => ( $order[ $a['stage'] ] ?? 9 ) <=> ( $order[ $b['stage'] ] ?? 9 ) ?: ( $b['bookings'] <=> $a['bookings'] ) ?: strcasecmp( $a['name'], $b['name'] ) );
		return array( 'rows' => $rows, 'built' => current_time( 'mysql' ) );
	}

	/** One company with its stage: listed → invited → signed_up → live → selling → working (has bookings). */
	private static function row( array $r, ?array $pr, int $prices, ?array $b ): array {
		$r['party']     = $pr ? (int) $pr['id'] : 0;
		$r['p_status']  = $pr ? (string) $pr['status'] : '';
		$r['joined']    = $pr ? substr( (string) $pr['created_at'], 0, 10 ) : '';
		$r['agreement'] = $pr ? ! empty( $pr['agreement_accepted_at'] ) : false;
		$r['own']       = $pr && in_array( (int) $pr['id'], (array) get_option( 'atc_own_parties', array( 313, 328, 341, 461, 462, 475 ) ), true );
		if ( $r['own'] ) {
			$r['agreement'] = true;
			$r['backlink']  = 'own';
		}
		$r['prices']    = $prices;
		$r['bookings']  = (int) ( $b['n'] ?? 0 );
		$r['completed'] = (int) ( $b['done'] ?? 0 );
		$r['last']      = (string) ( $b['last'] ?? '' );
		if ( ! $pr ) {
			$stage = $r['invited'] ? 'invited' : 'listed';
		} elseif ( in_array( $pr['status'], array( 'paused', 'suspended' ), true ) ) {
			$stage = 'paused';
		} elseif ( 'live' !== $pr['status'] ) {
			$stage = 'signed_up';
		} elseif ( $r['bookings'] ) {
			$stage = 'working';
		} elseif ( $prices ) {
			$stage = 'selling';
		} else {
			$stage = 'live';
		}
		$r['stage'] = $stage;
		return $r;
	}
}
