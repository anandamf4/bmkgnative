import json
import re
from pathlib import Path

sql_path = Path('data/wilayah.sql')
json_path = Path('data/wilayah-jambi.json')
backup_path = json_path.with_suffix('.json.bak')

text = sql_path.read_text(encoding='utf-8')
# extract all tuples from SQL insert values
pairs = re.findall(r"\('([^']*)','([^']*)'\)", text)

jambi_codes = {code: name for code, name in pairs if code.startswith('15.') or code == '15'}
print(f'Found {len(jambi_codes)} Jambi rows in SQL')

adm4_by_kec = {}
for code in sorted(jambi_codes):
    if code.count('.') == 3:
        parent = '.'.join(code.split('.')[:3])
        adm4_by_kec.setdefault(parent, []).append(code)

print(f'Found {len(adm4_by_kec)} kecamatan with adm4 children')

old_json = json.loads(json_path.read_text(encoding='utf-8'))
updated = 0
missing = 0
for province in old_json:
    for kab in province.get('kabupaten', []):
        for kec in kab.get('kecamatan', []):
            kode = kec.get('kode', '')
            if kode in adm4_by_kec:
                new_list = adm4_by_kec[kode]
                kec['adm4'] = new_list
                updated += 1
            else:
                missing += 1

backup_path.write_text(json_path.read_text(encoding='utf-8'), encoding='utf-8')
json_path.write_text(json.dumps(old_json, indent=2, ensure_ascii=False), encoding='utf-8')
print(f'Updated adm4 for {updated} kecamatan; {missing} kecamatan had no adm4 data.')
