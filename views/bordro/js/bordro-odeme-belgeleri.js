(() => {
  const modal = document.getElementById("odemeBelgeModal");
  if (!modal) return;

  const MAKS_DOSYA = 15 * 1024 * 1024;
  const MAKS_TOPLAM = 35 * 1024 * 1024;
  const form = document.getElementById("odemeBelgeForm");
  const liste = document.getElementById("odemeBelgeListe");
  const uyari = document.getElementById("odemeBelgeAcikUyari");
  const dosyaAlani = document.getElementById("odemeBelgeDosyalar");
  const yukleBtn = document.getElementById("odemeBelgeYukleBtn");
  const rozet = document.getElementById("odemeBelgeAdet");

  const esc = (v) =>
    String(v ?? "").replace(
      /[&<>"']/g,
      (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]
    );

  const boyutYaz = (bayt) =>
    bayt >= 1048576
      ? (bayt / 1048576).toLocaleString("tr-TR", { maximumFractionDigits: 1 }) + " MB"
      : Math.max(1, Math.round(bayt / 1024)).toLocaleString("tr-TR") + " KB";

  const turRengi = { dekont: "success", banka_listesi: "info", diger: "secondary" };

  async function api(action, body = new FormData()) {
    body.append("action", action);
    Object.entries(window.bordroOdemeBelgeConfig).forEach(([k, v]) => body.append(k, v));
    let yanit;
    try {
      const r = await fetch("views/bordro/api.php", { method: "POST", body, credentials: "same-origin", cache: "no-store" });
      yanit = await r.json();
    } catch (e) {
      throw new Error("Sunucuya ulaşılamadı. Bağlantınızı kontrol edip tekrar deneyin.");
    }
    if (yanit.status !== "success") throw new Error(yanit.message || "İşlem tamamlanamadı.");
    return yanit;
  }

  const hataGoster = (e) => Swal.fire({ icon: "error", title: "Hata", text: e.message, confirmButtonText: "Tamam" });
  const basariGoster = (metin) =>
    Swal.fire({ icon: "success", title: "Başarılı", text: metin, timer: 1800, showConfirmButton: false });

  function satir(b) {
    const adres = "views/bordro/odeme-belge.php?token=" + encodeURIComponent(b.token);
    const renk = turRengi[b.tur] || "secondary";
    const goruntule = b.onizlenebilir
      ? `<a href="${esc(adres)}" target="_blank" rel="noopener" class="btn btn-subtle-primary table-action-btn" title="Görüntüle" aria-label="Görüntüle"><i class="bx bx-show"></i></a>`
      : "";
    return `<tr>
      <td><span class="badge bg-${renk}-subtle text-${renk} border border-${renk}-subtle">${esc(b.tur_adi)}</span></td>
      <td>
        <div class="fw-medium text-break">${esc(b.dosya_adi)}</div>
        <div class="font-size-12 text-secondary text-break">${esc(boyutYaz(b.boyut))}${b.aciklama ? " · " + esc(b.aciklama) : ""}</div>
      </td>
      <td class="text-nowrap">${esc(b.odeme_tarihi || "—")}</td>
      <td><div>${esc(b.yukleyen || "—")}</div><div class="font-size-12 text-secondary text-nowrap">${esc(b.yukleme_tarihi)}</div></td>
      <td class="text-center">
        <div class="action-btn-group d-inline-flex gap-1">
          ${goruntule}
          <a href="${esc(adres)}&amp;indir=1" class="btn btn-subtle-success table-action-btn" title="İndir" aria-label="İndir"><i class="bx bx-download"></i></a>
          <button type="button" class="btn btn-subtle-danger table-action-btn" data-belge-sil="${esc(b.token)}" data-belge-adi="${esc(b.dosya_adi)}" title="Sil" aria-label="Sil"><i class="bx bx-trash"></i></button>
        </div>
      </td>
    </tr>`;
  }

  function ciz(veri) {
    form.classList.toggle("d-none", !veri.kapali);
    uyari.classList.toggle("d-none", veri.kapali);
    if (rozet) {
      rozet.querySelector(".badge").textContent = veri.belgeler.length;
      rozet.classList.toggle("d-none", veri.belgeler.length === 0);
    }
    liste.innerHTML = veri.belgeler.length
      ? `<div class="table-responsive"><table class="table table-bordered align-middle mb-0">
          <thead><tr><th>Tür</th><th>Dosya</th><th>Ödeme Tarihi</th><th>Yükleyen</th><th class="text-center">İşlem</th></tr></thead>
          <tbody>${veri.belgeler.map(satir).join("")}</tbody></table></div>`
      : '<div class="text-center text-muted py-4"><i class="bx bx-folder-open font-size-24 d-block mb-1"></i>Bu döneme henüz ödeme belgesi yüklenmedi.</div>';
  }

  async function yenile() {
    liste.innerHTML = '<div class="text-center text-muted py-4"><i class="bx bx-loader bx-spin me-1"></i>Yükleniyor…</div>';
    try {
      ciz((await api("odeme-belge-listele")).data);
    } catch (e) {
      liste.innerHTML = `<div class="alert alert-danger mb-0">${esc(e.message)}</div>`;
    }
  }

  modal.addEventListener("show.bs.modal", yenile);
  modal.addEventListener(
    "shown.bs.modal",
    () => {
      const $tur = $("#odemeBelgeTuru");
      if ($tur.hasClass("select2-hidden-accessible")) $tur.select2("destroy");
      $tur.select2({ dropdownParent: $(modal), width: "100%", minimumResultsForSearch: Infinity });
    },
    { once: true }
  );

  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const dosyalar = [...dosyaAlani.files];
    if (!dosyalar.length) return hataGoster(new Error("Yüklenecek dosyayı seçin."));
    const buyuk = dosyalar.find((d) => d.size > MAKS_DOSYA);
    if (buyuk) return hataGoster(new Error(`${buyuk.name}: dosya en fazla 15 MB olabilir.`));
    if (dosyalar.reduce((t, d) => t + d.size, 0) > MAKS_TOPLAM) {
      return hataGoster(new Error("Seçilen dosyaların toplamı en fazla 35 MB olabilir. Dosyaları ayrı ayrı yükleyin."));
    }

    const icerik = yukleBtn.innerHTML;
    yukleBtn.disabled = true;
    yukleBtn.innerHTML = '<i class="bx bx-loader bx-spin me-1"></i> Yükleniyor…';
    try {
      const yanit = await api("odeme-belge-yukle", new FormData(form));
      dosyaAlani.value = "";
      form.elements.aciklama.value = "";
      ciz(yanit.data);
      basariGoster(yanit.message);
    } catch (hata) {
      hataGoster(hata);
    } finally {
      yukleBtn.disabled = false;
      yukleBtn.innerHTML = icerik;
    }
  });

  liste.addEventListener("click", async (e) => {
    const btn = e.target.closest("[data-belge-sil]");
    if (!btn) return;
    const onay = await Swal.fire({
      icon: "warning",
      title: "Belge silinsin mi?",
      text: btn.dataset.belgeAdi,
      showCancelButton: true,
      confirmButtonColor: "#d33",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
    });
    if (!onay.isConfirmed) return;
    const body = new FormData();
    body.append("token", btn.dataset.belgeSil);
    try {
      const yanit = await api("odeme-belge-sil", body);
      ciz(yanit.data);
      basariGoster(yanit.message);
    } catch (hata) {
      hataGoster(hata);
    }
  });
})();
