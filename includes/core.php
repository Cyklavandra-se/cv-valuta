<?php
/**
 * Omräkning, avrundning och formatering.
 *
 * Bara rena funktioner utan WordPress, så att de kan testas direkt med
 * `php tests/run.php`. Kurserna anges per euro (som hos ECB): EUR = 1.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'CV_VALUTA_TEST' ) ) {
	exit;
}

const CV_VALUTA_NBSP = "\u{00A0}";

/** Valutor som resor kan ha. */
function cv_valuta_trip_currencies() {
	return array( 'SEK', 'NOK', 'DKK' );
}

/** Valutor som besökaren kan få se. */
function cv_valuta_all_currencies() {
	return array( 'SEK', 'NOK', 'DKK', 'EUR' );
}

/**
 * Beloppet som heltal. Mellanslag (även hårda), punkter och kommatecken som
 * tusentalsavgränsare tolereras: "12 950", "12.950", "12,950" → 12950.
 *
 * @return int|null Null om det inte finns någon siffra.
 */
function cv_valuta_parse_amount( $raw ) {
	$digits = preg_replace( '/\D+/', '', (string) $raw );
	if ( '' === $digits ) {
		return null;
	}
	return (int) $digits;
}

/** Valutakoden i versaler, eller null om den är okänd. */
function cv_valuta_norm_currency( $code ) {
	$code = strtoupper( trim( (string) $code ) );
	return in_array( $code, cv_valuta_all_currencies(), true ) ? $code : null;
}

/**
 * Räknar om ett belopp. Korskurser (t.ex. SEK → NOK) går via euro.
 *
 * @param array $rates Kurser per euro, t.ex. array( 'SEK' => 10.95, 'NOK' => 11.6 ).
 * @return float|null Null om en kurs saknas.
 */
function cv_valuta_convert( $amount, $from, $to, $rates ) {
	$rates        = (array) $rates;
	$rates['EUR'] = 1.0;
	if ( $from === $to ) {
		return (float) $amount;
	}
	$r_from = isset( $rates[ $from ] ) ? (float) $rates[ $from ] : 0.0;
	$r_to   = isset( $rates[ $to ] ) ? (float) $rates[ $to ] : 0.0;
	if ( $r_from <= 0 || $r_to <= 0 ) {
		return null;
	}
	return $amount / $r_from * $r_to;
}

/** Avrundar till närmaste $step (t.ex. 10 eller 100). 0 eller 1 = hela tal. */
function cv_valuta_round( $value, $step ) {
	$step = (int) $step;
	if ( $step <= 1 ) {
		return (int) round( $value );
	}
	$r = (int) ( round( $value / $step ) * $step );
	// Ett litet belopp ska inte bli 0.
	return $r > 0 ? $r : (int) round( $value );
}

/** Språkkoden i gemener, t.ex. "no", "pt-br". */
function cv_valuta_norm_lang( $lang ) {
	return strtolower( str_replace( '_', '-', trim( (string) $lang ) ) );
}

/**
 * Besökarens valuta utifrån språket.
 *
 * @param array $map Språk → valuta. Nyckeln "*" gäller alla andra språk.
 */
function cv_valuta_visitor_currency( $lang, $map ) {
	$lang = cv_valuta_norm_lang( $lang );
	$base = strtok( $lang, '-' );
	foreach ( array( $lang, $base, '*' ) as $key ) {
		if ( '' !== (string) $key && isset( $map[ $key ] ) && cv_valuta_norm_currency( $map[ $key ] ) ) {
			return cv_valuta_norm_currency( $map[ $key ] );
		}
	}
	return 'EUR';
}

/**
 * Talformat per språk: tusentalsavgränsare och om €-tecknet står före beloppet.
 * Standard (sv, no, da, fi, is och okända språk): hårt mellanslag, "1 130 €".
 * Engelska: kommatecken, "€1,130". Tyska, spanska och katalanska: punkt, "1.130 €".
 * Ändras i WordPress med filtret cv_valuta_talformat.
 *
 * @return array { tusental: string, euro_fore: bool }
 */
function cv_valuta_number_style( $lang ) {
	$base   = strtok( cv_valuta_norm_lang( $lang ), '-' );
	$styles = array(
		'en' => array( ',', true ),
		'de' => array( '.', false ),
		'es' => array( '.', false ),
		'ca' => array( '.', false ),
	);
	$s     = $styles[ $base ] ?? array( CV_VALUTA_NBSP, false );
	$style = array(
		'tusental'  => $s[0],
		'euro_fore' => $s[1],
	);
	if ( function_exists( 'apply_filters' ) ) {
		$style = apply_filters( 'cv_valuta_talformat', $style, $base );
	}
	return $style;
}

/**
 * Formaterar ett belopp på sidans språk. Valuta och belopp binds ihop med hårt mellanslag:
 * "12 950 SEK", "1 130 €"; engelska "12,950 SEK", "€1,130"; tyska/spanska/katalanska "12.950 SEK", "1.130 €".
 */
function cv_valuta_format( $amount, $currency, $lang ) {
	$style  = cv_valuta_number_style( $lang );
	$number = number_format( (float) $amount, 0, '.', (string) $style['tusental'] );
	if ( 'EUR' === $currency ) {
		return ! empty( $style['euro_fore'] ) ? '€' . $number : $number . CV_VALUTA_NBSP . '€';
	}
	return $number . CV_VALUTA_NBSP . $currency;
}

/**
 * Det som ska visas för en resa.
 *
 * @param int    $amount   Belopp i resans valuta.
 * @param string $currency Resans valuta.
 * @param string $lang     Sidans språk.
 * @param array  $map      Språk → valuta.
 * @param array  $rates    Kurser per euro (tom array = inga kurser).
 * @param array  $rounding Valuta → steg för avrundning.
 * @return array { price: string, conversion: string|null, visitor_currency: string }
 */
function cv_valuta_build( $amount, $currency, $lang, $map, $rates, $rounding ) {
	$visitor = cv_valuta_visitor_currency( $lang, $map );
	$out     = array(
		'price'            => cv_valuta_format( $amount, $currency, $lang ),
		'conversion'       => null,
		'visitor_currency' => $visitor,
	);
	if ( $visitor === $currency || empty( $rates ) ) {
		return $out;
	}
	$value = cv_valuta_convert( $amount, $currency, $visitor, $rates );
	if ( null === $value ) {
		return $out;
	}
	$step              = isset( $rounding[ $visitor ] ) ? (int) $rounding[ $visitor ] : ( 'EUR' === $visitor ? 10 : 100 );
	$out['conversion'] = '≈' . CV_VALUTA_NBSP . cv_valuta_format( cv_valuta_round( $value, $step ), $visitor, $lang );
	return $out;
}

/**
 * Vilken uppsättning texter ett språk använder för informationsraden: språkets egen om den finns
 * inbyggd eller är ifylld i inställningarna, annars engelska. Norska (no, nb, nn) heter "no".
 */
function cv_valuta_info_lang( $lang, $custom = array() ) {
	$base = strtok( cv_valuta_norm_lang( $lang ), '-' );
	if ( in_array( $base, array( 'no', 'nb', 'nn' ), true ) ) {
		return 'no';
	}
	if ( isset( cv_valuta_default_info_texts()[ $base ] ) || ! empty( array_filter( (array) ( $custom[ $base ] ?? array() ) ) ) ) {
		return $base;
	}
	return 'en';
}

/** Inbyggda texter till [pris_info], per språk och visningsläge. */
function cv_valuta_default_info_texts() {
	return array(
		'sv' => array(
			'parentes' => 'Resan faktureras i {valuta}. Beloppet inom parentes är en ungefärlig omräkning enligt Europeiska centralbankens dagskurs.',
			'under'    => 'Resan faktureras i {valuta}. Beloppet under priset är en ungefärlig omräkning enligt Europeiska centralbankens dagskurs.',
		),
		'no' => array(
			'parentes' => 'Reisen faktureres i {valuta}. Beløpet i parentes er en omtrentlig omregning etter Den europeiske sentralbankens dagskurs.',
			'under'    => 'Reisen faktureres i {valuta}. Beløpet under prisen er en omtrentlig omregning etter Den europeiske sentralbankens dagskurs.',
		),
		'da' => array(
			'parentes' => 'Rejsen faktureres i {valuta}. Beløbet i parentes er en omtrentlig omregning efter Den Europæiske Centralbanks dagskurs.',
			'under'    => 'Rejsen faktureres i {valuta}. Beløbet under prisen er en omtrentlig omregning efter Den Europæiske Centralbanks dagskurs.',
		),
		'en' => array(
			'parentes' => 'The tour is invoiced in {valuta}. The amount in brackets is an approximate conversion at the European Central Bank’s daily rate.',
			'under'    => 'The tour is invoiced in {valuta}. The amount below the price is an approximate conversion at the European Central Bank’s daily rate.',
		),
		'de' => array(
			'parentes' => 'Die Reise wird in {valuta} abgerechnet. Der Betrag in Klammern ist eine ungefähre Umrechnung zum Tageskurs der Europäischen Zentralbank.',
			'under'    => 'Die Reise wird in {valuta} abgerechnet. Der Betrag unter dem Preis ist eine ungefähre Umrechnung zum Tageskurs der Europäischen Zentralbank.',
		),
		'es' => array(
			'parentes' => 'El viaje se factura en {valuta}. El importe entre paréntesis es una conversión aproximada al tipo de cambio diario del Banco Central Europeo.',
			'under'    => 'El viaje se factura en {valuta}. El importe debajo del precio es una conversión aproximada al tipo de cambio diario del Banco Central Europeo.',
		),
		'ca' => array(
			'parentes' => 'El viatge es factura en {valuta}. L’import entre parèntesis és una conversió aproximada al tipus de canvi diari del Banc Central Europeu.',
			'under'    => 'El viatge es factura en {valuta}. L’import sota el preu és una conversió aproximada al tipus de canvi diari del Banc Central Europeu.',
		),
	);
}

/**
 * Texten till [pris_info].
 *
 * @param array $custom Egna texter i samma form som cv_valuta_default_info_texts(); tomt = inbyggd text.
 */
function cv_valuta_info_text( $currency, $lang, $mode, $custom = array() ) {
	$key   = cv_valuta_info_lang( $lang, $custom );
	$mode  = 'under' === $mode ? 'under' : 'parentes';
	$texts = cv_valuta_default_info_texts();
	if ( ! empty( $custom[ $key ][ $mode ] ) ) {
		$text = $custom[ $key ][ $mode ];
	} else {
		// Ett språk med bara egen text för det andra läget faller tillbaka på engelska.
		$text = $texts[ $key ][ $mode ] ?? ( ! empty( $custom['en'][ $mode ] ) ? $custom['en'][ $mode ] : $texts['en'][ $mode ] );
	}
	return str_replace( '{valuta}', $currency, $text );
}

/**
 * Läser ECB:s dagliga XML.
 *
 * @return array|null { date, rates: { SEK, NOK, DKK } } eller null om något saknas.
 */
function cv_valuta_parse_ecb( $xml ) {
	$xml = (string) $xml;
	if ( ! preg_match( "/time=['\"](\d{4}-\d{2}-\d{2})['\"]/", $xml, $d ) ) {
		return null;
	}
	preg_match_all( "/currency=['\"]([A-Z]{3})['\"]\s+rate=['\"]([0-9.]+)['\"]/", $xml, $m, PREG_SET_ORDER );
	$all = array();
	foreach ( $m as $row ) {
		$all[ $row[1] ] = (float) $row[2];
	}
	return cv_valuta_pick_rates( $d[1], $all );
}

/** Läser Frankfurters JSON (base=EUR). */
function cv_valuta_parse_frankfurter( $json ) {
	$data = json_decode( (string) $json, true );
	if ( ! is_array( $data ) || ( $data['base'] ?? '' ) !== 'EUR' || empty( $data['date'] ) || ! is_array( $data['rates'] ?? null ) ) {
		return null;
	}
	return cv_valuta_pick_rates( (string) $data['date'], $data['rates'] );
}

function cv_valuta_pick_rates( $date, $all ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
		return null;
	}
	$rates = array();
	foreach ( cv_valuta_trip_currencies() as $c ) {
		$r = isset( $all[ $c ] ) ? (float) $all[ $c ] : 0.0;
		if ( $r <= 0 ) {
			return null;
		}
		$rates[ $c ] = $r;
	}
	return array(
		'date'  => $date,
		'rates' => $rates,
	);
}
