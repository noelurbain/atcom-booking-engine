<?php
/**
 * wp-admin screens for milestone 1: Status and Settings.
 * The day-to-day panels (/control, /provider, /affiliate) live on the site itself, not here.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	public static function menu(): void {
		add_menu_page( 'Booking Engine', 'Booking Engine', 'atc_manage', 'atc', array( __CLASS__, 'status_page' ), 'dashicons-car', 56 );
		add_submenu_page( 'atc', 'Status', 'Status', 'atc_manage', 'atc', array( __CLASS__, 'status_page' ) );
		add_submenu_page( 'atc', 'Settings', 'Settings', 'atc_settings', 'atc-settings', array( __CLASS__, 'settings_page' ) );
		global $submenu;
		if ( current_user_can( 'atc_manage' ) ) {
			$submenu['atc'][] = array( 'Control panel ↗', 'atc_manage', home_url( '/control/' ) ); // phpcs:ignore -- link out to /control.
		}
	}

	public static function register_settings(): void {
		register_setting(
			'atc_settings_group',
			ATC_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'ATC_Settings', 'sanitize' ),
				'default'           => ATC_Settings::defaults(),
			)
		);
	}

	private static function yes_no( bool $ok, string $yes = 'Set', string $no = 'Not set' ): string {
		$color = $ok ? '#1F6B35' : '#9B2C1C';
		return '<strong style="color:' . esc_attr( $color ) . '">' . esc_html( $ok ? $yes : $no ) . '</strong>';
	}

	public static function status_page(): void {
		if ( ! current_user_can( 'atc_manage' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'atcom-booking-engine' ) );
		}
		$s  = ATC_REST::status_data();
		$ex = $s['rules']['example_100_usd'];

		$maps_test = null;
		if ( isset( $_GET['atc_test_maps'] ) && check_admin_referer( 'atc_test_maps' ) ) {
			$maps_test = ATC_Geo::test_server_key();
		}
		$test_url = wp_nonce_url( admin_url( 'admin.php?page=atc&atc_test_maps=1' ), 'atc_test_maps' );
		?>
		<div class="wrap">
			<h1>Booking Engine · Status</h1>
			<p>Version <?php echo esc_html( $s['version'] ); ?> · database version <?php echo esc_html( (string) $s['db_version'] ); ?> · <a href="<?php echo esc_url( home_url( '/control/' ) ); ?>"><strong>Open the control panel →</strong></a></p>
			<?php if ( $maps_test ) : ?>
				<div class="notice <?php echo $maps_test[0] ? 'notice-success' : 'notice-error'; ?>"><p><strong>Server key test:</strong> <?php echo esc_html( $maps_test[1] ); ?></p></div>
			<?php endif; ?>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
					<tr><td>Tables</td><td><?php echo $s['tables_missing'] ? self::yes_no( false, '', 'Missing: ' . implode( ', ', $s['tables_missing'] ) ) : self::yes_no( true, 'All ' . (int) $s['tables_total'] . ' tables present' ); // phpcs:ignore ?></td></tr>
					<tr><td>Airports</td><td><?php echo esc_html( (string) $s['airports'] ); ?></td></tr>
					<tr><td>Vehicle categories</td><td><?php echo esc_html( (string) $s['vehicle_types'] ); ?></td></tr>
					<tr><td>Stripe mode</td><td><strong><?php echo esc_html( strtoupper( $s['stripe']['mode'] ) ); ?></strong></td></tr>
					<tr><td>Stripe test secret key (wp-config.php)</td><td><?php echo self::yes_no( $s['stripe']['test_secret_set'] ); // phpcs:ignore ?></td></tr>
					<tr><td>Stripe publishable key</td><td><?php echo self::yes_no( $s['stripe']['publishable_set'] ); // phpcs:ignore ?></td></tr>
					<tr><td>Stripe webhook secret (wp-config.php)</td><td><?php echo self::yes_no( $s['stripe']['webhook_secret_set'] ); // phpcs:ignore ?></td></tr>
					<tr><td>Google Maps Website key (wp-config.php)</td><td><?php echo self::yes_no( $s['maps']['browser_key_set'] ); // phpcs:ignore ?></td></tr>
					<tr><td>Google Maps Server key (wp-config.php)</td><td><?php echo self::yes_no( $s['maps']['server_key_set'] ); // phpcs:ignore ?><?php if ( $s['maps']['server_key_set'] ) : ?> · <a href="<?php echo esc_url( $test_url ); ?>">Test it with Google</a><?php endif; ?></td></tr>
					<tr><td>Commission on providers</td><td><?php echo esc_html( $s['rules']['provider_commission'] ); ?></td></tr>
					<tr><td>Example: USD 100 sale</td><td>
						Amount the provider gets paid <?php echo esc_html( ATC_Money::format( $ex['provider'] ) ); ?> ·
						we keep <?php echo esc_html( ATC_Money::format( $ex['platform'] ) ); ?>
					</td></tr>
					<tr><td>Affiliate / referral</td><td><?php echo esc_html( $s['rules']['affiliate'] . ' / ' . $s['rules']['referral'] ); ?></td></tr>
				</tbody>
			</table>
			<h2>Stripe keys</h2>
			<p>Secret keys are never stored in the database. Add them to <code>wp-config.php</code> above “That’s all, stop editing”:</p>
			<pre style="background:#fff;padding:12px;border:1px solid #ccd0d4;max-width:760px">define( 'ATC_STRIPE_TEST_SECRET', 'sk_test_…' );
define( 'ATC_STRIPE_TEST_WEBHOOK_SECRET', 'whsec_…' );
define( 'ATC_MAPS_BROWSER_KEY', 'AIza…' );
define( 'ATC_MAPS_SERVER_KEY', 'AIza…' );</pre>
		</div>
		<?php
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'atc_settings' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'atcom-booking-engine' ) );
		}
		$o = ATC_Settings::all();
		$n = ATC_Settings::OPTION;

		$pct = static function ( string $key, string $label, string $help ) use ( $o, $n ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="number" id="%1$s" name="%3$s[%1$s]" value="%4$s" min="0" step="1" class="small-text"> <span>basis points (%5$s%%)</span><p class="description">%6$s</p></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $n ),
				esc_attr( (string) $o[ $key ] ),
				esc_html( (string) ( $o[ $key ] / 100 ) ),
				esc_html( $help )
			);
		};
		$num = static function ( string $key, string $label, string $unit ) use ( $o, $n ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="number" id="%1$s" name="%3$s[%1$s]" value="%4$s" min="0" class="small-text"> %5$s</td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( $n ),
				esc_attr( (string) $o[ $key ] ),
				esc_html( $unit )
			);
		};
		?>
		<div class="wrap">
			<h1>Booking Engine · Settings</h1>
			<?php settings_errors( $n ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'atc_settings_group' ); ?>
				<h2>Stripe</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Mode</th><td>
						<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[stripe_mode]" value="test" <?php checked( $o['stripe_mode'], 'test' ); ?>> Test</label>
						&nbsp; <label><input type="radio" name="<?php echo esc_attr( $n ); ?>[stripe_mode]" value="live" <?php checked( $o['stripe_mode'], 'live' ); ?>> Live</label>
						<p class="description">Live is refused until the live secret key is in wp-config.php.</p>
					</td></tr>
					<tr><th scope="row"><label for="stripe_test_publishable">Test publishable key</label></th><td><input type="text" id="stripe_test_publishable" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[stripe_test_publishable]" value="<?php echo esc_attr( $o['stripe_test_publishable'] ); ?>" placeholder="pk_test_…"></td></tr>
					<tr><th scope="row"><label for="stripe_live_publishable">Live publishable key</label></th><td><input type="text" id="stripe_live_publishable" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[stripe_live_publishable]" value="<?php echo esc_attr( $o['stripe_live_publishable'] ); ?>" placeholder="pk_live_…"></td></tr>
				</table>
				<h2>Money rules</h2>
				<table class="form-table" role="presentation">
					<?php
					$pct( 'provider_commission_bp', 'Commission on providers', 'Taken off the Suggested retail price. 2500 = 25%: a USD 100 sale pays the provider USD 75.' );
					$pct( 'affiliate_bp', 'Affiliate commission', 'Share of retail for the affiliate who sent the booking.' );
					$pct( 'referral_bp', 'Referral commission', 'Share of retail for the affiliate who invited that affiliate.' );
					$num( 'payout_day', 'Payout day', 'of each month' );
					$num( 'payout_minimum_cents', 'Minimum payout', 'cents (10000 = USD 100); smaller balances roll over' );
					?>
				</table>
				<h2>Booking rules</h2>
				<table class="form-table" role="presentation">
					<?php
					$num( 'free_cancel_hours', 'Free cancellation', 'hours before pickup' );
					$num( 'ack_reminder_minutes', 'Remind provider to acknowledge after', 'minutes' );
					$num( 'ack_urgent_minutes', '… when pickup is less than 24 hours away, after', 'minutes' );
					?>
					<tr><th scope="row">Automatic hand-over</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[handover_on]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[handover_on]" value="1" <?php checked( ! empty( $o['handover_on'] ) ); ?>> Still not confirmed after the reminder: give the ride to the next-cheapest live provider at the same airport (we keep at least the margin below; otherwise our team is told)</label></td></tr>
					<?php
					$num( 'handover_minutes', '… hand over this long after the reminder', 'minutes' );
					$num( 'handover_urgent_minutes', '… when pickup is less than 24 hours away', 'minutes' );
					$num( 'handover_min_margin', '… keeping at least', '% of the ride price' );
					$num( 'docs_pause_days', 'Pause a live provider without documents after (0 = never)', 'days' );
					$num( 'autocomplete_hours', 'Complete trips automatically', 'hours after pickup' );
					$num( 'service_code_length', 'Service code length', 'characters (4–6)' );
					$num( 'service_code_attempts', 'Service code tries before locking', '' );
					?>
					<tr><th scope="row">Provider reminders</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[provider_reminders]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[provider_reminders]" value="1" <?php checked( ! empty( $o['provider_reminders'] ) ); ?>> Send reminders to providers (missing documents, documents expiring, "please confirm this booking")</label><p class="description">Unticked: no reminders go out and nobody is paused for missing documents. Invitations and booking emails still go out.</p></td></tr>
					<tr><th scope="row">Quiet providers</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[quiet_reminders]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[quiet_reminders]" value="1" <?php checked( ! empty( $o['quiet_reminders'] ) ); ?>> On Mondays, remind quiet providers who are our only partner at an airport (21 days without opening their portal; at most once every 14 days, 20 a week; never our own companies)</label><p class="description">Unticked: they are only listed in Needs you today, where you can preview and send the reminder one by one.</p></td></tr>
					<tr><th scope="row"><label for="invite_test_to">Test mode: send all provider emails to</label></th><td><input type="email" id="invite_test_to" class="regular-text" name="<?php echo esc_attr( $n ); ?>[invite_test_to]" value="<?php echo esc_attr( $o['invite_test_to'] ); ?>"><p class="description">While this has an address, every email meant for a provider (invitations, bookings) goes there instead. Empty it to email providers for real.</p></td></tr>
					<tr><th scope="row"><label for="from_email">Send emails from</label></th><td><input type="email" id="from_email" class="regular-text" name="<?php echo esc_attr( $n ); ?>[from_email]" value="<?php echo esc_attr( $o['from_email'] ); ?>"></td></tr>
				</table>
				<h2>Analytics</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row"><label for="posthog_key">PostHog project key</label></th><td><input type="text" id="posthog_key" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[posthog_key]" value="<?php echo esc_attr( $o['posthog_key'] ); ?>" placeholder="phc_…">
						<select name="<?php echo esc_attr( $n ); ?>[posthog_region]"><option value="us" <?php selected( $o['posthog_region'], 'us' ); ?>>US cloud</option><option value="eu" <?php selected( $o['posthog_region'], 'eu' ); ?>>EU cloud</option></select></td></tr>
					<tr><th scope="row"><label for="crisp_id">Crisp website ID</label></th><td><input type="text" id="crisp_id" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[crisp_id]" value="<?php echo esc_attr( $o['crisp_id'] ); ?>" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx"><p class="description">Shows our chat button. Crisp only loads when a visitor taps it.</p></td></tr>
					<tr><th scope="row">Crisp API token</th><td>
						<p><label>Token type<br><select name="<?php echo esc_attr( $n ); ?>[crisp_tier]"><option value="website" <?php selected( $o['crisp_tier'], 'website' ); ?>>Website token (Crisp → Workspace Settings → Advanced Configuration → API Token)</option><option value="plugin" <?php selected( $o['crisp_tier'], 'plugin' ); ?>>Plugin token (Marketplace)</option></select></label></p>
						<p><label>Identifier<br><input type="password" class="regular-text code" autocomplete="off" name="<?php echo esc_attr( $n ); ?>[crisp_plugin_id]" placeholder="<?php echo $o['crisp_plugin_id'] ? esc_attr__( 'Saved. Paste a new one to change it.' ) : 'Token identifier'; ?>"></label></p>
						<p><label>Key<br><input type="password" class="regular-text code" autocomplete="off" name="<?php echo esc_attr( $n ); ?>[crisp_plugin_key]" placeholder="<?php echo $o['crisp_plugin_key'] ? esc_attr__( 'Saved. Paste a new one to change it.' ) : 'Token key'; ?>"></label></p>
						<p><label>Web hook signing secret (plugin tokens only)<br><input type="password" class="regular-text code" autocomplete="off" name="<?php echo esc_attr( $n ); ?>[crisp_hook_secret]" placeholder="<?php echo $o['crisp_hook_secret'] ? esc_attr__( 'Saved. Paste a new one to change it.' ) : 'Shown when you create the web hook'; ?>"></label></p>
						<p><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[crisp_autoreply]" value="1" <?php checked( ! empty( $o['crisp_autoreply'] ) ); ?>> Answer reservation numbers in the chat automatically</label></p>
						<p class="description">Web hook address for Crisp (Workspace Settings → Advanced Configuration → Web Hooks, event <code>message:send</code>). Keep it secret, it carries its own key:<br><input type="text" readonly class="large-text code" onclick="this.select()" value="<?php echo esc_attr( ATC_Crisp::hook_url() ); ?>"></p>
						<p class="description">Booking panel in the Crisp sidebar: Action URL <input type="text" readonly class="large-text code" onclick="this.select()" value="<?php echo esc_attr( ATC_Crisp_Widget::action_url() ); ?>"><br>Widget (plugin → Settings → Widget):<textarea readonly class="large-text code" rows="4" onclick="this.select()"><?php echo esc_textarea( wp_json_encode( ATC_Crisp_Widget::widget(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ); ?></textarea></p>
						<p class="description"><?php echo ATC_Crisp::ready() ? '✅ Connected.' : 'Not connected yet: fill in the Website ID, Identifier and Key.'; ?></p>
					</td></tr>
					<tr><th scope="row">Spanish pages in Google</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[es_index]" value="1" <?php checked( ! empty( $o['es_index'] ) ); ?>> Let Google index the /es/ pages (leave off until the translations are checked)</label></td></tr>
					<tr><th scope="row">Stripe Connect payouts</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[connect_on]" value="1" <?php checked( ! empty( $o['connect_on'] ) ); ?>> Providers can choose “Get paid by Stripe” in their portal, and Control → Payouts can send approved payouts with Stripe</label><p class="description">Turn Connect on in the Stripe dashboard first (Express accounts, cross-border payouts).</p></td></tr>
					<tr><th scope="row">Cash on arrival</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[cash_on]" value="1" <?php checked( ! empty( $o['cash_on'] ) ); ?>> Travelers can pay the driver in cash (their card is held as a guarantee)</label><br>
						Airports <input type="text" name="<?php echo esc_attr( $n ); ?>[cash_airports]" value="<?php echo esc_attr( (string) ( $o['cash_airports'] ?? 'CUN' ) ); ?>" size="12"> · provider ids <input type="text" name="<?php echo esc_attr( $n ); ?>[cash_parties]" value="<?php echo esc_attr( (string) ( $o['cash_parties'] ?? '313,461' ) ); ?>" size="14">
						<p class="description">Offered only for pickups within 6 days (a card hold lasts about 7). The hold is released when the ride is completed; Control can charge it for a no-show.</p></td></tr>
					<tr><th scope="row">German pages in Google</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[de_index]" value="1" <?php checked( ! empty( $o['de_index'] ) ); ?>> Let Google index the /de/ pages</label></td></tr>
					<tr><th scope="row">Portuguese pages in Google</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[pt_index]" value="1" <?php checked( ! empty( $o['pt_index'] ) ); ?>> Let Google index the /pt/ pages</label></td></tr>
					<tr><th scope="row">French pages in Google</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[fr_index]" value="1" <?php checked( ! empty( $o['fr_index'] ) ); ?>> Let Google index the /fr/ pages</label></td></tr>
					<tr><th scope="row"><label for="ahrefs_key">Ahrefs Web Analytics key</label></th><td><input type="text" id="ahrefs_key" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[ahrefs_key]" value="<?php echo esc_attr( $o['ahrefs_key'] ?? '' ); ?>" placeholder="data-key from the Ahrefs snippet"></td></tr>
					<tr><th scope="row"><label for="ga4_id">GA4 Measurement ID</label></th><td><input type="text" id="ga4_id" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[ga4_id]" value="<?php echo esc_attr( $o['ga4_id'] ); ?>" placeholder="G-…"></td></tr>
					<tr><th scope="row"><label for="ads_id">Google Ads conversion</label></th><td><input type="text" id="ads_id" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[ads_id]" value="<?php echo esc_attr( $o['ads_id'] ); ?>" placeholder="AW-…"> / <input type="text" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[ads_label]" value="<?php echo esc_attr( $o['ads_label'] ); ?>" placeholder="conversion label"><p class="description">Sent once per paid booking, with its value in USD. Offline import of paid bookings that came from a Google ad: <a href="<?php echo esc_url( wp_nonce_url( rest_url( 'atc/v1/control/analytics/ads-conversions' ), 'wp_rest' ) ); ?>">Ads conversions (CSV, last 90 days)</a>.</p></td></tr>
					<tr><th scope="row"><label for="ga4_api_secret">GA4 API secret</label></th><td><input type="password" id="ga4_api_secret" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[ga4_api_secret]" value="" placeholder="<?php echo ! empty( $o['ga4_api_secret'] ) ? 'saved (leave empty to keep)' : 'GA4 → Admin → Data streams → Measurement Protocol API secrets'; ?>" autocomplete="off"><p class="description">With it, purchases (with our margin) and refunds are sent to GA4 from the server, so bookings paid later through a payment link are counted too.</p></td></tr>
					<tr><th scope="row">Traveler currencies</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[fx_on]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[fx_on]" value="1" <?php checked( ! empty( $o['fx_on'] ) ); ?>> Travelers can pick EUR, GBP or CAD: prices shown and card charged in it. Providers, payouts and reports stay in USD.</label><p class="description">Rates: European Central Bank, updated daily<?php $fxo = get_option( 'atc_fx_rates', array() ); echo ! empty( $fxo['date'] ) ? esc_html( ' (last: ' . $fxo['date'] . ', 1 USD = ' . implode( ' · ', array_map( static fn( $c, $r ) => $r . ' ' . $c, array_keys( $fxo['rates'] ), $fxo['rates'] ) ) . ')' ) : ' (not fetched yet)'; ?>.</p></td></tr>
					<?php $num( 'fx_margin_bp', 'Currency margin over the ECB rate', 'basis points (200 = 2%)' ); ?>
					<tr><th scope="row">Cookie consent (EU)</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[consent_mode]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[consent_mode]" value="1" <?php checked( ! empty( $o['consent_mode'] ) ); ?>> Google Consent Mode v2 with a small cookie bar for visitors in the EEA, the UK and Switzerland</label><p class="description">Turn on before running ads to European travelers. Until they accept, Google gets cookieless pings only.</p></td></tr>
					<tr><th scope="row"><label for="analytics_skip_countries">Don't track visitors from</label></th><td><input type="text" id="analytics_skip_countries" class="regular-text code" name="<?php echo esc_attr( $n ); ?>[analytics_skip_countries]" value="<?php echo esc_attr( $o['analytics_skip_countries'] ); ?>" placeholder="SG,CN"><p class="description">Country codes, separated by commas. GA4 and PostHog don't load for these visitors (bot traffic). Empty = track everyone. Bookings still work for them.</p></td></tr>
					<?php $num( 'traveler_base', 'Traveler count base', 'people (the public figure starts here and grows with real searches)' ); ?>
				</table>
				<h2>Directory</h2>
				<table class="form-table" role="presentation">
					<tr><th scope="row">New providers</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[auto_live]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[auto_live]" value="1" <?php checked( ! empty( $o['auto_live'] ) ); ?>> Go live automatically once company, vehicles, zones and prices are done and the agreement is accepted</label><p class="description">Documents and payout details do not hold a provider back (payouts wait until they add their details). Unticked, you approve each provider in Control.</p></td></tr>
					<tr><th scope="row">Provider websites</th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[dir_backlink_required]" value="0"><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[dir_backlink_required]" value="1" <?php checked( ! empty( $o['dir_backlink_required'] ) ); ?>> Show a provider's website on its directory profile only while their site links back to us</label><p class="description">Checked automatically once a day, and right away when a provider changes its website. Unticked, every website shows. Per provider, Control can still force always or never.</p></td></tr>
					<tr><th scope="row"><label for="backlink_domains">A link to any of these counts</label></th><td><input type="text" id="backlink_domains" class="regular-text" name="<?php echo esc_attr( $n ); ?>[backlink_domains]" value="<?php echo esc_attr( $o['backlink_domains'] ); ?>"><p class="description">Domains, separated by commas. Subdomains count too.</p></td></tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
