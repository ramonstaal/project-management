<?php require __DIR__ . '/inc/projecten.php'; ?>
<!doctype html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Nima Projects | Badkamers, uitbouwen en overkappingen</title>
<meta name="description" content="Nima Heydari bouwt badkamers, wc's, uitbouwen en overkappingen. Ook voor tegelwerk, elektra en water.">
<meta name="theme-color" content="#eeeeec">
<link rel="icon" href="img/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@100..125,400..600&display=swap">
<link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
<script src="gallery.js" defer></script>
<script src="formulier.js?v=<?= filemtime(__DIR__ . '/formulier.js') ?>" type="module"></script>
</head>
<body>
<a class="skip" href="#main">Naar de inhoud</a>

<header class="top">
  <a href="#main" class="logo"><img src="img/logo.webp" width="480" height="153" alt="Nima Projects"></a>
  <nav aria-label="Hoofdmenu">
    <a href="#werk">Werk</a>
    <a href="#diensten">Diensten</a>
    <a href="#aanpak">Aanpak</a>
    <a href="#contact" class="btn small">Contact</a>
  </nav>
</header>

<main id="main">
  <section class="hero">
    <div class="hero-text">
      <h1>Je badkamer, uitbouw of overkapping door één bouwer</h1>
      <p>Nima Heydari legt de leidingen, trekt de elektra en zet de laatste tegel. Je hebt dus één vakman in huis, van het eerste sloopwerk tot de kraan die loopt.</p>
      <div class="actions">
        <a class="btn" href="#contact">Bespreek je klus</a>
        <a class="btn quiet" href="#werk">Bekijk het werk</a>
      </div>
    </div>
    <div class="hero-photo">
<?php toon_kop(); ?>
    </div>
  </section>

  <section class="wrap" id="werk">
    <div class="intro">
      <h2>Werk van Nima</h2>
      <p>Elke klus begint met een andere ruimte en andere wensen. Klik op een foto om hem groot te bekijken.</p>
    </div>

<?php toon_projecten(alle_projecten()); ?>
  </section>

  <section class="wrap services" id="diensten">
    <h2>Wat Nima voor je maakt</h2>
    <dl>
      <div><dt>Badkamers</dt><dd>Een complete badkamer, van kale ruimte tot werkende douche. Inclusief leidingen, verlichting, tegels en sanitair.</dd></div>
      <div><dt>Uitbouw</dt><dd>Een grotere keuken of woonkamer aan de achterkant van je huis. Nima bouwt hem en werkt hem vanbinnen af.</dd></div>
      <div><dt>Overkappingen</dt><dd>Een droge plek in de tuin om te zitten, te koken of je fietsen te stallen. Op maat, zodat hij bij je huis past.</dd></div>
      <div><dt>Tegelwerk</dt><dd>Vloeren en wanden, van grote tegels tot mozaïek, steenstrips en kiezels. Ook als alleen het tegelwerk aan de beurt is.</dd></div>
      <div><dt>Wc's</dt><dd>Een zwevend toilet met inbouwreservoir, nieuwe tegels en een fonteintje. Ook in een kleine ruimte onder de trap.</dd></div>
      <div><dt>Elektra en water</dt><dd>Stopcontacten, spotjes, kranen en afvoeren. Los, of als onderdeel van een grotere verbouwing.</dd></div>
    </dl>
  </section>

  <section class="approach" id="aanpak">
    <div class="wrap">
      <div class="approach-text">
        <h2>Zo ontstaat een badkamer</h2>
        <p>In een badkamer komen bijna alle vakken samen. Nima beheerst ze allemaal. Hij weet bij het leggen van de leidingen dus al waar straks de tegelnaad loopt.</p>
      </div>
      <ol>
        <li><h3>Slopen</h3><p>De oude badkamer gaat eruit, tot op de kale muren en vloer.</p></li>
        <li><h3>Water en elektra</h3><p>Leidingen, afvoeren en stroompunten komen op de plek waar je ze nodig hebt.</p></li>
        <li><h3>Waterdicht maken</h3><p>Muren en vloer worden vlak gemaakt en afgedicht waar water komt.</p></li>
        <li><h3>Tegelen</h3><p>Eerst de verdeling, dan de tegels. Zo kloppen de naden ook in de hoeken en nissen.</p></li>
        <li><h3>Afmonteren</h3><p>Douche, toilet, meubel, spiegel en lampen erin. Daarna kun je douchen.</p></li>
      </ol>
    </div>
  </section>

  <section class="wrap contact" id="contact">
    <div class="contact-text">
      <h2>Vertel wat je wilt laten maken</h2>
      <p>Vul het formulier in, dan komt je aanvraag direct bij Nima in de mail. Liever meteen iemand spreken? Dat kan ook.</p>
      <dl>
        <div><dt>Bellen</dt><dd><a href="tel:+31627385563">06 27 38 55 63</a></dd></div>
        <div><dt>WhatsApp</dt><dd><a href="https://wa.me/31627385563">Stuur een bericht</a></dd></div>
        <div><dt>E-mail</dt><dd><a href="mailto:nima@nima-projects.nl">nima@nima-projects.nl</a></dd></div>
      </dl>
    </div>

    <noscript><p>Het formulier werkt alleen met JavaScript. Bel, app of mail Nima gerust.</p></noscript>
    <form id="aanvraag" novalidate hidden>
      <fieldset data-veld="soort" aria-describedby="fout-soort">
        <legend>Wat voor klus is het?</legend>
        <p class="hulp">Je kunt er meer dan een kiezen</p>
        <div class="soorten">
          <label><input type="checkbox" name="soort" value="Badkamer"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4 8 6M17 19v2M2 12h20M7 19v2M9 5 7.6 3.6A2.1 2.1 0 0 0 4 5v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/></svg><span>Badkamer</span></label>
          <label><input type="checkbox" name="soort" value="Wc"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h5v9H6zM4 12h16a7 7 0 0 1-7 6.5V21H7v-3.5A7 7 0 0 1 4 12z"/></svg><span>Wc</span></label>
          <label><input type="checkbox" name="soort" value="Tegelwerk"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h18v18H3zM3 9h18M3 15h18M9 3v6M15 9v6M9 15v6"/></svg><span>Tegelwerk</span></label>
          <label><input type="checkbox" name="soort" value="Uitbouw"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21V10l5.5-6L14 10v11M14 13h7v8M2 21h20M7 21v-5h3v5"/></svg><span>Uitbouw</span></label>
          <label><input type="checkbox" name="soort" value="Overkapping"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 8.5 22 5M4 8.5V21M20 5.5V21M2 21h20M8 21v-5h8v5M8 16h8"/></svg><span>Overkapping</span></label>
          <label><input type="checkbox" name="soort" value="Elektra en water"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg><span>Elektra en water</span></label>
          <label><input type="checkbox" name="soort" value="Iets anders"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 20 1-4L16.5 4.500l3 3L8 19zM14 7l3 3"/></svg><span>Iets anders</span></label>
        </div>
        <p class="fout" id="fout-soort" role="alert"></p>
      </fieldset>

      <div data-veld="bericht">
        <label for="bericht">Wat heb je in je hoofd?</label>
        <p class="hulp" id="hint">Wat is er nu, en wat wil je anders?</p>
        <textarea id="bericht" name="bericht" rows="5" maxlength="4000" required aria-describedby="hint fout-bericht"></textarea>
        <p class="fout" id="fout-bericht" role="alert"></p>
      </div>

      <div class="bijlagen" role="group" aria-labelledby="bijlagen-titel">
        <h3 id="bijlagen-titel">Laat zien hoe het er nu uitziet</h3>
        <p class="hulp">Foto's van de ruimte, een tekening of een bestaande offerte. Tot 8 foto's of bestanden (PDF of Word). Dit mag je overslaan.</p>
        <ul class="gekozen"></ul>
        <div class="kiezen">
          <button type="button" class="btn quiet maak-foto"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/></svg>Maak een foto</button>
          <button type="button" class="btn quiet kies-bestand"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>Kies foto's of bestanden</button>
        </div>
        <input type="file" class="camera" accept="image/*" capture="environment" hidden>
        <input type="file" class="bestanden" accept="image/*,.pdf,.doc,.docx" multiple hidden>
        <p class="fout" role="alert"></p>
      </div>

      <fieldset>
        <legend>Wanneer wil je beginnen?</legend>
        <div class="starts">
          <label><input type="radio" name="start" value="Zo snel mogelijk"><span>Zo snel mogelijk</span></label>
          <label><input type="radio" name="start" value="Binnen drie maanden"><span>Binnen drie maanden</span></label>
          <label><input type="radio" name="start" value="Later"><span>Later</span></label>
          <label><input type="radio" name="start" value="Weet ik nog niet"><span>Weet ik nog niet</span></label>
        </div>
      </fieldset>

      <div class="velden">
        <div data-veld="naam">
          <label for="naam">Naam</label>
          <input id="naam" name="naam" autocomplete="name" maxlength="80" required aria-describedby="fout-naam">
          <p class="fout" id="fout-naam" role="alert"></p>
        </div>
        <div>
          <label for="plaats">Plaats <span>(mag leeg)</span></label>
          <input id="plaats" name="plaats" autocomplete="address-level2" maxlength="80">
        </div>
        <div data-veld="email">
          <label for="email">E-mail</label>
          <input id="email" name="email" type="email" autocomplete="email" maxlength="200" required aria-describedby="fout-email">
          <p class="fout" id="fout-email" role="alert"></p>
        </div>
        <div>
          <label for="telefoon">Telefoon <span>(mag leeg)</span></label>
          <input id="telefoon" name="telefoon" type="tel" autocomplete="tel" maxlength="30">
        </div>
      </div>

      <fieldset class="puzzel" aria-describedby="uitleg">
        <legend>Leg de leiding naar de douche</legend>
        <div class="wand">
          <svg class="kraan" viewBox="0 0 80 40" aria-hidden="true"><path class="buis" d="M40 12v28"/><path class="greep" d="M20 10h40"/></svg>
          <div class="bord"></div>
          <svg class="douche" viewBox="0 0 80 64" aria-hidden="true"><path class="buis" d="M40 0v12"/><path class="kop" d="M16 26a24 16 0 0 1 48 0z"/><path class="druppels" d="M24 34v8M40 34v8M56 34v8M32 48v8M48 48v8"/></svg>
        </div>
        <div class="uitleg">
          <p id="uitleg">Tik op een tegel om hem te draaien. Komt het water bij de douche, dan weet Nima dat je geen robot bent. <span class="waar verborgen"></span></p>
          <p class="stand" role="status"></p>
          <p class="fout" role="alert"></p>
        </div>
      </fieldset>

      <div class="verstuur">
        <button class="btn" type="submit">Stuur naar Nima</button>
        <p class="hulp">Je gegevens worden alleen gebruikt om je aanvraag te beantwoorden en een offerte te maken.</p>
        <p class="melding fout" role="alert"></p>
      </div>
    </form>

    <div id="bedankt" tabindex="-1" hidden>
      <h3>Je aanvraag is verstuurd</h3>
      <p>Nima antwoordt op <span class="antwoord"></span>. Heb je nog meer foto's van de ruimte? Stuur ze via WhatsApp, dan kan Nima gerichter met je meedenken.</p>
      <a class="btn" href="https://wa.me/31627385563?text=Hoi%20Nima%2C%20hier%20zijn%20de%20foto%27s%20bij%20mijn%20aanvraag.">Stuur foto's via WhatsApp</a>
    </div>
  </section>
</main>

<footer class="wrap">
  <span>Nima Projects</span>
  <span>Nima Heydari, bouwer</span>
</footer>

<dialog id="viewer" aria-label="Foto bekijken">
  <img alt="">
  <div class="bar">
    <p></p>
    <span class="count"></span>
    <button type="button" data-step="-1" aria-label="Vorige foto"><svg viewBox="0 0 24 24"><path d="m15 18-6-6 6-6"/></svg></button>
    <button type="button" data-step="1" aria-label="Volgende foto"><svg viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></svg></button>
    <button type="button" data-close aria-label="Sluiten"><svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg></button>
  </div>
</dialog>
</body>
</html>
