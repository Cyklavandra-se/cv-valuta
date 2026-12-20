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
  `cv_valuta_round`, `cv_valuta_format` (talformat från `cv_valuta_number_style`: NBSP-tusental som standard,
  engelska kommatecken och `€1,130`, tyska/spanska/katalanska punkt; filtret `cv_valuta_talformat`),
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
- `includes/updater.php` – kopia av AI-söks uppdaterare med prefixet `cv_valuta_`
  (repo `Cyklavandra-se/cv-valuta`, bilaga `cv-valuta.zip`, cache `cv_valuta_gh_release`, status `cv_valuta_gh_status`).
- `uninstall.php` – tar bort optionerna `cv_valuta_kurser`, `cv_valuta_options`, `cv_valuta_status`,
  `cv_valuta_gh_status`, transienten `cv_valuta_gh_release` och cron-hooken. Avaktivering tar bara bort cron-hooken.

## Beteende värt att känna till

- **Språk:** `cv_valuta_current_lang()` = `wpml_current_language`, utan WPML `sv`. Kartan i inställningen
  `sprak` har standard `sv=SEK, no=NOK, nb=NOK, da=DKK, *=EUR`; `sv_SE`/`pt-br` normaliseras och faller
  tillbaka på basspråket och sedan `*`. Adminsidan listar WPML:s aktiva språk; koder som inte är aktiva
  (t.ex. `nb`) ligger i textrutan "Fler språkkoder".
- **Informationsraden** har inbyggda texter för sv, no (även nb/nn), da, en, de, es och ca
  (`cv_valuta_default_info_texts`). Andra språk (fi, is, fr …) får engelska, eller sin egen text om den är ifylld
  i inställningarna (`cv_valuta_info_lang( $lang, $custom )`). Adminsidan visar fält för de inbyggda språken plus
  alla aktiva WPML-språk (`cv_valuta_info_langs`). Två varianter per språk: `parentes` och `under`. Egna texter
  sparas bara om de skiljer sig från de inbyggda. Utdata: `<span class="cv-pris-info">`.
- **Nytt språk på sajten:** valutan blir den för "Alla andra språk" (EUR) och väljs annars under Valutakurser.
  Talformatet är NBSP om språket inte finns i `cv_valuta_number_style`; lägg till det där om språket skriver
  tal annorlunda (och ett test i `tests/run.php`).
- **Okänd valuta** i `[pris]` (t.ex. USD): beloppet visas utan omräkning. Saknas `belopp`: tom sträng.
- **Aktivering** schemalägger den nattliga hämtningen och en engångshämtning direkt. Varningen "inga kurser"
  visas först när ett hämtningsförsök gjorts (`cv_valuta_status` finns).
- **Adminsidan** har en förhandsvisning (12 950 SEK, 14 500 NOK, 11 500 DKK på alla språk) – inte i specen,
  men praktisk för testchecklistan.
- **Format:** belopp och valuta binds ihop med hårda mellanslag (U+00A0) så att priset aldrig bryts.

## Avvikelser från specen och AI-sök

- `Requires PHP: 8.0` enligt specen (AI-sök anger 7.4). Koden använder inget som kräver mer än 7.4.
- Cachetömning efter hämtning: WP Rocket, W3 Total Cache, WP Super Cache, LiteSpeed, Autoptimize.
  **One.com:s egen cache (Performance Cache) töms inte** – lägg till om sajten använder den.
- Release-workflowen kör `php -l` och `php tests/run.php` innan zip-filen byggs (AI-sök gör inte det).

## Öppna punkter

- Hämtningen är bara testad med mockade svar: molnmiljön når inte ECB eller Frankfurter. Kontrollera
  **Hämta kurser nu** på sajten efter installationen.
- Testchecklistan i `SPEC.md` är inte genomgången på sajten (Avada, mobil, riktiga resesidor).
- Priserna på de 10–12 självguidade resorna är inte utbytta mot kortkoden än.

## Resehubben

Resehubben (repot `Cyklavandra-se/resehubb`, Google Apps Script) skapar och prisuppdaterar resesidorna.
Dess `CLAUDE.md` har avsnittet "Priser i SEK, NOK och DKK: valutapluginet (`[pris]`)" om hur den ska skriva
och läsa kortkoden. Ändras kortkodens syntax eller beteende här: uppdatera det avsnittet också.

## Regler

- Vid sidvisning får inga externa anrop göras.
- Sidan får aldrig gå sönder: saknas kurser visas bara resans pris.
- Höj alltid `Version:` och `CV_VALUTA_VERSION` vid ändring, och lägg en rad under "Versioner" i README.md.
- Nya inställningar ska ha standardvärden i `cv_valuta_defaults()`.
- Kör alltid `php tests/run.php` och `php -l` på ändrade filer.

## Testa

- `php tests/run.php` – enhetstester av `includes/core.php` (utan WordPress).
- `tests/local/` – provkörning i en lokal WordPress med SQLite, utan MySQL och utan nätåtkomst till
  wordpress.org, ECB eller Frankfurter (WordPress och SQLite-pluginen klonas från GitHub):
  `bash tests/local/setup.sh ../wptest`, sedan `php tests/local/flow.php ../wptest` två gånger
  (första gången aktiveras pluginen). Källorna mockas med `pre_http_request`, WPML med `wpml_current_language`.
  Se `tests/local/README.md`. Kör aldrig `do_action( 'init' )` igen i skript, och använd inte variabeln `$wp`
  (krockar med WordPress globala `$wp`).

## Release

**Släpp aldrig en ny version förrän Pär uttryckligen ber om det.**
Workflowen `release.yml` (Run workflow på `main`) kör testerna, skapar taggen `v` + `Version:`,
releasen och `cv-valuta.zip`. `tests/`, `SPEC.md`, `README.md` och `CLAUDE.md` följer inte med i zip-filen.

Från molnsessionen:

1. Höj `Version:` och `CV_VALUTA_VERSION`, lägg raden under "Versioner" i README.md, pusha till `main`.
2. `gh workflow run release.yml --ref main -R Cyklavandra-se/cv-valuta`, följ med `gh run watch <id> --exit-status`.
3. Kontrollera zip-filen via REST (GraphQL är spärrat i sessionen, så `gh release view/download` fungerar inte):
   `gh api repos/Cyklavandra-se/cv-valuta/releases/tags/vX.Y.Z --jq '.assets[].name'` och
   `gh api -H "Accept: application/octet-stream" repos/Cyklavandra-se/cv-valuta/releases/assets/<id> > cv-valuta.zip`.
4. Direktlänk till Pär: `https://github.com/Cyklavandra-se/cv-valuta/releases/download/vX.Y.Z/cv-valuta.zip`.

Ändringar som inte påverkar pluginfilerna (t.ex. CLAUDE.md, tester) kräver ingen ny version.

**Nya repon i organisationen:** Claudes GitHub-app måste få åtkomst till repot (Pär: claude.ai/connect-github
eller GitHub → Cyklavandra-se → Settings → GitHub Apps → Claude → Configure) innan en session kan pusha.

## Historik

- 1.1.0 släpptes 2026-12-20 (https://github.com/Cyklavandra-se/cv-valuta/releases/tag/v1.1.0): tyska, spanska och katalanska (text och talformat), fält för informationsraden per WPML-språk.
- 1.0.0 släpptes 2026-12-17 (https://github.com/Cyklavandra-se/cv-valuta/releases/tag/v1.0.0).
