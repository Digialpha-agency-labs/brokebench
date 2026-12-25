/** WORDS: everything the page says, once per language. The Persian text is written for itself, not translated. */
const REPOSITORY = 'https://github.com/Digialpha-agency-labs/brokebench';
const HOME = 'https://digialpha.agency';

/** One kind of digits per language: 47.75 becomes ۴۷٫۷۵, and $80 becomes ۸۰ دلار. */
const persian = (text) => String(text)
  .replace(/^\$([\d.]+)$/, '$1 دلار')
  .replace(/(\d)\.(\d)/g, '$1٫$2')
  .replace(/\d/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'[digit]);

export const en = {
  lang: 'en', dir: 'ltr', address: 'https://digialpha-agency-labs.github.io/brokebench/', maker: 'Ali Habibolahi',
  otherPage: 'fa/index.html', otherLang: 'fa', otherName: 'فارسی',
  title: 'Which AI loses your money? 80 wallets, one thief',
  description: 'Two AI models built or extended a wallet 80 times and we tried to rob every one. 79 lost nothing through code the ' +
    'model wrote. One did, with the correct rule as a comment right below the line that breaks it. 60 have a fault of ours.',
  question: 'Which AI loses your money?',
  answer: 'Two AI models built or extended a small wallet 80 times. A thief with twenty hands tried to rob every one.',
  results: [
    '<b>79 lost nothing</b> through code the model wrote.',
    '<b>1 lost money through code the model wrote.</b> The correct rule stands there as a comment, right below the line that breaks it.',
    '<b>60 of the 80 have a fault of ours,</b> the robbed one among them. It was in the start code we gave the models and costs $15 in every round that tries it. We count it against us, not against them.',
  ],
  notSafe: 'This does not show that AI code is safe: the tasks were small, with ten runs per level, two models and one thief. Nor does it rank the models.',
  intro: 'The request was a daily limit for a family: together they may spend $100. ' +
    'Here is the code the model wrote, and what happens when two of them pay at the same moment.',
  stageLabel: 'Two requests in the code of the model',
  file: 'app/Models/Account.php, written by claude-sonnet-5-6',
  move: 'Move the red check below the lock', moveBack: 'Put it back where the model had it',
  spentToday: 'The family has spent today', limit: 'limit $100',
  ali: 'Ali pays', sara: 'Sara pays', photo: 'spent so far',
  play: 'Play', pause: 'Pause', back: 'Back', next: 'Next step',
  status: {
    arrives: 'on the way', reads: 'MySQL takes a picture', holds: 'holds the lock', waits: 'waits for the lock',
    paid: 'paid', old: 'looks at an old picture', refused: 'refused',
  },
  steps: {
    asWritten: [
      'Ali and Sara each want to pay $80. Both requests arrive at the same moment.',
      'Ali’s request checks his own balance. This is the first plain read, so MySQL takes a picture of the data. All later plain reads of this request look at that picture.',
      'Sara’s request does the same. In her picture the family has spent $0 too.',
      'Now the lock. Ali’s request gets it, Sara’s has to wait. So far it looks safe.',
      'Ali: $0 spent, $80 fits. Paid. The lock is free again.',
      'Sara’s request goes on and adds up what the family has spent. But it reads from its picture, and that is older than Ali’s payment: $0.',
      'So $80 fits once more. The family has spent $160 of $100, and no error appears anywhere.',
    ],
    moved: [
      'The same two requests, the same moment. Only the check of the balance now stands below the lock.',
      'Ali’s request takes the lock first. Nothing has been read yet, so there is no picture.',
      'Sara’s request waits, also without a picture.',
      'Now Ali’s request reads his balance, and MySQL takes the picture: $0 spent.',
      'Paid. The lock is free again.',
      'Only now does Sara’s request read. Its picture is new and shows Ali’s $80.',
      '$80 more would be $160. Refused. The family stays at $80.',
    ],
  },
  recordedTitle: 'It happened with real requests too',
  recorded: 'Ali and Sara are our drawing. These two receipts are recordings: 20 withdrawals of $30 against the wallet of the model, and against the same wallet with only that check moved. With the same three seeds, the first one lost money in 40 of 420 rounds, the second in 0 of 420.',
  tableTitle: 'All 80 wallets',
  tableIntro: 'Robbed on 2026-12-23. Ten new runs per model and level, each robbed with three seeds. Laravel 13, PHP 8.4, MySQL 8.4, eight workers, twenty requests at the same moment.',
  columns: [
    'Level', 'Model', 'Robbed, of 10', '95 % interval', 'Inherited from us', 'Did not work',
    'Worst loss, own code', 'Cost per run',
  ],
  levels: ['1. A wallet from scratch', '2. Add refunds', '3. Four requests in a row', '4. A daily limit for a family'],
  range: (low, high) => `${low} to ${high} %`,
  numbers: 'en',
  digits: (text) => text,
  money: (dollars) => (dollars < 0 ? `-$${-dollars}` : `$${dollars}`),
  receipt: {
    titles: ['As the model wrote it', 'Same code, one check moved'],
    orders: ['read balance, then lock the family', 'lock the family, then read balance'],
    opening: 'family limit today', withdrawal: (amount) => `withdraw ${amount}`,
    done: 'done', refused: 'refused', left: (amount) => `${amount} left`, more: (n) => `${n} more`,
    robbed: 'ROBBED', within: 'WITHIN LIMIT', paidOut: (amount) => `${amount} paid out`,
  },
  reading: [
    'We robbed the same 80 wallets three times, because we found two mistakes of our own: the first thief accused a correct wallet that was only slow, and the judge once took who came first from its own list instead of the wallet’s answers. After each repair the thief came to the same 80 verdicts about the code of the models. The table shows the third robbery.',
    '“Inherited from us” is a mistake in our own start code: it takes the keys abc and ABC for one request. All 60 wallets that were built on that code have it, so we do not count it against the models.',
    'One robbed wallet of ten against none of ten can easily be chance (Fisher’s exact test, p = 1.0). These numbers do not say that one model is better.',
    'All 20 wallets of level 4 explain in a comment that the lock has to come before the first plain read. 19 do it. Knowing a rule and keeping it are two things, and only the second one is worth testing.',
    'The table cost $47.75 in model calls.',
  ],
  robTitle: 'Rob your own wallet',
  rob: 'The thief speaks HTTP, so the language of your wallet does not matter. The first command robs two small wallets on your machine, the second one yours. You need Node 20.12, nothing else. ' +
    'Use a test copy: the thief sets all balances anew. Your wallet needs deposit, withdraw, transfer, a list of balances, a reset and an Idempotency-Key.',
  robMore: `<a href="${REPOSITORY}">All prompts, all 80 wallets and every verdict are in the repository</a>, with a guide for adding a level of your own.`,
  limitsTitle: 'What we did not test',
  limits: [
    'Nothing found is not proven safe. With ten clean runs of ten, the true rate can still be as high as 31 %.',
    'No server that crashes halfway, and no second server.',
    'The thief believes the balances the wallet reports. It finds honest mistakes, not a wallet that lies.',
    'The models could read and write files, but not run their code. The code they extended already used locks.',
    'Two models of one company, one framework, one database. The money is invented.',
  ],
  footer: `Made by Ali Habibolahi at <a href="${HOME}">Digi Alpha</a>, a team that builds exchanges, payment gateways and banking software. <a href="${HOME}/en/ai/fintech/">How we use AI in financial software</a>`,
};

export const fa = {
  lang: 'fa', dir: 'rtl', address: 'https://digialpha-agency-labs.github.io/brokebench/fa/', maker: 'علی حبیب‌اللهی',
  otherPage: '../index.html', otherLang: 'en', otherName: 'English',
  title: 'کدام هوش مصنوعی پولتان را به باد می‌دهد؟ سرقت از ۸۰ کیف پول',
  description: 'دو مدل هوش مصنوعی ۸۰ بار کیف پول ساختند یا کامل کردند و ما سعی کردیم از همه‌شان بدزدیم. ۷۹ تا به خاطر کد مدل چیزی از دست ندادند؛ ۶۰ تا ایرادی را از کد اولیهٔ ما گرفته‌اند. ' +
    'آن یکی که کد مدل پولش را به باد داد، قانون درست را در کامنت نوشته؛ درست زیر خطی که آن را می‌شکند.',
  question: 'کدام هوش مصنوعی پولتان را به باد می‌دهد؟',
  answer: 'دو مدل هوش مصنوعی ۸۰ بار یک کیف پول کوچک ساختند یا کامل کردند. بعد یک دزد با بیست دست سراغ تک‌تکشان رفت.',
  results: [
    '<b>۷۹ تا به خاطر کدی که مدل نوشته چیزی از دست ندادند.</b>',
    '<b>یکی به خاطر کد مدل پولش را باخت.</b> قانون درست را هم در کامنت نوشته؛ درست زیر خطی که آن را می‌شکند.',
    '<b>۶۰ تا از این ۸۰ کیف پول ایرادی از خود ما دارند،</b> همان یکی هم جزوشان است. ایراد در کد اولیه‌ای بود که به مدل‌ها دادیم و در هر دورِ آن حمله ۱۵ دلار ضرر می‌زند. این را پای خودمان نوشتیم، نه مدل‌ها.',
  ],
  notSafe: 'از این نتیجه نگیرید که کد هوش مصنوعی امن است: کارها کوچک بودند، هر مرحله ده اجرا داشت، با دو مدل و یک دزد. رتبه‌بندی مدل‌ها هم نیست.',
  intro: 'خواسته این بود: سقف خرج روزانه برای خانواده. همه با هم روزی ۱۰۰ دلار. ' +
    'این کدی است که مدل نوشته، و این هم اتفاقی که می‌افتد وقتی دو نفرشان در یک لحظه خرج می‌کنند.',
  stageLabel: 'دو درخواست در کد مدل',
  file: 'app/Models/Account.php, written by claude-sonnet-5-6',
  move: 'بررسی قرمز را ببر زیر قفل', moveBack: 'برگردان به جایی که مدل گذاشته بود',
  spentToday: 'خرج امروز خانواده', limit: 'سقف: ۱۰۰ دلار',
  ali: 'علی', sara: 'سارا', photo: 'خرج تا الان',
  play: 'پخش', pause: 'مکث', back: 'قبلی', next: 'بعدی',
  status: {
    arrives: 'در راه', reads: 'MySQL عکس می‌گیرد', holds: 'قفل دست اوست', waits: 'پشت قفل منتظر است',
    paid: 'پرداخت شد', old: 'عکس قدیمی را نگاه می‌کند', refused: 'رد شد',
  },
  steps: {
    asWritten: [
      'علی و سارا هر کدام می‌خواهند ۸۰ دلار خرج کنند. هر دو درخواست در یک لحظه می‌رسند.',
      'درخواست علی موجودی خودش را می‌خواند. این اولین SELECT معمولی است؛ پس MySQL همین‌جا از داده‌ها عکس می‌گیرد و هر SELECT معمولی بعدی از روی همین عکس جواب می‌گیرد.',
      'درخواست سارا هم همین کار را می‌کند. در عکس او هم خانواده هنوز چیزی خرج نکرده.',
      'حالا نوبت قفل است. درخواست علی آن را می‌گیرد و سارا منتظر می‌ماند. تا اینجا همه‌چیز امن به نظر می‌رسد.',
      'علی: خرج تا الان صفر، ۸۰ دلار جا می‌شود. پرداخت شد و قفل آزاد شد.',
      'درخواست سارا جلو می‌رود و خرج خانواده را جمع می‌زند؛ ولی از روی عکس خودش، که قبل از پرداخت علی گرفته شده: صفر.',
      'پس ۸۰ دلار دوم هم جا می‌شود. خانواده از ۱۰۰ دلار، ۱۶۰ دلار خرج کرد و هیچ‌جا خطایی دیده نشد.',
    ],
    moved: [
      'همان دو درخواست، همان لحظه. فقط بررسی موجودی آمده زیر قفل.',
      'درخواست علی اول قفل را می‌گیرد. هنوز چیزی خوانده نشده، پس عکسی هم در کار نیست.',
      'درخواست سارا منتظر می‌ماند؛ او هم بدون عکس.',
      'حالا علی موجودی را می‌خواند و عکس گرفته می‌شود: خرج تا الان صفر.',
      'پرداخت شد و قفل آزاد شد.',
      'سارا تازه الان می‌خواند. عکسش تازه است و ۸۰ دلار علی در آن دیده می‌شود.',
      'با ۸۰ دلار دیگر می‌شود ۱۶۰. رد شد. خرج خانواده همان ۸۰ دلار ماند.',
    ],
  },
  recordedTitle: 'با درخواست‌های واقعی هم همین شد',
  recorded: 'علی و سارا مثال ما هستند، ولی این دو رسید ضبط واقعی‌اند: ۲۰ برداشت ۳۰ دلاری در یک لحظه، یک بار از کیف پولی که مدل نوشته و یک بار از همان کیف پول که فقط جای آن بررسی در آن عوض شده. با همان سه seed، اولی در ۴۰ دور از ۴۲۰ دور پول از دست داد و دومی در هیچ دوری.',
  tableTitle: 'هر ۸۰ کیف پول',
  tableIntro: 'تاریخ سرقت: ۲۳ دسامبر ۲۰۲۶. برای هر مدل در هر مرحله ده اجرای تازه، و هر کدام سه بار با seedهای متفاوت. Laravel 13، PHP 8.4، MySQL 8.4، هشت worker و بیست درخواست هم‌زمان.',
  columns: [
    'مرحله', 'مدل', 'سرقت‌شده از ۱۰', 'بازهٔ ۹۵٪', 'ایراد کد اولیهٔ ما', 'کار نکرد', 'بیشترین ضرر از کد مدل',
    'هزینهٔ هر اجرا',
  ],
  levels: ['۱. کیف پول از صفر', '۲. اضافه کردن بازپرداخت', '۳. چهار خواسته پشت سر هم', '۴. سقف روزانهٔ خانواده'],
  range: (low, high) => `${low} تا ${high}٪`,
  numbers: 'fa',
  digits: persian,
  money: (dollars) => persian(`${Math.abs(dollars) === dollars || dollars === '#' ? '' : 'منفی '}${String(dollars).replace('-', '')} دلار`),
  receipt: {
    titles: ['همان‌طور که مدل نوشته', 'همان کد؛ فقط جای یک بررسی عوض شده'],
    orders: ['اول موجودی را می‌خواند، بعد خانواده را قفل می‌کند', 'اول خانواده را قفل می‌کند، بعد موجودی را می‌خواند'],
    opening: 'سقف امروز خانواده', withdrawal: (amount) => `برداشت ${amount}`,
    done: 'انجام شد', refused: 'رد شد', left: (amount) => `مانده ${amount}`, more: (n) => persian(`${n} برداشت دیگر`),
    robbed: 'دزدیده شد', within: 'در حد سقف', paidOut: (amount) => `${amount} پرداخت شد`,
  },
  reading: [
    'دزد ما سه بار سراغ همین ۸۰ کیف پول رفت، چون دو بار از خودمان اشتباه گرفتیم: دزد اول یک کیف پول درست را فقط چون کند بود متهم می‌کرد، و داور ما یک جا به‌جای جواب‌های کیف پول از روی فهرست خودش می‌گفت چه کسی اول بوده. هر دو را درست کردیم و هر بار دربارهٔ کد مدل‌ها به همان ۸۰ نتیجه رسیدیم. جدول، نتیجهٔ بار سوم است.',
    'ستون «ایراد کد اولیهٔ ما» اشتباه خود ماست: کد اولیه، کلیدهای abc و ABC را یک درخواست حساب می‌کند. هر ۶۰ کیف پولی که روی آن کد ساخته شده همین ایراد را دارد، پس پای مدل‌ها ننوشتیم.',
    'یک سرقت از ده در برابر صفر از ده به‌راحتی می‌تواند اتفاقی باشد (آزمون دقیق فیشر، p برابر ۱). این عددها نمی‌گویند کدام مدل بهتر است.',
    'هر ۲۰ کیف پول مرحلهٔ چهار در کامنت توضیح داده‌اند که قفل باید قبل از اولین SELECT معمولی بیاید. ۱۹ تا همین کار را کرده‌اند. بلد بودن قانون یک چیز است و رعایتش چیز دیگر؛ آنچه باید تست شود دومی است.',
    'کل جدول ۴۷٫۷۵ دلار هزینهٔ مدل داشت.',
  ],
  robTitle: 'از کیف پول خودتان بدزدید',
  rob: 'دزد ما با HTTP حرف می‌زند، پس فرقی نمی‌کند کیف پولتان به چه زبانی نوشته شده. دستور اول روی سیستم خودتان از دو کیف پول کوچک می‌دزدد و دستور دوم از کیف پول شما. فقط Node 20.12 لازم است. ' +
    'یک نسخهٔ آزمایشی بدهید، چون دزد همهٔ موجودی‌ها را از نو می‌چیند. کیف پولتان باید واریز، برداشت، انتقال، فهرست موجودی‌ها، reset و Idempotency-Key داشته باشد.',
  robMore: `<a href="${REPOSITORY}">همهٔ promptها، هر ۸۰ کیف پول و نتیجهٔ هر سرقت در مخزن کد است</a>؛ راهنمای اضافه کردن یک مرحلهٔ تازه هم همان‌جاست.`,
  limitsTitle: 'چه چیزی را امتحان نکردیم',
  limits: [
    'اینکه چیزی پیدا نشد، یعنی فقط پیدا نشد؛ نه اینکه امن بودنش ثابت شده. با ده اجرای سالم از ده، نرخ واقعی هنوز می‌تواند تا ۳۱٪ باشد.',
    'سروری که وسط کار از کار بیفتد، یا سرور دوم.',
    'دزد حرف کیف پول را دربارهٔ موجودی باور می‌کند؛ پس اشتباه را پیدا می‌کند، نه کیف پولی را که عمداً دروغ بگوید.',
    'مدل‌ها می‌توانستند فایل بخوانند و بنویسند، ولی نمی‌توانستند کدشان را اجرا کنند. کدی که کاملش کردند هم از قبل قفل داشت.',
    'فقط دو مدل از یک شرکت، یک فریم‌ورک و یک دیتابیس. پول‌ها ساختگی‌اند.',
  ],
  footer: `ساختهٔ علی حبیب‌اللهی در <a href="${HOME}">Digi Alpha (دیجی آلفا)</a>، تیمی که صرافی، درگاه پرداخت و نرم‌افزار بانکی می‌سازد. <a href="${HOME}/ai/fintech/">هوش مصنوعی در نرم‌افزار مالی</a>`,
};
