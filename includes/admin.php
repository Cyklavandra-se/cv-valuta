<?php
/**
 * Admin: Cykla&Vandra → Valutakurser (gemensam meny från cyklavandra-meny.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'admin_menu',
	function () {
		add_submenu_page(
			Cyklavandra_Meny::SLUG,
			__( 'Valutakurser', 'cv-valuta' ),
			__( 'Valutakurser', 'cv-valuta' ),
			'manage_options',
			'cv-valuta',
			'cv_valuta_admin_page'
		);
	}
);

// Kortet på översiktssidan Cykla&Vandra.
add_filter(
	'cyklavandra_verktyg',
	function ( $verktyg ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $verktyg;
		}
		$verktyg[] = array(
			'titel'       => __( 'Valutakurser', 'cv-valuta' ),
			'beskrivning' => __( 'Priser i SEK, NOK och DKK med ungefärlig omräkning efter sidans språk. Kurser från ECB varje natt.', 'cv-valuta' ),
			'url'         => admin_url( 'admin.php?page=cv-valuta' ),
			'version'     => CV_VALUTA_VERSION,
			'ikon'        => plugins_url( 'assets/icon.svg', CV_VALUTA_FILE ),
		);
		return $verktyg;
	}
);

add_action(
	'admin_init',
	function () {
		register_setting(
			'cv_valuta',
			'cv_valuta_options',
			array(
				'sanitize_callback' => 'cv_valuta_sanitize_options',
			)
		);
	}
);

function cv_valuta_sanitize_options( $in ) {
	$in  = is_array( $in ) ? $in : array();
	$d   = cv_valuta_defaults();
	$out = cv_valuta_options();

	$out['visning'] = in_array( $in['visning'] ?? '', array( 'parentes', 'under' ), true ) ? $in['visning'] : $d['visning'];

	foreach ( cv_valuta_all_currencies() as $c ) {
		$v                       = (int) ( $in['avrundning'][ $c ] ?? $d['avrundning'][ $c ] );
		$out['avrundning'][ $c ] = max( 1, min( 10000, $v ) );
	}

	$map = array();
	foreach ( (array) ( $in['sprak'] ?? array() ) as $lang => $cur ) {
		$lang = '*' === $lang ? '*' : cv_valuta_norm_lang( sanitize_text_field( (string) $lang ) );
		$cur  = cv_valuta_norm_currency( $cur );
		if ( '' !== $lang && $cur ) {
			$map[ $lang ] = $cur;
		}
	}
	// Extra rader "kod = VALUTA" för språk som inte finns i listan.
	foreach ( preg_split( '/\R/', (string) ( $in['sprak_extra'] ?? '' ) ) as $line ) {
		if ( preg_match( '/^\s*([A-Za-z_-]{2,10})\s*[=:]\s*([A-Za-z]{3})\s*$/', $line, $m ) && cv_valuta_norm_currency( $m[2] ) ) {
			$map[ cv_valuta_norm_lang( $m[1] ) ] = cv_valuta_norm_currency( $m[2] );
		}
	}
	if ( empty( $map['*'] ) ) {
		$map['*'] = 'EUR';
	}
	$out['sprak'] = $map;

	$builtin            = cv_valuta_default_info_texts();
	$out['info_texter'] = array();
	foreach ( array_keys( cv_valuta_info_langs() ) as $l ) {
		foreach ( array( 'parentes', 'under' ) as $mode ) {
			$default = $builtin[ $l ][ $mode ] ?? '';
			$v       = trim( sanitize_textarea_field( (string) ( $in['info_texter'][ $l ][ $mode ] ?? '' ) ) );
			// Samma som den inbyggda texten sparas inte, så att framtida ändringar i pluginen slår igenom.
			if ( '' !== $v && $v !== $default ) {
				$out['info_texter'][ $l ][ $mode ] = $v;
			}
		}
	}
	return $out;
}

/* -------------------------------------------------------------------------
 * Knappen "Hämta kurser nu"
 * ---------------------------------------------------------------------- */

add_action(
	'admin_post_cv_valuta_hamta',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Behörighet saknas.', 'cv-valuta' ) );
		}
		check_admin_referer( 'cv_valuta_hamta' );
		$r = cv_valuta_fetch_rates();
		wp_safe_redirect( admin_url( 'admin.php?page=cv-valuta&hamtat=' . ( $r['ok'] ? '1' : '0' ) ) );
		exit;
	}
);

/* -------------------------------------------------------------------------
 * Varning om kurserna saknas eller är äldre än 7 dagar
 * ---------------------------------------------------------------------- */

add_action(
	'admin_notices',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$age = cv_valuta_rates_age_days();
		$url = admin_url( 'admin.php?page=cv-valuta' );
		if ( null === $age ) {
			// Direkt efter aktiveringen hämtas kurserna i bakgrunden; varna inte förrän det har hunnit ske.
			if ( ! get_option( 'cv_valuta_status' ) ) {
				return;
			}
			$msg = __( 'Inga valutakurser är sparade, så priserna visas utan omräkning.', 'cv-valuta' );
		} elseif ( $age > 7 ) {
			/* translators: %d: antal dagar */
			$msg = sprintf( __( 'Valutakurserna är %d dagar gamla. Den nattliga hämtningen verkar inte fungera.', 'cv-valuta' ), $age );
		} else {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
			esc_html__( 'Valuta:', 'cv-valuta' ),
			esc_html( $msg ),
			esc_url( $url ),
			esc_html__( 'Gå till Valutakurser', 'cv-valuta' )
		);
	}
);

/* -------------------------------------------------------------------------
 * Sidan
 * ---------------------------------------------------------------------- */

function cv_valuta_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$o      = cv_valuta_options();
	$rec    = cv_valuta_get_rates_record();
	$status = get_option( 'cv_valuta_status', array() );
	$langs  = cv_valuta_active_langs();
	$next   = wp_next_scheduled( 'cv_valuta_hamta' );
	$fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Valutakurser', 'cv-valuta' ); ?></h1>

		<?php if ( isset( $_GET['hamtat'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice <?php echo '1' === $_GET['hamtat'] ? 'notice-success' : 'notice-error'; // phpcs:ignore WordPress.Security.NonceVerification ?> is-dismissible">
				<p><?php echo esc_html( $status['message'] ?? '' ); ?></p>
			</div>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Aktuella kurser', 'cv-valuta' ); ?></h2>
		<?php if ( $rec ) : ?>
			<table class="widefat striped" style="max-width:520px">
				<thead><tr><th><?php esc_html_e( 'Valuta', 'cv-valuta' ); ?></th><th><?php esc_html_e( 'Per euro', 'cv-valuta' ); ?></th><th><?php esc_html_e( '1 000 SEK =', 'cv-valuta' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( cv_valuta_trip_currencies() as $c ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $c ); ?></strong></td>
						<td><?php echo esc_html( number_format_i18n( (float) ( $rec['rates'][ $c ] ?? 0 ), 4 ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (float) cv_valuta_convert( 1000, 'SEK', $c, $rec['rates'] ), 2 ) . ' ' . $c ); ?></td>
					</tr>
				<?php endforeach; ?>
					<tr>
						<td><strong>EUR</strong></td>
						<td>1</td>
						<td><?php echo esc_html( number_format_i18n( (float) cv_valuta_convert( 1000, 'SEK', 'EUR', $rec['rates'] ), 2 ) . ' EUR' ); ?></td>
					</tr>
				</tbody>
			</table>
			<p>
				<?php
				printf(
					/* translators: 1: kursdatum, 2: källa, 3: tidpunkt */
					esc_html__( 'Kursdatum: %1$s (från %2$s). Senast hämtat: %3$s.', 'cv-valuta' ),
					'<strong>' . esc_html( $rec['date'] ) . '</strong>', // phpcs:ignore WordPress.Security.EscapeOutput
					esc_html( $rec['source'] ?? '' ),
					esc_html( wp_date( $fmt, (int) ( $rec['fetched'] ?? 0 ) ) )
				);
				?>
			</p>
		<?php else : ?>
			<p><em><?php esc_html_e( 'Inga kurser är sparade ännu. Priserna visas utan omräkning tills kurserna har hämtats.', 'cv-valuta' ); ?></em></p>
		<?php endif; ?>

		<?php if ( ! empty( $status ) && empty( $status['ok'] ) ) : ?>
			<div class="notice notice-error inline"><p>
				<?php
				printf(
					/* translators: 1: tidpunkt, 2: felmeddelande */
					esc_html__( 'Senaste försöket (%1$s) misslyckades: %2$s', 'cv-valuta' ),
					esc_html( wp_date( $fmt, (int) $status['time'] ) ),
					esc_html( $status['message'] )
				);
				?>
			</p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="cv_valuta_hamta">
			<?php wp_nonce_field( 'cv_valuta_hamta' ); ?>
			<p>
				<button class="button button-primary"><?php esc_html_e( 'Hämta kurser nu', 'cv-valuta' ); ?></button>
				<?php if ( $next ) : ?>
					<span class="description" style="margin-left:8px">
						<?php
						/* translators: %s: tidpunkt */
						printf( esc_html__( 'Nästa automatiska hämtning: %s.', 'cv-valuta' ), esc_html( wp_date( $fmt, $next ) ) );
						?>
					</span>
				<?php endif; ?>
			</p>
		</form>
		<p class="description"><?php esc_html_e( 'Källa: Europeiska centralbankens dagliga referenskurser (reserv: Frankfurter, samma ECB-data). ECB publicerar inga kurser på helger och helgdagar; då gäller senaste kursen.', 'cv-valuta' ); ?></p>

		<?php if ( $rec ) : ?>
			<h2><?php esc_html_e( 'Förhandsvisning med dagens kurser', 'cv-valuta' ); ?></h2>
			<?php
			$examples = array(
				array( 12950, 'SEK' ),
				array( 14500, 'NOK' ),
				array( 11500, 'DKK' ),
			);
			$preview  = array_unique( array_merge( array( 'sv', 'no', 'da', 'en', 'fi' ), array_keys( $langs ) ) );
			?>
			<table class="widefat striped" style="max-width:1100px">
				<thead><tr>
					<th><?php esc_html_e( 'Resa', 'cv-valuta' ); ?></th>
					<?php foreach ( $preview as $l ) : ?>
						<th><?php echo esc_html( ( $langs[ $l ] ?? $l ) . ' (' . $l . ')' ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $examples as $ex ) : ?>
					<tr>
						<td><?php echo esc_html( cv_valuta_format( $ex[0], $ex[1], 'sv' ) ); ?></td>
						<?php
						foreach ( $preview as $l ) :
							$p = cv_valuta_build( $ex[0], $ex[1], $l, $o['sprak'], $rec['rates'], $o['avrundning'] );
							?>
							<td><?php echo esc_html( $p['price'] . ( $p['conversion'] ? ' (' . $p['conversion'] . ')' : '' ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Inställningar', 'cv-valuta' ); ?></h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'cv_valuta' ); ?>
			<table class="form-table">
				<tr>
					<th><?php esc_html_e( 'Standardvisning', 'cv-valuta' ); ?></th>
					<td>
						<label><input type="radio" name="cv_valuta_options[visning]" value="parentes" <?php checked( $o['visning'], 'parentes' ); ?>> <?php esc_html_e( 'Parentes: 12 950 SEK (≈ 1 130 €)', 'cv-valuta' ); ?></label><br>
						<label><input type="radio" name="cv_valuta_options[visning]" value="under" <?php checked( $o['visning'], 'under' ); ?>> <?php esc_html_e( 'Under: omräkningen på en egen rad under priset, i mindre och ljusare text', 'cv-valuta' ); ?></label>
						<p class="description"><?php esc_html_e( 'Kan ändras för en enskild förekomst med visning="parentes" eller visning="under" i kortkoden.', 'cv-valuta' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Avrundning', 'cv-valuta' ); ?></th>
					<td>
						<?php foreach ( cv_valuta_all_currencies() as $c ) : ?>
							<label style="display:inline-block;margin-right:16px"><?php echo esc_html( $c ); ?>
								<?php esc_html_e( 'till närmaste', 'cv-valuta' ); ?>
								<input type="number" min="1" max="10000" step="1" class="small-text" name="cv_valuta_options[avrundning][<?php echo esc_attr( $c ); ?>]" value="<?php echo esc_attr( (int) $o['avrundning'][ $c ] ); ?>">
							</label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Gäller omräknade belopp. Resans eget pris visas alltid exakt.', 'cv-valuta' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Besökarens valuta per språk', 'cv-valuta' ); ?></th>
					<td>
						<table class="widefat" style="max-width:420px">
							<tbody>
							<?php
							$shown = array();
							foreach ( $langs as $l => $name ) :
								$shown[] = $l;
								$cur     = $o['sprak'][ $l ] ?? '';
								?>
								<tr>
									<td><?php echo esc_html( $name . ' (' . $l . ')' ); ?></td>
									<td><?php cv_valuta_currency_select( 'cv_valuta_options[sprak][' . $l . ']', $cur, true ); ?></td>
								</tr>
							<?php endforeach; ?>
								<tr>
									<td><strong><?php esc_html_e( 'Alla andra språk', 'cv-valuta' ); ?></strong></td>
									<td><?php cv_valuta_currency_select( 'cv_valuta_options[sprak][*]', $o['sprak']['*'], false ); ?></td>
								</tr>
							</tbody>
						</table>
						<?php
						$extra = array();
						foreach ( $o['sprak'] as $l => $cur ) {
							if ( '*' !== $l && ! in_array( (string) $l, $shown, true ) ) {
								$extra[] = $l . ' = ' . $cur;
							}
						}
						?>
						<p><label for="cv-valuta-extra"><?php esc_html_e( 'Fler språkkoder (en per rad, t.ex. nb = NOK):', 'cv-valuta' ); ?></label><br>
							<textarea id="cv-valuta-extra" rows="3" cols="30" name="cv_valuta_options[sprak_extra]"><?php echo esc_textarea( implode( "\n", $extra ) ); ?></textarea></p>
						<p class="description"><?php esc_html_e( 'Språken hämtas från WPML. Nya språk i WPML dyker upp här automatiskt och får valutan för "Alla andra språk" tills du väljer något annat.', 'cv-valuta' ); ?></p>
					</td>
				</tr>
				<tr>
					<th><?php esc_html_e( 'Informationsraden [pris_info]', 'cv-valuta' ); ?></th>
					<td>
						<p class="description"><?php esc_html_e( '{valuta} byts mot resans valuta. Tomt fält = inbyggd text. Inbyggda texter finns på svenska, norska, danska, engelska, tyska, spanska och katalanska. Ett språk utan egen text får den engelska.', 'cv-valuta' ); ?></p>
						<?php
						$builtin = cv_valuta_default_info_texts();
						foreach ( cv_valuta_info_langs() as $l => $name ) :
							?>
							<h4 style="margin:14px 0 4px"><?php echo esc_html( $name . ( isset( $builtin[ $l ] ) ? '' : ' – ' . __( 'ingen inbyggd text, engelska visas om fälten är tomma', 'cv-valuta' ) ) ); ?></h4>
							<?php
							foreach ( array( 'parentes', 'under' ) as $mode ) :
								$default = $builtin[ $l ][ $mode ] ?? $builtin['en'][ $mode ];
								?>
								<label style="display:block;margin-bottom:6px">
									<?php echo 'under' === $mode ? esc_html__( 'Visningsläge under', 'cv-valuta' ) : esc_html__( 'Visningsläge parentes', 'cv-valuta' ); ?><br>
									<textarea rows="2" class="large-text" name="cv_valuta_options[info_texter][<?php echo esc_attr( $l ); ?>][<?php echo esc_attr( $mode ); ?>]" placeholder="<?php echo esc_attr( $default ); ?>"><?php echo esc_textarea( $o['info_texter'][ $l ][ $mode ] ?? '' ); ?></textarea>
								</label>
							<?php endforeach; ?>
						<?php endforeach; ?>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2><?php esc_html_e( 'Så används kortkoderna', 'cv-valuta' ); ?></h2>
		<p><code>[pris belopp="12950" valuta="SEK"]</code> – <?php esc_html_e( 'resans pris, med omräkning när besökaren har en annan valuta. valuta kan vara SEK, NOK eller DKK (standard SEK).', 'cv-valuta' ); ?></p>
		<p><code>[pris belopp="14500" valuta="NOK" visning="under"]</code> – <?php esc_html_e( 'samma, men omräkningen på en egen rad.', 'cv-valuta' ); ?></p>
		<p><code>[pris_info valuta="SEK"]</code> – <?php esc_html_e( 'förklaring under prisrutan. Visas bara när en omräkning visas.', 'cv-valuta' ); ?></p>
		<p class="description"><?php esc_html_e( 'CSS-klasser för Avada: cv-pris, cv-pris-belopp, cv-pris-omrakning, cv-pris-under och cv-pris-info.', 'cv-valuta' ); ?></p>
	</div>
	<?php
}

/**
 * Språk som kan ha en egen informationsrad: de inbyggda plus WPML:s aktiva språk (kod → namn).
 * Norska (no, nb, nn) heter "no".
 */
function cv_valuta_info_langs() {
	$names = array(
		'sv' => __( 'Svenska', 'cv-valuta' ),
		'no' => __( 'Norska', 'cv-valuta' ),
		'da' => __( 'Danska', 'cv-valuta' ),
		'en' => __( 'Engelska (och språk utan egen text)', 'cv-valuta' ),
		'de' => __( 'Tyska', 'cv-valuta' ),
		'es' => __( 'Spanska', 'cv-valuta' ),
		'ca' => __( 'Katalanska', 'cv-valuta' ),
	);
	foreach ( cv_valuta_active_langs() as $code => $name ) {
		$key = cv_valuta_info_lang( $code, array( strtok( $code, '-' ) => array( 'x' ) ) );
		if ( ! isset( $names[ $key ] ) ) {
			$names[ $key ] = $name;
		}
	}
	return $names;
}

function cv_valuta_currency_select( $name, $current, $allow_default ) {
	echo '<select name="' . esc_attr( $name ) . '">';
	if ( $allow_default ) {
		echo '<option value="">' . esc_html__( '– som alla andra –', 'cv-valuta' ) . '</option>';
	}
	foreach ( cv_valuta_all_currencies() as $c ) {
		echo '<option value="' . esc_attr( $c ) . '" ' . selected( $current, $c, false ) . '>' . esc_html( $c ) . '</option>';
	}
	echo '</select>';
}
