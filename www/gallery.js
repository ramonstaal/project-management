const links = [...document.querySelectorAll('.photos a')];
const viewer = document.getElementById('viewer');
const image = viewer.querySelector('img');
let current = 0;

function show(i) {
  current = (i + links.length) % links.length;
  const alt = links[current].querySelector('img').alt;
  image.src = links[current].href;
  image.alt = alt;
  viewer.querySelector('p').textContent = alt;
  viewer.querySelector('.count').textContent = `${current + 1} van ${links.length}`;
}

links.forEach((link, i) => link.addEventListener('click', e => {
  if (e.metaKey || e.ctrlKey || e.shiftKey) return;
  e.preventDefault();
  show(i);
  viewer.showModal();
}));

viewer.addEventListener('click', e => {
  const button = e.target.closest('button');
  if (button?.dataset.step) show(current + Number(button.dataset.step));
  else if (button || e.target === viewer) viewer.close();
});

viewer.addEventListener('keydown', e => {
  if (e.key === 'ArrowLeft') show(current - 1);
  if (e.key === 'ArrowRight') show(current + 1);
});

let startX = null;
viewer.addEventListener('touchstart', e => { startX = e.touches.length === 1 ? e.touches[0].clientX : null; }, { passive: true });
viewer.addEventListener('touchend', e => {
  if (startX === null) return;
  const dx = e.changedTouches[0].clientX - startX;
  if (Math.abs(dx) > 48) show(current + (dx < 0 ? 1 : -1));
});
viewer.addEventListener('close', () => links[current].focus());
