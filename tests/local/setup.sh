#!/bin/bash
# Sätter upp en lokal WordPress med SQLite (ingen MySQL) och länkar in pluginen.
# Kör från repots rot: bash tests/local/setup.sh [MAPP]   (standard: ../wptest)
set -e
REPO="$(cd "$(dirname "$0")/../.." && pwd)"
DIR="${1:-$REPO/../wptest}"
mkdir -p "$DIR" && cd "$DIR"
DIR="$(pwd)"

[ -d wp ] || git clone -q --depth 1 https://github.com/WordPress/WordPress wp
[ -d sqlite ] || git clone -q --depth 1 https://github.com/WordPress/sqlite-database-integration sqlite

# SQLite-pluginen: monorepot har databaskoden som en symlänk, kopiera in den på riktigt.
P="$DIR/wp/wp-content/plugins/sqlite-database-integration"
rm -rf "$P"
cp -r sqlite/packages/plugin-sqlite-database-integration "$P"
rm -f "$P/wp-includes/database"
cp -r sqlite/packages/mysql-on-sqlite/src "$P/wp-includes/database"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$P#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$P/db.copy" > wp/wp-content/db.php

ln -sfn "$REPO" wp/wp-content/plugins/cv-valuta

cat > wp/wp-config.php <<'CFG'
<?php
define( 'DB_NAME', 'wp' ); define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8' ); define( 'DB_COLLATE', '' );
define( 'DB_DIR', __DIR__ . '/../db/' ); define( 'DB_FILE', 'wp.sqlite' );
$table_prefix = 'wp_';
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_DISPLAY', true );
define( 'DISABLE_WP_CRON', true );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require_once ABSPATH . 'wp-settings.php';
CFG

rm -rf db && mkdir db
php -r '
define( "WP_INSTALLING", true );
$_SERVER["HTTP_HOST"] = "localhost"; $_SERVER["REQUEST_URI"] = "/";
require getcwd() . "/wp/wp-load.php";
require_once ABSPATH . "wp-admin/includes/upgrade.php";
wp_install( "Test", "admin", "admin@example.com", true, "", "pass" );
echo "WordPress installerad i " . getcwd() . "/wp\n";
'
