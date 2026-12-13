<?php
/**
 * Lets the iPhone and Android apps open our email links (Universal Links / App Links).
 * Serves /.well-known/apple-app-site-association (and /apple-app-site-association) as JSON.
 * Team ID 98SMLXM84J, bundle com.airporttransportation.app; paths /my-bookings/* (travelers) and /driver-app/* (drivers).
 * Android's assetlinks.json needs the Play app-signing SHA-256 fingerprint: set option atc_android_sha256 to serve it.
 */

defined( 'ABSPATH' ) || exit;

final class ATC_App_Links {

	const APP_ID = '98SMLXM84J.com.airporttransportation.app';

	public static function init(): void {
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 0 );
	}

	public static function serve(): void {
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore
		$path = rtrim( $path, '/' );
		if ( '/.well-known/apple-app-site-association' === $path || '/apple-app-site-association' === $path ) {
			$paths = array( '/my-bookings', '/my-bookings/*', '/driver-app', '/driver-app/*' );
			self::json(
				array(
					'applinks' => array(
						'apps'    => array(),
						'details' => array(
							array(
								'appIDs'     => array( self::APP_ID ),
								'appID'      => self::APP_ID,
								'paths'      => $paths,
								'components' => array_map( static fn( $p ) => array( '/' => $p ), $paths ),
							),
						),
					),
				)
			);
		}
		if ( '/.well-known/assetlinks.json' === $path ) {
			$fp = array_filter( array_map( 'trim', explode( ',', (string) get_option( 'atc_android_sha256', '' ) ) ) );
			if ( ! $fp ) {
				return;
			}
			self::json(
				array(
					array(
						'relation' => array( 'delegate_permission/common.handle_all_urls' ),
						'target'   => array(
							'namespace'                => 'android_app',
							'package_name'             => 'com.airporttransportation.app',
							'sha256_cert_fingerprints' => array_values( $fp ),
						),
					),
				)
			);
		}
	}

	private static function json( $data ): void {
		status_header( 200 );
		header( 'Content-Type: application/json' );
		header( 'Cache-Control: public, max-age=3600' );
		echo wp_json_encode( $data, JSON_UNESCAPED_SLASHES ); // phpcs:ignore
		exit;
	}
}
