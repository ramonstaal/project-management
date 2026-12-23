'use strict';
const ICOON = {
  plus: '<path d="M5 12h14M12 5v14"/>', terug: '<path d="m12 19-7-7 7-7M19 12H5"/>', op: '<path d="m18 15-6-6-6 6"/>', neer: '<path d="m6 9 6 6 6-6"/>',
  foto: '<path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7M16 5h6M19 2v6M21 15l-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/><circle cx="9" cy="9" r="2"/>',
  weg: '<path d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>', sluit: '<path d="M18 6 6 18M6 6l12 12"/>', extern: '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
  projecten: '<path d="M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z"/>', inbox: '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.500-6.900A2 2 0 0 0 16.800 4H7.200a2 2 0 0 0-1.700 1.100z"/>',
  offerte: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5"/>', factuur: '<path d="M4 2v20l2.700-2 2.600 2 2.700-2 2.700 2 2.600-2 2.700 2V2zM8 8h8M8 12h8"/>',
  prijs: '<path d="M12.600 2.600A2 2 0 0 0 11.200 2H4a2 2 0 0 0-2 2v7.200a2 2 0 0 0 .6 1.400l8.700 8.700a2.400 2.400 0 0 0 3.400 0l6.600-6.600a2.400 2.400 0 0 0 0-3.400z"/><circle cx="7.500" cy="7.500" r=".5"/>', bedrijf: '<path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4M9 9v.01M9 12v.01M9 15v.01M9 18v.01"/>',
  taal: '<path d="m5 8 6 6M4 14l6-6 2-3M2 5h12M7 2h1M22 22l-5-10-5 10M14 18h6"/>',
};
const app = document.getElementById('app');
const melding = document.getElementById('melding');
let staat = null;      // { projecten, kop, diensten, vertalen }
let project = null;    // werkkopie van het geopende project
let gewijzigd = false;
let uploads = 0;
let zoek = '', soort = '';

const dienst = d => vasteTekst('dienst', d);
/** De titel in de taal van de gebruiker als die er is, anders de Nederlandse. */
const projectTitel = p => (anderstalig() && p.bron.taal === taal && p.bron.titel) || p.titel || p.bron.titel;

/** Bouwt een element. Tekst gaat altijd via textContent, dus nooit als HTML. */
function el(tag, eig = {}, ...kinderen) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(eig)) {
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (k in e && k !== 'list') e[k] = v;
    else e.setAttribute(k, v);
  }
  e.append(...kinderen.flat(Infinity).filter(k => k !== null && k !== undefined && k !== false));
  return e;
}
function icoon(naam, klasse = '') {
  const s = document.createElement('span');
  s.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true" class="${klasse}">${ICOON[naam]}</svg>`;
  return s.firstChild;
}

let meldTimer;
function meld(tekst) {
  melding.textContent = tekst;
  melding.classList.add('aan');
  clearTimeout(meldTimer);
  meldTimer = setTimeout(() => melding.classList.remove('aan'), 4000);
}

async function api(actie, data = {}) {
  let r, uit;
  try {
    r = await fetch('api.php?actie=' + actie, {
      method: 'POST',
      headers: { 'X-Beheer': '1', ...(data instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
      body: data instanceof FormData ? data : JSON.stringify(data),
    });
  } catch { throw new Error('netwerk'); }
  try { uit = await r.json(); } catch { throw new Error('anders'); }
  if (uit.fout) throw new Error(uit.fout);
  return uit;
}
function toonFout(e) {
  meld(foutTekst(e.message));
  if (e.message === 'inloggen') toonLogin();
}

/* Inloggen */
function toonLogin() {
  staat = project = null; gewijzigd = false; zijmenu.hidden = true;
  const veld = el('input', { type: 'password', autocomplete: 'current-password', required: true, dir: 'ltr' });
  const knop = el('button', { className: 'knop hoofd' }, t('login.inloggen'));
  app.replaceChildren(el('main', { className: 'login' },
    el('img', { src: '../img/logo.webp', width: 480, height: 153, alt: 'Nima Projects' }),
    el('form', { onsubmit: async e => {
      e.preventDefault(); knop.disabled = true;
      try { staat = await api('inloggen', { wachtwoord: veld.value }); route(); }
      catch (f) { meld(foutTekst(f.message)); knop.disabled = false; veld.select(); }
    } }, el('label', {}, el('span', {}, t('login.wachtwoord')), veld), knop, taalKeuze(toonLogin))));
}

/* Lijst */
const maandTekst = m => /^\d{4}-\d{2}$/.test(m) ? new Intl.DateTimeFormat(TALEN[taal].locale, { month: 'short', year: 'numeric' }).format(new Date(m + '-15')) : m;
function periode({ van, tot }) { return [...new Set([van, tot].filter(Boolean).map(maandTekst))].join(' – '); }

function toonLijst() {
  project = null;
  const ul = el('ul', { className: 'lijst' });
  const vul = () => {
    const q = zoek.trim().toLowerCase();
    const gefilterd = q || soort;
    const lijst = staat.projecten.filter(p => (!soort || p.dienst === soort) &&
      (!q || [p.titel, p.beschrijving, p.plaats, p.bron.titel, p.bron.beschrijving, dienst(p.dienst)].join(' ').toLowerCase().includes(q)));
    ul.replaceChildren(...lijst.map(p => {
      const i = staat.projecten.indexOf(p);
      const mist = [!(p.titel && p.beschrijving) && t('project.mistNl'), !p.fotos.length && t('project.mistFoto')].filter(Boolean);
      const titel = projectTitel(p) || t('project.geenTitel');
      return el('li', {},
        el('a', { href: '#/p/' + encodeURIComponent(p.id) },
          p.fotos[0] ? el('img', { src: p.fotos[0].klein, alt: '', loading: 'lazy' }) : el('div', { className: 'leeg' }),
          el('div', { className: 't' },
            el('strong', {}, el('bdi', {}, titel)),
            el('div', { className: 'zacht' }, [p.dienst && dienst(p.dienst), p.plaats, periode(p.periode), t('foto.nFotos', { n: p.fotos.length })].filter(Boolean).flatMap((x, n) => [n ? komma() : '', el('bdi', {}, x)])),
            el('div', { className: 'zacht status' }, [p.zichtbaar && p.fotos.length ? t('project.online') : t('project.verborgen'), ...mist].join(komma())))),
        !gefilterd && el('div', { className: 'schuif' },
          el('button', { type: 'button', className: 'knop', ariaLabel: `${t('algemeen.omhoog')}: ${titel}`, disabled: i === 0, onclick: () => schuif(i, -1) }, icoon('op')),
          el('button', { type: 'button', className: 'knop', ariaLabel: `${t('algemeen.omlaag')}: ${titel}`, disabled: i === staat.projecten.length - 1, onclick: () => schuif(i, 1) }, icoon('neer'))));
    }));
    if (!lijst.length) ul.append(el('li', {}, el('p', { style: 'padding-block: 24px' }, staat.projecten.length ? t('project.niets') : t('project.leeg'))));
  };
  const schuif = async (i, stap) => {
    const oud = [...staat.projecten], l = staat.projecten;
    [l[i], l[i + stap]] = [l[i + stap], l[i]];
    vul();
    try { await api('volgorde', { ids: l.map(p => p.id) }); } catch (e) { if (staat) { staat.projecten = oud; vul(); } toonFout(e); }
  };
  const kies = el('select', { ariaLabel: t('project.dienst'), onchange: e => { soort = e.target.value; vul(); } },
    el('option', { value: '' }, t('project.alles')), staat.diensten.map(d => el('option', { value: d }, dienst(d))));
  kies.value = soort;
  vul();
  app.replaceChildren(
    hoofdkop(t('menu.projecten')),
    el('main', {},
      el('div', { className: 'filter' }, el('input', { type: 'search', placeholder: t('algemeen.zoek'), ariaLabel: t('algemeen.zoek'), value: zoek, oninput: e => { zoek = e.target.value; vul(); } }), kies),
      ul),
    el('div', { className: 'onder' }, el('div', {}, el('button', { type: 'button', className: 'knop hoofd vol', onclick: async e => {
      e.currentTarget.disabled = true;
      try {
        const { project: p } = await api('nieuw');
        staat.projecten.unshift(p); zoek = soort = '';
        location.hash = '#/p/' + encodeURIComponent(p.id);
      } catch (f) { toonFout(f); if (staat) toonLijst(); }
    } }, icoon('plus'), t('project.nieuw')))));
}

/* Foto's bovenaan de homepage: aantikken kiest, het nummer is de plek in de reeks */
function toonKop() {
  const groepen = [
    { naam: t('kop.standaard'), fotos: [{ sleutel: 'standaard', klein: '../img/steen-wastafels.webp', omschrijving: t('kop.standaard') }] },
    ...staat.projecten.filter(p => p.fotos.length).map(p => ({
      naam: projectTitel(p) || t('project.geenTitel'), verborgen: !p.zichtbaar,
      fotos: p.fotos.map(f => ({ ...f, sleutel: `${p.id}/${f.bestand}` })),
    })),
  ];
  const bestaat = new Set(groepen.flatMap(g => g.fotos.map(f => f.sleutel)));
  let keuze = staat.kop.filter(k => bestaat.has(k));
  const tegels = new Map();
  const teken = () => tegels.forEach(({ knop, naam }, sleutel) => {
    const plek = keuze.indexOf(sleutel);
    knop.ariaPressed = String(plek >= 0);
    knop.ariaLabel = plek >= 0 ? `${naam}, ${getal(plek + 1)}` : naam;
    knop.querySelector('b')?.remove();
    if (plek >= 0) knop.append(el('b', {}, getal(plek + 1)));
  });
  const kies = sleutel => {
    if (keuze.includes(sleutel)) keuze = keuze.filter(k => k !== sleutel);
    else if (keuze.length >= 10) return meld(t('kop.maxKop'));
    else keuze.push(sleutel);
    gewijzigd = true; teken();
  };
  const secties = groepen.map(g => el('section', {}, el('h2', {}, el('bdi', {}, g.naam)), g.verborgen && el('p', { className: 'zacht' }, t('project.verborgen')),
    el('div', { className: 'fotos kies' }, g.fotos.map((f, i) => {
      const knop = el('button', { type: 'button', onclick: () => kies(f.sleutel) }, el('img', { src: f.klein, alt: '', loading: 'lazy' }));
      tegels.set(f.sleutel, { knop, naam: f.omschrijving || `${g.naam}, ${t('foto.fotos')} ${getal(i + 1)}` });
      return knop;
    }))));
  teken();
  const bewaar = el('button', { type: 'button', className: 'knop hoofd vol', onclick: async () => {
    bewaar.disabled = true;
    try {
      staat.kop = (await api('kop', { fotos: keuze })).kop;
      gewijzigd = false; meld(t('algemeen.opgeslagen')); bewaar.disabled = false;
    } catch (e) { bewaar.disabled = false; toonFout(e); }
  } }, t('algemeen.opslaan'));
  app.replaceChildren(
    hoofdkop(t('kop.kop')),
    el('main', {}, el('p', { className: 'zacht kop-tip' }, `${t('kop.kopTip')} ${t('kop.kopLeeg')}`), secties),
    el('div', { className: 'onder' }, el('div', {}, bewaar)));
  scrollTo(0, 0);
}

/* Vertalen */
const googleTaal = code => TALEN[code]?.google ?? code;
const googleLink = (tekst, van, naar) => `https://translate.google.com/?sl=${googleTaal(van)}&tl=${googleTaal(naar)}&op=translate&text=${encodeURIComponent(tekst)}`;
/** Geeft de vertalingen terug, of toont een link naar Google Translate als het niet via de app kan. */
async function vertaal(teksten, van, naar, plek) {
  plek.replaceChildren();
  const gevuld = teksten.map((x, i) => [x.trim(), i]).filter(([x]) => x);
  if (!gevuld.length) { meld(t('vertaling.leegTekst')); return null; }
  const link = () => plek.replaceChildren(el('p', { className: 'zacht' }, t('vertaling.google')),
    el('a', { className: 'knop', target: '_blank', rel: 'noopener', href: googleLink(gevuld.map(([x]) => x).join('\n\n'), van, naar) }, t('vertaling.openen')));
  if (!staat.vertalen) { link(); return null; }
  try {
    const r = await api('vertaal', { teksten: gevuld.map(([x]) => x), van: googleTaal(van), naar: googleTaal(naar) });
    const uit = teksten.map(() => '');
    gevuld.forEach(([, i], n) => { uit[i] = r.teksten[n]; });
    return uit;
  } catch (e) { toonFout(e); if (staat) link(); return null; }
}
async function metKnop(knop, werk) {
  const oud = [...knop.childNodes];
  knop.disabled = true; knop.replaceChildren(t('vertaling.vertalen'));
  try { await werk(); } finally { knop.disabled = false; knop.replaceChildren(...oud); }
}

/* Project */
function toonProject() {
  const p = project;
  // Uploaden en verwijderen gebeurt direct, dus dat hoort ook meteen in de lijst
  const inLijst = () => staat.projecten.find(x => x.id === p.id);
  const wijzig = f => e => { f(e.target.value); gewijzigd = true; };
  const veld = (label, invoer) => el('label', {}, el('span', {}, label), invoer);
  // Schrijven in een eigen taal kan alleen als andere talen aan staan. Zonder tekst begint een project in de taal van de gebruiker.
  const eerderVertaald = !!(p.bron.titel || p.bron.beschrijving);
  const metBron = talen.aan && (taal !== 'nl' || eerderVertaald);
  if (anderstalig() && !eerderVertaald) p.bron.taal = taal;

  // Foto's
  const raster = el('div', { className: 'fotos' });
  const voortgang = el('div', { hidden: true });
  const tekenFotos = () => raster.replaceChildren(...p.fotos.map((f, i) =>
    el('button', { type: 'button', ariaLabel: `${t('foto.fotos')} ${getal(i + 1)}`, onclick: () => fotoMenu(f) },
      el('img', { src: f.klein, alt: f.omschrijving, loading: 'lazy' }), i === 0 && el('b', {}, t('foto.eerste')))));
  const kiezer = el('input', { type: 'file', accept: 'image/*', multiple: true, hidden: true, onchange: async () => {
    const files = [...kiezer.files]; kiezer.value = '';
    if (!files.length) return;
    uploads++; knoppen(true);
    const balk = el('progress', { max: files.length, value: 0 }), regel = el('p', { className: 'zacht' });
    voortgang.replaceChildren(regel, balk); voortgang.hidden = false;
    const mislukt = [];
    for (const [i, file] of files.entries()) {
      regel.textContent = t('foto.bezig', { n: i + 1, totaal: files.length });
      try {
        const fd = new FormData();
        fd.append('id', p.id); fd.append('foto', await verklein(file), 'foto.jpg');
        const { foto } = await api('foto', fd);
        p.fotos.push(foto); inLijst().fotos.push({ ...foto });
        tekenFotos();
      } catch (e) {
        mislukt.push(file.name);
        if (e.message === 'inloggen') { uploads--; toonFout(e); return; }
      }
      balk.value = i + 1;
    }
    uploads--; knoppen(false);
    if (mislukt.length) voortgang.replaceChildren(el('p', {}, `${t('fout.foto')}: `, el('bdi', {}, mislukt.join(', '))));
    else voortgang.hidden = true;
  } });
  const fotoKnop = el('button', { type: 'button', className: 'knop vol', onclick: () => kiezer.click() }, icoon('foto'), t('foto.fotosErbij'));

  function fotoMenu(f) {
    const d = el('dialog', { ariaLabel: t('foto.fotos'), onclose: () => d.remove() });
    const i = p.fotos.indexOf(f);
    const naar = plek => { p.fotos.splice(p.fotos.indexOf(f), 1); p.fotos.splice(plek, 0, f); gewijzigd = true; tekenFotos(); d.close(); };
    const bron = el('input', { dir: richting(p.bron.taal), lang: p.bron.taal });
    const nl = el('input', { dir: 'ltr', lang: 'nl', maxLength: 300, value: f.omschrijving, oninput: wijzig(v => { f.omschrijving = v; }) });
    const plek = el('div', { className: 'veld' });
    const knop = el('button', { type: 'button', className: 'knop', onclick: () => metKnop(knop, async () => {
      const uit = await vertaal([bron.value], p.bron.taal, 'nl', plek);
      if (uit) { nl.value = f.omschrijving = uit[0]; gewijzigd = true; }
    }) }, icoon('taal'), t('vertaling.vertaal'));
    d.append(el('div', {},
      el('img', { src: f.klein, alt: f.omschrijving }),
      el('div', { className: 'twee' },
        el('button', { type: 'button', className: 'knop', disabled: i === 0, onclick: () => naar(i - 1) }, t('foto.eerder')),
        el('button', { type: 'button', className: 'knop', disabled: i === p.fotos.length - 1, onclick: () => naar(i + 1) }, t('foto.later'))),
      i > 0 && el('button', { type: 'button', className: 'knop', onclick: () => naar(0) }, t('foto.maakEerste')),
      metBron && [veld(t('foto.omschrijvingBron'), bron), knop, plek], veld(metBron ? t('foto.omschrijving') : t('foto.omschrijvingBron'), nl),
      el('button', { type: 'button', className: 'knop weg', onclick: async () => {
        if (!confirm(t('foto.zekerFoto'))) return;
        try { await api('foto_weg', { id: p.id, bestand: f.bestand }); p.fotos.splice(p.fotos.indexOf(f), 1); inLijst().fotos = inLijst().fotos.filter(x => x.bestand !== f.bestand); tekenFotos(); d.close(); }
        catch (e) { d.close(); toonFout(e); }
      } }, icoon('weg'), t('foto.fotoWeg')),
      el('button', { type: 'button', className: 'knop', onclick: () => d.close() }, t('algemeen.sluiten'))));
    document.body.append(d);
    d.showModal();
  }

  // Tekst
  const bronTitel = el('input', { maxLength: 120, value: p.bron.titel, oninput: wijzig(v => { p.bron.titel = v; }) });
  const bronTekst = el('textarea', { maxLength: 3000, value: p.bron.beschrijving, oninput: wijzig(v => { p.bron.beschrijving = v; }) });
  const richt = () => [bronTitel, bronTekst].forEach(x => { x.dir = richting(p.bron.taal); x.lang = p.bron.taal; });
  const bronTaal = el('select', { onchange: wijzig(v => { p.bron.taal = v; richt(); }) },
    Object.entries(BRONTALEN).map(([code, { naam }]) => el('option', { value: code, lang: code }, naam)));
  bronTaal.value = p.bron.taal; richt();
  const nlTitel = el('input', { dir: 'ltr', lang: 'nl', maxLength: 120, value: p.titel, oninput: wijzig(v => { p.titel = v; }) });
  const nlTekst = el('textarea', { dir: 'ltr', lang: 'nl', maxLength: 3000, value: p.beschrijving, oninput: wijzig(v => { p.beschrijving = v; }) });
  const plekHeen = el('div', { className: 'veld' }), plekTerug = el('div', { className: 'veld' });
  const heen = el('button', { type: 'button', className: 'knop vol', onclick: () => {
    if ((p.titel || p.beschrijving) && staat.vertalen && (p.bron.titel || p.bron.beschrijving) && !confirm(t('vertaling.overschrijf'))) return;
    metKnop(heen, async () => {
      const uit = await vertaal([p.bron.titel, p.bron.beschrijving], p.bron.taal, 'nl', plekHeen);
      if (!uit) return;
      if (uit[0]) nlTitel.value = p.titel = uit[0];
      if (uit[1]) nlTekst.value = p.beschrijving = uit[1];
      gewijzigd = true;
    });
  } }, icoon('taal'), t('vertaling.vertaal'));
  const terug = el('button', { type: 'button', className: 'knop vol', onclick: () => metKnop(terug, async () => {
    const uit = await vertaal([p.titel, p.beschrijving], 'nl', p.bron.taal, plekTerug);
    if (uit) plekTerug.replaceChildren(el('p', { className: 'terug', dir: richting(p.bron.taal), lang: p.bron.taal }, uit.filter(Boolean).join('\n\n')));
  }) }, t('vertaling.controleer'));

  // Gegevens
  const soortKeuze = el('select', { onchange: wijzig(v => { p.dienst = v; }) }, el('option', { value: '' }, t('algemeen.kies')),
    [...new Set([...staat.diensten, p.dienst])].filter(Boolean).map(d => el('option', { value: d }, dienst(d))));
  soortKeuze.value = p.dienst;
  const maand = k => el('input', { type: 'month', dir: 'ltr', value: p.periode[k], oninput: wijzig(v => { p.periode[k] = v; }) });

  const bewaar = el('button', { type: 'button', className: 'knop hoofd vol', onclick: async () => {
    knoppen(true);
    try {
      const { project: nieuw, kop } = await api('opslaan', { id: p.id, project: p });
      staat.kop = kop;
      const i = staat.projecten.findIndex(x => x.id === p.id);
      staat.projecten[i] = nieuw;
      gewijzigd = false;
      meld(t('algemeen.opgeslagen'));
      location.hash = '#/';
    } catch (e) { knoppen(false); toonFout(e); }
  } }, t('algemeen.opslaan'));
  const verwijder = el('button', { type: 'button', className: 'knop weg', onclick: async () => {
    if (!confirm(t('project.zekerProject'))) return;
    knoppen(true);
    try {
      await api('project_weg', { id: p.id });
      staat.projecten = staat.projecten.filter(x => x.id !== p.id);
      gewijzigd = false; location.hash = '#/';
    } catch (e) { knoppen(false); toonFout(e); }
  } }, icoon('weg'), t('project.projectWeg'));
  const knoppen = uit => { bewaar.disabled = verwijder.disabled = fotoKnop.disabled = uit; };

  tekenFotos();
  app.replaceChildren(
    terugkop('#/', projectTitel(p) || t('project.nieuw')),
    el('main', {},
      el('section', {}, el('h2', {}, t('foto.fotos')), raster, voortgang, fotoKnop, kiezer, el('p', { className: 'zacht' }, t('foto.fotoTip'))),
      metBron && el('section', {}, el('h2', {}, t('project.tekst')), veld(t('vertaling.taal'), bronTaal), veld(t('project.titel'), bronTitel), veld(t('project.beschrijving'), bronTekst), heen, plekHeen),
      el('section', {}, el('h2', {}, metBron ? 'Nederlands' : t('project.tekst')), el('p', { className: 'zacht' }, t('project.nlTip')),
        veld(metBron ? t('project.titelNl') : t('project.titel'), nlTitel), veld(metBron ? t('project.beschrijvingNl') : t('project.beschrijving'), nlTekst), metBron && [terug, plekTerug]),
      el('section', {}, el('h2', {}, t('project.gegevens')), veld(t('project.dienst'), soortKeuze),
        veld(t('project.plaats'), el('input', { dir: 'auto', maxLength: 80, value: p.plaats, oninput: wijzig(v => { p.plaats = v; }) })),
        el('div', { className: 'twee' }, veld(t('project.van'), maand('van')), veld(t('project.tot'), maand('tot'))),
        el('label', { className: 'schakel' }, el('span', {}, t('project.zichtbaar')), el('input', { type: 'checkbox', checked: p.zichtbaar, onchange: e => { p.zichtbaar = e.target.checked; gewijzigd = true; } })),
        verwijder)),
    el('div', { className: 'onder' }, el('div', {}, bewaar)));
  scrollTo(0, 0);
}

/** Verkleint op de telefoon: snel uploaden, onder de limiet van 2 MB en zonder locatiegegevens. */
async function verklein(file) {
  let beeld;
  try { beeld = await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch { throw new Error('foto'); }
  const schaal = Math.min(1, 2000 / Math.max(beeld.width, beeld.height));
  const doek = el('canvas', { width: Math.round(beeld.width * schaal), height: Math.round(beeld.height * schaal) });
  doek.getContext('2d').drawImage(beeld, 0, 0, doek.width, doek.height);
  beeld.close();
  for (const kwaliteit of [.88, .75, .6, .4]) {
    const blob = await new Promise(ok => doek.toBlob(ok, 'image/jpeg', kwaliteit));
    if (blob && blob.size < 1_900_000) return blob;
  }
  throw new Error('foto');
}

/* Navigatie, ook met de terugknop van Android */
let huidig = '#/';
function route() {
  if (!staat) return;
  const doel = location.hash || '#/';
  if (doel !== huidig && (uploads || (gewijzigd && !confirm(t('algemeen.verlaten'))))) { history.pushState(null, '', huidig); return; }
  document.querySelector('dialog')?.close();
  gewijzigd = false; huidig = doel;
  const m = doel.match(/^#\/p\/(.+)$/);
  const p = m && staat.projecten.find(x => x.id === decodeURIComponent(m[1]));
  if (p) { project = structuredClone(p); toonProject(); }
  else if (doel === '#/kop') { project = null; toonKop(); }
  else if (isZaak(doel)) toonZaken(doel);
  else { huidig = '#/'; toonLijst(); }
}
addEventListener('hashchange', route);
addEventListener('beforeunload', e => { if (gewijzigd || uploads) e.preventDefault(); });

// Lukt een andere taal niet, dan gaat de app verder in het Nederlands
zetTaal(beginTaal()).catch(() => zetTaal('nl')).then(() => api('lijst')).then(r => { staat = r; route(); })
  .catch(e => { if (woorden.nl) { toonLogin(); if (e.message !== 'inloggen') toonFout(e); } else app.textContent = 'De app kan niet laden. Controleer je internetverbinding.'; });
