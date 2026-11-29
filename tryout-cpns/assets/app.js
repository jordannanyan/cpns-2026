(() => {
"use strict";
const app = document.getElementById("app");
const CATS = ["TWK", "TIU", "TKP"];
const LETTERS = "ABCDE";
let SKD = null;          // aturan dari server
let SKB = null;          // aturan tryout SKB dari server
const jenisNama = (s) => s.jenis === "paket" ? "Paket " + s.paket_id : s.jenis === "skb" ? "Tryout SKB" : "Acak ulang";
let tick = null;         // interval timer ujian
let keyHandler = null;

/* ---------- util ---------- */
const $ = (tag, attrs = {}, ...kids) => {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v == null || v === false) continue;
    if (k === "class") el.className = v;
    else if (k.startsWith("on")) el.addEventListener(k.slice(2), v);
    else if (k === "text") el.textContent = v;
    else el.setAttribute(k, v === true ? "" : v);
  }
  for (const c of kids.flat()) if (c != null && c !== false) el.append(c.nodeType ? c : document.createTextNode(String(c)));
  return el;
};
// gambar soal figural (assets/soal/); nama file dari server hanya huruf/angka/_/-/.
const figure = (q) => q.gambar && /^[\w.-]+\.(png|svg)$/.test(q.gambar)
  ? $("figure", { class: "qimg" }, $("img", { src: "assets/soal/" + q.gambar, alt: "Gambar soal nomor " + q.no, loading: "lazy" }))
  : "";   // string kosong, bukan null: replaceChildren() mengubah null menjadi teks "null"
async function api(aksi, params = {}, body) {
  const qs = new URLSearchParams({ aksi, ...params });
  const res = await fetch("api.php?" + qs, body ? { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(body) } : {});
  let data = null;
  try { data = await res.json(); } catch { throw new Error("Server tidak memberi jawaban yang bisa dibaca (HTTP " + res.status + ")."); }
  if (!res.ok) { const e = new Error(data.error || "Terjadi kesalahan."); e.status = res.status; throw e; }
  return data;
}
const fmtTime = (s) => { s = Math.max(0, Math.round(s)); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
  return (h ? h + ":" + String(m).padStart(2, "0") : String(m).padStart(2, "0")) + ":" + String(x).padStart(2, "0"); };
const fmtDate = (s) => new Date(s.replace(" ", "T")).toLocaleString("id-ID", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });
const stop = () => { if (tick) { clearInterval(tick); tick = null; } keyHandler = null; };
const go = (hash) => { if (location.hash === hash) route(); else location.hash = hash; };
function showError(e) {
  stop();
  app.replaceChildren(header(), $("p", { class: "status err", style: "margin-top:16px" }, e.message),
    $("p", {}, $("button", { class: "btn", onclick: () => go("#beranda") }, "Kembali ke beranda")));
}
function header(extra) {
  return $("div", { class: "top" },
    $("div", { class: "brand" }, $("div", { class: "seal" }, "SKD"),
      $("div", {}, $("h1", {}, "Tryout SKD & SKB CPNS 2026"), $("p", {}, "Simulasi CAT BKN · MySQL lokal"))), extra || null);
}
function modal(title, text, actions) {
  const m = $("div", { class: "modal", role: "dialog", "aria-modal": "true", "aria-label": title },
    $("div", { class: "panel" }, $("h3", {}, title), $("p", { class: "note", style: "font-size:14px" }, text),
      $("div", { class: "row", style: "justify-content:flex-end;margin-top:14px" },
        ...actions.map(([label, cls, fn]) => $("button", { class: "btn " + (cls || ""), onclick: () => { m.remove(); fn && fn(); } }, label)))));
  document.body.append(m);
  const p = m.querySelector(".btn.primary"); if (p) p.focus();
}

/* ---------- beranda ---------- */
async function renderHome() {
  stop();
  const d = await api("beranda");
  SKD = d.skd; SKB = d.skb;
  app.replaceChildren(header());

  if (d.aktif) {
    app.append($("div", { class: "status", style: "margin-top:12px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center" },
      $("span", {}, "Ada ujian yang sedang berjalan (" + jenisNama(d.aktif) + "), sisa waktu " + fmtTime(d.aktif.sisa) + ". Waktunya tetap berjalan."),
      $("button", { class: "btn primary small", onclick: () => go("#ujian-" + d.aktif.id) }, "Lanjutkan ujian")));
  }

  // Paket tryout baru
  const belum = d.paket.filter(p => !p.dikerjakan).length;
  app.append($("div", { class: "section-h" }, $("h2", {}, "Paket tryout baru"),
    $("span", { class: "note" }, d.paket.length + " paket × 110 soal, tidak ada soal yang sama antarpaket · " + belum + " belum dikerjakan")));
  app.append($("div", { class: "packs" }, ...d.paket.map(p => {
    const done = p.dikerjakan > 0;
    return $("div", { class: "pack" + (done ? " done" : "") },
      $("div", { class: "row", style: "justify-content:space-between" }, $("h3", {}, p.nama),
        done ? $("span", { class: "pill " + (p.lulus_terakhir ? "lulus" : "gagal") }, p.lulus_terakhir ? "Lolos" : "Belum lolos") : $("span", { class: "pill" }, "Baru")),
      $("div", { class: "meta" }, done ? "Terakhir " + p.terakhir + " · terbaik " + p.terbaik + (p.dikerjakan > 1 ? " · " + p.dikerjakan + "×" : "") : "TWK 30 · TIU 35 · TKP 45"),
      $("div", { class: "row" },
        done ? $("button", { class: "btn small", onclick: () => go("#hasil-" + p.sesi_terakhir) }, "Hasil") : null,
        $("button", { class: "btn small " + (done ? "" : "primary"), onclick: () => go("#petunjuk-paket-" + p.id) }, done ? "Ulangi" : "Kerjakan")));
  })));

  // Tryout acak ulang
  const need = (pool) => CATS.map(k => $("span", { class: pool[k] >= SKD[k].jumlah ? "ok" : "no" }, k + " " + (pool[k] || 0) + "/" + SKD[k].jumlah));
  const okPernah = CATS.every(k => (d.pool_pernah[k] || 0) >= SKD[k].jumlah);
  app.append($("div", { class: "section-h" }, $("h2", {}, "Tryout acak ulang"), $("span", { class: "note" }, "110 soal · 100 menit · urutan soal dan opsi diacak lagi")));
  app.append($("div", { class: "random" },
    $("div", { class: "panel" },
      $("h3", {}, "Dari soal yang pernah dikerjakan"),
      $("p", { class: "note", style: "margin:0" }, "Mengulang soal dari paket yang sudah Anda kerjakan, dicampur dan diacak ulang. Cocok untuk mengecek apakah kesalahan lama sudah dipahami."),
      $("div", { class: "need" }, ...need(d.pool_pernah)),
      $("div", {}, $("button", { class: "btn primary", disabled: !okPernah, onclick: () => go("#petunjuk-acak-pernah") }, "Mulai acak ulang")),
      okPernah ? null : $("p", { class: "note", style: "margin:0" }, "Selesaikan minimal satu paket tryout dulu.")),
    $("div", { class: "panel" },
      $("h3", {}, "Dari seluruh bank soal"),
      $("p", { class: "note", style: "margin:0" }, "Mengambil acak dari " + (d.pool_semua.TWK + d.pool_semua.TIU + d.pool_semua.TKP).toLocaleString("id-ID") + " soal, termasuk soal TWK dan TIU yang tidak masuk paket mana pun. Bisa berisi soal yang sudah pernah keluar."),
      $("div", { class: "need" }, ...need(d.pool_semua)),
      $("div", {}, $("button", { class: "btn", onclick: () => go("#petunjuk-acak-semua") }, "Mulai acak dari semua soal")))));

  // Tryout SKB
  const skbList = d.riwayat.filter(s => s.jenis === "skb");
  const skbBank = d.pool_semua.SKB || 0;
  app.append($("div", { class: "section-h" }, $("h2", {}, "Tryout SKB"),
    $("span", { class: "note" }, SKB.jumlah + " soal · " + Math.round(SKB.durasi / 60) + " menit · " + SKB.instansi)));
  app.append($("div", { class: "random" },
    $("div", { class: "panel" },
      $("h3", {}, SKB.nama),
      $("p", { class: "note", style: "margin:0" }, "Soal diambil acak dari " + skbBank.toLocaleString("id-ID") + " soal SKB, mengikuti Materi Pokok SKB CAT Mahkamah Agung 2024 (9 materi kemampuan umum, 19 materi kemampuan khusus). Soal yang belum pernah keluar didahulukan."),
      skbList.length ? $("div", { class: "need" }, $("span", { class: "ok" }, "Terakhir " + skbList[0].total + "/100"),
        $("span", { class: "ok" }, "Terbaik " + Math.max(...skbList.map(s => s.total)) + "/100"), $("span", {}, skbList.length + "× dikerjakan")) : null,
      $("div", {}, $("button", { class: "btn primary", disabled: skbBank < SKB.jumlah, onclick: () => go("#petunjuk-skb") }, "Mulai tryout SKB")),
      skbBank < SKB.jumlah ? $("p", { class: "note", style: "margin:0" }, "Bank soal SKB belum dimuat. Jalankan install.php.") : null)));

  // Riwayat
  app.append($("div", { class: "section-h" }, $("h2", {}, "Riwayat"),
    $("span", { class: "note" }, "Ambang batas: TWK " + SKD.TWK.ambang + " · TIU " + SKD.TIU.ambang + " · TKP " + SKD.TKP.ambang + " (ketentuan SKD 2024, cek lagi pengumuman 2026) · target Anda 420+")));
  if (!d.riwayat.length) {
    app.append($("div", { class: "tablebox" }, $("div", { class: "empty" }, "Belum ada tryout yang selesai. Mulai dari Paket 1 untuk mengukur nilai Anda sekarang.")));
  } else {
    const skdList = d.riwayat.filter(s => s.jenis !== "skb");
    if (skdList.length >= 2) app.append(trend(skdList.slice(0, 30).reverse()));
    app.append($("div", { class: "tablebox" }, $("table", { class: "hist" },
      $("thead", {}, $("tr", {}, ...["Selesai", "Tryout", "TWK", "TIU", "TKP", "Total", "Status", "Durasi", ""].map((t, i) => $("th", { class: i >= 2 && i <= 5 || i === 7 ? "r" : null }, t)))),
      $("tbody", {}, ...d.riwayat.map(s => $("tr", {},
        $("td", {}, fmtDate(s.selesai)),
        $("td", {}, jenisNama(s)),
        ...(s.jenis === "skb"
          ? [$("td", { class: "r note", colspan: 3 }, s.skor.SKB + " benar")]
          : CATS.map(k => $("td", { class: "r num", style: s.skor[k] < SKD[k].ambang ? "color:var(--bad)" : null }, s.skor[k]))),
        $("td", { class: "r num", style: "font-weight:700" }, s.jenis === "skb" ? s.total + "/100" : s.total),
        $("td", {}, s.jenis === "skb" ? $("span", { class: "pill SKB" }, "SKB")
          : $("span", { class: "pill " + (s.lulus ? "lulus" : "gagal") }, s.lulus ? "Lolos ambang" : "Belum lolos")),
        $("td", { class: "r num" }, fmtTime(s.durasi) + (s.waktu_habis ? " ⏱" : "")),
        $("td", {}, $("button", { class: "btn ghost small", onclick: () => go("#hasil-" + s.id) }, "Pembahasan"))))))));
  }
  if (d.ditandai) app.append($("p", { class: "note", style: "margin-top:14px" }, d.ditandai + " soal Anda laporkan bermasalah; soal itu tidak dipakai di tryout acak."));
}

function trend(list) {
  const W = 680, H = 150, P = { l: 36, r: 10, t: 12, b: 22 };
  const ys = list.map(s => s.total);
  const lo = Math.min(260, ...ys) - 10, hi = Math.max(450, ...ys) + 10;
  const x = (i) => P.l + (list.length === 1 ? 0 : i * (W - P.l - P.r) / (list.length - 1));
  const y = (v) => P.t + (hi - v) * (H - P.t - P.b) / (hi - lo);
  const ns = "http://www.w3.org/2000/svg";
  const s = (tag, a) => { const e = document.createElementNS(ns, tag); for (const k in a) e.setAttribute(k, a[k]); return e; };
  const svg = s("svg", { viewBox: `0 0 ${W} ${H}`, class: "trend", role: "img", "aria-label": "Grafik total skor" });
  for (const v of [300, 350, 400, 420, 450]) {
    if (v < lo || v > hi) continue;
    svg.append(s("line", { x1: P.l, x2: W - P.r, y1: y(v), y2: y(v), stroke: v === 420 ? "var(--good)" : "var(--line)", "stroke-width": 1, "stroke-dasharray": v === 420 ? "4 4" : "" }));
    const t = s("text", { x: P.l - 6, y: y(v) + 4, "text-anchor": "end", "font-size": 11, fill: "var(--muted)", "font-family": "JetBrains Mono, monospace" }); t.textContent = v; svg.append(t);
  }
  const d = list.map((h, i) => (i ? "L" : "M") + x(i).toFixed(1) + " " + y(h.total).toFixed(1)).join(" ");
  svg.append(s("path", { d: d + ` L${x(list.length - 1)} ${H - P.b} L${x(0)} ${H - P.b} Z`, fill: "var(--accent-soft)" }));
  svg.append(s("path", { d, fill: "none", stroke: "var(--accent)", "stroke-width": 2 }));
  list.forEach((h, i) => svg.append(s("circle", { cx: x(i), cy: y(h.total), r: i === list.length - 1 ? 4.5 : 3, fill: h.lulus ? "var(--good)" : "var(--accent)" })));
  return $("div", { class: "panel", style: "margin-bottom:12px;padding:14px" },
    $("div", { class: "eyebrow", style: "margin-bottom:4px" }, "Total skor per tryout · garis putus-putus = target 420"), svg);
}

/* ---------- petunjuk ---------- */
async function renderRules(kind, arg) {
  stop();
  if (!SKD || !SKB) { const b = await api("beranda"); SKD = b.skd; SKB = b.skb; }
  if (kind === "skb") return renderRulesSkb();
  const title = kind === "paket" ? "Paket " + arg : arg === "pernah" ? "Tryout acak ulang (soal yang pernah dikerjakan)" : "Tryout acak dari seluruh bank soal";
  const agree = $("input", { type: "checkbox", id: "setuju" });
  const startBtn = $("button", { class: "btn primary", disabled: true, onclick: async () => {
      startBtn.disabled = true; startBtn.textContent = "Menyiapkan soal…";
      try {
        const r = await api("mulai", {}, kind === "paket" ? { jenis: "paket", paket_id: +arg } : { jenis: "acak", sumber: arg });
        go("#ujian-" + r.sesi_id);
      } catch (e) { startBtn.disabled = false; startBtn.textContent = "Mulai ujian"; modal("Tidak bisa memulai", e.message, [["OK", "primary"]]); }
    } }, "Mulai ujian");
  agree.addEventListener("change", () => { startBtn.disabled = !agree.checked; });
  app.replaceChildren(header(), $("div", { class: "rules panel" },
    $("div", { class: "eyebrow" }, "Petunjuk pengerjaan SKD"),
    $("h1", {}, title),
    $("table", {},
      $("thead", {}, $("tr", {}, $("th", {}, "Subtes"), $("th", { class: "r" }, "Jumlah soal"), $("th", {}, "Penilaian"), $("th", { class: "r" }, "Ambang batas"))),
      $("tbody", {}, ...CATS.map(k => $("tr", {}, $("td", {}, SKD[k].nama + " (" + k + ")"), $("td", { class: "r num" }, SKD[k].jumlah),
        $("td", {}, k === "TKP" ? "Setiap opsi bernilai 1–5, kosong 0" : "Benar 5, salah atau kosong 0"), $("td", { class: "r num" }, SKD[k].ambang))),
        $("tr", {}, $("td", { style: "font-weight:700" }, "Total"), $("td", { class: "r num", style: "font-weight:700" }, 110), $("td", {}, "Nilai maksimal 550"), $("td", {}, "")))),
    $("ol", {},
      $("li", {}, "Waktu pengerjaan 100 menit untuk seluruh 110 soal. Timer mulai berjalan begitu Anda menekan “Mulai ujian” dan tidak bisa dihentikan, termasuk saat halaman ditutup."),
      $("li", {}, "Soal disusun berurutan: TWK, TIU, lalu TKP. Anda boleh berpindah ke nomor mana pun lewat panel nomor soal dan mengubah jawaban selama waktu masih ada."),
      $("li", {}, "Setiap jawaban langsung tersimpan ke database. Tombol “Ragu-ragu” hanya penanda untuk Anda dan tidak memengaruhi nilai."),
      $("li", {}, "Tidak ada pengurangan nilai untuk jawaban salah, jadi isi semua soal."),
      $("li", {}, "Tekan “Selesai ujian” untuk mengakhiri lebih awal. Saat waktu habis, jawaban otomatis dikumpulkan."),
      $("li", {}, "Nilai per subtes dan total langsung ditampilkan setelah ujian selesai, beserta status ambang batas. Anda dinyatakan memenuhi ambang batas hanya jika ketiga subtes mencapai nilai minimumnya."),
      $("li", {}, "Pembahasan baru bisa dilihat setelah ujian selesai.")),
    $("label", { class: "agree", for: "setuju" }, agree, $("span", {}, "Saya sudah membaca petunjuk dan siap mengerjakan selama 100 menit.")),
    $("div", { class: "row", style: "justify-content:space-between" },
      $("button", { class: "btn", onclick: () => go("#beranda") }, "Batal"), startBtn)));
}
function renderRulesSkb() {
  const menit = Math.round(SKB.durasi / 60);
  const agree = $("input", { type: "checkbox", id: "setuju" });
  const startBtn = $("button", { class: "btn primary", disabled: true, onclick: async () => {
      startBtn.disabled = true; startBtn.textContent = "Menyiapkan soal…";
      try { const r = await api("mulai", {}, { jenis: "skb" }); go("#ujian-" + r.sesi_id); }
      catch (e) { startBtn.disabled = false; startBtn.textContent = "Mulai ujian"; modal("Tidak bisa memulai", e.message, [["OK", "primary"]]); }
    } }, "Mulai ujian");
  agree.addEventListener("change", () => { startBtn.disabled = !agree.checked; });
  app.replaceChildren(header(), $("div", { class: "rules panel" },
    $("div", { class: "eyebrow" }, "Petunjuk pengerjaan SKB CAT · " + SKB.instansi),
    $("h1", {}, SKB.nama),
    $("ol", {},
      $("li", {}, "Ujian berisi " + SKB.jumlah + " soal pilihan ganda dengan waktu " + menit + " menit (durasi SKB CAT Mahkamah Agung 2024). Jumlah soal resmi tidak diumumkan; " + SKB.jumlah + " soal adalah asumsi latihan."),
      $("li", {}, "Materi mengikuti Materi Pokok SKB CAT MA 2024: kebijakan dan standar TI, manajemen risiko, kepatuhan dan regulasi, keamanan siber, manajemen proyek, manajemen layanan, vendor, manajemen perubahan, cloud, serta 19 materi kemampuan khusus."),
      $("li", {}, "Nilai latihan = persentase jawaban benar (0–100). Tidak ada pengurangan nilai untuk jawaban salah, jadi isi semua soal."),
      $("li", {}, "Timer berjalan di server dan tidak berhenti walaupun halaman ditutup. Jawaban tersimpan otomatis setiap kali dipilih."),
      $("li", {}, "Pembahasan dan sumber setiap soal ditampilkan setelah ujian selesai.")),
    $("label", { class: "agree", for: "setuju" }, agree, $("span", {}, "Saya sudah membaca petunjuk dan siap mengerjakan selama " + menit + " menit.")),
    $("div", { class: "row", style: "justify-content:space-between" },
      $("button", { class: "btn", onclick: () => go("#beranda") }, "Batal"), startBtn)));
}

/* ---------- ujian ---------- */
async function renderExam(id) {
  stop();
  const d = await api("sesi", { id });
  if (d.selesai) { go("#hasil-" + id); return; }
  const soal = d.soal;
  let cur = Math.max(0, soal.findIndex(q => q.jawab == null)); if (cur < 0) cur = 0;
  let deadline = Date.now() + d.sisa * 1000;
  let finishing = false;

  const timer = $("span", { class: "timer", role: "timer", "aria-label": "Sisa waktu" });
  const sync = $("span", { class: "sync" }, "Jawaban tersimpan otomatis");
  const title = d.jenis === "paket" ? "Paket " + d.paket_id : d.jenis === "skb" ? "Tryout SKB" : "Tryout acak ulang";
  const card = $("section", { class: "qcard", "aria-live": "polite" });
  const side = $("aside", { class: "side", "aria-label": "Nomor soal" });
  app.replaceChildren(
    $("div", { class: "exambar" }, $("div", { class: "wrap" },
      $("div", {}, $("div", { class: "eyebrow" }, d.jenis === "skb" ? "Seleksi Kompetensi Bidang" : "Seleksi Kompetensi Dasar"), $("div", { style: "font-weight:800" }, title)),
      $("div", { class: "row" }, $("div", { style: "display:grid;justify-items:end" }, timer, sync),
        $("button", { class: "btn primary", onclick: () => confirmFinish() }, "Selesai ujian")))),
    $("div", { class: "exam" }, card, side));

  // simpan berurutan agar jawaban terakhir yang menang
  let queue = Promise.resolve(), pending = 0;
  const save = (no, payload) => {
    pending++; sync.className = "sync"; sync.textContent = "Menyimpan…";
    queue = queue.then(async () => {
      for (let attempt = 0; attempt < 3; attempt++) {
        try {
          const r = await api("jawab", {}, { sesi_id: id, no, ...payload });
          deadline = Date.now() + r.sisa * 1000;
          return;
        } catch (e) {
          if (e.status === 409) { finish(true); return; }
          await new Promise(res => setTimeout(res, 800 * (attempt + 1)));
        }
      }
      sync.className = "sync err"; sync.textContent = "Gagal menyimpan, cek koneksi ke server";
    }).finally(() => { pending--; if (!pending && !sync.classList.contains("err")) sync.textContent = "Semua jawaban tersimpan"; });
  };

  const drawCard = () => {
    const q = soal[cur];
    card.replaceChildren(
      $("div", { class: "qhead" }, $("span", { class: "qno" }, "Soal nomor " + q.no), $("span", { class: "pill " + q.kategori }, q.kategori),
        q.ragu ? $("span", { class: "pill", style: "background:var(--warn-soft);color:var(--warn)" }, "Ragu-ragu") : null),
      $("div", { class: "stem", text: q.teks }),
      figure(q),
      $("div", { class: "opts", role: "radiogroup", "aria-label": "Pilihan jawaban" }, ...q.opsi.map((o, pos) =>
        $("button", { class: "opt" + (q.jawab === pos ? " sel" : ""), role: "radio", "aria-checked": q.jawab === pos ? "true" : "false", onclick: () => choose(pos) },
          $("span", { class: "L" }, LETTERS[pos]), $("span", { text: o })))),
      $("div", { class: "qnav" },
        $("button", { class: "btn", disabled: cur === 0, onclick: () => move(cur - 1) }, "← Soal sebelumnya"),
        $("button", { class: "btn flag" + (q.ragu ? " on" : ""), onclick: toggleRagu }, "Ragu-ragu"),
        cur < soal.length - 1 ? $("button", { class: "btn primary", onclick: () => move(cur + 1) }, "Soal berikutnya →")
                              : $("button", { class: "btn primary", onclick: () => confirmFinish() }, "Selesai ujian")));
  };
  const drawSide = () => {
    side.replaceChildren();
    for (const k of [...CATS, "SKB"]) {
      const idx = soal.map((q, i) => i).filter(i => soal[i].kategori === k);
      if (!idx.length) continue;
      side.append($("h3", {}, k + " · nomor " + soal[idx[0]].no + "–" + soal[idx[idx.length - 1]].no));
      side.append($("div", { class: "grid" }, ...idx.map(i => $("button", {
        class: "cell" + (soal[i].ragu ? " flag" : soal[i].jawab != null ? " ans" : "") + (i === cur ? " cur" : ""),
        "aria-label": "Soal " + soal[i].no, onclick: () => move(i) }, soal[i].no))));
    }
    const answered = soal.filter(q => q.jawab != null).length, ragu = soal.filter(q => q.ragu).length;
    side.append($("div", { class: "counts" }, $("span", {}, "Dijawab ", $("b", { class: "num" }, answered)),
      $("span", {}, "Ragu ", $("b", { class: "num" }, ragu)), $("span", {}, "Belum ", $("b", { class: "num" }, soal.length - answered))));
    side.append($("div", { class: "legend" }, $("span", {}, $("i", { style: "background:var(--good);border-color:var(--good)" }), "Sudah dijawab"),
      $("span", {}, $("i", { style: "background:var(--warn);border-color:var(--warn)" }), "Ragu-ragu"), $("span", {}, $("i", {}), "Belum dijawab")));
  };
  const choose = (pos) => { const q = soal[cur]; q.jawab = pos; drawCard(); drawSide(); save(q.no, { pilih: pos }); };
  const toggleRagu = () => { const q = soal[cur]; q.ragu = !q.ragu; drawCard(); drawSide(); save(q.no, { ragu: q.ragu }); };
  const move = (i) => { cur = Math.max(0, Math.min(soal.length - 1, i)); drawCard(); drawSide(); window.scrollTo({ top: 0 }); };

  const finish = async (auto) => {
    if (finishing) return; finishing = true; stop();
    try { await queue; } catch {}
    try { await api("selesai", {}, { sesi_id: id }); } catch (e) { /* hasil tetap bisa dibuka; server menutup sesi kedaluwarsa */ }
    go("#hasil-" + id + (auto ? "-habis" : ""));
  };
  const confirmFinish = () => {
    const empty = soal.filter(q => q.jawab == null).length, ragu = soal.filter(q => q.ragu).length;
    const msg = (empty ? empty + " soal belum dijawab. " : "Semua soal sudah dijawab. ") + (ragu ? ragu + " soal masih ditandai ragu-ragu. " : "") +
      "Sisa waktu " + fmtTime((deadline - Date.now()) / 1000) + ". Setelah selesai, jawaban tidak bisa diubah.";
    modal("Selesaikan ujian sekarang?", msg, [["Kembali ke soal", "", null], ["Ya, selesai", "primary", () => finish(false)]]);
  };

  const update = () => {
    const left = (deadline - Date.now()) / 1000;
    timer.textContent = fmtTime(left);
    timer.classList.toggle("low", left < 300);
    if (left <= 0) finish(true);
  };
  update();
  tick = setInterval(update, 500);
  keyHandler = (ev) => {
    if (document.querySelector(".modal")) return;
    if (ev.ctrlKey || ev.metaKey || ev.altKey) return;
    const k = ev.key.toUpperCase();
    const pos = k.length === 1 ? ("ABCDE".includes(k) ? "ABCDE".indexOf(k) : "12345".indexOf(k)) : -1;
    if (pos >= 0) { choose(pos); ev.preventDefault(); }
    else if (ev.key === "ArrowRight") move(cur + 1);
    else if (ev.key === "ArrowLeft") move(cur - 1);
  };
  drawCard(); drawSide();
}
document.addEventListener("keydown", (e) => { if (keyHandler) keyHandler(e); });

/* ---------- hasil + pembahasan ---------- */
async function renderResult(id, habis) {
  stop();
  const d = await api("hasil", { id });
  SKD = d.skd; SKB = d.skb;
  const s = d.sesi;
  const name = s.jenis === "paket" ? s.nama_paket : s.jenis === "skb" ? "Tryout SKB" : "Tryout acak ulang";
  app.replaceChildren(header($("div", { class: "row" },
    $("button", { class: "btn", onclick: () => go("#beranda") }, "Beranda"),
    s.jenis === "paket" && s.paket_id < d.jumlah_paket ?$("button", { class: "btn primary", onclick: () => go("#petunjuk-paket-" + (s.paket_id + 1)) }, "Kerjakan Paket " + (s.paket_id + 1)) : null,
    s.jenis === "skb" ? $("button", { class: "btn primary", onclick: () => go("#petunjuk-skb") }, "Tryout SKB lagi") : null)));
  if (habis || s.waktu_habis) app.append($("p", { class: "status" }, "Waktu habis. Jawaban yang sudah terisi dikumpulkan otomatis."));
  if (s.jenis === "skb") {
    const n = d.soal.length;
    app.append($("div", { style: "margin-top:10px" },
      $("div", { class: "eyebrow" }, "Hasil " + name + " · " + fmtDate(s.selesai) + " · " + fmtTime(s.durasi)),
      $("h2", { style: "font-size:24px;font-weight:800;margin-top:4px" }, SKB.nama)));
    app.append($("div", { class: "scoreboard" },
      $("div", { class: "score total" }, $("span", { class: "eyebrow" }, "Nilai latihan"), $("span", { class: "big num" }, s.total),
        $("span", { class: "pg" }, "dari 100 · " + d.benar.SKB + "/" + n + " benar" + (d.kosong.SKB ? " · " + d.kosong.SKB + " kosong" : "")))));
  } else {
  app.append($("div", { style: "margin-top:10px" },
    $("div", { class: "eyebrow" }, "Hasil " + name + " · " + fmtDate(s.selesai) + " · " + fmtTime(s.durasi)),
    $("h2", { style: "font-size:24px;font-weight:800;margin-top:4px" }, s.lulus ? "Memenuhi nilai ambang batas" : "Tidak memenuhi nilai ambang batas")));

  app.append($("div", { class: "scoreboard" },
    ...CATS.map(k => {
      const ok = s.skor[k] >= SKD[k].ambang;
      return $("div", { class: "score" },
        $("div", { class: "row", style: "justify-content:space-between" }, $("span", { class: "pill " + k }, k),
          $("span", { class: "pill " + (ok ? "lulus" : "gagal") }, ok ? "Memenuhi" : "Kurang " + (SKD[k].ambang - s.skor[k]))),
        $("span", { class: "big num" }, s.skor[k]),
        $("span", { class: "pg" }, (k === "TKP" ? d.benar[k] + " jawaban bernilai 5" : d.benar[k] + "/" + SKD[k].jumlah + " benar") + (d.kosong[k] ? " · " + d.kosong[k] + " kosong" : "") + " · ambang " + SKD[k].ambang));
    }),
    $("div", { class: "score total" }, $("span", { class: "eyebrow" }, "Total"), $("span", { class: "big num" }, s.total),
      $("span", { class: "pg" }, "dari 550 · target Anda 420+"))));
  }

  // pembahasan
  const rows = d.soal.map(q => ({ ...q, st: q.jawab == null ? "kosong" : q.kategori === "TKP" ? (q.poin >= 4 ? "ok" : "salah") : (q.poin === 5 ? "ok" : "salah") }));
  const counts = { semua: rows.length, salah: rows.filter(r => r.st === "salah").length, kosong: rows.filter(r => r.st === "kosong").length, ragu: rows.filter(r => r.ragu).length };
  let filter = counts.salah ? "salah" : "semua";
  const filters = $("div", { class: "filters" });
  const list = $("div", { class: "rv-list" });
  const draw = () => {
    filters.replaceChildren(...[["semua", "Semua"], ["salah", s.jenis === "skb" ? "Salah" : "Salah / TKP skor < 4"], ["kosong", "Kosong"], ["ragu", "Ragu-ragu"]].map(([k, l]) =>
      $("button", { class: "btn small" + (filter === k ? " on" : ""), onclick: () => { filter = k; draw(); } }, l + " (" + counts[k] + ")")));
    const show = rows.filter(r => filter === "semua" || (filter === "ragu" ? r.ragu : r.st === filter));
    list.replaceChildren(...(show.length ? show.map(reviewCard) : [$("div", { class: "tablebox" }, $("div", { class: "empty" }, "Tidak ada soal di kelompok ini."))]));
  };
  app.append($("div", { class: "section-h" }, $("h2", {}, "Pembahasan"), filters), list);
  draw();
}
function reviewCard(q) {
  const verdict = q.jawab == null ? $("span", { class: "verdict skip" }, "Tidak dijawab")
    : q.kategori === "TKP" ? $("span", { class: "verdict " + (q.poin >= 4 ? "ok" : "no") }, "Skor " + q.poin + " dari 5")
    : $("span", { class: "verdict " + (q.poin === 5 ? "ok" : "no") }, q.poin === 5 ? "Benar +5" : "Salah");
  const flag = $("button", { class: "btn ghost small" + (q.ditandai_salah ? " danger" : "") }, q.ditandai_salah ? "Sudah dilaporkan · batalkan" : "Laporkan soal bermasalah");
  flag.addEventListener("click", async () => {
    try { await api("tandai", {}, { soal_id: q.soal_id, nilai: !q.ditandai_salah }); q.ditandai_salah = !q.ditandai_salah;
      flag.className = "btn ghost small" + (q.ditandai_salah ? " danger" : ""); flag.textContent = q.ditandai_salah ? "Sudah dilaporkan · batalkan" : "Laporkan soal bermasalah"; }
    catch (e) { modal("Gagal menyimpan", e.message, [["OK", "primary"]]); }
  });
  const src = q.sumber.replace(/^SK_/, "Sebelah Kampus ").replace(/^(TIU|TWK|TKP)__(X_)?/, "").replace(/_/g, " ").replace(/\s+/g, " ").trim();
  return $("article", { class: "rv" },
    $("div", { class: "qhead", style: "margin:0;justify-content:space-between" },
      $("div", { class: "row" }, $("span", { class: "qno" }, "Soal " + q.no), $("span", { class: "pill " + q.kategori }, q.kategori), verdict, q.ragu ? $("span", { class: "pill" }, "ragu-ragu") : null),
      flag),
    $("div", { class: "stem", text: q.teks }),
    figure(q),
    $("div", { style: "display:grid;gap:4px" }, ...q.opsi.map((o, pos) => {
      const isKey = q.kategori === "TKP" ? q.skor_opsi[pos] === 5 : pos === q.kunci;
      const mine = q.jawab === pos;
      return $("div", { class: "ro" + (isKey ? " key" : mine ? " wrong" : "") },
        $("b", {}, LETTERS[pos]), $("span", { text: o }),
        $("span", { class: "tag" }, [mine ? "Jawaban Anda" : "", q.kategori === "TKP" ? "skor " + q.skor_opsi[pos] : isKey ? "Kunci" : ""].filter(Boolean).join(" · ")));
    })),
    q.pembahasan ? $("div", { class: "expl" }, $("b", {}, "Pembahasan sumber: "), $("span", { text: q.pembahasan })) : null,
    $("div", { class: "src" }, "Sumber: " + src + " · no. " + q.nomor_sumber));
}

/* ---------- router ---------- */
async function route() {
  const h = location.hash.slice(1);
  let m;
  try {
    if ((m = h.match(/^petunjuk-paket-(\d+)$/))) await renderRules("paket", m[1]);
    else if ((m = h.match(/^petunjuk-acak-(pernah|semua)$/))) await renderRules("acak", m[1]);
    else if (h === "petunjuk-skb") await renderRules("skb");
    else if ((m = h.match(/^ujian-(\d+)$/))) await renderExam(+m[1]);
    else if ((m = h.match(/^hasil-(\d+)(-habis)?$/))) await renderResult(+m[1], !!m[2]);
    else await renderHome();
  } catch (e) { showError(e); }
}
window.addEventListener("hashchange", route);
route();
})();
