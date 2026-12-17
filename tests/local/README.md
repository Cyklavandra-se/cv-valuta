# Lokal provkörning

Ingen MySQL behövs: WordPress + SQLite Database Integration (båda från GitHub) + `php`.
wordpress.org, ECB och Frankfurter behöver inte nås – källorna och WPML mockas.

```bash
bash tests/local/setup.sh ../wptest   # klonar WordPress + SQLite, installerar, länkar in pluginen
php tests/local/flow.php ../wptest    # första gången: aktiverar pluginen
php tests/local/flow.php ../wptest    # kör flödet
```

Flödet visar `[pris]` och `[pris_info]` på sv/no/nb/da/en/fi/is, läget under, okänd valuta,
kortkod i rubrik, hämtning från ECB, reserv Frankfurter, båda nere (gamla kurser behålls),
varning för gamla kurser, raderade kurser och menyn. Adminsidan sparas som `admin.html`
bredvid `wp/` och kan fotas med Playwright (lägg in `wp-admin/css/common.css`, `forms.css`
och `list-tables.css` i sidan).

WordPress-notiser om "already registered" i CLI är ofarliga; filtrera bort dem med
`2>&1 | grep -v Notice`.
