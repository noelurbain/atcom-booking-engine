<?php
/**
 * Provider account closure.
 *
 * The agreement (Section 19) asks for 30 days' notice, but we don't hold a provider who has nothing left to do:
 * - No rides booked: the account closes at once. The listing goes off, the directory profile is unpublished.
 * - Rides still booked: the listing goes off now (no new bookings) and the account closes by itself once the
 *   last booked ride is done or handed back. The provider can change their mind until then.
 * Money still owed is paid on the usual payout date. A closed provider can still sign in to see statements;
 * only our team can reopen the account (Control → provider → Closure).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Closure {

	const OPT = 'atc_closure'; // party_id => array( state, reason, note, by, asked_at, prev_status, closed_at, dir_post )

	const REASONS = array(
		'few_bookings'   => 'Not enough bookings',
		'prices'         => 'Prices or commission',
		'portal'         => 'The portal is hard to use',
		'other_platform' => 'We work with another platform',
		'stopping'       => 'We are stopping airport transfers',
		'other'          => 'Another reason',
	);

	public static function init(): void {
		add_action( 'atc_hourly', array( __CLASS__, 'hourly' ) );
	}

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	private static function all(): array {
		$v = get_option( self::OPT, array() );
		return is_array( $v ) ? $v : array();
	}

	public static function get( int $pid ): ?array {
		return self::all()[ $pid ] ?? null;
	}

	private static function put( int $pid, ?array $c ): void {
		$all = self::all();
		if ( null === $c ) {
			unset( $all[ $pid ] );
		} else {
			$all[ $pid ] = $c;
		}
		update_option( self::OPT, $all, false );
	}

	/** Rides still to do: booked (paid) and not done, cancelled or handed back. */
	public static function upcoming( int $pid ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.id, b.number, l.pickup_at FROM ' . self::t( 'booking_legs' ) . ' l JOIN ' . self::t( 'bookings' ) . " b ON b.id = l.booking_id
				WHERE l.party_id = %d AND l.status IN ('new','accepted') AND b.status IN ('confirmed','completed') AND l.pickup_at >= %s
				ORDER BY l.pickup_at",
				$pid,
				gmdate( 'Y-m-d H:i:s', time() - 12 * HOUR_IN_SECONDS )
			),
			ARRAY_A
		); // phpcs:ignore
	}

	/** What the portal and Control show. */
	public static function state( int $pid ): array {
		$p  = ATC_Catalog::party( $pid );
		$up = self::upcoming( $pid );
		return array(
			'status'   => $p['status'] ?? '',
			'closure'  => self::get( $pid ),
			'upcoming' => count( $up ),
			'next'     => $up ? array_slice( $up, 0, 5 ) : array(),
			'last'     => $up ? end( $up )['pickup_at'] : null,
			'reasons'  => self::REASONS,
		);
	}

	/**
	 * The provider (or our team for them) asks to close. $by: 'provider' or 'team'.
	 *
	 * @return array|WP_Error
	 */
	public static function request( int $pid, array $in, string $by = 'provider' ) {
		$p = ATC_Catalog::party( $pid );
		if ( ! $p || 'provider' !== $p['type'] ) {
			return new WP_Error( 'atc_closure', 'Provider not found.', array( 'status' => 404 ) );
		}
		if ( 'closed' === $p['status'] ) {
			return new WP_Error( 'atc_closure', 'This account is already closed.', array( 'status' => 400 ) );
		}
		if ( self::get( $pid ) ) {
			return new WP_Error( 'atc_closure', 'The closure is already under way.', array( 'status' => 400 ) );
		}
		$reason = (string) ( $in['reason'] ?? '' );
		if ( ! isset( self::REASONS[ $reason ] ) ) {
			return new WP_Error( 'atc_closure_reason', 'Please choose a reason.', array( 'status' => 400 ) );
		}
		$note = mb_substr( trim( sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ) ), 0, 2000 );
		$c    = array(
			'state'       => 'closing',
			'reason'      => $reason,
			'note'        => $note,
			'by'          => $by,
			'user'        => get_current_user_id(),
			'asked_at'    => current_time( 'mysql', true ),
			'prev_status' => $p['status'],
		);
		self::put( $pid, $c );
		ATC_Install::log( 'party', $pid, 'closure_requested', array( 'reason' => $reason, 'by' => $by ) );

		$up = self::upcoming( $pid );
		if ( ! $up ) {
			self::close_now( $pid );
		} else {
			ATC_Catalog::save_party( array( 'status' => 'paused' ), $pid );
			$last = end( $up )['pickup_at'];
			ATC_Mail::defer(
				static function () use ( $p, $up, $last, $reason, $note, $by, $pid ) {
					self::mail_provider(
						$p,
						'Your account will close after your last ride',
						'We received your request to close the account of ' . $p['name'] . '.',
						array(
							'Travelers can no longer book you: your listing is off from now.',
							'You still have ' . count( $up ) . ' booked ride' . ( 1 === count( $up ) ? '' : 's' ) . ', the last one on ' . self::day( $last ) . '. Please do them as booked, or hand back any you can\'t do in the portal.',
							'Your account then closes by itself and your directory profile goes offline. Money we owe you is paid on the usual payout date.',
							'Changed your mind? Open Account in the portal and choose "Keep my account open".',
						)
					);
					ATC_Partner::mail_team( 'Provider closing: ' . $p['name'], $p['name'] . ' asked to close its account (' . ( 'team' === $by ? 'by our team' : 'in the portal' ) . ").\nReason: " . self::REASONS[ $reason ] . ( $note ? "\nNote: " . $note : '' ) . "\n\nListing is off. " . count( $up ) . ' ride(s) still booked, last on ' . self::day( $last ) . ". The account closes by itself after that.\n\n" . home_url( '/control/providers/' . $pid . '/' ) );
				}
			);
		}
		return self::state( $pid );
	}

	/** Close now: listing off for good, directory profile unpublished. */
	public static function close_now( int $pid ): void {
		$p = ATC_Catalog::party( $pid );
		$c = self::get( $pid );
		if ( ! $p || ! $c ) {
			return;
		}
		ATC_Catalog::save_party( array( 'status' => 'closed' ), $pid );
		$post = ATC_Directory::post_id( $pid );
		if ( $post && 'publish' === get_post_status( $post ) ) {
			wp_update_post( array( 'ID' => $post, 'post_status' => 'draft' ) );
			$c['dir_post'] = $post;
		}
		$c['state']     = 'closed';
		$c['closed_at'] = current_time( 'mysql', true );
		self::put( $pid, $c );
		ATC_Install::log( 'party', $pid, 'closed', array( 'reason' => $c['reason'] ) );
		ATC_Mail::defer(
			static function () use ( $p, $c, $pid ) {
				self::mail_provider(
					$p,
					'Your account is closed',
					'The account of ' . $p['name'] . ' on Airport Transportation is now closed.',
					array(
						'Travelers can no longer find or book you, and your directory profile is offline.',
						'Money we owe you, if any, is paid on the usual payout date. You can still sign in to see your statements.',
						'Thank you for working with us. If you want to come back, just reply to this email.',
					)
				);
				ATC_Partner::mail_team( 'Provider closed: ' . $p['name'], $p['name'] . " is now closed.\nReason: " . self::REASONS[ $c['reason'] ] . ( $c['note'] ? "\nNote: " . $c['note'] : '' ) . "\n\n" . home_url( '/control/providers/' . $pid . '/' ) );
			}
		);
	}

	/** Undo: while closing (provider or team), or after closing (team only). */
	public static function cancel( int $pid, string $by = 'provider' ) {
		$p = ATC_Catalog::party( $pid );
		$c = self::get( $pid );
		if ( ! $p || ! $c ) {
			return new WP_Error( 'atc_closure', 'There is no closure to cancel.', array( 'status' => 400 ) );
		}
		if ( ! empty( $c['erased_at'] ) ) {
			return new WP_Error( 'atc_closure', 'This provider\'s data was deleted. They need to sign up again.', array( 'status' => 400 ) );
		}
		if ( 'closed' === $c['state'] && 'team' !== $by ) {
			return new WP_Error( 'atc_closure', 'Your account is closed. Write to us to reopen it.', array( 'status' => 403 ) );
		}
		$back = in_array( $c['prev_status'] ?? '', array( 'pending', 'live' ), true ) ? $c['prev_status'] : 'live';
		ATC_Catalog::save_party( array( 'status' => $back ), $pid );
		if ( ! empty( $c['dir_post'] ) && 'draft' === get_post_status( (int) $c['dir_post'] ) ) {
			wp_update_post( array( 'ID' => (int) $c['dir_post'], 'post_status' => 'publish' ) );
		}
		self::put( $pid, null );
		ATC_Install::log( 'party', $pid, 'closure_cancelled', array( 'by' => $by, 'was' => $c['state'] ) );
		ATC_Mail::defer(
			static function () use ( $p, $by, $c, $pid ) {
				ATC_Partner::mail_team( 'Provider stays: ' . $p['name'], $p['name'] . ( 'closed' === $c['state'] ? ' was reopened' : ' cancelled its closure' ) . ( 'team' === $by ? ' by our team' : ' in the portal' ) . ".\n\n" . home_url( '/control/providers/' . $pid . '/' ) );
			}
		);
		return self::state( $pid );
	}

	/**
	 * Permanently delete a closed provider's data, on their request. Only for a closed account with no rides and
	 * no money ever recorded (those records must stay). What stays, for KEEP_YEARS: company and contact name and
	 * email (so we never contact them again), the agreement acceptance (date, version, IP), and our activity log.
	 */
	const KEEP_YEARS = 5;

	public static function erase( int $pid ) {
		global $wpdb;
		$p = ATC_Catalog::party( $pid );
		$c = self::get( $pid );
		if ( ! $p || 'provider' !== $p['type'] || 'closed' !== $p['status'] || ! $c ) {
			return new WP_Error( 'atc_erase', 'Close the account first.', array( 'status' => 400 ) );
		}
		$legs  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'booking_legs' ) . ' WHERE party_id = %d', $pid ) ); // phpcs:ignore
		$money = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'ledger' ) . ' WHERE party_id = %d', $pid ) ); // phpcs:ignore
		if ( $legs || $money ) {
			return new WP_Error( 'atc_erase', 'This provider has rides or payments on record, which we must keep. Delete by hand only what the law allows.', array( 'status' => 400 ) );
		}
		$done = array();
		// Photos in the media library (vehicles, drivers).
		$att = array();
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT photos FROM ' . self::t( 'vehicles' ) . ' WHERE party_id = %d', $pid ) ) as $j ) { // phpcs:ignore
			$att = array_merge( $att, array_map( 'intval', (array) json_decode( (string) $j, true ) ) );
		}
		$att = array_merge( $att, array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT photo_id FROM ' . self::t( 'drivers' ) . ' WHERE party_id = %d AND photo_id IS NOT NULL', $pid ) ) ) ); // phpcs:ignore
		// Uploaded documents: the files, then the rows.
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'atc-private/';
		$n   = 0;
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT file FROM ' . self::t( 'documents' ) . ' WHERE party_id = %d', $pid ) ) as $f ) { // phpcs:ignore
			$path = $dir . basename( (string) $f );
			if ( '' !== basename( (string) $f ) && is_file( $path ) ) {
				wp_delete_file( $path );
				++$n;
			}
		}
		$done['document_files'] = $n;
		// Prices and zone links of their services, then everything keyed by the provider.
		$sids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . self::t( 'services' ) . ' WHERE party_id = %d', $pid ) ) ); // phpcs:ignore
		if ( $sids ) {
			$in                     = implode( ',', $sids );
			$done['prices']         = (int) $wpdb->query( 'DELETE FROM ' . self::t( 'prices' ) . " WHERE service_id IN ({$in})" ); // phpcs:ignore
			$wpdb->query( 'DELETE FROM ' . self::t( 'service_zones' ) . " WHERE service_id IN ({$in})" ); // phpcs:ignore
		}
		foreach ( array( 'services', 'zones', 'vehicles', 'drivers', 'documents', 'extras', 'blocks', 'meeting', 'aliases', 'push_subs' ) as $tb ) {
			$done[ $tb ] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( $tb ) . ' WHERE party_id = %d', $pid ) ); // phpcs:ignore
		}
		// Our team's notes about them (may hold personal details). The rest of the activity log stays.
		$done['team_notes'] = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM ' . self::t( 'events' ) . " WHERE object_type = 'party' AND object_id = %d AND action = 'team_note'", $pid ) ); // phpcs:ignore
		// Directory profile, its logo and images.
		$post = (int) ( $c['dir_post'] ?? 0 ) ?: ATC_Directory::post_id( $pid );
		if ( $post && ATC_Directory::PT === get_post_type( $post ) ) {
			$meta = get_post_meta( $post, '_atc', true );
			if ( is_array( $meta ) && ! empty( $meta['logo'] ) ) {
				$att[] = (int) attachment_url_to_postid( (string) $meta['logo'] );
			}
			foreach ( get_children( array( 'post_parent' => $post, 'post_type' => 'attachment', 'fields' => 'ids' ) ) as $a ) {
				$att[] = (int) $a;
			}
			wp_delete_post( $post, true );
			delete_option( 'atc_blc_' . $post );
			$done['directory_profile'] = 1;
		}
		$att = array_unique( array_filter( $att ) );
		foreach ( $att as $a ) {
			if ( 'attachment' === get_post_type( $a ) ) {
				wp_delete_attachment( $a, true );
			}
		}
		$done['images'] = count( $att );
		// Their sign-in accounts (not if the person also belongs to another company or is on our team).
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$users = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM ' . self::t( 'party_users' ) . ' WHERE party_id = %d', $pid ) ) ); // phpcs:ignore
		$wpdb->delete( self::t( 'party_users' ), array( 'party_id' => $pid ) );
		$done['logins'] = 0;
		foreach ( $users as $u ) {
			$other = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::t( 'party_users' ) . ' WHERE user_id = %d', $u ) ); // phpcs:ignore
			if ( ! $other && ! user_can( $u, 'manage_options' ) && ! user_can( $u, 'atc_manage' ) ) {
				wp_delete_user( $u );
				++$done['logins'];
			}
		}
		delete_option( 'atc_docs_follow_' . $pid );
		// The company row keeps only what we keep on purpose.
		$wpdb->update(
			self::t( 'parties' ),
			array(
				'legal_name'         => null,
				'phone'              => null,
				'languages'          => null,
				'payout_details'     => null,
				'website'            => null,
				'about'              => null,
				'fleet'              => null,
				'extra_airports'     => null,
				'home_airport_id'    => null,
				'min_notice_minutes' => null,
				'updated_at'         => current_time( 'mysql', true ),
			),
			array( 'id' => $pid )
		);
		$c['erased_at']  = current_time( 'mysql', true );
		$c['keep_until'] = gmdate( 'Y-m-d', strtotime( '+' . self::KEEP_YEARS . ' years' ) );
		$c['erased']     = $done;
		self::put( $pid, $c );
		ATC_Install::log( 'party', $pid, 'data_erased', $done );
		return self::state( $pid );
	}

	/** Close the accounts whose last ride is done. */
	public static function hourly(): void {
		foreach ( self::all() as $pid => $c ) {
			if ( 'closing' === ( $c['state'] ?? '' ) && ! self::upcoming( (int) $pid ) ) {
				self::close_now( (int) $pid );
			}
		}
	}

	private static function day( string $utc ): string {
		return gmdate( 'j M Y', strtotime( $utc . ' UTC' ) );
	}

	private static function mail_provider( array $p, string $title, string $intro, array $lines ): void {
		$test = trim( (string) ATC_Settings::get( 'invite_test_to' ) );
		$to   = '' !== $test ? $test : (string) ( $p['email'] ?? '' );
		if ( '' === $to ) {
			return;
		}
		$body = ATC_Mail::p( esc_html( ( $p['contact_name'] ? 'Hi ' . $p['contact_name'] . ', ' : '' ) . $intro ) );
		foreach ( $lines as $l ) {
			$body .= ATC_Mail::p( esc_html( $l ) );
		}
		$body .= ATC_Mail::p( esc_html( "If you really can't find the answer you are looking for, you can send a WhatsApp message to +1 786 943 8732." ) );
		ATC_Mail::send( $to, $title, ATC_Mail::wrap( $title, $body, 'Open the portal', home_url( '/portal/account/' ) ), array( 'kind' => 'provider_closure' ) );
	}
}
