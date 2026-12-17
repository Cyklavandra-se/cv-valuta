# CLAUDE.md – Cykla & Vandra Valuta

WordPress-plugin för cyklavandra.se (Avada, WPML, one.com). Kortkoden `[pris]` visar de
självguidade resornas pris i resans valuta (SEK/NOK/DKK) och en ungefärlig omräkning till
besökarens valuta efter sidans WPML-språk. Specifikationen ligger i `SPEC.md`.

Ägare: Pär (Cykla & Vandra). Skriv till honom på **svenska**, kort och konkret.

Byggd efter samma mönster som `Cyklavandra-se/cyklavandra-ai-sok` (meny, uppdaterare,
release-workflow). Vid tveksamhet: gör som där.

## Arkitektur

- `includes/core.php` – rena funktioner utan WordPress (testas av `tests/run.php`):
  `cv_valuta_parse_amount`, `cv_valuta_convert` (kurser per euro, korskurs via EUR),
  `cv_valuta_round`, `cv_valuta_format` (NBSP-tusental, engelska kommatecken och `€1,130`),
  `cv_valuta_visitor_currency` (karta språk → valuta, `*` = övriga), `cv_valuta_build`,
  `cv_valuta_info_text`, `cv_valuta_parse_ecb`, `cv_valuta_parse_frankfurter`.
- `includes/rates.php` – `cv_valuta_fetch_rates()` (ECB, reserv Frankfurter), cron-hooken
  `cv_valuta_hamta` dagligen ca 04:00 Europe/Stockholm, option `cv_valuta_kurser`
  (`rates`, `date`, `fetched`, `source`) och `cv_valuta_status` (senaste försöket).
  Action `cv_valuta_kurser_uppdaterade` och filtret `cv_valuta_purge_cache`.
- `includes/shortcodes.php` – `[pris]`, `[pris_info]`, inline-CSS för läget `under`.
- `includes/admin.php` – undersidan `admin.php?page=cv-valuta` under menyn Cykla&Vandra,
  kort via `cyklavandra_verktyg`, `register_setting( 'cv_valuta', 'cv_valuta_options' )`,
  knappen via `admin-post.php?action=cv_valuta_hamta`, varning om kurserna är > 7 dagar.
- `cyklavandra-meny.php` – kopierad **oförändrad** från `bokningsformular`. Ändra den aldrig här.
- `includes/updater.php` – kopia av AI-söks uppdaterare med prefixet `cv_valuta_`.

## Regler

- Vid sidvisning får inga externa anrop göras.
- Sidan får aldrig gå sönder: saknas kurser visas bara resans pris.
- Höj alltid `Version:` och `CV_VALUTA_VERSION` vid ändring, och lägg en rad under "Versioner" i README.md.
- Nya inställningar ska ha standardvärden i `cv_valuta_defaults()`.
- Kör alltid `php tests/run.php` och `php -l` på ändrade filer.

## Release

**Släpp aldrig en ny version förrän Pär uttryckligen ber om det.**
Workflowen `release.yml` (Run workflow på `main`) kör testerna, skapar taggen `v` + `Version:`,
releasen och `cv-valuta.zip`.
