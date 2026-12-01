const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

function element() { return { textContent: '', hidden: false, className: '', value: 0, dataset: {} }; }
const byId = Object.fromEntries(['refresh-status', 'metric-alert', 'service-alert', 'disk-mount', 'metric-time', 'service-time'].map(id => [id, element()]));
const cards = {};
for (const name of ['cpu', 'memory', 'disk']) {
  const children = { '.metric-value': element(), progress: element(), '.metric-label': element() };
  cards[name] = { className: '', querySelector: key => children[key], children };
}
const services = { apache: element(), mysql: element() };
const fields = ['memory_used_bytes', 'memory_total_bytes', 'memory_available_bytes', 'disk_used_bytes', 'disk_total_bytes', 'disk_free_bytes'].map(field => ({ ...element(), dataset: { field } }));
const document = {
  getElementById: id => byId[id],
  querySelector: selector => {
    const match = selector.match(/data-(metric|service)="(\w+)"/);
    return match[1] === 'metric' ? cards[match[2]] : services[match[2]];
  },
  querySelectorAll: () => fields,
};
const data = { database_error: false, metrics_stale: false, services_stale: false, warning: 80, critical: 90,
  metrics: { sampled_at: '2026-12-01 03:00:00', cpu_percent: '85.00', memory_percent: '20.00', disk_percent: '95.00',
    memory_used_bytes: 1024, memory_total_bytes: 5120, memory_available_bytes: 4096,
    disk_used_bytes: 950, disk_total_bytes: 1000, disk_free_bytes: 50, disk_mount: '/' },
  services: { sampled_at: '2026-12-01T03:00:00+00:00', services: { apache: { status: 'running' }, mysql: { status: 'stopped' } } } };
const timers = [];
let expired = false;
const context = { document, Intl, Date, Number, Object, AbortController, setTimeout: (fn, delay) => { const t = { fn, delay }; timers.push(t); return t; }, clearTimeout: t => { t.cleared = true; },
  fetch: async () => expired ? { status: 401, ok: false } : { status: 200, ok: true, json: async () => data } };
vm.runInNewContext(fs.readFileSync('server-monitor-test/public/assets/dashboard.js', 'utf8'), context);
setImmediate(() => {
  assert.equal(cards.cpu.className, 'metric-card warning');
  assert.equal(cards.cpu.children['.metric-value'].textContent, '85.0%');
  assert.equal(cards.disk.className, 'metric-card critical');
  assert.equal(services.mysql.textContent, '停止中');
  assert.equal(fields[0].textContent, '1.0 KiB');
  assert.equal(byId['metric-alert'].hidden, true);
  expired = true;
  const next = timers.find(t => t.delay === 5000 && !t.cleared);
  assert.ok(next); next.fn();
  setImmediate(() => {
    assert.match(byId['refresh-status'].textContent, /ログインし直して/);
    assert.equal(timers.filter(t => t.delay === 5000 && !t.cleared).length, 1);
    console.log('dashboard refresh tests passed');
  });
});
