// Laat de gekozen foto's bovenaan de homepage een voor een zien
const kop = document.querySelector('.hero-photo');
const fotos = [...kop.querySelectorAll('img')];
const pauze = kop.querySelector('[data-pauze]');
let nu = 0, timer, bezig = false;
let speelt = !matchMedia('(prefers-reduced-motion: reduce)').matches;

async function toon(i) {
  if (bezig || i === nu) return;
  bezig = true;
  const foto = fotos[i];
  if (foto.dataset.src) { foto.src = foto.dataset.src; delete foto.dataset.src; }
  try {
    await foto.decode();
    fotos.forEach(f => f.classList.remove('vorige'));
    fotos[nu].classList.replace('actief', 'vorige');
    foto.classList.add('actief');
    nu = i;
  } catch { fotos.splice(i, 1); foto.remove(); if (i < nu) nu--; } // een foto die niet laadt slaan we over
  bezig = false;
}
const volgende = () => toon((nu + 1) % fotos.length);

function plan() {
  clearInterval(timer);
  if (speelt && !document.hidden) timer = setInterval(volgende, 6000);
  pauze.setAttribute('aria-label', speelt ? 'Foto\'s stilzetten' : 'Foto\'s afspelen');
  pauze.classList.toggle('uit', !speelt);
}
pauze.addEventListener('click', () => { speelt = !speelt; plan(); });
kop.querySelector('[data-volgende]').addEventListener('click', () => { volgende(); plan(); });
document.addEventListener('visibilitychange', plan);
plan();
