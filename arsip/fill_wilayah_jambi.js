const fs = require('fs');
const path = require('path');

const sqlPath = path.join(__dirname, 'data', 'wilayah.sql');
const jsonPath = path.join(__dirname, 'data', 'wilayah-jambi.json');
const backupPath = path.join(__dirname, 'data', 'wilayah-jambi.json.bak');

const sql = fs.readFileSync(sqlPath, 'utf8');
const json = JSON.parse(fs.readFileSync(jsonPath, 'utf8'));

function unescapeSqlString(value) {
  return value.replace(/''/g, "'");
}

function parseSqlValues(text) {
  const rows = [];
  let i = 0;
  const len = text.length;
  while (i < len) {
    const open = text.indexOf("(\'", i);
    if (open === -1) break;
    i = open + 2;
    const fields = [];
    while (i < len) {
      if (text[i] !== "'") {
        break;
      }
      i++;
      let value = '';
      while (i < len) {
        if (text[i] === "'") {
          if (text[i + 1] === "'") {
            value += "'";
            i += 2;
            continue;
          }
          i++;
          break;
        }
        value += text[i];
        i++;
      }
      fields.push(value);
      while (i < len && /[\s,]/.test(text[i])) {
        if (text[i] === ')') break;
        i++;
      }
      if (text[i] === ')') {
        i++;
        break;
      }
      if (text[i] === ',') {
        i++;
        while (i < len && /\s/.test(text[i])) i++;
        continue;
      }
      if (text.slice(i, i + 2) === '),') {
        i += 2;
        break;
      }
    }
    if (fields.length >= 2) {
      rows.push({ code: fields[0], name: fields[1] });
    }
  }
  return rows;
}

const rows = parseSqlValues(sql);
const jambiRows = rows.filter(row => row.code === '15' || row.code.startsWith('15.'));
console.log(`SQL total rows found: ${rows.length}`);
console.log(`Jambi rows found: ${jambiRows.length}`);

const adm4ByKec = new Map();
for (const row of jambiRows) {
  const code = row.code;
  if (code.split('.').length === 4) {
    const parent = code.split('.').slice(0, 3).join('.');
    if (!adm4ByKec.has(parent)) adm4ByKec.set(parent, []);
    adm4ByKec.get(parent).push(code);
  }
}

for (const [k, v] of adm4ByKec.entries()) {
  v.sort((a, b) => a.localeCompare(b, 'en', { numeric: true }));
}

let updated = 0;
let missing = 0;
let totalKec = 0;

for (const province of json) {
  for (const kab of province.kabupaten || []) {
    for (const kec of kab.kecamatan || []) {
      totalKec++;
      const arr = adm4ByKec.get(kec.kode) || [];
      if (arr.length > 0) {
        if (!Array.isArray(kec.adm4) || kec.adm4.length !== arr.length || kec.adm4.some((v, idx) => v !== arr[idx])) {
          kec.adm4 = arr;
          updated++;
        }
      } else {
        if (!Array.isArray(kec.adm4) || kec.adm4.length !== 0) {
          kec.adm4 = [];
        }
        missing++;
      }
    }
  }
}

fs.copyFileSync(jsonPath, backupPath);
fs.writeFileSync(jsonPath, JSON.stringify(json, null, 2), 'utf8');
console.log(`Total kecamatan processed: ${totalKec}`);
console.log(`Updated kecamatan adm4: ${updated}`);
console.log(`Kecamatan without adm4 in SQL: ${missing}`);
console.log(`Backup saved: ${backupPath}`);
