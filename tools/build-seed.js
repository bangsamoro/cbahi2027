// Writes database/standards.json from the DATA object in index.html.
// api.php uses that file once, to fill the codes table on first run
// (or to add the new standard fields when upgrading an older database).
// After that, standards are managed from Manage links > Standards.
// Usage: node tools/build-seed.js
const fs = require('fs');
const path = require('path');

const root = path.join(__dirname, '..');
const html = fs.readFileSync(path.join(root, 'index.html'), 'utf8');
const m = html.match(/^let DATA = (\[.*\]);$/m) || html.match(/^const DATA = (\[.*\]);$/m);
if (!m) throw new Error('DATA not found in index.html');
const DATA = JSON.parse(m[1]);

const out = [];
for (const d of DATA) {
  out.push({ code: d.c, parent: null, title: d.t, statement: d.s || null, area: d.a, esr: d.e ? 1 : 0, ld: d.ld ? 1 : 0 });
  for (const u of d.u) {
    out.push({
      code: u.c, parent: d.c, title: u.t, statement: null, area: d.a, esr: 0, ld: d.ld ? 1 : 0,
      activity: u.ac || null, shared_by: u.sh || null,
      result: u.r === undefined ? null : String(u.r), comment: u.m || null,
      docs: u.d && u.d.length ? u.d : null,
    });
  }
}
fs.writeFileSync(path.join(root, 'database', 'standards.json'), JSON.stringify(out, null, 1) + '\n');
console.log(`Wrote database/standards.json: ${out.length} codes.`);
