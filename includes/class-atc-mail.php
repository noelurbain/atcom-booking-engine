<?php
/**
 * Emails about bookings: confirmation, new booking for the provider (and a copy for our team), changes,
 * cancellations, the "finish your booking" reminder, the day-before reminder and the review request.
 *
 * While the setting "invite_test_to" is filled in (test site), every email meant for a provider goes there
 * instead, like provider invitations. Travelers get theirs at the email they typed.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Mail {

	public static function init(): void {
		add_action( 'atc_booking_confirmed', array( __CLASS__, 'booking_confirmed' ) );
		add_action( 'atc_hourly', array( __CLASS__, 'hourly' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_filter( 'wp_mail', array( __CLASS__, 'brand_plain' ), 20 );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'from_name' ) );
		add_filter( 'wp_mail_from', array( __CLASS__, 'from_email' ) );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'atc_hourly' ) ) {
			wp_schedule_event( time() + 300, 'hourly', 'atc_hourly' );
		}
	}

	/* ---------- Sending ---------- */

	private static function from(): string {
		return 'Airport Transportation <' . ATC_Settings::get( 'from_email' ) . '>';
	}

	public static function send( string $to, string $subject, string $html, array $opts = array() ): bool {
		if ( ! is_email( $to ) ) {
			return false;
		}
		// Traveler emails go out in the language they booked in (stored on the booking at checkout).
		$lang = (string) ( $opts['lang'] ?? '' );
		$keep = (array) ( $opts['keep'] ?? array() );
		if ( '' === $lang && ! empty( $opts['booking_id'] ) && class_exists( 'ATC_Checkout' ) ) {
			$bk = ATC_Checkout::find( '', (int) $opts['booking_id'] );
			if ( $bk && strtolower( (string) $bk['email'] ) === strtolower( $to ) ) {
				$lang   = (string) ( $bk['snap']['lang'] ?? '' );
				$keep[] = (string) $bk['number'];
			}
		}
		// Provider and affiliate emails go out in the company's language (picked in the portal, else its
		// country's), only once every text of that email is translated: never half English (7 Dec 2026).
		$partner = false;
		if ( '' === $lang && ! empty( $opts['lang_complete'] ) ) {
			$lang    = (string) $opts['lang_complete']; // only if fully translated (claim invites by country)
			$partner = true;
		} elseif ( '' === $lang && 'team' !== ( $opts['kind'] ?? '' ) && class_exists( 'ATC_I18n' ) && strtolower( $to ) !== strtolower( (string) ATC_Settings::get( 'from_email' ) ) ) {
			$pid = (int) ( $opts['party_id'] ?? 0 ) ?: ATC_I18n::party_by_email( $to );
			if ( $pid ) {
				$lang    = ATC_I18n::party_lang( $pid );
				$partner = true;
			}
		}
		if ( '' !== $lang && 'en' !== $lang && class_exists( 'ATC_I18n' ) ) {
			[ $sub_l, $html_l ] = ATC_I18n::mail( $subject, $html, $lang, $keep );
			if ( ! $partner || 0 === ATC_I18n::$mail_missing ) {
				$subject = $sub_l;
				$html    = $html_l;
			}
		}
		$headers = array( 'Content-Type: text/html; charset=UTF-8', 'From: ' . self::from() );
		if ( ! empty( $opts['reply_to'] ) && is_email( $opts['reply_to'] ) ) {
			$headers[] = 'Reply-To: ' . $opts['reply_to'];
		}
		$ok = wp_mail( $to, $subject, $html, $headers );
		ATC_Install::log( 'mail', (int) ( $opts['booking_id'] ?? 0 ), $ok ? 'sent' : 'failed', array( 'kind' => $opts['kind'] ?? '', 'to' => self::mask( $to ) ) );
		return $ok;
	}

	/** Jobs to run after the response has gone back to the browser (so a click never waits on the mail server). */
	private static array $later = array();

	public static function defer( callable $job ): void {
		if ( ! self::$later ) {
			add_action( 'shutdown', array( __CLASS__, 'run_later' ), 1 );
		}
		self::$later[] = $job;
	}

	public static function run_later(): void {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request(); // the browser has its answer; the emails go out now
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		ignore_user_abort( true );
		foreach ( self::$later as $job ) {
			try {
				$job();
			} catch ( \Throwable $e ) {
				ATC_Install::log( 'mail', 0, 'deferred_failed', array( 'error' => $e->getMessage() ) );
			}
		}
		self::$later = array();
	}

	/** Reminder: the required documents are still missing. $left = days before a pause (0: no pause planned). */
	public static function provider_docs( array $p, array $missing, int $left, bool $paused ): void {
		$list = '<ul style="margin:0 0 12px;padding-left:20px">' . implode( '', array_map( static fn( $m ) => '<li>' . self::e( $m ) . '</li>', $missing ) ) . '</ul>';
		if ( $paused ) {
			$body = self::p( self::e( $p['name'] ) . ' is paused: travelers cannot book you until we have these documents:' ) . $list . self::p( 'Upload them in the portal and we switch you back on after checking them.' );
			self::send( self::provider_to( $p ), 'Your listing is paused: documents missing', self::wrap( 'Your listing is paused', $body, 'Upload documents', home_url( '/portal/documents/' ) ), array( 'kind' => 'provider_docs' ) );
			return;
		}
		$body = self::p( 'You are live and taking bookings. To keep it that way, we still need these documents from ' . self::e( $p['name'] ) . ':' ) . $list
			. self::p( 'Upload a PDF or a photo of each one in the portal. It takes two minutes.' )
			. ( $left > 0 ? self::p( '<strong>If we do not have them in ' . (int) $left . ' days, we pause your listing.</strong>' ) : '' );
		self::send( self::provider_to( $p ), 'Documents needed to keep you live', self::wrap( 'Your documents', $body, 'Upload documents', home_url( '/portal/documents/' ) ), array( 'kind' => 'provider_docs' ) );
	}

	public static function provider_doc_expiring( array $p, string $doc, string $date ): void {
		$body = self::p( 'Your ' . self::e( $doc ) . ' expires on ' . self::e( $date ) . '. Upload the new one in the portal before then so you stay live.' );
		self::send( self::provider_to( $p ), 'Your ' . $doc . ' expires on ' . $date, self::wrap( 'A document expires soon', $body, 'Upload documents', home_url( '/portal/documents/' ) ), array( 'kind' => 'provider_doc_expiring' ) );
	}

	/** A provider went live on its own: what to do now, and exactly what travelers can book them for. */
	public static function provider_live( array $p ): void {
		$pay  = empty( ATC_Partner::payout_summary( (int) $p['id'] )['set'] );
		$body = self::p( self::e( ( $p['contact_name'] ? 'Hi ' . $p['contact_name'] . ', ' : '' ) . $p['name'] . ' is now live: travelers can find and book you.' ) )
			. self::p( 'The table below shows your prices, vehicles and waiting times, and what you get paid for each trip. Bookings at these prices are firm. To change anything, use Prices and Vehicles in your portal before your first booking, or simply reply to this email.', true )
			. self::price_sheet( (int) $p['id'] )
			. self::p( 'Confirm each booking in the portal as soon as it arrives.' )
			. ( $pay ? self::p( 'Add your payout details: we hold your payments until you do.' ) : '' )
			. self::p( 'Upload your documents (permit and insurance) if you have not yet.' );
		self::send( self::provider_to( $p ), 'You are live on Airport Transportation: your prices', self::wrap( 'You are live', $body, 'Open my prices', home_url( '/portal/prices/' ) ), array( 'kind' => 'provider_live' ) );
	}

	/** The same table sent on its own (from Control, or after big price changes): "this is what travelers book you at". */
	public static function provider_price_sheet( int $party_id ) {
		$p = ATC_Catalog::party( $party_id );
		if ( ! $p || 'provider' !== ( $p['type'] ?? '' ) ) {
			return new WP_Error( 'atc_not_found', 'Provider not found.', array( 'status' => 404 ) );
		}
		$hid   = false;
		$sheet = self::price_sheet( $party_id, $hid );
		if ( '' === $sheet ) {
			return new WP_Error( 'atc_empty', 'This provider has no live prices.', array( 'status' => 409 ) );
		}
		$body = self::p( self::e( ( $p['contact_name'] ? 'Hi ' . $p['contact_name'] . ', ' : 'Hello, ' ) . 'here are the prices and vehicles travelers can book ' . $p['name'] . ' at on Airport Transportation today.' ) )
			. self::p( 'Bookings at these prices are firm, so each one should be a price you are happy to drive for. "You get" is what we pay you for the whole trip' . ( $hid ? '' : '; the traveler pays the price on the left' ) . '. To change anything, open your portal or simply reply to this email and we will do it for you.', true )
			. $sheet;
		$sent = self::send( self::provider_to( $p ), 'Your live prices on Airport Transportation', self::wrap( 'Your prices and vehicles', $body, 'Open my prices', home_url( '/portal/prices/' ) ), array( 'kind' => 'provider_price_sheet' ) );
		ATC_Install::log( 'party', $party_id, 'price_sheet_sent', array( 'sent' => (bool) $sent ) );
		return array( 'sent' => (bool) $sent, 'to' => self::provider_to( $p ) );
	}

	/**
	 * Every live price of a provider, per airport: vehicle, passengers and bags, free waiting, zone, and for one way
	 * and round trip what the traveler pays and what the provider gets. Empty when nothing is live.
	 */
	public static function price_sheet( int $party_id, &$hid = null ): string {
		$hid = false;
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.iata, a.name airport, v.name vehicle, v.sort, s.max_passengers pax, s.max_bags bags, s.free_wait_minutes wait, z.name zone, pr.direction, pr.retail_cents, pr.provider_cents
				FROM ' . ATC_Schema::table( 'services' ) . ' s
				JOIN ' . ATC_Schema::table( 'airports' ) . ' a ON a.id = s.airport_id
				JOIN ' . ATC_Schema::table( 'vehicle_types' ) . ' v ON v.id = s.vehicle_type_id
				JOIN ' . ATC_Schema::table( 'prices' ) . ' pr ON pr.service_id = s.id
				JOIN ' . ATC_Schema::table( 'zones' ) . " z ON z.id = pr.zone_id AND z.status = 'active'
				WHERE s.party_id = %d AND s.status = 'live'
				ORDER BY a.iata, v.sort, z.name, pr.direction",
				$party_id
			),
			ARRAY_A
		); // phpcs:ignore
		if ( ! $rows ) {
			return '';
		}
		$by = array();
		foreach ( $rows as $r ) {
			$k                                   = $r['iata'] . '|' . $r['vehicle'] . '|' . $r['zone'];
			$by[ $r['iata'] ]['name']            = $r['airport'];
			$by[ $r['iata'] ]['rows'][ $k ]      = ( $by[ $r['iata'] ]['rows'][ $k ] ?? array() ) + array( 'vehicle' => $r['vehicle'], 'pax' => (int) $r['pax'], 'bags' => (int) $r['bags'], 'wait' => (int) $r['wait'], 'zone' => $r['zone'] );
			$by[ $r['iata'] ]['rows'][ $k ][ $r['direction'] ] = array( (int) $r['retail_cents'], (int) $r['provider_cents'] );
			// Emails show providers only what they get; the traveler price is in the portal's Prices page (Noel, 14 Dec 2026).
			$by[ $r['iata'] ]['hide'] = true;
			$hid                      = true;
		}
		$usd = static fn( $c ) => 'USD ' . number_format( $c / 100, 2 );
		$th  = 'padding:8px 6px;border-bottom:2px solid #15171C;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.03em;text-align:left;color:#6D6D71';
		$td  = 'padding:8px 6px;border-bottom:1px solid #ECE8E1;font-size:13px;line-height:1.4;vertical-align:top';
		$out = '';
		foreach ( $by as $iata => $a ) {
			$out .= '<p style="margin:18px 0 6px;font-size:15px;font-weight:800">' . self::e( $a['name'] . ' (' . $iata . ')' ) . '</p>'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 10px"><tr>'
				. '<th style="' . $th . '">Vehicle</th><th style="' . $th . '">Destination zone</th><th style="' . $th . '">One way</th><th style="' . $th . '">Round trip</th></tr>';
			foreach ( $a['rows'] as $r ) {
				$hide = ! empty( $a['hide'] );
				$cell = static function ( $x ) use ( $usd, $hide ) {
					return $x ? ( $hide ? '' : 'Traveler pays ' . $usd( $x[0] ) . '<br>' ) . '<strong>You get ' . $usd( $x[1] ) . '</strong>' : '<span style="color:#6D6D71">Not offered</span>';
				};
				$out .= '<tr><td style="' . $td . '"><strong>' . self::e( $r['vehicle'] ) . '</strong><br><span style="color:#6D6D71">Up to ' . $r['pax'] . ' passengers, ' . $r['bags'] . ' bags<br>' . self::e( ATC_Catalog::wait_label( $r['wait'] ) ) . '</span></td>'
					. '<td style="' . $td . '">' . self::e( $r['zone'] ) . '</td>'
					. '<td style="' . $td . '">' . $cell( $r['one_way'] ?? null ) . '</td>'
					. '<td style="' . $td . '">' . $cell( $r['round_trip'] ?? null ) . '</td></tr>';
			}
			$out .= '</table>';
		}
		return $out;
	}

	/** A copy of the Provider Agreement the provider just accepted, with the date and version. */
	public static function agreement_copy( array $p ): void {
		$a    = ATC_Partner::agreement();
		$body = self::p( 'You accepted the Airport Transportation Provider Agreement (version ' . self::e( $a['version'] ) . ') for ' . self::e( $p['name'] ) . ' on ' . gmdate( 'Y-m-d H:i' ) . ' UTC. Keep this copy for your records. You can also read it any time in the portal.' )
			. '<div style="font-size:14px;line-height:1.55">' . ATC_Partner::agreement_html() . '</div>';
		self::send( self::provider_to( $p ), 'Your Provider Agreement (version ' . $a['version'] . ')', self::wrap( 'Your Provider Agreement', $body, 'Open the portal', home_url( '/portal/agreement/' ) ), array( 'kind' => 'agreement_copy' ) );
	}

	/** Provider emails go to the test inbox while it is set. Booking emails go to their "emails for bookings" address when they gave one. */
	private static function provider_to( array $party, bool $booking = false ): string {
		$test = trim( (string) ATC_Settings::get( 'invite_test_to' ) );
		if ( '' !== $test ) {
			return $test;
		}
		$be = trim( (string) ( $party['booking_email'] ?? '' ) );
		return $booking && is_email( $be ) ? $be : (string) ( $party['email'] ?? '' );
	}

	/** "Send a test alert" in the portal: a test email to the address that gets new bookings. Returns that address masked, or ''. */
	public static function test_alert( int $party_id ): string {
		$p = ATC_Catalog::party( $party_id );
		if ( ! $p ) {
			return '';
		}
		$to = self::provider_to( $p, true );
		if ( ! is_email( $to ) ) {
			return '';
		}
		$body = self::p( 'Hi ' . self::e( ( $p['contact_name'] ?? '' ) ?: $p['name'] ) . ', this is a test from the portal. New bookings arrive at this address, in your portal and as alerts on the devices where you turned them on.' )
			. self::p( 'If this email landed in spam, mark it as “not spam” so you never miss a booking.' );
		$sent = self::send( $to, '🔔 Test alert · Airport Transportation', self::wrap( 'Test alert', $body, 'Open the portal', home_url( '/portal/bookings/' ) ), array( 'kind' => 'provider_test' ) );
		return $sent ? self::mask( $to ) : '';
	}

	private static function mask( string $email ): string {
		$p = explode( '@', $email );
		return substr( $p[0], 0, 2 ) . '…@' . ( $p[1] ?? '' );
	}

	/* ---------- Layout ---------- */

	public static function e( $t ): string {
		return esc_html( (string) $t );
	}

	/** A value that is never translated (names, places, codes): kept as is in the traveler's language. */
	private static function nt( $t ): string {
		return '<span translate="no">' . esc_html( (string) $t ) . '</span>';
	}

	/** The email frame: logo line, title, body, an optional button, footer. */
	public static function wrap( string $title, string $body, string $button = '', string $url = '', string $pre = '' ): string {
		$btn  = $button && $url ? '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px"><tr><td style="background:#FBA53E;border-radius:10px"><a href="' . esc_url( $url ) . '" style="display:inline-block;padding:14px 26px;font-weight:800;font-size:15px;color:#15171C;text-decoration:none">' . self::e( $button ) . '</a></td></tr></table>' : '';
		$logo = ATC_URL . 'assets/img/email-logo.png';
		$site = 'AirportTransportation.com';
		return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="color-scheme" content="light only"><title>' . self::e( $title ) . '</title></head>'
			. '<body style="margin:0;background:#EEEBE5;font-family:Manrope,Segoe UI,Helvetica,Arial,sans-serif;color:#15171C">'
			. '<span style="display:none;max-height:0;overflow:hidden">' . self::e( $pre ) . '</span>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#EEEBE5"><tr><td align="center" style="padding:24px 12px">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:16px;overflow:hidden">'
			. '<tr><td style="background:#15171C;padding:22px 28px;border-bottom:4px solid #FBA53E"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
			. '<td style="vertical-align:middle"><img src="' . esc_url( $logo ) . '" width="160" height="53" alt="Airport Transportation" style="display:block;border:0;color:#FFFFFF;font-size:20px;font-weight:800"></td>'
			. '<td align="right" style="vertical-align:middle;color:#B9B6AF;font-size:12px;line-height:1.5;letter-spacing:.03em">We take you to<br>your destination</td>'
			. '</tr></table></td></tr>'
			. '<tr><td style="padding:30px 28px">'
			. '<h1 style="margin:0 0 14px;font-size:24px;line-height:1.25;color:#15171C">' . self::e( $title ) . '</h1>'
			. $body . $btn
			. '</td></tr>'
			. '<tr><td style="background:#15171C;padding:20px 28px">'
			. '<p style="margin:0 0 6px;font-size:13px;font-weight:700;color:#E6E4DF">Airport Transportation · ' . $site . '</p>'
			. '<p style="margin:0;font-size:12px;line-height:1.6;color:#8E8B85">We take you to your destination. Questions? Just reply to this email.</p>'
			. '</td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * Every plain-text email the site sends (our older notices and WordPress's own, like password resets)
	 * gets the same branded design. Emails that are already HTML are left alone.
	 */
	public static function brand_plain( array $args ): array {
		$msg     = (string) ( $args['message'] ?? '' );
		$headers = $args['headers'] ?? array();
		$hstr    = is_array( $headers ) ? implode( "\n", $headers ) : (string) $headers;
		if ( '' === trim( $msg ) || false !== stripos( $hstr, 'content-type' ) || preg_match( '/<(html|p|br|div|table|a)[\s>\/]/i', $msg ) ) {
			return $args;
		}
		if ( 'text/plain' !== apply_filters( 'wp_mail_content_type', 'text/plain' ) ) {
			return $args;
		}
		$text = preg_replace( '/<(https?:\/\/[^>\s]+)>/', '$1', str_replace( "\r\n", "\n", $msg ) );
		$html = '';
		foreach ( preg_split( '/\n{2,}/', trim( $text ) ) as $para ) {
			$html .= self::p( nl2br( make_clickable( esc_html( $para ) ) ) );
		}
		$html = preg_replace( '/<a href=/', '<a style="color:#C9761A;word-break:break-all" href=', $html );
		$args['message'] = self::wrap( preg_replace( '/^(\\[[^\\]]*\\]\\s*)+/', '', wp_specialchars_decode( (string) $args['subject'] ) ), $html );
		if ( is_array( $headers ) ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		} else {
			$headers = trim( $headers . "\nContent-Type: text/html; charset=UTF-8" );
		}
		$args['headers'] = $headers;
		return $args;
	}

	/** Three sample emails to our own inbox, to check the design: a booking confirmation, a provider notice and a WordPress password email. */
	public static function samples(): array {
		$to   = ATC_Settings::get( 'from_email' );
		$body = self::p( 'Hi Maria, your private transfer is booked. Keep this email: it has everything you need on the day.' )
			. self::table(
				array(
					array( 'Booking', 'ATSAMPLE01' ),
					array( 'Pickup', 'Miami Airport (MIA) · Fri 4 Dec, 14:30' ),
					array( 'Drop-off', 'Fontainebleau, Miami Beach' ),
					array( 'Vehicle', 'Premium SUV · 3 adults' ),
					array( 'Total paid', 'USD 148.00 · Visa •••• 4242' ),
				)
			)
			. self::box( '<span style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#5A3303">Service code</span><br><span style="font-size:28px;font-weight:800;letter-spacing:.08em;font-family:Menlo,Consolas,monospace">K7Q2</span><br>Show it to your driver when you meet: it confirms your ride.', '#FBA53E', '#FBA53E' )
			. self::p( 'Best regards,<br><strong>Cristian Flores</strong><br>Customer Service, Airport Transportation' );
		$sent   = array();
		$sent[] = self::send( $to, '[Sample 1/3] Booking confirmed: ATSAMPLE01 · MIA Fri 4 Dec', self::wrap( 'You’re booked.', $body, 'View or change your booking', home_url( '/' ), 'Sample of the booking confirmation.' ) );
		$sent[] = wp_mail( $to, '[Sample 2/3] You are live on Airport Transportation', "Good news: Sample Limo is approved. Travelers can now book you in the zones and vehicles you set up.\n\n" . home_url( '/portal/' ) . "\n\nIf you really can't find the answer you are looking for, you can send a WhatsApp message to +1 786 943 8732.\n\nNoel" );
		$sent[] = wp_mail( $to, '[Sample 3/3] [Airport Transportation] Password Reset', "Someone has requested a password reset for the following account:\n\nSite Name: Airport Transportation\n\nUsername: sample\n\nIf this was a mistake, ignore this email and nothing will happen.\n\nTo reset your password, visit the following address:\n\n<" . home_url( '/wp-login.php' ) . ">\n" );
		return array( 'to' => $to, 'sent' => $sent );
	}

	public static function from_name( string $name ): string {
		return 'WordPress' === $name ? 'Airport Transportation' : $name;
	}

	public static function from_email( string $email ): string {
		return 0 === strpos( $email, 'wordpress@' ) && is_email( ATC_Settings::get( 'from_email' ) ) ? ATC_Settings::get( 'from_email' ) : $email;
	}

	public static function p( string $html ): string {
		return '<p style="margin:0 0 12px;font-size:15px;line-height:1.55">' . $html . '</p>';
	}

	/** Two-column details table. Values are escaped here unless marked raw. */
	public static function table( array $rows ): string {
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:14px 0;border-top:1px solid #ECE8E1">';
		foreach ( $rows as $r ) {
			if ( null === $r || '' === (string) $r[1] ) {
				continue;
			}
			$val  = ! empty( $r[2] ) ? $r[1] : self::e( $r[1] );
			$out .= '<tr><td style="padding:10px 12px 10px 0;border-bottom:1px solid #ECE8E1;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#6D6D71;vertical-align:top;width:34%">' . self::e( $r[0] ) . '</td><td style="padding:10px 0;border-bottom:1px solid #ECE8E1;font-size:14px;line-height:1.5">' . $val . '</td></tr>';
		}
		return $out . '</table>';
	}

	public static function box( string $html, string $bg = '#FFF4E5', string $border = '#FAD7A8' ): string {
		return '<div style="background:' . $bg . ';border:1px solid ' . $border . ';border-radius:14px;padding:14px 16px;margin:14px 0;font-size:14px;line-height:1.5">' . $html . '</div>';
	}

	/* ---------- Booking facts ---------- */

	public static function local( ?string $utc, string $tz, string $format = 'D j M Y, H:i' ): string {
		if ( ! $utc ) {
			return '';
		}
		try {
			return wp_date( $format, strtotime( $utc . ' UTC' ), new DateTimeZone( $tz ?: 'UTC' ) );
		} catch ( Exception $e ) {
			return $utc;
		}
	}

	private static function pax( array $b ): string {
		$a = (int) $b['adults'];
		$c = (int) $b['children'];
		return $a . ( 1 === $a ? ' adult' : ' adults' ) . ( $c ? ', ' . $c . ( 1 === $c ? ' child' : ' children' ) : '' );
	}

	/** "2 suitcases, 1 carry-on" with the right singular or plural. */
	private static function bags( int $s, int $c ): string {
		return $s . ( 1 === $s ? ' suitcase' : ' suitcases' ) . ', ' . $c . ( 1 === $c ? ' carry-on' : ' carry-ons' );
	}

	/** Short route for a subject line: "ARN → Sheraton Stockholm Hotel" (or the other way for a departure). */
	public static function subject_route( array $b ): string {
		$s     = $b['snap'];
		$iata  = (string) ( $s['iata'] ?? '' );
		$place = trim( explode( ',', (string) ( $s['to'] ?? '' ) )[0] );
		if ( mb_strlen( $place ) > 34 ) {
			$place = rtrim( mb_substr( $place, 0, 32 ) ) . '…';
		}
		if ( '' === $place ) {
			return $iata;
		}
		$arrival = ! ATC_Checkout::leg( $b, 'departure' ) || ATC_Checkout::leg( $b, 'arrival' );
		return $arrival ? $iata . ' → ' . $place : $place . ' → ' . $iata;
	}

	/** Minutes from now to the earliest pickup still on, or null. */
	public static function minutes_to_pickup( array $b ): ?int {
		$min = null;
		foreach ( (array) $b['legs'] as $l ) {
			if ( 'cancelled' === ( $l['status'] ?? '' ) || empty( $l['pickup_at'] ) ) {
				continue;
			}
			$m   = (int) floor( ( strtotime( $l['pickup_at'] . ' UTC' ) - time() ) / 60 );
			$min = null === $min ? $m : min( $min, $m );
		}
		return $min;
	}

	/** "PICKUP IN 1H 25M" when the pickup is under 2 hours away (a last-minute booking), else ''. */
	public static function urgent_label( array $b ): string {
		$m = self::minutes_to_pickup( $b );
		if ( null === $m || $m >= 120 ) {
			return '';
		}
		$m = max( 0, $m );
		return 'PICKUP IN ' . ( $m >= 60 ? intdiv( $m, 60 ) . 'H ' : '' ) . ( $m % 60 ) . 'M';
	}

	/** How providers reach us: digital first; WhatsApp messages only when they can't find the answer. */
	public static function provider_help_html(): string {
		$wa     = (string) ATC_Settings::get( 'ops_whatsapp' );
		$digits = preg_replace( '/\D/', '', $wa );
		return self::p( '<span style="color:#6D6D71;font-size:13px">Airport Transportation is a largely automated platform: bookings, changes and questions go through the portal, its tickets and email, and our team answers there. If you really can’t find the answer you are looking for, you can send a WhatsApp message to <a href="https://wa.me/' . esc_attr( $digits ) . '" style="color:#9A5605">' . self::e( $wa ) . '</a>.</span>' );
	}

	/** First pickup in local time, for subject lines: "Sat 28 Nov 12:40". */
	private static function subject_when( array $b ): string {
		return self::local( $b['legs'][0]['pickup_at'] ?? null, (string) ( $b['snap']['timezone'] ?? 'UTC' ), 'D j M H:i' );
	}

	/** The rows every booking email shares. $for_provider adds what the driver needs. */
	/** Our team's view of a booking: who drives it and the money, then the trip as the provider sees it. */
	public static function team_rows( array $b ): array {
		$rows = self::trip_rows( $b, true );
		$p    = ATC_Checkout::provider( $b );
		$prov = array_sum( array_map( static fn( $l ) => 'cancelled' === $l['status'] ? 0 : (int) $l['provider_cents'], (array) $b['legs'] ) ) + ATC_Extras::totals( (int) $b['id'] )['provider'];
		$add  = array(
			array( 'Provider', $p ? $p['name'] . ( $p['email'] ? ' · ' . $p['email'] : '' ) . ( $p['phone'] ? ' · ' . $p['phone'] : '' ) : 'None yet: give it to a provider in Control' ),
			array( 'Money', 'Traveler pays ' . ATC_Book::money( (int) $b['total_cents'] ) . ' · provider gets ' . ATC_Book::money( $prov ) . ' · we keep ' . ATC_Book::money( (int) $b['total_cents'] - $prov ) ),
		);
		array_splice( $rows, 1, 0, $add );
		return $rows;
	}

	public static function trip_rows( array $b, bool $for_provider = false ): array {
		$s   = $b['snap'];
		$tz  = (string) ( $s['timezone'] ?? 'UTC' );
		$d   = (array) ( $s['details'] ?? array() );
		$arr  = ATC_Checkout::leg( $b, 'arrival' );
		$ret  = ATC_Checkout::leg( $b, 'departure' );
		$one  = $b['legs'][0] ?? array();
		$hn   = ! empty( $d['hotel_name'] ) ? ' (hotel booking under ' . $d['hotel_name'] . ')' : '';
		$rows = array( array( 'Reservation', self::nt( $b['number'] ), true ) );
		if ( $arr ) {
			$rows[] = array( 'Arrival', self::e( self::local( $arr['flight_time'] ?? $arr['pickup_at'] ?? null, $tz ) ) . ( ! empty( $arr['flight_number'] ) ? ' · ' . self::nt( trim( $arr['flight_airline'] . ' ' . $arr['flight_number'] ) ) : ' · flight not given yet' ), true );
			$rows[] = array( 'From', self::nt( $arr['from_place'] ), true );
			$rows[] = array( 'To', self::nt( $arr['to_place'] ) . ( $hn ? self::e( ' (hotel booking under ' ) . self::nt( $d['hotel_name'] ) . ')' : '' ), true );
		}
		if ( $ret ) {
			$flight = ! empty( $ret['flight_number'] ) ? ' · flight ' . self::nt( trim( $ret['flight_airline'] . ' ' . $ret['flight_number'] ) ) . ( $ret['flight_time'] ? ' at ' . self::e( self::local( $ret['flight_time'], $tz, 'H:i' ) ) : '' ) : '';
			if ( $arr ) {
				$rows[] = array( 'Return pickup', self::e( self::local( $ret['pickup_at'], $tz ) ) . ' at ' . self::nt( $ret['from_place'] ) . $flight, true );
			} else {
				$rows[] = array( 'Pickup', self::e( self::local( $ret['pickup_at'], $tz ) ) . $flight, true );
				$rows[] = array( 'From', self::nt( $ret['from_place'] ) . ( $hn ? self::e( ' (hotel booking under ' ) . self::nt( $d['hotel_name'] ) . ')' : '' ), true );
				$rows[] = array( 'To', self::nt( $ret['to_place'] ), true );
			}
		}
		$arr = $one;
		$veh = (string) ( $s['vehicle'] ?? '' );
		if ( '' === $veh && ! empty( $one['service_id'] ) ) { // Old-site bookings: no vehicle in the snapshot, take it from the ride's service.
			global $wpdb;
			$veh = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT v.name FROM ' . $wpdb->prefix . 'atc_services s JOIN ' . $wpdb->prefix . 'atc_vehicle_types v ON v.id = s.vehicle_type_id WHERE s.id = %d', (int) $one['service_id'] ) );
		}
		$rows[] = array( 'Vehicle', '<span>' . self::e( '' !== $veh ? $veh : 'Vehicle' ) . '</span><span>, private</span>', true );
		$rows[] = array( 'Passengers', '<span>' . self::e( self::pax( $b ) ) . '</span> · <span>' . self::bags( (int) ( $arr['suitcases'] ?? 0 ), (int) ( $arr['carry_ons'] ?? 0 ) ) . '</span>', true );
		$xl = ATC_Extras::lines( (int) $b['id'] );
		if ( $xl ) {
			$rows[] = array( 'Extras', implode( ', ', array_map( static fn( $x ) => $x['label'] . ( $for_provider ? ' (you get ' . ATC_Book::money( $x['provider'] ) . ')' : '' ), $xl ) ) );
		}
		if ( $for_provider ) {
			$rows[] = array( 'Lead traveler', self::nt( $b['first_name'] . ' ' . $b['last_name'] ), true );
			$rows[] = array( 'Mobile', $b['phone'] . ( ! empty( $s['whatsapp'] ) ? ' (WhatsApp)' : '' ) );
		}
		if ( ! empty( $d['notes'] ) ) {
			$rows[] = array( 'Notes for the driver', self::nt( $d['notes'] ), true );
		}
		return $rows;
	}

	private static function meeting_html( array $b ): string {
		if ( ! ATC_Checkout::leg( $b, 'arrival' ) ) {
			$ret = ATC_Checkout::leg( $b, 'departure' );
			return '<h2 style="margin:22px 0 8px;font-size:17px">Meeting your driver</h2>' . self::p( 'Your driver waits at the entrance or lobby of <strong translate="no">' . self::e( $ret['from_place'] ?? '' ) . '</strong> at the pickup time, with a sign with your name.' );
		}
		$s   = $b['snap'];
		$aid = (int) ( $s['airport_id'] ?? 0 );
		if ( ! $aid && ! empty( $s['iata'] ) ) {
			$a   = ATC_Search::find_airport( (string) $s['iata'] );
			$aid = $a ? (int) $a['id'] : 0;
		}
		$m   = ATC_Meeting::for_booking( $aid, (int) ( $b['legs'][0]['party_id'] ?? 0 ) );
		$out = '<h2 style="margin:22px 0 8px;font-size:17px">Meeting your driver at ' . self::nt( ( $s['iata'] ?? '' ) ?: ( $s['airport'] ?? '' ) ) . '</h2>';
		foreach ( $m['sets'] as $set ) {
			if ( '' !== $set['terminal'] ) {
				$out .= '<p style="margin:10px 0 4px;font-weight:800;color:#9A5605">' . self::e( $set['terminal'] ) . '</p>';
			}
			$out .= '<ol style="margin:0 0 8px;padding-left:20px;font-size:14px;line-height:1.5">';
			foreach ( $set['steps'] as $st ) {
				$out .= '<li style="margin:0 0 6px"><strong>' . self::e( $st['title'] ) . '</strong>' . ( '' !== $st['text'] ? '<br>' . self::e( $st['text'] ) : '' ) . '</li>';
			}
			$out .= '</ol>';
		}
		return $out;
	}

	private static function provider_html( array $b ): string {
		$p = ATC_Checkout::provider( $b );
		if ( ! $p ) {
			return '';
		}
		$lines = '<strong translate="no">' . self::e( $p['name'] ) . '</strong> operates your transfer.';
		if ( ! empty( $p['phone'] ) ) {
			$digits = preg_replace( '/\D/', '', (string) $p['phone'] );
			$lines .= '<br>Phone: <a href="tel:+' . esc_attr( $digits ) . '" style="color:#9A5605">' . self::e( $p['phone'] ) . '</a> · <a href="https://wa.me/' . esc_attr( $digits ) . '" style="color:#9A5605">WhatsApp</a>';
		}
		$lines .= '<br><span style="color:#6D6D71">Contact them on the day of your transfer. To change your flight, hotel or time, use Manage booking so the change reaches them in writing.</span>';
		return self::box( $lines, '#FFFFFF', '#ECE8E1' );
	}

	private static function free_until( array $b ): string {
		$first = $b['legs'][0]['pickup_at'] ?? null;
		if ( ! $first ) {
			return '';
		}
		$until = gmdate( 'Y-m-d H:i:s', strtotime( $first . ' UTC' ) - (int) ATC_Settings::get( 'free_cancel_hours' ) * HOUR_IN_SECONDS );
		return strtotime( $until . ' UTC' ) > time() ? self::local( $until, (string) ( $b['snap']['timezone'] ?? 'UTC' ) ) : '';
	}

	private static function team( string $subject, string $html ): void {
		self::send( (string) ATC_Settings::get( 'from_email' ), $subject, $html, array( 'kind' => 'team' ) );
	}

	private static function provider_party( array $b ): ?array {
		$pid = (int) ( $b['legs'][0]['party_id'] ?? 0 );
		// The Local partner (estimated prices) is us: no provider emails for it.
		return $pid && ! ATC_Estimates::is( $pid ) ? ATC_Catalog::party( $pid ) : null;
	}

	/* ---------- The emails ---------- */

	/** Paid: the traveler's confirmation, the provider's new booking, a copy for us. */
	public static function booking_confirmed( int $booking_id, bool $traveler_only = false ): void {
		$b = ATC_Checkout::find( '', $booking_id );
		if ( ! $b ) {
			return;
		}
		$key  = ATC_Checkout::key_of( $b );
		$b    = ATC_Checkout::find( '', $booking_id );
		$url  = ATC_Checkout::reservation_url( $b['number'], $key );
		$s    = $b['snap'];
		$free = self::free_until( $b );
		$card = ! empty( $s['card']['last4'] ) ? ' · ' . ucfirst( (string) $s['card']['brand'] ) . ' •••• ' . $s['card']['last4'] : '';
		if ( ATC_Estimates::on_hold( $b ) ) {
			self::booking_on_hold( $b, $url, $card, $traveler_only );
			return;
		}

		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', your private transfer is booked. Keep this email: it has everything you need on the day.' )
			. self::table( array_merge( self::trip_rows( $b ), array( 'cash_hold' === ( $s['payment'] ?? '' ) ? array( 'Pay your driver in cash', self::e( ATC_Book::money( (int) $b['total_cents'] ) ) . ' · card held as a guarantee' . ( $card ? self::nt( $card ) : '' ), true ) : array( 'Total paid', self::e( ATC_Fx::money( $b, (int) $b['total_cents'] ) ) . ( $card ? self::nt( $card ) : '' ), true ) ) ) )
			. self::box( '<span style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#5A3303">Service code</span><br><span translate="no" style="font-size:28px;font-weight:800;letter-spacing:.08em;font-family:Menlo,Consolas,monospace">' . self::e( $b['service_code'] ) . '</span><br>Show it to your driver when you meet: it confirms your ride.', '#FBA53E', '#FBA53E' )
			. self::meeting_html( $b )
			. self::provider_html( $b )
			. ( $free ? self::box( '<strong style="color:#1E6B3A">Free cancellation</strong> until ' . self::e( $free ) . ' (local time), in Manage booking.', '#E8F4EC', '#CFE6D7' ) : '' );
		self::send( $b['email'], 'Booking confirmed: ' . $b['number'] . ' · ' . ( $s['iata'] ?? '' ) . ' ' . self::local( $b['legs'][0]['pickup_at'] ?? null, (string) ( $s['timezone'] ?? 'UTC' ), 'D j M' ), self::wrap( 'You’re booked.', $body, 'View or change your booking', $url, 'Reservation ' . $b['number'] . ' is confirmed.' ), array( 'booking_id' => $booking_id, 'kind' => 'confirmation' ) );

		if ( $traveler_only ) {
			return;
		}
		self::provider_new( $b );
		$urgent = self::urgent_label( $b );
		self::team( ( $urgent ? '⚡ LAST-MINUTE · ' . $urgent . ' · ' : '' ) . '🚗 NEW BOOKING · ' . ATC_Book::money( (int) $b['total_cents'] ) . ' · ' . self::subject_route( $b ) . ' · ' . self::subject_when( $b ) . ' · ' . ( ATC_Checkout::provider_name( $b ) ?: 'NO PROVIDER' ) . ' · ' . $b['number'],self::wrap( 'New booking ' . $b['number'], ( $urgent ? self::box( '<strong>Last-minute booking: ' . self::e( strtolower( $urgent ) ) . '.</strong> Make sure the provider has seen it.', '#FDECEA', '#F3C2BC' ) : '' ) . self::p( '<strong>' . self::e( ATC_Checkout::provider_name( $b ) ?: 'No provider yet' ) . '</strong> · ' . self::e( ATC_Book::money( (int) $b['total_cents'] ) ) ) . self::table( self::team_rows( $b ) ), 'Open in Control', home_url( '/control/bookings/' . $b['number'] . '/' ) ) );
		ATC_Push::to_team( array( 'title' => ( $urgent ? '⚡ Last-minute · ' . strtolower( $urgent ) : '🚗 New booking' ) . ' · ' . ATC_Book::money( (int) $b['total_cents'] ), 'body' => self::subject_route( $b ) . ' · ' . self::subject_when( $b ) . ' · ' . ( ATC_Checkout::provider_name( $b ) ?: 'no provider yet' ) . ' · ' . $b['number'], 'url' => '/control/bookings/' . $b['number'] . '/', 'tag' => 'team-' . $b['number'], 'urgent' => (bool) $urgent ) );
	}

	/**
	 * Booked at an estimated price: the card is held, we confirm the driver within 24 hours.
	 * No provider email (our team finds one); the team gets a "find a provider" email.
	 */
	private static function booking_on_hold( array $b, string $url, string $card, bool $traveler_only ): void {
		$s    = $b['snap'];
		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', thank you, we received your booking. Within 24 hours we confirm the local company that drives you and send you their details and your voucher.' )
			. self::box( 'Your card is <strong>on hold for ' . self::e( ATC_Fx::money( $b, (int) $b['total_cents'] ) ) . '</strong>' . ( $card ? self::nt( $card ) : '' ) . ', <strong>not charged</strong>. We charge it only when your driver is confirmed. If we can’t confirm one, we release the hold and you pay nothing.', '#FFF4E5', '#FBD9A6' )
			. self::table( array_merge( self::trip_rows( $b ), array( array( 'Price', ATC_Fx::money( $b, (int) $b['total_cents'] ) . ' (on hold)' ) ) ) )
			. self::p( 'If you have a question, just reply to this email.' );
		self::send( $b['email'], 'Booking received: ' . $b['number'] . ' · we’re confirming your driver', self::wrap( 'We’re confirming your driver', $body, 'View your booking', $url, 'Reservation ' . $b['number'] . ' is received. Your card is on hold, not charged.' ), array( 'booking_id' => (int) $b['id'], 'kind' => 'confirmation_hold' ) );
		if ( $traveler_only ) {
			return;
		}
		$pay = (int) round( (int) $b['total_cents'] * ATC_Estimates::SHARE );
		self::team(
			'🟡 ESTIMATED PRICE · FIND A PROVIDER · ' . ATC_Book::money( (int) $b['total_cents'] ) . ' · ' . self::subject_route( $b ) . ' · ' . self::subject_when( $b ) . ' · ' . $b['number'],
			self::wrap( 'Find a provider for ' . $b['number'], self::p( 'Booked at an estimated price. The card is <strong>on hold</strong> (not charged) for about 6 days. Give the ride to a provider in Control: that charges the card. A provider can get up to <strong>' . self::e( ATC_Book::money( $pay ) ) . '</strong>.' ) . self::p( 'We emailed the companies at this airport for their price' . ( ! empty( $s['estimate_quote'] ) ? ' (request ' . self::e( (string) $s['estimate_quote'] ) . ')' : '' ) . '. If nobody takes it, the hold is released by itself before it runs out and the traveler is told.' ) . self::table( self::team_rows( $b ) ), 'Open in Control', home_url( '/control/bookings/' . $b['number'] . '/' ) )
		);
		ATC_Push::to_team( array( 'title' => '🟡 Find a provider · ' . ATC_Book::money( (int) $b['total_cents'] ), 'body' => self::subject_route( $b ) . ' · ' . self::subject_when( $b ) . ' · card on hold · ' . $b['number'], 'url' => '/control/bookings/' . $b['number'] . '/', 'tag' => 'team-' . $b['number'], 'urgent' => true ) );
	}

	private static function provider_amount( array $b ): int {
		$sum = 0;
		foreach ( $b['legs'] as $l ) {
			$sum += (int) $l['provider_cents'];
		}
		return $sum;
	}

	public static function provider_new( array $b ): void {
		$p = self::provider_party( $b );
		if ( ! $p || ATC_Estimates::is( (int) $p['id'] ) ) {
			return;
		}
		$urgent = self::urgent_label( $b );
		$body   = ( $urgent ? self::box( '<strong>Last-minute booking: ' . self::e( strtolower( $urgent ) ) . '.</strong> Please confirm it in the portal now. If you can’t do it, press <strong>Can’t do it</strong> on the booking in the portal right away: there is no penalty for a last-minute booking you haven’t confirmed.', '#FDECEA', '#F3C2BC' ) : '' )
			. self::p( 'Hi ' . self::e( $p['contact_name'] ?: $p['name'] ) . ', you have a new booking.' )
			. self::table( array_merge( self::trip_rows( $b, true ), array( array( 'You get paid', ATC_Book::money( self::provider_amount( $b ) ) ) ) ) )
			. self::box( 'Please <strong>confirm</strong> you got this booking in the portal. At pickup, your driver asks the traveler for the <strong>service code</strong> on their voucher and types it in the portal: that completes the trip.' )
			. self::p( '<span style="color:#6D6D71">If anything here can’t work for you, hand the ride back in the portal or reply to this email right away.</span>' )
			. self::provider_help_html();
		self::send( self::provider_to( $p, true ), ( $urgent ? '⚡ LAST-MINUTE · ' . $urgent . ' · ' : '' ) . '🚗 NEW BOOKING · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ) . ' · you get ' . ATC_Book::money( self::provider_amount( $b ) ) . ' · ' . $b['number'],self::wrap( 'New booking ' . $b['number'], $body, 'Confirm in the portal', home_url( '/portal/bookings/' . $b['number'] . '/' ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'provider_new', 'reply_to' => ATC_Settings::get( 'from_email' ) ) );
		ATC_Push::to_party( (int) $p['id'], array( 'title' => $urgent ? '⚡ Last-minute booking · ' . strtolower( $urgent ) : '🚗 New booking · ' . $b['number'], 'body' => self::subject_when( $b ) . ' · ' . self::subject_route( $b ) . ' · you get ' . ATC_Book::money( self::provider_amount( $b ) ) . '. Tap to confirm.', 'url' => '/portal/bookings/' . $b['number'] . '/', 'tag' => 'bk-' . $b['number'], 'urgent' => (bool) $urgent ) );
		do_action( 'atc_provider_event', (int) $p['id'], 'booking.new', (string) $b['number'] ); // API webhooks
	}

	/** The traveler changed something: both sides get the new details. */
	public static function booking_changed( array $b, array $changes ): void {
		$key  = ATC_Checkout::key_of( $b );
		$list = '<ul style="margin:0 0 12px;padding-left:20px;font-size:14px;line-height:1.5">';
		foreach ( $changes as $c ) {
			$list .= '<li>' . self::e( $c ) . '</li>';
		}
		$list .= '</ul>';
		self::send( $b['email'], 'Booking updated: ' . $b['number'], self::wrap( 'Your booking is updated', self::p( 'We saved your changes and told your provider:' ) . $list . self::table( self::trip_rows( $b ) ), 'View your booking', ATC_Checkout::reservation_url( $b['number'], $key ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'changed' ) );
		$p = self::provider_party( $b );
		if ( $p ) {
			self::send( self::provider_to( $p, true ), '✏️ BOOKING CHANGED · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ) . ' · ' . $b['number'],self::wrap( 'Booking ' . $b['number'] . ' changed', self::p( 'The traveler changed:' ) . $list . self::table( self::trip_rows( $b, true ) ), 'Open the booking', home_url( '/portal/bookings/' . $b['number'] . '/' ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'provider_changed' ) );
			ATC_Push::to_party( (int) $p['id'], array( 'title' => '✏️ Booking changed · ' . $b['number'], 'body' => implode( ' · ', array_slice( $changes, 0, 3 ) ) . ' · ' . self::subject_when( $b ), 'url' => '/portal/bookings/' . $b['number'] . '/', 'tag' => 'bk-' . $b['number'] ) );
			do_action( 'atc_provider_event', (int) $p['id'], 'booking.changed', (string) $b['number'] ); // API webhooks
		}
	}

	public static function booking_cancelled( array $b, int $refund_cents ): void {
		$released = 'released' === ( $b['snap']['payment'] ?? '' );
		$sorry    = $released && 'no_provider' === ( $b['snap']['release_why'] ?? '' );
		$body = ( $sorry ? self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', we’re sorry: we couldn’t confirm a local driver for your trip at this price, so we cancelled reservation <strong translate="no">' . self::e( $b['number'] ) . '</strong>.' ) : self::p( 'Reservation <strong translate="no">' . self::e( $b['number'] ) . '</strong> is cancelled.' ) )
			. ( $released ? self::box( '<strong style="color:#1E6B3A">Your card was not charged.</strong> We released the hold of ' . self::e( ATC_Fx::money( $b, (int) $b['total_cents'] ) ) . '. Some banks take a few days to remove it from your statement.', '#E8F4EC', '#CFE6D7' ) : '' )
			. ( $refund_cents ? self::box( '<strong style="color:#1E6B3A">Refund: ' . self::e( ATC_Fx::money( $b, $refund_cents ) ) . '</strong> to the card you paid with. Banks usually show it within 5 to 10 days.', '#E8F4EC', '#CFE6D7' ) : '' )
			. self::table( self::trip_rows( $b ) )
			. ( $sorry ? self::p( 'If you still need a ride, reply to this email and we’ll do our best to help.' ) : '' );
		self::send( $b['email'], ( $sorry ? 'We couldn’t confirm your driver: ' : 'Booking cancelled: ' ) . $b['number'], self::wrap( $sorry ? 'We couldn’t confirm your driver' : 'Your booking is cancelled', $body, 'Book again', home_url( '/' ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'cancelled' ) );
		$p = self::provider_party( $b );
		if ( $p && ! ATC_Estimates::is( (int) $p['id'] ) ) {
			self::send( self::provider_to( $p, true ), '❌ CANCELLED, DON’T SEND A DRIVER · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ) . ' · ' . $b['number'],self::wrap( 'Booking ' . $b['number'] . ' is cancelled', self::p( 'The traveler cancelled. Please don’t send a driver.' ) . self::table( self::trip_rows( $b, true ) ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'provider_cancelled' ) );
			ATC_Push::to_party( (int) $p['id'], array( 'title' => '❌ Cancelled · don’t send a driver', 'body' => $b['number'] . ' · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ), 'url' => '/portal/bookings/' . $b['number'] . '/', 'tag' => 'bk-' . $b['number'], 'urgent' => true ) );
			do_action( 'atc_provider_event', (int) $p['id'], 'booking.cancelled', (string) $b['number'] ); // API webhooks
		}
		self::team( '❌ CANCELLED · ' . self::subject_route( $b ) . ' · ' . self::subject_when( $b ) . ' · refund ' . ATC_Book::money( $refund_cents ) . ' · ' . $b['number'],self::wrap( 'Cancelled ' . $b['number'], self::p( 'Refund ' . self::e( ATC_Book::money( $refund_cents ) ) ) . ( empty( $b['snap']['cancel_reason'] ) ? '' : self::p( '<strong>Reason:</strong> ' . self::e( $b['snap']['cancel_reason'] ) . ( empty( $b['snap']['cancel_note'] ) ? '' : ' — ' . self::e( $b['snap']['cancel_note'] ) ) ) ) . self::table( self::team_rows( $b ) ) ) );
		ATC_Push::to_team( array( 'title' => '❌ Cancelled · ' . $b['number'], 'body' => self::subject_route( $b ) . ' · ' . self::subject_when( $b ) . ' · refund ' . ATC_Book::money( $refund_cents ), 'url' => '/control/bookings/' . $b['number'] . '/', 'tag' => 'team-' . $b['number'] ) );
	}

	/** A provider no longer does a ride (our team gave it to someone else). */
	public static function provider_removed( array $b, int $party_id ): void {
		$p = ATC_Catalog::party( $party_id );
		if ( ! $p || ATC_Estimates::is( $party_id ) ) {
			return;
		}
		self::send( self::provider_to( $p, true ), '↩️ RIDE MOVED, DON’T SEND A DRIVER · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ) . ' · ' . $b['number'],self::wrap( 'Booking ' . $b['number'] . ' moved', self::p( 'Our team gave this ride to another provider. Please don’t send a driver. Nothing to do on your side.' ) . self::table( self::trip_rows( $b ) ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'provider_removed' ) );
		ATC_Push::to_party( (int) $p['id'], array( 'title' => '↩️ Ride moved · don’t send a driver', 'body' => $b['number'] . ' · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ), 'url' => '/portal/bookings/', 'tag' => 'bk-' . $b['number'], 'urgent' => true ) );
		do_action( 'atc_provider_event', (int) $p['id'], 'booking.moved', (string) $b['number'] ); // API webhooks
	}

	/** The traveler's ride is now run by another provider. */
	public static function traveler_provider_changed( array $b ): void {
		if ( ! is_email( (string) $b['email'] ) ) {
			return; // some old-site bookings came over without the traveler's email
		}
		$legacy = ! empty( $b['snap']['legacy'] );
		$key    = $legacy ? '' : ATC_Checkout::key_of( $b );
		$same   = $legacy ? 'Everything else stays the same, including your price: there is nothing to pay.' : 'Everything else stays the same, including your price and service code.';
		$html   = self::wrap( 'You have a new provider', self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', another local provider now runs your transfer. ' . $same ) . self::provider_html( $b ) . self::table( self::trip_rows( $b ) ), $legacy ? '' : 'View your booking', $legacy ? '' : ATC_Checkout::reservation_url( $b['number'], $key ) );
		self::send( $b['email'], 'Your transfer ' . $b['number'] . ': new provider', $html, array( 'booking_id' => (int) $b['id'], 'kind' => 'provider_changed' ) );
	}

	/** Part of the payment refunded, booking still on. */
	public static function refund_only( array $b, int $amount ): void {
		if ( $amount <= 0 ) {
			return;
		}
		$key = ATC_Checkout::key_of( $b );
		self::send( $b['email'], 'Refund on booking ' . $b['number'], self::wrap( 'We refunded ' . ATC_Fx::money( $b, $amount ), self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', we refunded <strong>' . self::e( ATC_Fx::money( $b, $amount ) ) . '</strong> to the card you paid with. Banks usually show it within 5 to 10 days. Your booking stays as it is.' ), 'View your booking', ATC_Checkout::reservation_url( $b['number'], $key ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'refund' ) );
	}

	/** Tickets: our team is told about a new ticket or a reply from the traveler or provider. */
	public static function ticket_team( int $id, string $what ): void {
		$t = ATC_Tickets::get( $id );
		if ( is_wp_error( $t ) ) {
			return;
		}
		$last = end( $t['messages'] );
		$body = self::p( self::e( $what . ' on ' . $t['ref'] . ( $t['booking'] ? ', booking ' . $t['booking'] : '' ) . ' (' . $t['type_name'] . ').' ) )
			. ( $last ? self::box( '<strong>' . self::e( $last['name'] ) . '</strong><br>' . nl2br( self::e( $last['body'] ) ) ) : '' )
			. ( $t['urgent'] ? self::p( '<strong>Urgent:</strong> answer today.' ) : self::p( 'First reply due within 48 hours.' ) );
		ATC_Push::to_team( array( 'title' => ( $t['urgent'] ? '⚡ ' : '💬 ' ) . $what . ' · ' . $t['ref'], 'body' => $t['subject'] . ( $last ? ': ' . mb_substr( (string) $last['body'], 0, 140 ) : '' ), 'url' => '/control/tickets/' . $id . '/', 'tag' => 'ticket-' . $id, 'urgent' => (bool) $t['urgent'] ) );
		self::team( ( $t['urgent'] ? '[Urgent] ' : '' ) . $what . ': ' . $t['subject'] . ' (' . $t['ref'] . ')', self::wrap( $t['subject'], $body, 'Open the ticket', home_url( '/control/tickets/' . $id . '/' ) ) );
	}

	/** Tickets: our reply to the traveler or the provider. */
	public static function ticket_reply( int $id, string $to, string $text ): void {
		$t = ATC_Tickets::get( $id );
		if ( is_wp_error( $t ) || ! $t['booking'] && 'traveler' === $to ) {
			return;
		}
		$b = $t['booking'] ? ATC_Checkout::find( $t['booking'] ) : null;
		if ( 'traveler' === $to && $b ) {
			$url  = ATC_Checkout::reservation_url( $b['number'], ATC_Checkout::key_of( $b ) ) . '#help';
			$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', we replied about your booking <strong translate="no">' . self::e( $b['number'] ) . '</strong>:' ) . self::box( '<span translate="no">' . nl2br( self::e( $text ) ) . '</span>' ) . self::p( 'To answer, open your booking and write in the same conversation.' );
			self::send( $b['email'], 'About your booking ' . $b['number'], self::wrap( 'We replied to your message', $body, 'Open your booking', $url ), array( 'booking_id' => (int) $b['id'], 'kind' => 'ticket' ) );
		} elseif ( 'provider' === $to && $t['party_id'] ) {
			$p = ATC_Catalog::party( $t['party_id'] );
			if ( ! $p ) {
				return;
			}
			$body = self::p( 'Hi ' . self::e( $p['contact_name'] ?: $p['name'] ) . ', a message from our team' . ( $t['booking'] ? ' about booking <strong>' . self::e( $t['booking'] ) . '</strong>' : '' ) . ':' ) . self::box( nl2br( self::e( $text ) ) ) . self::p( 'Answer in the portal, under Tickets.' );
			ATC_Push::to_party( (int) $p['id'], array( 'title' => '💬 Message from Airport Transportation', 'body' => $t['subject'] . ': ' . mb_substr( $text, 0, 140 ), 'url' => '/portal/tickets/' . $id . '/', 'tag' => 'ticket-' . $id ) );
			self::send( self::provider_to( $p ), 'Airport Transportation: ' . $t['subject'] . ' (' . $t['ref'] . ')', self::wrap( $t['subject'], $body, 'Open in the portal', home_url( '/portal/tickets/' . $id . '/' ) ), array( 'kind' => 'ticket' ) );
		}
	}

	/** Booked for a client by an affiliate or our team: the client pays from this link. */
	public static function payment_link( array $b, string $url ): void {
		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', your airport transfer is ready to confirm. Check the details and pay securely by card to book it.' )
			. self::box( '<strong>Total: ' . self::e( ATC_Fx::money( $b, (int) $b['total_cents'] ) ) . '</strong><br>Free cancellation up to ' . (int) ATC_Settings::get( 'free_cancel_hours' ) . ' h before pickup.' )
			. self::table( self::trip_rows( $b, false ) )
			. self::p( 'The price is held for you; if it changed in the meantime, the payment page shows the current one before you pay.' );
		self::send( $b['email'], 'Confirm your airport transfer: ' . ATC_Fx::money( $b, (int) $b['total_cents'] ), self::wrap( 'Your airport transfer is ready to book', $body, 'Check and pay', $url ), array( 'booking_id' => (int) $b['id'], 'kind' => 'payment_link' ) );
	}

	/** Our team asked the traveler to pay more (an upgrade, an extra stop). */
	public static function charge_request( array $b, array $c ): void {
		$key  = ATC_Checkout::key_of( $b );
		$url  = add_query_arg( array( 'pay_extra' => $c['id'] ), ATC_Checkout::reservation_url( $b['number'], $key ) );
		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', there is a change on your booking <strong translate="no">' . self::e( $b['number'] ) . '</strong> with a price difference.' )
			. self::box( '<strong>' . self::e( $c['reason'] ) . '</strong><br><span style="font-size:20px;font-weight:700">' . self::e( ATC_Book::money( (int) $c['amount'] ) ) . '</span>' )
			. self::p( 'You pay it securely by card on the next page. Your booking stays as it is in the meantime.' )
			. self::table( self::trip_rows( $b, false ) );
		self::send( $b['email'], 'Amount to pay on booking ' . $b['number'] . ': ' . ATC_Book::money( (int) $c['amount'] ), self::wrap( 'Amount to pay: ' . ATC_Book::money( (int) $c['amount'] ), $body, 'Pay ' . ATC_Book::money( (int) $c['amount'] ), $url ), array( 'booking_id' => (int) $b['id'], 'kind' => 'charge' ) );
	}

	/** Payout sent: the statement for the provider. */
	public static function payout_statement( int $party_id, string $month, int $amount, string $reference, array $lines ): void {
		$p = ATC_Catalog::party( $party_id );
		if ( ! $p ) {
			return;
		}
		$rows = array();
		foreach ( $lines as $l ) {
			$rows[] = array( $l['date'] . ' · ' . $l['number'], $l['direction'] . ( $l['how'] ? ' · ' . $l['how'] : '' ) . ' · ' . ATC_Book::money( $l['amount'] ) );
		}
		$body = self::p( 'Hi ' . self::e( $p['contact_name'] ?: $p['name'] ) . ', we sent your payout for ' . ( 'affiliate' === $p['type'] ? 'commissions on trips' : 'rides' ) . ' completed up to ' . self::e( $month ) . '.' )
			. self::box( '<strong style="font-size:20px">' . self::e( ATC_Book::money( $amount ) ) . '</strong><br>Reference: ' . self::e( $reference ), '#E8F4EC', '#CFE6D7' )
			. self::table( $rows );
		self::send( self::provider_to( $p ), 'Payout sent: ' . ATC_Book::money( $amount ) . ' · ' . $month, self::wrap( 'Your payout for ' . $month, $body, 'Open the portal', home_url( '/portal/' ) ), array( 'kind' => 'payout' ) );
	}

	/** For our team: something on a booking needs a look. */
	public static function team_note( string $subject, string $intro, array $b, string $note ): void {
		ATC_Push::to_team( array( 'title' => $subject, 'body' => $intro, 'url' => '/control/bookings/' . $b['number'] . '/', 'tag' => 'team-' . $b['number'], 'urgent' => false !== strpos( $subject, '⚡' ) ) );
		self::team( $subject, self::wrap( $subject, self::p( self::e( $intro ) ) . self::box( nl2br( self::e( $note ) ) ) . self::table( self::team_rows( $b ) ), 'Open in Control', home_url( '/control/bookings/' . $b['number'] . '/' ) ) );
	}

	/** The provider has not confirmed a new booking in time: remind them, copy our team. */
	public static function provider_nudge( array $b ): void {
		$p = self::provider_party( $b );
		if ( ! $p ) {
			return;
		}
		$url  = home_url( '/portal/bookings/' . $b['number'] . '/' );
		$body = self::p( 'Please confirm you got booking <strong translate="no">' . self::e( $b['number'] ) . '</strong>. The traveler is counting on it.' ) . self::table( self::trip_rows( $b, true ) ) . self::provider_help_html();
		ATC_Push::to_party( (int) $p['id'], array( 'title' => '⏰ Please confirm booking ' . $b['number'], 'body' => self::subject_when( $b ) . ' · ' . self::subject_route( $b ) . '. The traveler is counting on it.', 'url' => '/portal/bookings/' . $b['number'] . '/', 'tag' => 'bk-' . $b['number'], 'urgent' => true ) );
		ATC_Push::to_team( array( 'title' => 'Not confirmed yet · ' . $b['number'], 'body' => ( $p['name'] ?? '' ) . ' · ' . self::subject_when( $b ) . ' · ' . self::subject_route( $b ), 'url' => '/control/bookings/' . $b['number'] . '/', 'tag' => 'team-' . $b['number'] ) );
		if ( ATC_Settings::get( 'provider_reminders' ) ) {
			self::send( self::provider_to( $p, true ), 'Please confirm booking ' . $b['number'], self::wrap( 'Please confirm booking ' . $b['number'], $body, 'Confirm in the portal', $url ), array( 'booking_id' => (int) $b['id'], 'kind' => 'provider_nudge' ) );
		}
		self::team( 'Not confirmed yet: ' . $b['number'] . ' · ' . ( $p['name'] ?? '' ), self::wrap( 'Not confirmed yet: ' . $b['number'], self::p( self::e( $p['name'] ?? '' ) . ' has not confirmed this booking within its confirmation time.' . ( ATC_Settings::get( 'provider_reminders' ) ? ' We reminded them.' : ' (Provider reminders are paused, so they were not reminded.)' ) . ' Call them, or give the booking to another provider in Control.' ) . self::table( self::team_rows( $b ) ), 'Open in Control', home_url( '/control/bookings/' . $b['number'] . '/' ) ) );
	}

	/**
	 * A personal "how was your ride?" from our team (signed Cristian Flores) for rides that never got the
	 * automatic rating emails (old-site bookings). Star links open the booking page with the rating chosen.
	 * $test_to sends the same email to another address and changes nothing on the booking.
	 */
	public static function review_ask_personal( array $b, string $test_to = '' ): bool {
		$key  = ATC_Checkout::key_of( $b );
		$url  = ATC_Checkout::reservation_url( $b['number'], $key );
		$air  = ! empty( $b['snap']['airport_id'] ) ? ATC_Catalog::airport( (int) $b['snap']['airport_id'] ) : null;
		if ( ! $air && ! empty( $b['snap']['iata'] ) ) {
			$air = ATC_Search::find_airport( (string) $b['snap']['iata'] );
		}
		$city = $air ? (string) ( $air['city'] ?: $air['name'] ) : (string) ( $b['snap']['airport'] ?? '' );
		$last = '';
		foreach ( (array) ( $b['legs'] ?? array() ) as $l ) {
			$last = max( $last, (string) $l['pickup_at'] );
		}
		$month = $last ? date_i18n( 'F', strtotime( $last . ' UTC' ) ) : '';
		$stars = '';
		for ( $i = 5; $i >= 1; $i-- ) {
			$stars .= '<a href="' . esc_url( add_query_arg( 'rate', $i, $url ) . '#rate' ) . '" style="display:inline-block;margin:0 6px 6px 0;padding:10px 14px;border:1px solid #ECE8E1;border-radius:12px;color:#15171C;text-decoration:none;font-weight:800"><span style="color:#E08A00">' . str_repeat( '★', $i ) . '</span> ' . $i . '</a>';
		}
		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ',' )
			. self::p( 'I’m Cristian from Airport Transportation. You rode with us' . ( $city ? ' in ' . self::nt( $city ) : '' ) . ( $month ? ' in ' . self::e( $month ) : '' ) . ', and I’d love to know how it went.' )
			. self::p( 'Could you rate your transfer? One tap on the stars is enough, and a few words help other travelers choose.' )
			. '<div style="margin:12px 0">' . $stars . '</div>'
			. self::p( 'If anything wasn’t right, choose 1 or 2 stars and I’ll get back to you personally.' )
			. self::p( 'Thank you for traveling with us,<br>Cristian Flores<br>Customer Service, Airport Transportation' );
		$subject = 'How was your transfer' . ( $city ? ' in ' . $city : '' ) . '?';
		$ok      = self::send( '' !== $test_to ? $test_to : $b['email'], $subject, self::wrap( 'How was your ride?', $body ), array( 'booking_id' => '' !== $test_to ? 0 : (int) $b['id'], 'kind' => 'review_personal' ) );
		if ( $ok && '' === $test_to ) {
			$b                         = ATC_Checkout::find( '', (int) $b['id'] );
			$b['snap']['review_asked'] = gmdate( 'Y-m-d H:i:s' );
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		}
		return $ok;
	}

	/** After a good provider rating: one email inviting a public review of Airport Transportation. */
	public static function public_review_invite( array $b, array $inv ): void {
		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', thank you for rating your ride. Airport Transportation is a small team, and a few words about booking with us on ' . self::nt( $inv['site'] ) . ' help other travelers find us. It takes a minute.' );
		self::send( $b['email'], 'One more favour? Review Airport Transportation on ' . $inv['site'], self::wrap( 'Thanks for your rating', $body, 'Review us on ' . $inv['site'], $inv['url'] ), array( 'booking_id' => (int) $b['id'], 'kind' => 'public_review', 'keep' => array( (string) $inv['site'] ) ) );
	}

	/** Manage booking: the link to a booking, sent to the email on it. */
	public static function manage_link( array $b ): void {
		$key = ATC_Checkout::key_of( $b );
		self::send( $b['email'], 'Your booking ' . $b['number'], self::wrap( 'Your booking ' . $b['number'], self::p( 'Here is the link to see, change or cancel your booking. It works on any device.' ), 'Open my booking', ATC_Checkout::reservation_url( $b['number'], $key ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'manage_link' ) );
	}

	/* ---------- Every hour ---------- */

	/**
	 * A personal follow-up to a traveler who started a booking and didn't pay, from our team (signed Cristian
	 * Flores), with the link back to their saved booking. Optional text replaces the middle paragraph.
	 */
	public static function followup_unpaid( string $number, string $text = '', bool $force = false ) {
		$b = ATC_Checkout::find( $number );
		if ( ! $b ) {
			return new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
		}
		if ( 'held' !== $b['status'] ) {
			return new WP_Error( 'atc_paid', 'This booking is not waiting for payment (' . $b['status'] . ').', array( 'status' => 409 ) );
		}
		$twin = ATC_Checkout::twin( $b );
		if ( $twin && 'paid' === $twin['kind'] ) {
			return new WP_Error( 'atc_twin', 'Already booked as ' . $twin['number'] . '.', array( 'status' => 409 ) );
		}
		if ( ! empty( $b['snap']['followup'] ) && ! $force ) {
			return new WP_Error( 'atc_sent', 'A follow-up was already sent on ' . $b['snap']['followup'] . ' UTC. Send "force": true to send again.', array( 'status' => 409 ) );
		}
		$key  = ATC_Checkout::key_of( $b );
		$b    = ATC_Checkout::find( $number );
		$url  = add_query_arg( array( 'b' => $b['number'], 'k' => $key ), home_url( '/checkout/' ) );
		$mid  = '' !== trim( $text ) ? implode( '', array_map( static fn( $l ) => self::p( esc_html( $l ) ), array_filter( array_map( 'trim', preg_split( '/\R/', trim( $text ) ) ) ) ) ) : self::p( 'Your details are saved, so it only takes a minute to finish: check your flight, then pay securely by card. The price is fixed for the vehicle, and you can cancel for free up to 24 hours before pickup.' ) . self::p( 'If something stopped you (a question about the vehicle, the luggage, the payment or anything else), just reply to this email and I’ll help you personally.' );
		$body = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', I saw you started booking your private transfer with us but didn’t finish.' )
			. self::table( self::trip_rows( $b ) ) . $mid
			. self::p( '<span translate="no">Cristian Flores</span><br>Customer Service, Airport Transportation' );
		$sent = self::send( (string) $b['email'], 'Can I help you finish your booking? (' . $b['number'] . ')', self::wrap( 'Your transfer is still waiting for you', $body, 'Finish my booking', $url ), array( 'booking_id' => (int) $b['id'], 'kind' => 'followup' ) );
		$b['snap']['followup'] = gmdate( 'Y-m-d H:i:s' );
		ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
		ATC_Bookings::add_note( $b['number'], $sent ? 'Personal follow-up emailed to ' . $b['email'] . ' (finish your booking).' : 'The follow-up email could not be sent.' );
		return array( 'sent' => (bool) $sent, 'number' => $b['number'], 'email' => $b['email'] );
	}

	/**
	 * Price sheets sent slowly: Control puts provider ids in a queue, and each hour a few go out
	 * (so replies and price fixes come in at a pace the team can handle).
	 */
	public static function queue_price_sheets( array $in ) {
		global $wpdb;
		$exclude = array_map( 'intval', (array) ( $in['exclude'] ?? array() ) );
		$ids     = $wpdb->get_col(
			"SELECT DISTINCT p.id FROM " . ATC_Schema::table( 'parties' ) . " p JOIN " . ATC_Schema::table( 'legacy' ) . " g ON g.object_type = 'party' AND g.new_id = p.id AND g.source = 'atcom-old'
			WHERE p.type = 'provider' AND p.status = 'live' AND p.email <> ''
			AND EXISTS (SELECT 1 FROM " . ATC_Schema::table( 'services' ) . ' s JOIN ' . ATC_Schema::table( 'prices' ) . " pr ON pr.service_id = s.id WHERE s.party_id = p.id AND s.status = 'live')
			AND NOT EXISTS (SELECT 1 FROM " . ATC_Schema::table( 'events' ) . " e WHERE e.object_type = 'party' AND e.object_id = p.id AND e.action = 'price_sheet_sent')
			ORDER BY p.id"
		); // phpcs:ignore
		$ids     = array_values( array_diff( array_map( 'intval', $ids ), $exclude ) );
		$per     = max( 1, min( 30, (int) ( $in['per_hour'] ?? 10 ) ) );
		if ( empty( $in['dry'] ) ) {
			update_option( 'atc_price_sheet_queue', array( 'ids' => $ids, 'per_hour' => $per, 'started' => gmdate( 'Y-m-d H:i:s' ), 'sent' => array() ), false );
		}
		return array( 'queued' => count( $ids ), 'per_hour' => $per, 'hours' => (int) ceil( count( $ids ) / $per ), 'dry' => ! empty( $in['dry'] ) );
	}

	public static function price_sheet_queue_status(): array {
		$q = get_option( 'atc_price_sheet_queue', array() );
		return array( 'left' => count( (array) ( $q['ids'] ?? array() ) ), 'sent' => count( (array) ( $q['sent'] ?? array() ) ), 'per_hour' => (int) ( $q['per_hour'] ?? 0 ), 'started' => (string) ( $q['started'] ?? '' ) );
	}

	private static function send_queued_price_sheets(): void {
		$q = get_option( 'atc_price_sheet_queue', array() );
		if ( empty( $q['ids'] ) ) {
			return;
		}
		$batch    = array_splice( $q['ids'], 0, (int) ( $q['per_hour'] ?? 10 ) );
		update_option( 'atc_price_sheet_queue', $q, false ); // taken off first, so a crash never sends twice
		foreach ( $batch as $pid ) {
			$r           = self::provider_price_sheet( (int) $pid );
			$q['sent'][] = array( (int) $pid, is_wp_error( $r ) ? $r->get_error_code() : ( $r['sent'] ? 'sent' : 'failed' ) );
		}
		update_option( 'atc_price_sheet_queue', $q, false );
	}

	public static function hourly(): void {
		global $wpdb;
		self::send_queued_price_sheets();
		$t   = ATC_Schema::table( 'bookings' );
		$l   = ATC_Schema::table( 'booking_legs' );
		$now = time();

		// Finish your booking: started (contact given), not paid, between 1 and 24 hours ago. Once.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE status = 'held' AND email <> '' AND snapshot NOT LIKE '%%\"legacy\":true%%' AND created_at BETWEEN %s AND %s LIMIT 50", gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $now - HOUR_IN_SECONDS ) ) ); // phpcs:ignore
		foreach ( $rows as $id ) {
			$b = ATC_Checkout::find( '', (int) $id );
			if ( ! $b || ! empty( $b['snap']['reminded'] ) ) {
				continue;
			}
			$first = $b['legs'][0]['pickup_at'] ?? null;
			if ( $first && strtotime( $first . ' UTC' ) < $now + DAY_IN_SECONDS ) {
				continue; // Too late to be useful.
			}
			if ( 'quote' === (string) ( $b['channel'] ?? '' ) ) {
				continue; // Made by our team from a quote: the traveler already got a personal email with the link.
			}
			$twin = ATC_Checkout::twin( $b );
			if ( $twin ) {
				// Already booked under another number, or tried again since: no "isn't booked yet" email.
				$b['snap']['reminded'] = 'skipped: ' . $twin['kind'] . ' ' . $twin['number'];
				ATC_Checkout::snapshot( (int) $id, $b['snap'] );
				continue;
			}
			$key                   = ATC_Checkout::key_of( $b );
			$b                     = ATC_Checkout::find( '', (int) $id );
			$b['snap']['reminded'] = gmdate( 'Y-m-d H:i:s' );
			ATC_Checkout::snapshot( (int) $id, $b['snap'] );
			$url = add_query_arg( array( 'b' => $b['number'], 'k' => $key ), home_url( '/checkout/' ) );
			self::send( $b['email'], 'Your transfer isn’t booked yet', self::wrap( 'Your transfer isn’t booked yet', self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', you started booking a private transfer but didn’t finish. Your details are saved: pick up where you left off.' ) . self::table( self::trip_rows( $b ) ), 'Finish my booking', $url ), array( 'booking_id' => (int) $id, 'kind' => 'abandoned' ) );
		}

		// The day before: rides picking up in 20 to 28 hours.
		$legs = $wpdb->get_results( $wpdb->prepare( "SELECT l.id, l.booking_id FROM {$l} l JOIN {$t} b ON b.id = l.booking_id WHERE b.status = 'confirmed' AND b.snapshot NOT LIKE '%%\"legacy\":true%%' AND l.status NOT IN ('cancelled','held') AND l.pickup_at BETWEEN %s AND %s LIMIT 100", gmdate( 'Y-m-d H:i:s', $now + 20 * HOUR_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $now + 28 * HOUR_IN_SECONDS ) ), ARRAY_A ); // phpcs:ignore
		foreach ( $legs as $leg ) {
			$b = ATC_Checkout::find( '', (int) $leg['booking_id'] );
			$done = (array) ( $b['snap']['reminded_legs'] ?? array() );
			if ( ! $b || in_array( (int) $leg['id'], $done, true ) ) {
				continue;
			}
			$key                        = ATC_Checkout::key_of( $b );
			$b                          = ATC_Checkout::find( '', (int) $leg['booking_id'] );
			$done[]                     = (int) $leg['id'];
			$b['snap']['reminded_legs'] = $done;
			ATC_Checkout::snapshot( (int) $b['id'], $b['snap'] );
			$is_ret = (int) ( ATC_Checkout::leg( $b, 'departure' )['id'] ?? 0 ) === (int) $leg['id'];
			$body   = self::p( 'Hi ' . self::nt( $b['first_name'] ) . ', your ' . ( $is_ret ? 'ride back to the airport' : 'airport pickup' ) . ' is tomorrow. Check your flight details are right; you can still change them in Manage booking.' )
				. self::table( self::trip_rows( $b ) )
				. ( $is_ret && ATC_Checkout::leg( $b, 'arrival' ) ? '' : self::meeting_html( $b ) )
				. self::provider_html( $b );
			self::send( $b['email'], ( $is_ret ? 'Your ride to the airport is tomorrow' : 'Your airport pickup is tomorrow' ) . ' · ' . $b['number'], self::wrap( $is_ret ? 'Your ride to the airport is tomorrow' : 'Your airport pickup is tomorrow', $body, 'View your booking', ATC_Checkout::reservation_url( $b['number'], $key ) ), array( 'booking_id' => (int) $b['id'], 'kind' => 'reminder' ) );
		}

		// How was it: a day after the last ride, then up to 2 reminders 3 days apart (3 emails in total), until they rate.
		// Old-site (legacy) bookings too, but only once marked completed: their status isn't updated by providers, so "confirmed" doesn't prove the ride happened.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT b.id FROM {$t} b WHERE ( b.status = 'completed' OR ( b.status = 'confirmed' AND b.snapshot NOT LIKE '%%\"legacy\":true%%' ) ) AND b.snapshot NOT LIKE '%%\"no_review\":true%%' AND (SELECT MAX(pickup_at) FROM {$l} WHERE booking_id = b.id) BETWEEN %s AND %s LIMIT 100", gmdate( 'Y-m-d H:i:s', $now - 12 * DAY_IN_SECONDS ), gmdate( 'Y-m-d H:i:s', $now - DAY_IN_SECONDS ) ) ); // phpcs:ignore
		foreach ( $rows as $id ) {
			$b = ATC_Checkout::find( '', (int) $id );
			if ( ! $b || ATC_Manage::reviewed( (int) $id ) ) {
				continue;
			}
			$first = (string) ( $b['snap']['review_asked'] ?? '' );
			$sent  = (array) ( $b['snap']['review_reminders'] ?? array() );
			$count = ( '' !== $first ? 1 : 0 ) + count( $sent );
			$last  = $sent ? (string) end( $sent ) : $first;
			if ( $count >= 3 || ( $count > 0 && strtotime( $last . ' UTC' ) > $now - 3 * DAY_IN_SECONDS ) ) {
				continue;
			}
			// A first email that would land more than 3 days late is not sent at all.
			if ( 0 === $count ) {
				$lastp = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(pickup_at) FROM {$l} WHERE booking_id = %d", (int) $id ) ); // phpcs:ignore
				if ( strtotime( $lastp . ' UTC' ) < $now - 3 * DAY_IN_SECONDS ) {
					continue;
				}
			}
			self::review_email( (int) $id, $count, $sent );
		}
	}

	/** One rating email: the first ask ($count 0) or a reminder (1, 2). Also used by Control's "ask for a review now". */
	public static function review_email( int $id, int $count, array $sent = array() ): bool {
		$b = ATC_Checkout::find( '', $id );
		if ( ! $b ) {
			return false;
		}
		$key = ATC_Checkout::key_of( $b );
		$b   = ATC_Checkout::find( '', $id );
		if ( 0 === $count ) {
			$b['snap']['review_asked'] = gmdate( 'Y-m-d H:i:s' );
		} else {
			$sent[]                        = gmdate( 'Y-m-d H:i:s' );
			$b['snap']['review_reminders'] = $sent;
		}
		ATC_Checkout::snapshot( $id, $b['snap'] );
		$url   = ATC_Checkout::reservation_url( $b['number'], $key );
		$stars = '';
		for ( $i = 5; $i >= 1; $i-- ) {
			$stars .= '<a href="' . esc_url( add_query_arg( 'rate', $i, $url ) . '#rate' ) . '" style="display:inline-block;margin:0 6px 6px 0;padding:10px 14px;border:1px solid #ECE8E1;border-radius:12px;color:#15171C;text-decoration:none;font-weight:800"><span style="color:#E08A00">' . str_repeat( '★', $i ) . '</span> ' . $i . '</a>';
		}
		// The company name the traveler knows: for quote bookings the offer's company, never the "Local partner" placeholder.
		$pname = trim( (string) ( $b['snap']['quote_company'] ?? '' ) ) ?: trim( (string) ( $b['snap']['provider'] ?? '' ) );
		if ( '' === $pname || 'local partner' === strtolower( $pname ) ) {
			$pname = '';
		}
		$prov = '' === $pname ? 'your driver' : self::nt( $pname );
		if ( 0 === $count ) {
			$subject = ( '' === $pname ? 'How was your transfer?' : 'How was your transfer with ' . $pname . '?' );
			$intro   = 'Hi ' . self::nt( $b['first_name'] ) . ', tell other travelers how ' . $prov . ' did. One tap is enough.';
		} elseif ( 1 === $count ) {
			$subject = ( '' === $pname ? 'One tap: how was your ride?' : 'One tap: how was your ride with ' . $pname . '?' );
			$intro   = 'Hi ' . self::nt( $b['first_name'] ) . ', we’d love to know how your transfer went. Your rating helps other travelers choose, and helps ' . $prov . ' keep improving. Just tap the stars.';
		} else {
			$subject = ( '' === $pname ? 'Last reminder: rate your transfer' : 'Last reminder: rate your transfer with ' . $pname );
			$intro   = 'Hi ' . self::nt( $b['first_name'] ) . ', this is our last reminder, we promise. If you have a second, tap the stars to rate your ride with ' . $prov . '. If something went wrong, choose 1 or 2 stars and our team will contact you.';
		}
		self::send( $b['email'], $subject, self::wrap( 'How was your ride?', self::p( $intro ) . '<div style="margin:12px 0">' . $stars . '</div>' ), array( 'booking_id' => $id, 'kind' => 0 === $count ? 'review' : 'review_reminder', 'keep' => array_filter( array( $pname ) ) ) );
		return true;
	}

	/** Control: send the next rating email for a booking now (first ask or the next reminder, at most 3). */
	public static function review_now( string $number ) {
		$b = ATC_Checkout::find( $number );
		if ( ! $b ) {
			return new WP_Error( 'atc_not_found', 'Booking not found.', array( 'status' => 404 ) );
		}
		if ( ATC_Manage::reviewed( (int) $b['id'] ) ) {
			return new WP_Error( 'atc_rated', 'The traveler already rated this booking.', array( 'status' => 409 ) );
		}
		$sent  = (array) ( $b['snap']['review_reminders'] ?? array() );
		$count = ( empty( $b['snap']['review_asked'] ) ? 0 : 1 ) + count( $sent );
		if ( $count >= 3 ) {
			return new WP_Error( 'atc_done', 'Three rating emails were already sent.', array( 'status' => 409 ) );
		}
		$ok = self::review_email( (int) $b['id'], $count, $sent );
		ATC_Bookings::add_note( $b['number'], $ok ? 'Rating email ' . ( $count + 1 ) . ' of 3 sent by our team.' : 'Rating email could not be sent.' );
		return array( 'sent' => $ok, 'which' => $count + 1, 'email' => $b['email'] );
	}
}
