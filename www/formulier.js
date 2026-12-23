const form = document.getElementById('aanvraag');
const puzzelVak = form.querySelector('.puzzel');
const bord = form.querySelector('.bord');
const stand = form.querySelector('.stand');
const melding = form.querySelector('.melding');
const knop = form.querySelector('[type=submit]');
const KOLOMMEN = 3, RIJEN = 2;
const KANT = { 1: 'boven', 2: 'rechts', 4: 'onder', 8: 'links' };

const VRAAG = {
  'Badkamer': 'Hoe groot is de badkamer nu, en wil je een bad, een douche of allebei?',
  'Wc': 'Waar zit de wc, en wat wil je vervangen?',
  'Tegelwerk': 'Welke vloer of wand is het, en hoeveel vierkante meter ongeveer?',
  'Uitbouw': 'Hoe diep moet de uitbouw worden, en wat komt erin?',
  'Overkapping': 'Hoe groot moet hij worden, en wat wil je eronder doen?',
  'Elektra en water': 'Wat moet erbij komen, en wat wil je verplaatsen?',
  'Iets anders': 'Beschrijf de klus in je eigen woorden.',
};
const FOUT = {
  soort: 'Kies minstens een soort klus',
  bericht: 'Vertel kort wat je wilt laten maken',
  naam: 'Vul je naam in',
  email: 'Vul een geldig e-mailadres in, zoals naam@voorbeeld.nl',
};
const BEREIKBAAR = 'Bel of app Nima op 06 27 38 55 63.';
const MISLUKT = {
  te_vaak: `Er zijn te veel aanvragen achter elkaar verstuurd. ${BEREIKBAAR}`,
  bestanden_kwijt: 'Het versturen duurde te lang. Klik nog een keer op versturen.',
  puzzel: 'De puzzel was verlopen. Leg de leiding nog een keer en verstuur opnieuw.',
  anders: `Versturen lukt nu niet. Je tekst staat er nog. ${BEREIKBAAR}`,
};

/* De leidingpuzzel */
let puzzel = null, beurten = [], opgelost = false, bezig = false;
const draai = (v, n) => { for (let i = 0; i < n % 4; i++) v = ((v << 1) | (v >> 3)) & 15; return v; };
const vorm = i => draai(puzzel.vormen[i], beurten[i]);

// Volgt het water vanaf de kraan en geeft de natte tegels terug
function stroom() {
  const nat = [];
  let k = puzzel.in, r = 0, van = 1;
  while (k >= 0 && k < KOLOMMEN && r >= 0 && r < RIJEN) {
    const i = r * KOLOMMEN + k;
    if (nat.includes(i) || !(vorm(i) & van)) return { nat, klaar: false };
    nat.push(i);
    const naar = vorm(i) ^ van;
    if (naar === 4 && r === RIJEN - 1) return { nat, klaar: k === puzzel.uit };
    k += naar === 2 ? 1 : naar === 8 ? -1 : 0;
    r += naar === 4 ? 1 : naar === 1 ? -1 : 0;
    van = draai(naar, 2);
  }
  return { nat, klaar: false };
}

function teken() {
  const { nat, klaar } = stroom();
  [...bord.children].forEach((tegel, i) => {
    if (!puzzel.vormen[i]) return;
    const kanten = [1, 2, 4, 8].filter(b => vorm(i) & b).map(b => KANT[b]);
    tegel.style.setProperty('--hoek', `${beurten[i] * 90}deg`);
    tegel.style.setProperty('--volgorde', Math.max(0, nat.indexOf(i)));
    tegel.classList.toggle('nat', nat.includes(i));
    tegel.setAttribute('aria-label', `Rij ${Math.floor(i / KOLOMMEN) + 1}, kolom ${i % KOLOMMEN + 1}: leiding van ${kanten.join(' naar ')}, ${nat.includes(i) ? 'met water' : 'droog'}`);
    tegel.setAttribute('aria-disabled', klaar);
  });
  opgelost = klaar;
  puzzelVak.classList.toggle('klaar', klaar);
  stand.textContent = klaar ? 'De douche loopt. Je kunt je aanvraag versturen.' : '';
  if (klaar) puzzelVak.querySelector('.fout').textContent = '';
}

function leg(nieuw) {
  puzzel = nieuw;
  beurten = nieuw.vormen.map(() => 0);
  puzzelVak.style.setProperty('--in', nieuw.in);
  puzzelVak.style.setProperty('--uit', nieuw.uit);
  puzzelVak.querySelector('.waar').textContent = `De kraan zit boven kolom ${nieuw.in + 1}, de douche onder kolom ${nieuw.uit + 1}.`;
  bord.replaceChildren(...nieuw.vormen.map((v, i) => {
    if (!v) return document.createElement('span');
    const tegel = document.createElement('button');
    tegel.type = 'button';
    const recht = v === 5 || v === 10;
    // De tekening is recht (boven-onder) of een bocht (boven-rechts), de rest is draaien
    let basis = 0;
    while (draai(recht ? 5 : 3, basis) !== v) basis++;
    const d = recht ? 'M40 0V80' : 'M40 0V24Q40 40 56 40H80';
    tegel.innerHTML = `<svg viewBox="0 0 80 80" aria-hidden="true"><g transform="rotate(${basis * 90} 40 40)"><path class="buis" d="${d}"/><path class="holte" d="${d}"/><path class="water" d="${d}"/></g></svg>`;
    tegel.addEventListener('click', () => { if (!opgelost && !bezig) { beurten[i]++; teken(); } });
    return tegel;
  }));
  teken();
}

async function haalPuzzel() {
  try {
    const antwoord = await fetch('aanvraag.php');
    if (!antwoord.ok) throw new Error(antwoord.status);
    leg((await antwoord.json()).puzzel);
  } catch {
    stand.textContent = 'De puzzel laadt niet. ';
    const opnieuw = document.createElement('button');
    opnieuw.type = 'button';
    opnieuw.className = 'link';
    opnieuw.textContent = 'Probeer opnieuw';
    opnieuw.onclick = haalPuzzel;
    stand.append(opnieuw);
  }
}
new IntersectionObserver((zicht, kijker) => {
  if (zicht.some(z => z.isIntersecting)) { kijker.disconnect(); haalPuzzel(); }
}, { rootMargin: '600px' }).observe(form);

/* Foto's en bestanden */
const bijlagenVak = form.querySelector('.bijlagen');
const bijlagenFout = bijlagenVak.querySelector('.fout');
const bijlagen = []; // { naam, blob, beeld, id }
const MAX_AANTAL = 8, MAX_BESTAND = 10 * 1024 * 1024, MAX_SAMEN = 20 * 1024 * 1024;

/** Verkleint een foto in de browser. Dat scheelt wachten, en de locatie waar hij is gemaakt gaat niet mee. */
async function verklein(bestand) {
  const beeld = await createImageBitmap(bestand, { imageOrientation: 'from-image' });
  const schaal = Math.min(1, 2000 / Math.max(beeld.width, beeld.height));
  const doek = document.createElement('canvas');
  doek.width = Math.round(beeld.width * schaal);
  doek.height = Math.round(beeld.height * schaal);
  const pen = doek.getContext('2d');
  pen.fillStyle = '#fff';
  pen.fillRect(0, 0, doek.width, doek.height);
  pen.drawImage(beeld, 0, 0, doek.width, doek.height);
  beeld.close();
  const blob = await new Promise(ok => doek.toBlob(ok, 'image/jpeg', .84));
  if (!blob) throw new Error('foto');
  return blob;
}

function tekenBijlagen() {
  bijlagenVak.querySelector('.gekozen').replaceChildren(...bijlagen.map(b => {
    const li = document.createElement('li');
    const inhoud = document.createElement(b.beeld ? 'img' : 'span');
    if (b.beeld) { inhoud.src = b.beeld; inhoud.alt = b.naam; } else inhoud.textContent = b.naam;
    const weg = document.createElement('button');
    weg.type = 'button';
    weg.setAttribute('aria-label', `${b.naam} weghalen`);
    weg.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
    weg.onclick = () => {
      if (bezig) return;
      if (b.beeld) URL.revokeObjectURL(b.beeld);
      bijlagen.splice(bijlagen.indexOf(b), 1);
      bijlagenFout.textContent = '';
      tekenBijlagen();
      bijlagenVak.querySelector('.kies-bestand').focus();
    };
    li.classList.toggle('mis', !!b.mis);
    li.append(inhoud, weg);
    return li;
  }));
}

async function voegToe(bestanden) {
  const fouten = [];
  for (const bestand of bestanden) {
    if (bijlagen.length >= MAX_AANTAL) { fouten.push(`Je kunt maximaal ${MAX_AANTAL} foto's of bestanden meesturen.`); break; }
    const isDocument = /\.(pdf|docx?)$/i.test(bestand.name);
    let blob = bestand;
    if (!isDocument) {
      try { blob = await verklein(bestand); } catch { fouten.push(`${bestand.name} is geen foto, PDF of Word-bestand.`); continue; }
    }
    if (blob.size > MAX_BESTAND) { fouten.push(`${bestand.name} is groter dan 10 MB.`); continue; }
    if (bijlagen.reduce((som, b) => som + b.blob.size, blob.size) > MAX_SAMEN) { fouten.push(`Met ${bestand.name} erbij is alles samen groter dan 20 MB.`); continue; }
    bijlagen.push({ naam: bestand.name, blob, beeld: isDocument ? null : URL.createObjectURL(blob), id: null });
    tekenBijlagen();
  }
  bijlagenFout.textContent = fouten.join(' ');
}
for (const [knopje, veld] of [['.maak-foto', '.camera'], ['.kies-bestand', '.bestanden']]) {
  const invoer = bijlagenVak.querySelector(veld);
  bijlagenVak.querySelector(knopje).addEventListener('click', () => { if (!bezig) invoer.click(); });
  invoer.addEventListener('change', () => { const lijst = [...invoer.files]; invoer.value = ''; voegToe(lijst); });
}

async function stuur(data) {
  const antwoord = await fetch('aanvraag.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) });
  return antwoord.json();
}
/** Eerst de puzzel laten controleren, dan de bestanden een voor een, dan de aanvraag. */
async function verstuur(data) {
  if (!bijlagen.length) return stuur(data);
  const controle = await stuur({ ...data, controle: true });
  if (!controle.ok) return controle;
  for (const [i, b] of bijlagen.entries()) {
    if (b.id) continue; // stond er al bij een eerdere poging
    knop.textContent = `Bestand ${i + 1} van ${bijlagen.length} versturen`;
    const r = await (await fetch(`aanvraag.php?bestand=${encodeURIComponent(b.naam)}`, { method: 'POST', headers: { 'Content-Type': 'application/octet-stream' }, body: b.blob })).json();
    if (!r.id) {
      b.mis = ['bestand', 'te_groot'].includes(r.fout);
      return { fout: b.mis ? 'bijlage' : 'anders', naam: b.naam };
    }
    b.id = r.id;
  }
  knop.textContent = 'Bezig met versturen';
  const uitslag = await stuur({ ...data, bestanden: bijlagen.map(b => b.id) });
  if (uitslag.fout === 'bestanden_kwijt') bijlagen.forEach(b => { b.id = null; }); // te lang gewacht, volgende keer opnieuw sturen
  return uitslag;
}

/* Het formulier */
form.hidden = false;
const vak = naam => form.querySelector(`[data-veld="${naam}"]`);
function toonFout(naam, tekst) {
  vak(naam).querySelector('.fout').textContent = tekst;
  vak(naam).querySelectorAll('input, textarea').forEach(el => tekst ? el.setAttribute('aria-invalid', 'true') : el.removeAttribute('aria-invalid'));
}
const inhoud = () => {
  const d = new FormData(form);
  return { ...Object.fromEntries(d), soort: d.getAll('soort'), beurten: beurten.map(b => b % 4) };
};
function fouten(d) {
  return Object.keys(FOUT).filter(n =>
    n === 'soort' ? !d.soort.length : !d[n].trim() || (n === 'email' && !form.elements.email.checkValidity()));
}
function wijsAan(namen) {
  Object.keys(FOUT).forEach(n => toonFout(n, namen.includes(n) ? FOUT[n] : ''));
  if (namen.length) vak(namen[0]).querySelector('input, textarea').focus();
}

form.addEventListener('input', e => {
  const naam = e.target.name;
  if (naam in FOUT && !fouten(inhoud()).includes(naam)) toonFout(naam, '');
  if (naam === 'soort') {
    const laatste = e.target.checked ? e.target.value : inhoud().soort.at(-1);
    form.querySelector('#hint').textContent = VRAAG[laatste] ?? 'Wat is er nu, en wat wil je anders?';
  }
});

form.addEventListener('submit', async e => {
  e.preventDefault();
  if (bezig) return;
  melding.textContent = '';
  const data = inhoud();
  const mis = fouten(data);
  wijsAan(mis);
  const puzzelFout = puzzelVak.querySelector('.fout');
  puzzelFout.textContent = opgelost ? '' : 'Leg eerst de leiding naar de douche';
  if (mis.length) return;
  if (!opgelost) { bord.querySelector('button')?.focus(); return; }

  bezig = true;
  knop.disabled = true;
  knop.textContent = 'Bezig met versturen';
  let uitslag;
  try { uitslag = await verstuur(data); } catch { uitslag = { fout: 'anders' }; }
  bezig = false;
  knop.disabled = false;
  knop.textContent = 'Stuur naar Nima';

  if (uitslag.ok) {
    const bedankt = document.getElementById('bedankt');
    bedankt.querySelector('.antwoord').textContent = data.email.trim();
    form.hidden = true;
    bedankt.hidden = false;
    bedankt.focus();
    return;
  }
  if (uitslag.fout === 'velden') return wijsAan(uitslag.velden);
  if (uitslag.puzzel) leg(uitslag.puzzel);
  if (uitslag.fout === 'bijlage') {
    tekenBijlagen();
    bijlagenFout.textContent = `${uitslag.naam} kan niet worden meegestuurd. Haal het weg en verstuur opnieuw.`;
    bijlagenVak.scrollIntoView({ block: 'center' });
    return;
  }
  melding.textContent = MISLUKT[uitslag.fout] ?? MISLUKT.anders;
});
