const fs = require('fs');
const path = require('path');
const json = JSON.parse(fs.readFileSync(path.join(__dirname, 'data', 'wilayah-jambi.json'), 'utf8'));
let missing = [];
for (const prov of json) {
  for (const kab of prov.kabupaten || []) {
    for (const kec of kab.kecamatan || []) {
      if (!Array.isArray(kec.adm4) || kec.adm4.length === 0) {
        missing.push({ kab: kab.nama, kec: kec.nama, kode: kec.kode });
      }
    }
  }
}
console.log(JSON.stringify(missing, null, 2));
console.log('total missing', missing.length);
