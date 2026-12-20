# Cykla & Vandra – Valuta

WordPress-plugin för cyklavandra.se. De självguidade resorna i Sverige, Norge och
Danmark har priser i resans egen valuta (SEK, NOK eller DKK). Besökaren ser alltid
resans pris i resans valuta och, när sidans språk har en annan valuta, en ungefärlig
omräkning: `12 950 SEK (≈ 1 130 €)`.

De guidade resorna berörs inte; där används inte kortkoden.

## Kortkoder

### `[pris]`

```
[pris belopp="12950" valuta="SEK"]
[pris belopp="14 500" valuta="NOK" visning="under"]
```

| Attribut | Betydelse |
|---|---|
| `belopp` | Heltal i resans valuta. Mellanslag och punkter går bra (`12 950`, `12.950`). |
| `valuta` | `SEK`, `NOK` eller `DKK`. Standard `SEK`. |
| `visning` | Valfritt: `parentes` eller `under`. Annars gäller inställningen. |

Visning per språk (WPML):

| Språk | Besökarens valuta |
|---|---|
| svenska (sv) | SEK |
| norska (no / nb) | NOK |
| danska (da) | DKK |
| alla andra | EUR |

- Samma valuta som besökarens: bara priset, `12 950 SEK`.
- Annars: priset och omräkningen, `12 950 SEK (≈ 13 500 NOK)`.
- Omräkningen avrundas till närmaste 10 (EUR) eller 100 (SEK, NOK, DKK).
- Talformat per språk:

  | Språk | Exempel |
  |---|---|
  | svenska, norska, danska, finska, isländska och övriga | `12 950 SEK`, `1 130 €` (hårt mellanslag) |
  | engelska | `12,950 SEK`, `€1,130` |
  | tyska, spanska, katalanska | `12.950 SEK`, `1.130 €` |
- Finns inga kurser visas bara resans pris. Sidan går aldrig sönder.

### `[pris_info]`

```
[pris_info valuta="SEK"]
```

En kort förklaring på sidans språk, t.ex. *"Resan faktureras i SEK. Beloppet inom parentes
är en ungefärlig omräkning enligt Europeiska centralbankens dagskurs."* Visas bara när en
omräkning visas (alltså inte på svenska sidan för en svensk resa). Lägg den under prisrutan.
`visning="under"` ger texten för det läget ("under priset").

Inbyggda texter finns på svenska, norska, danska, engelska, tyska, spanska och katalanska.
Andra språk får den engelska texten tills en egen text skrivs in under inställningarna.

### CSS-klasser

`cv-pris` (hela priset), `cv-pris-belopp`, `cv-pris-omrakning`, `cv-pris-under` (läget under)
och `cv-pris-info`. Pluginen lägger bara till CSS för läget *under* (egen rad, mindre och ljusare).

## Valutakurser

- Europeiska centralbankens dagliga referenskurser, reserv Frankfurter (samma ECB-data).
- Hämtas en gång per natt med WP-Cron, cirka 04:00 svensk tid. ECB publicerar inga kurser
  på helger; då gäller senaste kursen.
- Sparas i optionen `cv_valuta_kurser`. Vid sidvisning görs inga externa anrop.
- Misslyckas hämtningen behålls de gamla kurserna och felet loggas och visas i admin.
- Är kurserna äldre än 7 dagar visas en varning i adminpanelen.
- Efter en lyckad hämtning töms sidcachen hos WP Rocket, W3 Total Cache, WP Super Cache,
  LiteSpeed och Autoptimize om de finns.

WP-Cron körs bara när någon besöker sajten. Vill du vara säker kan du lägga in ett riktigt
cron-jobb hos one.com som anropar `https://cyklavandra.se/wp-cron.php` varje natt.

## Inställningar

**Cykla & Vandra → Valutakurser:**

- Aktuella kurser, kursdatum och senaste hämtning, knappen **Hämta kurser nu**.
- Förhandsvisning av tre exempelresor på alla språk med dagens kurser.
- Standardvisning (parentes eller under), avrundning per valuta.
- Besökarens valuta per språk. Språken hämtas från WPML; nya språk får valutan för
  "Alla andra språk" tills du väljer något annat.
- Egna texter till `[pris_info]` per språk: de inbyggda språken plus alla aktiva WPML-språk.
  Ett språk utan inbyggd text (t.ex. franska) får engelska tills fälten fylls i.

## Installation

1. Ladda ner senaste `cv-valuta.zip` under **Releases** – *inte* "Source code (zip)".
2. WordPress → Tillägg → Lägg till nytt → Ladda upp tillägg → Aktivera.
   Därefter kommer nya versioner automatiskt via GitHub-releaserna.
3. Gå till **Cykla & Vandra → Valutakurser**, klicka på **Hämta kurser nu** och kontrollera
   att SEK, NOK och DKK visas med dagens datum.

Utan WPML behandlas allt som svenska.

## Filer

| Fil | Innehåll |
|---|---|
| `cv-valuta.php` | Pluginhuvud, inställningar, språk, aktivering |
| `includes/core.php` | Omräkning, avrundning, formatering, informationstexter, tolkning av ECB/Frankfurter (utan WordPress, testbar) |
| `includes/rates.php` | Hämtning, nattlig cron, lagring, cachetömning |
| `includes/shortcodes.php` | `[pris]`, `[pris_info]` och CSS för läget under |
| `includes/admin.php` | Adminsidan, inställningar, varning om gamla kurser |
| `includes/updater.php` | Uppdateringar från GitHub-releaser (som AI-sök) |
| `cyklavandra-meny.php` | Gemensam meny Cykla&Vandra – kopieras oförändrad från `bokningsformular` |
| `uninstall.php` | Tar bort optioner och cron-jobb |
| `tests/run.php` | Enhetstester: `php tests/run.php` |
| `tests/local/` | Provkörning i lokal WordPress med SQLite (se `tests/local/README.md`) |

## Ny version

1. Höj `Version:` och `CV_VALUTA_VERSION` i `cv-valuta.php` och lägg en rad under
   *Versioner* nedan (den blir releasetexten).
2. Committa och pusha till `main`.
3. På GitHub: **Actions → Bygg release → Run workflow** (gren `main`). Den kör testerna,
   skapar taggen `vX.Y.Z`, releasen och `cv-valuta.zip`.

## Versioner

- **1.1.0** – Tyska, spanska och katalanska: egen text för informationsraden och talformat med punkt (`12.950 SEK (≈ 1.180 €)`). Varje aktivt WPML-språk utan inbyggd text får egna fält för informationsraden under Valutakurser; tomma fält ger engelska som förut.
- **1.0.0** – Första versionen: kortkoderna `[pris]` och `[pris_info]`, besökarens valuta efter WPML-språk, kurser från ECB varje natt (reserv Frankfurter), adminsidan Cykla & Vandra → Valutakurser med förhandsvisning, automatiska uppdateringar från GitHub.
