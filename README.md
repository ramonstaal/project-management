# Nima Projects

- `www/` is de website. Alles hierin staat op de server in `~/www`.
- `www/projecten/` bevat een map per project.
- `www/beheer/` is de beheer-app: https://nima-projects.nl/beheer/
- `prive/` staat op de server naast `www`, dus niet bereikbaar via de browser. Hier staan het wachtwoord (versleuteld), de Google-sleutel en de prullenbak.

## Een project toevoegen zonder de app

Maak een map in `www/projecten/`, zet er foto's in (jpg, png of webp) en voeg een `project.json` toe:

```json
{
    "titel": "Badkamer met inloopdouche",
    "beschrijving": "Wat er gemaakt is.",
    "dienst": "Badkamer",
    "plaats": "Haarlem",
    "periode": { "van": "2026-03", "tot": "2026-05" },
    "zichtbaar": true,
    "volgorde": 1,
    "fotos": [
        { "bestand": "douche.jpg", "omschrijving": "Inloopdouche met zwarte kraan" }
    ]
}
```

- Alle velden zijn optioneel. Zonder `fotos` worden alle foto's op naam gesorteerd getoond.
- `dienst`: Badkamer, Uitbouw, Overkapping, Tegelwerk, Wc of Elektra en water.
- Een lager getal bij `volgorde` staat hoger op de website.
- De submap `klein/` maakt de website zelf. Die kun je altijd weggooien.
- `bron` bevat de oorspronkelijke tekst, bijvoorbeeld in het Farsi, en komt niet op de website.

## Foto's bovenaan de homepage

Kies je in de app. De keuze staat in `prive/kop.json`. Zonder keuze toont de site `www/img/steen-wastafels.webp`.

## Contactformulier

`www/aanvraag.php` controleert de aanvraag en mailt hem naar nima@nima-projects.nl. Het adres en de limieten staan bovenin dat bestand. De captcha is de leidingpuzzel, zonder externe dienst. `prive/aanvragen.json` telt alleen tijdstippen voor de limiet.

Bezoekers kunnen tot 8 foto's of bestanden (PDF, Word) meesturen. Die staan in `prive/bijlagen/<nummer van de aanvraag>/`. De controle op inhoud en grootte staat in `www/inc/bijlagen.php`.

## Aanvragen, offertes en facturen

Aanvragen, offertes, facturen, prijzen en bedrijfsgegevens staan in SQLite: `prive/nima.sqlite`. De database en de eerste onderdelen (zonder prijzen) maakt de site zelf aan. Bedragen staan in centen, aantallen in honderdsten. Van elke verstuurde offerte staat de PDF in `prive/offertes/`.

Een factuur is een concept tot hij definitief wordt gemaakt. Dan krijgt hij het volgende nummer van het jaar (2026-001) en komt de PDF in `prive/facturen/`. Daarna verandert hij niet meer; corrigeren gaat met een creditfactuur. Offertes en facturen hebben elk een eigen nummerreeks.

Vanuit een offerte kan een aanbetalingsfactuur worden gemaakt. Het standaardpercentage (40) staat bij Bedrijfsgegevens. Een gewone factuur bij dezelfde offerte trekt de definitieve aanbetalingen er vanzelf af. Instellingen staan in de tabel `instellingen`, standaardprijzen in `onderdelen`.

 De PDF komt uit `www/inc/offerte.php`, zonder externe bibliotheek.

## Wachtwoord of Google-sleutel instellen

`php prive/instellen.php`, op de server uitgevoerd.

## Uploaden

De server is de baas over `projecten/`: de app past die map daar aan. Sla hem en `prive/` dus over bij het uploaden van een nieuwe versie.

## Talen van het beheer

Staan standaard uit. Zet ze aan in het beheer bij Instellingen, Taal. De teksten staan per taal in `www/beheer/i18n/<taal>.json`, met sleutels zoals `factuur.maakDefinitief`; `nl.json` is de bron. Ontbreekt een sleutel, dan verschijnt de Nederlandse tekst. In de code: `t('foto.bezig', { n: 1, totaal: 3 })`.

Een taal erbij: maak het JSON-bestand en voeg de code toe aan `TALEN` in `www/beheer/i18n.js` en `www/inc/db.php`. `node i18n-test.mjs` controleert of alle talen dezelfde sleutels, invulwaarden en meervoudsvormen hebben.

Eigen vertalingen van de prijslijst staan in de tabel `onderdeel_vertalingen`. Offertes, facturen en de website blijven Nederlands.
