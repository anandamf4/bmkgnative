const fs = require('fs');
const path = require('path');

const sqlPath = path.join(__dirname, 'data', 'wilayah.sql');
const jsonPath = path.join(__dirname, 'data', 'wilayah-jambi.json');
const backupPath = path.join(__dirname, 'data', 'wilayah-jambi.with-names.json.bak');

const sql = fs.readFileSync(sqlPath, 'utf8');
const json = JSON.parse(fs.readFileSync(jsonPath, 'utf8'));

const regex = /\(\s*'([^']*)'\s*,\s*'((?:[^']|'')*)'\s*\)/g;
let match;
const rows = [];
while ((match = regex.exec(sql)) !== null) {
  rows.push({ code: match[1], name: match[2].replace(/''/g, "'") });
}

const jambiRows = rows.filter(row => row.code === '15' || row.code.startsWith('15.'));
const adm4ByKec = new Map();
for (const row of jambiRows) {
  const parts = row.code.split('.');
  if (parts.length === 4) {
    const parent = parts.slice(0, 3).join('.');
    const list = adm4ByKec.get(parent) || [];
    list.push({ kode: row.code, nama: row.name });
    adm4ByKec.set(parent, list);
  }
}
for (const [k, list] of adm4ByKec.entries()) {
  list.sort((a, b) => a.kode.localeCompare(b.kode, 'en', { numeric: true }));
}

let totalKec = 0;
let updated = 0;
let missing = 0;
for (const province of json) {
  for (const kab of province.kabupaten || []) {
    for (const kec of kab.kecamatan || []) {
      totalKec += 1;
      const newAdm4 = adm4ByKec.get(kec.kode) || [];
      const existing = Array.isArray(kec.adm4) ? kec.adm4 : [];
      const oldCodes = existing.map(item => typeof item === 'string' ? item : item.kode);
      const newCodes = newAdm4.map(item => item.kode);
      const changed = oldCodes.length !== newCodes.length || oldCodes.some((code, idx) => code !== newCodes[idx]);
      if (changed) {
        kec.adm4 = newAdm4;
        updated += 1;
      }
      if (newAdm4.length === 0) {
        missing += 1;
      }
    }
  }
}

fs.copyFileSync(jsonPath, backupPath);
fs.writeFileSync(jsonPath, JSON.stringify(json, null, 2), 'utf8');
console.log(`Processed ${totalKec} kecamatan.`);
console.log(`Updated adm4 with desa names for ${updated} kecamatan.`);
console.log(`Kecamatan still missing adm4 data: ${missing}.`);
console.log(`Backup saved to ${backupPath}`);
