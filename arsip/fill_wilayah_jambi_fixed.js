const fs = require('fs');
const path = require('path');

const sqlPath = path.join(__dirname, 'data', 'wilayah.sql');
const jsonPath = path.join(__dirname, 'data', 'wilayah-jambi.json');
const backupPath = path.join(__dirname, 'data', 'wilayah-jambi.json.bak');

const sql = fs.readFileSync(sqlPath, 'utf8');
const json = JSON.parse(fs.readFileSync(jsonPath, 'utf8'));

const rows = [];
const regex = /\(\s*'([^']*)'\s*,\s*'((?:[^']|'')*)'\s*\)/g;
let match;
while ((match = regex.exec(sql)) !== null) {
  const code = match[1];
  const name = match[2].replace(/''/g, "'");
  rows.push({ code, name });
}

const jambiRows = rows.filter(row => row.code === '15' || row.code.startsWith('15.'));
console.log(`Found ${rows.length} total SQL rows, ${jambiRows.length} Jambi rows.`);

const adm4ByKec = new Map();
for (const row of jambiRows) {
  const parts = row.code.split('.');
  if (parts.length === 4) {
    const parent = parts.slice(0, 3).join('.');
    if (!adm4ByKec.has(parent)) adm4ByKec.set(parent, []);
    adm4ByKec.get(parent).push(row.code);
  }
}

for (const [k, list] of adm4ByKec) {
  list.sort((a, b) => a.localeCompare(b, 'en', { numeric: true }));
}

let totalKec = 0;
let updated = 0;
let missing = 0;

for (const province of json) {
  for (const kab of province.kabupaten || []) {
    for (const kec of kab.kecamatan || []) {
      totalKec += 1;
      const newAdm4 = adm4ByKec.get(kec.kode) || [];
      if (!Array.isArray(kec.adm4) || kec.adm4.length !== newAdm4.length || kec.adm4.some((v, i) => v !== newAdm4[i])) {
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
console.log(`Updated adm4 arrays for ${updated} kecamatan.`);
console.log(`Missing adm4 for ${missing} kecamatan.`);
console.log(`Backup file created at ${backupPath}`);
