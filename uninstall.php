<?php
/**
 * Tar bort kurser, inställningar och cron-jobbet när tillägget avinstalleras.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cv_valuta_kurser' );
delete_option( 'cv_valuta_options' );
delete_option( 'cv_valuta_status' );
delete_option( 'cv_valuta_gh_status' );
delete_site_transient( 'cv_valuta_gh_release' );
wp_clear_scheduled_hook( 'cv_valuta_hamta' );
