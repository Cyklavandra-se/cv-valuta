<?php
/**
 * Enhetstester för omräkning, korskurser, avrundning och formatering.
 * Kör: php tests/run.php  (kräver inte WordPress)
 */

define( 'CV_VALUTA_TEST', true );
require __DIR__ . '/../includes/core.php';

$fail = 0;
$pass = 0;
function check( $label, $got, $want ) {
	global $fail, $pass;
	if ( $got === $want ) {
		$pass++;
		return;
	}
	$fail++;
	echo "FEL: $label\n  fick:    " . var_export( $got, true ) . "\n  väntade: " . var_export( $want, true ) . "\n";
}
// Gör hårda mellanslag synliga i förväntade värden: "~" = NBSP.
function n( $s ) {
	return str_replace( '~', "\u{00A0}", $s );
}

$rates = array( 'SEK' => 11.0, 'NOK' => 11.5, 'DKK' => 7.46 );
$map   = array( 'sv' => 'SEK', 'no' => 'NOK', 'nb' => 'NOK', 'da' => 'DKK', '*' => 'EUR' );
$round = array( 'EUR' => 10, 'SEK' => 100, 'NOK' => 100, 'DKK' => 100 );

// Belopp.
check( 'belopp heltal', cv_valuta_parse_amount( '12950' ), 12950 );
check( 'belopp mellanslag', cv_valuta_parse_amount( '12 950' ), 12950 );
check( 'belopp hårt mellanslag', cv_valuta_parse_amount( "12\u{00A0}950" ), 12950 );
check( 'belopp punkt', cv_valuta_parse_amount( '12.950' ), 12950 );
check( 'belopp tomt', cv_valuta_parse_amount( '' ), null );
check( 'belopp text', cv_valuta_parse_amount( 'abc' ), null );

// Valutakod.
check( 'valuta gemener', cv_valuta_norm_currency( ' nok ' ), 'NOK' );
check( 'valuta okänd', cv_valuta_norm_currency( 'USD' ), null );

// Omräkning och korskurser.
check( 'SEK→EUR', round( cv_valuta_convert( 11000, 'SEK', 'EUR', $rates ), 6 ), 1000.0 );
check( 'EUR→NOK', round( cv_valuta_convert( 1000, 'EUR', 'NOK', $rates ), 6 ), 11500.0 );
check( 'SEK→NOK via EUR', round( cv_valuta_convert( 11000, 'SEK', 'NOK', $rates ), 6 ), 11500.0 );
check( 'NOK→DKK via EUR', round( cv_valuta_convert( 11500, 'NOK', 'DKK', $rates ), 6 ), 7460.0 );
check( 'samma valuta', cv_valuta_convert( 500, 'SEK', 'SEK', $rates ), 500.0 );
check( 'kurs saknas', cv_valuta_convert( 500, 'SEK', 'NOK', array( 'SEK' => 11 ) ), null );
check( 'inga kurser', cv_valuta_convert( 500, 'SEK', 'EUR', array() ), null );

// Avrundning.
check( 'närmaste 10', cv_valuta_round( 1177.27, 10 ), 1180 );
check( 'närmaste 10 nedåt', cv_valuta_round( 1174.9, 10 ), 1170 );
check( 'närmaste 100', cv_valuta_round( 13149, 100 ), 13100 );
check( 'närmaste 100 uppåt', cv_valuta_round( 13150, 100 ), 13200 );
check( 'steg 1', cv_valuta_round( 99.6, 1 ), 100 );
check( 'litet belopp blir inte 0', cv_valuta_round( 4.2, 10 ), 4 );

// Besökarens valuta.
check( 'sv → SEK', cv_valuta_visitor_currency( 'sv', $map ), 'SEK' );
check( 'no → NOK', cv_valuta_visitor_currency( 'no', $map ), 'NOK' );
check( 'nb → NOK', cv_valuta_visitor_currency( 'nb', $map ), 'NOK' );
check( 'da → DKK', cv_valuta_visitor_currency( 'da', $map ), 'DKK' );
check( 'en → EUR', cv_valuta_visitor_currency( 'en', $map ), 'EUR' );
check( 'fi → EUR', cv_valuta_visitor_currency( 'fi', $map ), 'EUR' );
check( 'is → EUR', cv_valuta_visitor_currency( 'is', $map ), 'EUR' );
check( 'pt-br → EUR', cv_valuta_visitor_currency( 'pt-br', $map ), 'EUR' );
check( 'sv_SE → SEK', cv_valuta_visitor_currency( 'sv_SE', $map ), 'SEK' );
check( 'utan *', cv_valuta_visitor_currency( 'fi', array( 'sv' => 'SEK' ) ), 'EUR' );

// Formatering per språk.
check( 'sv SEK', cv_valuta_format( 12950, 'SEK', 'sv' ), n( '12~950~SEK' ) );
check( 'no NOK', cv_valuta_format( 14500, 'NOK', 'no' ), n( '14~500~NOK' ) );
check( 'da DKK', cv_valuta_format( 8600, 'DKK', 'da' ), n( '8~600~DKK' ) );
check( 'fi EUR', cv_valuta_format( 1130, 'EUR', 'fi' ), n( '1~130~€' ) );
check( 'is EUR', cv_valuta_format( 1130, 'EUR', 'is' ), n( '1~130~€' ) );
check( 'en EUR', cv_valuta_format( 1130, 'EUR', 'en' ), '€1,130' );
check( 'en SEK', cv_valuta_format( 12950, 'SEK', 'en' ), n( '12,950~SEK' ) );
check( 'under tusen', cv_valuta_format( 950, 'SEK', 'sv' ), n( '950~SEK' ) );
check( 'miljon', cv_valuta_format( 1234567, 'SEK', 'sv' ), n( '1~234~567~SEK' ) );

// Hela visningen.
$p = cv_valuta_build( 12950, 'SEK', 'sv', $map, $rates, $round );
check( 'svensk resa sv: pris', $p['price'], n( '12~950~SEK' ) );
check( 'svensk resa sv: ingen omräkning', $p['conversion'], null );

$p = cv_valuta_build( 12950, 'SEK', 'no', $map, $rates, $round );
// 12950 / 11 * 11.5 = 13538.6 → 13500
check( 'svensk resa no', $p['conversion'], n( '≈~13~500~NOK' ) );

$p = cv_valuta_build( 12950, 'SEK', 'da', $map, $rates, $round );
// 12950 / 11 * 7.46 = 8782.5 → 8800
check( 'svensk resa da', $p['conversion'], n( '≈~8~800~DKK' ) );

$p = cv_valuta_build( 12950, 'SEK', 'en', $map, $rates, $round );
// 12950 / 11 = 1177.3 → 1180
check( 'svensk resa en', $p['conversion'], n( '≈~€1,180' ) );
check( 'svensk resa en: pris', $p['price'], n( '12,950~SEK' ) );

$p = cv_valuta_build( 12950, 'SEK', 'fi', $map, $rates, $round );
check( 'svensk resa fi', $p['conversion'], n( '≈~1~180~€' ) );

$p = cv_valuta_build( 14500, 'NOK', 'no', $map, $rates, $round );
check( 'norsk resa no', $p['conversion'], null );

$p = cv_valuta_build( 14500, 'NOK', 'sv', $map, $rates, $round );
// 14500 / 11.5 * 11 = 13869.6 → 13900
check( 'norsk resa sv', $p['conversion'], n( '≈~13~900~SEK' ) );

$p = cv_valuta_build( 14500, 'NOK', 'sv', $map, array(), $round );
check( 'inga kurser: bara pris', $p['conversion'], null );
check( 'inga kurser: pris finns', $p['price'], n( '14~500~NOK' ) );

$p = cv_valuta_build( 12950, 'SEK', 'en', $map, $rates, array( 'EUR' => 50 ) );
check( 'egen avrundning', $p['conversion'], n( '≈~€1,200' ) );

// Informationsraden.
check( 'info sv', cv_valuta_info_text( 'SEK', 'sv', 'parentes' ), 'Resan faktureras i SEK. Beloppet inom parentes är en ungefärlig omräkning enligt Europeiska centralbankens dagskurs.' );
check( 'info sv under', strpos( cv_valuta_info_text( 'SEK', 'sv', 'under' ), 'under priset' ) !== false, true );
check( 'info nb', strpos( cv_valuta_info_text( 'NOK', 'nb', 'parentes' ), 'Reisen faktureres i NOK' ) === 0, true );
check( 'info da under', strpos( cv_valuta_info_text( 'DKK', 'da', 'under' ), 'under prisen' ) !== false, true );
check( 'info fi → engelska', strpos( cv_valuta_info_text( 'SEK', 'fi', 'parentes' ), 'in brackets' ) !== false, true );
check( 'info en under', strpos( cv_valuta_info_text( 'SEK', 'en', 'under' ), 'below the price' ) !== false, true );
check( 'info egen text', cv_valuta_info_text( 'SEK', 'en', 'parentes', array( 'en' => array( 'parentes' => 'Paid in {valuta}.' ) ) ), 'Paid in SEK.' );

// Tyska, spanska och katalanska (1.1.0).
check( 'de → EUR', cv_valuta_visitor_currency( 'de', $map ), 'EUR' );
check( 'de SEK', cv_valuta_format( 12950, 'SEK', 'de' ), n( '12.950~SEK' ) );
check( 'de EUR', cv_valuta_format( 1130, 'EUR', 'de' ), n( '1.130~€' ) );
check( 'es EUR', cv_valuta_format( 1130, 'EUR', 'es' ), n( '1.130~€' ) );
check( 'ca NOK', cv_valuta_format( 14500, 'NOK', 'ca' ), n( '14.500~NOK' ) );
check( 'de_DE EUR', cv_valuta_format( 1130, 'EUR', 'de_DE' ), n( '1.130~€' ) );
check( 'fr oförändrat', cv_valuta_format( 1130, 'EUR', 'fr' ), n( '1~130~€' ) );
$p = cv_valuta_build( 12950, 'SEK', 'de', $map, $rates, $round );
check( 'svensk resa de', $p['price'] . ' ' . $p['conversion'], n( '12.950~SEK ≈~1.180~€' ) );
$p = cv_valuta_build( 14500, 'NOK', 'es', $map, $rates, $round );
check( 'norsk resa es', $p['conversion'], n( '≈~1.260~€' ) );
check( 'info de', cv_valuta_info_text( 'SEK', 'de', 'parentes' ), 'Die Reise wird in SEK abgerechnet. Der Betrag in Klammern ist eine ungefähre Umrechnung zum Tageskurs der Europäischen Zentralbank.' );
check( 'info de under', strpos( cv_valuta_info_text( 'SEK', 'de', 'under' ), 'unter dem Preis' ) !== false, true );
check( 'info es', strpos( cv_valuta_info_text( 'NOK', 'es', 'parentes' ), 'El viaje se factura en NOK' ) === 0, true );
check( 'info ca', strpos( cv_valuta_info_text( 'NOK', 'ca', 'under' ), 'sota el preu' ) !== false, true );
check( 'info fr → engelska', strpos( cv_valuta_info_text( 'SEK', 'fr', 'parentes' ), 'The tour is invoiced' ) === 0, true );
check( 'info fr egen text', cv_valuta_info_text( 'SEK', 'fr', 'parentes', array( 'fr' => array( 'parentes' => 'Facturé en {valuta}.' ) ) ), 'Facturé en SEK.' );
check( 'info fr bara parentes ifylld → engelska under', strpos( cv_valuta_info_text( 'SEK', 'fr', 'under', array( 'fr' => array( 'parentes' => 'Facturé en {valuta}.' ) ) ), 'below the price' ) !== false, true );
check( 'info fi → engelska', cv_valuta_info_lang( 'fi' ), 'en' );
check( 'info nn → no', cv_valuta_info_lang( 'nn' ), 'no' );

// Källor.
$ecb = "<gesmes:Envelope><Cube><Cube time='2026-12-16'><Cube currency='USD' rate='1.05'/><Cube currency='DKK' rate='7.4612'/><Cube currency='NOK' rate='11.765'/><Cube currency='SEK' rate='10.98'/></Cube></Cube></gesmes:Envelope>";
check( 'ECB', cv_valuta_parse_ecb( $ecb ), array( 'date' => '2026-12-16', 'rates' => array( 'SEK' => 10.98, 'NOK' => 11.765, 'DKK' => 7.4612 ) ) );
check( 'ECB utan SEK', cv_valuta_parse_ecb( "<Cube time='2026-12-16'><Cube currency='NOK' rate='11.7'/><Cube currency='DKK' rate='7.46'/></Cube>" ), null );
check( 'ECB skräp', cv_valuta_parse_ecb( '<html>fel</html>' ), null );
$ff = '{"amount":1.0,"base":"EUR","date":"2026-12-16","rates":{"DKK":7.4612,"NOK":11.765,"SEK":10.98}}';
check( 'Frankfurter', cv_valuta_parse_frankfurter( $ff ), array( 'date' => '2026-12-16', 'rates' => array( 'SEK' => 10.98, 'NOK' => 11.765, 'DKK' => 7.4612 ) ) );
check( 'Frankfurter fel bas', cv_valuta_parse_frankfurter( '{"base":"USD","date":"2026-12-16","rates":{"DKK":7,"NOK":11,"SEK":10}}' ), null );

echo "$pass godkända, $fail fel\n";
exit( $fail ? 1 : 0 );
