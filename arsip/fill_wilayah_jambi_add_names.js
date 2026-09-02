const fs = require('fs');
const path = require('path');

const sqlPath = path.join(__dirname, 'data', 'wilayah.sql');
const jsonPath = path.join(__dirname, 'data', 'wilayah-jambi.json');
const backupPath = path.join(__dirname, 'data', 'wilayah-jambi.add-names.bak.json');

const sql = fs.readFileSync(sqlPath, 'utf8');
const json = JSON.parse(fs.readFileSync(jsonPath, 'utf8'));

const regex = /\(\s*'([^']*)'\s*,\s*'((?:[^']|'')*)'\s*\)/g;
let match;
const rows = [];
while ((match = regex.exec(sql)) !== null) {
  rows.push({ code: match[1], name: match[2].replace(/''/g, "'") });
}

const jambiAdm4 = new Map();
for (const row of rows) {
  if (row.code.startsWith('15.') && row.code.split('.').length === 4) {
    const parent = row.code.split('.').slice(0, 3).join('.');
    if (!jambiAdm4.has(parent)) jambiAdm4.set(parent, []);
    jambiAdm4.get(parent).push({ kode: row.code, nama: row.name });
  }
}
for (const list of jambiAdm4.values()) {
  list.sort((a, b) => a.kode.localeCompare(b.kode, 'en', { numeric: true }));
}

fs.copyFileSync(jsonPath, backupPath);

let total = 0;
let changed = 0;
let missing = 0;

for (const province of json) {
  for (const kab of province.kabupaten || []) {
    for (const kec of kab.kecamatan || []) {
      total += 1;
      const newAdm4 = jambiAdm4.get(kec.kode) || [];
      const existing = Array.isArray(kec.adm4) ? kec.adm4 : [];
      const needsUpdate = existing.length !== newAdm4.length || existing.some((item, idx) => {
        if (typeof item === 'string') {
          return true;
        }
        return item.kode !== newAdm4[idx]?.kode || item.nama !== newAdm4[idx]?.nama;
      });
      if (needsUpdate) {
        kec.adm4 = newAdm4;
        changed += 1;
      }
      if (!newAdm4.length) {
        missing += 1;
      }
    }
  }
}

fs.writeFileSync(jsonPath, JSON.stringify(json, null, 2), 'utf8');
console.log(`Processed ${total} kecamatan.`);
console.log(`Changed ${changed} kecamatan adm4 format.`);
console.log(`Missing adm4 for ${missing} kecamatan.`);
console.log(`Backup saved at ${backupPath}`);
