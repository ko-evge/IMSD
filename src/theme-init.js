// Синхронно, до отрисовки — иначе страница на миг мигнёт дефолтной темой (FOUC) перед тем, как применится
// сохранённый выбор пользователя. Вынесен из index.html в файл, чтобы CSP мог запретить inline-скрипты
// (script-src 'self', аудит A2-02/A5-10). Версии CSS (?v=NN) — те же, что в index.html и theme.js.
document.getElementById('theme-link').href =
  'UIKit/styles/' + (localStorage.getItem('ims2Theme') || 'modern') + '.css?v=105';

// Плотность интерфейса (density.js) — тот же приём против FOUC.
const savedDensity = localStorage.getItem('ims2Density');
if (savedDensity && savedDensity !== 'compact') {
  document.documentElement.classList.add('density-' + savedDensity);
}

// Форма контролов (shape.js) — тот же приём; по умолчанию 'pill'.
const savedShape = localStorage.getItem('ims2Shape') || 'pill';
if (savedShape !== 'square') {
  document.documentElement.classList.add('shape-' + savedShape);
}
