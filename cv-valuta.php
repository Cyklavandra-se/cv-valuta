<?php
/**
 * Plugin Name: Cykla & Vandra – Valuta
 * Description: Visar resans pris i resans valuta (SEK, NOK eller DKK) och en ungefärlig omräkning till besökarens valuta efter sidans WPML-språk. Kortkoderna [pris] och [pris_info]. Kurser från Europeiska centralbanken, en gång per natt.
 * Version:     1.1.0
 * Author:      Cykla & Vandra
 * Text Domain: cv-valuta
 * Requires PHP: 8.0
 * Requires at least: 5.8
 * Update URI:  https://github.com/Cyklavandra-se/cv-valuta
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Skydd om pluginen råkar finnas installerad två gånger (t.ex. "Source code"-zip från GitHub).
if ( defined( 'CV_VALUTA_VERSION' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p><strong>Valuta</strong> är installerad två gånger. Avaktivera och radera den ena kopian under Tillägg.</p></div>';
		}
	);
	return;
}

define( 'CV_VALUTA_VERSION', '1.1.0' );
define( 'CV_VALUTA_FILE', __FILE__ );

require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/cyklavandra-meny.php';
require_once __DIR__ . '/includes/updater.php';
require_once __DIR__ . '/includes/rates.php';
require_once __DIR__ . '/includes/shortcodes.php';
require_once __DIR__ . '/includes/admin.php';

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'cv-valuta', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

/* -------------------------------------------------------------------------
 * Inställningar
 * ---------------------------------------------------------------------- */

function cv_valuta_defaults() {
	return array(
		'visning'     => 'parentes',
		'avrundning'  => array(
			'EUR' => 10,
			'SEK' => 100,
			'NOK' => 100,
			'DKK' => 100,
		),
		// Språk → valuta. "*" = alla andra språk.
		'sprak'       => array(
			'sv' => 'SEK',
			'no' => 'NOK',
			'nb' => 'NOK',
			'da' => 'DKK',
			'*'  => 'EUR',
		),
		// Egna texter till [pris_info]: språk (sv, no, da, en) → läge → text. Tomt = inbyggd text.
		'info_texter' => array(),
	);
}

/** Alla inställningar med standardvärden ifyllda. */
function cv_valuta_options() {
	$o = get_option( 'cv_valuta_options', array() );
	$o = is_array( $o ) ? $o : array();
	$d = cv_valuta_defaults();
	$o = wp_parse_args( $o, $d );
	$o['avrundning'] = wp_parse_args( (array) $o['avrundning'], $d['avrundning'] );
	$o['sprak']      = (array) $o['sprak'];
	if ( empty( $o['sprak']['*'] ) ) {
		$o['sprak']['*'] = 'EUR';
	}
	return $o;
}

/* -------------------------------------------------------------------------
 * Språk
 * ---------------------------------------------------------------------- */

/** Sidans språk. Utan WPML behandlas allt som svenska. */
function cv_valuta_current_lang() {
	$lang = apply_filters( 'wpml_current_language', null );
	return $lang ? cv_valuta_norm_lang( $lang ) : 'sv';
}

/** Aktiva språk i WPML (kod → namn), eller en standardlista utan WPML. */
function cv_valuta_active_langs() {
	$langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
	$out   = array();
	if ( is_array( $langs ) && $langs ) {
		foreach ( $langs as $code => $l ) {
			$name                                 = $l['translated_name'] ?? ( $l['native_name'] ?? $code );
			$out[ cv_valuta_norm_lang( $code ) ] = $name;
		}
		return $out;
	}
	return array(
		'sv' => 'Svenska',
		'no' => 'Norska',
		'da' => 'Danska',
		'fi' => 'Finska',
		'en' => 'Engelska',
		'is' => 'Isländska',
	);
}

/* -------------------------------------------------------------------------
 * Aktivering och avaktivering
 * ---------------------------------------------------------------------- */

register_activation_hook(
	__FILE__,
	function () {
		cv_valuta_schedule();
		// Första hämtningen direkt i bakgrunden, så att kurserna finns utan att vänta på natten.
		if ( ! cv_valuta_get_rates() ) {
			wp_schedule_single_event( time() + 5, 'cv_valuta_hamta' );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'cv_valuta_hamta' );
	}
);
