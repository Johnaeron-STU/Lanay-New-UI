const ROLE = 'owner';
const requestText = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
  '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
})[character]);
const requestMessages = (messages) =>
  messages?.length
    ? `<div class="col">${L(messages, ([sender, message, createdAt]) => `<div class="card tint"><b>${sender == 'owner' ? 'Restaurant' : 'Customer'} · ${requestText(createdAt)}</b><p>${requestText(message)}</p></div>`)}</div>`
    : '<p class="mut">No messages yet. Send the customer an update or question here.</p>';
const requestConversation = (type, id, messages) =>
  `<div class="card col request-conversation" data-request="${type}:${id}"><h4>Conversation · #${id}</h4>${requestMessages(messages)}<textarea maxlength="2000" data-message placeholder="Ask a question or send an update"></textarea><button class="btn" data-a="replyCustomerRequest" data-v="${type}:${id}">Send message</button></div>`;
const deliveryNext = { pending: 'confirmed', confirmed: 'preparing', preparing: 'out_for_delivery', ready: 'out_for_delivery', out_for_delivery: 'delivered' };
const deliveryLabels = {
  pending: 'Pending confirmation',
  confirmed: 'Confirmed',
  preparing: 'Preparing',
  ready: 'Ready for dispatch',
  out_for_delivery: 'Out for delivery',
  delivered: 'Delivered',
  declined: 'Declined',
};
const deliveryActionLabels = {
  confirmed: 'Confirm request',
  preparing: 'Start preparing',
  out_for_delivery: 'Mark out for delivery',
  delivered: 'Mark delivered',
};
const cateringStatuses = ['new', 'contacted', 'quoted', 'confirmed', 'declined'];
const cateringNoteValue = (value) => {
  const decoded = document.createElement('textarea');
  decoded.innerHTML = value || '';
  return decoded.value.replace(/[&<>"']/g, (character) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  })[character]);
};
const R = {
  owner: {
    n: 'Owner',
    d: 'Menu, stock and reports',
    e: 'store',
    nav: [
      ['reports', 'Reports', 'chart-line'],
      ['menu', 'Menu', 'book-open'],
      ['stock', 'Inventory', 'package'],
      ['staff', 'Staff', 'users'],
      ['deliv', 'Delivery', 'bike'],
      ['cater', 'Catering', 'party-popper'],
      ['fb', 'Feedback', 'star'],
      ['log', 'Activity log', 'history'],
      ['disc', 'Discount log', 'badge-percent'],
      ['qr', 'Table QR', 'qr-code'],
      ['set', 'Settings', 'settings'],
    ],
  },
};
const alerts = () => T.stock.filter((s) => s[2] <= s[3]).map((s) => `Low stock: ${s[0]}`);
const V = {
  'owner.reports': () => {
    const week = T.weekly || [],
      max = Math.max(1, ...week.map((row) => row[1])),
      d = week.map((row, i) => `${i ? 'L' : 'M'} ${week.length < 2 ? 300 : i * (600 / (week.length - 1))} ${185 - (row[1] / max) * 150}`).join(' '),
      best = (T.best || []).map(([id, quantity]) => [M(id), quantity]).filter(([m]) => m);
    const rating = S.fb.length ? (S.fb.reduce((a, f) => a + f[1], 0) / S.fb.length).toFixed(1) : '—';
    return `<div class="grid stag">${stat('Sales', Math.round(T.sales), '₱')}${stat('Orders', S.orders.length)}${stat('Guest rating', rating)}</div>
<div class="two"><div class="card rise"><h3>Sales this week</h3>${week.length ? `<svg viewBox="0 0 600 200" style="width:100%"><path class="draw" d="${d}" fill="none" stroke="var(--ac)" stroke-width="4" stroke-linecap="round"/></svg><div class="row sp mut">${L(week, ([day, amount]) => `<span title="${P(amount)}">${day.slice(5)}</span>`)}</div>` : '<p class="mut">No sales recorded in the last seven days.</p>'}</div><div class="card col rise"><h3>Best sellers</h3>${best.length ? L(best, ([m, n]) => `<div><div class="row sp"><span>${ico(m.e)} ${m.n}</span><b>${n}</b></div><div class="bar"><i style="width:${(n / best[0][1]) * 100}%"></i></div></div>`) : '<p class="mut">No paid orders yet.</p>'}</div></div>`;
  },
  'owner.menu': () =>
    tbl(
      ['Item', 'Category', 'Price', 'On sale'],
      MENU.map((m) => [
        ico(m.e) + ' ' + m.n,
        m.c,
        `<input style="width:100px" type="number" value="${m.p}" onchange="A.price(${m.id},this.value)">`,
        `<button class="sw ${m.on ? 'on' : ''}" data-a="tog" data-v="${m.id}"></button>`,
      ])
    ) +
    `<div class="card row rise" style="flex-wrap:wrap"><input id="mn" placeholder="New item name" style="flex:2"><input id="mp" type="number" min="0" step=".01" placeholder="Price" style="flex:1"><select id="mc" style="flex:1">${L(CATS, (c) => `<option>${c}</option>`)}</select><button class="btn" data-a="addm">Add item</button></div>`,
  'owner.stock': () =>
    `<div class="two"><div class="col stag">${L(T.stock, (s) => `<div class="card"><div class="row sp"><b>${s[0]}</b>${s[2] <= s[3] ? chip('Low', 'bad') : chip('OK', 'ok')}</div><div class="mut">${s[2]} ${s[1]} in stock</div><div class="row sp"><label class="mut">Low-stock threshold (${s[1]})</label><input style="width:100px" type="number" min="0" step="any" value="${s[3]}" onchange="A.minstock(${s[4]},this.value)"></div><div class="bar" style="margin-top:8px"><i style="width:${Math.min(100, (s[2] / Math.max(1, s[3] * 2)) * 100)}%"></i></div></div>`)}</div><div class="col"><div class="card col rise"><h3>Add stock</h3><select id="si">${L(T.stock, (s) => `<option>${s[0]}</option>`)}</select><input id="sa" type="number" min="0.001" step="any" placeholder="Amount"><button class="btn" data-a="addst">Save to stock</button></div><div class="card col rise"><h3>Map a menu recipe</h3><p class="mut">Orders deduct configured ingredient quantities when submitted.</p><select id="ri">${L(MENU, (m) => `<option value="${m.id}">${m.n}</option>`)}</select><select id="rs">${L(T.stock, (s) => `<option>${s[0]}</option>`)}</select><input id="rq" type="number" min="0.001" step="any" placeholder="Quantity per menu item"><button class="btn" data-a="recipe">Save recipe</button></div></div></div>`,
  'owner.staff': () =>
    tbl(
      ['Name', 'Role', 'Status'],
      T.staff.map((s) => [s[0], s[1], chip('Active', 'ok')])
    ) +
    `<div class="card row rise" style="flex-wrap:wrap"><input id="sn" placeholder="Name" style="flex:1"><input id="se" type="email" placeholder="Email" style="flex:1"><input id="spw" type="password" minlength="12" placeholder="Temporary password (12+ chars)" style="flex:1"><select id="sr" style="flex:1"><option value="waiter">Waiter</option><option value="kitchen">Kitchen</option><option value="cashier">Cashier</option><option value="owner">Owner</option></select><button class="btn" data-a="addstaff">Create account</button></div>`,
  'owner.deliv': () =>
    `<h3>Customer delivery requests</h3>${T.deliveryRequests?.length
      ? tbl(['Request', 'Contact', 'Address', 'Requested items', 'Status', 'Action'], T.deliveryRequests.map((request) => [
          '#' + request[0],
          `${request[1]}<br>${request[2]}`,
          request[3],
          request[4].map((item) => `${item.quantity}× ${item.name}`).join('<br>'),
          chip(deliveryLabels[request[5]] || request[5], ['delivered'].includes(request[5]) ? 'ok' : request[5] == 'declined' ? 'bad' : 'warn'),
          `${deliveryNext[request[5]] ? `<button class="btn g" data-a="deliveryRequestStatus" data-v="${request[0]}">${deliveryActionLabels[deliveryNext[request[5]]]}</button>` : ''}${['pending', 'confirmed', 'preparing', 'ready'].includes(request[5]) ? `<button class="btn g" data-a="declineDelivery" data-v="${request[0]}">Decline</button>` : ''}` || '—',
        ]))
      : '<p class="mut">No customer delivery requests yet.</p>'}<p class="mut">Confirm availability and coordinate any fee or payment directly with the customer. This queue does not calculate fees or collect payment.</p>${L(T.deliveryRequests || [], (request) => requestConversation('delivery', request[0], request[7]))}`,
  'owner.cater': () =>
    `<h3>Customer catering inquiries</h3>${T.cateringInquiries?.length
      ? tbl(['Inquiry', 'Source', 'Contact', 'Event date', 'Guests', 'Requested menu', 'Requirements', 'Status', 'Follow-up notes', 'Action'], T.cateringInquiries.map((inquiry) => [
          '#' + inquiry[0],
          chip(inquiry[8] == 'staff' ? 'Staff' : 'Online', inquiry[8] == 'staff' ? 'info' : 'ok'),
          `${inquiry[1]}<br>${inquiry[2]}`,
          inquiry[3],
          inquiry[4],
          (inquiry[10] || []).map(([name, quantity]) => `${quantity}× ${name}`).join('<br>'),
          inquiry[5],
          chip(inquiry[6] == 'new' ? 'New / Pending' : inquiry[6] == 'completed' ? 'Completed (legacy)' : inquiry[6], inquiry[6] == 'declined' ? 'bad' : 'info'),
          `<textarea id="cateringNotes${inquiry[0]}" maxlength="3000" rows="2" placeholder="Follow-up notes">${cateringNoteValue(inquiry[9])}</textarea>`,
          `<select id="cateringStatus${inquiry[0]}">${L(cateringStatuses, (status) => `<option value="${status}" ${status == inquiry[6] ? 'selected' : ''}>${status == 'new' ? 'New / Pending' : status[0].toUpperCase() + status.slice(1)}</option>`)}${inquiry[6] == 'completed' ? '<option value="completed" selected>Completed (legacy)</option>' : ''}</select><button class="btn g" data-a="saveCateringInquiry" data-v="${inquiry[0]}">Save</button>`,
        ]))
      : '<p class="mut">No customer catering inquiries yet.</p>'}<p class="mut">Online quote applications and staff-entered leads share this queue. Confirmed is a staff coordination status only; no booking or payment is created automatically.</p>${L((T.cateringInquiries || []).filter((inquiry) => inquiry[8] == 'online'), (inquiry) => requestConversation('catering', inquiry[0], inquiry[11]))}<h3>Add a staff inquiry</h3><div class="card col rise"><div class="row" style="flex-wrap:wrap"><input id="ccname" maxlength="120" placeholder="Contact name" required><input id="ccphone" maxlength="30" type="tel" placeholder="Phone number" required><input id="ccdate" type="date" min="${new Date().toISOString().slice(0, 10)}" required><input id="ccguests" type="number" min="1" max="10000" step="1" placeholder="Guest count" required></div><h4>Requested menu items</h4><div class="grid stag">${L(MENU.filter((item) => item.on), (item) => `<div class="card row sp"><label><input type="checkbox" data-cater-item value="${item.id}"> ${item.n}</label><input style="width:90px" type="number" min="1" max="10000" value="1" data-cater-qty="${item.id}"></div>`)}</div><textarea id="ccrequirements" maxlength="3000" placeholder="Event requirements" required></textarea><textarea id="ccnotes" maxlength="3000" placeholder="Follow-up notes (optional)"></textarea><button class="btn" data-a="addcater">Add to inquiry queue</button></div>`,
  'owner.fb': () =>
    `<div class="grid stag">${L(S.fb, (f) => `<div class="card tint col"><div class="row sp"><b>${f[0]}</b><span class="gold">${L([1, 2, 3, 4, 5], (k) => ico('star', k <= f[1] ? 'fill' : ''))}</span></div><div class="mut">${f[2]}</div></div>`)}</div>`,
  'owner.log': () =>
    T.log.length
      ? tbl(['Time', 'Who', 'What'], T.log)
      : empty('history', 'No activity yet', 'Voids, price changes and sign-ins appear here.'),
  'owner.disc': () =>
    T.disc.length
      ? tbl(['Time', 'Order', 'Type', 'Name on ID', 'ID number'], T.disc)
      : empty(
          'badge-percent',
          'No discounts yet',
          'Senior and PWD discounts from the cashier show here.'
        ),
  'owner.qr': () =>
    (/^(localhost|127\.|192\.168\.)|^$/.test(location.hostname) ? '<p class="mut rise">These codes point at this computer. Open this page from your real website address before printing them.</p>' : '') +
    `<div class="grid stag">${L(TB, (n) => `<div class="card hov" style="text-align:center">${qr(n)}<b>Table ${n}</b><div class="mut" style="word-break:break-all">${qrUrl(n)}</div><a class="btn g w" style="margin-top:8px;display:block" href="${qrUrl(n)}" target="_blank" rel="noopener">Open customer page</a></div>`)}</div>`,
  'owner.set': () =>
    `<div class="card col rise" style="max-width:520px">${L(
      [
        ['vat', 'Prices include VAT'],
        ['sound', 'Sound when a new order arrives'],
        ['backup', 'Daily backup'],
        ['qr', 'Allow customers to order from QR'],
      ],
      ([k, l]) =>
        `<div class="row sp"><span>${l}</span><button class="sw ${S.set[k] ? 'on' : ''}" data-a="set" data-v="${k}"></button></div>`
    )}</div>`,
};
const A = {
  ...A_COMMON,
  tog: async (id) => {
    const m = M(id);
    try {
      await API.action('menu-update', { id: +id, available: !m.on });
      await API.load();
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  price: async (id, value) => {
    const price = Number.parseFloat(value);
    if (!Number.isFinite(price) || price < 0) return toast('Enter a valid price');
    try {
      await API.action('menu-update', { id: +id, price });
      await API.load();
      render();
      toast('Price saved');
    } catch (error) {
      toast(error.message);
    }
  },
  addm: async () => {
    const n = $('#mn').value,
      p = +$('#mp').value;
    if (!n.trim() || !Number.isFinite(p) || p < 0) return toast('Enter a name and valid price');
    try {
      await API.action('menu-create', { name: n, price: p, category: $('#mc').value });
      await API.load();
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  addst: async () => {
    const amount = Number.parseFloat($('#sa').value);
    if (!Number.isFinite(amount) || amount <= 0) return toast('Enter a valid amount');
    try {
      await API.action('stock-add', { stock: $('#si').value, amount });
      await API.load();
      render();
      toast('Stock saved');
    } catch (error) {
      toast(error.message);
    }
  },
  recipe: async () => {
    const quantity = Number.parseFloat($('#rq').value);
    if (!Number.isFinite(quantity) || quantity <= 0) return toast('Enter a valid recipe quantity');
    try {
      await API.action('recipe-set', { menuItemId: +$('#ri').value, stock: $('#rs').value, quantity });
      toast('Recipe saved');
    } catch (error) {
      toast(error.message);
    }
  },
  minstock: async (id, value) => {
    const minimum = Number.parseFloat(value);
    if (!Number.isFinite(minimum) || minimum < 0) return toast('Enter a valid minimum quantity');
    try {
      await API.action('stock-minimum', { id: +id, minimum });
      await API.load();
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  addstaff: async () => {
    try {
      await API.action('staff-create', {
        name: $('#sn').value,
        email: $('#se').value,
        password: $('#spw').value,
        role: $('#sr').value,
      });
      await API.load();
      render();
      toast('Staff account created');
    } catch (error) {
      toast(error.message);
    }
  },
  deliveryRequestStatus: async (id) => {
    const request = T.deliveryRequests?.find((row) => row[0] == id);
    const next = deliveryNext[request?.[5]];
    if (!next) return toast('This delivery request is already closed');
    await A.updateDeliveryRequestStatus(id, next);
  },
  declineDelivery: async (id) => A.updateDeliveryRequestStatus(id, 'declined'),
  updateDeliveryRequestStatus: async (id, status) => {
    try {
      await API.action('delivery-request-status', { id: +id, status });
      await API.load();
      render();
      toast('Delivery request updated');
    } catch (error) {
      toast(error.message);
    }
  },
  saveCateringInquiry: async (id) => {
    try {
      await API.action('catering-inquiry-update', {
        id: +id,
        status: $(`#cateringStatus${id}`).value,
        followUpNotes: $(`#cateringNotes${id}`).value,
      });
      await API.load();
      render();
      toast('Catering inquiry updated');
    } catch (error) {
      toast(error.message);
    }
  },
  replyCustomerRequest: async (request) => {
    const [type, id] = request.split(':');
    const panel = document.querySelector(`[data-request="${type}:${id}"]`);
    const message = panel?.querySelector('[data-message]')?.value.trim();
    if (!message) return toast('Write a message first');
    try {
      await API.action('customer-request-message', { type, id: +id, message });
      await API.load();
      render();
      toast('Message sent to customer');
    } catch (error) {
      toast(error.message);
    }
  },
  addcater: async () => {
    try {
      const items = $$('[data-cater-item]:checked').map((checkbox) => ({
        id: +checkbox.value,
        quantity: +$(`[data-cater-qty="${checkbox.value}"]`).value,
      }));
      if (!items.length) return toast('Select at least one menu item');
      await API.action('catering-create', {
        name: $('#ccname').value,
        phone: $('#ccphone').value,
        eventDate: $('#ccdate').value,
        guestCount: $('#ccguests').value,
        items,
        requirements: $('#ccrequirements').value,
        followUpNotes: $('#ccnotes').value,
      });
      await API.load();
      render();
      toast('Catering inquiry added');
    } catch (error) {
      toast(error.message);
    }
  },
  set: async (k) => {
    try {
      await API.action('setting', { key: k, value: S.set[k] ? 0 : 1 });
      await API.load();
      render();
    } catch (error) {
      toast(error.message);
    }
  },
};
boot();
