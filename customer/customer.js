const $ = (q, e = document) => e.querySelector(q);
const L = (a, f) => a.map(f).join('');
const ico = (n, c) => `<svg class="i ${c || ''}"><use href="${appUrl('icons.svg')}#i-${n}"/></svg>`;
const P = (n) => '₱' + (+n).toLocaleString('en', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const chip = (t, c) => `<span class="chip ${c || ''}">${t}</span>`;
const M = (id) => MENU.find((m) => m.id == id);
const sum = (it) => it.reduce((s, [i, q, , snapshot]) => s + (snapshot?.p ?? M(i)?.p ?? 0) * q, 0);
const pic = (m) => `<svg class="ph" viewBox="0 0 200 120"><use href="${appUrl('icons.svg')}#ph"/></svg>` + (m.img ? `<img src="${appUrl(IMG_DIR + m.img)}" alt="${m.n}" onerror="this.remove()">` : '');
const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);

const TAB = [
  ['menu', 'Menu', 'utensils'],
  ['order', 'My order', 'shopping-basket'],
  ['help', 'Help', 'hand-helping'],
  ['delivery', 'Delivery', 'bike'],
  ['catering', 'Catering', 'party-popper'],
];
const ST = { new: ['Sent', 'warn'], preparing: ['Preparing', 'info'], ready: ['Ready', 'ok'], served: ['Served', 'ok'] };
const REQUEST_STORAGE = { delivery: 'lanay.customer.delivery-requests', catering: 'lanay.customer.catering-requests' };
const requestKeys = (type) => {
  const raw = localStorage.getItem(REQUEST_STORAGE[type]);
  if (!raw) return [];
  try {
    const keys = JSON.parse(raw);
    return Array.isArray(keys) ? keys.filter((key) => typeof key === 'string').slice(-50) : [];
  } catch (error) {
    localStorage.removeItem(REQUEST_STORAGE[type]);
    return [];
  }
};
const rememberRequestKey = (type, key) => {
  const keys = requestKeys(type).filter((savedKey) => savedKey !== key);
  localStorage.setItem(REQUEST_STORAGE[type], JSON.stringify([...keys, key].slice(-50)));
};
const requestedTable = +new URLSearchParams(location.search).get('table') || 0;
let U = {
  tb: requestedTable, mode: requestedTable ? 'dine_in' : 'delivery', scr: 'menu', cart: [],
  cat: 'Must try', q: '', sl: 0, hold: 0, fn: '', ft: '', rate: 0, land: 0,
  deliveryRequests: [], cateringInquiries: [], showDeliveryForm: true, showCateringForm: true,
};
U.cateringItems = [];
if (U.tb) U.land = 1;

const CATI = {
  'Must try': 'flame',
  All: 'layout-grid',
  Unlimited: 'sparkles',
  Ramen: 'soup',
  Korean: 'cooking-pot',
  Maki: 'sushi',
  Sushi: 'sushi',
  Platters: 'sushi',
  Meals: 'drumstick',
  Starters: 'croissant',
  Sides: 'shrimp',
  Bento: 'package',
  Filipino: 'chef-hat',
};
const STI = ['receipt', 'chef-hat', 'concierge-bell', 'utensils'];
const cn = () => U.cart.reduce((a, x) => a + x[1], 0);
const selectedCateringItems = () => U.cateringItems || [];

const modeChoice = () =>
  `<div class="card col rise"><h3>How would you like your order?</h3><div class="row"><button class="btn ${U.mode == 'dine_in' ? '' : 'g'}" data-a="mode" data-v="dine_in">${U.tb ? `Dine in · Table ${U.tb}` : 'Dine in · Scan a table QR'}</button><button class="btn ${U.mode == 'delivery' ? '' : 'g'}" data-a="mode" data-v="delivery">Delivery</button></div>${U.tb ? '' : '<p class="mut">Dine-in ordering needs an active table QR code. You can still browse and request delivery.</p>'}</div>`;

const landing = () =>
  `<div class="land"><div class="login in"><div class="lg rise"><img class="brand" src="${LOGO}" alt="Lanay Restaurant"><i class="ring"></i><i class="ring r2"></i></div><p class="mut rise">Welcome to</p><div class="script big rise">Lanay Restaurant</div><div class="rise">${chip('Table ' + U.tb, 'tb-chip')}</div><h2 class="rise">Ready to order?</h2><p class="mut rise">Choose Dine in for this table or switch to Delivery.</p>${modeChoice()}<button class="btn go ping rise" data-a="start">${ico('utensils')} View the menu</button></div></div>`;

const mine = () => U.mode == 'dine_in' ? S.orders.filter((o) => o.tb == U.tb && o.st != 'paid') : [];
const qn = (id) => (U.cart.find((x) => x[0] == id) || [0, 0])[1];

const ctl = (m) =>
  !m.on
    ? chip('Sold out', 'bad')
    : qn(m.id)
      ? `<div class="qty"><button data-a="sub" data-v="${m.id}">−</button><b>${qn(m.id)}</b><button class="p" data-a="add" data-v="${m.id}">+</button></div>`
      : `<button class="add" data-a="add" data-v="${m.id}">+ Add</button>`;

const dish = (m, tag) =>
  `<div class="card dish-row ${m.on ? '' : 'off'}"><div class="dish c-${m.c}">${pic(m)}${m.t && tag ? `<span class="tag">${ico('flame')}</span>` : ''}</div><div class="info-col"><b class="nm">${m.n}</b>${tag ? `<small class="mut cn">${m.c}</small>` : ''}${m.d ? `<small class="mut ds ${m.d.length > 70 ? 'more' : ''}" data-a="more">${m.d}</small>` : ''}<div class="row sp push"><b class="pr">${P(m.p).replace('.00', '')}</b>${ctl(m)}</div></div></div>`;

const sec = (t) => `<h3 class="sec">${t}</h3>`;

const find = () => list() || `<div class="empty-note">Nothing here right now</div>`;

const list = () => {
  const q = U.q.trim().toLowerCase();
  if (q) {
    const r = MENU.filter((m) => (m.n + ' ' + (m.d || '') + ' ' + m.c).toLowerCase().includes(q));
    return r.length ? sec(r.length + (r.length == 1 ? ' result' : ' results')) + L(r, (m) => dish(m, 1)) : `<div class="empty-note">Nothing matches "${q.replace(/</g, '&lt;')}"</div>`;
  }
  if (U.cat == 'Must try') return L(MENU.filter((m) => m.t), (m) => dish(m, 1));
  if (U.cat == 'All') return L(CATS, (c) => sec(c) + L(MENU.filter((m) => m.c == c), (m) => dish(m)));
  return L(MENU.filter((m) => m.c == U.cat), (m) => dish(m));
};

const FEAT = ['Unlimited Maki, Ramen & Tempura', 'Torch Salmon Roll', 'Baked Sushi Regular', 'Tantanmen', 'Chef Special Bento', 'Beef Kare-Kare'];
const LINE = { Unlimited: 'Eat all you want', Maki: 'Fresh rolled', Sushi: 'Oven baked', Ramen: 'Hot and slurpy', Bento: 'A whole meal in a box', Filipino: 'Home cooked favorite' };
const REQUEST_STATUS = {
  pending: ['Waiting for restaurant', 'warn'],
  confirmed: ['Accepted', 'ok'],
  contacted: ['Restaurant replied', 'info'],
  quoted: ['Quote sent', 'info'],
  preparing: ['Preparing', 'info'],
  ready: ['Ready', 'ok'],
  completed: ['Completed', 'ok'],
  declined: ['Declined', 'bad'],
};
const customerRequestCard = (type, request) => {
  const isDelivery = type === 'delivery';
  const details = isDelivery
    ? `<p><b>Address:</b> ${esc(request.address)}</p><p><b>Items:</b> ${esc(request.items.map((item) => `${item.quantity}× ${item.name}`).join(', '))}</p>`
    : `<p><b>Event:</b> ${esc(request.eventDate)} · ${request.guestCount} guests</p><p><b>Menu:</b> ${esc((request.items || []).map((item) => `${item.quantity}× ${item.name}`).join(', '))}</p><p><b>Requirements:</b> ${esc(request.requirements)}</p>`;
  const messages = request.messages.length
    ? L(request.messages, ([sender, message, createdAt]) => `<div class="request-message ${sender == 'customer' ? 'from-customer' : ''}"><b>${sender == 'owner' ? 'Restaurant' : 'You'} · ${esc(createdAt)}</b><p>${esc(message)}</p></div>`)
    : '<p class="mut">No messages yet. Send the restaurant a message or reply to a question here.</p>';
  const status = REQUEST_STATUS[request.status] || [request.status, 'warn'];
  return `<div class="card col request-thread" data-request="${type}:${request.id}"><div class="row sp"><h3>${isDelivery ? 'Delivery request' : 'Catering inquiry'} #${request.id}</h3>${chip(status[0], status[1])}</div><p><b>${esc(request.name)}</b> · ${esc(request.phone)}</p>${details}<div class="col">${messages}</div><textarea maxlength="2000" data-message placeholder="Write a message to the restaurant"></textarea><button class="btn w" data-a="customerReply" data-v="${type}:${request.id}">Send message</button></div>`;
};

const slides = () => {
  const items = FEAT.map((n) => MENU.find((m) => m.n == n && m.on)).filter(Boolean);
  const first = `<div class="slide sl-red"><img class="sl-logo" src="${LOGO}" alt="Lanay Restaurant"><div class="sl-tx wl">${U.tb ? chip('Table ' + U.tb, 'tb-chip') : chip('Order online')}<div class="script">Welcome to Lanay</div><p>${U.tb ? 'Pick your dishes and we will bring them fresh to your table.' : 'Browse the menu or ask us about catering.'}</p></div></div>`;
  const rest = L(items, (m) => `<div class="slide sl-${m.c}"><div class="dish sl-pic c-${m.c}">${pic(m)}</div><div class="sl-tx"><small>${LINE[m.c] || 'Chef pick'}</small><b>${m.n}</b><div class="row sl-ft"><b>${P(m.p).replace('.00', '')}</b><button class="add" data-a="add" data-v="${m.id}">+ Add</button></div></div></div>`);
  const n = items.length + 1;
  return `<div class="hero rise"><div class="slides">${first + rest}</div><div class="dots-s">${L([...Array(n).keys()], (i) => `<button class="${i == U.sl ? 'on' : ''}" data-a="slide" data-v="${i}" aria-label="Slide ${i + 1}"></button>`)}</div></div>`;
};

const V = {
  menu: () => {
    const n = cn(),
      q = U.q.trim();
    return (
      slides() +
      modeChoice() +
      `<div class="mbar rise"><input class="search" type="search" value="${U.q.replace(/"/g, '&quot;')}" placeholder="Search dishes" data-in="q"><div class="row cats">${L(['Must try', ...CATS, 'All'], (c) => `<button class="pill ${!q && U.cat == c ? 'on' : ''}" data-a="cat" data-v="${c}">${ico(CATI[c])} ${c}</button>`)}</div></div>` +
      `<div class="grid stag menu">${find()}</div>` +
      (n ? `<button class="cartbar" data-a="go" data-v="order"><b class="n">${n}</b><span>View my order</span><b>${P(sum(U.cart))}</b></button>` : '')
    );
  },
  order: () => {
    const os = mine(),
      k = ['new', 'preparing', 'ready', 'served'];
    return (
      modeChoice() +
      (U.cart.length
        ? `<div class="card col rise"><h3>Your order · ${U.mode == 'dine_in' ? `Dine in, Table ${U.tb}` : 'Delivery'}</h3>${L(U.cart, ([i, q]) => `<div class="row sp"><span>${ico(M(i).e)} ${M(i).n}</span><div class="qty"><button data-a="sub" data-v="${i}">−</button><b>${q}</b><button class="p" data-a="add" data-v="${i}">+</button></div></div>`)}<div class="row sp"><b>Total</b><b class="big" style="font-size:22px">${P(sum(U.cart))}</b></div>${U.mode == 'dine_in' && U.tb ? `<button class="btn w" data-a="place">${ico('chef-hat')} Place dine-in order · Table ${U.tb}</button>` : `<button class="btn w" data-a="go" data-v="delivery">Continue to delivery details</button>`}</div>`
        : !os.length ? `<div class="card rise" style="text-align:center;padding:32px"><div class="eic">${ico('shopping-basket')}</div><b>Nothing in your order yet</b><p class="mut">Pick dishes from the menu to get started.</p><button class="btn" data-a="go" data-v="menu">Open the menu</button></div>` : '') +
      L(os, (o) => `<div class="card tint col rise"><div class="row sp"><b>Order #${o.id}</b>${chip(ST[o.st][0], ST[o.st][1])}</div><div class="row">${L(['Sent', 'Preparing', 'Ready', 'Served'], (x, i) => `<div class="step ${i <= k.indexOf(o.st) ? 'on' : ''}"><i>${ico(STI[i])}</i>${x}</div>`)}</div><div class="mut">${o.it.map(([i, q]) => q + '× ' + M(i).n).join(', ')}</div><b>${P(sum(o.it))}</b></div>`) +
      (os.length ? `<div class="row sp rise order-total"><b>Table total</b><b class="big" style="font-size:22px">${P(os.reduce((a, o) => a + sum(o.it), 0))}</b></div>` : '') +
      (S.set.vat ? `<p class="mut">Prices include VAT.</p>` : '')
    );
  },
  help: () =>
    `<div class="card col rise"><h3>Need something?</h3><div class="tiles"><button class="tile" data-a="call"><span>${ico('bell')}</span>Call a waiter</button>${S.bill.includes(U.tb) ? `<div class="tile done"><span>${ico('receipt')}</span>Bill requested<small>A waiter is coming</small></div>` : `<button class="tile" data-a="bill"><span>${ico('receipt')}</span>Ask for the bill</button>`}</div></div>` +
    `<div class="card col rise"><h3>How was it?</h3><div class="row gold" style="justify-content:center">${L([1, 2, 3, 4, 5], (k) => `<button class="star ${k <= U.rate ? 'on' : ''}" data-a="rate" data-v="${k}">${ico('star', k <= U.rate ? 'fill' : '')}</button>`)}</div><div class="rate-label">${['', 'Poor', 'Fair', 'Good', 'Great', 'Loved it!'][U.rate]}</div><input id="fn" data-in="fn" value="${esc(U.fn)}" placeholder="Your name (optional)"><input id="ft" data-in="ft" value="${esc(U.ft)}" placeholder="Tell us more (optional)"><button class="btn w" data-a="fb">Send feedback</button></div>`,
  delivery: () =>
    `${U.deliveryRequests.length ? `<section class="col"><h3>Your delivery requests</h3>${L(U.deliveryRequests, (request) => customerRequestCard('delivery', request))}</section>` : ''}${
      U.deliveryRequests.length && !U.showDeliveryForm
        ? `<button class="btn g" data-a="newdelivery">Request another delivery</button>`
        : `<div class="card col rise"><h3>Request delivery</h3><p class="mut">Choose dishes from the Menu and add them to your cart first. The restaurant will confirm availability, delivery fee, and payment arrangements. This request does not take payment.</p>${U.cart.length
            ? `<div class="col">${L(U.cart, ([id, quantity]) => `<div class="row sp"><span>${quantity}× ${esc(M(id)?.n || 'Menu item')}</span><span>${P((M(id)?.p || 0) * quantity)}</span></div>`)}</div>`
            : `<p class="mut">Your cart is empty.</p><button class="btn g" data-a="go" data-v="menu">Choose dishes</button>`}<label class="mut" for="deliveryName">Contact name</label><input id="deliveryName" maxlength="120" autocomplete="name" required data-in="deliveryName" value="${esc(U.deliveryName)}" placeholder="Your name"><label class="mut" for="deliveryPhone">Phone number</label><input id="deliveryPhone" maxlength="30" autocomplete="tel" inputmode="tel" required data-in="deliveryPhone" value="${esc(U.deliveryPhone)}" placeholder="Phone number"><label class="mut" for="deliveryAddress">Delivery address</label><textarea id="deliveryAddress" maxlength="500" autocomplete="street-address" required data-in="deliveryAddress" placeholder="Street, building, barangay, city">${esc(U.deliveryAddress)}</textarea><button class="btn w" data-a="submitDelivery" ${U.cart.length ? '' : 'disabled'}>Send delivery request</button></div>`
    }`,
  catering: () =>
    `${U.cateringInquiries.length ? `<section class="col"><h3>Your catering inquiries</h3>${L(U.cateringInquiries, (request) => customerRequestCard('catering', request))}</section>` : ''}${
      U.cateringInquiries.length && !U.showCateringForm
        ? `<button class="btn g" data-a="newcatering">Ask about another event</button>`
        : `<div class="card col rise"><h3>Request a catering quote</h3><p class="mut">Select menu dishes and quantities, then share your event details. The restaurant will follow up; this does not confirm a booking, price, or payment.</p><h4>Choose menu dishes</h4><div class="row"><select id="cateringMenuItem"><option value="">Select a dish</option>${L(MENU.filter((item) => item.on), (item) => `<option value="${item.id}">${esc(item.n)}</option>`)}</select><input id="cateringMenuQuantity" type="number" min="1" max="10000" step="1" value="1" aria-label="Quantity"><button class="btn g" data-a="cateringAddItem">Add dish</button></div>${selectedCateringItems().length
            ? `<div class="col">${L(selectedCateringItems(), ([id, quantity]) => `<div class="row sp"><span>${quantity}× ${esc(M(id)?.n || 'Menu item')}</span><div class="row"><button class="btn g" data-a="cateringSubItem" data-v="${id}" aria-label="Decrease quantity">−</button><button class="btn g" data-a="cateringAddOne" data-v="${id}" aria-label="Increase quantity">+</button><button class="btn g" data-a="cateringRemoveItem" data-v="${id}">Remove</button></div></div>`)}</div>`
            : '<p class="mut">Add at least one dish to request a catering quote.</p>'}<label class="mut" for="cateringName">Contact name</label><input id="cateringName" maxlength="120" autocomplete="name" required data-in="cateringName" value="${esc(U.cateringName)}" placeholder="Your name"><label class="mut" for="cateringPhone">Phone number</label><input id="cateringPhone" maxlength="30" autocomplete="tel" inputmode="tel" required data-in="cateringPhone" value="${esc(U.cateringPhone)}" placeholder="Phone number"><label class="mut" for="eventDate">Event date</label><input id="eventDate" type="date" min="${new Date().toISOString().slice(0, 10)}" required data-in="eventDate" value="${esc(U.eventDate)}"><label class="mut" for="guestCount">Estimated guest count</label><input id="guestCount" type="number" min="1" max="10000" step="1" inputmode="numeric" required data-in="guestCount" value="${esc(U.guestCount)}" placeholder="Number of guests"><label class="mut" for="cateringRequirements">Event requirements</label><textarea id="cateringRequirements" maxlength="3000" required data-in="cateringRequirements" placeholder="Tell us about location, timing, and dietary requirements">${esc(U.cateringRequirements)}</textarea><button class="btn w" data-a="submitCatering" ${selectedCateringItems().length ? '' : 'disabled'}>Send quote request</button></div>`
    }`,
};

const draw = (anim) => {
  U.cart = U.cart.filter(([i]) => M(i));
  document.body.dataset.role = 'customer';
  const logo = `<img class="brand rise" src="${LOGO}" alt="Lanay Restaurant">`,
    box = (x) => `<div class="login ${anim ? 'in' : ''}">${logo}${x}</div>`,
    y = $('.page')?.scrollTop || 0;
  $('#app').innerHTML = U.tb && !S.set.qr
    ? box('<h2 class="rise">Ordering from your phone is off</h2><p class="mut rise">Please call a waiter and we will take your order.</p>')
    : U.land
        ? landing()
    : `<div class="shell cust"><header class="top"><img class="logo-s" src="${LOGO}" alt=""><h1>${TAB.find((t) => t[0] == U.scr)[1]}</h1>${U.scr == 'catering' ? chip(U.tb ? 'Table ' + U.tb : 'Order online') : U.mode == 'dine_in' && U.tb ? chip('Dine in · Table ' + U.tb, 'tb-chip') : chip('Delivery')}</header><div class="page ${anim ? 'in' : ''}">${V[U.scr]()}</div><nav class="tabs">${L(TAB.filter(([key]) => (U.tb || key != 'help') && (U.mode == 'dine_in' || key != 'help')), ([k, l, i]) => `<button class="nav ${k == U.scr ? 'on' : ''}" data-a="go" data-v="${k}"><b>${ico(i)}${k == 'order' && cn() ? `<em class="bdg">${cn()}</em>` : ''}</b><span>${l}</span></button>`)}</nav></div>`;
  if ($('.page')) $('.page').scrollTop = y;
  if ($('.slides')) $('.slides').scrollLeft = U.sl * $('.slides').clientWidth;
  $('.cats .pill.on')?.scrollIntoView({ inline: 'center', block: 'nearest' });
  if (anim) document.querySelectorAll('.in .rise,.in .stag>*').forEach((e, i) => e.style.setProperty('--i', i % 12));
};
const render = (anim) => {
  draw(anim);
};
const toast = (t) => {
  const d = document.createElement('div');
  d.className = 'toast';
  d.textContent = t;
  document.body.append(d);
  setTimeout(() => d.remove(), 2300);
};
const refreshCustomerRequests = async () => {
  const requests = await API.action('customer-request-data', {
    deliveryKeys: requestKeys('delivery'),
    cateringKeys: requestKeys('catering'),
  });
  U.deliveryRequests = requests.delivery || [];
  U.cateringInquiries = requests.catering || [];
};

const A = {
  start: () => {
    if ($('.wipe')) return;
    const w = document.createElement('div');
    w.className = 'wipe';
    w.innerHTML = `<img src="${LOGO}" alt="">`;
    document.body.append(w);
    setTimeout(() => ((U.land = 0), render(1)), 550);
    setTimeout(() => w.remove(), 1100);
  },
  go: (k) => {
    if (k == 'delivery') U.mode = 'delivery';
    U.scr = k;
    render(1);
  },
  mode: (mode) => {
    if (mode == 'dine_in' && !U.tb) return toast('Scan an active table QR code to order Dine in.');
    if (!['dine_in', 'delivery'].includes(mode)) return;
    U.mode = mode;
    U.orderKey = '';
    U.deliveryKey = '';
    U.cateringKey = '';
    if (mode == 'delivery' && U.land) {
      U.land = 0;
      U.scr = 'menu';
    }
    render(1);
  },
  cat: (c) => ((U.cat = c), (U.q = ''), render(), ($('.page').scrollTop = 0)),
  slide: (i) => {
    const s = $('.slides');
    U.hold = Date.now() + 9000;
    if (s) s.scrollTo({ left: i * s.clientWidth, behavior: 'smooth' });
  },
  more: (v, b) => b.classList.toggle('open'),
  add: (id) => {
    if (!M(id)?.on) return toast('This dish is sold out');
    const x = U.cart.find((x) => x[0] == id);
    x ? x[1]++ : U.cart.push([+id, 1]);
    U.orderKey = '';
    U.deliveryKey = '';
    render();
  },
  sub: (id) => {
    const x = U.cart.find((x) => x[0] == id);
    if (x && --x[1] < 1) U.cart = U.cart.filter((y) => y != x);
    U.orderKey = '';
    U.deliveryKey = '';
    render();
  },
  place: async () => {
    if (U.mode != 'dine_in') return toast('Choose Dine in to send an order to a table');
    if (!U.tb) return toast('Dine-in requires an active table QR code');
    if (U.cart.some(([i]) => !M(i).on)) return toast('A dish just sold out, please remove it');
    try {
      await API.action('order', {
        mode: 'dine_in',
        table: U.tb,
        items: U.cart.map(([id, quantity]) => ({ id, quantity })),
        idempotencyKey: U.orderKey || (U.orderKey = API.idempotencyKey()),
      });
      U.cart = [];
      U.orderKey = '';
      await API.load();
      toast('Order sent to the kitchen');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  call: async () => {
    try {
      await API.action('call', { table: U.tb });
      await API.load();
      toast('A waiter is on the way');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  bill: async () => {
    if (!mine().length) return toast('You have not ordered yet');
    try {
      await API.action('bill', { table: U.tb });
      await API.load();
      toast('We will bring your bill');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  rate: (k) => ((U.rate = +k), render()),
  fb: async () => {
    if (!U.rate) return toast('Tap the stars first');
    try {
      await API.action('feedback', {
        table: U.tb,
        name: $('#fn').value.trim() || 'Guest',
        rating: U.rate,
        comment: $('#ft').value.trim(),
      });
      U.rate = 0;
      U.fn = U.ft = '';
      toast('Thank you for your feedback!');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  submitDelivery: async () => {
    if (U.mode != 'delivery') return toast('Choose Delivery to submit this request');
    if (!U.cart.length) return toast('Add dishes to your cart first');
    if (U.deliveryPending) return;
    U.deliveryPending = true;
    try {
      const requestKey = U.deliveryKey || (U.deliveryKey = API.idempotencyKey());
      await API.action('customer-delivery', {
        mode: 'delivery',
        name: U.deliveryName || '',
        phone: U.deliveryPhone || '',
        address: U.deliveryAddress || '',
        items: U.cart.map(([id, quantity]) => ({ id, quantity })),
        requestKey,
      });
      rememberRequestKey('delivery', requestKey);
      U.cart = [];
      U.deliveryKey = '';
      U.showDeliveryForm = false;
      await refreshCustomerRequests();
      toast('Delivery request sent');
      render();
    } catch (error) {
      toast(error.message);
    } finally {
      U.deliveryPending = false;
    }
  },
  newdelivery: () => {
    U.showDeliveryForm = true;
    U.deliveryKey = '';
    render();
  },
  submitCatering: async () => {
    if (!selectedCateringItems().length) return toast('Select at least one menu item');
    if (U.cateringPending) return;
    U.cateringPending = true;
    try {
      const requestKey = U.cateringKey || (U.cateringKey = API.idempotencyKey());
      await API.action('catering-inquiry', {
        name: U.cateringName || '',
        phone: U.cateringPhone || '',
        eventDate: U.eventDate || '',
        guestCount: U.guestCount || '',
        items: selectedCateringItems().map(([id, quantity]) => ({ id, quantity })),
        requirements: U.cateringRequirements || '',
        requestKey,
      });
      rememberRequestKey('catering', requestKey);
      U.cateringKey = '';
      U.showCateringForm = false;
      await refreshCustomerRequests();
      toast('Catering inquiry sent');
      render();
    } catch (error) {
      toast(error.message);
    } finally {
      U.cateringPending = false;
    }
  },
  newcatering: () => {
    U.showCateringForm = true;
    U.cateringName = U.cateringPhone = U.eventDate = U.guestCount = U.cateringRequirements = '';
    U.cateringItems = [];
    U.cateringKey = '';
    render();
  },
  cateringAddItem: () => {
    const id = +$('#cateringMenuItem').value;
    const quantity = +$('#cateringMenuQuantity').value;
    const menuItem = M(id);
    if (!menuItem?.on || !Number.isInteger(quantity) || quantity < 1 || quantity > 10000) {
      return toast('Choose an available dish and a valid quantity');
    }
    const selected = selectedCateringItems().find((item) => item[0] == id);
    if (selected) {
      if (selected[1] + quantity > 10000) return toast('Maximum quantity is 10000 per dish');
      selected[1] += quantity;
    } else {
      U.cateringItems.push([id, quantity]);
    }
    U.cateringKey = '';
    render();
  },
  cateringAddOne: (id) => {
    const item = selectedCateringItems().find((line) => line[0] == id);
    if (!item || item[1] >= 10000) return toast('Maximum quantity is 10000 per dish');
    item[1]++;
    U.cateringKey = '';
    render();
  },
  cateringSubItem: (id) => {
    const item = selectedCateringItems().find((line) => line[0] == id);
    if (!item) return;
    item[1]--;
    if (item[1] < 1) U.cateringItems = selectedCateringItems().filter((line) => line !== item);
    U.cateringKey = '';
    render();
  },
  cateringRemoveItem: (id) => {
    U.cateringItems = selectedCateringItems().filter((line) => line[0] != id);
    U.cateringKey = '';
    render();
  },
  customerReply: async (request) => {
    const [type, id] = request.split(':');
    const panel = document.querySelector(`[data-request="${type}:${id}"]`);
    const record = (type === 'delivery' ? U.deliveryRequests : U.cateringInquiries).find((item) => item.id == id);
    const message = panel?.querySelector('[data-message]')?.value.trim();
    if (!record || !message) return toast('Write a message first');
    try {
      await API.action('customer-request-reply', { type, requestKey: record.requestKey, message });
      await refreshCustomerRequests();
      toast('Message sent to the restaurant');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
};
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-a]');
  if (b && A[b.dataset.a]) A[b.dataset.a](b.dataset.v, b);
});
document.addEventListener('input', (e) => {
  const k = e.target.dataset.in;
  if (k == 'fn' || k == 'ft') return void (U[k] = e.target.value);
  if (k) {
    U[k] = e.target.value;
    if (k.startsWith('delivery')) U.deliveryKey = '';
    if (k.startsWith('catering') || k === 'eventDate' || k === 'guestCount') U.cateringKey = '';
    return;
  }
  if (k != 'q') return;
  U.q = e.target.value;
  $('.menu').innerHTML = find();
  document.querySelectorAll('.cats .pill').forEach((p) => p.classList.toggle('on', !U.q.trim() && p.dataset.v == U.cat));
  $('.page').scrollTop = 0;
});
document.addEventListener('pointerdown', (e) => {
  if (e.target.closest('.slides')) U.hold = Date.now() + 9000;
});
document.addEventListener(
  'scroll',
  (e) => {
    const s = e.target;
    if (!s.classList || !s.classList.contains('slides')) return;
    U.sl = Math.round(s.scrollLeft / s.clientWidth);
    document.querySelectorAll('.dots-s button').forEach((d, i) => d.classList.toggle('on', i == U.sl));
  },
  true
);
setInterval(() => {
  const s = $('.slides');
  if (!s || U.land || document.hidden || Date.now() < U.hold) return;
  s.scrollTo({ left: ((U.sl + 1) % s.children.length) * s.clientWidth, behavior: 'smooth' });
}, 4500);
API.initialize().then(async () => {
  if (!TB.includes(U.tb)) {
    U.tb = 0;
    U.mode = 'delivery';
    U.land = 0;
  } else if (U.tb) {
    U.mode = 'dine_in';
    U.land = 1;
  }
  await refreshCustomerRequests();
  U.showDeliveryForm = U.deliveryRequests.length === 0;
  U.showCateringForm = U.cateringInquiries.length === 0;
  render(1);
}).catch((error) => toast(error.message));
setInterval(async () => {
  if (document.hidden || /INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName)) return;
  try {
    await API.load();
    await refreshCustomerRequests();
    draw();
  } catch (error) {
    toast(error.message);
  }
}, 4000);
