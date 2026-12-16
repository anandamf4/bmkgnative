# Pakai: python3 tests/uji-parameter.py http://10.21.224.52  (semua baris harus "ok", jumlah ditandai 0)
# Meniru pemeriksaan "Path Traversal" ZAP: isi parameter dengan nama halaman, bandingkan dengan nilai acak
import urllib.request, urllib.parse, urllib.error, sys, re, http.cookiejar
B = sys.argv[1].rstrip("/") if len(sys.argv) > 1 else "http://127.0.0.1:8080"


def get(url, data=None, op=None):
    op = op or urllib.request.build_opener()
    try:
        r = op.open(urllib.request.Request(url, data=data), timeout=20); return r.status, r.read()
    except urllib.error.HTTPError as e: return e.code, e.read()
norm = lambda b: re.sub(rb'csrf_token" value="[a-f0-9]+"|nonce="[^"]*"', b'', b)
tests = [  # (path, parameter, nilai asli)
 ("/permintaan-data","tab","cek-tiket"), ("/permintaan-data","success","1"),
 ("/hotspot","jam","pagi"), ("/hotspot","tanggal_mulai","2026-12-01"), ("/hotspot","tanggal_selesai","2026-12-01"),
 ("/prakiraan-kecamatan","adm2","15.05"), ("/prakiraan-kecamatan","day","0"),
 ("/berita","cari","a"), ("/buletin","cari","a"), ("/kegiatan-terkini","cari","a"),
 ("/permintaan-data/file","inline","1"), ("/api/bmkg-bandara.php","icao","WIJJ"),
 ("/api/bmkg-pm25.php","file","jm3_xml"), ("/api/bmkg-cuaca.php","level","kabupaten"), ("/api/present-weather.php","adm4","15.01.01.2001"),
]
flag = 0
for path, p, orig in tests:
    name = path.rstrip("/").split("/")[-1].replace(".php","")
    res = {}
    for label, v in [("asli", orig), ("nama", name), ("/nama", "/"+name), ("acak", "zq8x41kd")]:
        res[label] = get(f"{B}{path}?{p}={urllib.parse.quote(v)}")
    sa, sb = res["asli"], res["acak"]
    for label in ("nama", "/nama"):
        s, b = res[label]
        # ditandai bila halaman 200 dan isinya sama dengan nilai acak (parameter diabaikan) atau dengan nilai asli
        bad = s == 200 and (norm(b) == norm(sb[1]) or norm(b) == norm(sa[1])) and sb[0] == 200
        if bad: flag += 1
        print(("RENTAN " if bad else "ok     ") + f"{path}?{p}= {label:6} -> {s}  (asli {sa[0]}, acak {sb[0]})")
print("jumlah ditandai:", flag)

# --- POST (form publik) ---
print("--- POST")
cj = http.cookiejar.CookieJar(); op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
def token(path):
    s, b = get(B+path, op=op); return re.search(rb'name="csrf_token" value="([a-f0-9]+)"', b).group(1).decode()
def post(path, fields):
    data = urllib.parse.urlencode(fields).encode()
    return get(B+path, data=data, op=op)
forms = [
 ("/kritik-dan-saran", {"action":"create","jenis_kelamin":"Laki-laki","nama_lengkap":"Budi","email":"a@b.id","no_hp_wa":"081234567890","isi_masukan":"situs sudah bagus sekali"}),
 ("/permintaan-data", {"action":"check_ticket","ticket_no":"BMKG-JMB-010126-ABCD1234EFGH"}),
 ("/permintaan-data", {"action":"create","nama_lengkap":"Budi","instansi":"X","jabatan":"Y","alamat":"alamat lengkap","no_hp_wa":"081234567890","email":"a@b.id","kebutuhan_data":"data cuaca","periode_waktu":"2026","lokasi_wilayah":"Jambi"}),
]
for path, base in forms:
    name = path.strip("/")
    for p in list(base):
        if p in ("action","jenis_kelamin"): continue
        out = {}
        for label, v in [("nama", name), ("acak", "zq8x41kd")]:
            f = dict(base); f[p] = v; f["csrf_token"] = token(path); out[label] = post(path, f)
        s, b = out["nama"]; sa, sb = out["acak"]
        bad = s == 200 and norm(b) == norm(sb)
        if bad: flag += 1
        print(("RENTAN " if bad else "ok     ") + f"POST {path} {p}={name} -> {s} (acak {sa})")
print("jumlah ditandai total:", flag)
print("--- login")
cj2 = http.cookiejar.CookieJar(); op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj2))
for p in ("username","password"):
    out={}
    for label,v in [("nama","login"),("acak","zq8x41kd")]:
        f={"username":"uji-x","password":"salah-x"}; f[p]=v; f["csrf_token"]=token("/auth/login"); out[label]=post("/auth/login",f)
    print(f"login {p}=login -> {out['nama'][0]} (acak {out['acak'][0]})")
