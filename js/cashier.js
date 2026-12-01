const ROLE = 'cashier';
const R = {
  cashier: {
    n: 'Cashier',
    d: 'Bills and payments',
    e: 'wallet',
    nav: [
      ['bills', 'Orders and billing', 'receipt'],
      ['shift', 'Close shift', 'lock'],
    ],
  },
};
const alerts = () => S.bill.map((t) => `Table ${t} asked for the bill`);
const bill = (o) => {
  const d = U.d || 'None',
    sub = sum(o),
    due = sub * (d == 'None' ? 1 : 0.8),
    m = U.m || 'Cash';
  return `<div class="card col rise" style="align-self:start"><h3>Bill, Table ${o.tb}</h3>${L(o.it, ([i, q]) => `<div class="row sp"><span>${q}× ${M(i).n}</span><span>${P(M(i).p * q)}</span></div>`)}<div class="row sp"><span class="mut">Subtotal</span><span>${P(sub)}</span></div>${tabs(
    'disc',
    d,
    ['None', 'Senior', 'PWD'].map((x) => [x, x])
  )}${d != 'None' ? `<input placeholder="Name on ID" value="${U.nm || ''}" oninput="U.nm=this.value"><input placeholder="ID number" value="${U.id || ''}" oninput="U.id=this.value"><div class="row sp"><span class="mut">${d} discount, 20%</span><span>−${P(sub - due)}</span></div>` : ''}<div class="row sp"><b>Total due</b><b class="big" style="font-size:22px">${P(due)}</b></div>${tabs(
    'meth',
    m,
    ['Cash', 'GCash', 'Card'].map((x) => [x, x])
  )}${m == 'Cash' ? `<input type="number" placeholder="Cash received" value="${U.r || ''}" oninput="U.r=+this.value;$('#chg').textContent=P(Math.max(0,this.value-${due}))"><div class="row">${L([500, 1000, 2000], (n) => `<button class="pill" data-a="quick" data-v="${n}">${n}</button>`)}</div><div class="row sp"><span class="mut">Change due</span><b id="chg">${P(Math.max(0, (U.r || 0) - due))}</b></div>` : ''}<button class="btn w" data-a="pay">Process payment</button></div>`;
};
const receipt = (o, due, m, change) =>
  `<div class="col" style="text-align:center"><img class="brand" style="width:96px;height:96px" src="${LOGO}" alt="Lanay Restaurant"><div class="mut">Receipt #${o.id}, Table ${o.tb}</div><div class="col" style="text-align:left">${L(o.it, ([i, q, , snapshot]) => `<div class="row sp"><span>${q}× ${snapshot?.n || M(i)?.n || 'Menu item'}</span><span>${P((snapshot?.p ?? M(i)?.p ?? 0) * q)}</span></div>`)}</div><div class="row sp"><b>Total</b><b>${P(due)}</b></div><div class="row sp"><span>${m}</span><span>${m == 'Cash' ? 'Change ' + P(change) : 'Paid'}</span></div><p class="mut">Thank you for dining with us!</p><button class="btn w" onclick="print()">Print receipt</button><button class="btn g w" onclick="shut()">Done</button></div>`;
const orderRow = (o, refunds) =>
  refunds
    ? `<div class="card row sp"><div><b>#${o.id}, Table ${o.tb}</b><div class="mut">${lines(o)}</div><b>${P(sum(o))}</b></div>${o.st == 'paid' ? `<button class="btn g" data-a="refund" data-v="${o.id}">Refund</button>` : chip('Refunded', 'bad')}</div>`
    : `<div class="row"><button class="card hov row sp" data-a="sel" data-v="${o.id}" ${o.st == 'served' ? '' : 'disabled style="opacity:.6;cursor:default"'}><div><b>#${o.id}, Table ${o.tb}</b><div class="mut">${lines(o)}</div></div><div style="text-align:right"><b>${P(sum(o))}</b><br>${S.bill.includes(o.tb) ? chip('Asked for bill', 'bad') : o.st == 'served' ? chip('Ready to pay', 'ok') : chip('In progress', 'warn')}</div></button>${!['paid', 'cancelled', 'refunded'].includes(o.st) ? `<button class="btn g" data-a="void" data-v="${o.id}">Void</button>` : ''}</div>`;

const V = {
  'cashier.bills': () => {
    const f = U.f || 'all',
      refunds = f == 'refund',
      os = refunds
        ? S.orders.filter((o) => ['paid', 'refunded'].includes(o.st))
        : live().filter((o) => f == 'all' || (f == 'pay' ? o.st == 'served' : o.st != 'served')),
      o = S.orders.find((x) => x.id == U.pay);
    return `<div class="two ${o ? 'rev' : ''}"><div class="col">${tabs('f', f, [
      ['all', 'All'],
      ['pay', 'Awaiting payment'],
      ['wip', 'In progress'],
      ['refund', 'Refunds'],
    ])}<input class="rise" placeholder="Search order or table" oninput="$$('.rows>*').forEach(c=>c.hidden=!c.textContent.toLowerCase().includes(this.value.toLowerCase()))"><div class="col stag rows">${os.length ? L(os, (x) => orderRow(x, refunds)) : '<div class="card">No orders.</div>'}</div></div>${!refunds && o ? bill(o) : empty(refunds ? 'rotate-ccw' : 'receipt', refunds ? 'Refunds' : 'Pick an order', refunds ? 'Completed payments appear here.' : 'Only served orders can be paid.')}</div>`;
  },
  'cashier.shift': () => {
    const opening = 1000,
      ex = opening + (T.shiftCash || 0);
    return `<div class="card col rise" style="max-width:480px"><h3>Count the cash</h3><div class="row sp"><span class="mut">Opening float</span><b>${P(opening)}</b></div><div class="row sp"><span class="mut">Cash payments since last close</span><b>${P(T.shiftCash || 0)}</b></div><div class="row sp"><span class="mut">Expected in drawer</span><b>${P(ex)}</b></div><input type="number" placeholder="Cash counted" oninput="$('#df').textContent=this.value?(this.value>=${ex}?'Over ':'Short ')+P(Math.abs(this.value-${ex})):'-'"><div class="row sp"><span class="mut">Difference</span><b id="df">-</b></div><button class="btn" data-a="shift">Close shift</button></div>`;
  },
};
const A = {
  ...A_COMMON,
  f: (v) => {
    U.f = v;
    if (v == 'refund') U.pay = 0;
    render();
  },
  sel: (id) => {
    Object.assign(U, { pay: +id, d: 'None', m: 'Cash', r: 0, nm: '', id: '' });
    render();
  },
  disc: (v) => {
    U.d = v;
    render();
  },
  meth: (v) => {
    U.m = v;
    render();
  },
  quick: (v) => {
    U.r = +v;
    render();
  },
  pay: async () => {
    const o = S.orders.find((o) => o.id == U.pay),
      d = U.d,
      m = U.m,
      due = sum(o) * (d == 'None' ? 1 : 0.8);
    if (d != 'None' && !(U.nm && U.id)) return toast('Enter the name and ID number');
    if (m == 'Cash' && (U.r || 0) < due) return toast('Cash received is less than the total');
    try {
      const result = await API.action('payment', {
        orderId: o.id,
        method: m.toLowerCase(),
        discountType: d.toLowerCase(),
        customerName: U.nm || '',
        idNumber: U.id || '',
        tendered: m == 'Cash' ? U.r || 0 : due,
      });
      await API.load();
      modal(receipt(o, result.due, m, result.change));
      U.pay = 0;
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  refund: async (id) => {
    try {
      await API.action('refund', { orderId: +id });
      await API.load();
      toast('Refund recorded');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  void: async (id) => {
    if (!confirm(`Void unpaid order #${id}?`)) return;
    try {
      await API.action('void', { orderId: +id });
      await API.load();
      toast('Order voided');
      render();
    } catch (error) {
      toast(error.message);
    }
  },
  shift: async () => {
    const counted = Number.parseFloat($('.page input[type="number"]')?.value || '');
    if (!Number.isFinite(counted) || counted < 0) return toast('Enter the counted cash');
    try {
      const result = await API.action('shift-close', { openingFloat: 1000, countedCash: counted });
      await API.load();
      toast(`Shift closed. Difference: ${P(result.difference)}`);
      render();
    } catch (error) {
      toast(error.message);
    }
  },
};
boot();
