// Builds the sample store "Neelbagh" through the real sign-up and product screens.
//
//   npm i puppeteer-core
//   EC_BASE=http://ecatelogue.test EC_EMAIL=.. EC_PHONE=.. EC_PASSWORD=.. node tools/sample-store/build.js
//
// The shop is fictional and its pictures are computer-made. The storefront labels it as a
// sample because its slug matches SAMPLE_STORE in includes/helpers.php.
const pp = require('puppeteer-core'), path = require('path');
const { EC_BASE: base, EC_EMAIL, EC_PHONE, EC_PASSWORD, CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe' } = process.env;
if (!base || !EC_EMAIL || !EC_PHONE || !EC_PASSWORD) { console.error('Set EC_BASE, EC_EMAIL, EC_PHONE and EC_PASSWORD.'); process.exit(1); }
const set = (p, o) => p.evaluate(o => { for (const k in o) { const x = document.querySelector('[name="' + k + '"]'); x.value = o[k]; x.dispatchEvent(new Event('input', { bubbles: true })); } }, o);
const nav = (p, f) => Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded' }), f()]), click = (p, s) => nav(p, () => p.$eval(s, x => x.click()));
const care = 'Wash the first time in cold water by itself with a spoon of salt. A little colour may come out in the first two washes. Dry in shade.';
const hand = 'Printed by hand with wooden blocks, so small gaps and shifts in the print are normal.';
const sheet = d => `${d}\n\nIn the set: 1 bedsheet and 2 pillow covers (18 x 28 in).\nDouble 90 x 108 in, fits a 5 x 6.5 ft bed.\nKing 108 x 108 in, fits a 6 x 6.5 ft bed.\nCloth: 100% cotton, 180 thread count, no joint in the middle.\n\n${hand}\n\n${care}`;
const cush = d => `${d}\n\nCloth: thick cotton canvas, plain cream back, hidden zip. Filler is not included.\nChoose a cover 1 inch smaller than your filler for a full look.\n\n${hand}\n\n${care}`;
const S = (a, b, m = [a + 450, b + 550]) => [['Double', '', a, m[0]], ['King', '', b, m[1]]], C = (a, b, c) => [['16 x 16 in', 'Single', a], ['16 x 16 in', 'Set of 2', a * 2 - 49], ['16 x 16 in', 'Set of 5', a * 5 - 246], ['18 x 18 in', 'Single', b], ['18 x 18 in', 'Set of 2', b * 2 - 49], ['18 x 18 in', 'Set of 5', b * 5 - 246]];
// Oldest first, so the last ones show at the top of the shop.
const P = [
  ['Ajrakh Paisley Fabric', 'Fabric', 290, 0, '2.5 m cut, 5 m cut, 10 m cut', '', [['2.5 m cut', '', 725], ['5 m cut', '', 1425], ['10 m cut', '', 2750]], 'Indigo cotton with a small paisley all over. Good for kurtas, shirts and light curtains.\n\nWidth 44 in. 100% cotton cambric. A kurta takes about 2.5 m.\n\n' + hand + '\n\n' + care, ['fabric-indigo', 'fabric-indigo-2']],
  ['Madder Tara Fabric', 'Fabric', 270, 0, '2.5 m cut, 5 m cut, 10 m cut', '', [['2.5 m cut', '', 675], ['5 m cut', '', 1325], ['10 m cut', '', 2550]], 'Tiny cream stars on deep red. A quiet print that goes with plain bottoms.\n\nWidth 44 in. 100% cotton cambric. A kurta takes about 2.5 m.\n\n' + hand + '\n\n' + care, ['fabric-madder', 'fabric-madder-2']],
  ['Mustard Kitchen Towels, Set of 3', 'Table Linen', 330, 399, 'Free Size', '', [], 'Soft cotton towels for drying plates and covering rotis. They soak better after the second wash.\n\nSize 18 x 28 in each. Hanging loop on one corner.\n\n' + care, ['cloth-mustard', 'cloth-mustard-2']],
  ['Indigo Tara Napkins', 'Table Linen', 480, 0, 'Free Size', 'Set of 4, Set of 6', [['Free Size', 'Set of 4', 480], ['Free Size', 'Set of 6', 690]], 'Dinner napkins with stars on one side of the set and stripes on the other, to mix as you like.\n\nSize 16 x 16 in. 100% cotton, stitched edges.\n\n' + care, ['napkin-indigo', 'napkin-indigo-2']],
  ['Madder Stripe Table Runner', 'Table Linen', 599, 749, '13 x 60 in, 13 x 72 in', '', [['13 x 60 in', '', 599, 749], ['13 x 72 in', '', 679, 849]], 'Red and cream stripes with a printed border. The 60 in suits a 4-seater, the 72 in suits a 6-seater.\n\nThick cotton, two layers, so it lies flat.\n\n' + hand + '\n\n' + care, ['runner-madder', 'runner-madder-2']],
  ['Indigo Jaal Table Runner', 'Table Linen', 599, 749, '13 x 60 in, 13 x 72 in', '', [['13 x 60 in', '', 599, 749], ['13 x 72 in', '', 679, 849]], 'White flowers on deep indigo with a dotted border. The 60 in suits a 4-seater, the 72 in suits a 6-seater.\n\nThick cotton, two layers, so it lies flat.\n\n' + hand + '\n\n' + care, ['runner-indigo', 'runner-indigo-2']],
  ['Kashish Grey Cotton Stole', 'Stoles', 950, 0, 'Free Size', '', [], 'Iron-black kashish print on soft cotton. Works with both office and evening clothes.\n\nSize 22 x 72 in with hand-tied tassels.\n\n' + care, ['stole-kashish', 'stole-kashish-2'], false],
  ['Madder Paisley Stole', 'Stoles', 950, 1150, 'Free Size', '', [], 'Cream cotton with a red paisley and dotted ends. Light enough for summer.\n\nSize 22 x 72 in with hand-tied tassels.\n\n' + care, ['stole-madder', 'stole-madder-2']],
  ['Indigo Paisley Stole', 'Stoles', 950, 1150, 'Free Size', '', [], 'Deep indigo with a cream paisley and dotted ends.\n\nSize 22 x 72 in with hand-tied tassels. Indigo can rub off on light clothes for the first few wears.\n\n' + care, ['stole-indigo', 'stole-indigo-2']],
  ['Kashish Wave Cushion Cover', 'Cushion Covers', 349, 0, '16 x 16 in, 18 x 18 in', 'Single, Set of 2, Set of 5', C(349, 399), cush('Charcoal zigzag, made with the same iron and jaggery black that Bagru printers use.'), ['cushion-kashish-wave', 'cushion-kashish-wave-2']],
  ['Olive Fern Cushion Cover', 'Cushion Covers', 349, 0, '16 x 16 in, 18 x 18 in', 'Single, Set of 2, Set of 5', C(349, 399), cush('Green ferns on cream. Easy to place next to plain sofas and wood.'), ['cushion-olive-fern', 'cushion-olive-fern-2']],
  ['Madder Buta Cushion Cover', 'Cushion Covers', 349, 0, '16 x 16 in, 18 x 18 in', 'Single, Set of 2, Set of 5', C(349, 399), cush('A small cream flower on madder red, the oldest pattern in our printing shed.'), ['cushion-madder-buta', 'cushion-madder-buta-2', 'cushion-madder-buta-3']],
  ['Indigo Stripe Cushion Cover', 'Cushion Covers', 349, 0, '16 x 16 in, 18 x 18 in', 'Single, Set of 2, Set of 5', C(349, 399), cush('Indigo stripes with a line of tiny flowers in between.'), ['cushion-indigo-stripe', 'cushion-indigo-stripe-2', 'cushion-indigo-stripe-3']],
  ['Mustard Fern Bedsheet Set', 'Bedsheets', 1650, 2100, 'Double, King', '', S(1650, 1950), sheet('Warm mustard with cream leaves. It brightens a room that gets little sun.'), ['sheet-mustard-fern', 'sheet-mustard-fern-2']],
  ['Madder Jaal Bedsheet Set', 'Bedsheets', 1750, 2200, 'Double, King', '', S(1750, 2050), sheet('Red flowers joined by a running vine, with starry pillow covers.'), ['sheet-madder-jaal', 'sheet-madder-jaal-2', 'sheet-madder-jaal-3']],
  ['Indigo Buta Bedsheet Set', 'Bedsheets', 1650, 2100, 'Double, King', '', S(1650, 1950), sheet('Small indigo flower sprigs on cream, with striped pillow covers.'), ['sheet-indigo-buta', 'sheet-indigo-buta-2', 'sheet-indigo-buta-3']],
];
(async () => {
  const b = await pp.launch({ executablePath: CHROME, headless: "new" }), p = await b.newPage(); p.on("dialog", d => d.accept()); await p.setViewport({ width: 1280, height: 900 });
  await p.goto(base + '/register'); await set(p, { name: 'Neelbagh', email: EC_EMAIL, phone: EC_PHONE, password: EC_PASSWORD, tagline: 'Hand block printed cotton for the home' }); await p.select('[name=kind]', 'home'); await click(p, 'button[type=submit]');
  for (const c of ['Stoles', 'Fabric']) { await p.goto(base + '/business/categories.php'); await set(p, { name: c }); await nav(p, () => p.$eval('[name=name]', x => x.form.requestSubmit())); }
  await p.goto(base + '/business/settings.php');
  await set(p, { city: 'Bagru, Jaipur', instagram: '', upi_id: 'neelbagh@upi', upi_name: 'Neelbagh', delivery_fee: '80', free_delivery_above: '1499', min_order: '300', dispatch_note: 'Sent in 2 working days. Most places take 4 to 6 days after that.', returns_note: 'Exchange within 7 days if unused and unwashed. Cut fabric cannot be returned.', address: 'Chhipa Mohalla, Bagru, Rajasthan 303007', about: 'We print cotton by hand in Bagru, 30 km from Jaipur. The cloth is washed, dyed in harda, printed with carved wooden blocks and dried in the open yard. One bedsheet takes three printers about two days.\n\nOur colours are mostly indigo, madder red and the black made from iron and jaggery. They soften as you wash them.' });
  await p.$eval('[name=cod_enabled]', x => { x.checked = true; }); await p.$eval('[name=accent_color][value="#2B4A6F"]', x => { x.checked = true; }); await click(p, '.save-bar button');
  for (const [name, cat, price, mrp, sizes, types, v, desc, img, stock] of P) {
    await p.goto(base + '/business/product-edit.php'); await (await p.$('#photoInput')).uploadFile(...img.map(i => path.join(__dirname, "img", i + ".jpg")));
    await set(p, { name, price: String(price), mrp: mrp ? String(mrp) : '', sizes, types, description: desc });
    await p.evaluate((cat, v, stock) => { [...document.querySelectorAll('.chip')].find(x => x.textContent.trim() === cat).querySelector('input').click();
      const g = document.getElementById('variantGrid'); for (const [s, t, pr, m] of v) { const c = [...g.querySelectorAll('td[data-k]')].find(c => decodeURIComponent(c.dataset.k) === s + '\x1F' + t); c.querySelector('.p').value = pr; if (m) c.querySelector('.m').value = m; } g.dispatchEvent(new Event('input')); if (stock === false) document.querySelector('[name=in_stock]').click(); }, cat, v, stock);
    await p.click('button[type=submit].btn-primary'); await p.waitForFunction(() => location.pathname.endsWith('products.php'), { timeout: 20000 });
  }
  for (const c of [{ code: 'NEEL10', value: '10', max_discount: '250', min_order: '999' }, { code: 'PEHLA100', kind: 'flat', value: '100', min_order: '1200' }]) { await p.goto(base + '/business/offers.php'); await p.select('[name=kind]', c.kind || 'percent'); const { kind, ...r } = c; await set(p, r); await click(p, '.stack .btn-primary'); }
  console.log(P.length + ' products added'); await b.close();
})().catch(e => { console.log('FAIL', e.message); process.exit(1); });
