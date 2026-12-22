<?php
/**
 * Traveler account, without a password: on Manage booking a traveler types their email and we send a link
 * (valid 24 hours) to /my-bookings/, which lists every booking made with that email, each with its own
 * Manage booking link. Nothing to remember, nothing to sign up for.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Account {

	const PATH = 'my-bookings';
	const TTL  = DAY_IN_SECONDS;

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 2 ); // after ATC_I18n::start (1), so it is translated
	}

	private static function sign( string $data ): string {
		return substr( hash_hmac( 'sha256', $data, wp_salt( 'auth' ) . 'atc-account' ), 0, 32 );
	}

	public static function token( string $email ): string {
		$exp  = time() + self::TTL;
		$data = strtolower( trim( $email ) ) . '|' . $exp;
		return rtrim( strtr( base64_encode( $data . '|' . self::sign( $data ) ), '+/', '-_' ), '=' );
	}

	/** The email in a valid token, or ''. */
	public static function email_of( string $t ): string {
		$raw = base64_decode( strtr( $t, '-_', '+/' ), true );
		if ( ! $raw || 2 !== substr_count( $raw, '|' ) ) {
			return '';
		}
		[ $email, $exp, $sig ] = explode( '|', $raw );
		if ( (int) $exp < time() || ! hash_equals( self::sign( $email . '|' . $exp ), $sig ) || ! is_email( $email ) ) {
			return '';
		}
		return $email;
	}

	private static function bookings( string $email ): array {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . ATC_Schema::table( 'bookings' ) . " WHERE email = %s AND status IN ('confirmed','completed','cancelled') ORDER BY created_at DESC LIMIT 100", $email ) ); // phpcs:ignore
		return array_values( array_filter( array_map( static fn( $id ) => ATC_Checkout::find( '', (int) $id ), $ids ) ) );
	}

	/** The bookings of this email, short, for the app. */
	public static function summaries( string $email ): array {
		$out = array();
		foreach ( self::bookings( $email ) as $b ) {
			$s     = $b['snap'];
			$tz    = (string) ( $s['timezone'] ?? 'UTC' );
			$out[] = array(
				'number'  => $b['number'],
				'status'  => $b['status'],
				'route'   => ATC_Mail::subject_route( $b ),
				'pickup'  => ATC_Mail::local( $b['legs'][0]['pickup_at'] ?? null, $tz, 'Y-m-d H:i' ),
				'when'    => ATC_Mail::local( $b['legs'][0]['pickup_at'] ?? null, $tz, 'D j M Y, H:i' ),
				'vehicle' => (string) ( $s['vehicle'] ?? '' ),
				'total'   => ATC_Book::money( (int) $b['total_cents'] ),
				'url'     => ATC_Checkout::reservation_url( $b['number'], ATC_Checkout::key_of( $b ) ),
			);
		}
		return $out;
	}

	/** Manage booking → "See all my bookings": the link goes to the email, if it has bookings. Same answer either way. */
	public static function request( string $email ): array {
		$email = sanitize_email( $email );
		if ( is_email( $email ) && ATC_Partner::rate_ok( 'account_link', 5 ) ) {
			$list = self::bookings( $email );
			if ( $list ) {
				$url  = add_query_arg( 't', self::token( $email ), home_url( '/' . self::PATH . '/' ) );
				$body = ATC_Mail::p( 'Here is the link to see all the bookings made with this email. It works for 24 hours, on any device.' );
				ATC_Mail::send( $email, 'Your bookings', ATC_Mail::wrap( 'Your bookings', $body, 'See my bookings', $url ), array( 'kind' => 'account_link', 'lang' => (string) ( $list[0]['snap']['lang'] ?? '' ) ) );
			}
		}
		return array( 'ok' => true );
	}

	private static function sign_in_form(): string {
		return '<form class="ab-form ab-card ab-pad" data-ac-signin novalidate style="margin-top:16px">'
			. '<div class="ab-field"><label for="ac-email">Email</label><input id="ac-email" name="email" type="email" required autocomplete="email"></div>'
			. '<div class="ab-field" hidden data-ac-code><label for="ac-code">6-digit code from the email</label><input id="ac-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6"></div>'
			. '<div class="ab-alert" role="alert" hidden data-ac-error></div>'
			. '<div class="ab-actions"><button type="submit" class="ab-btn is-accent">Send me a code</button></div></form>';
	}

	/** Checkout, signed in: who is the lead traveler, and who else comes along (their names go in the driver's notes). */
	public static function picker( array $me ): string {
		$people = ATC_Traveler::people( (int) $me['id'] );
		if ( ! $people ) {
			return '';
		}
		$row = static function ( array $p ): string {
			[ $code, $num ] = ATC_Traveler::phone_parts( $p );
			return (string) wp_json_encode( array( 'first' => $p['first_name'], 'last' => $p['last_name'], 'code' => $code, 'num' => $num ) );
		};
		$out  = '<div class="ab-field"><label for="ab-lead">Who is the lead traveler?</label><select id="ab-lead" data-ab-lead>';
		$out .= '<option value="' . esc_attr( $row( $me ) ) . '" translate="no">' . esc_html( trim( $me['first_name'] . ' ' . $me['last_name'] ) ?: $me['email'] ) . '</option>';
		foreach ( $people as $p ) {
			if ( ! (int) $p['is_child'] ) {
				$out .= '<option value="' . esc_attr( $row( $p ) ) . '" translate="no">' . esc_html( $p['first_name'] . ' ' . $p['last_name'] ) . '</option>';
			}
		}
		$out .= '</select></div><fieldset style="border:0;padding:0;margin:0 0 12px"><legend class="ab-muted">Who else is coming? We add their names to your driver’s notes.</legend>';
		foreach ( $people as $p ) {
			$out .= '<label class="ab-check"><input type="checkbox" data-ab-with="' . esc_attr( $p['first_name'] . ' ' . $p['last_name'] ) . '"> <span translate="no">' . esc_html( $p['first_name'] . ' ' . $p['last_name'] ) . '</span></label>';
		}
		return $out . '</fieldset>';
	}

	/** My details and the people who travel with them, on the My bookings page. */
	private static function details( array $me ): string {
		$f = static fn( string $id, string $label, string $name, string $val, string $attr = '' ) => '<div class="ab-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '" ' . $attr . '></div>';
		$countries = '<option value="">Choose</option>';
		foreach ( require ATC_DIR . 'includes/phone-codes.php' as $iso => $c ) {
			$countries .= '<option value="' . esc_attr( $iso ) . '"' . selected( $iso, $me['country'], false ) . '>' . esc_html( $c[0] ) . '</option>';
		}
		$out = '<form class="ab-form ab-card ab-pad" data-ac-profile novalidate style="margin-top:24px"><h2 class="ab-h3" style="margin-top:0">My details</h2><p class="ab-muted">Filled in for you on your next booking.</p><div class="ab-grid is-two">'
			. $f( 'ac-first', 'First name', 'first_name', $me['first_name'], 'required autocomplete="given-name"' )
			. $f( 'ac-last', 'Last name', 'last_name', $me['last_name'], 'required autocomplete="family-name"' )
			. $f( 'ac-phone', 'Mobile number, with country code', 'phone', $me['phone'], 'type="tel" autocomplete="tel" placeholder="+1 305 555 0100"' )
			. '<div class="ab-field"><label for="ac-country">Country you live in</label><select id="ac-country" name="country">' . $countries . '</select></div>'
			. $f( 'ac-air', 'Home airport (3-letter code)', 'home_airport', $me['home_airport'], 'maxlength="3" style="text-transform:uppercase" placeholder="MIA"' )
			. '</div><label class="ab-check"><input type="checkbox" name="whatsapp" value="1"' . checked( (int) $me['whatsapp'], 1, false ) . '> This number has WhatsApp</label>'
			. '<div class="ab-field"><label for="ac-note">Note for every driver (optional)</label><textarea id="ac-note" name="driver_note" rows="2" maxlength="300" placeholder="e.g. we travel with a stroller">' . esc_textarea( $me['driver_note'] ) . '</textarea></div>'
			. '<div class="ab-alert" role="alert" hidden data-ac-error></div><div class="ab-alert is-ok" role="status" hidden data-ac-ok>Saved.</div><div class="ab-actions"><button type="submit" class="ab-btn is-accent">Save my details</button></div></form>';

		$out .= '<section class="ab-card ab-pad" style="margin-top:16px"><h2 class="ab-h3" style="margin-top:0">People who travel with me</h2>';
		foreach ( ATC_Traveler::people( (int) $me['id'] ) as $p ) {
			$out .= '<div class="ab-place"><span><span translate="no">' . esc_html( $p['first_name'] . ' ' . $p['last_name'] ) . '</span>' . ( (int) $p['is_child'] ? ' <small class="ab-muted">Child</small>' : '' ) . '</span><button type="button" class="ab-link" data-ac-remove="' . (int) $p['id'] . '" aria-label="' . esc_attr( 'Remove ' . $p['first_name'] . ' ' . $p['last_name'] ) . '">Remove</button></div>';
		}
		$out .= '<form class="ab-form" data-ac-person novalidate><div class="ab-grid is-two">'
			. $f( 'ac-pf', 'First name', 'first_name', '', 'required autocomplete="off"' )
			. $f( 'ac-pl', 'Last name', 'last_name', '', 'required autocomplete="off"' )
			. $f( 'ac-pp', 'Mobile number (optional)', 'phone', '', 'type="tel" autocomplete="off" placeholder="+1 305 555 0100"' )
			. '</div><label class="ab-check"><input type="checkbox" name="is_child" value="1"> This is a child</label>'
			. '<div class="ab-alert" role="alert" hidden data-ac-error></div><div class="ab-actions"><button type="submit" class="ab-btn is-line">Add this person</button></div></form></section>';

		return $out . '<div class="ab-actions" style="margin-top:16px"><button type="button" class="ab-btn is-line" data-ac-signout>Sign out</button><button type="button" class="ab-link" data-ac-delete>Delete my account</button></div>'
			. '<div class="ab-card ab-pad" hidden data-ac-confirm style="margin-top:12px"><p>This deletes your saved details and the people in your list, and signs you out everywhere. Your bookings stay valid and on record.</p><div class="ab-alert" role="alert" hidden data-ac-error></div><div class="ab-actions"><button type="button" class="ab-btn is-accent" data-ac-delete-yes>Yes, delete my account</button><button type="button" class="ab-btn is-line" data-ac-delete-no>Keep it</button></div></div>';
	}

	private static function is_here(): bool {
		$path = trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ); // phpcs:ignore
		return self::PATH === $path;
	}

	public static function maybe_render(): void {
		if ( ! self::is_here() ) {
			return;
		}
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		ATC_Book::no_store();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		add_filter( 'pre_get_document_title', static fn() => 'My bookings · Airport Transportation' );
		add_filter( 'body_class', static fn( $c ) => array_merge( $c, array( 'ab-page' ) ) );
		wp_enqueue_script( 'atc-account', ATC_URL . 'assets/account.js', array(), ATC_VERSION, true );
		wp_localize_script( 'atc-account', 'ATCAccount', array( 'api' => esc_url_raw( rest_url( 'atc/api/v1/' ) ), 'home' => esc_url_raw( home_url( '/' . self::PATH . '/' ) ) ) );
		ATC_Book::assets();
		get_header();
		echo '<section class="ab-wrap ab-main"><div class="ab-col" style="max-width:760px">';
		// Only an empty shell: account.js asks for the content with a POST, so no cache can keep one traveler's page
		// and show it to another.
		echo '<h1 class="ab-h1">My bookings</h1><div data-ac-page aria-live="polite"><p class="ab-muted">Loading…</p></div><noscript><p>Please turn on JavaScript to see your bookings.</p></noscript>';
		echo '</div></section>';
		get_footer();
		exit;
	}

	/** The My bookings content for whoever asks: the account signed in on this browser, or an email link's token. */
	public static function content( string $t, ?array $me ): string {
		$email = self::email_of( $t );
		if ( '' !== $email && $me && strtolower( $email ) !== $me['email'] ) {
			$me = null; // a link for another email: show that one
		}
		$email = $me ? $me['email'] : $email;
		ob_start();
		if ( '' === $email ) {
			echo '<div class="ab-nothing"><h2 class="ab-h3">' . ( '' !== $t ? 'This link has expired' : 'Sign in or create your account' ) . '</h2><p>Type your email and we send you a 6-digit code. No password. Your account keeps your details for your next booking.</p></div>';
			echo self::sign_in_form(); // phpcs:ignore -- no input in it.
		} else {
			echo '<p class="ab-muted">Bookings made with <span translate="no">' . esc_html( $email ) . '</span>.</p>';
			$labels = array( 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'cancelled' => 'Cancelled' );
			$list   = self::bookings( $email );
			if ( ! $me ) {
				echo '<div class="ab-card ab-pad" style="margin-bottom:16px"><h2 class="ab-h3" style="margin-top:0">Book faster next time</h2><p class="ab-muted">Create your account to save your details and the people you travel with. On your next booking they are filled in for you.</p><div class="ab-alert" role="alert" hidden data-ac-error></div><div class="ab-actions"><button type="button" class="ab-btn is-accent" data-ac-keep="' . esc_attr( $t ) . '">Save my details on this device</button></div></div>';
			}
			if ( ! $list ) {
				echo '<p>No bookings with this email yet.</p>';
			}
			foreach ( $list as $b ) {
				$s    = $b['snap'];
				$tz   = (string) ( $s['timezone'] ?? 'UTC' );
				$when = ATC_Mail::local( $b['legs'][0]['pickup_at'] ?? null, $tz, 'D j M Y, H:i' );
				$url  = ATC_Checkout::reservation_url( $b['number'], ATC_Checkout::key_of( $b ) );
				echo '<article class="ab-offer"><div class="ab-offer-main"><h2 class="ab-h3" style="margin:0"><span translate="no">' . esc_html( ATC_Mail::subject_route( $b ) ) . '</span></h2>';
				echo '<span>' . esc_html( $when ) . ' · <span translate="no">' . esc_html( $b['number'] ) . '</span> · ' . esc_html( $labels[ $b['status'] ] ?? ucfirst( $b['status'] ) ) . '</span></div>';
				echo '<div class="ab-price"><strong>' . esc_html( ATC_Book::money( (int) $b['total_cents'] ) ) . '</strong><a class="ab-btn is-accent" href="' . esc_url( $url ) . '">Open</a></div></article>';
			}
			if ( $me ) {
				echo self::details( $me ); // phpcs:ignore -- escaped inside.
			}
		}
		return (string) ob_get_clean();
	}
}
