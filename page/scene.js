// The scene: two members of a family send a request at the same moment. Every step says where both requests are in
// the code, what the book holds, and what each request saw when MySQL took its picture.
const STEPS = {
  asWritten: [
    { ali: ['', 'arrives'], sara: ['', 'arrives'], book: 0 },
    { ali: ['check', 'reads', 0], sara: ['', 'arrives'], book: 0 },
    { ali: ['check', 'reads', 0], sara: ['check', 'reads', 0], book: 0 },
    { ali: ['lock', 'holds', 0], sara: ['lock', 'waits', 0], book: 0 },
    { ali: ['write', 'paid', 0], sara: ['lock', 'waits', 0], book: 80 },
    { ali: ['', 'paid', 0], sara: ['limit', 'old', 0], book: 80 },
    { ali: ['', 'paid', 0], sara: ['write', 'paid', 0], book: 160 },
  ],
  moved: [
    { ali: ['', 'arrives'], sara: ['', 'arrives'], book: 0 },
    { ali: ['lock', 'holds'], sara: ['', 'arrives'], book: 0 },
    { ali: ['lock', 'holds'], sara: ['lock', 'waits'], book: 0 },
    { ali: ['check', 'reads', 0], sara: ['lock', 'waits'], book: 0 },
    { ali: ['write', 'paid', 0], sara: ['lock', 'waits'], book: 80 },
    { ali: ['', 'paid', 0], sara: ['check', 'reads', 80], book: 80 },
    { ali: ['', 'paid', 0], sara: ['limit', 'refused', 80], book: 80 },
  ],
};
const LIMIT = 100;
const SECONDS_PER_STEP = 2.6;

const words = JSON.parse(document.getElementById('words').textContent);
const number = (n) => n.toLocaleString(words.numbers, { useGrouping: false });
const money = (dollars) => words.money.replace('#', number(dollars));
const find = (selector) => document.querySelector(selector);
const calm = matchMedia('(prefers-reduced-motion: reduce)');
let version = 'asWritten';
let step = 0;
let timer = null;

function showRequest(name, [block, status, photo]) {
  const lane = find(`#${name}`);
  lane.dataset.status = status;
  lane.querySelector('.status').textContent = words.status[status];
  const picture = lane.querySelector('.photo');
  const isNew = photo !== undefined && !picture.classList.contains('taken');
  picture.classList.toggle('taken', photo !== undefined);
  picture.classList.toggle('flash', isNew);
  picture.querySelector('b').textContent = photo === undefined ? '' : money(photo);
  document.querySelectorAll('.block').forEach((element) => {
    element.classList.toggle(`at-${name}`, element.dataset.block === block);
  });
}

function show() {
  const now = STEPS[version][step];
  showRequest('ali', now.ali);
  showRequest('sara', now.sara);
  find('#spent').textContent = money(now.book);
  find('#bar').style.width = `${(Math.min(now.book, LIMIT) / 160) * 100}%`;
  find('#over').style.width = `${(Math.max(now.book - LIMIT, 0) / 160) * 100}%`;
  find('#book').classList.toggle('robbed', now.book > LIMIT);
  find('#say').textContent = words.steps[version][step];
  find('#count').textContent = `${number(step + 1)} / ${number(STEPS[version].length)}`;
  find('#back').disabled = step === 0;
  find('#next').disabled = step === STEPS[version].length - 1;
}

function stop() {
  clearInterval(timer);
  timer = null;
  find('#play').textContent = words.play;
}

function go(change) {
  step = Math.max(0, Math.min(STEPS[version].length - 1, step + change));
  show();
  if (step === STEPS[version].length - 1) stop();
}

function play() {
  if (timer) return stop();
  if (step === STEPS[version].length - 1) step = 0;
  show();
  find('#play').textContent = words.pause;
  timer = setInterval(() => go(1), SECONDS_PER_STEP * 1000);
}

/** Moves the block of code, and lets the eye follow it: every block starts where it was and slides to its new place. */
function moveCheck() {
  stop();
  const blocks = [...document.querySelectorAll('.block')];
  const before = new Map(blocks.map((block) => [block, block.getBoundingClientRect().top]));
  version = version === 'asWritten' ? 'moved' : 'asWritten';
  const target = find(`[data-block="${version === 'moved' ? 'now' : 'comment'}"]`);
  target.before(find('[data-block="check"]'));
  find('#code').classList.toggle('moved', version === 'moved');
  find('#move').textContent = version === 'moved' ? words.moveBack : words.move;
  if (!calm.matches) {
    for (const block of blocks) {
      const distance = before.get(block) - block.getBoundingClientRect().top;
      const slide = [{ transform: `translateY(${distance}px)` }, { transform: 'none' }];
      block.animate(slide, { duration: 700, easing: 'cubic-bezier(.3,.8,.3,1)' });
    }
  }
  step = 0;
  show();
  if (!calm.matches) play();
}

find('#play').addEventListener('click', play);
find('#next').addEventListener('click', () => { stop(); go(1); });
find('#back').addEventListener('click', () => { stop(); go(-1); });
find('#move').addEventListener('click', moveCheck);
show();

// Starts by itself once, when the scene is in view.
if (!calm.matches && 'IntersectionObserver' in window) {
  const watch = new IntersectionObserver(([entry]) => {
    if (!entry.isIntersecting) return;
    watch.disconnect();
    if (step === 0 && !timer) play();
  }, { threshold: 0.6 });
  watch.observe(find('#stage'));
}
