<?php
/**
 * Valutakurser: hämtning från ECB (reserv: Frankfurter), nattlig cron och lagring.
 *
 * Kurserna sparas i optionen cv_valuta_kurser:
 *   array( 'rates' => array( 'SEK' => …, 'NOK' => …, 'DKK' => … ), 'date' => 'ÅÅÅÅ-MM-DD',
 *          'fetched' => tidsstämpel, 'source' => 'ECB' | 'Frankfurter' )
 * Vid sidvisning görs inga externa anrop.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const CV_VALUTA_ECB_URL         = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
const CV_VALUTA_FRANKFURTER_URL = 'https://api.frankfurter.dev/v1/latest?base=EUR&symbols=SEK,NOK,DKK';

/** Sparade kurser per euro, eller tom array om inga finns. */
function cv_valuta_get_rates() {
	$k = get_option( 'cv_valuta_kurser', array() );
	if ( ! is_array( $k ) || empty( $k['rates'] ) || ! is_array( $k['rates'] ) ) {
		return array();
	}
	return $k['rates'];
}

/** Hela posten med datum och källa, eller null. */
function cv_valuta_get_rates_record() {
	$k = get_option( 'cv_valuta_kurser', array() );
	return ( is_array( $k ) && ! empty( $k['rates'] ) ) ? $k : null;
}

/** Hur många dagar gamla kurserna är (ECB:s datum), eller null om inga finns. */
function cv_valuta_rates_age_days() {
	$k = cv_valuta_get_rates_record();
	if ( ! $k || empty( $k['date'] ) ) {
		return null;
	}
	$tz   = new DateTimeZone( 'Europe/Stockholm' );
	$date = DateTime::createFromFormat( '!Y-m-d', $k['date'], $tz );
	if ( ! $date ) {
		return null;
	}
	$today = new DateTime( 'today', $tz );
	return (int) $date->diff( $today )->format( '%r%a' );
}

/* -------------------------------------------------------------------------
 * Cron: en gång per natt, cirka 04:00 svensk tid
 * ---------------------------------------------------------------------- */

function cv_valuta_schedule() {
	if ( wp_next_scheduled( 'cv_valuta_hamta' ) ) {
		return;
	}
	$tz   = new DateTimeZone( 'Europe/Stockholm' );
	$next = new DateTime( 'today 04:00', $tz );
	if ( $next->getTimestamp() <= time() ) {
		$next->modify( '+1 day' );
	}
	wp_schedule_event( $next->getTimestamp(), 'daily', 'cv_valuta_hamta' );
}

add_action( 'init', 'cv_valuta_schedule' );
add_action( 'cv_valuta_hamta', 'cv_valuta_fetch_rates' );

/* -------------------------------------------------------------------------
 * Hämtning
 * ---------------------------------------------------------------------- */

/**
 * Hämtar kurserna och sparar dem. Misslyckas båda källorna behålls de gamla.
 *
 * @return array { ok: bool, message: string }
 */
function cv_valuta_fetch_rates() {
	$errors = array();
	$result = null;
	$source = '';

	$sources = array(
		'ECB'         => array( CV_VALUTA_ECB_URL, 'cv_valuta_parse_ecb' ),
		'Frankfurter' => array( CV_VALUTA_FRANKFURTER_URL, 'cv_valuta_parse_frankfurter' ),
	);
	foreach ( $sources as $name => $src ) {
		$res = wp_remote_get(
			$src[0],
			array(
				'timeout' => 15,
				'headers' => array( 'User-Agent' => 'cv-valuta/' . CV_VALUTA_VERSION . '; ' . home_url() ),
			)
		);
		if ( is_wp_error( $res ) ) {
			$errors[] = $name . ': ' . $res->get_error_message();
			continue;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 200 !== $code ) {
			$errors[] = $name . ': HTTP ' . $code;
			continue;
		}
		$parsed = call_user_func( $src[1], wp_remote_retrieve_body( $res ) );
		if ( ! $parsed ) {
			$errors[] = $name . ': oväntat svar (SEK, NOK eller DKK saknas).';
			continue;
		}
		$result = $parsed;
		$source = $name;
		break;
	}

	if ( ! $result ) {
		$message = 'Kunde inte hämta valutakurser. ' . implode( ' ', $errors ) . ' De senast sparade kurserna används.';
		error_log( 'Cykla & Vandra – Valuta: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		update_option(
			'cv_valuta_status',
			array(
				'time'    => time(),
				'ok'      => false,
				'message' => $message,
			),
			false
		);
		return array(
			'ok'      => false,
			'message' => $message,
		);
	}

	update_option(
		'cv_valuta_kurser',
		array(
			'rates'   => $result['rates'],
			'date'    => $result['date'],
			'fetched' => time(),
			'source'  => $source,
		),
		true
	);
	$message = sprintf( 'Kurserna hämtades från %s (kursdatum %s).', $source, $result['date'] );
	if ( $errors ) {
		$message .= ' ' . implode( ' ', $errors );
	}
	update_option(
		'cv_valuta_status',
		array(
			'time'    => time(),
			'ok'      => true,
			'message' => $message,
		),
		false
	);

	cv_valuta_purge_page_cache();
	do_action( 'cv_valuta_kurser_uppdaterade', $result );

	return array(
		'ok'      => true,
		'message' => $message,
	);
}

/**
 * Tömmer sidcachen hos vanliga cacheplugin efter en lyckad hämtning, så att
 * nya kurser syns. Inget krav: utan cacheplugin händer ingenting.
 */
function cv_valuta_purge_page_cache() {
	if ( ! apply_filters( 'cv_valuta_purge_cache', true ) ) {
		return;
	}
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain(); // WP Rocket.
	}
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all(); // W3 Total Cache.
	}
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache(); // WP Super Cache.
	}
	do_action( 'litespeed_purge_all' ); // LiteSpeed Cache.
	if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
		autoptimizeCache::clearall();
	}
}
