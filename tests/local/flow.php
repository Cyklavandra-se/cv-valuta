<?php
/**
 * Provkörning i en lokal WordPress (se README.md i den här mappen).
 * ECB/Frankfurter mockas med pre_http_request och WPML med wpml_current_language.
 *
 * Kör: php tests/local/flow.php ../wptest   (två gånger första gången: den första aktiverar pluginen)
 */

$cv_wp_dir = rtrim( $argv[1] ?? __DIR__ . '/../../../wptest', '/' ) . '/wp';
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
require $cv_wp_dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';

if ( ! is_plugin_active( 'cv-valuta/cv-valuta.php' ) ) {
	$r = activate_plugin( 'cv-valuta/cv-valuta.php' );
	echo is_wp_error( $r ) ? $r->get_error_message() : 'Aktiverad. Kör skriptet igen.', "\n";
	exit;
}

// Mockade källor: 'ecb' = ECB svarar, 'ff' = bara Frankfurter, 'down' = båda nere.
$GLOBALS['http_mode'] = 'ecb';
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		$ok   = function ( $body ) {
			return array( 'response' => array( 'code' => 200, 'message' => 'OK' ), 'body' => $body, 'headers' => array(), 'cookies' => array() );
		};
		$mode = $GLOBALS['http_mode'];
		if ( false !== strpos( $url, 'ecb.europa.eu' ) ) {
			return 'ecb' === $mode
				? $ok( "<gesmes:Envelope><Cube><Cube time='2026-12-16'><Cube currency='USD' rate='1.05'/><Cube currency='DKK' rate='7.4612'/><Cube currency='NOK' rate='11.765'/><Cube currency='SEK' rate='10.98'/></Cube></Cube></gesmes:Envelope>" )
				: new WP_Error( 'http', 'ECB nere' );
		}
		if ( false !== strpos( $url, 'frankfurter' ) ) {
			return 'ff' === $mode
				? $ok( '{"amount":1.0,"base":"EUR","date":"2026-12-17","rates":{"DKK":7.46,"NOK":11.7,"SEK":11.0}}' )
				: array( 'response' => array( 'code' => 503, 'message' => 'x' ), 'body' => '', 'headers' => array(), 'cookies' => array() );
		}
		return $pre;
	},
	10,
	3
);
$GLOBALS['lang'] = 'sv';
add_filter( 'wpml_current_language', function () { return $GLOBALS['lang']; } );

delete_option( 'cv_valuta_options' );
delete_option( 'cv_valuta_kurser' );
delete_option( 'cv_valuta_status' );

echo "Cron: ", wp_date( 'Y-m-d H:i T', wp_next_scheduled( 'cv_valuta_hamta' ), new DateTimeZone( 'Europe/Stockholm' ) ), "\n";

$GLOBALS['lang'] = 'no';
echo "Utan kurser (no): ", do_shortcode( '[pris belopp="12 950" valuta="SEK"] | [pris_info valuta="SEK"]' ), "\n";

print_r( cv_valuta_fetch_rates() );
foreach ( array( 'sv', 'no', 'nb', 'da', 'en', 'fi', 'is' ) as $l ) {
	$GLOBALS['lang'] = $l;
	echo str_pad( $l, 3 ),
		do_shortcode( '[pris belopp="12950" valuta="SEK"]' ), ' || ',
		do_shortcode( '[pris belopp="14.500" valuta="NOK"]' ), ' || ',
		do_shortcode( '[pris_info valuta="SEK"]' ), "\n";
}
$GLOBALS['lang'] = 'en';
echo "Läge under: ", do_shortcode( '[pris belopp="12950" valuta="sek" visning="under"] [pris_info valuta="SEK" visning="under"]' ), "\n";
$GLOBALS['lang'] = 'sv';
echo "Okänd valuta: ", do_shortcode( '[pris belopp="100" valuta="USD"]' ), " | utan belopp: [", do_shortcode( '[pris valuta="SEK"]' ), "] | utan valuta: ", do_shortcode( '[pris belopp="14500"]' ), "\n";
echo "I rubrik: ", do_shortcode( '<h2>Från [pris belopp="14500" valuta="NOK"]</h2>' ), "\n";

$GLOBALS['http_mode'] = 'ff';
print_r( cv_valuta_fetch_rates() );
$GLOBALS['http_mode'] = 'down';
print_r( cv_valuta_fetch_rates() );
echo "Behållna kurser från: ", get_option( 'cv_valuta_kurser' )['source'], "\n";

// Gamla kurser ger varning i admin.
wp_set_current_user( 1 );
$k         = get_option( 'cv_valuta_kurser' );
$k['date'] = '2026-01-01';
update_option( 'cv_valuta_kurser', $k );
ob_start();
do_action( 'admin_notices' );
$cv_notice = trim( wp_strip_all_tags( ob_get_clean() ) );
echo "Notis: ", $cv_notice, "\n";

// Adminsidan sparas som HTML för en skärmdump.
ob_start();
cv_valuta_admin_page();
file_put_contents( dirname( $cv_wp_dir ) . '/admin.html', ob_get_clean() );
echo "Adminsidan: ", dirname( $cv_wp_dir ), "/admin.html\n";

// Raderade kurser: bara grundpriset.
delete_option( 'cv_valuta_kurser' );
$GLOBALS['lang'] = 'en';
echo "Raderade kurser: ", do_shortcode( '[pris belopp="12950" valuta="SEK"] [pris_info valuta="SEK"]' ), "\n";

global $submenu;
do_action( 'admin_menu' );
echo "Meny: ", implode( '; ', wp_list_pluck( $submenu['cyklavandra'] ?? array(), 0 ) ), "\n";
