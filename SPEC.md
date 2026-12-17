# Specifikation – Valutaplugin för cyklavandra.se

(Kopia av avsnittet *Specifikation* och testchecklistan i Claude-dokumentet
"Valutaplugin för cyklavandra.se – instruktioner till Claude Code", 2026-12-17.)

## Syfte

Cykla & Vandras självguidade resor till Sverige, Norge och (snart) Danmark har priser i resans
egen valuta: SEK, NOK eller DKK. Besökaren ska alltid se resans pris i resans valuta och, när det
behövs, en ungefärlig omräkning till sin egen valuta. De guidade resorna berörs inte; där används
inte kortkoden.

## Teknisk miljö

- WordPress med temat Avada, hostat på one.com.
- WPML för språk. Språkversioner: svenska (standard), norska (/no/), danska (/da/), finska (/fi/),
  engelska (/en/) och isländska. Fler språk kan tillkomma.
- Pluginet ska vara fristående, utan beroenden till andra plugin än WPML (och fungera även om WPML
  saknas; då behandlas allt som svenska).
- PHP 8.0+, WordPress coding standards, all text översättningsbar med textdomän `cv-valuta`.

## Byggstandard: följ de befintliga pluginen

- **Referens:** AI-sök-pluginet i GitHub-organisationen Cyklavandra-se: mappstruktur, prefix och
  namngivning, pluginhuvud, adminsidor, byggsteg för zip, versionering och releaser.
- **Meny:** undermenyn **Valutakurser** under den gemensamma menyn **Cykla & Vandra**, registrerad
  som i de andra pluginen så att toppmenyn bara skapas en gång.
- **Ikon:** samma stil som i de tidigare pluginen, med ett valutamotiv.
- **Vid konflikt:** följ AI-sök och tala om vad som skiljer.

## Kortkod

`[pris belopp="12950" valuta="SEK"]`

- `belopp`: heltal i resans valuta. Mellanslag och punkter tolereras ("12 950", "12.950").
- `valuta`: SEK, NOK eller DKK. Standard SEK.
- Valfritt `visning="parentes"` eller `visning="under"` överstyr standardinställningen.
- Ska fungera i Avadas textblock och i rubriker/element där kortkoder tillåts.

## Vilken valuta besökaren ska se

Efter sidans WPML-språk (`apply_filters('wpml_current_language', null)`):

| Språk | Besökarens valuta |
|---|---|
| svenska (sv) | SEK |
| norska (no / nb) | NOK |
| danska (da) | DKK |
| alla andra språk | EUR |

Kopplingen ska kunna ändras i inställningarna.

## Visningsregel

- Samma valuta som besökarens: bara priset, `12 950 SEK`.
- Annars: `12 950 SEK (≈ 1 130 €)`.

## Format och avrundning

- Tusentalsavgränsare: hårt mellanslag på sv/no/da/fi/is, kommatecken på engelska.
- `SEK`, `NOK`, `DKK` efter beloppet. Euro `1 130 €`, på engelska `€1,130`.
- Omräknade belopp avrundas till närmaste 10 (EUR) och 100 (SEK, NOK, DKK); inställbart.
- `≈` i stället för "cirka".
- Läge `parentes` (standard) och `under` (egen rad, mindre och ljusare, utan parentes).
- CSS-klasser `cv-pris`, `cv-pris-belopp`, `cv-pris-omrakning`; minimal CSS bara för `under`.

## Valutakurser

- ECB: `https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml`, korskurser via EUR.
- Reserv: `https://api.frankfurter.dev/v1/latest?base=EUR&symbols=SEK,NOK,DKK`.
- WP-Cron en gång per natt, cirka 04:00 svensk tid.
- Sparas i optionen `cv_valuta_kurser`; inga externa anrop vid sidvisning.
- Misslyckad hämtning: behåll gamla kurser, logga. Inga kurser alls: bara resans pris.
- Kurser äldre än 7 dagar: varning i adminpanelen.

## Inställningssida (Cykla & Vandra → Valutakurser)

Aktuella kurser och datum, knappen **Hämta kurser nu**, standardvisning, avrundning per valuta,
språk → valuta, text för informationsraden per språk.

## Informationsrad `[pris_info valuta="SEK"]`

Visas bara när en omräkning visas. Standardtexter (sv, no, da, övriga = engelska); i läget
`under` byts "inom parentes" mot "under priset" o.s.v.

## Cache

Sidcache per språk-URL; gårdagens kurs i en cachad sida är acceptabelt. Rensa gärna cacheplugin
efter lyckad hämtning (inget krav).

## Leverans

Repo `Cyklavandra-se/cv-valuta` med svensk README, pluginhuvud "Cykla & Vandra – Valuta",
version 1.0.0, enhetstester, zip + GitHub-release, avinstallation tar bort option och cron-jobb.

## Testchecklista

- [ ] Svensk resa på svenska sidan: bara SEK, ingen informationsrad.
- [ ] Svensk resa på /no/: SEK och ≈ NOK.
- [ ] Svensk resa på /da/: SEK och ≈ DKK.
- [ ] Svensk resa på /en/ och /fi/: SEK och ≈ €.
- [ ] Norsk resa på /no/: bara NOK.
- [ ] Norsk resa på svenska sidan: NOK och ≈ SEK.
- [ ] Visningsläget "under" ser bra ut i Avada, även på mobil.
- [ ] Knappen "Hämta kurser nu" uppdaterar datumet.
- [ ] Med kurserna tillfälligt raderade visas bara grundpriset och sidan fungerar.
