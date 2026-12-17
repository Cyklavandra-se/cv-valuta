<?php
/**
 * Kortkoderna [pris] och [pris_info].
 *
 * [pris belopp="12950" valuta="SEK" visning="parentes|under"]
 * [pris_info valuta="SEK" visning="parentes|under"]
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'init',
	function () {
		add_shortcode( 'pris', 'cv_valuta_shortcode_pris' );
		add_shortcode( 'pris_info', 'cv_valuta_shortcode_info' );
	}
);

// Minimal CSS för visningsläget "under", inline (ingen extra fil att ladda).
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_register_style( 'cv-valuta', false, array(), CV_VALUTA_VERSION );
		wp_enqueue_style( 'cv-valuta' );
		wp_add_inline_style(
			'cv-valuta',
			'.cv-pris-under .cv-pris-omrakning{display:block;font-size:.75em;font-weight:400;opacity:.7;line-height:1.3;margin-top:.15em}'
		);
	}
);

/** Visningsläget: attributet om det är giltigt, annars inställningen. */
function cv_valuta_mode( $attr ) {
	$attr = strtolower( trim( (string) $attr ) );
	if ( in_array( $attr, array( 'parentes', 'under' ), true ) ) {
		return $attr;
	}
	return 'under' === cv_valuta_options()['visning'] ? 'under' : 'parentes';
}

/** Resans valuta ur attributet. Saknas den: SEK. Okänd: null. */
function cv_valuta_attr_currency( $attr ) {
	if ( '' === trim( (string) $attr ) ) {
		return 'SEK';
	}
	$c = cv_valuta_norm_currency( $attr );
	return ( $c && in_array( $c, cv_valuta_trip_currencies(), true ) ) ? $c : null;
}

function cv_valuta_shortcode_pris( $atts ) {
	$atts = shortcode_atts(
		array(
			'belopp'  => '',
			'valuta'  => '',
			'visning' => '',
		),
		$atts,
		'pris'
	);

	$amount = cv_valuta_parse_amount( $atts['belopp'] );
	if ( null === $amount ) {
		return '';
	}
	$lang     = cv_valuta_current_lang();
	$currency = cv_valuta_attr_currency( $atts['valuta'] );
	if ( ! $currency ) {
		// Okänd valuta: visa beloppet som det står, utan omräkning.
		$text = cv_valuta_format( $amount, strtoupper( sanitize_text_field( $atts['valuta'] ) ), $lang );
		return '<span class="cv-pris"><span class="cv-pris-belopp">' . esc_html( $text ) . '</span></span>';
	}

	$o    = cv_valuta_options();
	$mode = cv_valuta_mode( $atts['visning'] );
	$p    = cv_valuta_build( $amount, $currency, $lang, $o['sprak'], cv_valuta_get_rates(), $o['avrundning'] );

	$html = '<span class="cv-pris-belopp">' . esc_html( $p['price'] ) . '</span>';
	if ( $p['conversion'] ) {
		$conv  = 'under' === $mode ? $p['conversion'] : '(' . $p['conversion'] . ')';
		$html .= ( 'under' === $mode ? '' : ' ' ) . '<span class="cv-pris-omrakning">' . esc_html( $conv ) . '</span>';
	}
	$class = 'cv-pris' . ( $p['conversion'] && 'under' === $mode ? ' cv-pris-under' : '' );
	return '<span class="' . esc_attr( $class ) . '">' . $html . '</span>';
}

function cv_valuta_shortcode_info( $atts ) {
	$atts = shortcode_atts(
		array(
			'valuta'  => '',
			'visning' => '',
		),
		$atts,
		'pris_info'
	);

	$currency = cv_valuta_attr_currency( $atts['valuta'] );
	if ( ! $currency ) {
		return '';
	}
	$lang = cv_valuta_current_lang();
	$o    = cv_valuta_options();
	// Bara när en omräkning faktiskt visas: annan valuta än besökarens och kurser finns.
	if ( cv_valuta_visitor_currency( $lang, $o['sprak'] ) === $currency || ! cv_valuta_get_rates() ) {
		return '';
	}
	$text = cv_valuta_info_text( $currency, $lang, cv_valuta_mode( $atts['visning'] ), (array) $o['info_texter'] );
	return '<span class="cv-pris-info">' . esc_html( $text ) . '</span>';
}
