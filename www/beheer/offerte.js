'use strict';
// Menu en schermen voor aanvragen, offertes, facturen, prijzen en bedrijfsgegevens. app.js laadt daarna en gebruikt deze functies.
/* Getallen: invoer met komma of punt, ook met Perzische cijfers. Alles wordt een heel getal in honderdsten. */
const latijn = s => s.replace(/[۰-۹]/g, c => c.charCodeAt(0) - 0x6F0).replace(/[٠-٩]/g, c => c.charCodeAt(0) - 0x660).replace(/٫/g, ',').replace(/٬/g, '.');
function naarHonderdsten(tekst) {
  let s = latijn(tekst).replace(/[€\s]/g, '');
  if (s === '') return null;
  if (s.includes(',')) s = s.lastIndexOf(',') > s.lastIndexOf('.') ? s.replaceAll('.', '').replace(',', '.') : s.replaceAll(',', '');
  else if (/^-?\d{1,3}(\.\d{3})+$/.test(s)) s = s.replaceAll('.', ''); // 1.250 is twaalfhonderdvijftig
  if (!/^-?\d+(\.\d{1,2})?$/.test(s)) return NaN;
  const n = Math.round(Number(s) * 100);
  return Math.abs(n) <= 100_000_000 ? n : NaN;
}
const alsInvoer = n => n === null ? '' : (n / 100).toLocaleString('nl-NL', { useGrouping: false, minimumFractionDigits: n % 100 ? 2 : 0 });
const euro = n => new Intl.NumberFormat('nl-NL', { style: 'currency', currency: 'EUR' }).format(n / 100);
const rond = x => Math.sign(x) * Math.round(Math.abs(x));
const regelBedrag = r => rond(r.aantal * (r.prijs ?? 0) / 100);
function telOp(regels) {
  const per = new Map();
  regels.forEach(r => per.set(r.btw, (per.get(r.btw) ?? 0) + regelBedrag(r)));
  const btw = [...per].sort((a, b) => b[0] - a[0]).map(([tarief, som]) => [tarief, rond(som * tarief / 100)]);
  const sub = [...per.values()].reduce((a, b) => a + b, 0);
  return { sub, btw, totaal: btw.reduce((a, [, b]) => a + b, sub) };
}
const dagTekst = s => new Intl.DateTimeFormat(TALEN[taal].locale, { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(s * 1000));
const soortNaam = s => dienst(s);
const eenheidNaam = e => vasteTekst('eenheid', e);
/** Eigen vertaling uit de prijslijst, anders de standaardvertaling bij deze Nederlandse naam. */
const onderdeelNaam = x => (anderstalig() && x.vertalingen[taal]) || vasteTekst('onderdeel', x.naam);

/* Menu: vast aan de zijkant op een groot scherm, uitklapbaar op de telefoon */
const MENU = [
  [['#/', 'projecten', 'projecten'], ['#/kop', 'foto', 'homepage']],
  [['#/aanvragen', 'inbox', 'aanvragen'], ['#/offertes', 'offerte', 'offertes'], ['#/facturen', 'factuur', 'facturen']],
  [['#/prijzen', 'prijs', 'prijzen'], ['#/bedrijf', 'bedrijf', 'bedrijf'], ['#/taal', 'taal', 'taal']],
];
const GROEPEN = ['website', 'klanten', 'instellingen'];
const HOORT_BIJ = { p: '#/', aanvraag: '#/aanvragen', offerte: '#/offertes', factuur: '#/facturen' };
const zijmenu = document.getElementById('menu');

function menuInhoud() {
  const actief = HOORT_BIJ[huidig.split('/')[1]] ?? huidig;
  return [
    el('img', { className: 'menulogo', src: '../img/logo.webp', width: 480, height: 153, alt: 'Nima Projects' }),
    el('nav', { ariaLabel: t('menu.menu') }, MENU.map((groep, i) => el('div', { className: 'menugroep' }, el('h2', {}, t(`menu.${GROEPEN[i]}`)), groep.map(([href, beeld, naam]) =>
      el('a', { href, ...(href === actief && { 'aria-current': 'page' }), onclick: () => { if (href === location.hash) document.querySelector('dialog.lade')?.close(); } },
        icoon(beeld), el('span', {}, t(`menu.${naam}`)), naam === 'aanvragen' && staat.nieuw > 0 && el('b', {}, getal(staat.nieuw))))))),
    el('div', { className: 'menugroep menuvoet' },
      el('a', { href: '../', target: '_blank', rel: 'noopener' }, icoon('extern'), el('span', {}, t('menu.bekijkSite'))),
      taalKeuze(route),
      el('button', { type: 'button', className: 'knop stil', onclick: async () => {
        if (gewijzigd && !confirm(t('algemeen.verlaten'))) return;
        try { await api('uitloggen'); document.querySelector('dialog')?.close(); toonLogin(); } catch (e) { toonFout(e); }
      } }, t('login.uitloggen'))),
  ];
}
function tekenMenu() { zijmenu.hidden = false; zijmenu.replaceChildren(...menuInhoud()); }
function menuKnop() {
  return el('button', { type: 'button', className: 'knop stil vierkant menuknop', ariaLabel: t('menu.menu'), onclick: () => {
    const d = el('dialog', { className: 'lade', ariaLabel: t('menu.menu'), onclose: () => d.remove(), onclick: e => { if (e.target === d) d.close(); } },
      el('div', {}, el('button', { type: 'button', className: 'knop stil vierkant sluit', ariaLabel: t('algemeen.sluiten'), onclick: () => d.close() }, icoon('sluit')), menuInhoud()));
    document.body.append(d);
    d.showModal();
  } }, icoon('menu'), staat.nieuw > 0 && el('b', { className: 'stip' }));
}
function hoofdkop(titel) {
  tekenMenu();
  return el('header', { className: 'balk' }, el('h1', {}, titel), menuKnop());
}
function terugkop(naar, titel) {
  tekenMenu();
  return el('header', { className: 'balk' }, el('a', { className: 'knop stil vierkant', href: naar, ariaLabel: t('algemeen.terug') }, icoon('terug', 'richting')), el('h1', {}, el('bdi', {}, titel)), menuKnop());
}
const onderbalk = (...knoppen) => el('div', { className: 'onder' }, el('div', {}, knoppen));
const veldje = (label, invoer) => el('label', {}, el('span', {}, label), invoer);

/** Tekstveld voor Nederlandse tekst. Wie in een andere taal schrijft, krijgt er een vertaalknop bij. */
function nlVeld(label, tag, waarde, zet, eig = {}) {
  const plek = el('div', { className: 'veld' });
  const invoer = el(tag, { dir: 'auto', value: waarde, ...eig, oninput: () => { zet(invoer.value); gewijzigd = true; getypt = true; kijk(); } });
  const knop = el('button', { type: 'button', className: 'knop', hidden: true, onclick: () => metKnop(knop, async () => {
    const uit = await vertaal([invoer.value], taal, 'nl', plek);
    if (uit) { invoer.value = uit[0]; zet(uit[0]); gewijzigd = true; getypt = false; kijk(); }
  }) }, icoon('taal'), t('vertaling.vertaal'));
  // Een ander schrift is te herkennen. Bij Latijnse letters kan dat niet, daar verschijnt de knop na het typen.
  let getypt = false;
  const kijk = () => { const { schrift } = TALEN[taal]; knop.hidden = !anderstalig() || !(schrift ? schrift.test(invoer.value) : getypt && invoer.value.trim()); if (knop.hidden) plek.replaceChildren(); };
  kijk();
  return el('div', { className: 'veld' }, veldje(label, invoer), knop, plek);
}
function getalVeld(label, waarde, zet, eig = {}) {
  const invoer = el('input', { inputMode: 'decimal', dir: 'ltr', autocomplete: 'off', value: alsInvoer(waarde), ...eig, oninput: () => {
    const n = naarHonderdsten(invoer.value);
    const fout = Number.isNaN(n) || (n !== null && eig.min0 && n < 0);
    invoer.setAttribute('aria-invalid', fout);
    zet(fout ? null : n); gewijzigd = true;
  } });
  return veldje(label, invoer);
}
function keuze(label, waarden, waarde, zet, naam = x => x) {
  const s = el('select', { onchange: () => { zet(waarden[s.selectedIndex]); gewijzigd = true; } }, waarden.map(w => el('option', {}, naam(w))));
  s.selectedIndex = waarden.indexOf(waarde);
  return veldje(label, s);
}
function venster(titel, ...inhoud) {
  const d = el('dialog', { ariaLabel: titel, onclose: () => d.remove() });
  d.append(el('div', {}, el('h2', {}, titel), inhoud));
  document.body.append(d);
  d.showModal();
  return d;
}

/* Aanvragen, offertes, facturen, prijzen en bedrijf */
const LIJSTEN = {
  '#/aanvragen': ['aanvragen', () => lijstAanvragen()], '#/offertes': ['offertes', () => lijstDocumenten('offerte')], '#/facturen': ['facturen', () => lijstDocumenten('factuur')],
  '#/prijzen': ['prijzen', () => lijstPrijzen()], '#/bedrijf': ['bedrijf', () => formBedrijf()], '#/taal': ['taal', () => formTaal()],
};
const MEERVOUD = { aanvraag: 'aanvragen', offerte: 'offertes', factuur: 'facturen' };
const isZaak = doel => doel in LIJSTEN || /^#\/(aanvraag|offerte|factuur)\/\d+$/.test(doel);

async function toonZaken(doel) {
  project = null;
  const los = doel.match(/^#\/(aanvraag|offerte|factuur)\/(\d+)$/);
  if (!staat.aanbod || !los) {
    if (!staat.aanbod) app.replaceChildren(hoofdkop(t(los ? `${los[1]}.${los[1]}` : `menu.${LIJSTEN[doel][0]}`)), el('p', { className: 'zacht' }, t('algemeen.laden')));
    try {
      const aanbod = await api('aanbod');
      if (!staat || (location.hash || '#/') !== doel) return; // intussen ergens anders heen
      staat.aanbod = aanbod;
      staat.nieuw = aanbod.aanvragen.filter(a => !a.gezien).length;
    } catch (e) { toonFout(e); return; }
  }
  scrollTo(0, 0);
  if (los) {
    const ding = staat.aanbod[MEERVOUD[los[1]]].find(x => x.id === Number(los[2]));
    if (!ding) { location.hash = '#/' + MEERVOUD[los[1]]; return; }
    return los[1] === 'aanvraag' ? toonAanvraag(ding) : toonDocument(structuredClone(ding));
  }
  const [naam, maak] = LIJSTEN[doel];
  const [inhoud, onder] = maak();
  app.replaceChildren(...[hoofdkop(t(`menu.${naam}`)), el('main', {}, inhoud), onder].filter(Boolean));
}

/** Labels die laten zien of er voor deze aanvraag al een offerte is, en of die is verstuurd. */
function offerteLabels(a) {
  const offertes = staat.aanbod.offertes.filter(o => o.aanvraag_id === a.id);
  return el('div', { className: 'labels' }, offertes.length
    ? offertes.map(o => el('span', { className: `label${o.verstuurd ? ' klaar' : ''}` }, t('offerte.offerte'), ' ', el('bdi', {}, o.nummer), komma(), statusTekst(o).toLocaleLowerCase(TALEN[taal].locale)))
    : el('span', { className: 'label open' }, t('aanvraag.nogGeenOfferte')));
}
function lijstAanvragen() {
  const { aanvragen } = staat.aanbod;
  if (!aanvragen.length) return [el('p', { className: 'zacht' }, t('aanvraag.geenAanvragen'))];
  return [el('ul', { className: 'lijst' }, aanvragen.map(a =>
    el('li', {}, el('a', { href: `#/aanvraag/${a.id}` }, el('div', { className: 't' },
      el('strong', {}, el('bdi', {}, a.naam), !a.gezien && el('b', { className: 'merk' }, t('aanvraag.nieuwLabel'))),
      el('div', { className: 'zacht' }, a.soort.map(soortNaam).join(komma()), a.plaats && [komma(), el('bdi', {}, a.plaats)]),
      el('div', { className: 'zacht' }, dagTekst(a.gemaakt)), offerteLabels(a))))))];
}

const teLaat = o => o.soort === 'factuur' && o.definitief && !o.betaald && o.totaal > 0 && new Date(o.betalen_voor * 1000).setHours(24, 0, 0, 0) <= Date.now();
function statusTekst(o) {
  if (o.soort === 'factuur') {
    if (!o.definitief) return t('document.concept');
    if (o.betaald) return t('factuur.betaaldOp', { datum: dagTekst(o.betaald) });
    if (teLaat(o)) return t('factuur.telaat', { datum: dagTekst(o.betalen_voor) });
    return o.verstuurd ? t('document.verstuurdOp', { datum: dagTekst(o.verstuurd) }) : t('factuur.definitief');
  }
  if (!o.verstuurd) return t('document.concept');
  return t('document.verstuurdOp', { datum: dagTekst(o.verstuurd) }) + (o.gewijzigd > o.verstuurd ? komma() + t('document.gewijzigdNa') : '');
}
/** Vraagt de server om een nieuw document en opent het. bron zegt waar de gegevens vandaan komen. */
async function nieuwDocument(soort, knop, bron = {}) {
  knop.disabled = true;
  try {
    const { document: d } = await api(`${soort}_nieuw`, bron);
    staat.aanbod[MEERVOUD[soort]].unshift(d);
    location.hash = `#/${soort}/${d.id}`;
  } catch (e) { knop.disabled = false; toonFout(e); }
}
const documentNaam = o => o.credit_van ? t('factuur.creditfactuur') : o.aanbetaling ? t('factuur.aanbetalingsfactuur') : t(`${o.soort}.${o.soort}`);
function lijstDocumenten(soort) {
  const lijst = staat.aanbod[MEERVOUD[soort]];
  return [lijst.length ? el('ul', { className: 'lijst' }, lijst.map(o => el('li', {}, el('a', { href: `#/${soort}/${o.id}` },
    el('div', { className: 't' }, el('strong', {}, el('bdi', {}, o.klant.naam || t('project.geenTitel'))),
      el('div', { className: 'zacht' }, [o.nummer, (o.credit_van || o.aanbetaling) && documentNaam(o), o.titel].filter(Boolean).flatMap((x, i) => [i ? komma() : '', el('bdi', {}, x)])),
      el('div', { className: `zacht status${teLaat(o) ? ' laat' : ''}` }, statusTekst(o))),
    el('bdi', { className: 'bedrag' }, euro(o.totaal)))))) : el('p', { className: 'zacht' }, soort === 'factuur' ? t('factuur.geenFacturen') : t('offerte.geenOffertes')),
  onderbalk(el('button', { type: 'button', className: 'knop hoofd vol', onclick: e => nieuwDocument(soort, e.currentTarget) }, icoon('plus'), soort === 'factuur' ? t('factuur.legeFactuur') : t('offerte.legeOfferte')))];
}
/** Knoppen naar documenten die bij elkaar horen. */
const verwijzingen = (titel, lijst) => lijst.length > 0 && el('section', {}, el('h2', {}, titel), lijst.map(o =>
  el('a', { className: 'knop', href: `#/${o.soort}/${o.id}` }, (o.credit_van || o.aanbetaling) && el('span', {}, documentNaam(o)), el('bdi', {}, `${o.nummer ?? t('document.concept')} ${euro(o.totaal)}`))));

/* Aanvraag */
function toonAanvraag(a) {
  if (!a.gezien) {
    a.gezien = 1; staat.nieuw = Math.max(0, staat.nieuw - 1);
    api('aanvraag_gezien', { id: a.id }).catch(() => {});
  }
  const nummer = latijn(a.telefoon).replace(/[^\d+]/g, '');
  const app06 = nummer.replace(/^\+|^00/, '').replace(/^0/, '31');
  const plek = el('div', { className: 'veld' });
  const vertaalKnop = el('button', { type: 'button', className: 'knop', onclick: async () => {
    // Zonder sleutel: kopieren, zodat de tekst van de klant niet in een webadres komt
    if (!staat.vertalen) {
      const w = window.open(`https://translate.google.com/?sl=nl&tl=${googleTaal(taal)}&op=translate`, '_blank', 'noopener');
      try { await navigator.clipboard.writeText(a.bericht); meld(t('vertaling.gekopieerd')); } catch { /* dan blijft de tekst gewoon staan */ }
      return w;
    }
    metKnop(vertaalKnop, async () => {
      const uit = await vertaal([a.bericht.slice(0, 3000)], 'nl', taal, plek);
      if (uit) plek.replaceChildren(el('p', { className: 'terug', dir: richting(taal), lang: taal }, uit[0]));
    });
  } }, icoon('taal'), t('vertaling.vertaalBericht'));
  const gegeven = (k, v) => v && el('div', {}, el('dt', {}, k), el('dd', {}, el('bdi', {}, v)));
  const offertes = staat.aanbod.offertes.filter(o => o.aanvraag_id === a.id);
  app.replaceChildren(terugkop('#/aanvragen', a.naam), el('main', {},
    el('section', {}, offerteLabels(a), !a.gemaild && el('p', { className: 'waarschuwing' }, t('aanvraag.nietGemaild')),
      el('dl', { className: 'gegevens' }, gegeven(t('project.dienst'), a.soort.map(soortNaam).join(komma())), gegeven(t('aanvraag.start'), vasteTekst('start', a.start)), gegeven(t('project.plaats'), a.plaats), gegeven(t('klant.telefoon'), a.telefoon), gegeven(t('klant.email'), a.email), gegeven(t('algemeen.datum'), dagTekst(a.gemaakt))),
      el('div', { className: 'rij' }, nummer && [el('a', { className: 'knop', href: `tel:${nummer}` }, t('aanvraag.bellen')), el('a', { className: 'knop', href: `https://wa.me/${app06}`, target: '_blank', rel: 'noopener' }, t('aanvraag.whatsapp'))],
        el('a', { className: 'knop', href: `mailto:${encodeURIComponent(a.email)}` }, t('klant.email')))),
    el('section', {}, el('h2', {}, t('aanvraag.bericht')), el('p', { className: 'terug', dir: 'auto', lang: 'nl' }, a.bericht), anderstalig() && [vertaalKnop, plek]),
    a.bijlagen.length > 0 && el('section', {}, el('h2', {}, t('aanvraag.bijlagen')),
      el('div', { className: 'fotos' }, a.bijlagen.filter(b => b.type === 'foto').map(b => el('a', { href: `bestand.php?id=${b.id}`, target: '_blank', rel: 'noopener' }, el('img', { src: `bestand.php?id=${b.id}`, alt: b.naam, loading: 'lazy' })))),
      a.bijlagen.filter(b => b.type !== 'foto').map(b => el('a', { className: 'knop', href: `bestand.php?id=${b.id}`, target: '_blank', rel: 'noopener' }, icoon('offerte'), el('bdi', { className: 'bestandsnaam' }, b.naam)))),
    verwijzingen(t('menu.offertes'), offertes),
    el('section', {}, el('button', { type: 'button', className: 'knop weg', onclick: async () => {
      if (!confirm(t('aanvraag.zekerAanvraag'))) return;
      try { await api('aanvraag_weg', { id: a.id }); location.hash = '#/aanvragen'; } catch (e) { toonFout(e); }
    } }, icoon('weg'), t('aanvraag.aanvraagWeg')))),
  onderbalk(el('button', { type: 'button', className: `knop vol${offertes.length ? '' : ' hoofd'}`, onclick: e => nieuwDocument('offerte', e.currentTarget, { aanvraag: a.id }) }, offertes.length ? t('aanvraag.nogEenOfferte') : t('aanvraag.offerteMaken')),
    offertes.length > 0 && el('a', { className: 'knop hoofd vol', href: `#/offerte/${offertes[0].id}` }, t('aanvraag.openOfferte'))));
}

/** Venster met de e-mail aan de klant. klaar krijgt het bijgewerkte document. */
function verstuurVenster(o, klaar) {
  const b = staat.aanbod.bedrijf;
  const factuur = o.soort === 'factuur';
  const naam = o.credit_van ? 'creditfactuur' : o.aanbetaling ? 'aanbetalingsfactuur' : o.soort;
  const w = k => t(`${o.soort}.${k}`);
  const leeg = [[b.adres && b.postcode_plaats, t('klant.adres')], [b.kvk, t('bedrijf.kvk')], [b.btw_nr, t('bedrijf.btwNr')]].filter(([v]) => !v && !factuur).map(([, n]) => n);
  const onderwerp = el('input', { dir: 'ltr', lang: 'nl', maxLength: 150, value: `${naam[0].toUpperCase()}${naam.slice(1)} ${o.nummer} van ${b.naam}` });
  const bericht = el('textarea', { dir: 'ltr', lang: 'nl', rows: 11, maxLength: 5000, value:
    `Beste ${o.klant.naam},\n\nIn de bijlage vind je de ${naam}${o.titel ? ` voor ${o.titel}` : ''}.\n\n${factuur ? 'Heb je vragen?' : 'Ga je akkoord of heb je vragen?'} Beantwoord dan deze e-mail${b.telefoon ? ` of bel ${b.telefoon}` : ''}.\n\nMet vriendelijke groet,\n${[...new Set([b.persoon, b.naam])].filter(Boolean).join('\n')}` });
  const knop = el('button', { type: 'button', className: 'knop hoofd', onclick: async () => {
    knop.disabled = true;
    try {
      const { document: d2 } = await api(`${o.soort}_verstuur`, { id: o.id, naar: naar?.value.trim(), onderwerp: onderwerp.value, bericht: bericht.value });
      d.close(); klaar(d2); meld(w('isVerstuurd'));
    } catch (e) { knop.disabled = false; if (e.message === 'inloggen') d.close(); toonFout(e); fout.textContent = foutTekst(e.message); }
  } }, t('document.verstuurNu'));
  const fout = el('p', { className: 'waarschuwing', role: 'alert' });
  const naar = factuur ? el('input', { type: 'email', dir: 'ltr', maxLength: 200, value: o.klant.email }) : null;
  const d = venster(w('naarKlant'),
    naar ? veldje(t('document.naar'), naar) : el('p', {}, `${t('document.naar')}: `, el('bdi', {}, el('strong', {}, o.klant.email))),
    leeg.length > 0 && el('div', { className: 'terug' }, `${t('offerte.bedrijfMist')} ${leeg.join(komma())}. `, el('a', { href: '#/bedrijf' }, t('offerte.aanvullen'))),
    veldje(t('document.onderwerp'), onderwerp), veldje(t('document.mailTekst'), bericht), el('p', { className: 'zacht' }, w('bijlage')), fout, knop,
    el('button', { type: 'button', className: 'knop', onclick: () => d.close() }, t('algemeen.annuleer')));
}

/** Vraagt het percentage en maakt dan de aanbetalingsfactuur bij deze offerte. */
function aanbetalingVenster(o) {
  const per = {};
  o.regels.forEach(r => { per[r.btw] = (per[r.btw] ?? 0) + regelBedrag(r); });
  const bedrag = el('bdi', {});
  const invoer = el('input', { type: 'number', inputMode: 'numeric', dir: 'ltr', min: 1, max: 100, value: staat.aanbod.bedrijf.aanbetaling, oninput: () => reken() });
  const reken = () => { bedrag.textContent = euro(telOp(Object.entries(per).map(([btw, som]) => ({ aantal: 100, prijs: rond(som * invoer.valueAsNumber / 100) || 0, btw: Number(btw) }))).totaal); };
  const fout = el('p', { className: 'waarschuwing', role: 'alert' });
  const knop = el('button', { type: 'button', className: 'knop hoofd', onclick: async () => {
    knop.disabled = true;
    try {
      const { document: f } = await api('factuur_nieuw', { offerte: o.id, aanbetaling: invoer.valueAsNumber || 0 });
      staat.aanbod.facturen.unshift(f);
      d.close();
      location.hash = `#/factuur/${f.id}`;
    } catch (e) { knop.disabled = false; if (e.message === 'inloggen') d.close(); toonFout(e); fout.textContent = foutTekst(e.message); }
  } }, t('factuur.aanbetalingMaken'));
  reken();
  const d = venster(t('factuur.aanbetalingsfactuur'), veldje(t('factuur.procent'), invoer), el('dl', { className: 'gegevens totaal' }, el('div', {}, el('dt', {}, t('factuur.bedragIncl')), el('dd', {}, bedrag))),
    el('p', { className: 'zacht' }, t('factuur.aanbetalingTip')), fout, knop, el('button', { type: 'button', className: 'knop', onclick: () => d.close() }, t('algemeen.annuleer')));
}

/* Offerte of factuur bewerken. Een definitieve factuur is alleen te bekijken. */
function toonDocument(o) {
  const aanbod = staat.aanbod;
  const factuur = o.soort === 'factuur';
  const vast = factuur && !!o.definitief;
  const w = naam => t(`${o.soort}.${naam}`);
  const rij = aanbod[MEERVOUD[o.soort]];
  const offerte = factuur && aanbod.offertes.find(x => x.id === o.offerte_id);
  const aanvraag = aanbod.aanvragen.find(a => a.id === o.aanvraag_id);
  const zet = (doel, k) => e => { doel[k] = e.target.value; gewijzigd = true; };
  const kl = (label, k, eig = {}) => veldje(label, el('input', { value: o.klant[k], dir: 'auto', maxLength: 120, oninput: zet(o.klant, k), ...eig }));
  const status = el('p', { className: 'zacht' });
  const tekenStatus = () => { status.textContent = statusTekst(o); status.classList.toggle('laat', teLaat(o)); };

  const totaal = el('dl', { className: 'gegevens totaal' });
  const tel = () => {
    const s = telOp(o.regels);
    totaal.replaceChildren(...[[t('document.subtotaal'), s.sub], ...s.btw.map(([p, b]) => [`Btw ${p}%`, b]), [t('document.totaal'), s.totaal]].map(([k, v]) => el('div', {}, el('dt', {}, k), el('dd', {}, el('bdi', {}, euro(v))))));
  };
  const lijst = el('div', { className: 'regels' });
  const tekenRegels = () => {
    lijst.replaceChildren(...o.regels.map((r, i) => {
      const bedrag = el('bdi', { className: 'bedrag' });
      const mist = el('p', { className: 'waarschuwing' }, t('document.prijsMist'));
      const reken = () => { bedrag.textContent = euro(regelBedrag(r)); mist.hidden = r.prijs !== null; tel(); };
      const schuif = stap => { [o.regels[i], o.regels[i + stap]] = [o.regels[i + stap], o.regels[i]]; gewijzigd = true; tekenRegels(); };
      const kaart = el('div', { className: 'regel' },
        nlVeld(t('document.oms'), 'textarea', r.omschrijving, v => { r.omschrijving = v; }, { rows: 2, maxLength: 500 }),
        el('div', { className: 'twee' },
          getalVeld(t('document.aantal'), r.aantal, v => { r.aantal = v ?? 0; reken(); }, { min0: true }),
          keuze(t('document.eenheid'), aanbod.eenheden, r.eenheid, v => { r.eenheid = v; }, eenheidNaam),
          getalVeld(t('document.prijs'), r.prijs, v => { r.prijs = v; reken(); }),
          keuze(t('document.btw'), aanbod.btw, r.btw, v => { r.btw = v; reken(); }, v => `${v}%`)),
        mist,
        el('div', { className: 'regelvoet' }, bedrag,
          el('button', { type: 'button', className: 'knop stil vierkant', ariaLabel: `${t('algemeen.omhoog')} ${getal(i + 1)}`, disabled: i === 0, onclick: () => schuif(-1) }, icoon('op')),
          el('button', { type: 'button', className: 'knop stil vierkant', ariaLabel: `${t('algemeen.omlaag')} ${getal(i + 1)}`, disabled: i === o.regels.length - 1, onclick: () => schuif(1) }, icoon('neer')),
          el('button', { type: 'button', className: 'knop weg vierkant', ariaLabel: `${t('document.regelWeg')} ${getal(i + 1)}`, onclick: () => { o.regels.splice(i, 1); gewijzigd = true; tekenRegels(); } }, icoon('weg'))));
      reken();
      return kaart;
    }));
    tel();
  };

  const kiesOnderdelen = () => {
    const gekozen = new Set();
    const eerst = aanvraag?.soort ?? [];
    const soorten = [...new Set([...eerst, 'Algemeen', ...staat.diensten])].filter(s => aanbod.onderdelen.some(x => x.soort === s));
    const voeg = el('button', { type: 'button', className: 'knop hoofd', disabled: true, onclick: () => {
      gekozen.forEach(x => o.regels.push({ omschrijving: x.naam, aantal: 100, eenheid: x.eenheid, prijs: x.prijs, btw: x.btw }));
      gewijzigd = true; tekenRegels(); d.close();
    } }, t('prijs.toevoegen', { n: 0 }));
    const d = venster(t('document.kiesOnderdelen'), soorten.map(s => el('div', { className: 'kieslijst' }, el('h3', {}, soortNaam(s)), aanbod.onderdelen.filter(x => x.soort === s).map(x =>
      el('label', { className: 'schakel' }, el('span', {}, el('bdi', {}, onderdeelNaam(x)), el('small', {}, el('bdi', {}, x.prijs === null ? t('document.prijsMist') : euro(x.prijs)), ` / ${eenheidNaam(x.eenheid)}`)),
        el('input', { type: 'checkbox', onchange: e => { e.target.checked ? gekozen.add(x) : gekozen.delete(x); voeg.disabled = !gekozen.size; voeg.textContent = t('prijs.toevoegen', { n: gekozen.size }); } }))))),
    el('div', { className: 'vensteronder' }, voeg, el('button', { type: 'button', className: 'knop', onclick: () => d.close() }, t('algemeen.annuleer'))));
  };

  const onthoud = d => { rij[rij.findIndex(x => x.id === d.id)] = structuredClone(d); return d; };
  const bewaar = async () => {
    const d = onthoud((await api(`${o.soort}_opslaan`, { id: o.id, document: o })).document);
    Object.assign(o, { gewijzigd: d.gewijzigd, mist: d.mist });
    gewijzigd = false; tekenStatus();
    return d;
  };
  const maakDefinitief = async () => {
    const d = await bewaar();
    if (d.mist) throw new Error(d.mist);
    if (!confirm(t('factuur.zekerDefinitief'))) return null;
    const vastgelegd = onthoud((await api('factuur_definitief', { id: o.id })).document);
    toonDocument(structuredClone(vastgelegd));
    return vastgelegd;
  };
  const metSlot = async werk => {
    const knoppen = app.querySelectorAll('.onder button, .actie');
    knoppen.forEach(k => { k.disabled = true; });
    try { await werk(); } catch (e) { toonFout(e); } finally { knoppen.forEach(k => { k.disabled = false; }); }
  };
  tekenRegels(); tekenStatus();
  const opnieuw = d => toonDocument(structuredClone(onthoud(d)));
  const knop = (tekst, werk, klasse = '') => el('button', { type: 'button', className: `knop vol actie ${klasse}`, onclick: () => metSlot(werk) }, tekst);
  const terug = aanvraag ? `#/aanvraag/${aanvraag.id}` : offerte ? `#/offerte/${offerte.id}` : `#/${MEERVOUD[o.soort]}`;
  const facturen = aanbod.facturen.filter(x => factuur ? x.credit_van === o.id : x.offerte_id === o.id);
  const origineel = o.credit_van && aanbod.facturen.find(x => x.id === o.credit_van);

  app.replaceChildren(terugkop(terug, `${documentNaam(o)} ${o.nummer ?? ''}`.trim()), el('main', {},
    el('section', {}, status, factuur && el('p', { className: 'zacht' }, vast ? t('factuur.vastTip') : t('factuur.conceptTip')),
      vast && (o.betaald || o.totaal > 0) && knop(o.betaald ? t('factuur.tochNiet') : t('factuur.markeerBetaald'), async () => opnieuw((await api('factuur_betaald', { id: o.id, betaald: !o.betaald })).document))),
    origineel && verwijzingen(t('factuur.bijFactuur'), [origineel]),
    el('fieldset', { disabled: vast },
      el('section', {}, el('h2', {}, t('klant.klant')), kl(t('klant.klantNaam'), 'naam'), kl(t('klant.email'), 'email', { type: 'email', dir: 'ltr', maxLength: 200 }), kl(t('klant.telefoon'), 'telefoon', { type: 'tel', dir: 'ltr', maxLength: 30 }), kl(t('klant.adres'), 'adres'), kl(t('klant.postcode'), 'postcode_plaats')),
      el('section', {}, el('h2', {}, t(`${o.soort}.${o.soort}`)), nlVeld(w('titelVoor'), 'input', o.titel, v => { o.titel = v; }, { maxLength: 120, placeholder: t('document.titelTip') }),
        factuur && !o.aanbetaling && nlVeld(t('factuur.uitgevoerd'), 'input', o.uitgevoerd, v => { o.uitgevoerd = v; }, { maxLength: 80, placeholder: t('factuur.uitgevoerdTip') }),
        nlVeld(t('document.inleiding'), 'textarea', o.inleiding, v => { o.inleiding = v; }, { maxLength: 3000, rows: 3 })),
      el('section', {}, el('h2', {}, t('document.onderdelen')), lijst,
        !vast && el('button', { type: 'button', className: 'knop vol', onclick: kiesOnderdelen }, icoon('plus'), t('document.kiesOnderdelen')),
        !vast && el('button', { type: 'button', className: 'knop vol', onclick: () => { o.regels.push({ omschrijving: '', aantal: 100, eenheid: 'stuk', prijs: null, btw: 21 }); gewijzigd = true; tekenRegels(); lijst.lastChild.querySelector('textarea').focus(); } }, icoon('plus'), t('document.legeRegel')),
        totaal),
      el('section', {}, el('div', { className: 'twee' }, !factuur && veldje(t('algemeen.datum'), el('input', { type: 'date', dir: 'ltr', value: o.datum, onchange: zet(o, 'datum') })),
        veldje(factuur ? t('factuur.termijn') : t('offerte.geldig'), el('input', { type: 'number', dir: 'ltr', min: 1, max: 365, value: o.geldig_dagen, oninput: e => { o.geldig_dagen = Math.round(Number(e.target.value)) || 30; gewijzigd = true; } }))),
        nlVeld(t('document.voorwaarden'), 'textarea', o.voorwaarden, v => { o.voorwaarden = v; }, { maxLength: 5000 }))),
    verwijzingen(t('menu.facturen'), facturen),
    el('section', {},
      el('button', { type: 'button', className: 'knop vol actie', onclick: () => {
        const tab = window.open('about:blank', '_blank'); // meteen openen, anders houdt de browser het tegen
        metSlot(async () => {
          try { if (gewijzigd) await bewaar(); } catch (e) { tab?.close(); throw e; }
          const url = new URL(`pdf.php?soort=${o.soort}&id=${o.id}`, location.href).href;
          if (tab) tab.location = url; else location.href = url;
        });
      } }, t('document.pdf')),
      !factuur && knop(t('factuur.aanbetalingMaken'), async () => { if (gewijzigd) await bewaar(); aanbetalingVenster(o); }),
      !factuur && knop(t('factuur.factuurMaken'), async () => { if (gewijzigd) await bewaar(); await nieuwDocument('factuur', {}, { offerte: o.id }); }),
      factuur && !vast && knop(t('factuur.maakDefinitief'), maakDefinitief),
      vast && !o.credit_van && knop(t('factuur.credit'), () => nieuwDocument('factuur', {}, { credit: o.id })),
      !vast && el('button', { type: 'button', className: 'knop weg', onclick: async () => {
        if (!confirm(factuur ? t('factuur.zekerFactuur') : t('offerte.zekerOfferte'))) return;
        try { await api(`${o.soort}_weg`, { id: o.id }); gewijzigd = false; staat.aanbod = null; location.hash = `#/${MEERVOUD[o.soort]}`; } catch (e) { toonFout(e); }
      } }, icoon('weg'), factuur ? t('factuur.factuurWeg') : t('offerte.offerteWeg')))),
  onderbalk(!vast && el('button', { type: 'button', className: 'knop vol', onclick: () => metSlot(async () => { await bewaar(); meld(t('algemeen.opgeslagen')); }) }, t('algemeen.opslaan')),
    el('button', { type: 'button', className: 'knop hoofd vol', onclick: () => metSlot(async () => {
      let d = o;
      if (factuur && !vast) d = await maakDefinitief();
      if (!factuur) {
        d = await bewaar();
        if (d.mist) throw new Error(d.mist);
        if (!/^\S+@\S+\.\S+$/.test(d.klant.email)) throw new Error('geen_email');
      }
      if (d) verstuurVenster(d, opnieuw);
    }) }, t('document.versturen'))));
}

/* Prijzen */
function lijstPrijzen() {
  const { onderdelen, eenheden, btw } = staat.aanbod;
  const soorten = ['Algemeen', ...staat.diensten];
  const bewaar = async x => {
    const { onderdeel } = await api('onderdeel_opslaan', { onderdeel: x });
    const i = onderdelen.findIndex(y => y.id === onderdeel.id);
    if (i < 0) onderdelen.push(onderdeel); else onderdelen[i] = onderdeel;
    meld(t('algemeen.opgeslagen'));
  };
  const vak = el('div');
  const bewerk = bron => {
    const x = { soort: 'Algemeen', naam: '', eenheid: 'stuk', prijs: null, btw: 21, ...bron, vertalingen: { ...bron?.vertalingen } };
    const d = venster(bron ? t('prijs.bewerk') : t('prijs.nieuwOnderdeel'),
      anderstalig() && veldje(t('prijs.naamEigen'), el('input', { dir: richting(taal), lang: taal, maxLength: 200, value: x.vertalingen[taal] ?? '', placeholder: bron && onderdeelNaam(bron) !== bron.naam ? onderdeelNaam(bron) : '', oninput: e => { x.vertalingen[taal] = e.target.value; } })),
      nlVeld(t('prijs.naamNl'), 'input', x.naam, v => { x.naam = v; }, { maxLength: 200 }),
      el('div', { className: 'twee' }, keuze(t('project.dienst'), soorten, x.soort, v => { x.soort = v; }, soortNaam), keuze(t('document.eenheid'), eenheden, x.eenheid, v => { x.eenheid = v; }, eenheidNaam),
        getalVeld(t('document.prijs'), x.prijs, v => { x.prijs = v; }, { min0: true }), keuze(t('document.btw'), btw, x.btw, v => { x.btw = v; }, v => `${v}%`)),
      el('button', { type: 'button', className: 'knop hoofd', onclick: async () => {
        if (d.querySelector('[aria-invalid=true]')) return meld(t('algemeen.ongeldig'));
        try { await bewaar(x); d.close(); teken(); } catch (e) { toonFout(e); }
      } }, t('algemeen.opslaan')),
      bron && el('button', { type: 'button', className: 'knop weg', onclick: async () => {
        if (!confirm(t('prijs.zekerOnderdeel'))) return;
        try { await api('onderdeel_weg', { id: x.id }); onderdelen.splice(onderdelen.findIndex(y => y.id === x.id), 1); d.close(); teken(); } catch (e) { toonFout(e); }
      } }, icoon('weg'), t('prijs.onderdeelWeg')),
      el('button', { type: 'button', className: 'knop', onclick: () => d.close() }, t('algemeen.annuleer')));
    d.addEventListener('close', () => { gewijzigd = false; }); // dit venster heeft een eigen opslagknop
  };
  const teken = () => vak.replaceChildren(...soorten.map(s => {
    const rijen = onderdelen.filter(x => x.soort === s);
    return rijen.length ? el('section', { className: 'prijzen' }, el('h2', {}, soortNaam(s)), rijen.map(x => {
      const naam = onderdeelNaam(x);
      const invoer = el('input', { inputMode: 'decimal', dir: 'ltr', autocomplete: 'off', ariaLabel: `${t('document.prijs')}: ${naam}`, placeholder: '€', value: alsInvoer(x.prijs), onchange: async () => {
        const n = naarHonderdsten(invoer.value);
        const fout = Number.isNaN(n) || n < 0;
        invoer.setAttribute('aria-invalid', fout);
        if (fout) return meld(t('algemeen.ongeldig'));
        try { await bewaar({ ...onderdelen.find(y => y.id === x.id), prijs: n }); } catch (e) { invoer.setAttribute('aria-invalid', 'true'); toonFout(e); }
      } });
      return el('div', { className: 'prijsrij' }, el('button', { type: 'button', onclick: () => bewerk(onderdelen.find(y => y.id === x.id)) }, el('bdi', {}, naam), el('small', {}, eenheidNaam(x.eenheid))), invoer);
    })) : '';
  }));
  teken();
  return [[el('p', { className: 'zacht kop-tip' }, t('prijs.prijzenTip')), vak], onderbalk(el('button', { type: 'button', className: 'knop hoofd vol', onclick: () => bewerk(null) }, icoon('plus'), t('prijs.nieuwOnderdeel')))];
}

/* Bedrijfsgegevens */
function formBedrijf() {
  const b = { ...staat.aanbod.bedrijf };
  let volgende = staat.aanbod.volgende_factuur;
  const getalveld = (label, waarde, zet, eig = {}) => veldje(label, el('input', { type: 'number', dir: 'ltr', min: 1, max: 365, value: waarde, oninput: e => { zet(Math.round(Number(e.target.value))); gewijzigd = true; }, ...eig }));
  const v = (label, k, eig = {}) => veldje(label, el('input', { dir: 'ltr', maxLength: 120, value: b[k], oninput: e => { b[k] = e.target.value; gewijzigd = true; }, ...eig }));
  const knop = el('button', { type: 'button', className: 'knop hoofd vol', onclick: async () => {
    knop.disabled = true;
    try { Object.assign(staat.aanbod, await api('bedrijf_opslaan', { bedrijf: b, volgende_factuur: volgende })); gewijzigd = false; meld(t('algemeen.opgeslagen')); } catch (e) { toonFout(e); }
    knop.disabled = false;
  } }, t('algemeen.opslaan'));
  return [[el('section', { className: 'eerste' }, el('p', { className: 'zacht' }, t('bedrijf.bedrijfTip')), v(t('bedrijf.bedrijfsnaam'), 'naam'), v(t('bedrijf.jouwNaam'), 'persoon'), v(t('klant.adres'), 'adres'), v(t('klant.postcode'), 'postcode_plaats'),
    v(t('klant.telefoon'), 'telefoon', { type: 'tel' }), v(t('klant.email'), 'email', { type: 'email' }), v(t('bedrijf.kvk'), 'kvk'), v(t('bedrijf.btwNr'), 'btw_nr'), v('IBAN', 'iban')), el('section', {}, el('h2', {}, t('menu.offertes')), getalveld(t('offerte.geldig'), b.geldig_dagen, n => { b.geldig_dagen = n || 30; }),
    nlVeld(t('bedrijf.standaardVoorwaarden'), 'textarea', b.voorwaarden, x => { b.voorwaarden = x; }, { maxLength: 5000 })),
  el('section', {}, el('h2', {}, t('menu.facturen')), getalveld(t('factuur.termijn'), b.betaal_dagen, n => { b.betaal_dagen = n || 14; }),
    getalveld(t('factuur.standaardProcent'), b.aanbetaling, n => { b.aanbetaling = n || 40; }, { max: 100 }),
    getalveld(t('factuur.volgendeFactuur'), volgende, n => { volgende = n; }, { max: 99999 }), el('p', { className: 'zacht' }, t('factuur.volgendeTip')))], onderbalk(knop)];
}

/* Taal */
function formTaal() {
  let aan = talen.aan;
  const schakel = el('input', { type: 'checkbox', checked: aan, onchange: () => { aan = schakel.checked; keuzeVak.hidden = !aan; gewijzigd = true; } });
  const kies = el('select', { onchange: () => { gewijzigd = true; } }, taalOpties());
  kies.value = talen.standaard;
  const keuzeVak = el('div', { className: 'taalvak', hidden: !aan }, veldje(t('instelling.appTaal'), kies), el('p', { className: 'zacht' }, t('instelling.appTaalTip')));
  const knop = el('button', { type: 'button', className: 'knop hoofd vol', onclick: async () => {
    knop.disabled = true;
    try {
      Object.assign(talen, (await api('taal_opslaan', { aan, standaard: kies.value })).talen);
      gewijzigd = false;
      await zetTaal(talen.standaard);
      route(); meld(t('algemeen.opgeslagen'));
    } catch (e) { knop.disabled = false; toonFout(e); }
  } }, t('algemeen.opslaan'));
  return [el('section', { className: 'eerste' }, el('label', { className: 'schakel' }, el('span', {}, t('instelling.taalAan')), schakel),
    el('p', { className: 'zacht' }, t('instelling.taalTip')), keuzeVak), onderbalk(knop)];
}
