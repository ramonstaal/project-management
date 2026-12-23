'use strict';
// Vertalingen van het beheer. De teksten staan met een sleutel in i18n/<taal>.json; nl.json is de bron.
// t('foto.bezig', { n: 1, totaal: 3 }) vult de waarden in. Een tekst met meervoudsvormen kiest de vorm op basis van n.
// De waarde voor Google is alleen nodig waar Google de taal anders noemt.
const TALEN = {
  nl: { naam: 'Nederlands', locale: 'nl-NL' },
  en: { naam: 'English', locale: 'en-GB' },
  pl: { naam: 'Polski', locale: 'pl-PL' },
  bg: { naam: 'Български', locale: 'bg-BG', schrift: /[\u0400-\u04FF]/ },
  tr: { naam: 'Türkçe', locale: 'tr-TR' },
  ary: { naam: 'الدارجة المغربية', locale: 'ar-MA', rtl: true, schrift: /[\u0600-\u06FF]/, google: 'ar' },
  fa: { naam: 'فارسی', locale: 'fa-IR-u-ca-gregory', rtl: true, schrift: /[\u0600-\u06FF]/ },
};
const BRONTALEN = { ...TALEN, ar: { naam: 'العربية', rtl: true } }; // talen waarin een projecttekst geschreven kan zijn
delete BRONTALEN.nl;
const richting = code => BRONTALEN[code]?.rtl ? 'rtl' : 'ltr';

const wortel = document.documentElement;
const talen = { aan: wortel.dataset.talen === '1', standaard: wortel.dataset.taal };
const woorden = {};
let taal = 'nl';

const zoekTekst = (code, sleutel) => sleutel.split('.').reduce((o, k) => o?.[k], woorden[code]);
const heeft = sleutel => zoekTekst('nl', sleutel) !== undefined;
function t(sleutel, waarden = {}) {
  let tekst = zoekTekst(taal, sleutel) ?? zoekTekst('nl', sleutel) ?? sleutel;
  if (typeof tekst === 'object') tekst = tekst[new Intl.PluralRules(TALEN[taal].locale).select(waarden.n)] ?? tekst.other;
  return tekst.replace(/\{(\w+)\}/g, (heel, k) => !(k in waarden) ? heel : typeof waarden[k] === 'number' ? getal(waarden[k]) : waarden[k]);
}
const foutTekst = code => t(heeft(`fout.${code}`) ? `fout.${code}` : 'fout.anders');

/** Tekst bij een vaste Nederlandse waarde uit de database, zoals een dienst of eenheid. Onbekende waarden blijven zoals ze zijn. */
const alsSleutel = s => s.toLowerCase().replace(/²/g, '2').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const vasteTekst = (groep, waarde) => heeft(`${groep}.${alsSleutel(waarde)}`) ? t(`${groep}.${alsSleutel(waarde)}`) : waarde;

const getal = n => new Intl.NumberFormat(TALEN[taal].locale).format(n);
const komma = () => TALEN[taal].rtl ? '، ' : ', ';
/** Werkt deze gebruiker in een andere taal dan Nederlands? Alleen dan zijn er vertaalknoppen. */
const anderstalig = () => talen.aan && taal !== 'nl';

async function laadTaal(code) {
  if (woorden[code]) return;
  const r = await fetch(`i18n/${code}.json?v=${wortel.dataset.versie}`);
  if (!r.ok) throw new Error('netwerk');
  woorden[code] = await r.json();
}
async function zetTaal(code) {
  if (!talen.aan || !Object.hasOwn(TALEN, code)) code = 'nl';
  await Promise.all([laadTaal('nl'), laadTaal(code)]);
  taal = code;
  if (talen.aan) localStorage.setItem('taal', code);
  wortel.lang = code;
  wortel.dir = TALEN[code].rtl ? 'rtl' : 'ltr';
}
const beginTaal = () => localStorage.getItem('taal') || talen.standaard;

/** Keuzelijst met talen. Staat de instelling uit, dan is er geen keuzelijst. */
function taalKeuze(opnieuw) {
  if (!talen.aan) return null;
  const s = el('select', { className: 'taalkeuze', ariaLabel: t('menu.taal'), onchange: async () => {
    if (gewijzigd && !confirm(t('algemeen.verlaten'))) { s.value = taal; return; }
    try { await zetTaal(s.value); gewijzigd = false; opnieuw(); } catch (e) { s.value = taal; toonFout(e); }
  } }, taalOpties());
  s.value = taal;
  return s;
}
const taalOpties = () => Object.entries(TALEN).map(([code, { naam }]) => el('option', { value: code, lang: code }, naam));
