#!/bin/sh
# Pakai: sh tests/cek-keamanan.sh http://10.21.224.52
B=${1:?"http://10.21.224.52"}; J=$(mktemp); gagal=0
cek() { if [ "$2" = "$3" ]; then echo "OK    $1"; else echo "GAGAL $1 (harap $2, dapat $3)"; gagal=1; fi; }
token=$(curl -s -c "$J" -b "$J" "$B/kritik-dan-saran" | sed -n 's/.*name="csrf_token" value="\([a-f0-9]*\)".*/\1/p')
kirim() { curl -s -o /dev/null -w '%{http_code}' -b "$J" "$B/kritik-dan-saran" -d "csrf_token=$token" -d action=create \
  -d jenis_kelamin=Laki-laki -d nama_lengkap=Budi --data-urlencode "email=$1" -d no_hp_wa=081234567890 --data-urlencode "isi_masukan=uji coba keamanan"; }
cek "email berisi nama halaman ditolak" 400 "$(kirim kritik-dan-saran)"
cek "email path traversal ditolak" 400 "$(kirim ../../../../etc/passwd)"
a=$(curl -s "$B/prakiraan-kecamatan?adm2=15.05&nama=Muaro+Jambi+AND+1%3D1+--+" | cksum)
b=$(curl -s "$B/prakiraan-kecamatan?adm2=15.05&nama=Muaro+Jambi+AND+1%3D2+--+" | cksum)
cek "parameter nama tidak mengubah halaman" "$a" "$b"
cek "header CSP ada" 1 "$(curl -sI "$B/" | grep -ci '^content-security-policy:')"
cek "upload privat diblokir" 403 "$(curl -s -o /dev/null -w '%{http_code}' "$B/assets/uploads/permintaan-data/x.pdf")"
cek "login dibatasi" 429 "$(t=$(curl -s -c "$J" -b "$J" "$B/auth/login" | sed -n 's/.*name="csrf_token" value="\([a-f0-9]*\)".*/\1/p'); for i in 1 2 3 4 5 6; do curl -s -o /dev/null -w "%{http_code}\n" -b "$J" "$B/auth/login" -d "csrf_token=$t" -d username=uji-coba -d password=salah; done | tail -1)"
rm -f "$J"; exit $gagal
