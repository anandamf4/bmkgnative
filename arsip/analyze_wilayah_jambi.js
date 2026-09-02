const fs = require('fs');
const path = require('path');
const sqlPath = path.join(__dirname, 'data', 'wilayah.sql');
const sql = fs.readFileSync(sqlPath, 'utf8');
const regex = /\(\s*'([^']*)'\s*,\s*'((?:[^']|'')*)'\s*\)/g;
let match;
const rows = [];
while ((match = regex.exec(sql)) !== null) {
  rows.push({ code: match[1], name: match[2].replace(/''/g, "'") });
}
console.log('rows total', rows.length);
const parents = ['15.01.03','15.01.10','15.01.12','15.01.13','15.01.14'];
for (const parent of parents) {
  const children = rows.filter(r => r.code.startsWith(parent + '.'));
  console.log(parent, children.length, children.slice(0,10).map(r => r.code));
}
const jambiRows = rows.filter(r => r.code === '15' || r.code.startsWith('15.'));
console.log('jambi rows', jambiRows.length);
const adm4ByKec = new Map();
for (const row of jambiRows) {
  if (row.code.split('.').length === 4) {
    const parent = row.code.split('.').slice(0,3).join('.');
    if (!adm4ByKec.has(parent)) adm4ByKec.set(parent, []);
    adm4ByKec.get(parent).push(row.code);
  }
}
for (const parent of parents) {
  const arr = adm4ByKec.get(parent) || [];
  console.log('map', parent, arr.length, arr.slice(0,10));
}
