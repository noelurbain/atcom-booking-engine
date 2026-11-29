<?php
/**
 * Accounting for our books (to share with Doola): a profit and loss statement for any day, week, month
 * or year, and the last 12 months side by side, in USD.
 *
 * Money in is what travelers paid on the new site (old-site bookings were settled there), less refunds.
 * Cost of sales is what providers earn, affiliate commissions and Stripe's fees: they come from the
 * money report, booking by booking. Operating expenses are our own costs (Claude, hosting, Google
 * Workspace, Crisp, ads…), typed in Control for now, one-off or repeating every month or year, and
 * later imported from Mercury. Both presentations are given, because Doola decides which one we file:
 * gross (everything travelers paid is income) and net (only our commission is income).
 */

defined( 'ABSPATH' ) || exit;

final class ATC_Accounting {

	const CATEGORIES = array(
		'software'     => 'Software and AI tools',
		'hosting'      => 'Hosting and domains',
		'workspace'    => 'Google Workspace and email',
		'support'      => 'Customer support tools',
		'advertising'  => 'Advertising',
		'professional' => 'Accounting and legal',
		'bank'         => 'Bank and payment fees',
		'contractors'  => 'Contractors',
		'other'        => 'Other',
	);

	private static function t( string $n ): string {
		return ATC_Schema::table( $n );
	}

	/* ---------- Expenses ---------- */

	public static function expenses(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t( 'expenses' ) . ' ORDER BY repeats <> \'none\' DESC, spent_on DESC, id DESC LIMIT 500', ARRAY_A ); // phpcs:ignore
		return array_map(
			static fn( $r ) => array(
				'id'       => (int) $r['id'],
				'date'     => $r['spent_on'],
				'vendor'   => $r['vendor'],
				'category' => $r['category'],
				'category_name' => self::CATEGORIES[ $r['category'] ] ?? $r['category'],
				'amount'   => (int) $r['amount_cents'],
				'repeats'  => $r['repeats'],
				'ends'     => $r['ends_on'],
				'note'     => (string) $r['note'],
				'source'   => $r['source'],
			),
			$rows
		);
	}

	public static function save_expense( array $in, ?int $id = null ) {
		global $wpdb;
		$date = (string) ( $in['date'] ?? '' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return new WP_Error( 'atc_expense_date', 'Give the date (the first one, for a repeating cost).', array( 'status' => 400 ) );
		}
		$amount = (int) round( 100 * (float) str_replace( ',', '.', (string) ( $in['amount'] ?? 0 ) ) );
		if ( $amount <= 0 ) {
			return new WP_Error( 'atc_expense_amount', 'Give the amount in USD.', array( 'status' => 400 ) );
		}
		$vendor = trim( sanitize_text_field( (string) ( $in['vendor'] ?? '' ) ) );
		if ( '' === $vendor ) {
			return new WP_Error( 'atc_expense_vendor', 'Who was paid?', array( 'status' => 400 ) );
		}
		$cat  = isset( self::CATEGORIES[ $in['category'] ?? '' ] ) ? $in['category'] : 'other';
		$rep  = in_array( $in['repeats'] ?? 'none', array( 'none', 'monthly', 'yearly' ), true ) ? $in['repeats'] : 'none';
		$ends = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $in['ends'] ?? '' ) ) ? $in['ends'] : null;
		$data = array(
			'spent_on'     => $date,
			'vendor'       => mb_substr( $vendor, 0, 120 ),
			'category'     => $cat,
			'amount_cents' => $amount,
			'repeats'      => $rep,
			'ends_on'      => 'none' === $rep ? null : $ends,
			'note'         => mb_substr( sanitize_text_field( (string) ( $in['note'] ?? '' ) ), 0, 255 ),
		);
		if ( $id ) {
			$wpdb->update( self::t( 'expenses' ), $data, array( 'id' => $id ) );
		} else {
			$wpdb->insert( self::t( 'expenses' ), $data + array( 'source' => 'manual', 'created_at' => current_time( 'mysql', true ) ) );
			$id = (int) $wpdb->insert_id;
		}
		return array( 'id' => $id );
	}

	public static function delete_expense( int $id ) {
		global $wpdb;
		$wpdb->delete( self::t( 'expenses' ), array( 'id' => $id ) );
		return array( 'deleted' => $id );
	}

	/** Expenses that fall between two dates, repeating ones counted once per month or year they run. */
	private static function expenses_in( string $from, string $to ): array {
		$out = array();
		foreach ( self::expenses() as $e ) {
			$dates = array();
			if ( 'none' === $e['repeats'] ) {
				$dates[] = $e['date'];
			} else {
				$step = 'monthly' === $e['repeats'] ? '+1 month' : '+1 year';
				$d    = $e['date'];
				$end  = $e['ends'] && $e['ends'] < $to ? $e['ends'] : $to;
				for ( $i = 0; $i < 400 && $d <= $end; $i++ ) {
					$dates[] = $d;
					$d       = gmdate( 'Y-m-d', strtotime( $d . ' 12:00 UTC ' . $step ) );
				}
			}
			foreach ( $dates as $d ) {
				if ( $d >= $from && $d <= $to ) {
					$out[] = $e + array( 'on' => $d );
				}
			}
		}
		return $out;
	}

	/* ---------- Profit and loss ---------- */

	/** One P&L between two dates (by trip date, or booking date). */
	public static function pnl( string $from, string $to, string $basis = 'trip' ): array {
		$r   = ATC_Report::build( array( 'period' => 'custom', 'from' => $from, 'to' => $to, 'basis' => $basis ) );
		$a   = $r['all'];
		$exp = self::expenses_in( $from, $to );
		$by  = array_fill_keys( array_keys( self::CATEGORIES ), 0 );
		foreach ( $exp as $e ) {
			$by[ $e['category'] ] += $e['amount'];
		}
		$opex       = array_sum( $by );
		$paid       = (int) $a['charged'];
		$refunds    = (int) $a['refunded'];
		$providers  = (int) $a['provider_cost'];
		$affiliates = (int) $a['affiliate'];
		$stripe     = (int) $a['fee'];
		$net_paid   = $paid - $refunds;
		$commission = $net_paid - $providers;
		$gross      = $commission - $affiliates - $stripe;
		return array(
			'from'        => $from,
			'to'          => $to,
			'bookings'    => (int) $a['count'],
			'paid'        => $paid,
			'refunds'     => $refunds,
			'net_paid'    => $net_paid,
			'providers'   => $providers,
			'commission'  => $commission,
			'affiliates'  => $affiliates,
			'stripe'      => $stripe,
			'stripe_missing' => (int) $r['fee_missing'],
			'gross_profit' => $gross,
			'opex'        => $opex,
			'opex_by'     => array_map( static fn( $k, $v ) => array( 'key' => $k, 'name' => self::CATEGORIES[ $k ], 'amount' => $v ), array_keys( $by ), array_values( $by ) ),
			'net_income'  => $gross - $opex,
			'expenses'    => $exp,
		);
	}

	/** The P&L for the period asked (day, week, month or year around a date), and the last 12 months. */
	public static function report( array $in ): array {
		$basis  = 'booked' === ( $in['basis'] ?? '' ) ? 'booked' : 'trip';
		$period = in_array( $in['period'] ?? '', array( 'day', 'week', 'month', 'year' ), true ) ? $in['period'] : 'month';
		$date   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $in['date'] ?? '' ) ) ? $in['date'] : gmdate( 'Y-m-d' );
		if ( 'year' === $period ) {
			$from = substr( $date, 0, 4 ) . '-01-01';
			$to   = substr( $date, 0, 4 ) . '-12-31';
		} else {
			[ , $from, $to ] = ATC_Report::window( array( 'period' => $period, 'date' => $date ) );
		}
		$months = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$m        = gmdate( 'Y-m', strtotime( 'first day of -' . $i . ' month', strtotime( $date . ' 12:00 UTC' ) ) );
			$x        = self::pnl( $m . '-01', gmdate( 'Y-m-t', strtotime( $m . '-01 12:00 UTC' ) ), $basis );
			unset( $x['expenses'] );
			$x['month'] = $m;
			$months[]   = $x;
		}
		return array(
			'period'     => $period,
			'basis'      => $basis,
			'pnl'        => self::pnl( $from, $to, $basis ),
			'months'     => $months,
			'categories' => self::CATEGORIES,
			'list'       => self::expenses(),
		);
	}

	/** The last 12 months and the period's expenses as a CSV file for Excel (to send to Doola). */
	public static function csv( array $in ): string {
		$r  = self::report( $in );
		$m  = static fn( $c ) => number_format( $c / 100, 2, '.', '' );
		$fh = fopen( 'php://temp', 'r+' );
		fputcsv( $fh, array( 'Airport Transportation · profit and loss · USD · by ' . ( 'booked' === $r['basis'] ? 'booking date' : 'trip date' ) . ' · new site only (old-site bookings were settled there)' ) );
		fputcsv( $fh, array() );
		$cols = array_column( $r['months'], 'month' );
		fputcsv( $fh, array_merge( array( 'Line' ), $cols, array( 'Total' ) ) );
		$line = static function ( string $label, string $key ) use ( $r, $fh, $m ) {
			$vals = array_map( static fn( $x ) => (int) $x[ $key ], $r['months'] );
			fputcsv( $fh, array_merge( array( $label ), array_map( $m, $vals ), array( $m( array_sum( $vals ) ) ) ) );
		};
		fputcsv( $fh, array( 'Bookings', ...array_map( static fn( $x ) => $x['bookings'], $r['months'] ), array_sum( array_column( $r['months'], 'bookings' ) ) ) );
		$line( 'Travelers paid', 'paid' );
		$line( 'Refunds', 'refunds' );
		$line( 'Net paid by travelers (gross revenue)', 'net_paid' );
		$line( 'Paid to providers', 'providers' );
		$line( 'Our commission (net revenue)', 'commission' );
		$line( 'Affiliate commissions', 'affiliates' );
		$line( 'Stripe fees', 'stripe' );
		$line( 'Gross profit', 'gross_profit' );
		foreach ( array_keys( self::CATEGORIES ) as $i => $k ) {
			$vals = array_map( static fn( $x ) => (int) $x['opex_by'][ $i ]['amount'], $r['months'] );
			if ( array_sum( $vals ) ) {
				fputcsv( $fh, array_merge( array( '  ' . self::CATEGORIES[ $k ] ), array_map( $m, $vals ), array( $m( array_sum( $vals ) ) ) ) );
			}
		}
		$line( 'Operating expenses', 'opex' );
		$line( 'Net income', 'net_income' );
		fputcsv( $fh, array() );
		fputcsv( $fh, array( 'Expenses ' . $r['pnl']['from'] . ' to ' . $r['pnl']['to'] ) );
		fputcsv( $fh, array( 'Date', 'Paid to', 'Category', 'Amount', 'Repeats', 'Note' ) );
		foreach ( $r['pnl']['expenses'] as $e ) {
			fputcsv( $fh, array( $e['on'], $e['vendor'], $e['category_name'], $m( $e['amount'] ), $e['repeats'], $e['note'] ) );
		}
		rewind( $fh );
		return "\xEF\xBB\xBF" . (string) stream_get_contents( $fh );
	}
}
