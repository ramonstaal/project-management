// Controleert de vertalingen van het beheer: node i18n-test.mjs
import { readFileSync, readdirSync } from 'node:fs';
const map = new URL('./www/beheer/', import.meta.url);
const lees = f => readFileSync(new URL(f, map), 'utf8');
const plat = (o, pad = '') => Object.entries(o).flatMap(([k, v]) => typeof v === 'object' && !('other' in v) ? plat(v, `${pad}${k}.`) : [[pad + k, v]]);
const code = ['i18n.js', 'offerte.js', 'app.js'].map(lees).join('\n');
const locales = Object.fromEntries([...lees('i18n.js').matchAll(/^  (\w+): \{ naam: .*?locale: '([^']+)'/gm)].map(m => [m[1], m[2]]));
const talen = Object.fromEntries(readdirSync(new URL('i18n/', map)).map(f => [f.slice(0, -5), new Map(plat(JSON.parse(lees(`i18n/${f}`))))]));
const php = readFileSync(new URL('../inc/db.php', map), 'utf8').match(/const TALEN = \[(.*?)\]/)[1].match(/\w+/g);
const fouten = [];
const waarden = s => [...new Set(s.match(/\{\w+\}/g) ?? [])].sort().join();
for (const lijst of [Object.keys(talen), php]) if (lijst.toSorted().join() !== Object.keys(locales).toSorted().join()) fouten.push(`talen lopen uiteen: ${lijst}`);
for (const [, sleutel] of code.matchAll(/(?<![\w.])t\('([^']+)'/g)) if (!talen.nl.has(sleutel)) fouten.push(`onbekende sleutel in de code: ${sleutel}`);
for (const [taal, teksten] of Object.entries(talen)) {
  for (const sleutel of teksten.keys()) if (!talen.nl.has(sleutel)) fouten.push(`${taal}: ${sleutel} staat niet in nl`);
  for (const [sleutel, bron] of talen.nl) {
    const tekst = teksten.get(sleutel);
    if (!tekst) { fouten.push(`${taal}: ${sleutel} ontbreekt`); continue; }
    if (typeof tekst !== typeof bron) fouten.push(`${taal}: ${sleutel} heeft een andere vorm`);
    else if (typeof tekst === 'object') {
      for (const vorm of new Intl.PluralRules(locales[taal]).resolvedOptions().pluralCategories) if (!tekst[vorm]) fouten.push(`${taal}: ${sleutel} mist de vorm ${vorm}`);
    } else if (waarden(tekst) !== waarden(bron)) fouten.push(`${taal}: ${sleutel} heeft andere invulwaarden`);
  }
}
console.log(fouten.length ? fouten.join('\n') : `${talen.nl.size} sleutels in ${Object.keys(talen).length} talen, alles klopt`);
process.exitCode = fouten.length ? 1 : 0;
