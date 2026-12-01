const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const appBaseFromScript = (origin, subdirectory = '') => {
  const appPath = subdirectory ? `/${subdirectory.replace(/^\/+|\/+$/g, '')}/` : '/';
  return new URL('../', new URL(`js/api-public.js`, `${origin}${appPath}`));
};

for (const subdirectory of ['', 'restaurant', '/nested/path/']) {
  const base = appBaseFromScript('https://lanay.example', subdirectory);
  const root = `/${subdirectory.replace(/^\/+|\/+$/g, '')}`;
  const expectedRoot = root === '/' ? '/' : `${root}/`;
  assert.equal(base.pathname, expectedRoot, `application base for ${subdirectory || 'domain root'}`);
  assert.equal(new URL('api.php', base).pathname, `${expectedRoot}api.php`);
  assert.equal(new URL('icons.svg', base).pathname, `${expectedRoot}icons.svg`);
  assert.equal(new URL('img/food.jpg', base).pathname, `${expectedRoot}img/food.jpg`);
  assert.equal(new URL('customer/index.html?table=4', base).pathname, `${expectedRoot}customer/index.html`);
}

const root = path.resolve(__dirname, '..');
const apiClient = fs.readFileSync(path.join(root, 'js', 'api-public.js'), 'utf8');
assert.match(apiClient, /new URL\('\.\.\/', document\.currentScript\.src\)/);
assert.match(apiClient, /new URL\('api\.php', APP_BASE\)/);
const protection = fs.readFileSync(path.join(root, '.htaccess'), 'utf8');
for (const protectedPath of ['database', 'tests', 'tools']) {
  assert.match(protection, new RegExp(protectedPath));
}
assert.ok(protection.includes('\\.env'));
assert.ok(protection.includes('config\\.php'));
assert.ok(protection.includes('setup\\.php'));
assert.ok(protection.includes('\\.(?:sql|sqlite|log)'));

for (const page of ['waiter.html', 'kitchen.html', 'cashier.html', 'owner.html', 'customer/index.html']) {
  const file = path.join(root, page);
  const html = fs.readFileSync(file, 'utf8').replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '');
  const refs = [...html.matchAll(/(?:src|href)=["']([^"']+)["']/gi)].map((match) => match[1]);
  for (const reference of refs) {
    if (/^(?:[a-z]+:|\/\/|#|data:)/i.test(reference)) continue;
    const relative = decodeURIComponent(reference.split(/[?#]/, 1)[0]);
    assert.ok(fs.existsSync(path.resolve(path.dirname(file), relative)), `${page} reference exists: ${reference}`);
  }
}

console.log('Deployment path and Apache protection checks passed.');
