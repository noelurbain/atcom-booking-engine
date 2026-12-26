<?php
/**
 * REST routes for the control panel: /wp-json/atc/v1/control/...
 * Staff only (atc_manage). The panel sends the WordPress REST nonce with every request.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_REST_Control {

	const NS = 'atc/v1';

	public static function can(): bool {
		return current_user_can( 'atc_manage' );
	}

	private static function route( string $path, array $methods ): void {
		$args = array();
		foreach ( $methods as $method => $cb ) {
			$args[] = array(
				'methods'             => $method,
				'callback'            => $cb,
				'permission_callback' => array( __CLASS__, 'can' ),
			);
		}
		register_rest_route( self::NS, '/control' . $path, $args );
	}

	/** Wrap a result: WP_Error passes through, everything else becomes a 200 response. */
	private static function out( $result ) {
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	private static function body( WP_REST_Request $r ): array {
		$json = $r->get_json_params();
		return is_array( $json ) ? $json : $r->get_body_params();
	}

	public static function register_routes(): void {
		self::route(
			'/bootstrap',
			array(
				'GET' => static fn() => rest_ensure_response(
					array(
						'airports'      => ATC_Catalog::airports(),
						'vehicle_types' => ATC_Catalog::vehicle_types(),
						'commission_bp' => (int) ATC_Settings::get( 'provider_commission_bp' ),
					)
				),
			)
		);

		self::route(
			'/bookings',
			array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Bookings::list( array( 'status' => $r['status'], 'q' => $r['q'], 'provider' => $r['provider'], 'page' => $r['page'] ) ) ) )
		);
		self::route(
			'/bookings/(?P<number>[A-Za-z0-9]+)',
			array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Bookings::get( (string) $r['number'] ) ) )
		);
		self::route(
			'/bookings/(?P<number>[A-Za-z0-9]+)/notes',
			array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Bookings::add_note( (string) $r['number'], (string) ( self::body( $r )['text'] ?? '' ) ) ) )
		);
		// Team actions on a booking.
		$bk = static fn( string $action, callable $fn ) => self::route( '/bookings/(?P<number>[A-Za-z0-9]+)/' . $action, array( 'POST' => static fn( WP_REST_Request $r ) => self::out( $fn( (string) $r['number'], self::body( $r ) ) ) ) );
		self::route(
			'/price-sheets',
			array(
				'GET'  => static fn() => rest_ensure_response( ATC_Mail::price_sheet_queue_status() ),
				'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? self::out( ATC_Mail::queue_price_sheets( self::body( $r ) ) ) : new WP_Error( 'atc_forbidden', 'Only admins can send to many providers.', array( 'status' => 403 ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/price-sheet',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( array( 'html' => ATC_Mail::price_sheet( (int) $r['id'] ) ) ),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Mail::provider_price_sheet( (int) $r['id'] ) ),
			)
		);
		$bk( 'review-ask', static fn( $n, $b ) => ATC_Mail::review_now( $n ) );
		self::route(
			'/services/(?P<id>\d+)',
			array(
				'GET' => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, party_id, airport_id, vehicle_type_id, max_passengers, max_bags, max_carry_ons, status FROM ' . ATC_Schema::table( 'services' ) . ' WHERE id = %d', (int) $r['id'] ), ARRAY_A ); // phpcs:ignore
					return $row ? rest_ensure_response( $row ) : new WP_Error( 'atc_not_found', 'Service not found.', array( 'status' => 404 ) );
				},
				// Limits only: max_passengers, max_bags, max_carry_ons (null = no carry-on limit of its own).
				'PUT' => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$t   = ATC_Schema::table( 'services' );
					$id  = (int) $r['id'];
					$old = $wpdb->get_row( $wpdb->prepare( "SELECT id, party_id, max_passengers, max_bags, max_carry_ons FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
					if ( ! $old ) {
						return new WP_Error( 'atc_not_found', 'Service not found.', array( 'status' => 404 ) );
					}
					$b   = self::body( $r );
					$set = array();
					foreach ( array( 'max_passengers' => array( 1, 80 ), 'max_bags' => array( 0, 80 ), 'max_carry_ons' => array( 0, 80 ) ) as $k => $lim ) {
						if ( ! array_key_exists( $k, $b ) ) {
							continue;
						}
						if ( 'max_carry_ons' === $k && ( null === $b[ $k ] || '' === $b[ $k ] ) ) {
							$set[ $k ] = null;
							continue;
						}
						$v = (int) $b[ $k ];
						if ( $v < $lim[0] || $v > $lim[1] ) {
							return new WP_Error( 'atc_bad', $k . ' must be between ' . $lim[0] . ' and ' . $lim[1] . '.', array( 'status' => 400 ) );
						}
						$set[ $k ] = $v;
					}
					if ( ! $set ) {
						return new WP_Error( 'atc_bad', 'Send max_passengers, max_bags and/or max_carry_ons.', array( 'status' => 400 ) );
					}
					$set['updated_at'] = current_time( 'mysql', true );
					$wpdb->update( $t, $set, array( 'id' => $id ) );
					ATC_Install::log( 'service', $id, 'limits_changed', array( 'before' => $old, 'after' => $set ) );
					return rest_ensure_response( $wpdb->get_row( $wpdb->prepare( "SELECT id, party_id, max_passengers, max_bags, max_carry_ons, status FROM {$t} WHERE id = %d", $id ), ARRAY_A ) ); // phpcs:ignore
				},
			)
		);
		$bk( 'cancel', static fn( $n, $b ) => ATC_Ops::cancel_unpaid( $n, mb_substr( sanitize_text_field( (string) ( $b['reason'] ?? '' ) ), 0, 200 ), ! empty( $b['notify'] ) ) );
		self::route(
			'/media/unused',
			array(
				'GET'  => static fn() => rest_ensure_response( ATC_Media_Report::list_unused() ),
				'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? rest_ensure_response( ATC_Media_Report::delete( (array) ( self::body( $r )['ids'] ?? array() ) ) ) : new WP_Error( 'atc_forbidden', 'Only admins can delete images.', array( 'status' => 403 ) ),
			)
		);
		$bk( 'followup', static fn( $n, $b ) => ATC_Mail::followup_unpaid( $n, (string) ( $b['text'] ?? '' ), ! empty( $b['force'] ) ) );
		$bk(
			'reassign',
			static function ( $n, $b ) {
				$charge = (int) round( 100 * (float) ( $b['charge'] ?? 0 ) );
				$legs   = ! empty( $b['legs'] ) && is_array( $b['legs'] ) ? $b['legs'] : array( (int) ( $b['leg'] ?? 0 ) );
				$out    = ATC_Ops::reassign_many( $n, $legs, (int) ( $b['service_id'] ?? 0 ), (int) round( 100 * (float) ( $b['amount'] ?? 0 ) ), ! empty( $b['tell'] ) );
				if ( ! is_wp_error( $out ) && $charge > 0 ) {
					$asked = ATC_Charges::request( $n, $charge, (string) ( $b['charge_reason'] ?? '' ), (int) ( $b['leg'] ?? 0 ) );
					// The ride is already given; a failed request is reported but does not undo it.
					return is_wp_error( $asked ) ? array_merge( $out, array( 'warning' => 'The ride was given, but the payment request was not sent: ' . $asked->get_error_message() ) ) : $asked;
				}
				return $out;
			}
		);
		$bk( 'reach', static fn( $n, $b ) => ATC_Today::confirm_reach( $n, (int) ( $b['leg'] ?? 0 ), (string) ( $b['note'] ?? '' ) ) );
		$bk( 'complete', static fn( $n, $b ) => ATC_Trips::complete_for_team( $n, (int) ( $b['leg'] ?? 0 ), (string) ( $b['how'] ?? '' ) ) );
		$bk( 'ack', static fn( $n, $b ) => ATC_Trips::acknowledge_for_provider( $n, (int) ( $b['leg'] ?? 0 ), (string) ( $b['how'] ?? '' ) ) );
		$bk( 'charge', static fn( $n, $b ) => ATC_Charges::request( $n, (int) round( 100 * (float) ( $b['amount'] ?? 0 ) ), (string) ( $b['reason'] ?? '' ), (int) ( $b['leg'] ?? 0 ) ) );
		$bk( 'charge-cancel', static fn( $n, $b ) => ATC_Charges::cancel( $n, sanitize_key( (string) ( $b['id'] ?? '' ) ) ) );
		$bk( 'noshow', static fn( $n, $b ) => ATC_Ops::no_show_decision( $n, (int) ( $b['leg'] ?? 0 ), ! empty( $b['pay'] ), (string) ( $b['note'] ?? '' ) ) );
		$bk( 'unlock', static fn( $n, $b ) => ATC_Ops::unlock_code( $n ) );
		$bk( 'refund', static fn( $n, $b ) => ATC_Ops::refund( $n, (int) round( 100 * (float) ( $b['amount'] ?? 0 ) ), ! empty( $b['cancel'] ), mb_substr( sanitize_text_field( (string) ( $b['reason'] ?? '' ) ), 0, 200 ), array_map( 'intval', (array) ( $b['provider_no_show'] ?? array() ) ) ) );
		// Stop a provider's payout line for a ride (provider no-show, ride not done): {"leg":640,"reason":"…"}.
		$bk( 'release-payout', static fn( $n, $b ) => current_user_can( 'atc_payouts' ) ? ATC_Ops::release_provider_line( $n, (int) ( $b['leg'] ?? 0 ), (string) ( $b['reason'] ?? '' ) ) : new WP_Error( 'atc_forbidden', 'Only finance can change payouts.', array( 'status' => 403 ) ) );
		$bk( 'void-payout', static fn( $n, $b ) => current_user_can( 'atc_payouts' ) ? ATC_Ops::void_provider_line( $n, (int) ( $b['leg'] ?? 0 ), (string) ( $b['reason'] ?? '' ) ) : new WP_Error( 'atc_forbidden', 'Only finance can change payouts.', array( 'status' => 403 ) ) );
		$bk( 'resend', static fn( $n, $b ) => ATC_Ops::resend( $n ) );
		$bk( 'cash-release', static fn( $n, $b ) => ( $bb = ATC_Checkout::find( $n ) ) ? ATC_Cash::release( $bb, 'Released by our team' ) : new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) ) );
		$bk( 'cash-charge', static fn( $n, $b ) => ( $bb = ATC_Checkout::find( $n ) ) ? ATC_Cash::charge( $bb, (int) round( 100 * (float) ( $b['amount'] ?? 0 ) ) ) : new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) ) );

		// Sample emails in the current design, sent to our own inbox.
		self::route( '/mail/samples', array( 'POST' => static fn() => rest_ensure_response( ATC_Mail::samples() ) ) );

		// Tickets.
		self::route(
			'/tickets',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Tickets::list( array( 'status' => (string) ( $r['status'] ?? 'open' ), 'type' => (string) $r['type'], 'q' => (string) $r['q'], 'mine' => ! empty( $r['mine'] ), 'booking_id' => (int) $r['booking_id'] ) ) ),
				'POST' => static function ( WP_REST_Request $r ) {
					$b  = self::body( $r );
					$id = ATC_Tickets::open( array( 'booking' => (string) ( $b['booking'] ?? '' ), 'type' => (string) ( $b['type'] ?? '' ), 'subject' => (string) ( $b['subject'] ?? '' ), 'body' => (string) ( $b['body'] ?? '' ), 'by' => 'team', 'audience' => 'internal', 'hold' => ! empty( $b['hold'] ), 'money' => (int) round( 100 * (float) ( $b['money'] ?? 0 ) ) ) );
					return is_wp_error( $id ) ? $id : rest_ensure_response( ATC_Tickets::get( $id ) );
				},
			)
		);
		self::route( '/tickets/(?P<id>\d+)', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Tickets::get( (int) $r['id'] ) ), 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Tickets::update( (int) $r['id'], self::body( $r ) ) ) ) );
		self::route(
			'/tickets/(?P<id>\d+)/reply',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b   = self::body( $r );
					$res = ATC_Tickets::reply( (int) $r['id'], 'team', (string) ( $b['body'] ?? '' ), (string) ( $b['audience'] ?? 'internal' ), (string) ( $b['status'] ?? '' ) );
					return is_wp_error( $res ) ? $res : rest_ensure_response( ATC_Tickets::get( (int) $r['id'] ) );
				},
			)
		);
		self::route(
			'/tickets/(?P<id>\d+)/resolve',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					if ( ! current_user_can( 'atc_refund' ) && (float) ( self::body( $r )['refund'] ?? 0 ) > 0 ) {
						return new WP_Error( 'atc_forbidden', 'Your role can’t refund. Ask an admin.', array( 'status' => 403 ) );
					}
					$b = self::body( $r );
					return self::out( ATC_Tickets::resolve( (int) $r['id'], (string) ( $b['outcome'] ?? '' ), (int) round( 100 * (float) ( $b['provider'] ?? 0 ) ), (int) round( 100 * (float) ( $b['refund'] ?? 0 ) ), (string) ( $b['note'] ?? '' ), ! empty( $b['tell_traveler'] ), ! empty( $b['tell_provider'] ) ) );
				},
			)
		);

		// Insights and the money report.
		self::route( '/today', array( 'GET' => static fn() => rest_ensure_response( ATC_Today::data() ) ) );
		self::route( '/quiet', array( 'GET' => static fn() => rest_ensure_response( array( 'rows' => ATC_Quiet::list(), 'auto' => (bool) ATC_Settings::get( 'quiet_reminders' ) ) ) ) );
		self::route( '/quiet/(?P<id>\\d+)/preview', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Quiet::preview( (int) $r['id'] ) ) ) );
		self::route( '/quiet/(?P<id>\\d+)/send', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Quiet::send( (int) $r['id'] ) ) ) );
		self::route(
			'/p2p/all',
			array(
				'GET'  => static fn() => rest_ensure_response( ATC_P2P::counts() ),
				'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? rest_ensure_response( ATC_P2P::set_all( ! empty( self::body( $r )['on'] ) ) + ATC_P2P::counts() ) : new WP_Error( 'atc_forbidden', 'Only admins can change this.', array( 'status' => 403 ) ),
			)
		);
		self::route( '/p2p/rules', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_P2P::save_rules( self::body( $r ) ) ) ) );
		self::route( '/p2p/setup', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_P2P::setup( (string) $r['airport'] ) ) ) );
		self::route( '/p2p/quote', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_P2P::quote( $r->get_query_params() + array( 'include_off' => 1 ) ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/p2p', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_P2P::set( (int) $r['id'], ! empty( self::body( $r )['on'] ) ) ) ) );
		self::route( '/blog/flags', array( 'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? rest_ensure_response( ATC_Noindex::apply( self::body( $r ) ) ) : new WP_Error( 'atc_forbidden', 'Only admins can change this.', array( 'status' => 403 ) ) ) );
		self::route( '/review-demo/reset', array( 'POST' => static fn() => current_user_can( 'atc_settings' ) ? self::out( ATC_Demo::review_reset() ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ) ) );
		self::route( '/review-demo/more', array( 'POST' => static fn() => current_user_can( 'atc_settings' ) ? self::out( ATC_Demo::review_more() ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ) ) );
		self::route(
			'/providers/(?P<id>\d+)/api-test',
			array(
				'POST'   => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? self::out( ATC_Demo::api_test( (int) $r['id'] ) ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ),
				'DELETE' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? self::out( ATC_Demo::api_test_cancel( (int) $r['id'] ) ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ),
			)
		);
		self::route( '/review-demo', array( 'POST' => static fn() => current_user_can( 'atc_settings' ) ? self::out( ATC_Demo::review_load() ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ) ) );
		self::route( '/demo', array(
			'GET'    => static fn() => rest_ensure_response( array( 'loaded' => ATC_Demo::count() ) ),
			'POST'   => static fn() => current_user_can( 'atc_settings' ) ? self::out( ATC_Demo::load() ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ),
			'DELETE' => static fn() => current_user_can( 'atc_settings' ) ? rest_ensure_response( ATC_Demo::clear() ) : new WP_Error( 'atc_forbidden', 'Only admins.', array( 'status' => 403 ) ),
		) );
		self::route( '/operations', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Operations::day( $r->get_query_params() ) ) ) );
		self::route(
			'/providers/(?P<id>\\d+)/closure',
			array(
				'POST'   => static fn( WP_REST_Request $r ) => self::out( ATC_Closure::request( (int) $r['id'], self::body( $r ), 'team' ) ),
				'DELETE' => static fn( WP_REST_Request $r ) => self::out( ATC_Closure::cancel( (int) $r['id'], 'team' ) ),
			)
		);
		// Permanently delete a closed provider's data, on their request.
		self::route( '/providers/(?P<id>\\d+)/erase', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Closure::erase( (int) $r['id'] ) ) ) );
		self::route( '/bounces', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Today::record_bounces( (array) ( self::body( $r )['emails'] ?? array() ) ) ) ) );
		// Test alert for a provider from Control: push to its devices + test email to its booking address (18 Dec 2026).
		self::route( '/providers/(?P<id>\\d+)/push-test', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Push::test( 0, (int) $r['id'] ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/bounced', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Today::mark_bounced( (int) $r['id'], ! empty( self::body( $r )['on'] ) ) ) ) );
		self::route( '/insights', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Insights::report( $r->get_query_params() ) ) ) );
		self::route( '/insights/base', array( 'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_settings' ) ? self::out( ATC_Insights::save_base( (int) ( self::body( $r )['base'] ?? 0 ) ) ) : new WP_Error( 'atc_forbidden', 'Only admins can change it.', array( 'status' => 403 ) ) ) );
		$fin = static fn( callable $f ) => static function ( WP_REST_Request $r ) use ( $f ) {
			return current_user_can( 'atc_payouts' ) ? $f( $r ) : new WP_Error( 'atc_forbidden', 'Only finance can see the accounting.', array( 'status' => 403 ) );
		};
		self::route( '/accounting', array( 'GET' => $fin( static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Accounting::report( $r->get_query_params() ) ) ) ) );
		self::route( '/accounting/csv', array( 'GET' => $fin( static fn( WP_REST_Request $r ) => rest_ensure_response( array( 'csv' => ATC_Accounting::csv( $r->get_query_params() ) ) ) ) ) );
		self::route( '/expenses', array( 'POST' => $fin( static fn( WP_REST_Request $r ) => self::out( ATC_Accounting::save_expense( self::body( $r ) ) ) ) ) );
		self::route(
			'/expenses/(?P<id>\d+)',
			array(
				'POST'   => $fin( static fn( WP_REST_Request $r ) => self::out( ATC_Accounting::save_expense( self::body( $r ), (int) $r['id'] ) ) ),
				'DELETE' => $fin( static fn( WP_REST_Request $r ) => self::out( ATC_Accounting::delete_expense( (int) $r['id'] ) ) ),
			)
		);
		self::route( '/report', array( 'GET' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_payouts' ) ? rest_ensure_response( ATC_Report::build( $r->get_query_params() ) ) : new WP_Error( 'atc_forbidden', 'Only finance can see the money report.', array( 'status' => 403 ) ) ) );
		self::route(
			'/report/csv',
			array(
				'GET' => static function ( WP_REST_Request $r ) {
					if ( ! current_user_can( 'atc_payouts' ) ) {
						return new WP_Error( 'atc_forbidden', 'Only finance can download the money report.', array( 'status' => 403 ) );
					}
					return rest_ensure_response( array( 'csv' => ATC_Report::csv( $r->get_query_params() ) ) );
				},
			)
		);

		// Extras: our catalog, and any provider's offer (act as provider).
		self::route( '/extras', array( 'GET' => static fn() => rest_ensure_response( array( 'catalog' => ATC_Extras::catalog( true ), 'groups' => ATC_Extras::groups(), 'units' => ATC_Extras::units() ) ), 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Extras::save_type( self::body( $r ) ) ) ) );
		self::route( '/extras/(?P<id>\\d+)', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Extras::save_type( self::body( $r ), (int) $r['id'] ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/extras', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Extras::for_provider( (int) $r['id'] ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/extras/(?P<x>\\d+)', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Extras::save_offer( (int) $r['id'], (int) $r['x'], self::body( $r ) ) ) ) );

		// Directory profiles: the provider's, linking one by hand, search.
		self::route( '/companies', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Companies::list( (int) $r['airport_id'] ) ) ) );
		self::route( '/companies/link', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Companies::link( (int) ( self::body( $r )['post_id'] ?? 0 ), (int) ( self::body( $r )['airport_id'] ?? 0 ), ! isset( self::body( $r )['on'] ) || ! empty( self::body( $r )['on'] ) ) ) ) );
		self::route( '/companies/(?P<id>\d+)/prices', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Companies::save_prices( (int) $r['id'], (int) ( self::body( $r )['airport_id'] ?? 0 ), self::body( $r ) ) ) ) );
		self::route( '/directory/overview', array( 'GET' => static fn() => rest_ensure_response( ATC_Directory_Overview::data() ) ) );
		self::route( '/companies/all', array( 'GET' => static fn() => rest_ensure_response( ATC_Companies::all() ) ) );
		self::route( '/companies/reference', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Companies::set_reference( (array) ( self::body( $r )['ids'] ?? array() ), ! isset( self::body( $r )['on'] ) || ! empty( self::body( $r )['on'] ) ) ) ) );
		self::route( '/companies/setup', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Companies::setup( self::body( $r ) ) ) ) );
		self::route( '/companies/apply', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Companies::apply( (int) ( self::body( $r )['airport_id'] ?? 0 ) ) ) ) );
		self::route( '/estimates/reprice', array( 'POST' => static fn() => rest_ensure_response( ATC_Estimates::reprice_all() ) ) );
		self::route(
			'/estimates',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Estimates::list( (int) $r['airport_id'] ) ),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Estimates::save( self::body( $r ) ) ),
			)
		);
		self::route(
			'/bookings/(?P<number>[A-Za-z0-9]+)/release',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b = ATC_Checkout::find( (string) $r['number'] );
					if ( ! $b ) {
						return new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
					}
					$x = ATC_Estimates::release( $b, (string) ( self::body( $r )['reason'] ?? '' ) ?: 'No provider found', true );
					return is_wp_error( $x ) ? $x : self::out( ATC_Bookings::get( (string) $r['number'] ) );
				},
			)
		);
		self::route( '/directory/claim-contacts', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Directory::import_claim_contacts( (array) ( self::body( $r )['rows'] ?? array() ) ) ) ) );
		self::route( '/directory/(?P<id>\\d+)/offline', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Directory::set_offline( (int) $r['id'], true, (string) ( self::body( $r )['reason'] ?? '' ) ) ) ) );
		self::route( '/directory/(?P<id>\\d+)/online', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Directory::set_offline( (int) $r['id'], false, (string) ( self::body( $r )['reason'] ?? '' ) ) ) ) );
		self::route( '/directory/search', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Directory::search( (string) $r['q'] ) ) ) );
		self::route(
			'/providers/(?P<id>\\d+)/directory',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Directory::profile( (int) $r['id'] ) ),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Directory::save( (int) $r['id'], self::body( $r ), true ) ),
			)
		);
		self::route( '/providers/(?P<id>\\d+)/directory/visibility', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Directory::set_hidden( (int) $r['id'], ! empty( self::body( $r )['hidden'] ) ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/directory/check', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Directory::check_now( (int) $r['id'] ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/directory/claim', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( 'reject' === ( self::body( $r )['action'] ?? '' ) ? ATC_Directory::reject_claim( (int) $r['id'], (int) ( self::body( $r )['post_id'] ?? 0 ) ) : ATC_Directory::approve_claim( (int) $r['id'], (int) ( self::body( $r )['post_id'] ?? 0 ) ) ) ) );
		self::route( '/providers/(?P<id>\\d+)/directory/link', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Directory::link( (int) $r['id'], (int) ( self::body( $r )['post_id'] ?? 0 ) ) ) ) );
		self::route(
			'/providers/(?P<id>\\d+)/directory/logo',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$files = $r->get_file_params();
					return empty( $files['file'] ) ? new WP_Error( 'atc_logo', 'Choose an image first.', array( 'status' => 400 ) ) : self::out( ATC_Directory::logo( (int) $r['id'], $files['file'] ) );
				},
			)
		);

		// Discount codes.
		self::route( '/coupons', array( 'GET' => static fn() => rest_ensure_response( ATC_Coupons::list() ), 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Coupons::save( self::body( $r ) ) ) ) );
		self::route( '/coupons/(?P<id>\\d+)', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Coupons::save( self::body( $r ), (int) $r['id'] ) ) ) );

		// Affiliates.
		self::route( '/affiliates', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Affiliates::list( (string) $r['status'] ) ) ) );
		self::route( '/affiliates/(?P<id>\\d+)', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Affiliates::get( (int) $r['id'] ) ), 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Affiliates::save( (int) $r['id'], self::body( $r ) ) ) ) );
		self::route( '/affiliates/(?P<id>\\d+)/invite', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Affiliates::invite( (int) $r['id'] ) ) ) );
		self::route( '/affiliates/(?P<id>\\d+)/invite-preview', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Affiliates::invite_preview( (int) $r['id'] ) ) ) );
		self::route( '/affiliates/import', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Affiliates::import( (array) ( self::body( $r )['rows'] ?? array() ), (string) ( self::body( $r )['source'] ?? 'cat-dexter' ) ) ) ) );
		self::route( '/affiliates/mail-check', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Affiliates::mail_check( sanitize_key( (string) ( self::body( $r )['source'] ?? 'cat' ) ), ! empty( self::body( $r )['apply'] ) ) ) ) );
		self::route( '/affiliates/invite-batch', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Affiliates::invite_batch( sanitize_key( (string) ( self::body( $r )['source'] ?? 'cat' ) ), max( 1, min( 60, (int) ( self::body( $r )['limit'] ?? 25 ) ) ), (array) ( self::body( $r )['only'] ?? array() ) ) ) ) );

		// Payouts.
		self::route( '/payouts', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Payouts::run( (string) $r['period'] ) ), 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Payouts::approve( (string) ( self::body( $r )['period'] ?? '' ) ) ) ) );
		self::route( '/payouts/(?P<id>\\d+)/paid', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Payouts::mark_paid( (int) $r['id'], (string) ( self::body( $r )['reference'] ?? '' ) ) ) ) );
		self::route( '/payouts/(?P<id>\\d+)/stripe', array( 'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_payouts' ) ? self::out( ATC_Connect::send( (int) $r['id'] ) ) : new WP_Error( 'atc_forbidden', 'Only finance can send payouts.', array( 'status' => 403 ) ) ) );
		self::route( '/payouts/paid-batch', array( 'POST' => static fn( WP_REST_Request $r ) => current_user_can( 'atc_payouts' ) ? self::out( ATC_Payouts::mark_paid_batch( (string) ( self::body( $r )['period'] ?? '' ), (string) ( self::body( $r )['method'] ?? '' ), (string) ( self::body( $r )['reference'] ?? '' ) ) ) : new WP_Error( 'atc_forbidden', 'Only finance can mark payouts paid.', array( 'status' => 403 ) ) ) );
		self::route( '/payouts/(?P<id>\\d+)/lines', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Payouts::lines( (int) $r['id'] ) ) ) );
		self::route(
			'/payouts/list',
			array(
				'GET' => static function ( WP_REST_Request $r ) {
					if ( ! current_user_can( 'atc_settings' ) ) {
						return new WP_Error( 'atc_forbidden', 'Only admins can download bank details.', array( 'status' => 403 ) );
					}
					return rest_ensure_response( ATC_Payouts::payment_list( (string) $r['period'], sanitize_key( (string) $r['method'] ) ) );
				},
			)
		);

		// Airports.
		self::route( '/push', array( 'GET' => static fn() => rest_ensure_response( array( 'key' => ATC_Push::public_key(), 'devices' => ATC_Push::count_for( null, get_current_user_id() ) ) ) ) );
		self::route( '/push/subscribe', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Push::subscribe( get_current_user_id(), null, 'team', self::body( $r ) ) ) ) );
		self::route(
			'/push/unsubscribe',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					ATC_Push::unsubscribe( get_current_user_id(), (string) ( self::body( $r )['endpoint'] ?? '' ) );
					return rest_ensure_response( array( 'ok' => true ) );
				},
			)
		);
		self::route( '/push/test', array( 'POST' => static fn() => rest_ensure_response( array( 'sent' => ATC_Push::to_user( get_current_user_id(), array( 'title' => '✅ Booking alerts are on', 'body' => 'New bookings, last-minute bookings and provider problems will reach you here.', 'url' => '/control/bookings/', 'tag' => 'atc-test' ) ) ) ) ) );
		self::route( '/airports', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Airports::list( (string) $r['q'] ) ) ) );
		self::route( '/airports/(?P<id>\\d+)/move-providers', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Airports::move_providers( (int) $r['id'], (string) ( self::body( $r )['to'] ?? '' ) ) ) ) );
		self::route( '/airports/(?P<id>\\d+)', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Airports::save( (int) $r['id'], self::body( $r ) ) ) ) );

		self::route(
			'/demand/(?P<id>\\d+)',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$wpdb->update( ATC_Schema::table( 'demand' ), array( 'status' => 'ignored' ), array( 'id' => (int) $r['id'] ) );
					return rest_ensure_response( array( 'ok' => true ) );
				},
			)
		);
		self::route(
			'/meeting',
			array(
				'GET'  => static function ( WP_REST_Request $r ) {
					$aid = (int) $r['airport_id'];
					return rest_ensure_response( array( 'ours' => ATC_Meeting::sets( $aid, 0 ), 'fallback' => ATC_Meeting::fallback(), 'providers' => ATC_Meeting::providers( $aid ), 'at_airport' => ATC_Meeting::at_airport( $aid ) ) );
				},
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					$pid = 0; // 0 = our steps for the airport
					if ( array_key_exists( 'party_id', $b ) ) {
						$pid = (int) $b['party_id'];
						$p   = $pid ? ATC_Catalog::party( $pid ) : null;
						// Never fall back to our steps: a company's own text (and phone) would show to everyone's travelers.
						if ( ! $p || 'provider' !== $p['type'] ) {
							return new WP_Error( 'atc_meeting', 'Pick a provider.', array( 'status' => 400 ) );
						}
					}
					return self::out( ATC_Meeting::save( (int) ( $b['airport_id'] ?? 0 ), $pid, (array) ( $b['sets'] ?? array() ) ) );
				},
			)
		);
		self::route( '/dashboard', array( 'GET' => static fn() => rest_ensure_response( ATC_Dashboard::data() ) ) );

		self::route(
			'/zones',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Catalog::zones( (int) $r['airport_id'], false, (int) $r['party_id'] ?: null ) ),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_zone( self::body( $r ) ) ),
			)
		);
		self::route(
			'/zones/(?P<id>\d+)',
			array(
				'PUT'    => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_zone( self::body( $r ), (int) $r['id'] ) ),
				'DELETE' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::archive_zone( (int) $r['id'] ) ),
			)
		);

		self::route(
			'/zones/(?P<id>\d+)/suggest',
			array(
				'GET' => static function ( WP_REST_Request $r ) {
					$zone = ATC_Catalog::zone( (int) $r['id'] );
					if ( ! $zone ) {
						return new WP_Error( 'atc_not_found', 'Zone not found.', array( 'status' => 404 ) );
					}
					$name    = trim( (string) ( $r['q'] ?? '' ) ) ?: $zone['name'];
					$airport = ATC_Catalog::airport( (int) $zone['airport_id'] );
					[ $list, $errors ] = ATC_Geo::shape_suggestions( sanitize_text_field( $name ), $airport );
					return rest_ensure_response( array( 'query' => $name, 'candidates' => $list, 'errors' => $errors ) );
				},
			)
		);
		self::route(
			'/zones/(?P<id>\d+)/tiles',
			array(
				'GET' => static function ( WP_REST_Request $r ) {
					$tiles = ATC_Catalog::zone_tiles( (int) $r['id'] );
					return is_wp_error( $tiles ) ? $tiles : rest_ensure_response( array( 'count' => count( $tiles ) ) );
				},
			)
		);
		self::route(
			'/zones/(?P<id>\d+)/import-tile',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return self::out( ATC_Catalog::import_zone_tile( (int) $r['id'], (int) ( $b['index'] ?? 0 ) ) );
				},
			)
		);
		self::route(
			'/zone-at',
			array(
				'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Catalog::zone_at( (int) $r['airport_id'], (float) $r['lat'], (float) $r['lng'], sanitize_text_field( (string) $r['place_id'] ) ) ),
			)
		);
		self::route(
			'/places',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response(
					ATC_Catalog::places(
						(int) $r['airport_id'],
						array(
							'zone_id'   => (int) $r['zone_id'],
							'unmatched' => (bool) $r['unmatched'],
							'search'    => (string) $r['search'],
						)
					)
				),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_place( self::body( $r ) ) ),
			)
		);
		self::route(
			'/places/import',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return rest_ensure_response( ATC_Catalog::import_places( (int) ( $b['airport_id'] ?? 0 ), (array) ( $b['lines'] ?? array() ) ) );
				},
			)
		);
		self::route(
			'/places/(?P<id>\d+)',
			array(
				'PUT'    => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return self::out( ATC_Catalog::set_place_zone( (int) $r['id'], $b['zone_id'] ?? null ) );
				},
				'DELETE' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::archive_place( (int) $r['id'] ) ),
			)
		);

		self::route(
			'/providers',
			array(
				'GET'  => static function () {
					$rows = ATC_Catalog::parties( 'provider' );
					$info  = ATC_Directory::list_info();
					$flags = ATC_Partner::flags();
					foreach ( $rows as &$row ) {
						$row['flag']   = $flags[ (int) $row['id'] ] ?? null;
						$row['portal'] = ATC_Partner::portal_state( (int) $row['id'] );
						$row['group']  = ATC_Partner::invite_group( $row );
						$row          += $info[ (int) $row['id'] ] ?? array( 'city' => '', 'country' => '', 'iata' => '', 'link' => 'none', 'link_page' => '' );
					}
					return rest_ensure_response( array( 'providers' => $rows, 'invite_test_to' => (string) ATC_Settings::get( 'invite_test_to' ) ) );
				},
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_party( self::body( $r ) ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)',
			array(
				'GET' => static function ( WP_REST_Request $r ) {
					$id    = (int) $r['id'];
					$party = ATC_Catalog::party( $id );
					if ( ! $party ) {
						return new WP_Error( 'atc_not_found', 'Provider not found.', array( 'status' => 404 ) );
					}
					return rest_ensure_response(
						array(
							'provider' => $party,
							'services' => ATC_Catalog::services( $id ),
							'vehicles' => ATC_Catalog::vehicles( $id ),
							'drivers'  => ATC_Trips::drivers( $id ),
							'fleet'    => ATC_Partner::fleet( $id ),
							'documents' => ATC_Partner::documents( $id ),
							'doc_types' => ATC_Partner::doc_types(),
							'steps'     => ATC_Partner::steps( $id ),
							'payout'    => ATC_Partner::payout_summary( $id ),
							'portal'    => ATC_Partner::portal_state( $id ),
							'prices'    => ATC_Catalog::price_table( $id ),
							'place'     => ATC_Directory::list_info()[ $id ] ?? null,
							'last_seen' => ATC_Partner::last_seen( $id ),
							'blocks'    => ATC_Blocks::list( $id ),
							'closure'   => ATC_Closure::state( $id ),
						)
					);
				},
				'PUT' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_party( self::body( $r ), (int) $r['id'] ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/invite',
			array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::invite( (int) $r['id'] ) ) ),
		);
		self::route(
			'/providers/(?P<id>\d+)/fleet',
			array( 'PUT' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::save_fleet( (int) $r['id'], self::body( $r ), true ) ) ),
		);
		self::route(
			'/directory/claim-invites',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( $r['airports'] ? array( 'rows' => ATC_Directory::claim_batch( array_map( 'intval', explode( ',', (string) $r['airports'] ) ) ) ) : ATC_Directory::claim_invites() ),
				'POST' => static function ( WP_REST_Request $r ) {
					$b    = self::body( $r );
					$to   = ! empty( $b['test'] ) ? ( is_email( (string) ( $b['test_to'] ?? '' ) ) ? (string) $b['test_to'] : wp_get_current_user()->user_email ) : '';
					$airs = array_map( 'intval', (array) ( $b['airports'] ?? array() ) );
					return self::out( ATC_Directory::send_claim_invites( (int) ( $b['limit'] ?? 20 ) ?: 20, $to, $airs ) );
				},
			)
		);
		self::route( '/content/seed-routes', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Content::seed_routes( ! empty( self::body( $r )['existing'] ), (string) ( self::body( $r )['file'] ?? 'cancun-routes.json' ) ) ) ) );
		self::route( '/content', array( 'GET' => static fn() => rest_ensure_response( ATC_Content::overview() ) ) );
		self::route( '/coverage', array( 'GET' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Coverage::report( ! empty( $r['fresh'] ) ) ) ) );
		self::route( '/coverage/add-airports', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Coverage::add_missing_airports( max( 1, min( 60, (int) ( self::body( $r )['limit'] ?? 30 ) ) ) ) ) ) );
		self::route( '/airport-guides', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Airport_Guides::save( self::body( $r ) ) ) ) );
		self::route( '/airport-guides/import', array( 'POST' => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Airport_Guides::import( self::body( $r ) ) ) ) );
		self::route( '/airport-guides/missing', array( 'GET' => static fn() => rest_ensure_response( ATC_Airport_Guides::missing() ) ) );
		self::route( '/booking-pages/sync', array( 'POST' => static fn() => rest_ensure_response( ATC_Booking_Pages::sync() ) ) );
		self::route( '/booking-pages', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Booking_Pages::save( self::body( $r ) ) ) ) );
		self::route(
			'/coverage/find',
			array(
				'GET'  => static fn() => rest_ensure_response( ATC_Finder::batch_status() ),
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return rest_ensure_response( ATC_Finder::queue( (array) ( $b['airports'] ?? array() ), (int) ( $b['want'] ?? 5 ), ! isset( $b['invite'] ) || ! empty( $b['invite'] ) ) );
				},
			)
		);
		self::route( '/coverage/park', array( 'POST' => static function ( WP_REST_Request $r ) { $b = self::body( $r ); return self::out( ATC_Coverage::park( (string) ( $b['iata'] ?? '' ), (string) ( $b['reason'] ?? '' ), (string) ( $b['note'] ?? '' ) ) ); } ) );
		self::route( '/coverage/add-airport', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Coverage::add_from_place( (string) ( self::body( $r )['place'] ?? '' ) ) ) ) );
		self::route( '/coverage/volume', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Coverage::save_volume( self::body( $r ) ) ) ) );
		self::route( '/content/(?P<id>\\d+)', array( 'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Content::airport( (int) $r['id'] ) ) ) );
		self::route(
			'/providers/onboarding',
			array( 'GET' => static fn() => rest_ensure_response( array( 'rows' => ATC_Partner::onboarding() ) ) ),
		);
		self::route(
			'/media/blog-images',
			array( 'GET' => static fn() => rest_ensure_response( array( 'csv' => ATC_Media_Import::blog_images_csv() ) ) ),
		);
		self::route(
			'/fleet/csv',
			array( 'GET' => static fn() => rest_ensure_response( array( 'csv' => ATC_Partner::fleet_csv() ) ) ),
		);
		self::route(
			'/providers/invite-all',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					global $wpdb;
					$group = (string) ( self::body( $r )['group'] ?? '' );
					$ids   = array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . ATC_Schema::table( 'parties' ) . " WHERE type = 'provider' AND invited_at IS NULL AND status NOT IN ('archived','suspended') AND email IS NOT NULL AND email <> '' ORDER BY id" ) );
					if ( in_array( $group, array( 'live', 'applied', 'former' ), true ) ) {
						$ids = array_values( array_filter( $ids, static fn( $id ) => ATC_Partner::invite_group( ATC_Catalog::party( $id ) ) === $group ) );
					}
					$sent = 0;
					$fail = array();
					foreach ( array_slice( $ids, 0, 40 ) as $id ) {
						if ( 'active' === ATC_Partner::portal_state( $id )['state'] ) {
							continue;
						}
						$res = ATC_Partner::invite( $id );
						if ( is_wp_error( $res ) ) {
							$fail[] = ATC_Catalog::party( $id )['name'] . ': ' . $res->get_error_message();
						} else {
							++$sent;
						}
					}
					return rest_ensure_response( array( 'sent' => $sent, 'failed' => $fail, 'remaining' => max( 0, count( $ids ) - 40 ), 'test_to' => (string) ATC_Settings::get( 'invite_test_to' ) ) );
				},
			)
		);
		self::route(
			'/import',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$json = $r->get_json_params();
					if ( is_array( $json ) && is_array( $json['data'] ?? null ) ) {
						return rest_ensure_response( ATC_Migration::import( $json['data'], ! empty( $json['dry_run'] ) ) );
					}
					$files = $r->get_file_params();
					if ( empty( $files['file']['tmp_name'] ) || ! is_uploaded_file( $files['file']['tmp_name'] ) ) {
						return new WP_Error( 'atc_import', 'Choose the import file first.', array( 'status' => 400 ) );
					}
					if ( $files['file']['size'] > 20 * MB_IN_BYTES ) {
						return new WP_Error( 'atc_import', 'The file is too large.', array( 'status' => 400 ) );
					}
					$data = json_decode( (string) file_get_contents( $files['file']['tmp_name'] ), true ); // phpcs:ignore
					if ( ! is_array( $data ) ) {
						return new WP_Error( 'atc_import', 'The file could not be read.', array( 'status' => 400 ) );
					}
					return rest_ensure_response( ATC_Migration::import( $data, '1' === (string) $r['dry_run'] ) );
				},
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/prices',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( ATC_Prices::grid( (int) $r['id'], (int) $r['airport_id'] ?: (int) ( ATC_Prices::airports_for( (int) $r['id'] )[0]['id'] ?? 0 ) ) ),
				'POST' => static function ( WP_REST_Request $r ) {
					$b   = self::body( $r );
					$aid = (int) ( $b['airport_id'] ?? 0 );
					$res = ATC_Prices::save( (int) $r['id'], $aid, (array) ( $b['cells'] ?? array() ), false, true );
					return is_wp_error( $res ) ? $res : rest_ensure_response( $res + array( 'grid' => ATC_Prices::grid( (int) $r['id'], $aid ) ) );
				},
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/prices/extract',
			array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Prices::extract( (string) ( self::body( $r )['name'] ?? '' ), (string) ( self::body( $r )['type'] ?? '' ), (string) ( self::body( $r )['data'] ?? '' ) ) ) )
		);
		self::route(
			'/providers/(?P<id>\d+)/prices/preview',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return self::out( ATC_Prices::preview( (int) $r['id'], (int) ( $b['airport_id'] ?? 0 ), (array) ( $b['rows'] ?? array() ) ) );
				},
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/prices/apply',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b   = self::body( $r );
					$aid = (int) ( $b['airport_id'] ?? 0 );
					$res = ATC_Prices::apply( (int) $r['id'], $aid, (array) ( $b['lines'] ?? array() ), (array) ( $b['places'] ?? array() ), (array) ( $b['vehicles'] ?? array() ), (string) ( $b['basis'] ?? 'retail' ), (array) ( $b['found'] ?? array() ) );
					return is_wp_error( $res ) ? $res : rest_ensure_response( $res + array( 'grid' => ATC_Prices::grid( (int) $r['id'], $aid ) ) );
				},
			)
		);
		self::route( '/zones/proposed', array( 'GET' => static fn() => rest_ensure_response( ATC_Prices::proposed_zones() ) ) );
		self::route(
			'/zones/(?P<id>\d+)/decide',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return self::out( ATC_Prices::decide_zone( (int) $r['id'], ! empty( $b['approve'] ) ) );
				},
			)
		);
		self::route(
			'/documents/(?P<id>\d+)',
			array(
				'DELETE' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::delete_document( (int) $r['id'] ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/zones',
			array(
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::save_own_zone( (int) $r['id'], self::body( $r ) ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/zones/(?P<zid>\d+)',
			array(
				'PUT' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::save_own_zone( (int) $r['id'], self::body( $r ), (int) $r['zid'] ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/notes',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( array( 'notes' => ATC_Partner::team_notes( (int) $r['id'] ) ) ),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::add_team_note( (int) $r['id'], self::body( $r ) ) ),
			)
		);
		self::route(
			'/documents/(?P<id>\d+)/preview',
			array(
				'GET' => static fn( WP_REST_Request $r ) => self::out( ATC_Partner::preview_document( (int) $r['id'], max( 1, (int) ( $r['page'] ?? 1 ) ) ) ),
			)
		);
		self::route( '/providers/(?P<id>\\d+)/documents', array( 'POST' => static function ( WP_REST_Request $r ) {
			$b = self::body( $r );
			return self::out( ATC_Partner::upload_document_team( (int) $r['id'], (string) ( $b['type'] ?? '' ), (string) ( $b['filename'] ?? '' ), (string) ( $b['content_b64'] ?? '' ), (string) ( $b['expires_on'] ?? '' ) ) );
		} ) );
		self::route(
			'/documents/(?P<id>\d+)/review',
			array(
				'POST' => static function ( WP_REST_Request $r ) {
					$b = self::body( $r );
					return self::out( ATC_Partner::review_document( (int) $r['id'], (string) ( $b['status'] ?? '' ), (string) ( $b['note'] ?? '' ) ) );
				},
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/surcharges',
			array(
				'GET'  => static fn( WP_REST_Request $r ) => rest_ensure_response( array( 'rules' => ATC_Surcharges::list( (int) $r['id'] ) ) ),
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Surcharges::add( (int) $r['id'], self::body( $r ) ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/surcharges/(?P<sid>\d+)',
			array( 'DELETE' => static fn( WP_REST_Request $r ) => self::out( ATC_Surcharges::delete( (int) $r['id'], (int) $r['sid'] ) ) )
		);
		self::route(
			'/providers/(?P<id>\d+)/services',
			array(
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_service( (int) $r['id'], self::body( $r ) ) ),
			)
		);
		self::route(
			'/providers/(?P<id>\d+)/vehicles',
			array(
				'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_vehicle( (int) $r['id'], self::body( $r ) ) ),
			)
		);
		self::route( '/providers/(?P<id>\d+)/drivers', array( 'POST' => static fn( WP_REST_Request $r ) => self::out( ATC_Trips::add_driver( (int) $r['id'], self::body( $r ) ) ) ) );
		self::route( '/providers/(?P<id>\d+)/drivers/(?P<did>\d+)', array( 'PUT' => static fn( WP_REST_Request $r ) => self::out( ATC_Trips::update_driver( (int) $r['id'], (int) $r['did'], self::body( $r ) ) ) ) );
		self::route(
			'/providers/(?P<id>\d+)/vehicles/(?P<vid>\d+)',
			array(
				'PUT'    => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::save_vehicle( (int) $r['id'], self::body( $r ), (int) $r['vid'] ) ),
				'DELETE' => static fn( WP_REST_Request $r ) => self::out( ATC_Catalog::archive_vehicle( (int) $r['id'], (int) $r['vid'] ) ),
			)
		);
	}
}
