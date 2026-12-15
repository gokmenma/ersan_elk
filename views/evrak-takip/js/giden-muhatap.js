(function ($) {
  "use strict";

  const $tip = $("#muhatap_tipi");
  if (!$tip.length) return;

  const $panel = $("#gidenGercekKisiPanel");
  const $ad = $("#kurum_adi");
  const $tc = $("#muhatap_tc");
  const $pid = $("#muhatap_personel_id");
  const $gorev = $("#muhatap_gorev");
  const $modal = $("#gercekKisiModal");

  const esc = (v) => $("<div>").text(v == null ? "" : String(v)).html();
  const maske = (tc) => (tc && tc.length === 11 ? tc.substring(0, 3) + "*****" + tc.substring(8) : "");

  function tcGecerli(tc) {
    if (!/^[1-9][0-9]{10}$/.test(tc)) return false;
    const d = tc.split("").map(Number);
    const tek = d[0] + d[2] + d[4] + d[6] + d[8];
    const cift = d[1] + d[3] + d[5] + d[7];
    if (((tek * 7 - cift) % 10 + 10) % 10 !== d[9]) return false;
    return (d.slice(0, 10).reduce((a, b) => a + b, 0)) % 10 === d[10];
  }

  function ozet() {
    const tc = $.trim($tc.val());
    if ($.trim($ad.val()) && tc) {
      $("#gidenGercekKisiOzet").html("<strong>" + esc($ad.val()) + "</strong><br><span class='text-muted'>T.C. " + esc(maske(tc)) + ($pid.val() ? " · Personel" : "") + "</span>");
    } else {
      $("#gidenGercekKisiOzet").html("<span class='text-danger'>Henüz kişi seçilmedi (T.C. Kimlik No zorunlu).</span>");
    }
  }

  function guncelle() {
    const gercek = $tip.val() === "gercek_kisi";
    $panel.toggleClass("d-none", !gercek);
    $ad.prop("readonly", gercek);
    if (gercek) {
      ozet();
    } else {
      $tc.val("");
      $pid.val("");
      $gorev.val("");
    }
  }

  function uygula(ad, tc, gorev, adres, personelId) {
    $ad.val(ad).trigger("input").trigger("change");
    $tc.val(tc);
    $pid.val(personelId || "");
    $gorev.val(gorev || "");
    if (adres) $("#muhatap_adres").val(adres).trigger("input").trigger("change");
    ozet();
    $modal.modal("hide");
  }

  $modal.find(".gk-select2").select2({ width: "100%", dropdownParent: $modal, placeholder: "Personel seçiniz..." });
  $tip.on("change", guncelle);
  guncelle();

  $("#btnGercekKisiSec").on("click", function () {
    $("#gk_personel").val("").trigger("change.select2");
    $("#gk_ad, #gk_tc, #gk_adres").val("");
    $modal.modal("show");
  });

  $("#btnGercekKisiUygula").on("click", function () {
    const personelSekmesi = $("#gkPersonelTab").hasClass("active");
    if (personelSekmesi) {
      const personelId = $("#gk_personel").val();
      if (!personelId) return Swal.fire({ icon: "warning", title: "Personel seçiniz." });
      const $btn = $(this).prop("disabled", true);
      $.post("views/evrak-takip/api.php", { action: "evrak-muhatap-personel-bilgi", personel_id: personelId }, null, "json").done(function (r) {
        if (r.status !== "success") return Swal.fire({ icon: "error", title: r.message || "Personel bilgisi alınamadı." });
        if (!tcGecerli(r.data.tc)) return Swal.fire({ icon: "warning", title: "Personelin T.C. Kimlik No kaydı eksik veya geçersiz.", text: "Personel kartında T.C. Kimlik No'yu düzeltin veya 'Diğer Kişi' sekmesini kullanın." });
        uygula(r.data.adi_soyadi, r.data.tc, r.data.gorev, r.data.adres, personelId);
      }).fail(function () {
        Swal.fire({ icon: "error", title: "Personel bilgisi alınamadı." });
      }).always(function () {
        $btn.prop("disabled", false);
      });
      return;
    }
    const ad = $.trim($("#gk_ad").val());
    const tc = $.trim($("#gk_tc").val());
    if (!ad) return Swal.fire({ icon: "warning", title: "Adı soyadı giriniz." });
    if (!tcGecerli(tc)) return Swal.fire({ icon: "warning", title: "Geçerli bir T.C. Kimlik No giriniz." });
    uygula(ad, tc, "", $.trim($("#gk_adres").val()), "");
  });
})(jQuery);
