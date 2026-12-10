$(document).ready(function () {
  const api_url = "views/evrak-takip/api.php";

  function escapeEvrakHtml(value) {
    return $("<div>").text(String(value ?? "")).html();
  }

  // Modalı body'ye taşı (z-index ve stacking context/backdrop sorununu çözmek için)
  function ensureModalInBody() {
    const modalEl = $("#evrakModal");
    if (modalEl.length > 0 && modalEl.parent().prop("tagName") !== "BODY") {
      modalEl.appendTo("body");
    }
  }
  ensureModalInBody();
  $("#dosya").attr("accept", ".pdf,.jpg,.jpeg,.png");

  let evrakPdfObjectUrl = null;
  let gelenDosyalar = [];
  let silinenGelenDosyaIds = [];
  let gelenDosyaSirasi = 1;

  function formatGelenDosyaBoyutu(bytes) {
    if (!bytes) return "Boyut bilgisi yok";
    return bytes >= 1024 * 1024
      ? (bytes / (1024 * 1024)).toFixed(2) + " MB"
      : (bytes / 1024).toFixed(2) + " KB";
  }

  function gelenDosyaAlanlariniGuncelle() {
    const order = gelenDosyalar.filter(item => item.type !== "primary").map(item => item.type === "existing"
      ? { type: "existing", id: item.id }
      : { type: "new", key: item.key });
    $("#gelen_ek_duzen_json").val(JSON.stringify(order));
    $("#gelen_silinen_ek_ids_json").val(JSON.stringify(silinenGelenDosyaIds));
  }

  function gelenDosyalariGoster() {
    const list = $("#gelenEvrakDosyaListesi").empty();
    gelenDosyalar.forEach((item, index) => {
      const card = $("<div>").addClass("evrak-dosya-kart border rounded-3 p-2 d-flex align-items-center gap-2");
      const icon = $("<span>").addClass("badge bg-info-subtle text-info p-2 rounded-circle")
        .append($("<i>").addClass("bx bx-file font-size-16"));
      const info = $("<div>").addClass("flex-grow-1 min-w-0");
      $("<div>").addClass("fw-bold small text-truncate").attr("title", item.name).text(item.name).appendTo(info);
      const detail = item.type === "existing" || item.type === "primary"
        ? [item.date ? new Date(item.date.replace(" ", "T")).toLocaleString("tr-TR") : "", item.user && item.user !== "Bilinmeyen Kullanıcı" ? item.user : ""]
        : ["Henüz kaydedilmedi", "Ekleyen: siz"];
      $("<div>").addClass("text-muted").css("font-size", "11px")
        .text(detail.filter(Boolean).concat(item.size ? [formatGelenDosyaBoyutu(item.size)] : []).join(" • ")).appendTo(info);
      const actions = $("<div>").addClass("d-flex gap-1 flex-shrink-0");
      if ((item.type === "existing" || item.type === "primary") && item.path) {
        $("<a>").addClass("btn btn-sm btn-subtle-info").attr({href: item.url || item.path, target: "_blank", title: "Dosyayı görüntüle"})
          .append($("<i>").addClass("bx bx-show font-size-14")).appendTo(actions);
      }
      const removeButton = $("<button type='button'>").addClass("btn btn-sm btn-subtle-danger").attr("title", "Listeden kaldır")
        .append($("<i>").addClass("bx bx-trash font-size-14"))
        .on("click", function () {
          if (item.type === "existing") silinenGelenDosyaIds.push(item.id);
          gelenDosyalar.splice(index, 1);
          gelenDosyalariGoster();
        });
      if (item.type !== "primary") removeButton.appendTo(actions);
      card.append(icon, info, actions).appendTo(list);
    });
    gelenDosyaAlanlariniGuncelle();
  }

  $(document).on("click", ".evrak-ekler-pdf-goruntule", function (event) {
    event.preventDefault();
    event.stopPropagation();
    showPdfFromRequest({ type: "GET", data: { type: "ekler_birlesik", id: $(this).data("id") } }, false);
  });

  function gelenDosyalariEkle(files) {
    Array.from(files || []).forEach(file => {
      if (file.size > 10 * 1024 * 1024) {
        Swal.fire("Dosya Çok Büyük", file.name + " 10 MB sınırını aşıyor.", "warning");
        return;
      }
      gelenDosyalar.push({type: "new", key: "g" + gelenDosyaSirasi++, name: file.name, size: file.size, file: file});
    });
    gelenDosyalariGoster();
  }

  $("#gelenEkDosyalari").on("change", function () {
    gelenDosyalariEkle(this.files);
    this.value = "";
  });

  $("#gelenEkDosyaDropzone").on("dragover dragenter", function (e) {
    e.preventDefault();
    $(this).addClass("surukle");
  }).on("dragleave drop", function (e) {
    e.preventDefault();
    $(this).removeClass("surukle");
    if (e.type === "drop" && !$("#gelenEkDosyalari").prop("disabled")) {
      gelenDosyalariEkle(e.originalEvent.dataTransfer.files);
    }
  });

  function ocrSonucGoster(html, sinif) {
    $("#evrakOcrSonuc").removeClass("d-none text-muted text-danger text-success text-warning").addClass(sinif).html(html);
  }

  function ocrKacir(metin) {
    return $("<div>").text(metin).html();
  }

  function ocrAlanVurgula(selector) {
    const kutu = $(selector).closest(".form-floating, .form-floating-select2");
    kutu.addClass("evrak-ocr-doldu");
    setTimeout(() => kutu.removeClass("evrak-ocr-doldu"), 1800);
  }

  function ocrPlakaBul(plaka) {
    const hedef = String(plaka || "").replace(/[^A-Z0-9]/gi, "").toUpperCase();
    let bulunan = null;
    $("#plaka option").each(function () {
      if (hedef && String($(this).val()).replace(/[^A-Z0-9]/gi, "").toUpperCase() === hedef) bulunan = $(this).val();
    });
    return bulunan;
  }

  async function evrakOcrOku() {
    const dosya = ($("#evrakOcrDosya")[0].files || [])[0];
    if (!dosya) {
      ocrSonucGoster("Önce evrak dosyasını seçiniz.", "text-warning");
      return;
    }
    if (dosya.size > 10 * 1024 * 1024) {
      ocrSonucGoster("Dosya en fazla 10 MB olabilir.", "text-danger");
      return;
    }
    if (!window.EvrakOcr) {
      ocrSonucGoster("OCR bileşeni yüklenemedi. Sayfayı yenileyip tekrar deneyiniz.", "text-danger");
      return;
    }
    const btn = $("#btnEvrakOcr");
    const original = btn.html();
    btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2"></span>Okunuyor...');
    const ilerleme = function (yuzde, mesaj) {
      ocrSonucGoster(
        '<div class="d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm"></span><span>' +
          ocrKacir(mesaj) + " (%" + Math.round(yuzde) + ')</span></div><div class="progress mt-1" style="height:4px"><div class="progress-bar" style="width:' +
          Math.round(yuzde) + '%"></div></div>',
        "text-muted"
      );
    };
    try {
      const okunan = await window.EvrakOcr.oku(dosya, ilerleme);
      const analiz = window.EvrakOcr.analiz(okunan.metin);
      const dolan = [];
      const eksik = [];

      if (analiz.kurum) {
        $("#kurum_adi").val(analiz.kurum).trigger("change");
        ocrAlanVurgula("#kurum_adi");
        dolan.push("Kurum");
      } else {
        eksik.push("Kurum");
      }

      if (analiz.trafik) {
        if (!$("#konu option").filter(function () { return $(this).val() === "Trafik Cezası"; }).length) {
          $("#konu").append(new Option("Trafik Cezası", "Trafik Cezası", false, false));
        }
        $("#konu").val("Trafik Cezası").trigger("change");
        ocrAlanVurgula("#konu");
        dolan.push("Konu");

        if (analiz.tarih) {
          const tarihEl = $('input[name="tarih"]');
          if (tarihEl[0] && tarihEl[0]._flatpickr) tarihEl[0]._flatpickr.setDate(analiz.tarih, true, "d.m.Y");
          else tarihEl.val(analiz.tarih).trigger("change");
          ocrAlanVurgula('input[name="tarih"]');
          dolan.push("Tarih");
        } else {
          eksik.push("Tarih");
        }

        $("#cezaHedefArac").prop("checked", true);
        checkTrafficFineTarget();
        const plakaDegeri = ocrPlakaBul(analiz.plaka);
        if (plakaDegeri) {
          $("#plaka").val(plakaDegeri).trigger("change");
          ocrAlanVurgula("#plaka");
          dolan.push("Plaka");
        } else {
          eksik.push(analiz.plaka ? "Plaka (" + analiz.plaka + " araç listesinde yok)" : "Plaka");
        }

        if (analiz.tutar) {
          $("#ceza_tutari").val(analiz.tutar.toFixed(2)).trigger("change");
          ocrAlanVurgula("#ceza_tutari");
          ocrAlanVurgula("#tutar");
          dolan.push("Ceza Tutarı", "Kesilecek Tutar (%25 indirimli)");
        } else {
          eksik.push("Ceza Tutarı");
        }
      }

      const zatenVar = gelenDosyalar.some(item => item.type === "new" && item.name === dosya.name && item.size === dosya.size);
      if (!zatenVar) {
        gelenDosyalar.push({type: "new", key: "g" + gelenDosyaSirasi++, name: dosya.name, size: dosya.size, file: dosya});
        gelenDosyalariGoster();
      }
      $("#evrakOcrDosya").val("");

      if (!dolan.length) {
        ocrSonucGoster("Belgeden okunabilen bilgi bulunamadı. Dosya evrak ekine eklendi; bilgileri elle giriniz.", "text-warning");
        return;
      }
      ocrSonucGoster(
        '<i class="bx bx-check-circle me-1"></i><b>' + dolan.length + " alan dolduruldu:</b> " + ocrKacir(dolan.join(", ")) +
          (analiz.tutanakNo ? '<br><span class="text-muted">Tutanak No: ' + ocrKacir(analiz.tutanakNo) + "</span>" : "") +
          (eksik.length ? '<br><span class="text-warning"><i class="bx bx-error-circle me-1"></i>Okunamayan, elle giriniz: ' + ocrKacir(eksik.join(", ")) + ".</span>" : "") +
          '<br><span class="text-muted">Dosya evrak ekine eklendi. OCR hata yapabilir; bilgileri belgeyle karşılaştırıp kaydediniz.</span>',
        "text-success"
      );
    } catch (hata) {
      console.error("Evrak OCR hatası:", hata);
      ocrSonucGoster("Belge okunamadı. Dosyayı kontrol edip tekrar deneyiniz.", "text-danger");
    } finally {
      btn.prop("disabled", false).html(original);
    }
  }

  $(document).on("click", "#btnEvrakOcr", evrakOcrOku);

  function initEvrakSummernote() {
    const editor = $("#evrak_aciklama");
    if (!editor.length || typeof $.fn.summernote === "undefined" || editor.data("summernote")) return;
    editor.summernote({
      height: 230,
      lang: "tr-TR",
      placeholder: "Evrak içeriğini buraya yazın...",
      dialogsInBody: true,
      toolbar: [
        ["style", ["style", "bold", "italic", "underline", "clear"]],
        ["font", ["fontsize", "color"]],
        ["para", ["ul", "ol", "paragraph"]],
        ["insert", ["link", "table", "hr"]],
        ["view", ["fullscreen", "codeview"]]
      ]
    });
    updateEditorFont();
  }

  function updateEditorFont() {
    const isArial = $("#yazi_tipi").val() === "arial";
    $("#evrakModal .note-editable").css({
      "font-family": isArial ? "Arial, sans-serif" : '"Times New Roman", Times, serif',
      "font-size": isArial ? "11pt" : "12pt"
    });
  }

  function setEvrakContent(content) {
    initEvrakSummernote();
    if ($("#evrak_aciklama").data("summernote")) {
      $("#evrak_aciklama").summernote("code", content || "");
    } else {
      $("#evrak_aciklama").val(content || "");
    }
  }

  function syncEvrakContent() {
    if ($("#evrak_aciklama").data("summernote")) {
      $("#evrak_aciklama").val($("#evrak_aciklama").summernote("code"));
    }
  }

  function clearPdfObjectUrl() {
    if (evrakPdfObjectUrl) URL.revokeObjectURL(evrakPdfObjectUrl);
    evrakPdfObjectUrl = null;
    $("#evrakPdfFrame").attr("src", "about:blank").hide();
    $("#evrakPdfYeniSekme").addClass("d-none").attr("href", "#");
  }

  // Deleted konular helpers
  function getDeletedKonular() {
    try {
      return JSON.parse(localStorage.getItem("evrak_deleted_konular") || "[]");
    } catch (e) {
      return [];
    }
  }

  function removeDeletedOptions() {
    const deleted = getDeletedKonular();
    if (deleted.length > 0) {
      $("#konu option").each(function () {
        const val = $(this).val();
        if (val && deleted.includes(val)) {
          $(this).remove();
        }
      });
      if ($("#konu").data('select2')) {
        $("#konu").trigger('change.select2');
      }
    }
  }

  let isDeletingKonu = false;

  function handleDeleteKonu(konuVal) {
    if (!konuVal || isDeletingKonu) return;
    isDeletingKonu = true;

    const previousVal = $("#konu").val();
    if ($("#konu").data('select2')) {
      try { $("#konu").select2("close"); } catch (err) {}
    }

    let deletedKonular = getDeletedKonular();
    if (!deletedKonular.includes(konuVal)) {
      deletedKonular.push(konuVal);
      localStorage.setItem("evrak_deleted_konular", JSON.stringify(deletedKonular));
    }

    $("#konu option").each(function () {
      if ($(this).val() === konuVal) {
        $(this).remove();
      }
    });

    if (previousVal === konuVal) {
      $("#konu").val("").trigger("change");
    } else {
      $("#konu").val(previousVal).trigger("change.select2");
    }

    setTimeout(() => { isDeletingKonu = false; }, 100);
  }

  $(document).on("select2:selecting", "#konu", function (e) {
    if (isDeletingKonu) {
      e.preventDefault();
      return false;
    }
  });

  // Select2 Initialization Function
  function initEvrakSelect2() {
    $("#evrakModal .evrak-select2").each(function() {
        if (!$(this).hasClass('select2-hidden-accessible')) {
            $(this).select2({
                dropdownParent: $("#evrakModal"),
                width: "100%",
                placeholder: "Seçiniz..."
            });
        }
    });

    $("#evrakModal .evrak-select2-multiple").each(function() {
      if (!$(this).hasClass("select2-hidden-accessible")) {
        $(this).select2({
          dropdownParent: $("#evrakModal"),
          width: "100%",
          placeholder: "İmza atacak kullanıcıları seçiniz...",
          maximumSelectionLength: 3
        });
      }
    });

    $("#evrakModal .evrak-select2-cevap").each(function() {
      if (!$(this).hasClass("select2-hidden-accessible")) {
        $(this).select2({
          dropdownParent: $("#evrakModal"),
          width: "100%",
          placeholder: "Evrak no veya konu ile arayın..."
        });
      }
    });

    $("#evrakModal .evrak-select2-tags").each(function() {
        if (!$(this).hasClass('select2-hidden-accessible')) {
            $(this).select2({
                tags: true,
                dropdownParent: $("#evrakModal"),
                width: "100%",
                placeholder: "Seçiniz veya Yazınız...",
                templateResult: function (data) {
                    if (!data.id || data.id === '') {
                        return data.text;
                    }
                    var safeText = $('<div>').text(data.text).html();
                    var safeId = $('<div>').text(data.id).html();
                    
                    var $deleteBtn = $(
                        '<span class="btn-delete-konu ms-2 rounded-circle d-flex align-items-center justify-content-center" data-konu="' + safeId + '" title="Sil" style="cursor: pointer; width: 20px; height: 20px; color: #94a3b8; transition: all 0.15s ease;">' +
                            '<i class="bx bx-x" style="font-size: 15px;"></i>' +
                        '</span>'
                    );

                    $deleteBtn.on("mousedown mouseup click touchstart touchend", function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        if (e.stopImmediatePropagation) {
                            e.stopImmediatePropagation();
                        }
                        if (e.type === "click" || e.type === "touchend") {
                            handleDeleteKonu(data.id);
                        }
                        return false;
                    });

                    return $(
                        '<div class="d-flex align-items-center justify-content-between w-100 py-0" style="font-size: 12.5px; line-height: 1.3;">' +
                            '<span>' + safeText + '</span>' +
                        '</div>'
                    ).append($deleteBtn);
                }
            });
        }
    });

    removeDeletedOptions();
  }

  // Handle Select2 in Modals
  $('#evrakModal').on('shown.bs.modal', function () {
    initEvrakSummernote();
    initEvrakSelect2();
    checkSectionVisibility();
  });

  // Flatpickr
  function initFlatpickr() {
      if (typeof $.fn.flatpickr !== 'undefined' || typeof flatpickr !== 'undefined') {
        $(".flatpickr").flatpickr({
          dateFormat: "d.m.Y",
          locale: "tr",
          static: false,
          disableMobile: true
        });
      }
  }
  initFlatpickr();

  // Validation
  const validator = $("#evrakForm").validate({
    rules: {
      tarih: { required: true },
      konu: { required: true },
      kurum_adi: { required: true }
    },
    errorElement: "span",
    errorPlacement: function (error, element) {
      error.addClass("invalid-feedback");
      element.closest(".mb-3").append(error);
    },
    highlight: function (element) { $(element).addClass("is-invalid"); },
    unhighlight: function (element) { $(element).removeClass("is-invalid"); }
  });

  // Visibility Controls
  function checkSectionVisibility() {
    const tip = $('input[name="evrak_tipi"]').val() || "gelen";
    if (tip === "gelen") {
        $("#gelenCevapSection").removeClass("d-none");
        $("#gidenIliskiSection").addClass("d-none");
        $("#ilgili_evrak_id").val("").trigger("change");
    } else {
        $("#gelenCevapSection").addClass("d-none");
        $("#gidenIliskiSection").removeClass("d-none");
        $("#cevap_verildi").prop("checked", false);
        $("#cevapTarihiContainer").addClass("d-none");
    }
    checkBildirimVisibility();
    checkCevapVisibility();
    checkGelenTur();
    checkTrafficFineVisibility();
  }

  function checkTrafficFineVisibility() {
    const konu = ($("#konu").val() || '').toLowerCase();
    if (konu.includes('trafik')) {
      const section = $("#trafficFineSection");
      section.stop(true, true);
      if (section.hasClass("d-none")) {
        section.removeClass("d-none").hide().slideDown(300);
      } else {
        section.show();
      }
    } else {
      const section = $("#trafficFineSection");
      if (section.hasClass("d-none")) return;
      section.stop(true, true).slideUp(300, function() {
        $(this).addClass("d-none");
        $("#plaka").val("");
        $("#ceza_personel_id").val("").trigger("change");
        $("#tutar").val("");
        $("#plakaFeedback").hide().html("");
      });
    }
  }

  function cezaOdemeAlaniniGuncelle() {
    $("#cezaOdemeContainer").toggleClass("d-none", !$("#ceza_odendi").is(":checked"));
  }

  function cezaOdemeSifirla() {
    $("#ceza_odendi").prop("checked", false);
    $("#ceza_odeme_tarihi, #ceza_odenen_tutar, #ceza_dekont").val("");
    $("#ceza_dekont_sil").val("0");
    $("#cezaDekontMevcut").addClass("d-none").removeClass("d-flex");
    cezaOdemeAlaniniGuncelle();
  }

  $(document).on("change", "#ceza_odendi", function () {
    cezaOdemeAlaniniGuncelle();
    if (this.checked && !$("#ceza_odenen_tutar").val()) $("#ceza_odenen_tutar").val($("#tutar").val() || "");
    if (this.checked && !$("#ceza_odeme_tarihi").val()) {
      const el = $("#ceza_odeme_tarihi")[0];
      if (el && el._flatpickr) el._flatpickr.setDate(new Date(), true, "d.m.Y");
    }
  });

  $(document).on("click", "#cezaDekontKaldir", function () {
    $("#ceza_dekont_sil").val("1");
    $("#cezaDekontMevcut").addClass("d-none").removeClass("d-flex");
  });

  $(document).on("change", "#ceza_dekont", function () {
    if (this.files && this.files.length) $("#ceza_dekont_sil").val("0");
  });

  function checkTrafficFineTarget() {
    const target = $('input[name="ceza_hedef_tipi"]:checked').val() || "arac";
    if (target === "personel") {
      $("#cezaAracContainer").addClass("d-none");
      $("#cezaPersonelContainer").removeClass("d-none");
      $("#plaka").val("").trigger("change");
      $("#plakaFeedback").hide().html("");
    } else {
      $("#cezaPersonelContainer").addClass("d-none");
      $("#cezaAracContainer").removeClass("d-none");
      $("#ceza_personel_id").val("").trigger("change");
    }
  }

  function queryAracZimmet() {
    if (($('input[name="ceza_hedef_tipi"]:checked').val() || "arac") !== "arac") return;
    const plaka = $("#plaka").val() || '';
    const tarih = $("input[name='tarih']").val() || '';

    if (plaka.length >= 5 && tarih !== '') {
      $("#plakaFeedback").show().html('<span class="text-muted"><span class="spinner-border spinner-border-sm me-1" role="status"></span>Sorgulanıyor...</span>');
      
      $.post(api_url, {
        action: "arac-zimmet-sorgula",
        plaka: plaka,
        tarih: tarih
      }, function(response) {
        if (response.status === "success" && response.personel_id) {
          $("#ilgili_personel_id").val(response.personel_id).trigger("change");
          $("#plakaFeedback").html(`<span class="text-success"><i class="bx bx-check-circle me-1"></i>✓ Bu tarihte plakaya zimmetli personel otomatik seçildi: <strong>${response.personel_adi}</strong></span>`);
          
          const selectContainer = $("#ilgili_personel_id").next('.select2-container');
          selectContainer.addClass('border border-success rounded-3');
          setTimeout(() => {
            selectContainer.removeClass('border border-success');
          }, 2000);
        } else {
          $("#plakaFeedback").html(`<span class="text-warning"><i class="bx bx-error me-1"></i>⚠ Bu tarihte zimmetli personel bulunamadı.</span>`);
        }
      }, "json").fail(function() {
        $("#plakaFeedback").html(`<span class="text-danger">Sorgulama başarısız oldu.</span>`);
      });
    } else {
      $("#plakaFeedback").hide().html('');
    }
  }

  function checkBildirimVisibility() {
    const personel = $("#personel_id").val();
    const ilgili = $("#ilgili_personel_id").val();
    if ((personel && personel !== "" && personel != "0") || (ilgili && ilgili !== "" && ilgili != "0")) {
      $("#bildirimContainer").removeClass("d-none").addClass("d-flex");
    } else {
      $("#bildirimContainer").addClass("d-none").removeClass("d-flex");
      $("#personel_bildir").prop("checked", false);
    }
  }

  let silinenCevapDosyaIds = [];
  let mevcutCevapDosyalari = [];

  function cevapSayaclariniGuncelle() {
    $("#silinen_cevap_dosya_ids_json").val(JSON.stringify(silinenCevapDosyaIds));
  }

  function cevapDosyalariniGoster() {
    const list = $("#cevapDosyaListesi").empty();
    mevcutCevapDosyalari.forEach(function (item, index) {
      const card = $("<div>").addClass("border rounded-3 p-2 d-flex align-items-center gap-2");
      $("<span>").addClass("badge bg-info-subtle text-info p-2 rounded-circle").append($("<i>").addClass("bx bx-file font-size-16")).appendTo(card);
      $("<div>").addClass("flex-grow-1 fw-bold small text-truncate").attr("title", item.name).text(item.name).appendTo(card);
      $("<a>").addClass("btn btn-sm btn-subtle-info").attr({href: item.url, target: "_blank", title: "Dosyayı görüntüle"}).append($("<i>").addClass("bx bx-show font-size-14")).appendTo(card);
      $("<button type='button'>").addClass("btn btn-sm btn-subtle-danger").attr("title", "Kaldır").append($("<i>").addClass("bx bx-trash font-size-14")).on("click", function () {
        silinenCevapDosyaIds.push(item.id);
        mevcutCevapDosyalari.splice(index, 1);
        cevapDosyalariniGoster();
      }).appendTo(card);
      card.appendTo(list);
    });
    cevapSayaclariniGuncelle();
  }

  function cevapAlaniniSifirla() {
    silinenCevapDosyaIds = [];
    mevcutCevapDosyalari = [];
    $("#cevapDosyaCollapse, #cevapMetinCollapse").removeClass("show");
    $("#cevap_giden_ids option[data-ekstra]").remove();
    $("#cevap_giden_ids").val(null).trigger("change");
    $("#cevapDosyalari").val("");
    $("#cevap_metni").val("");
    cevapDosyalariniGoster();
  }

  $(document).on("change", "#cevap_giden_ids, #cevapDosyalari", cevapSayaclariniGuncelle);
  $(document).on("input", "#cevap_metni", cevapSayaclariniGuncelle);
  $(document).on("change", "#cevapDosyalari", function () {
    Array.from(this.files || []).forEach(function (file) {
      if (file.size > 10 * 1024 * 1024) Swal.fire("Dosya Çok Büyük", file.name + " 10 MB sınırını aşıyor.", "warning");
    });
  });

  function checkGelenTur() {
    const bilgi = $('input[name="gelen_tur"]:checked').val() === "bilgi";
    const gelen = ($('input[name="evrak_tipi"]').val() || "gelen") === "gelen";
    if (bilgi && gelen) {
      $("#cevap_verildi").prop("checked", false);
      $('input[name="cevap_tarihi"]').val("");
      $('input[name="son_tarih"]').val("");
    }
    const cevapGoster = gelen && !bilgi;
    $("#gelenCevapSection").toggleClass("d-none", !cevapGoster);
    $("#cevapKolon").toggleClass("d-none", !cevapGoster);
    $("#evrakKolonSol, #evrakKolonOrta").toggleClass("col-lg-4", cevapGoster).toggleClass("col-lg-6", !cevapGoster);
    $("#evrakKolonSol").toggleClass("border-end", true);
    $("#evrakKolonOrta").toggleClass("border-end", cevapGoster);
    $("#sonTarihWrap").toggleClass("d-none", bilgi);
    checkCevapVisibility();
  }

  function checkCevapVisibility() {
    const checked = $("#cevap_verildi").is(":checked") && $('input[name="gelen_tur"]:checked').val() !== "bilgi";
    if (checked) {
      $("#cevapTarihiContainer").removeClass("d-none");
    } else {
      $("#cevapTarihiContainer").addClass("d-none");
    }
  }

  // Events
  $(document).on("change", "#ilgili_personel_id, #personel_id", checkBildirimVisibility);
  $(document).on("change", "#cevap_verildi", checkCevapVisibility);
  $(document).on("change", 'input[name="gelen_tur"]', checkGelenTur);
  $(document).on("keyup change", "#plaka", queryAracZimmet);
  $(document).on("change", "input[name='tarih']", queryAracZimmet);
  $(document).on("change", "#konu", checkTrafficFineVisibility);
  $(document).on("change", 'input[name="ceza_hedef_tipi"]', checkTrafficFineTarget);
  $(document).on("keyup change", "#ceza_tutari", function() {
    const val = parseFloat($(this).val()) || 0;
    if (val > 0) {
      const discounted = (val * 0.75).toFixed(2);
      $("#tutar").val(discounted);
    } else {
      $("#tutar").val("");
    }
  });
  $(document).on("change", 'input[name="evrak_tipi"]', function () {
    const tip = $(this).val();
    if ($("#evrak_id").val() === "") $("#evrak_no").val("Kayıtta Alacak");
    checkSectionVisibility();
  });

  $(document).on("change", "#yazi_tipi", updateEditorFont);

  // API Functions
  function loadKonular() {
    removeDeletedOptions();
    $.post(api_url, { action: "get-konular" }, function (response) {
      if (response.status === "success") {
        const select = $("#konu");
        const deleted = getDeletedKonular();
        const existingValues = [];
        select.find("option").each(function () {
          if ($(this).val()) existingValues.push($(this).val());
        });
        response.data.forEach((konu) => {
          if (konu && !existingValues.includes(konu) && !deleted.includes(konu)) {
            select.append(new Option(konu, konu));
          }
        });
        removeDeletedOptions();
        if (select.data('select2')) select.trigger('change.select2');
      }
    });
  }

  function getNextEvrakNo(tip) {
    if ($("#evrak_id").val() !== "") return;
    $.post(api_url, { action: "get-next-evrak-no", tip: tip }, function (response) {
      if (response.status === "success") {
        $("#evrak_no").val(response.next_no);
      }
    });
  }

  // Yeni Evrak Butonu
  $("#btnYeniEvrak").on("click", function () {
    $("#evrakModalLabel").text('Yeni Gelen Evrak Kaydı');
    $("#evrakForm")[0].reset();
    $("#evrak_id").val("");
    setEvrakContent("");
    $("#mevcutDosya").hide();
    gelenDosyalar = [];
    silinenGelenDosyaIds = [];
    gelenDosyalariGoster();
    $("#evrakOcrSonuc").addClass("d-none").empty();
    $('#evrakModal textarea[name="aciklama"]').val("");
    $("#evrakOcrIcerik").removeClass("show");
    $("#evrakOcrPanel .evrak-ocr-baslik").attr("aria-expanded", "false");
    
    // Select2 Reset
    $(".evrak-select2, .evrak-select2-tags, .evrak-select2-multiple").val("").trigger("change");
    $("#yazi_tipi").val("times_new_roman").trigger("change");
    
    $("#personel_bildir, #cevap_verildi").prop("checked", false);
    cevapAlaniniSifirla();
    $("#gelenTurIslem").prop("checked", true);
    $("#cezaHedefArac").prop("checked", true);
    checkTrafficFineTarget();
    cezaOdemeSifirla();
    $("#bildirimContainer, #cevapTarihiContainer, #gidenIliskiSection").addClass("d-none");
    $("#gelenCevapSection, #sonTarihWrap").removeClass("d-none");
    checkGelenTur();
    
    validator.resetForm();
    $(".is-invalid").removeClass("is-invalid");
    
    $("#evrak_no").val("Kayıtta Alacak");
    loadKonular();
    ensureModalInBody();
    $("#evrakModal").modal("show");
  });

  // Evrak Form Submit
  $("#evrakForm").on("submit", function (e) {
    e.preventDefault();
    syncEvrakContent();
    if (!$(this).valid()) return false;
    if (!$("#trafficFineSection").hasClass("d-none")) {
      const target = $('input[name="ceza_hedef_tipi"]:checked').val() || "arac";
      if (target === "personel" && !$("#ceza_personel_id").val()) {
        Swal.fire('Eksik Bilgi', 'Lütfen cezanın yazıldığı personeli seçiniz.', 'warning');
        return false;
      }
      if (target === "arac" && !$("#plaka").val()) {
        Swal.fire('Eksik Bilgi', 'Lütfen cezanın yazıldığı aracı seçiniz.', 'warning');
        return false;
      }
    }
    gelenDosyaAlanlariniGuncelle();
    const formData = new FormData(this);
    gelenDosyalar.forEach(item => {
      if (item.type === "new") formData.append("ek_dosyalari[" + item.key + "]", item.file, item.name);
    });
    const btn = $("#btnEvrakKaydet");
    btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm"></span>');

    $.ajax({
      url: api_url, type: "POST", data: formData, contentType: false, processData: false,
      success: function (response) {
        if (response.status === "success") {
          $("#evrakModal").modal("hide");
          Swal.fire('Başarılı!', response.message, 'success').then(() => location.reload());
        } else {
          Swal.fire('Hata!', response.message, 'error');
          btn.prop("disabled", false).text('Bilgileri Kaydet');
        }
      },
      error: function () {
        btn.prop("disabled", false).text('Bilgileri Kaydet');
        Swal.fire('Hata!', "Sunucu ile iletişim kurulurken bir hata oluştu.", 'error');
      }
    });
  });

  // Evrak Düzenle
  $(document).on("click", ".evrak-duzenle", function () {
    const id = $(this).data("id");
    $.post(api_url, { action: "evrak-detay", id: id }, function (response) {
      if (response.status === "success") {
        const data = response.data;
        $("#evrakModalLabel").text('Evrak Düzenle');
        $("#evrak_id").val(data.id);

        if (data.evrak_tipi === "gelen") $("#tipGelen").prop("checked", true);
        else $("#tipGiden").prop("checked", true);

        if (data.tarih) {
          const d = data.tarih.split("-");
          $('input[name="tarih"]').val(d[2] + "." + d[1] + "." + d[0]);
        }
        if (data.son_tarih && data.son_tarih !== '0000-00-00') {
          const d_son = data.son_tarih.split("-");
          $('input[name="son_tarih"]').val(d_son[2] + "." + d_son[1] + "." + d_son[0]);
        } else {
          $('input[name="son_tarih"]').val('');
        }
        $('input[name="evrak_no"]').val(data.evrak_no);
        $('input[name="kurum_adi"]').val(data.kurum_adi);

        if (data.konu && $("#konu option[value='" + data.konu + "']").length === 0) {
            $("#konu").append(new Option(data.konu, data.konu));
        }
        $("#konu").val(data.konu).trigger("change");
        
        $("#personel_id").val(data.personel_id).trigger("change");
        $("#ilgili_personel_id").val(data.ilgili_personel_id).trigger("change");
        $("#ilgili_evrak_id").val(data.ilgili_evrak_id).trigger("change");
        $("#yazi_tipi").val(data.yazi_tipi || "times_new_roman").trigger("change");
        $("#imza_kullanici_ids").val(data.imza_kullanici_ids || []).trigger("change");
        $("#muhatap_alt_birim").val(data.muhatap_alt_birim || "");
        $("#muhatap_adres").val(data.muhatap_adres || "");
        $("#ilgiler").val(data.ilgiler || "");
        $("#ekler").val(data.ekler || "");
        
        $("#personel_bildir").prop("checked", data.personel_bildirim_durumu == 1);
        $("#cevap_verildi").prop("checked", data.cevap_verildi_mi == 1);
        $('#evrakModal textarea[name="aciklama"]').val($("<div>").html(data.aciklama || "").text());
        cevapAlaniniSifirla();
        (data.cevap_giden || []).forEach(function (g) {
          $("#cevap_giden_ids").append($("<option>").attr("data-ekstra", "1").val(g.id).text(g.text).prop("selected", true));
        });
        $("#cevap_giden_ids").trigger("change");
        $("#cevap_metni").val(data.cevap_metni || "");
        mevcutCevapDosyalari = data.cevap_dosyalari || [];
        cevapDosyalariniGoster();
        $("#cevapDosyaCollapse").toggleClass("show", mevcutCevapDosyalari.length > 0);
        $("#cevapMetinCollapse").toggleClass("show", $.trim(data.cevap_metni || "") !== "");
        $(data.gelen_tur === "bilgi" ? "#gelenTurBilgi" : "#gelenTurIslem").prop("checked", true);
        checkGelenTur();
        
        if (data.cevap_tarihi && data.cevap_tarihi !== '0000-00-00') {
            const d2 = data.cevap_tarihi.split("-");
            $('input[name="cevap_tarihi"]').val(d2[2] + "." + d2[1] + "." + d2[0]);
        }

        const cezaHedefTipi = data.ceza_hedef_tipi || (data.ceza_personel_id ? "personel" : "arac");
        $(`input[name="ceza_hedef_tipi"][value="${cezaHedefTipi}"]`).prop("checked", true);
        checkTrafficFineTarget();
        $("#plaka").val(data.plaka || "").trigger("change");
        $("#ceza_personel_id").val(data.ceza_personel_id || "").trigger("change");
        $("#ceza_tutari").val(data.ceza_tutari || "");
        $("#tutar").val(data.tutar || "");
        cezaOdemeSifirla();
        $("#ceza_odendi").prop("checked", Number(data.ceza_odendi) === 1);
        if (data.ceza_odeme_tarihi && data.ceza_odeme_tarihi !== "0000-00-00") {
          const od = data.ceza_odeme_tarihi.split("-");
          $("#ceza_odeme_tarihi").val(od[2] + "." + od[1] + "." + od[0]);
        }
        $("#ceza_odenen_tutar").val(data.ceza_odenen_tutar || "");
        if (data.ceza_dekont_url) {
          $("#cezaDekontAdi").text(data.ceza_dekont_adi || "Dekont").attr("title", data.ceza_dekont_adi || "");
          $("#cezaDekontGoruntule").attr("href", data.ceza_dekont_url);
          $("#cezaDekontMevcut").removeClass("d-none").addClass("d-flex");
        }
        cezaOdemeAlaniniGuncelle();

        checkSectionVisibility();
        
        setEvrakContent(data.aciklama);
        gelenDosyalar = (data.dosyalar || []).map(item => ({...item, type: item.type || "existing"}));
        silinenGelenDosyaIds = [];
        gelenDosyalariGoster();
        if (data.dosya_yolu && gelenDosyalar.length === 0) $("#mevcutDosya").show().find("a").attr("href", data.dosya_url || data.dosya_yolu);
        else $("#mevcutDosya").hide();

        applyUetsLock(Boolean(data.uets_kisitli));
        ensureModalInBody();
        $("#evrakModal").modal("show");
      }
    });
  });

  // Manuel Bildirim Gönder
  $(document).on("click", ".evrak-bildir-manuel", function () {
    const id = $(this).data("id");
    const personId = $(this).data("personel-id");
    const type = $(this).data("type") || "ilgili";
    const lastNotified = $(this).data("last-notified");
    const btn = $(this);
    const originalIcon = btn.html();

    let text = "Seçili personele evrak bilgileri bildirim ve mail olarak gönderilecektir.";
    if (lastNotified && lastNotified !== "" && lastNotified !== "0000-00-00 00:00:00" && lastNotified !== "null") {
        let formattedDate = lastNotified;
        try {
            const dateParts = lastNotified.split(' ');
            const d = dateParts[0].split('-');
            const t = dateParts[1].split(':');
            formattedDate = d[2] + "." + d[1] + "." + d[0] + " " + t[0] + ":" + t[1];
        } catch (e) {}
        
        text = `En son <b>${formattedDate}</b> tarihinde bildirim yapıldı.<br>Tekrar bildirim yapmak istiyor musunuz?`;
    }

    Swal.fire({
        title: 'Emin misiniz?',
        html: text,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#0ea5e9',
        cancelButtonColor: '#f43f5e',
        confirmButtonText: 'Evet, Gönder',
        cancelButtonText: 'Vazgeç'
    }).then((result) => {
        if (result.isConfirmed) {
            btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm"></span>');
            
            $.post(api_url, { 
                action: "evrak-bildir", 
                id: id, 
                personel_id: personId,
                type: type 
            }, function (response) {
                btn.prop("disabled", false).html(originalIcon);
                if (response.status === "success") {
                    Swal.fire('Başarılı!', response.message, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Hata!', response.message, 'error');
                }
            }).fail(function() {
                btn.prop("disabled", false).html(originalIcon);
                Swal.fire('Hata!', "Sunucu ile iletişim kurulurken bir hata oluştu.", 'error');
            });
        }
    });
  });

  // Evrak Sil
  $(document).on("click", ".evrak-sil", function () {
    const id = $(this).data("id");
    Swal.fire({
        title: 'Emin misiniz?',
        text: "Bu kaydı sildiğinizde geri alamazsınız!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#f43f5e',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Evet, Sil!',
        cancelButtonText: 'Vazgeç'
    }).then((result) => {
        if (result.isConfirmed) {
            $.post(api_url, { action: "evrak-sil", id: id }, function (response) {
                if (response.status === "success") {
                    Swal.fire('Silindi!', response.message, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Hata!', response.message, 'error');
                }
            });
        }
    });
  });

  function updateModalPadesProgress(percent, text, detail, state) {
    const safePercent = Math.max(0, Math.min(100, Number(percent) || 0));
    const $bar = $("#modalPadesProgressBar");
    $("#modalPadesProgress").removeClass("d-none");
    $("#modalPadesProgressText").text(text || "İşlem sürüyor");
    $("#modalPadesProgressPercent").text(safePercent + "%");
    $("#modalPadesProgressDetail").text(detail || "");
    $bar.css("width", safePercent + "%").attr("aria-valuenow", safePercent)
      .toggleClass("progress-bar-animated progress-bar-striped", state !== "success" && state !== "error")
      .toggleClass("bg-success", state !== "error").toggleClass("bg-danger", state === "error");
  }

  function modalPadesOtomatikKep(completed, evrakId, pin) {
    const autoKep = completed?.data?.auto_kep;
    if (!completed?.data?.completed || !autoKep) return Promise.resolve(null);
    if (!autoKep.enabled) {
      const error = new Error(autoKep.error || "Otomatik KEP gönderim bilgileri eksik.");
      error.code = "PADES_OK_KEP_FAILED";
      throw error;
    }
    updateModalPadesProgress(75, "KEP paketi hazırlanıyor", "Son imza tamamlandı. KEP gönderim paketi oluşturuluyor.");
    return $.post(api_url, {
      action: "kep-mime-hazirla", evrak_id: evrakId,
      alici_kep: autoKep.alici_kep, paket_turu: autoKep.paket_turu || "Standart"
    }).then(mime => {
      if (mime.status !== "success" || !mime.eHash || !mime.temp_id) throw new Error(mime.message || "KEP paketi hazırlanamadı.");
      updateModalPadesProgress(84, "KEP paketi imzalanıyor", "Paket aynı akıllı kartla CAdES olarak imzalanıyor.");
      return fetch("http://127.0.0.1:9191/sign", {
        method: "POST", mode: "cors", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ hash: mime.eHash, pin: pin })
      }).then(response => response.json()).then(signature => ({ mime, signature }));
    }).then(({ mime, signature }) => {
      if (!signature || signature.status !== "success" || !signature.signature) throw new Error(signature?.message || "KEP CAdES imzası üretilemedi.");
      updateModalPadesProgress(93, "PTT KEP sistemine gönderiliyor", "İmzalı ileti güvenli kanaldan sevk ediliyor.");
      return $.post(api_url, { action: "kep-smime-sevk", temp_id: mime.temp_id, mesajid: mime.mesajid, signature: signature.signature });
    }).then(sent => {
      if (sent.status !== "success") throw new Error(sent.message || "PTT KEP gönderimi tamamlanamadı.");
      return sent;
    }).catch(error => {
      error.code = "PADES_OK_KEP_FAILED";
      throw error;
    });
  }

  let modalPadesImzaDevam = false;
  let modalEimzaKontrolZamanlayici = null;
  let modalEimzaKontrolSuruyor = false;

  function modalEimzaDurumYaz(durum, baslik, aciklama, indirmeEtiketi) {
    const tema = {
      hazir: { renk: "success", ikon: "bx-check-shield" },
      bekliyor: { renk: "secondary", ikon: "bx-loader-alt bx-spin" },
      kapali: { renk: "danger", ikon: "bx-error" },
    }[durum] || { renk: "secondary", ikon: "bx-info-circle" };
    const eylemler = durum === "kapali"
      ? '<div class="d-flex flex-wrap gap-2 mt-2">'
        + (indirmeEtiketi ? '<a href="downloads/ErsanEImza.jar" download class="btn btn-sm btn-danger d-inline-flex align-items-center gap-1 py-1 px-2 font-size-11"><i class="bx bxs-download"></i>' + indirmeEtiketi + "</a>" : "")
        + '<button type="button" class="btn btn-sm btn-outline-danger bg-white d-inline-flex align-items-center gap-1 py-1 px-2 font-size-11 btn-modal-eimza-yeniden-kontrol"><i class="bx bx-refresh"></i>Tekrar Kontrol Et</button></div>'
      : "";
    $("#modalEimzaAjanDurum")
      .attr("class", "d-flex align-items-start gap-2 p-2 mb-2 rounded-3 border border-" + tema.renk + "-subtle bg-" + tema.renk + "-subtle")
      .html('<span class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0 bg-' + tema.renk + ' text-white" style="width:32px;height:32px"><i class="bx ' + tema.ikon + ' font-size-18"></i></span>'
        + '<div class="min-w-0"><div class="fw-bold font-size-12 text-' + tema.renk + '">' + baslik + "</div>"
        + (aciklama ? '<div class="font-size-11 text-dark mt-1">' + aciklama + "</div>" : "") + eylemler + "</div>");
  }

  function modalEimzaButonDurumu(hazir) {
    $("#btnModalPadesImzala").prop("disabled", !hazir).attr("title", hazir ? "E-İmza ile İmzala" : "E-İmza uygulaması ve akıllı kart hazır olduğunda etkinleşir");
    $("#modal_eimza_pin").prop("disabled", !hazir);
  }

  function modalEimzaKontrolDurdur() {
    if (modalEimzaKontrolZamanlayici) clearInterval(modalEimzaKontrolZamanlayici);
    modalEimzaKontrolZamanlayici = null;
  }

  function modalEimzaDurumKontrol() {
    const $buton = $("#btnModalPadesImzala");
    if (modalPadesImzaDevam || modalEimzaKontrolSuruyor || $buton.hasClass("d-none") || $("#evrakImzaOnayAction").hasClass("d-none")) return;
    modalEimzaKontrolSuruyor = true;
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 4000);
    fetch("http://127.0.0.1:9191/status", { method: "GET", mode: "cors", signal: controller.signal })
      .then(response => response.json())
      .then(agent => ({ agent }), () => ({ agent: null }))
      .then(({ agent }) => {
        clearTimeout(timeoutId);
        modalEimzaKontrolSuruyor = false;
        if (modalPadesImzaDevam) return;
        if (!agent) {
          modalEimzaButonDurumu(false);
          modalEimzaDurumYaz("kapali", "E-İmza ile imzalanamaz: Uygulama çalışmıyor", "Bilgisayarınızda Ersan E-İmza uygulamasını başlatın ve akıllı kartınızı takın. Hazır olduğunda buton otomatik etkinleşir.", "Uygulamayı İndir");
          return;
        }
        if (agent.status !== "success") {
          modalEimzaButonDurumu(false);
          modalEimzaDurumYaz("kapali", "E-İmza ile imzalanamaz: Akıllı kart takılı değil", escapeEvrakHtml(agent.message || "Akıllı kart algılanmadı.") + " Kartınızı takın; algılandığında buton otomatik etkinleşir.");
          return;
        }
        const surum = String(agent.agent_version || "").match(/^(\d+)\.(\d+)/);
        if (!surum || !(Number(surum[1]) > 1 || (Number(surum[1]) === 1 && Number(surum[2]) >= 2))) {
          modalEimzaButonDurumu(false);
          modalEimzaDurumYaz("kapali", "E-İmza uygulaması güncel değil", "PAdES imzası için Ersan E-İmza v1.2.0 veya daha yeni sürüm gereklidir.", "Güncel Sürümü İndir");
          return;
        }
        modalEimzaButonDurumu(true);
        modalEimzaDurumYaz("hazir", "E-İmza hazır", escapeEvrakHtml(agent.owner_name || "Sertifika sahibi") + " adına akıllı kart algılandı. PIN kodunuzu girip imzalayabilirsiniz.");
      });
  }

  $(document).on("click", ".btn-modal-eimza-yeniden-kontrol", function () {
    modalEimzaDurumYaz("bekliyor", "E-İmza kontrol ediliyor", "Ersan E-İmza uygulaması ve akıllı kart aranıyor...");
    modalEimzaDurumKontrol();
  });

  function modalEimzaKontrolBaslat() {
    modalEimzaKontrolDurdur();
    if ($("#btnModalPadesImzala").hasClass("d-none") || $("#evrakImzaOnayAction").hasClass("d-none")) {
      $("#modalEimzaAjanDurum").addClass("d-none");
      return;
    }
    $("#modalEimzaAjanDurum").removeClass("d-none");
    modalEimzaButonDurumu(false);
    modalEimzaDurumYaz("bekliyor", "E-İmza kontrol ediliyor", "Ersan E-İmza uygulaması ve akıllı kart aranıyor...");
    modalEimzaDurumKontrol();
    modalEimzaKontrolZamanlayici = setInterval(modalEimzaDurumKontrol, 5000);
  }

  function startModalPadesSignature(id, button) {
    const pin = String($("#modal_eimza_pin").val() || "").trim();
    if (!pin) {
      $("#modal_eimza_pin").trigger("focus").addClass("is-invalid");
      updateModalPadesProgress(0, "PIN kodu gerekli", "İmzalama işlemine başlamak için E-İmza PIN kodunuzu giriniz.", "error");
      return;
    }
    modalPadesImzaDevam = true;
    $("#modal_eimza_pin").removeClass("is-invalid").prop("disabled", true);
    $("#btnModalPadesImzala, #btnModalImzaIade").prop("disabled", true);
    button.prop("disabled", true);
    updateModalPadesProgress(8, "E-İmza uygulaması kontrol ediliyor", "Akıllı kart ve yerel imza uygulaması aranıyor.");
    fetch("http://127.0.0.1:9191/status", { method: "GET", mode: "cors" })
      .then(response => response.json())
      .catch(() => {
        const offline = new Error("E-İmza servisine ulaşılamadı.");
        offline.code = "EIMZA_AGENT_OFFLINE";
        throw offline;
      })
      .then(agent => {
        if (!agent || agent.status !== "success") throw new Error((agent && agent.message) || "E-imza uygulaması çalışmıyor.");
        const versionMatch = String(agent.agent_version || "").match(/^(\d+)\.(\d+)/);
        const supportedAgent = versionMatch && (Number(versionMatch[1]) > 1 || (Number(versionMatch[1]) === 1 && Number(versionMatch[2]) >= 2));
        if (!supportedAgent) {
          const error = new Error("PAdES için Ersan E-İmza v1.2.0 veya daha yeni bir sürüm gereklidir.");
          error.code = "EIMZA_AGENT_UPDATE_REQUIRED";
          throw error;
        }
        updateModalPadesProgress(20, "Akıllı kart hazır", (agent.owner_name || "Sertifika sahibi") + " adına imzalama başlatılıyor.");
        updateModalPadesProgress(30, "İmzalanacak PDF hazırlanıyor", "Sunucu değişmez evrak sürümünü hazırlıyor.");
        return $.post(api_url, { action: "evrak-pades-hazirla", id: id }).then(prepared => {
          if (prepared.status !== "success" || !prepared.data?.pdf || !prepared.data?.temp_id) throw new Error(prepared.message || "PDF hazırlanamadı.");
          updateModalPadesProgress(48, "PAdES imzası oluşturuluyor", "PDF akıllı kart ile güvenli elektronik olarak imzalanıyor.");
          return fetch("http://127.0.0.1:9191/sign-pdf", {
            method: "POST", mode: "cors", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ pdf: prepared.data.pdf, pin: pin, signer_name: prepared.data.signer_name, reason: prepared.data.reason, location: prepared.data.location })
          }).then(response => response.json()).then(signed => ({ signed, tempId: prepared.data.temp_id, pin }));
        });
      }).then(payload => {
        if (!payload.signed || payload.signed.status !== "success" || !payload.signed.signed_pdf) throw new Error(payload.signed?.message || "Kart PAdES imzası üretemedi.");
        updateModalPadesProgress(65, "İmza doğrulanıyor", "PAdES imzası ve sertifika bilgileri sunucuda kontrol ediliyor.");
        return $.post(api_url, { action: "evrak-pades-tamamla", id: id, temp_id: payload.tempId, signed_pdf: payload.signed.signed_pdf })
          .then(completed => {
            if (completed.status !== "success") throw new Error(completed.message || "PAdES imzası kabul edilmedi.");
            return modalPadesOtomatikKep(completed, id, payload.pin).then(sent => ({ completed, sent }));
          });
      }).then(result => {
        const detail = result.sent ? "İmza doğrulandı. PTT Takip Kodu: " + (result.sent.kep_id || "-") : result.completed.message;
        updateModalPadesProgress(100, result.sent ? "İmzalandı ve KEP ile gönderildi" : "E-İmza tamamlandı", detail, "success");
        $("#modal_eimza_pin").val("");
        setTimeout(() => location.reload(), 1800);
      }).catch(error => {
        const signatureAlreadyCompleted = error?.code === "PADES_OK_KEP_FAILED";
        if (!signatureAlreadyCompleted) {
          modalPadesImzaDevam = false;
          $("#modal_eimza_pin, #btnModalPadesImzala, #btnModalImzaIade").prop("disabled", false);
          $("#modal_eimza_pin").val("").trigger("focus");
          modalEimzaDurumKontrol();
        }
        if (error?.code === "EIMZA_AGENT_OFFLINE") {
          updateModalPadesProgress(0, "E-İmza servisi çalışmıyor", "Ersan E-İmza uygulaması açık değil veya akıllı kart takılı değil.", "error");
          Swal.fire({
            icon: "warning",
            title: "E-İmza Servisi Kapalı",
            html: 'Bilgisayarınızdaki <b>Ersan E-İmza</b> uygulaması çalışmıyor.<br>Uygulamayı başlatıp akıllı kartınızın takılı olduğundan emin olun, ardından tekrar deneyin.<br><a href="downloads/ErsanEImza.jar" download class="fw-semibold"><i class="bx bxs-download me-1"></i>Uygulamayı İndir (.jar)</a>',
            confirmButtonText: "Tamam",
            confirmButtonColor: "#556ee6"
          });
        } else if (error?.code === "EIMZA_AGENT_UPDATE_REQUIRED") {
          updateModalPadesProgress(0, "E-İmza uygulamasını güncelleyin", "PAdES için Ersan E-İmza v1.2.0 gereklidir.", "error");
        } else if (error?.code === "PADES_OK_KEP_FAILED") {
          updateModalPadesProgress(100, "İmza tamamlandı, KEP gönderilemedi", error.message + " Evrak imzalı olarak kaydedildi.", "error");
          setTimeout(() => location.reload(), 2500);
        } else {
          updateModalPadesProgress(0, "E-İmza işlemi tamamlanamadı", error.message || "Bilinmeyen imza hatası.", "error");
        }
      });
  }

  $(document).on("click", "#btnModalMobilImza", function (event) {
    event.preventDefault();
    const id = $(this).data("id");
    if (!id || !window.MobilImza) return;
    window.MobilImza.baslat({ id: id, apiUrl: "views/evrak-takip/api.php", swal: Swal, onSuccess: () => location.reload() });
  });

  $(document).on("click", ".evrak-e-imza-onayla, #btnModalPadesImzala", function (event) {
    event.preventDefault();
    event.stopPropagation();
    if (this.id !== "btnModalPadesImzala") {
      const $previewBadge = $(this).closest("tr").find(".evrak-imza-onizle").first();
      if ($previewBadge.length) $previewBadge.trigger("click");
      else showPdfFromRequest({ type: "GET", data: { id: $(this).data("id") } }, true);
      return;
    }
    startModalPadesSignature($(this).data("id"), $(this));
  });

  $(document).on("click", ".evrak-onaya-sun", function () {
    const button = $(this);
    const tur = button.data("tur");
    Swal.fire({
      title: tur + " ile Onaya Sun",
      html: "Evrak imzacıların onayına sunulacak ve süreç tamamlanana kadar içeriği değiştirilemeyecek.",
      icon: "question",
      showCancelButton: true,
      confirmButtonColor: "#556ee6",
      cancelButtonColor: "#64748b",
      confirmButtonText: "Onaya Sun",
      cancelButtonText: "Vazgeç"
    }).then((result) => {
      if (!result.isConfirmed) return;
      $.post(api_url, { action: button.data("action"), id: button.data("id") }, function (response) {
        if (response.status === "success") {
          Swal.fire("Onaya Sunuldu", response.message, "success").then(() => location.reload());
        } else {
          Swal.fire("Hata", response.message || "Onaya sunulamadı.", "error");
        }
      }, "json").fail((xhr) => Swal.fire("Hata", (xhr.responseJSON && xhr.responseJSON.message) || "Sunucu ile iletişim kurulamadı.", "error"));
    });
  });

  // E-İmza Geri Al
  $(document).on("click", ".evrak-e-imza-geri-al", function () {
    const id = $(this).data("id");
    Swal.fire({
        title: 'Evrakı Üzerime Geri Al',
        html: "Elektronik imza süreci iptal edilecek ve evrak <b>taslak</b> durumuna dönecek.<br>Alınmış tüm imzalar sıfırlanır ve işlem kayıt altına alınır.",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#0ea5e9',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Evet, Geri Al',
        cancelButtonText: 'Vazgeç'
    }).then((result) => {
        if (result.isConfirmed) {
            $.post(api_url, { action: "evrak-e-imza-geri-al", id: id }, function (response) {
                if (response.status === "success") {
                    Swal.fire('Geri Alındı!', response.message, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Hata!', response.message, 'error');
                }
            }).fail(() => Swal.fire('Hata!', "Sunucu ile iletişim kurulamadı.", 'error'));
        }
    });
  });

  // E-İmza İade Et
  $(document).on("click", ".evrak-e-imza-iade", function () {
    const button = $(this);
    Swal.fire({
        title: 'Düzeltilmek Üzere İade Et',
        html: "Evrak imzalanmadan <b>taslak</b> durumuna döndürülecek ve gerekçe evrakı hazırlayan kullanıcıya bildirilecek.",
        input: 'textarea',
        inputLabel: 'İade gerekçesi',
        inputPlaceholder: 'Örnek: İlgi bölümündeki esas numarası hatalı, düzeltilip yeniden gönderilmeli.',
        inputAttributes: { maxlength: 2000, rows: 4 },
        showCancelButton: true,
        confirmButtonColor: '#f43f5e',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'İade Et',
        cancelButtonText: 'Vazgeç',
        inputValidator: value => (!value || value.trim().length < 5) ? 'Gerekçeyi en az 5 karakter olacak şekilde yazınız.' : undefined,
        didOpen: () => $(".swal2-container").css("z-index", 20000)
    }).then((result) => {
        if (!result.isConfirmed) return;
        $.post(api_url, { action: "evrak-e-imza-iade", id: button.data("id"), gerekce: result.value }, function (response) {
            if (response.status === "success") {
                Swal.fire({icon: 'success', title: 'İade Edildi', text: response.message, didOpen: () => $(".swal2-container").css("z-index", 20000)}).then(() => location.reload());
            } else {
                Swal.fire('Hata!', response.message, 'error');
            }
        }).fail(() => Swal.fire('Hata!', "Sunucu ile iletişim kurulamadı.", 'error'));
    });
  });

  // Popover E-İmza Akışı
  document.querySelectorAll("#evrakTable [data-onay-akis]").forEach(function (rozet) {
    new bootstrap.Popover(rozet, {
      container: "body",
      html: true,
      trigger: "hover focus",
      placement: "left",
      customClass: "onay-akis-popover",
      title: "E-İmza Onay Akışı",
      content: rozet.getAttribute("data-onay-akis")
    });
  });

  // DataTables Özel Filtreleri
  let imzaFiltresiAktif = false;
  let activeApprovalFilter = "";
  let activeQuickFilter = "all";

  $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
    if (settings.nTable.id !== "evrakTable") return true;
    if (settings.oFeatures && settings.oFeatures.bServerSide) return true;
    
    const row = $(settings.aoData[dataIndex].nTr);

    // İmzamı bekleyen filtresi
    if (imzaFiltresiAktif && row.attr("data-imza-bekliyor") !== "1") {
      return false;
    }

    // KPI Hızlı Filtreleri
    if (activeQuickFilter === "gelen") {
      return row.attr("data-tip") === "gelen";
    }
    if (activeQuickFilter === "giden") {
      return row.attr("data-tip") === "giden";
    }
    if (activeQuickFilter === "cevap_bekleyen") {
      return row.attr("data-tip") === "gelen" && row.attr("data-cevap") === "BEKLEMEDE";
    }

    return true;
  });

  // DataTable Başlatma
  let evrakDataTable = null;
  if ($("#evrakTable").length > 0) {
    const baseOptions = typeof getDatatableOptions === "function" ? getDatatableOptions() : {};
    const dtOptions = typeof applyLengthStateSave === "function" ? applyLengthStateSave({
      ...baseOptions,
      responsive: false,
      processing: true,
      serverSide: true,
      ajax: {
        url: api_url,
        type: "POST",
        data: function (data) {
          data.action = "evrak-listesi";
          data.quick_filter = activeQuickFilter;
          data.signature_only = imzaFiltresiAktif ? 1 : 0; data.approval_filter = activeApprovalFilter; data.icerik_ara = ($("#filterIcerikAra").val() || "").trim();
        }
      },
      order: [[3, "desc"]],
      drawCallback: function () {
        document.querySelectorAll("#evrakTable [data-onay-akis]").forEach(function (element) {
          if (!bootstrap.Popover.getInstance(element)) new bootstrap.Popover(element, {container: "body", html: true, trigger: "hover focus", placement: "left", customClass: "onay-akis-popover", title: "E-İmza Onay Akışı", content: element.getAttribute("data-onay-akis")});
        });
      },
      columnDefs: [
        { targets: 3, type: "date" },
        { targets: [0, 11, 12], orderable: false }
      ]
    }) : {
      processing: true,
      serverSide: true,
      ajax: { url: api_url, type: "POST", data: function (data) { data.action = "evrak-listesi"; data.quick_filter = activeQuickFilter; data.signature_only = imzaFiltresiAktif ? 1 : 0; data.approval_filter = activeApprovalFilter; data.icerik_ara = ($("#filterIcerikAra").val() || "").trim(); } },
      order: [[3, "desc"]],
      columnDefs: [
        { targets: 3, type: "date" },
        { targets: [0, 11, 12], orderable: false }
      ],
      language: { url: "assets/libs/datatables.net/js/tr.json" }
    };

    evrakDataTable = $("#evrakTable").DataTable(dtOptions);
  }

  // KPI Hızlı Filtre Butonları
  $(".status-quick-filter").on("click", function () {
    $(".status-quick-filter").removeClass("active");
    $(this).addClass("active");
    activeQuickFilter = $(this).data("filter-tip") || "all";
    if (evrakDataTable) {
      evrakDataTable.draw();
    }
  });

  let icerikAraTimer = null;
  $("#filterIcerikAra").on("input", function () {
    $("#btnClearIcerikAra").toggle($(this).val().trim().length > 0);
    clearTimeout(icerikAraTimer);
    icerikAraTimer = setTimeout(function () { if (evrakDataTable) evrakDataTable.draw(); }, 350);
  });
  $("#btnClearIcerikAra").on("click", function () {
    $("#filterIcerikAra").val("").trigger("input");
  });

  $(".approval-quick-filter").on("click", function () {
    const selected = String($(this).data("approval"));
    activeApprovalFilter = activeApprovalFilter === selected ? "" : selected;
    $(".approval-quick-filter").each(function () {
      const active = String($(this).data("approval")) === activeApprovalFilter;
      $(this).toggleClass("active btn-secondary text-white", active).toggleClass("btn-outline-secondary bg-white", !active).attr("aria-pressed", active ? "true" : "false");
    });
    if (evrakDataTable) {
      evrakDataTable.draw();
    }
  });

  // İmza Filtresi Butonu
  $("#btnImzaFiltre").on("click", function () {
    imzaFiltresiAktif = !imzaFiltresiAktif;
    $(this)
      .toggleClass("btn-warning btn-outline-dark")
      .html(imzaFiltresiAktif
        ? '<i class="bx bx-x me-1"></i> Filtreyi Kaldır'
        : '<i class="bx bx-filter-alt me-1"></i> Sadece Bunları Göster');
    if (evrakDataTable) {
      evrakDataTable.draw();
    }
  });

  const EXPORT_BASLIKLAR = ["#", "Tip", "KEP Durumu", "Tarih", "Konu / Evrak No", "Gelen/Giden Kurum", "İşlem Yapan Personel", "Zimmetli (Ofis)", "İlgili Personel", "Cevap", "E-İmza", "Dosya"];

  function hucreMetni(html) {
    const kap = document.createElement("div");
    kap.innerHTML = String(html == null ? "" : html);
    kap.querySelectorAll("style, script, .dropdown-menu").forEach(function (el) { el.remove(); });
    return (kap.textContent || "").replace(/\s+/g, " ").trim();
  }

  async function tumSatirlariGetir() {
    if (!evrakDataTable) throw new Error("Tablo hazır değil.");
    const temel = evrakDataTable.ajax.params();
    const satirlar = [];
    let baslangic = 0;
    let toplam = null;
    while (toplam === null || baslangic < toplam) {
      const istek = Object.assign({}, temel, { start: baslangic, length: 100, draw: 0 });
      const yanit = await $.ajax({ url: api_url, type: "POST", data: istek, dataType: "json" });
      toplam = Number(yanit.recordsFiltered) || 0;
      const veri = yanit.data || [];
      if (!veri.length) break;
      veri.forEach(function (satir) {
        satirlar.push(EXPORT_BASLIKLAR.map(function (_, i) { return hucreMetni(satir[i]); }));
      });
      baslangic += veri.length;
    }
    return satirlar;
  }

  function exportDurumGoster(metin) {
    Swal.fire({ title: metin, allowOutsideClick: false, showConfirmButton: false, didOpen: function () { Swal.showLoading(); } });
  }

  $(document).on("click", "#btnHeaderExportExcel, #btnDropdownExportExcel", async function () {
    exportDurumGoster("Excel hazırlanıyor...");
    try {
      const satirlar = await tumSatirlariGetir();
      if (!satirlar.length) { Swal.fire("Bilgi", "Aktarılacak kayıt bulunamadı.", "info"); return; }
      if (typeof XLSX === "undefined") {
        await $.ajax({ url: "https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js", dataType: "script", cache: true });
      }
      const sayfa = XLSX.utils.aoa_to_sheet([EXPORT_BASLIKLAR].concat(satirlar));
      sayfa["!cols"] = [6, 14, 16, 12, 44, 32, 22, 20, 22, 12, 14, 12].map(function (w) { return { wch: w }; });
      const kitap = XLSX.utils.book_new();
      XLSX.utils.book_append_sheet(kitap, sayfa, "Evrak Listesi");
      XLSX.writeFile(kitap, "evrak_listesi_" + new Date().toISOString().slice(0, 10) + ".xlsx");
      Swal.close();
    } catch (e) {
      console.error(e);
      Swal.fire("Hata", "Excel dosyası oluşturulamadı.", "error");
    }
  });

  $(document).on("click", "#btnHeaderPrint, #btnDropdownPrint", async function () {
    exportDurumGoster("Liste hazırlanıyor...");
    try {
      const satirlar = await tumSatirlariGetir();
      if (!satirlar.length) { Swal.fire("Bilgi", "Yazdırılacak kayıt bulunamadı.", "info"); return; }
      const esc = function (v) { return $("<div>").text(v).html(); };
      const baslik = "<tr>" + EXPORT_BASLIKLAR.map(function (h) { return "<th>" + esc(h) + "</th>"; }).join("") + "</tr>";
      const govde = satirlar.map(function (s) { return "<tr>" + s.map(function (h) { return "<td>" + esc(h) + "</td>"; }).join("") + "</tr>"; }).join("");
      const pencere = window.open("", "_blank");
      if (!pencere) { Swal.fire("Uyarı", "Açılır pencere engellendi. Lütfen izin verin.", "warning"); return; }
      pencere.document.write('<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>Evrak Listesi</title><style>@page{size:A4 landscape;margin:10mm}body{font-family:Arial,sans-serif;font-size:10px;color:#111}h1{font-size:15px;margin:0 0 4px}p{margin:0 0 10px;color:#555}table{width:100%;border-collapse:collapse}th,td{border:1px solid #999;padding:4px 5px;text-align:left;vertical-align:top}th{background:#eee;font-weight:700}thead{display:table-header-group}tr{page-break-inside:avoid}</style></head><body><h1>Evrak Listesi</h1><p>' + esc(new Date().toLocaleString("tr-TR")) + " — " + satirlar.length + ' kayıt</p><table><thead>' + baslik + "</thead><tbody>" + govde + "</tbody></table></body></html>");
      pencere.document.close();
      pencere.focus();
      Swal.close();
      setTimeout(function () { try { pencere.print(); } catch (e) {} }, 400);
    } catch (e) {
      console.error(e);
      Swal.fire("Hata", "Liste yazdırılamadı.", "error");
    }
  });

  // PDF Önizleme İşlemleri
  function formatImzaTarihi(value) {
    if (!value) return "";
    const parsed = new Date(String(value).replace(" ", "T"));
    return Number.isNaN(parsed.getTime()) ? String(value) : parsed.toLocaleString("tr-TR");
  }

  function renderImzaPanel(evrak) {
    const signatures = Array.isArray(evrak.imza_akisi) ? evrak.imza_akisi : [];
    const signedCount = signatures.filter(item => item.durum === "onaylandi").length;
    $("#evrakImzaBelgeBaslik").text(evrak.konu || "Resmî yazı");
    $("#evrakImzaBelgeMeta").text("Evrak No: " + (evrak.evrak_no || "-") + " • " + signedCount + "/" + signatures.length + " imza");

    const signerHtml = signatures.map((item, index) => {
      const signed = item.durum === "onaylandi";
      const isCurrent = !signed && signatures.slice(0, index).every(previous => previous.durum === "onaylandi");
      const iconBoxClass = signed ? "bg-success text-white" : (isCurrent ? "bg-warning text-dark" : "bg-secondary-subtle text-secondary");
      const iconClass = signed ? "bx-check" : (isCurrent ? "bx-time-five" : "bx-user");
      const state = signed ? "İmzalandı" : (isCurrent && evrak.onay_durumu === "onay_bekliyor" ? "İmza bekleniyor" : "Sırasını bekliyor");
      const certificate = signed && item.sertifika_ozne
        ? '<div class="text-muted mt-1 text-break" style="font-size:10px" title="' + escapeEvrakHtml(item.sertifika_ozne) + '">Sertifika doğrulandı · ' + escapeEvrakHtml(item.imza_turu || "PAdES") + '</div>'
        : "";
      return '<div class="d-flex gap-2 mb-3"><span class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0 ' + iconBoxClass + '" style="width:30px;height:30px"><i class="bx ' + iconClass + '"></i></span>'
        + '<div class="min-w-0"><div class="fw-semibold text-dark font-size-12">' + escapeEvrakHtml(item.sira + ". " + item.adi_soyadi) + '</div>'
        + (item.unvan ? '<div class="text-muted font-size-11">' + escapeEvrakHtml(item.unvan) + '</div>' : '')
        + '<div class="' + (signed ? 'text-success' : (isCurrent ? 'text-warning' : 'text-muted')) + ' font-size-11">' + state
        + (item.onay_tarihi ? ' · ' + escapeEvrakHtml(formatImzaTarihi(item.onay_tarihi)) : '') + '</div>' + certificate + '</div></div>';
    }).join("") || '<div class="text-muted font-size-12">İmzacı kaydı bulunamadı.</div>';

    const events = [];
    if (evrak.olusturma_tarihi) events.push({label: "Evrak oluşturuldu", date: evrak.olusturma_tarihi, color: "primary"});
    if (signatures[0] && signatures[0].akisa_eklenme_tarihi) events.push({label: "E-imza onayına sunuldu", date: signatures[0].akisa_eklenme_tarihi, color: "info"});
    signatures.filter(item => item.onay_tarihi).forEach(item => events.push({label: item.sira + ". imza tamamlandı — " + item.adi_soyadi, date: item.onay_tarihi, color: "success"}));
    if (evrak.e_imza_iade_tarihi) events.push({label: "Evrak düzeltme için iade edildi" + (evrak.e_imza_iade_gerekcesi ? ": " + evrak.e_imza_iade_gerekcesi : ""), date: evrak.e_imza_iade_tarihi, color: "danger"});
    if (evrak.e_imza_onay_tarihi) events.push({label: "Tüm elektronik imzalar tamamlandı", date: evrak.e_imza_onay_tarihi, color: "success"});
    events.sort((a, b) => new Date(String(a.date).replace(" ", "T")) - new Date(String(b.date).replace(" ", "T")));
    const timelineHtml = events.map(event => '<div class="d-flex gap-2 mb-3"><span class="rounded-circle bg-' + event.color + ' flex-shrink-0 mt-1" style="width:9px;height:9px"></span><div><div class="text-dark font-size-11">' + escapeEvrakHtml(event.label) + '</div><div class="text-muted" style="font-size:10px">' + escapeEvrakHtml(formatImzaTarihi(event.date)) + '</div></div></div>').join("");
    $("#evrakImzaSignerList").html(signerHtml);
    $("#evrakImzaTimeline").html(timelineHtml || '<div class="text-muted font-size-12">İşlem tarihçesi bulunamadı.</div>');
    const mobilImzaTuru = evrak.onay_turu === "mobil_imza";
    $("#evrakImzaOnayAction").toggleClass("d-none", !evrak.imza_sirasi_bende || !["eimza", "mobil_imza"].includes(evrak.onay_turu) || (mobilImzaTuru && !$("#btnModalMobilImza").length));
    $("#modal_eimza_pin").closest(".mb-2").toggleClass("d-none", mobilImzaTuru);
    $("#btnModalPadesImzala").toggleClass("d-none", mobilImzaTuru);
    $("#btnModalMobilImza").data("id", evrak.id || "").attr("data-id", evrak.id || "");
    $("#modal_eimza_pin").val("").removeClass("is-invalid").prop("disabled", false);
    $("#modalPadesProgress").addClass("d-none");
    updateModalPadesProgress(0, "İşlem hazırlanıyor", "");
    $("#modalPadesProgress").addClass("d-none");
    $("#btnModalPadesImzala").data("id", evrak.id || "").attr("data-id", evrak.id || "");
    $("#btnModalImzaIade").data("id", evrak.id || "").attr("data-id", evrak.id || "").prop("disabled", false);
    $("#evrakImzaPanelLoader").addClass("d-none");
    $("#evrakImzaPanelContent").removeClass("d-none");
    modalPadesImzaDevam = false;
    modalEimzaKontrolBaslat();
  }

  function showPdfFromRequest(request, withSignaturePanel) {
    clearPdfObjectUrl();
    $("#evrakImzaPanel").toggleClass("d-none", !withSignaturePanel).toggleClass("evrak-imza-panel-visible", !!withSignaturePanel);
    $("#evrakImzaPanelLoader").toggleClass("d-none", !withSignaturePanel);
    $("#evrakImzaPanelContent").addClass("d-none");
    if (withSignaturePanel) {
      $("#evrakImzaBelgeBaslik").text("İmza bilgileri yükleniyor");
      $("#evrakImzaBelgeMeta").empty();
    }
    $("#evrakPdfLoader").removeClass("d-none");
    if ($("body > #evrakPdfModal").length > 1) {
      $("body > #evrakPdfModal").not(":last").remove();
    }
    $("#evrakPdfModal").appendTo("body").modal("show");

    $.ajax({
      ...request,
      url: "views/evrak-takip/pdf.php",
      xhrFields: { responseType: "blob" },
      success: function (blob) {
        if (blob.type !== "application/pdf") {
          blob.text().then(message => Swal.fire("Hata!", message || "PDF oluşturulamadı.", "error"));
          $("#evrakPdfModal").modal("hide");
          return;
        }
        evrakPdfObjectUrl = URL.createObjectURL(blob);
        $("#evrakPdfFrame").attr("src", evrakPdfObjectUrl).show();
        $("#evrakPdfYeniSekme").attr("href", evrakPdfObjectUrl).removeClass("d-none");
        $("#evrakPdfLoader").addClass("d-none");
      },
      error: function (xhr) {
        $("#evrakPdfModal").modal("hide");
        const response = xhr.response;
        if (response instanceof Blob) {
          response.text().then(message => Swal.fire("Hata!", message || "PDF oluşturulamadı.", "error"));
        } else {
          Swal.fire("Hata!", "PDF oluşturulamadı.", "error");
        }
      }
    });
  }

  const fileMenuHome = new WeakMap();
  document.addEventListener("show.bs.dropdown", function (event) {
    const toggle = event.target;
    const menu = toggle.nextElementSibling;
    if (!menu || !menu.classList || !menu.classList.contains("dropdown-menu") || !toggle.closest("#evrakTable")) return;
    menu.classList.add("evrak-body-menu");
    const dropdown = bootstrap.Dropdown.getInstance(toggle);
    if (dropdown) dropdown._config.popperConfig = function (defaultConfig) { return Object.assign({}, defaultConfig, { strategy: "fixed" }); };
    fileMenuHome.set(toggle, { parent: menu.parentNode, menu: menu });
    document.body.appendChild(menu);
  });
  document.addEventListener("hidden.bs.dropdown", function (event) {
    const home = fileMenuHome.get(event.target);
    if (!home) return;
    home.parent.appendChild(home.menu);
    fileMenuHome.delete(event.target);
  });

  $(document).on("click", ".evrak-pdf-goruntule", function () {
    showPdfFromRequest({ type: "GET", data: { id: $(this).data("id") } }, false);
  });

  $(document).on("click", ".evrak-imza-onizle", function (event) {
    event.preventDefault();
    event.stopPropagation();
    const id = $(this).data("id");
    const popover = bootstrap.Popover.getInstance(this);
    if (popover) popover.hide();
    showPdfFromRequest({ type: "GET", data: { id: id } }, true);
    $.post(api_url, { action: "evrak-detay", id: id }, function (response) {
      if (response.status === "success") renderImzaPanel(response.data || {});
      else throw new Error(response.message || "İmza bilgileri alınamadı.");
    }, "json").fail(function () {
      $("#evrakImzaPanelLoader").addClass("d-none");
      $("#evrakImzaSignerList").html('<div class="alert alert-danger font-size-12 mb-0">İmza bilgileri yüklenemedi.</div>');
      $("#evrakImzaTimeline").empty();
      $("#evrakImzaPanelContent").removeClass("d-none");
    });
  });

  $(document).on("click", "#btnPdfTamEkran", function () {
    const $dialog = $("#evrakPdfModal .modal-dialog");
    const $iframe = $("#evrakPdfFrame");
    const isFullscreen = $dialog.hasClass("modal-fullscreen");

    if (isFullscreen) {
      $dialog.removeClass("modal-fullscreen").addClass("modal-xl modal-dialog-centered");
      $iframe.css("height", "72vh");
      $(this).html('<i class="bx bx-fullscreen"></i> <span>Tam Ekran</span>');
    } else {
      $dialog.removeClass("modal-xl modal-dialog-centered").addClass("modal-fullscreen");
      $iframe.css("height", "calc(100vh - 130px)");
      $(this).html('<i class="bx bx-exit-fullscreen"></i> <span>Küçült</span>');
    }
  });

  function resetPdfModalState() {
    modalEimzaKontrolDurdur();
    modalPadesImzaDevam = false;
    $("#modalEimzaAjanDurum").empty();
    clearPdfObjectUrl();
    const $dialog = $("#evrakPdfModal .modal-dialog");
    $dialog.removeClass("modal-fullscreen").addClass("modal-xl modal-dialog-centered");
    $("#evrakPdfFrame").css("height", "72vh");
    $("#btnPdfTamEkran").html('<i class="bx bx-fullscreen"></i> <span>Tam Ekran</span>');
    $("#evrakImzaPanel").addClass("d-none").removeClass("evrak-imza-panel-visible");
    $("#evrakImzaPanelContent").addClass("d-none");
    $("#evrakImzaOnayAction").addClass("d-none");
    $("#btnModalPadesImzala").data("id", "").attr("data-id", "").prop("disabled", false);
    $("#btnModalImzaIade").data("id", "").attr("data-id", "").prop("disabled", false);
    $("#modal_eimza_pin").val("").removeClass("is-invalid").prop("disabled", false);
    $("#modalPadesProgress").addClass("d-none");
  }

  $(document).on("hidden.bs.modal", "#evrakPdfModal", resetPdfModalState);

  // ==========================================
  // UETS / KEP İŞLEMLERİ
  // ==========================================

  function updateUetsSelectionSummary() {
    const selectedCount = $(".uets-incoming-check:checked").length;
    const availableCount = $(".uets-incoming-check:not(:disabled)").length;
    $("#uetsSelectionSummary").text(selectedCount + " / " + availableCount + " uygun evrak seçildi");
    $("#btnUetsSelectedImport").prop("disabled", selectedCount === 0);
    $("#uetsSelectAll").prop("checked", availableCount > 0 && selectedCount === availableCount);
  }

  function renderUetsIncomingRows(rows) {
    const $body = $("#uetsGelenSecimBody").empty();
    if (!Array.isArray(rows) || rows.length === 0) {
      $body.append($("<tr>").append($("<td>", {
        colspan: 5,
        class: "text-center text-muted py-5",
        text: "UETS'te aktarılabilecek gelen evrak bulunamadı.",
      })));
      updateUetsSelectionSummary();
      return;
    }

    rows.forEach(function (row) {
      const disabled = Boolean(row.aktarildi);
      const $check = $("<input>", {
        type: "checkbox",
        class: "form-check-input uets-incoming-check",
        value: row.selection_id || "",
        disabled: disabled,
        "aria-label": (row.konu || "UETS evrakı") + " seç",
      });
      const $status = $("<div>");
      if (row.aktarildi) {
        $status.append($("<span>", { class: "badge bg-success-subtle text-success border border-success-subtle", text: "Zaten aktarıldı" }));
      } else if (row.olasi_mukerrer) {
        const matchNo = row.eslesen_evrak && row.eslesen_evrak.evrak_no ? " (No: " + row.eslesen_evrak.evrak_no + ")" : "";
        $status.append($("<span>", { class: "badge bg-warning-subtle text-warning border border-warning-subtle", text: "Manuel kayıt eşleşmesi" }));
        $status.append($("<small>", { class: "d-block text-muted mt-1", text: "Aktarmadan önce kontrol edin" + matchNo }));
      } else {
        $status.append($("<span>", { class: "badge bg-primary-subtle text-primary border border-primary-subtle", text: row.durum || "Yeni" }));
      }

      const $sender = $("<div>").append($("<span>", { class: "d-block fw-semibold", text: row.gonderen || "-" }));
      if (row.gonderen_uets) {
        $sender.append($("<small>", { class: "text-muted font-monospace", text: row.gonderen_uets }));
      }
      const $tr = $("<tr>").toggleClass("table-warning", Boolean(row.olasi_mukerrer) && !disabled);
      $tr.append($("<td>", { class: "text-center" }).append($check));
      $tr.append($("<td>", { text: row.tarih || "-" }));
      $tr.append($("<td>").append($("<span>", { class: "fw-semibold", text: row.konu || "Konusuz Tebligat" })));
      $tr.append($("<td>").append($sender));
      $tr.append($("<td>").append($status));
      $body.append($tr);
    });
    updateUetsSelectionSummary();
  }

  $(document).on("change", ".uets-incoming-check", updateUetsSelectionSummary);
  $("#uetsSelectAll").on("change", function () {
    $(".uets-incoming-check:not(:disabled)").prop("checked", this.checked);
    updateUetsSelectionSummary();
  });

  // 1. UETS Senkronize Et: önce canlı listeyi getir, kullanıcı seçimini bekle
  $("#btnUetsSync").on("click", function () {
    Swal.fire({ title: "UETS Evrakları Alınıyor...", text: "Gelen evrak listesi kontrol ediliyor.", allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "uets-senkronize-et" },
      dataType: "json",
    }).done(function (res) {
      if (res.status !== "success") {
        Swal.fire("Hata", res.message || "UETS evrakları alınamadı.", "error");
        return;
      }
      const fetchErrors = Array.isArray(res.hatalar) ? res.hatalar.filter(Boolean) : [];
      if ((!Array.isArray(res.data) || res.data.length === 0) && fetchErrors.length) {
        Swal.fire("UETS Evrakları Alınamadı", fetchErrors.join("\n"), "error");
        return;
      }
      Swal.close();
      $("#uetsSelectAll").prop("checked", false);
      $("#uetsFetchWarning")
        .toggleClass("d-none", fetchErrors.length === 0)
        .text(fetchErrors.length ? "Bazı UETS durumları alınamadı: " + fetchErrors.join(" • ") : "");
      renderUetsIncomingRows(res.data || []);
      $("#modalUetsGelenSecim").modal("show");
    }).fail(function (xhr) {
      const message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "UETS senkronizasyon servisine bağlanılamadı.";
      Swal.fire("Hata", message, "error");
    });
  });

  $("#btnUetsSelectedImport").on("click", function () {
    const selectionIds = $(".uets-incoming-check:checked").map(function () { return this.value; }).get();
    if (!selectionIds.length) return;
    const $button = $(this).prop("disabled", true);
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "uets-secilenleri-aktar", selection_ids: selectionIds },
      dataType: "json",
    }).done(function (res) {
      if (res.status !== "success") {
        Swal.fire("Hata", res.message || "Seçilen evraklar aktarılamadı.", "error");
        return;
      }
      $("#modalUetsGelenSecim").modal("hide");
      Swal.fire("Aktarım Tamamlandı", res.message || "Seçilen UETS evrakları aktarıldı.", "success").then(() => location.reload());
    }).fail(function (xhr) {
      const message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "Aktarım sırasında sunucu hatası oluştu.";
      Swal.fire("Hata", message, "error");
    }).always(function () {
      $button.prop("disabled", false);
      updateUetsSelectionSummary();
    });
  });

  function updateKepSelectionSummary() {
    const selectedCount = $(".kep-incoming-check:checked").length;
    const availableCount = $(".kep-incoming-check:not(:disabled)").length;
    $("#kepSelectionSummary").text(selectedCount + " / " + availableCount + " uygun ileti seçildi");
    $("#btnKepSelectedImport").prop("disabled", selectedCount === 0);
    $("#kepSelectAll").prop("checked", availableCount > 0 && selectedCount === availableCount);
  }

  function renderKepIncomingRows(rows) {
    const $body = $("#kepGelenSecimBody").empty();
    if (!Array.isArray(rows) || rows.length === 0) {
      $body.append($("<tr>").append($("<td>", { colspan: 5, class: "text-center text-muted py-5", text: "Gelen kutusunda aktarılabilecek KEP iletisi bulunamadı." })));
      updateKepSelectionSummary();
      return;
    }
    rows.forEach(function (row) {
      const $check = $("<input>", {
        type: "checkbox",
        class: "form-check-input kep-incoming-check",
        value: row.selection_id || "",
        disabled: Boolean(row.aktarildi),
        "aria-label": (row.konu || "KEP iletisi") + " seç",
      });
      const $sender = $("<div>").append($("<span>", { class: "d-block fw-semibold", text: row.gonderen || "-" }));
      if (row.gonderen_kep) {
        $sender.append($("<small>", { class: "text-muted font-monospace", text: row.gonderen_kep }));
      }
      const $status = row.aktarildi
        ? $("<span>", { class: "badge bg-success-subtle text-success border border-success-subtle", text: "Zaten aktarıldı" })
        : $("<span>", { class: "badge bg-primary-subtle text-primary border border-primary-subtle", text: "Yeni" });
      $("<tr>")
        .append($("<td>", { class: "text-center" }).append($check))
        .append($("<td>").append($("<span>", { class: "fw-semibold", text: row.konu || "Konusuz KEP İletisi" })))
        .append($("<td>").append($sender))
        .append($("<td>", { text: row.tur || "-" }))
        .append($("<td>").append($status))
        .appendTo($body);
    });
    updateKepSelectionSummary();
  }

  $(document).on("change", ".kep-incoming-check", updateKepSelectionSummary);
  $("#kepSelectAll").on("change", function () {
    $(".kep-incoming-check:not(:disabled)").prop("checked", this.checked);
    updateKepSelectionSummary();
  });

  $("#btnKepGelenSync").on("click", function () {
    Swal.fire({ title: "KEP Gelen Kutusu Alınıyor...", text: "PTT KEP iletileri kontrol ediliyor.", allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "kep-gelen-onizleme" },
      dataType: "json",
    }).done(function (res) {
      if (res.status !== "success") {
        Swal.fire("Hata", res.message || "KEP gelen kutusu alınamadı.", "error");
        return;
      }
      Swal.close();
      $("#kepSelectAll").prop("checked", false);
      renderKepIncomingRows(res.data || []);
      $("#kepAlindiOnay").prop("checked", Boolean(res.okundu_otomatik));
      $("#modalKepGelenSecim").modal("show");
    }).fail(function (xhr) {
      const message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "KEP servisine bağlanılamadı.";
      Swal.fire("Hata", message, "error");
    });
  });

  $("#btnKepSelectedImport").on("click", function () {
    const selectionIds = $(".kep-incoming-check:checked").map(function () { return this.value; }).get();
    if (!selectionIds.length) return;
    const $button = $(this).prop("disabled", true);
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "kep-gelen-aktar", selection_ids: selectionIds, alindi_onay: $("#kepAlindiOnay").is(":checked") ? 1 : 0 },
      dataType: "json",
    }).done(function (res) {
      if (res.status !== "success") {
        Swal.fire("Hata", res.message || "Seçilen iletiler aktarılamadı.", "error");
        return;
      }
      $("#modalKepGelenSecim").modal("hide");
      const warn = Array.isArray(res.hatalar) && res.hatalar.length ? "\n" + res.hatalar.join("\n") : "";
      Swal.fire(warn ? "Kısmen Tamamlandı" : "Aktarım Tamamlandı", (res.message || "") + warn, warn ? "warning" : "success").then(() => location.reload());
    }).fail(function (xhr) {
      const message = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "Aktarım sırasında sunucu hatası oluştu.";
      Swal.fire("Hata", message, "error");
    }).always(function () {
      $button.prop("disabled", false);
      updateKepSelectionSummary();
    });
  });

  let pttKepGelenHesapBana = 0;

  function pttKepFormData(action) {
    return {
      gelen_hesap_bana: pttKepGelenHesapBana,
      action: action,
      kep_adresi: $("#ptt_kep_adresi").val() || "",
      yetkili_tcno: $("#ptt_yetkili_tcno").val() || "",
      parola: $("#ptt_parola").val() || "",
      sifre: $("#ptt_sifre").val() || "",
      wsdl_url: $("#ptt_wsdl_url").val() || "",
      ortam: $("#ptt_ortam").val() || "prod",
      kep_varsayilan_hesap: $("#ptt_varsayilan_hesap").length ? $("#ptt_varsayilan_hesap").val() || "" : undefined,
      gelen_otomatik_aktar: $("#ptt_gelen_otomatik_aktar").is(":checked") ? 1 : 0,
      gelen_okundu_otomatik: $("#ptt_gelen_okundu_otomatik").is(":checked") ? 1 : 0,
    };
  }

  function loadPttKepSettings() {
    if (!$("#pttKepSettingsPane").length) return;
    $("#pttKepTestResult").addClass("d-none").empty();
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "kep-ayarlari-getir" },
      dataType: "json",
    }).done(function (res) {
      if (res.status !== "success" || !res.data) return;
      const d = res.data;
      $("#ptt_kep_adresi").val(d.kep_adresi || "");
      // Maskeli TCKN hiçbir zaman yeniden sunucuya gönderilmez.
      $("#ptt_yetkili_tcno, #ptt_parola, #ptt_sifre").val("");
      $("#ptt_wsdl_url").val(d.wsdl_url || "https://eyazisma.hs01.kep.tr/KepEYazismaV1.1/KepEYazismaCOREWSDL.php?wsdl");
      $("#ptt_ortam").val(d.ortam || "prod").trigger("change");
      const $varsayilanHesap = $("#ptt_varsayilan_hesap");
      if ($varsayilanHesap.length) {
        $varsayilanHesap.empty().append(new Option("Seçilmedi", "", false, false));
        (d.hesap_secenekleri || []).forEach(function (h) { $varsayilanHesap.append(new Option(h.ad, h.id, false, Boolean(h.secili))); });
        $varsayilanHesap.trigger("change");
      }
      $("#ptt_gelen_otomatik_aktar").prop("checked", Boolean(d.gelen_otomatik_aktar));
      $("#ptt_gelen_okundu_otomatik").prop("checked", Boolean(d.gelen_okundu_otomatik));
      pttKepGelenHesapBana = 0;
      $("#pttKepGelenHesap").text(d.gelen_otomatik_aktar ? (d.gelen_aktar_kullanici || "Bilinmiyor") : "Kapalı");
      $("#pttKepGelenHelpText").text(d.gelen_aktar_baska_kullanici ? "Otomatik aktarım başka bir kullanıcının KEP bilgileriyle çalışıyor." : "Otomatik aktarım, bu ayarı açan kullanıcının KEP giriş bilgileriyle çalışır. Okundu bilgisi açıksa önce onay gönderilir, başarılı olursa evrak aktarılır.");
      $("#pttKepTcHelpText").text(d.yetkili_tcno ? "Bu kullanıcı için kayıtlı TCKN: " + d.yetkili_tcno + " — değiştirmeyecekseniz boş bırakın." : "Bu kullanıcı için henüz yetkili TCKN kaydedilmemiş.");
      $("#pttKepParolaHelpText").text(d.has_secrets ? "Bu kullanıcıya ait parola kayıtlı; değiştirmeyecekseniz boş bırakın." : "Bu kullanıcı için henüz parola kaydedilmemiş.");
      $("#pttKepSifreHelpText").text(d.has_secrets ? "Bu kullanıcıya ait web servis şifresi kayıtlı; değiştirmeyecekseniz boş bırakın." : "Bu kullanıcı için henüz web servis şifresi kaydedilmemiş.");
      $("#pttKepBakiyeText").text(d.bakiye_kontor !== null && d.bakiye_kontor !== undefined ? "Kayıtlı Bakiye: " + d.bakiye_kontor + " " + (d.bakiye_cins || "Kontör") : "Kayıtlı Kontör: -");
      $("#pttKepSonSorguText").text(d.son_bakiye_sorgu ? "(Son: " + d.son_bakiye_sorgu + ")" : "");
    });
  }

  // 2. UETS Ayarları Modalı Açma
  $("#btnUetsSettings").on("click", function () {
    $("#uetsTestResult").addClass("d-none").html("");
    loadPttKepSettings();
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "uets-ayarlari-getir" },
      dataType: "json",
      success: function (res) {
        if (res.status === "success" && res.data) {
          $("#uets_adresi").val(res.data.uets_adresi || "");
          $("#api_environment").val(res.data.api_environment || "prod").trigger("change");
          $("#uets_otomatik_sync").prop("checked", res.data.otomatik_senkronizasyon == 1);
          $("#api_key, #uets_api_key").val("");
          if (res.data.has_api_key) {
            $("#apiKeyHelpText").text("Mevcut anahtar kayıtlı: " + res.data.api_key_masked + " (Değiştirmeyecekseniz boş bırakınız)");
          } else {
            $("#apiKeyHelpText").text("Henüz API anahtarı tanımlanmamış.");
          }
          if (res.data.son_gelen_sync_zamani) {
            $("#uetsSonSyncText").text("Son Senkronizasyon: " + res.data.son_gelen_sync_zamani);
          }
          if (res.data.bakiye !== null && res.data.bakiye !== undefined) {
            $("#uetsBakiyeText").html("• <strong>Bakiye:</strong> " + res.data.bakiye + " Kredi");
          }
        }
        $("#modalUetsAyarlar").modal("show");
      },
    });
  });

  // Modal gösterildiğinde Select2 başlat
  $("#modalUetsAyarlar").on("shown.bs.modal", function () {
    if ($("#api_environment").length && !$("#api_environment").hasClass("select2-hidden-accessible")) {
      $("#api_environment").select2({
        dropdownParent: $("#modalUetsAyarlar"),
        width: "100%",
        minimumResultsForSearch: -1,
      });
    }
    if ($("#ptt_ortam").length && !$("#ptt_ortam").hasClass("select2-hidden-accessible")) {
      $("#ptt_ortam").select2({ dropdownParent: $("#modalUetsAyarlar"), width: "100%", minimumResultsForSearch: -1 });
      $("#ptt_varsayilan_hesap").select2({ dropdownParent: $("#modalUetsAyarlar"), width: "100%" });
    }
  });

  // Modal kapandığında şifre alanını gizli yap
  $("#modalUetsAyarlar").on("hidden.bs.modal", function () {
    const $input = $("#api_key").length ? $("#api_key") : $("#uets_api_key");
    $input.attr("type", "password");
    $("#btnToggleApiKeyVisibility").find("i").attr("class", "bx bx-show font-size-18");
    $("[data-ptt-password-target]").each(function () {
      $("#" + $(this).data("ptt-password-target")).attr("type", "password");
      $(this).find("i").attr("class", "bx bx-show font-size-18");
    });
  });

  $(document).on("click", "[data-ptt-password-target]", function () {
    const $input = $("#" + $(this).data("ptt-password-target"));
    const reveal = $input.attr("type") === "password";
    $input.attr("type", reveal ? "text" : "password");
    $(this).find("i").attr("class", reveal ? "bx bx-hide font-size-18" : "bx bx-show font-size-18");
  });

  $("#btnPttKepTestConnection").on("click", function () {
    const $btn = $(this), original = $btn.html(), $result = $("#pttKepTestResult");
    $btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Test ediliyor...');
    $result.removeClass("d-none alert-success alert-danger").addClass("alert alert-info").text("PTT KEP servisine bağlanılıyor...");
    $.ajax({ url: "views/evrak-takip/api.php", type: "POST", data: pttKepFormData("kep-baglanti-test"), dataType: "json" })
      .done(function (res) {
        const ok = res.status === "success";
        $result.removeClass("alert-info alert-success alert-danger").addClass("alert " + (ok ? "alert-success" : "alert-danger")).text(ok ? (res.message || "PTT KEP bağlantısı başarılı.") : (res.message || "Giriş bilgileri doğrulanamadı."));
      }).fail(function (xhr) {
        $result.removeClass("alert-info alert-success").addClass("alert alert-danger").text(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "PTT KEP servisine erişilemedi.");
      }).always(function () { $btn.prop("disabled", false).html(original); });
  });

  $("#btnPttKepCheckBalance").on("click", function () {
    const $btn = $(this), original = $btn.html();
    $btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i>');
    $.ajax({ url: "views/evrak-takip/api.php", type: "POST", data: { action: "kep-bakiye-sorgula" }, dataType: "json" })
      .done(function (res) {
        if (res.status === "success") {
          $("#pttKepBakiyeText").text("Kayıtlı Bakiye: " + res.miktar + " " + (res.cins || "Kontör"));
          Swal.fire("KEP Bakiyesi", "Güncel bakiye: " + res.miktar + " " + (res.cins || "Kontör"), "info");
        } else Swal.fire("Bakiye Sorgulama Hatası", res.message || "Bakiye sorgulanamadı.", "warning");
      }).fail(function (xhr) {
        Swal.fire("Hata", xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "Bakiye servisine erişilemedi.", "error");
      }).always(function () { $btn.prop("disabled", false).html(original); });
  });

  $("#btnPttKepGelenHesapBana").on("click", function () {
    pttKepGelenHesapBana = 1;
    $("#ptt_gelen_otomatik_aktar").prop("checked", true);
    $("#pttKepGelenHesap").text("Siz (kaydedince geçerli olur)");
  });

  $("#formPttKepAyarlar").on("submit", function (e) {
    e.preventDefault();
    const $btn = $("#btnSavePttKepSettings");
    $btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...');
    $.ajax({ url: "views/evrak-takip/api.php", type: "POST", data: pttKepFormData("kep-ayarlari-kaydet"), dataType: "json" })
      .done(function (res) {
        if (res.status === "success") {
          loadPttKepSettings();
          Swal.fire({ icon: "success", title: "Başarılı", text: res.message || "KEP ayarları kaydedildi.", timer: 1800, showConfirmButton: false });
        } else Swal.fire("Hata", res.message || "KEP ayarları kaydedilemedi.", "error");
      }).fail(function (xhr) {
        Swal.fire("Hata", xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : "KEP ayarları kaydedilirken hata oluştu.", "error");
      }).always(function () { $btn.prop("disabled", false).html('<i class="bx bx-save me-1"></i> KEP Ayarlarını Kaydet'); });
  });

  // UETS Adresi 15 haneli girildiğinde tire ile formatla
  $("#uets_adresi").on("blur", function () {
    const raw = $(this).val().replace(/[^0-9]/g, "");
    if (raw.length === 15 && $(this).val().indexOf("-") === -1) {
      $(this).val(raw.substr(0, 5) + "-" + raw.substr(5, 5) + "-" + raw.substr(10, 5));
    }
  });

  // 3. API Anahtarı Göster / Gizle
  $("#btnToggleApiKeyVisibility").on("click", function (e) {
    e.preventDefault();
    const $input = $("#api_key").length ? $("#api_key") : $("#uets_api_key");
    const isPassword = $input.attr("type") === "password";
    $input.attr("type", isPassword ? "text" : "password");
    $(this).find("i").attr("class", isPassword ? "bx bx-hide font-size-18" : "bx bx-show font-size-18");
  });

  // 4. UETS Ayarları Kaydetme
  $("#formUetsAyarlar").on("submit", function (e) {
    e.preventDefault();
    const formData = $(this).serialize() + "&action=uets-ayarlari-kaydet";
    const $btn = $("#btnSaveUetsSettings");
    $btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...');

    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: formData,
      dataType: "json",
      success: function (res) {
        $btn.prop("disabled", false).html('<i class="bx bx-save me-1"></i> Ayarları Kaydet');
        if (res.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: res.message || "UETS ayarları kaydedildi.",
            timer: 2000,
            showConfirmButton: false,
          });
          $("#modalUetsAyarlar").modal("hide");
        } else {
          Swal.fire({ icon: "error", title: "Hata", text: res.message });
        }
      },
      error: function () {
        $btn.prop("disabled", false).html('<i class="bx bx-save me-1"></i> Ayarları Kaydet');
        Swal.fire({ icon: "error", title: "Hata", text: "Ayarlar kaydedilirken hata oluştu." });
      },
    });
  });

  // 5. UETS Bağlantı Testi
  $("#btnUetsTestConnection").on("click", function () {
    const $btn = $(this);
    const originalText = $btn.html();
    $btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Test ediliyor...');
    $("#uetsTestResult").removeClass("d-none alert-success alert-danger").addClass("alert alert-info").text("Bağlantı kuruluyor...");

    const apiKeyVal = ($("#api_key").length ? $("#api_key") : $("#uets_api_key")).val();
    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: {
        action: "uets-baglanti-test",
        api_key: apiKeyVal,
        api_environment: $("#api_environment").val(),
      },
      dataType: "json",
      success: function (res) {
        $btn.prop("disabled", false).html(originalText);
        if (res.status === "success" && res.data && res.data.success) {
          $("#uetsTestResult")
            .removeClass("alert-info alert-danger")
            .addClass("alert alert-success")
            .html(`<strong><i class="bx bx-check-circle me-1"></i> Başarılı:</strong> PTT UETS API bağlantısı sağlandı. Toplam Tebligat: ${res.data.total_count}, Okunmamış: ${res.data.unread_count}`);
        } else {
          $("#uetsTestResult")
            .removeClass("alert-info alert-success")
            .addClass("alert alert-danger")
            .html(`<strong><i class="bx bx-x-circle me-1"></i> Bağlantı Hatası:</strong> ${res.message || "Bağlantı kurulamadı."}`);
        }
      },
      error: function () {
        $btn.prop("disabled", false).html(originalText);
        $("#uetsTestResult")
          .removeClass("alert-info alert-success")
          .addClass("alert alert-danger")
          .text("Sunucuya ulaşılamadı.");
      },
    });
  });

  // 6. UETS Bakiye Sorgula
  $("#btnUetsCheckBalance").on("click", function () {
    const $btn = $(this);
    const originalText = $btn.html();
    $btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> Sorgulanıyor...');

    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "uets-bakiye-sorgula" },
      dataType: "json",
      success: function (res) {
        $btn.prop("disabled", false).html(originalText);
        if (res.status === "success" && res.data) {
          const bal = res.data.balance !== undefined ? res.data.balance : "Bilinmiyor";
          $("#uetsBakiyeText").html(`• <strong>Bakiye:</strong> ${bal} Kredi`);
          Swal.fire({
            icon: "info",
            title: "UETS Bakiye Bilgisi",
            html: `<div class="font-size-14">Mevcut Bakiye: <strong>${bal}</strong> Kredi<br>${res.data.credit_limit ? "Kredi Limiti: " + res.data.credit_limit : ""}</div>`,
          });
        } else {
          Swal.fire({ icon: "error", title: "Hata", text: res.message || "Bakiye alınamadı." });
        }
      },
      error: function () {
        $btn.prop("disabled", false).html(originalText);
        Swal.fire({ icon: "error", title: "Hata", text: "Bakiye sorgulanamadı." });
      },
    });
  });

  // 7. Tebligat Delilleri Modalı Açma
  $(document).on("click", ".btn-uets-deliller", function () {
    const uetsId = $(this).data("uets-id");
    if (!uetsId) return;

    $("#delilModalUetsId").text(uetsId);
    $("#delilModalBarcode").text("-");
    $("#delilModalSender").text("-");
    $("#delilModalRecipient").text("-");
    $("#delilModalSubject").text("Yükleniyor...");
    $("#delilTimelineContainer").html('<div class="text-center py-4 text-muted"><i class="bx bx-loader-alt bx-spin fs-4"></i> Deliller yükleniyor...</div>');
    $("#btnDownloadEypPackage").attr("href", `views/evrak-takip/pdf.php?type=uets_eyp&uets_id=${encodeURIComponent(uetsId)}`);
    $("#modalUetsDeliller").modal("show");

    $.ajax({
      url: "views/evrak-takip/api.php",
      type: "POST",
      data: { action: "uets-delil-listesi", uets_message_id: uetsId },
      dataType: "json",
      success: function (res) {
        if (res.status === "success") {
          const t = res.tebligat || {};
          $("#delilModalBarcode").text(t.barcode || t.reference_id || "-");
          $("#delilModalSender").text(t.sender_name || t.sender_uets || "-");
          $("#delilModalRecipient").text(t.recipient_name || t.recipient_uets || "-");
          $("#delilModalSubject").text(t.subject || "-");

          const deliller = res.data || [];
          if (deliller.length === 0) {
            $("#delilTimelineContainer").html('<div class="alert alert-light border text-center text-muted py-3">Bu tebligata ait henüz delil kaydı oluşmamış.</div>');
            return;
          }

          let html = '<ul class="list-group list-group-flush border rounded-3">';
          deliller.forEach(function (d) {
            const dateStr = d.olay_zamani ? new Date(d.olay_zamani).toLocaleString("tr-TR") : "-";
            let eventBadge = '<span class="badge bg-secondary">Bilinmeyen</span>';
            let icon = "bx-info-circle";

            if (d.olay === "Acceptance") {
              eventBadge = '<span class="badge bg-primary-subtle text-primary">Sisteme Kabul Edildi</span>';
              icon = "bx-check";
            } else if (d.olay === "Delivery") {
              eventBadge = '<span class="badge bg-success-subtle text-success">Muhataba Teslim Edildi</span>';
              icon = "bx-down-arrow-circle";
            } else if (d.olay === "Retrieval") {
              eventBadge = '<span class="badge bg-info-subtle text-info">Muhatap Tarafından Açıldı / Okundu</span>';
              icon = "bx-envelope-open";
            } else if (d.olay === "5Days") {
              eventBadge = '<span class="badge bg-danger-subtle text-danger">5 Günlük Yasal Süre Doldu</span>';
              icon = "bx-time-five";
            }

            html += `
              <li class="list-group-item d-flex justify-content-between align-items-center py-2.5">
                <div>
                  <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bx ${icon} text-primary fs-5"></i>
                    <strong>${d.olay}</strong>
                    ${eventBadge}
                  </div>
                  <div class="font-size-12 text-muted">
                    <span>Olay Zamanı: ${dateStr}</span>
                    <span class="ms-2 font-monospace">ID: ${d.evidence_id}</span>
                  </div>
                </div>
                <div>
                  <a href="views/evrak-takip/pdf.php?type=uets_delil&evidence_id=${encodeURIComponent(d.evidence_id)}" 
                     class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1" target="_blank">
                    <i class="bx bxs-file-pdf font-size-14"></i> Delil PDF İndir
                  </a>
                </div>
              </li>
            `;
          });
          html += "</ul>";
          $("#delilTimelineContainer").html(html);
        } else {
          $("#delilTimelineContainer").html(`<div class="alert alert-danger py-2">${res.message || "Deliller yüklenemedi."}</div>`);
        }
      },
      error: function () {
        $("#delilTimelineContainer").html('<div class="alert alert-danger py-2">Sunucu hatası: Deliller yüklenemedi.</div>');
      },
    });
  });

  // ---------- Özet kartlarını gizle/göster (Standardized) ----------
  const kepModal = $("#modalKepGonderisi");
  const LOCAL_EIMZA_AGENT_URL = "http://127.0.0.1:9191";
  let localEimzaAgentState = {
    available: false,
    cardDetected: false,
    data: null,
    timestamp: 0
  };

  function checkLocalEimzaAgent(onComplete) {
    // Her UI kontrolünde ajanın güncel durumunu sor. Fiziksel karta tekrar erişim
    // ajan tarafındaki tek-oturum önbelleğiyle engellenir; böylece kart değişince
    // tarayıcı eski yeşil durumu göstermeye devam etmez.
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), 6000);

    fetch(LOCAL_EIMZA_AGENT_URL + "/status", { method: "GET", mode: "cors", signal: controller.signal })
      .then(res => res.json())
      .then(data => {
        clearTimeout(timeoutId);
        if (data && data.status === "success") {
          localEimzaAgentState = { available: true, cardDetected: true, data: data, timestamp: Date.now() };
        } else {
          localEimzaAgentState = { available: true, cardDetected: false, data: data, timestamp: Date.now() };
        }
        if (typeof onComplete === "function") onComplete(localEimzaAgentState);
      })
      .catch(() => {
        clearTimeout(timeoutId);
        localEimzaAgentState = { available: false, cardDetected: false, data: null, timestamp: Date.now() };
        if (typeof onComplete === "function") onComplete(localEimzaAgentState);
      });
  }

  function syncAgentFooter(status, text, detailsHtml, isConnected) {
    const $badge = $("#modalKepAgentBadge");
    const $details = $("#modalKepAgentDetails");
    const $pulse = $("#kepSignPulseDot");

    $badge.removeClass("bg-success-subtle text-success bg-warning-subtle text-warning bg-secondary-subtle text-secondary border-success-subtle border-warning-subtle");
    if (isConnected) {
      $badge.addClass("bg-success-subtle text-success border-success-subtle").html('<i class="bx bx-check-circle me-1"></i> ' + escapeEvrakHtml(status));
      $pulse.addClass("ready");
    } else {
      $badge.addClass("bg-secondary-subtle text-secondary border").html('<i class="bx bx-unlink me-1"></i> ' + escapeEvrakHtml(status));
      $pulse.removeClass("ready");
    }
    if (detailsHtml) $details.html(detailsHtml);
  }

  function updateKepAgentUI() {
    const $badge = $("#modalKepAgentBadge");
    const $details = $("#modalKepAgentDetails");
    $("#kepSignPulseDot").removeClass("ready");

    $badge.removeClass("bg-success-subtle text-success bg-warning-subtle text-warning bg-secondary-subtle text-secondary border-success-subtle border-warning-subtle")
      .addClass("bg-secondary-subtle text-secondary border")
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> E-İmza Kontrol Ediliyor...');

    // 1. Önce yerel ajana (127.0.0.1:9191) bak
    checkLocalEimzaAgent(state => {
      if (state.available && state.cardDetected) {
        syncAgentFooter(
          "E-İmza Aktif",
          null,
          `<strong>${escapeEvrakHtml(state.data.owner_name || '')}</strong> <span class="text-muted font-size-11">(${escapeEvrakHtml(state.data.device_type || 'Akıllı Kart')} · ${escapeEvrakHtml(state.data.agent_version || 'sürüm bilinmiyor')})</span>`,
          true
        );
        return;
      }

      // 2. Yerel ajanda yoksa sunucudaki takılı donanımı kontrol et
      $.ajax({ url: api_url, type: "POST", data: { action: "eimza-kart-bilgisi" }, dataType: "json" })
        .done(function (card) {
          if (card && card.status === "success") {
            syncAgentFooter(
              "E-İmza Hazır",
              null,
              `<strong>${escapeEvrakHtml(card.owner_name || '')}</strong> <span class="text-muted font-size-11">(${escapeEvrakHtml(card.device_type || 'Akıllı Kart')})</span>`,
              true
            );
          } else {
            syncAgentFooter(
              "E-İmza Bekleniyor",
              null,
              state.available ? (state.data?.message || 'USB kartınızı takınız.') : 'Uygulama veya USB kart bekleniyor.',
              false
            );
          }
        })
        .fail(function () {
          syncAgentFooter(
            "E-İmza Bekleniyor",
            null,
            'Bilgisayarınızda yerel uygulama bekleniyor.',
            false
          );
        });
    });
  }

  $("#btnAgentHelpModal, #btnCheckAgentAgain, #btnAgentHelpModalIcon, #modalKepAgentStatusWrapper").on("click", function (e) {
    e.preventDefault();
    if ($(this).attr("id") === "btnCheckAgentAgain") {
      updateKepAgentUI();
      $(this).html('<i class="bx bx-loader-alt bx-spin me-1"></i>Kontrol Ediliyor...');
      setTimeout(() => {
        $(this).html('<i class="bx bx-refresh me-1"></i>Bağlantıyı Yeniden Kontrol Et');
        if (localEimzaAgentState.available && localEimzaAgentState.cardDetected) {
          $("#modalEimzaAgentHelp").modal("hide");
        }
      }, 1000);
    } else {
      $("#modalEimzaAgentHelp").modal("show");
    }
  });

  function scanKepEimzaCard($badge, $sub) {
    $badge.removeClass("bg-success-subtle text-success border-success-subtle bg-warning-subtle text-warning border-warning-subtle")
      .addClass("bg-info-subtle text-info border-info-subtle")
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> E-İmza Taranıyor...');

    // 1. Önce yerel ajanı kontrol et (Seçenek B)
    checkLocalEimzaAgent(state => {
      if (state.available && state.cardDetected) {
        const ownerName = String(state.data.owner_name || '').trim();
        const tcno = String(state.data.tcno || '').trim();
        $badge.removeClass("bg-info-subtle text-info border-info-subtle bg-warning-subtle text-warning border-warning-subtle")
          .addClass("bg-success-subtle text-success border-success-subtle")
          .html(`<i class="bx bx-chip me-1"></i> ${escapeEvrakHtml(state.data.device_type || 'Akıllı Kart')} (Yerel)`);
        const agentVersion = String(state.data.agent_version || '').trim();
        $sub.html(ownerName && tcno
          ? `<strong>${escapeEvrakHtml(ownerName)}</strong> <span class="text-muted font-monospace font-size-11">(TC: ${escapeEvrakHtml(tcno)})</span> adına ait sertifika ile imzalanır.${agentVersion ? ` <span class="text-muted font-size-10">Ajan: ${escapeEvrakHtml(agentVersion)}</span>` : ''}`
          : '<span class="text-muted"><i class="bx bx-lock-alt me-1"></i>Sertifika bilgisi PIN girildiğinde güvenli olarak okunacaktır.</span>');
        syncAgentFooter(
          "E-İmza Aktif",
          null,
          `<strong>${escapeEvrakHtml(state.data.owner_name || '')}</strong> <span class="text-muted font-size-11">(${escapeEvrakHtml(state.data.device_type || 'Akıllı Kart')})</span>`,
          true
        );
        return;
      }

      // 2. Yerel ajanda kart yoksa veya ajan kapalıysa sunucuyu sorgula
      $.ajax({ url: api_url, type: "POST", data: { action: "eimza-kart-bilgisi" }, dataType: "json" }).done(function (card) {
        if (card && card.status === "success") {
          const ownerName = String(card.owner_name || '').trim();
          const tcno = String(card.tcno || '').trim();
          $badge.removeClass("bg-info-subtle text-info border-info-subtle")
            .addClass("bg-success-subtle text-success border-success-subtle")
            .html(`<i class="bx bx-chip me-1"></i> ${escapeEvrakHtml(card.device_type || 'Akıllı Kart')} Takılı`);
          $sub.html(ownerName && tcno
            ? `<strong>${escapeEvrakHtml(ownerName)}</strong> <span class="text-muted font-monospace font-size-11">(TC: ${escapeEvrakHtml(tcno)})</span> adına ait sertifika ile imzalanır.`
            : '<span class="text-muted"><i class="bx bx-lock-alt me-1"></i>Sertifika bilgisi PIN girildiğinde güvenli olarak okunacaktır.</span>');
          syncAgentFooter(
            "E-İmza Hazır",
            null,
            `<strong>${escapeEvrakHtml(card.owner_name || '')}</strong> <span class="text-muted font-size-11">(${escapeEvrakHtml(card.device_type || 'Akıllı Kart')})</span>`,
            true
          );
        } else {
          $badge.removeClass("bg-info-subtle text-info border-info-subtle")
            .addClass("bg-warning-subtle text-warning border-warning-subtle")
            .html('<i class="bx bx-error-circle me-1"></i> Cihaz Bulunamadı');
          if (state.available) {
            $sub.text(state.data?.message || 'Lütfen USB E-İmza cihazınızı bilgisayarınıza takınız.');
          } else {
            $sub.html('E-İmza cihazı bulunamadı. <a href="downloads/ErsanEImza.jar" download class="text-primary fw-semibold"><i class="bx bxs-download me-1"></i>Uygulamayı İndir (.jar)</a> veya <a href="javascript:void(0)" id="linkOpenAgentHelpInSwal" class="text-primary fw-semibold">Nasıl başlatılır?</a>');
            $("#linkOpenAgentHelpInSwal").on("click", function () {
              $("#modalEimzaAgentHelp").modal("show");
            });
          }
          syncAgentFooter("E-İmza Bekleniyor", null, "USB kartınızı takınız.", false);
        }
      }).fail(function (xhr) {
        $badge.removeClass("bg-info-subtle text-info border-info-subtle")
          .addClass("bg-warning-subtle text-warning border-warning-subtle")
          .html('<i class="bx bx-error-circle me-1"></i> Cihaz Kontrol Edilemedi');
        $sub.text(xhr.responseJSON?.message || "E-imza cihazı sorgulanamadı.");
      });
    });
  }

  function parseModalKepRecipients() {
    return [...new Set(String($("#modal_kep_alicilar").val() || "").split(/[;,\n\r]+/).map(item => item.trim()).filter(Boolean))];
  }

  function formatKepBytes(bytes) {
    if (!bytes) return "0 KB";
    if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2) + " MB";
    return (bytes / 1024).toFixed(2) + " KB";
  }

  function loadKepAddressBook() {
    const $select = $("#modal_kep_adres_defteri");
    if (!$select.length) return;
    $.ajax({ url: api_url, type: "POST", data: { action: "kep-adres-defteri-listele" }, dataType: "json" }).done(function (res) {
      const current = $select.val();
      $select.empty().append(new Option("Kayıtlı KEP adresi seçin", "", true, false));
      if (res.status === "success") {
        (res.data || []).forEach(item => $select.append(new Option(item.kep_adresi, item.kep_adresi, false, item.kep_adresi === current)));
      }
      $select.trigger("change.select2");
    });
  }

  let approvedKepEvrakId = "";

  let kepOnayliBlobUrl = null;
  function kepOnayliOnizlemeKapat() {
    if (kepOnayliBlobUrl) URL.revokeObjectURL(kepOnayliBlobUrl);
    kepOnayliBlobUrl = null;
    $("#kepOnayliOnizlemeFrame").attr("src", "about:blank");
    $("#kepOnayliOnizleme").addClass("d-none");
  }

  function renderKepOnayliDosyalar(raw) {
    kepOnayliOnizlemeKapat();
    let files = [];
    try { files = JSON.parse(raw || "[]") || []; } catch (e) { files = []; }
    const list = $("#kepOnayliDosyaListe").empty();
    $("#kepOnayliDosyaBlok").toggleClass("d-none", !approvedKepEvrakId);
    if (!approvedKepEvrakId) return;
    $("#kepOnayliDosyaSayisi").text(files.length + " dosya");
    if (!files.length) {
      list.append('<div class="small text-muted py-1">Gönderilecek dosya bulunamadı.</div>');
      return;
    }
    files.forEach(function (file) {
      const row = $('<div class="list-group-item bg-transparent px-0 py-2 d-flex align-items-center justify-content-between gap-2"></div>');
      row.append($('<span class="d-flex align-items-center gap-2 text-truncate"><i class="bx bx-file text-danger"></i></span>').append($("<span class='text-truncate'></span>").text(file.ad)));
      row.append($('<button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 kep-onayli-onizle"><i class="bx bx-show me-1"></i>Önizle</button>').data("file", file));
      list.append(row);
    });
  }

  $(document).on("click", ".kep-onayli-onizle", function () {
    const file = $(this).data("file");
    const button = $(this).prop("disabled", true);
    $.ajax({ type: "GET", url: file.url, xhrFields: { responseType: "blob" } })
      .done(function (blob) {
        if (!/^(application\/pdf|image\/)/.test(blob.type || "")) {
          window.open(file.url, "_blank");
          return;
        }
        kepOnayliOnizlemeKapat();
        kepOnayliBlobUrl = URL.createObjectURL(blob);
        $("#kepOnayliOnizlemeAd").text(file.ad);
        $("#kepOnayliOnizlemeFrame").attr("src", kepOnayliBlobUrl);
        $("#kepOnayliOnizleme").removeClass("d-none");
        $("#kepOnayliOnizleme")[0].scrollIntoView({ behavior: "smooth", block: "nearest" });
      })
      .fail(function () { Swal.fire("Hata", "Dosya önizlenemedi.", "error"); })
      .always(function () { button.prop("disabled", false); });
  });

  $(document).on("click", "#btnKepOnayliOnizlemeKapat", kepOnayliOnizlemeKapat);

  $("#btnKepIletiOnizle").on("click", function () {
    const recipients = parseModalKepRecipients();
    const subject = String($("#modal_kep_konu").val() || "").trim();
    const detail = String($("#modal_kep_ileti_detayi").val() || "").trim();
    const typeLabel = ($("#modal_kep_ileti_tipi").val() || "standart") === "resmi" ? "Resmî" : "Standart";
    const bodyHtml = $.fn.summernote && $("#modal_kep_icerik").next(".note-editor").length ? $("#modal_kep_icerik").summernote("code") : $("#modal_kep_icerik").val();
    let attachments = [];
    if (approvedKepEvrakId) {
      attachments = $(".kep-onayli-onizle").map(function () { return $(this).data("file").ad; }).get();
    } else {
      attachments = Array.from($("#modal_kep_ekler")[0].files || []).map(file => file.name);
    }
    const row = (label, value) => '<tr><td class="text-muted pe-3 text-nowrap align-top">' + label + '</td><td class="fw-semibold">' + value + "</td></tr>";
    const attachHtml = attachments.length
      ? attachments.map(name => '<span class="badge bg-light text-dark border me-1 mb-1"><i class="bx bx-paperclip"></i> ' + escapeEvrakHtml(name) + "</span>").join("")
      : '<span class="text-muted">Ek yok</span>';
    const html = '<div class="text-start font-size-13">' +
      '<table class="table table-sm table-borderless mb-2"><tbody>' +
      row("Gönderen", escapeEvrakHtml($(this).data("gonderen") || "-")) +
      row("Alıcı", recipients.length ? recipients.map(escapeEvrakHtml).join("<br>") : '<span class="text-danger">Alıcı girilmedi</span>') +
      row("Konu", escapeEvrakHtml(subject || "-")) +
      row("İleti Tipi", escapeEvrakHtml(typeLabel)) +
      (detail ? row("Detay", escapeEvrakHtml(detail)) : "") +
      row("Ekler", attachHtml) +
      '</tbody></table><div class="border rounded-3 p-0 overflow-hidden"><iframe id="kepIletiOnizlemeFrame" sandbox="" class="w-100 border-0 bg-white" style="height:260px"></iframe></div></div>';
    Swal.fire({
      target: document.getElementById("modalKepGonderisi"),
      title: "KEP İletisi Önizleme",
      html: html,
      width: 760,
      showConfirmButton: false,
      showCloseButton: true,
      didOpen: function () {
        document.getElementById("kepIletiOnizlemeFrame").srcdoc = '<div style="font-family:Arial,sans-serif;font-size:14px;padding:12px">' + (bodyHtml || '<em style="color:#888">İleti metni boş</em>') + "</div>";
      }
    });
  });

  $(document).on("click", ".btn-approved-kep-send", function (event) {
    event.preventDefault();
    event.stopPropagation();
    approvedKepEvrakId = String($(this).data("id") || "");
    if (!approvedKepEvrakId) return;
    $("#btnYeniKepGonderisi").trigger("click");
    const subject = String($(this).data("subject") || "Resmî Yazı");
    $("#modalKepGonderisiLabel").text("Onaylı Evrakı KEP ile Gönder");
    $("#modalKepGonderisiLabel").next("div").text("Onaylı üst yazı PDF’i ve kayıtlı ekler değişmeden gönderilir");
    $("#modal_kep_konu").val(subject).prop("readonly", true);
    $("#modal_kep_ileti_detayi").val("Onaylı giden evrak").prop("readonly", true);
    if ($.fn.summernote && $("#modal_kep_icerik").next(".note-editor").length) {
      $("#modal_kep_icerik").summernote("code", "İlgili yazı ektedir.");
      $("#modal_kep_icerik").summernote("disable");
    } else {
      $("#modal_kep_icerik").val("İlgili yazı ektedir.").prop("readonly", true);
    }
    $("#modal_kep_ekler").closest(".border").addClass("d-none");
    $("#modalKepEkOzeti").text("Onaylı evrak dosyaları");
    const kayitliAlici = String($(this).data("alici") || "").trim();
    if (kayitliAlici && !$("#modal_kep_alicilar").val()) $("#modal_kep_alicilar").val(kayitliAlici).trigger("input");
    renderKepOnayliDosyalar($(this).attr("data-dosyalar"));
    refreshKepSendButton();
  });

  $("#btnYeniKepGonderisi").on("click", function () {
    const form = $("#formKepGonderisi")[0];
    if (!form) return;
    form.reset();
    $("#modal_kep_adres_defterine_kaydet").trigger("change");
    if (!approvedKepEvrakId) {
      renderKepOnayliDosyalar("[]");
      $("#modalKepGonderisiLabel").text("KEP İletisi Oluştur");
      $("#modalKepGonderisiLabel").next("div").text("PTT KEP üzerinden doğrudan güvenli ileti gönderin");
      $("#modal_kep_konu, #modal_kep_ileti_detayi, #modal_kep_icerik").prop("readonly", false);
      $("#modal_kep_ekler").closest(".border").removeClass("d-none");
    }
    $("#modalKepDogrulamaSonuc").empty();
    $("#modalKepEkOzeti").text("0 dosya · 0 KB");
    $("#kepAliciAdet").text("0");
    renderKepSelectedFiles();
    $("#modal_kep_ileti_tipi").val("standart");
    $("#kepTipStandart").prop("checked", true);
    loadKepAddressBook();
    if ($.fn.summernote) {
      if (!$("#modal_kep_icerik").next(".note-editor").length) {
        $("#modal_kep_icerik").summernote({ height: 180, lang: "tr-TR", placeholder: "İleti metnini yazınız...", toolbar: [["style", ["bold", "italic", "underline", "clear"]], ["para", ["ul", "ol", "paragraph"]], ["insert", ["link"]], ["view", ["codeview"]]] });
      } else {
        $("#modal_kep_icerik").summernote("code", "");
      }
    }
    kepModal.modal("show");
    updateKepAgentUI();
    const balanceBadge = $("#modalKepBalanceBadge");
    kepServiceReady = false;
    kepSending = false;
    const sendButton = $("#btnModalKepGonder").prop("disabled", true).html('<i class="bx bx-paper-plane me-1"></i> İmzala ve Gönder <i class="bx bx-chevron-up ms-1"></i>');
    if (sendButton.data("settings-ready") === 1 || String(sendButton.data("settings-ready")) === "1") {
      balanceBadge.removeClass("bg-success-subtle text-success bg-danger-subtle text-danger bg-secondary-subtle text-secondary").addClass("bg-info-subtle text-info").html('<i class="bx bx-loader-alt bx-spin me-1"></i>Bağlantı kontrol ediliyor');
      $.post(api_url, { action: "kep-bakiye-sorgula" }, function (response) {
        if (response.status === "success") {
          balanceBadge.removeClass("bg-info-subtle text-info bg-danger-subtle text-danger").addClass("bg-success-subtle text-success").text(response.miktar + " " + (response.cins || "Kontör")).attr("title", "Canlı PTT KEP sorgusu başarılı");
          kepServiceReady = true;
          refreshKepSendButton();
        } else {
          balanceBadge.removeClass("bg-info-subtle text-info bg-success-subtle text-success").addClass("bg-danger-subtle text-danger").text("Bağlantı hatası").attr("title", response.message || "PTT KEP kimlik doğrulaması başarısız");
          $("#modalKepDogrulamaSonuc").html('<div class="alert alert-danger py-2 mb-0"><i class="bx bx-lock-alt me-1"></i>' + $("<div>").text(response.message || "PTT KEP kimlik bilgileri geçersiz.").html() + ' Ayarlardan parola ve şifreyi yeniden kaydedin.</div>');
        }
      }, "json").fail(function (xhr) {
        balanceBadge.removeClass("bg-info-subtle text-info").addClass("bg-danger-subtle text-danger").text("Bağlantı hatası");
        $("#modalKepDogrulamaSonuc").html('<div class="alert alert-danger py-2 mb-0">' + $("<div>").text(xhr.responseJSON?.message || "PTT KEP servisine bağlanılamadı.").html() + '</div>');
      });
    }
  });

  kepModal.on("shown.bs.modal", function () {
    refreshKepSendButton();
    const addressBook = $("#modal_kep_adres_defteri");
    if (addressBook.length && !addressBook.data("select2")) addressBook.select2({ width: "100%", dropdownParent: kepModal, placeholder: "Kayıtlı KEP adresi seçin", allowClear: true });
  });

  $("input[name='modal_kep_ileti_tipi_secim']").on("change", function () {
    $("#modal_kep_ileti_tipi").val(this.value);
  });

  $("#modal_kep_adres_defteri").on("change", function () {
    const selected = String($(this).val() || "").trim();
    if (!selected) return;
    const addresses = parseModalKepRecipients();
    if (!addresses.includes(selected)) addresses.push(selected);
    $("#modal_kep_alicilar").val(addresses.join("; ")).trigger("input");
    $(this).val("").trigger("change.select2");
  });

  $("#modal_kep_adres_defterine_kaydet").on("change", function () {
    const save = $(this).is(":checked");
    $("#btnModalKepAliciDogrula")
      .attr("title", save ? "PTT rehberinde doğrula ve adres defterine kaydet" : "Yalnız PTT rehberinde doğrula")
      .html('<i class="bx ' + (save ? "bx-user-plus" : "bx-search") + '"></i> ' + (save ? "Doğrula ve Kaydet" : "Doğrula"));
  });

  function renderKepSelectedFiles() {
    const container = $("#kepSelectedFilesContainer");
    if (!container.length) return;
    container.empty();
    const input = $("#modal_kep_ekler")[0];
    const files = Array.from(input?.files || []);
    const total = files.reduce((sum, file) => sum + file.size, 0);
    $("#modalKepEkOzeti").text(files.length + " dosya · " + formatKepBytes(total));

    files.forEach((file, index) => {
      let icon = "bx-file text-secondary";
      const ext = file.name.split(".").pop().toLowerCase();
      if (ext === "pdf") icon = "bxs-file-pdf text-danger";
      else if (["jpg", "jpeg", "png", "webp"].includes(ext)) icon = "bxs-file-image text-primary";
      else if (["doc", "docx"].includes(ext)) icon = "bxs-file-doc text-info";
      else if (["xls", "xlsx"].includes(ext)) icon = "bxs-spreadsheet text-success";
      else if (["zip", "eyp"].includes(ext)) icon = "bxs-file-archive text-warning";

      const pill = $(
        '<div class="kep-file-pill-item">' +
          '<i class="bx ' + icon + ' font-size-16"></i>' +
          '<span class="fw-semibold text-truncate" style="max-width: 200px;" title="' + escapeEvrakHtml(file.name) + '">' + escapeEvrakHtml(file.name) + '</span>' +
          '<span class="file-size">(' + formatKepBytes(file.size) + ')</span>' +
          '<i class="bx bx-x text-muted font-size-15 btn-remove-kep-file" data-index="' + index + '" title="Dosyayı Çıkar" style="cursor:pointer"></i>' +
        '</div>'
      );
      container.append(pill);
    });
  }

  $("#modal_kep_ekler").on("change", function () {
    renderKepSelectedFiles();
  });

  $(document).on("click", ".btn-remove-kep-file", function (e) {
    e.stopPropagation();
    const removeIdx = parseInt($(this).data("index"), 10);
    const input = $("#modal_kep_ekler")[0];
    if (!input || !input.files) return;
    try {
      const dt = new DataTransfer();
      Array.from(input.files).forEach((file, idx) => {
        if (idx !== removeIdx) dt.items.add(file);
      });
      input.files = dt.files;
    } catch (err) {}
    renderKepSelectedFiles();
  });

  // Dropzone drag-drop
  const kepDropzone = $("#kepDropzoneBox");
  kepDropzone.on("dragover dragenter", function (e) {
    e.preventDefault();
    e.stopPropagation();
    $(this).addClass("dragover");
  });
  kepDropzone.on("dragleave dragend drop", function (e) {
    e.preventDefault();
    e.stopPropagation();
    $(this).removeClass("dragover");
  });
  kepDropzone.on("drop", function (e) {
    const dt = e.originalEvent.dataTransfer;
    if (dt && dt.files && dt.files.length) {
      const input = $("#modal_kep_ekler")[0];
      try {
        const currentDt = new DataTransfer();
        Array.from(input.files || []).forEach(f => currentDt.items.add(f));
        Array.from(dt.files).forEach(f => currentDt.items.add(f));
        input.files = currentDt.files;
      } catch (err) {}
      renderKepSelectedFiles();
    }
  });

  // Hızlı şablon butonları
  $(document).on("click", ".kep-template-btn", function () {
    const tmpl = $(this).data("template");
    let htmlContent = "";
    if (tmpl === "ustyazi") {
      htmlContent = "<p>Sayın İlgili,</p><p>İlgi konulu resmî yazımız ve ekleri ilişikte bilgilerinize sunulmuştur. Gereğini arz/rica ederiz.</p><p>Saygılarımızla,</p>";
    } else if (tmpl === "bilgiedinme") {
      htmlContent = "<p>Sayın İlgili,</p><p>Konu hakkında talep edilen bilgi ve belgeler incelenmiş olup, detaylı açıklamalarımız ekteki evrakta bilgilerinize sunulmuştur.</p><p>Saygılarımızla,</p>";
    } else if (tmpl === "tebligat") {
      htmlContent = "<p>Sayın İlgili,</p><p>Tarafımıza tebliğ edilen evraka istinaden yasal süresi içerisinde cevabımız ve beyanlarımız ekte sunulmuştur.</p><p>Saygılarımızla,</p>";
    }
    if (htmlContent) {
      if ($.fn.summernote && $("#modal_kep_icerik").next(".note-editor").length) {
        $("#modal_kep_icerik").summernote("code", htmlContent);
      } else {
        $("#modal_kep_icerik").val($("<div>").html(htmlContent).text());
      }
      $("#modal_kep_icerik").trigger("change");
      refreshKepSendButton();
    }
  });

  // Alıcıları temizle butonu ve sayacı
  $("#btnModalKepAliciTemizle").on("click", function () {
    $("#modal_kep_alicilar").val("").trigger("input");
    $("#modalKepDogrulamaSonuc").empty();
    $("#kepAliciAdet").text("0");
  });

  $("#modal_kep_alicilar").on("input keyup paste change", function () {
    const count = parseModalKepRecipients().length;
    $("#kepAliciAdet").text(count);
  });

  $("#btnModalKepAliciDogrula").on("click", function () {
    const addresses = parseModalKepRecipients();
    const saveToAddressBook = $("#modal_kep_adres_defterine_kaydet").is(":checked");
    const result = $("#modalKepDogrulamaSonuc").empty();
    if (!addresses.length) return result.html('<span class="text-danger">En az bir KEP adresi giriniz.</span>');
    const button = $(this).prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin"></i> ' + (saveToAddressBook ? "Doğrulanıyor ve kaydediliyor" : "Doğrulanıyor"));
    const requests = addresses.map(address => new Promise(resolve => {
      $.ajax({
        url: api_url,
        type: "POST",
        data: { action: "kep-alici-dogrula", alici_kep: address, adres_defterine_kaydet: saveToAddressBook ? "1" : "0" },
        dataType: "json",
      }).done(response => resolve({ address, response }))
        .fail(xhr => resolve({
          address,
          response: {
            status: "error",
            message: xhr.responseJSON?.message || "PTT KEP rehber servisine ulaşılamadı.",
          },
        }));
    }));
    Promise.all(requests).then(function (items) {
      items.forEach(item => {
        const ok = item.response?.status === "success" && item.response?.exist && item.response?.suitable;
        const row = $("<div>").addClass(ok ? "text-success" : "text-warning");
        $("<i>").addClass("bx me-1 " + (ok ? "bx-check-circle" : "bx-error-circle")).appendTo(row);
        $("<span>").addClass("font-monospace").text(item.address).appendTo(row);
        const successText = item.response?.adres_defterine_kaydedildi ? "Doğrulandı · Adres defterine kaydedildi" : "Doğrulandı";
        row.append(document.createTextNode(" — " + (ok ? successText : (item.response?.message || "Rehberde bulunamadı"))));
        result.append(row);
      });
      if (items.some(item => item.response?.adres_defterine_kaydedildi)) loadKepAddressBook();
      button.prop("disabled", false).html('<i class="bx ' + (saveToAddressBook ? "bx-user-plus" : "bx-search") + '"></i> ' + (saveToAddressBook ? "Doğrula ve Kaydet" : "Doğrula"));
    }).catch(function () {
      result.html('<span class="text-danger">PTT KEP rehber sorgusu tamamlanamadı.</span>');
      button.prop("disabled", false).html('<i class="bx ' + (saveToAddressBook ? "bx-user-plus" : "bx-search") + '"></i> ' + (saveToAddressBook ? "Doğrula ve Kaydet" : "Doğrula"));
    });
  });

  let kepServiceReady = false;
  let kepSending = false;

  function kepFormValid() {
    const addresses = parseModalKepRecipients();
    const subject = String($("#modal_kep_konu").val() || "").trim();
    const content = $.fn.summernote && $("#modal_kep_icerik").next(".note-editor").length ? $("#modal_kep_icerik").summernote("code") : $("#modal_kep_icerik").val();
    return addresses.length > 0
      && addresses.every(address => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(address))
      && subject !== ""
      && String(content || "").replace(/<[^>]*>/g, "").replace(/&nbsp;/g, " ").trim() !== "";
  }

  function refreshKepSendButton() {
    $("#btnModalKepGonder").prop("disabled", !(kepServiceReady && !kepSending && kepFormValid()));
  }

  function kepSendDone() {
    kepSending = false;
    $("#btnModalKepGonder").html('<i class="bx bx-paper-plane me-1"></i> İmzala ve Gönder <i class="bx bx-chevron-up ms-1"></i>');
    refreshKepSendButton();
  }

  kepModal.on("input keyup change paste", "#modal_kep_alicilar, #modal_kep_konu, #modal_kep_icerik", refreshKepSendButton);
  $("#modal_kep_icerik").on("summernote.change summernote.keyup summernote.paste", refreshKepSendButton);

  function kepMobilImzaIleGonder(addresses, subject, content) {
    kepSending = true;
    const sendButton = $("#btnModalKepGonder").prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>Hazırlanıyor...');
    const resetButton = () => kepSendDone();
    const showError = (title, text) => { Swal.fire({ icon: "error", title: title, text: text }); resetButton(); };

    const mimeData = new FormData();
    mimeData.append("action", "kep-mime-hazirla");
    if (approvedKepEvrakId) {
      mimeData.append("evrak_id", approvedKepEvrakId);
      mimeData.append("alici_kep", addresses.join(";"));
      mimeData.append("paket_turu", "Standart");
    } else {
      mimeData.append("kep_alicilar", addresses.join(";"));
    }
    mimeData.append("kep_konu", subject);
    mimeData.append("kep_icerik", content);
    mimeData.append("kep_ileti_tipi", $("#modal_kep_ileti_tipi").val() || "standart");
    mimeData.append("kep_ileti_detayi", $("#modal_kep_ileti_detayi").val() || "");
    mimeData.append("kep_paket_turu", "Standart");
    if (!approvedKepEvrakId) Array.from($("#modal_kep_ekler")[0].files || []).forEach(file => mimeData.append("kep_ekler[]", file, file.name));

    $.ajax({ url: api_url, type: "POST", data: mimeData, contentType: false, processData: false, dataType: "json" })
      .done(mimeRes => {
        if (mimeRes.status !== "success" || !mimeRes.eHash || !mimeRes.temp_id) {
          return showError("MIME Paketi Hatası", mimeRes.message || "PTT KEP paketi hazırlanamadı.");
        }
        if (!window.MobilImza) return showError("Mobil İmza", "Mobil imza modülü yüklenemedi.");
        window.MobilImza.baslat({
          apiUrl: api_url,
          swal: Swal,
          startAction: "kep-mobil-imza-baslat",
          startData: { temp_id: mimeRes.temp_id },
          statusAction: "kep-mobil-imza-durum",
          skipSuccessDialog: true,
          onSuccess: function (response) {
            const signature = response && response.data ? response.data.kep_signature : "";
            if (!signature) return showError("Mobil İmza Hatası", "İmza verisi alınamadı.");
            Swal.fire({
              title: "PTT KEP İletisi Gönderiliyor",
              html: '<div class="p-3 text-center"><div class="spinner-border text-primary mb-3" role="status"></div><div class="fw-semibold">İmzalı paket PTT KEP ağına sevk ediliyor...</div></div>',
              allowOutsideClick: false,
              showConfirmButton: false,
              didOpen: () => Swal.showLoading()
            });
            $.ajax({
              url: api_url, type: "POST", dataType: "json",
              data: { action: "kep-smime-sevk", temp_id: mimeRes.temp_id, mesajid: mimeRes.mesajid, signature: signature }
            }).done(sendRes => {
              if (sendRes.status !== "success") return showError("PTT KEP Gönderim Hatası", sendRes.message || "İleti PTT KEP servisi tarafından kabul edilmedi.");
              const trackingCode = String(sendRes.kep_id || sendRes.takip_kodu || "").trim();
              kepModal.modal("hide");
              Swal.fire({
                title: "KEP İletisi Gönderildi",
                icon: "success",
                html: trackingCode
                  ? '<div class="text-muted mb-2">PTT Takip Kodu (KepId)</div><code class="d-block p-2 bg-light rounded text-primary text-break font-monospace">' + escapeEvrakHtml(trackingCode) + '</code>'
                  : '<div class="text-warning">Gönderim tamamlandı; takip kodu kayda işlendi.</div>',
                confirmButtonText: "Tamam"
              }).then(() => location.reload());
            }).fail(xhr => showError("Gönderim Hatası", xhr.responseJSON?.message || "PTT KEP servisine bağlanılamadı."));
          }
        });
        resetButton();
      })
      .fail(xhr => showError("MIME Hazırlama Hatası", xhr.responseJSON?.message || "PTT KEP servisine bağlanılamadı."));
  }

  let kepMobilSecildi = false;
  $("#btnModalKepEimzaGonder").on("click", function () {
    $("#formKepGonderisi").trigger("submit");
  });
  $("#btnModalKepMobilGonder").on("click", function () {
    kepMobilSecildi = true;
    $("#formKepGonderisi").trigger("submit");
    kepMobilSecildi = false;
  });

  $("#formKepGonderisi").on("submit", function (event) {
    event.preventDefault();
    const addresses = parseModalKepRecipients();
    const subject = $("#modal_kep_konu").val().trim();
    const content = $.fn.summernote && $("#modal_kep_icerik").next(".note-editor").length ? $("#modal_kep_icerik").summernote("code") : $("#modal_kep_icerik").val();
    if (!addresses.length || addresses.some(address => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(address))) return Swal.fire("Eksik Bilgi", "Geçerli bir alıcı KEP adresi giriniz.", "warning");
    if (!subject) return Swal.fire("Eksik Bilgi", "İleti konusunu giriniz.", "warning");
    if (!String(content).replace(/<[^>]*>/g, "").trim()) return Swal.fire("Eksik Bilgi", "İleti metnini giriniz.", "warning");
    if (kepMobilSecildi) { kepMobilSecildi = false; return kepMobilImzaIleGonder(addresses, subject, content); }

    Swal.fire({
      target: document.getElementById("modalKepGonderisi"),
      title: "E-İmza ile Onayla",
      html: '<div class="text-start">' +
              '<div class="small text-muted mb-2">Alıcı: <span class="font-monospace">' + escapeEvrakHtml(addresses.join(", ")) + '</span></div>' +
              '<div class="d-flex align-items-center justify-content-between gap-2 p-2 rounded bg-light mb-3">' +
                '<span id="kepSignCardText" class="small text-muted">E-imza cihazı taranıyor...</span>' +
                '<span id="kepSignCardBadge" class="badge bg-info-subtle text-info"><i class="bx bx-loader-alt bx-spin me-1"></i> Taranıyor</span>' +
              '</div>' +
              '<label for="kepSignPin" class="form-label fw-semibold">E-İmza Kart PIN Kodu</label>' +
              '<input type="password" id="kepSignPin" class="form-control" maxlength="20" autocomplete="off" placeholder="PIN kodunuzu giriniz">' +
              '<button type="button" id="btnLoadKepCertificates" class="btn btn-sm btn-outline-primary mt-2"><i class="bx bx-id-card me-1"></i>Sertifikaları Getir</button>' +
              '<div id="kepCertificateList" class="mt-2"></div>' +
              '<div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top">' +
                '<span class="small text-muted"><i class="bx bx-shield-check text-success me-1"></i>PIN kaydedilmez.</span>' +
                '<a href="downloads/ErsanEImza.jar" download class="text-primary font-size-11 fw-semibold text-decoration-none" title="Java E-İmza Uygulamasını İndir">' +
                  '<i class="bx bxs-download me-1"></i>Uygulamayı İndir (.jar)' +
                '</a>' +
              '</div>' +
            '</div>',
      showCancelButton: true,
      confirmButtonText: '<i class="bx bx-shield-quarter me-1"></i> E-İmza ile Gönder',
      cancelButtonText: "Vazgeç",
      confirmButtonColor: "#34c38f",
      focusConfirm: false,
      didOpen: function () {
        scanKepEimzaCard($("#kepSignCardBadge"), $("#kepSignCardText"));
        $("#kepSignPin").trigger("focus");
        $("#btnLoadKepCertificates").on("click", function () {
          const pin = String($("#kepSignPin").val() || "").trim();
          if (!pin) return Swal.showValidationMessage("Sertifikaları okumak için PIN kodunu giriniz.");
          Swal.resetValidationMessage();
          const button = $(this).prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i>Okunuyor');
          fetch(LOCAL_EIMZA_AGENT_URL + "/certificates", {
            method: "POST", mode: "cors", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ pin: pin })
          }).then(response => response.json()).then(result => {
            if (result.status !== "success" || !Array.isArray(result.certificates)) throw new Error(result.message || "Sertifika okunamadı.");
            const html = result.certificates.map(cert =>
              '<div class="border rounded p-2 mb-1 bg-light small">' +
                '<div class="fw-semibold text-dark"><i class="bx bx-certification text-success me-1"></i>' + escapeEvrakHtml(cert.owner_name || "İmza Sertifikası") + '</div>' +
                '<div class="text-muted">TC: ' + escapeEvrakHtml(cert.tcno || "—") + ' · ' + escapeEvrakHtml(cert.key_algorithm || "") + '</div>' +
                '<div class="text-muted">Geçerlilik: ' + escapeEvrakHtml(cert.valid_from || "") + ' – ' + escapeEvrakHtml(cert.valid_until || "") + '</div>' +
              '</div>'
            ).join("");
            $("#kepCertificateList").html(html);
            scanKepEimzaCard($("#kepSignCardBadge"), $("#kepSignCardText"));
          }).catch(error => Swal.showValidationMessage(error.message || "Sertifika okunamadı."))
            .finally(() => button.prop("disabled", false).html('<i class="bx bx-id-card me-1"></i>Sertifikaları Getir'));
        });
      },
      preConfirm: function () {
        const pin = String($("#kepSignPin").val() || "").trim();
        if (!pin) { Swal.showValidationMessage("E-imza PIN kodunu giriniz."); return false; }
        return pin;
      },
    }).then(answer => {
      if (!answer.isConfirmed) return;
      const pin = answer.value || "";
      kepSending = true;
    const sendButton = $("#btnModalKepGonder").prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>Gönderiliyor...');

      // Seçenek B: Yerel E-İmza Ajanı üzerinden imzalama
      if (localEimzaAgentState.available && localEimzaAgentState.cardDetected) {
        Swal.fire({
          target: document.getElementById("modalKepGonderisi"),
          title: "PTT KEP İletisi Gönderiliyor",
          html: `<div class="p-3 text-center">
                   <div class="spinner-border text-primary mb-3" role="status" style="width: 3rem; height: 3rem;"></div>
                   <div id="kepAgentFlowStep" class="fw-semibold font-size-14 mb-1">1/3: PTT KEP MIME paketi hazırlanıyor...</div>
                   <div class="small text-muted" id="kepAgentFlowSub">İleti içeriği ve ekler PTT sunucusuna aktarılıyor</div>
                 </div>`,
          allowOutsideClick: false,
          showConfirmButton: false,
          didOpen: () => Swal.showLoading()
        });

        const mimeData = new FormData();
        mimeData.append("action", "kep-mime-hazirla");
        if (approvedKepEvrakId) {
          mimeData.append("evrak_id", approvedKepEvrakId);
          mimeData.append("alici_kep", addresses.join(";"));
          mimeData.append("paket_turu", "Standart");
        } else {
          mimeData.append("kep_alicilar", addresses.join(";"));
        }
        mimeData.append("kep_konu", subject);
        mimeData.append("kep_icerik", content);
        mimeData.append("kep_ileti_tipi", $("#modal_kep_ileti_tipi").val() || "standart");
        mimeData.append("kep_ileti_detayi", $("#modal_kep_ileti_detayi").val() || "");
        mimeData.append("kep_paket_turu", "Standart");
        if (!approvedKepEvrakId) Array.from($("#modal_kep_ekler")[0].files || []).forEach(file => mimeData.append("kep_ekler[]", file, file.name));

        // 1. Adım: MIME paketi hazırla
        $.ajax({
          url: api_url,
          type: "POST",
          data: mimeData,
          contentType: false,
          processData: false,
          dataType: "json"
        }).done(mimeRes => {
          if (mimeRes.status !== "success" || !mimeRes.eHash || !mimeRes.temp_id) {
            Swal.fire({
              target: document.getElementById("modalKepGonderisi"),
              icon: "error",
              title: "MIME Paketi Hatası",
              text: mimeRes.message || "PTT KEP paketi hazırlanamadı."
            });
            kepSendDone();
            return;
          }

          // 2. Adım: Yerel USB Token'dan CAdES-BES imzası al
          $("#kepAgentFlowStep").text("2/3: Akıllı kart üzerinde CAdES-BES imzası üretiliyor...");
          $("#kepAgentFlowSub").text("SafeNet / Akis / E-Tuğra cihazınız PIN ile imzayı üretiyor...");

          fetch(LOCAL_EIMZA_AGENT_URL + "/sign", {
            method: "POST",
            mode: "cors",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ hash: mimeRes.eHash, pin: pin })
          })
          .then(res => res.json())
          .then(signRes => {
            if (signRes.status !== "success" || !signRes.signature) {
              Swal.fire({
                target: document.getElementById("modalKepGonderisi"),
                icon: "error",
                title: "E-İmza Hatası",
                text: signRes.message || "Akıllı kart imzalamayı reddetti."
              });
              kepSendDone();
              return;
            }

            // 3. Adım: İmzalı paketi PTT KEP'e sevk et
            $("#kepAgentFlowStep").text("3/3: İmzalı paket PTT KEP ağına sevk ediliyor...");
            $("#kepAgentFlowSub").text("PTT alıcı sunucusuna teslimat yapılıyor...");

            $.ajax({
              url: api_url,
              type: "POST",
              data: {
                action: "kep-smime-sevk",
                temp_id: mimeRes.temp_id,
                mesajid: mimeRes.mesajid,
                signature: signRes.signature
              },
              dataType: "json",
              timeout: 90000
            }).done(sendRes => {
              if (sendRes.status !== "success") {
                Swal.fire({
                  target: document.getElementById("modalKepGonderisi"),
                  icon: "error",
                  title: "PTT KEP Gönderim Hatası",
                  text: sendRes.message || "İleti PTT KEP servisi tarafından kabul edilmedi."
                });
                kepSendDone();
                return;
              }

              const trackingCode = String(sendRes.kep_id || sendRes.takip_kodu || "").trim();
              kepModal.modal("hide");
              Swal.fire({
                title: "KEP İletisi Başarıyla Gönderildi!",
                icon: "success",
                html: trackingCode
                  ? '<div class="text-muted mb-2">PTT Takip Kodu (KepId)</div><code class="d-block p-2 bg-light rounded text-primary text-break font-monospace">' + escapeEvrakHtml(trackingCode) + '</code><div class="mt-2 text-success small"><i class="bx bx-check-double me-1"></i> Resmi CAdES-BES imzası doğrulandı, PTT tarafından kabul edildi.</div>'
                  : '<div class="text-warning">Gönderim tamamlandı; takip kodu kayda işlendi.</div>',
                confirmButtonText: "Tamam"
              }).then(() => location.reload());
            }).fail(xhr => {
              Swal.fire({
                target: document.getElementById("modalKepGonderisi"),
                icon: "error",
                title: "Gönderim Hatası",
                text: xhr.responseJSON?.message || (xhr.statusText === "timeout" ? "PTT KEP servisi zamanında yanıt vermedi. İleti iletilmiş olabilir; Evrak Takip listesinden durumu kontrol edip tekrar göndermeden önce doğrulayın." : "PTT KEP servisine bağlanılamadı.")
              });
              kepSendDone();
            });
          })
          .catch(err => {
            Swal.fire({
              target: document.getElementById("modalKepGonderisi"),
              icon: "error",
              title: "Yerel Ajan Hatası",
              text: "Yerel E-İmza Ajanı ile iletişim kurulamadı: " + err.message
            });
            kepSendDone();
          });
        }).fail(xhr => {
          Swal.fire({
            target: document.getElementById("modalKepGonderisi"),
            icon: "error",
            title: "MIME Hazırlama Hatası",
            text: xhr.responseJSON?.message || "PTT KEP servisine bağlanılamadı."
          });
          kepSendDone();
        });

      } else {
        // Fallback: Yerel ajan bağlı değilse sunucu üzerinden klasik gönderim
        const data = new FormData();
        data.append("action", approvedKepEvrakId ? "kep-gonder" : "kep-dogrudan-gonder");
        if (approvedKepEvrakId) { data.append("evrak_id", approvedKepEvrakId); data.append("alici_kep", addresses.join(";")); data.append("paket_turu", "Standart"); }
        else data.append("kep_alicilar", addresses.join(";"));
        data.append("kep_konu", subject); data.append("kep_icerik", content);
        data.append("kep_ileti_tipi", $("#modal_kep_ileti_tipi").val() || "standart"); data.append("kep_ileti_detayi", $("#modal_kep_ileti_detayi").val() || ""); data.append("kep_paket_turu", "Standart");
        data.append("eimza_pin", pin);
        if (!approvedKepEvrakId) Array.from($("#modal_kep_ekler")[0].files || []).forEach(file => data.append("kep_ekler[]", file, file.name));
        $.ajax({ url: api_url, type: "POST", data, contentType: false, processData: false, dataType: "json" })
          .done(response => {
            if (response.status !== "success") return Swal.fire("Gönderim Hatası", response.message || "KEP gönderilemedi.", "error");
            const trackingCode = String(response.kep_id || response.takip_kodu || "").trim();
            kepModal.modal("hide");
            Swal.fire({
              title: "Gönderildi",
              icon: "success",
              html: trackingCode
                ? '<div class="text-muted mb-2">PTT Takip Kodu</div><code class="d-block p-2 bg-light rounded text-primary text-break">' + escapeEvrakHtml(trackingCode) + "</code>"
                : '<div class="text-warning">Gönderim tamamlandı; takip kodu kayda işlendi.</div>',
              confirmButtonText: "Tamam",
            }).then(() => location.reload());
          })
          .fail(xhr => Swal.fire("Gönderim Hatası", xhr.responseJSON?.message || "PTT KEP servisine bağlanılamadı.", "error"))
          .always(() => kepSendDone());
      }
    });
  });

  kepModal.on("hidden.bs.modal", function () {
    approvedKepEvrakId = "";
    renderKepOnayliDosyalar("[]");
    $("#modal_kep_konu, #modal_kep_ileti_detayi, #modal_kep_icerik").prop("readonly", false);
    if ($.fn.summernote && $("#modal_kep_icerik").next(".note-editor").length) $("#modal_kep_icerik").summernote("enable");
    $("#modal_kep_ekler").closest(".border").removeClass("d-none");
  });

  const SUMMARY_STATE_KEY = "evrak_summary_cards_state";

  function setSummaryCardsVisibility(visible) {
    document.documentElement.classList.toggle("evrak-summary-hidden", !visible);
    $("#btnToggleSummaryCards")
      .attr("aria-expanded", visible ? "true" : "false")
      .attr("title", visible ? "Özet Kartları Gizle" : "Özet Kartları Göster")
      .find("i")
      .attr("class", visible ? "bx bx-chevron-up" : "bx bx-chevron-down");
  }

  $("#btnToggleSummaryCards").on("click", function (e) {
    e.preventDefault();
    const isCurrentlyHidden = document.documentElement.classList.contains("evrak-summary-hidden");
    const shouldShow = isCurrentlyHidden;
    setSummaryCardsVisibility(shouldShow);
    try {
      localStorage.setItem(SUMMARY_STATE_KEY, shouldShow ? "visible" : "hidden");
    } catch (e) {}
  });

  // İlk yüklemedeki buton ikonu senkronizasyonu
  (function initSummaryCardsState() {
    const isHidden = localStorage.getItem(SUMMARY_STATE_KEY) === "hidden";
    setSummaryCardsVisibility(!isHidden);
  })();

  // --- KEP İletisi ve Delil Önizleme Modalı ---
  function ensureKepPreviewModalInBody() {
    const modalEl = $("#modalKepOnizleme");
    if (modalEl.length > 0 && modalEl.parent().prop("tagName") !== "BODY") {
      modalEl.appendTo("body");
    }
  }
  ensureKepPreviewModalInBody();

  let activeKepPreviewEvrakId = null;
  let activeKepPreviewKepId = null;

  function formatFileSize(bytes) {
    if (!bytes || isNaN(bytes)) return "";
    if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2) + " MB";
    return (bytes / 1024).toFixed(1) + " KB";
  }

  function renderKepPreview(data) {
    activeKepPreviewEvrakId = data.evrak_id || null;
    activeKepPreviewKepId = data.kep_id || null;

    // Üst Başlık & Rozet
    const badge = data.durum_rozeti || { ad: data.durum || "Gönderildi", badge: "bg-primary-subtle text-primary border-primary-subtle" };
    $("#kepPreviewDurumBadge").attr("class", "badge px-3 py-1 font-size-12 rounded-pill fw-semibold border " + badge.badge).text(badge.ad);

    // Üst Bilgiler
    $("#kepPreviewGonderen").text(data.gonderen_kep || "-");

    // Alıcılar
    const alicilarEl = $("#kepPreviewAlicilar").empty();
    if (Array.isArray(data.alici_listesi) && data.alici_listesi.length > 0) {
      data.alici_listesi.forEach(addr => {
        alicilarEl.append($("<span>").addClass("badge bg-info-subtle text-info border border-info-subtle font-monospace font-size-11").text(addr));
      });
    } else if (data.alici_kep) {
      alicilarEl.append($("<span>").addClass("badge bg-info-subtle text-info border border-info-subtle font-monospace font-size-11").text(data.alici_kep));
    } else {
      alicilarEl.text("-");
    }

    $("#kepPreviewKepId").text(data.kep_id || "-").attr("title", data.kep_id || "");
    $("#kepPreviewTarih").text(data.tarih || "-");
    $("#kepPreviewPaketTuru").text(data.paket_turu || "Standart");

    // İleti Sekmesi
    $("#kepPreviewKonu").text(data.konu || "-");
    const icerikHtml = data.icerik ? String(data.icerik) : "<div class='text-muted fst-italic'>İleti metni bulunmuyor.</div>";
    $("#kepPreviewIcerik").html(icerikHtml);

    // Ekler
    const eklerWrapper = $("#kepPreviewEklerWrapper");
    const eklerListesi = $("#kepPreviewEklerListesi").empty();
    if (Array.isArray(data.ekler) && data.ekler.length > 0) {
      $("#kepPreviewEkSayisi").text(data.ekler.length);
      data.ekler.forEach(file => {
        const sizeStr = file.boyut ? formatFileSize(file.boyut) : "";
        const col = $("<div>").addClass("col-md-6 col-12");
        const card = $("<div>").addClass("border rounded-3 p-2 bg-light d-flex align-items-center justify-content-between gap-2");
        const fileInfo = $("<div>").addClass("d-flex align-items-center gap-2 min-w-0");
        fileInfo.append($("<span>").addClass("badge bg-primary-subtle text-primary p-2 rounded-circle flex-shrink-0").append($("<i>").addClass("bx bx-file font-size-16")));
        const textWrapper = $("<div>").addClass("min-w-0");
        textWrapper.append($("<div>").addClass("fw-bold font-size-12 text-truncate").text(file.dosya_adi));
        if (sizeStr) textWrapper.append($("<div>").addClass("text-muted font-size-11").text(sizeStr));
        fileInfo.append(textWrapper);
        const actionBtn = $("<a>").addClass("btn btn-sm btn-subtle-primary flex-shrink-0")
          .attr({ href: file.dosya_yolu, target: "_blank", title: "Dosyayı İndir" })
          .append($("<i>").addClass("bx bx-download"));
        card.append(fileInfo, actionBtn).appendTo(col);
        eklerListesi.append(col);
      });
      eklerWrapper.removeClass("d-none");
    } else {
      eklerWrapper.addClass("d-none");
    }

    // Deliller Sekmesi
    const deliller = Array.isArray(data.deliller) ? data.deliller : [];
    $("#kepPreviewDelilSayisiBadge").text(deliller.length);
    const delilListEl = $("#kepPreviewDelillerListesi").empty();

    if (deliller.length === 0) {
      delilListEl.html('<div class="text-center py-4 text-muted font-size-13"><i class="bx bx-info-circle me-1"></i> Henüz kayıtlı delil bulunmuyor. Yukarıdaki "PTT\'den Delilleri Güncelle" butonuna tıklayarak PTT sistemini sorgulayabilirsiniz.</div>');
    } else {
      deliller.forEach(delil => {
        const itemCard = $("<div>").addClass("card border rounded-3 p-3 shadow-none bg-white mb-2");
        const headerRow = $("<div>").addClass("d-flex align-items-center justify-content-between mb-2 flex-wrap gap-2");

        const titleGroup = $("<div>").addClass("d-flex align-items-center gap-2");
        titleGroup.append($("<span>").addClass("badge rounded-circle p-2 " + (delil.badge || "bg-primary-subtle text-primary")).append($("<i>").addClass((delil.icon || "bx bx-check") + " font-size-16")));
        titleGroup.append($("<div>").append($("<strong>").addClass("font-size-13 text-dark").text(delil.tur_adi || "PTT Delili"), $("<div>").addClass("text-muted font-size-11").text("Sunucu: " + (delil.kephs || "PTT KEPHS") + " • Zaman: " + (delil.olay_zamani || "-"))));

        const actionGroup = $("<div>").addClass("d-flex align-items-center gap-1");
        const downloadXmlUrl = "views/evrak-takip/api.php?action=kep-delil-indir&delil_id=" + encodeURIComponent(delil.delil_id) + "&download=1";
        actionGroup.append($("<a>").addClass("btn btn-sm btn-outline-primary font-size-11 px-2 py-1").attr({ href: downloadXmlUrl, target: "_blank", title: "ETSI REM Resmi Delil XML Dosyasını İndir" }).append($("<i>").addClass("bx bx-download me-1"), "XML Delili İndir"));

        headerRow.append(titleGroup, actionGroup);
        itemCard.append(headerRow);

        if (delil.aciklama) {
          itemCard.append($("<div>").addClass("font-size-12 text-muted bg-light p-2 rounded border").append($("<span>").addClass("fw-semibold text-dark").text("Açıklama: "), $("<span>").text(delil.aciklama)));
        }

        itemCard.append($("<div>").addClass("font-size-11 text-muted font-monospace mt-2 text-truncate").text("Delil ID: " + delil.delil_id));
        delilListEl.append(itemCard);
      });
    }

    // Footer
    if (data.evrak_no && data.evrak_no !== "-") {
      $("#kepPreviewFooterEvrakNo").text("Resmi Evrak Kayıt No: #" + data.evrak_no);
    } else {
      $("#kepPreviewFooterEvrakNo").text("");
    }

    if (data.encrypted_id) {
      $("#btnKepPreviewPdf").removeClass("d-none").data("id", data.encrypted_id);
    } else {
      $("#btnKepPreviewPdf").addClass("d-none");
    }

    $("#kepPreviewLoader").addClass("d-none");
    $("#kepPreviewContent").removeClass("d-none");
  }

  function openKepPreviewModal(evrakId, kepId) {
    ensureKepPreviewModalInBody();
    const modal = $("#modalKepOnizleme");
    $("#kepPreviewLoader").removeClass("d-none");
    $("#kepPreviewContent").addClass("d-none");
    $("#tabKepIleti-tab").tab("show");
    modal.modal("show");

    $.ajax({
      url: api_url,
      type: "POST",
      data: { action: "kep-detay-getir", id: evrakId, kep_id: kepId },
      dataType: "json"
    }).done(function (res) {
      if (res.status !== "success" || !res.data) {
        modal.modal("hide");
        return Swal.fire("Hata", res.message || "KEP iletisi detayları yüklenemedi.", "error");
      }
      renderKepPreview(res.data);
      if (evrakDataTable) {
        evrakDataTable.ajax.reload(null, false);
      }
    }).fail(function (xhr) {
      modal.modal("hide");
      Swal.fire("Hata", xhr.responseJSON?.message || "Sunucu ile iletişim kurulamadı.", "error");
    });
  }

  // KEP Önizleme Butonu Tıklaması
  $(document).on("click", ".btn-kep-onizle, .btn-kep-onizle-menu", function (e) {
    e.preventDefault();
    e.stopPropagation();
    const id = $(this).data("id");
    const kepId = $(this).data("kep-id") || "";
    openKepPreviewModal(id, kepId);
  });

  // PTT'den Delilleri Canlı Yenileme
  $(document).on("click", "#btnKepDelilYenile", function () {
    const btn = $(this);
    const originalHtml = btn.html();
    btn.prop("disabled", true).html('<i class="bx bx-loader-alt bx-spin me-1"></i> PTT Sorgulanıyor...');

    $.ajax({
      url: api_url,
      type: "POST",
      data: { action: "kep-detay-getir", id: activeKepPreviewEvrakId, kep_id: activeKepPreviewKepId },
      dataType: "json"
    }).done(function (res) {
      if (res.status === "success" && res.data) {
        renderKepPreview(res.data);
        $("#tabKepDeliller-tab").tab("show");
        if (evrakDataTable) {
          evrakDataTable.ajax.reload(null, false);
        }
        Swal.fire({ toast: true, position: "top-end", icon: "success", title: "PTT delil kayıtları güncellendi", showConfirmButton: false, timer: 2000 });
      } else {
        Swal.fire("Uyarı", res.message || "Delil güncellemesi yapılamadı.", "warning");
      }
    }).fail(function () {
      Swal.fire("Hata", "PTT KEP servisine ulaşılamadı.", "error");
    }).always(function () {
      btn.prop("disabled", false).html(originalHtml);
    });
  });

  // Kep Takip Kodu Kopyalama
  $(document).on("click", "#btnCopyKepId", function () {
    const text = $("#kepPreviewKepId").text().trim();
    if (text && text !== "-") {
      navigator.clipboard.writeText(text).then(function () {
        Swal.fire({ toast: true, position: "top-end", icon: "success", title: "PTT KEP Takip Kodu kopyalandı", showConfirmButton: false, timer: 1500 });
      });
    }
  });

  // KEP Modalından Resmi Evrak PDF'ini Açma
  $(document).on("click", "#btnKepPreviewPdf", function () {
    const id = $(this).data("id");
    if (id) {
      showPdfFromRequest({ type: "GET", data: { id: id } });
    }
  });

  // Tablo Satırı Tıklaması KEP Koruma
  $("#evrakTable tbody").on("click", "tr", function (e) {
    if ($(e.target).closest("a, button, input, .dropdown, .popover, .action-btn-group, .evrak-imza-onizle, .e-imza-rozet, .btn-cevap-goster, .evrak-ekler-pdf-goruntule").length) return;
    const kepBtn = $(this).find(".btn-kep-onizle");
    if (kepBtn.length) {
      e.preventDefault();
      kepBtn.first().trigger("click");
    }
  });
});

function applyUetsLock(locked) {
  const textFields = ['input[name="tarih"]', 'input[name="kurum_adi"]', "#muhatap_alt_birim", "#muhatap_adres", "#ilgiler", "#ekler"];
  textFields.forEach(function (selector) { $(selector).prop("readonly", locked); });
  $('input[name="evrak_no"]').prop("readonly", true);
  $("#konu").prop("disabled", locked);
  $("#gelenEkDosyalari").prop("disabled", locked).closest(".mb-3").find(".btn-subtle-danger").toggle(!locked);
  $("#gelenEkDosyaDropzone").toggleClass("d-none", locked);
  $("#evrakModal").toggleClass("uets-kilitli", locked);
  $("#evrakKilitRozet").toggleClass("d-none", !locked);
  $("#btnEvrakKaydet").text(locked ? "Kaydet" : "Bilgileri Kaydet");
  $("#evrakOcrPanel").toggleClass("d-none", locked);
  const saltOkunurAlanlar = $('input[name="tarih"]').closest(".mb-3")
    .add($('input[name="evrak_no"]').closest(".mb-3"))
    .add($("#konu").closest(".mb-3"))
    .add($('input[name="kurum_adi"]').closest(".mb-3"));
  saltOkunurAlanlar.toggleClass("d-none", locked);
  $("#tipGelen").closest(".mb-3").toggleClass("d-none", locked);
  $("#uetsOzetKart").remove();
  if (locked) {
    const esc = function (v) { return $("<div>").text(v == null || v === "" ? "-" : String(v)).html(); };
    const konu = $("#konu option:selected").text() || $("#konu").val();
    const satir = function (etiket, deger, ikon) {
      return '<div class="uets-ozet-satir"><span class="uets-ozet-etiket"><i class="bx ' + ikon + '"></i>' + etiket + '</span><span class="uets-ozet-deger">' + esc(deger) + "</span></div>";
    };
    const ozet = '<div id="uetsOzetKart" class="uets-ozet-kart mb-3">' +
      satir("Konu", konu, "bx-text") +
      satir("Kurum", $('input[name="kurum_adi"]').val(), "bx-buildings") +
      satir("Evrak No", $('input[name="evrak_no"]').val(), "bx-hash") +
      satir("Evrak Tarihi", $('input[name="tarih"]').val(), "bx-calendar") +
      "</div>";
    $("#tipGelen").closest(".mb-3").after(ozet);
  }
  $("#uetsKilitUyari").remove();
  if (locked) {
    $("#evrakModal .modal-body").first().prepend('<div id="uetsKilitUyari" class="uets-kilit-uyari d-flex align-items-start gap-3 mb-4"><span class="uets-kilit-ikon"><i class="bx bx-lock-alt"></i></span><div><div class="fw-bold">UETS tebligatı — içerik korumalı</div><div class="font-size-12 text-muted mt-1">Evrakın içeriği, dosyaları ve tarihi değiştirilemez. <strong>İlgili personel, cevap durumu ve termin</strong> bilgilerini sağ taraftan güncelleyebilirsiniz.</div></div></div>');
  }
}

$(function () {
  $("#evrakModal").on("hidden.bs.modal", function () { applyUetsLock(false); });
  const sevkApi = "views/evrak-takip/api.php";
  const escapeHtml = function (value) {
    return $("<div>").text(value == null ? "" : String(value)).html();
  };
  const sevkDurum = { bekliyor: ["Bekliyor", "warning"], goruldu: ["Görüldü", "success"], iletildi: ["İletildi", "secondary"] };
  const islemEtiket = {
    sevk: "Sevk edildi",
    sevk_goruldu: "Sevk görüldü",
    goruntuleme: "Evrak görüntülendi",
    eyp_indirme: "EYP paketi indirildi",
    uets_alindi: "UETS'ten alındı",
    kayit: "Evrak kaydedildi",
    duzenleme: "Evrak güncellendi",
    atama: "Personel ataması",
    cevap: "Cevap bilgisi",
    onay_sunuldu: "Onaya sunuldu",
    onay_imzalandi: "İmzalandı",
    onay_tamamlandi: "Onay tamamlandı",
    onay_iade: "İade edildi",
    onay_geri_alindi: "Onay geri alındı",
    karsi_no_guncellendi: "Karşı kurum evrak no güncellendi",
    dosya_acildi: "Dosya açıldı",
    kep_gonderildi: "KEP ile gönderildi",
    kep_alindi: "KEP ile alındı",
    kep_delil: "PTT KEP delili",
    kep_hatasi: "KEP gönderimi başarısız",
  };

  const sevkListe = $("#uetsSevkPersonelListesi");

  function sevkSecimGuncelle() {
    $("#uetsSevkSecilenSayi").text(sevkListe.find(".uets-sevk-kisi.secili").length);
  }

  function sevkBasHarf(ad) {
    const p = String(ad || "?").trim().split(/\s+/);
    return ((p[0] || "?").charAt(0) + (p.length > 1 ? p[p.length - 1].charAt(0) : "")).toLocaleUpperCase("tr-TR");
  }

  $(document).on("click", ".uets-sevk-kisi:not(.disabled)", function () {
    $(this).toggleClass("secili");
    $(this).find("input").prop("checked", $(this).hasClass("secili"));
    sevkSecimGuncelle();
  });

  $("#uets_sevk_ara").on("input", function () {
    const q = $(this).val().toLocaleLowerCase("tr-TR").trim();
    let gorunen = 0;
    sevkListe.find(".uets-sevk-kisi").each(function () {
      const eslesme = !q || String($(this).data("arama")).indexOf(q) !== -1;
      $(this).toggleClass("d-none", !eslesme);
      if (eslesme) gorunen++;
    });
    sevkListe.find(".uets-sevk-bos").toggleClass("d-none", gorunen > 0);
  });

  $("#btnUetsSevkTumunuSec").on("click", function () {
    sevkListe.find(".uets-sevk-kisi:not(.d-none):not(.disabled)").addClass("secili").find("input").prop("checked", true);
    sevkSecimGuncelle();
  });

  $("#btnUetsSevkTemizle").on("click", function () {
    sevkListe.find(".uets-sevk-kisi").removeClass("secili").find("input").prop("checked", false);
    sevkSecimGuncelle();
  });

  $(document).on("click", ".btn-uets-sevk", function () {
    const id = $(this).data("id");
    $("#uetsSevkEvrakId").val(id);
    $("#uetsSevkKonu").text($(this).data("subject") || "-");
    $("#uets_sevk_notu").val("");
    $("#uets_sevk_ara").val("");
    sevkListe.html('<div class="text-center text-muted py-4"><i class="bx bx-loader-alt bx-spin font-size-20"></i></div>');
    sevkSecimGuncelle();
    $("#modalUetsSevk").modal("show");
    $.post(sevkApi, { action: "uets-sevk-personel-listesi", id: id }, null, "json")
      .done(function (res) {
        if (res.status !== "success") {
          sevkListe.empty();
          Swal.fire("Hata", res.message || "Personel listesi alınamadı.", "error");
          return;
        }
        const rows = res.data || [];
        if (!rows.length) {
          sevkListe.html('<div class="text-center text-muted py-4 font-size-13">Sevk edilebilecek personel bulunamadı.</div>');
          return;
        }
        let html = "";
        rows.forEach(function (u) {
          const arama = (u.adi + " " + (u.unvan || "")).toLocaleLowerCase("tr-TR");
          html += '<div class="uets-sevk-kisi' + (u.devre_disi ? " disabled" : "") + '" data-arama="' + escapeHtml(arama) + '"' + (u.devre_disi ? ' title="' + escapeHtml(u.neden) + '"' : "") + ">" +
            '<input type="checkbox" value="' + escapeHtml(u.id) + '"' + (u.devre_disi ? " disabled" : "") + ">" +
            '<span class="uets-sevk-avatar">' + escapeHtml(sevkBasHarf(u.adi)) + "</span>" +
            '<span class="uets-sevk-bilgi"><span class="uets-sevk-ad">' + escapeHtml(u.adi) + "</span>" +
            (u.unvan ? '<span class="uets-sevk-unvan">' + escapeHtml(u.unvan) + "</span>" : "") +
            (u.devre_disi ? '<span class="uets-sevk-neden"><i class="bx bx-lock-alt"></i> ' + escapeHtml(u.neden) + "</span>" : "") + "</span>" +
            '<i class="bx bx-check-circle uets-sevk-tik"></i></div>';
        });
        sevkListe.html(html + '<div class="uets-sevk-bos d-none text-center text-muted py-3 font-size-13">Eşleşen personel yok.</div>');
      })
      .fail(function () {
        sevkListe.empty();
        Swal.fire("Hata", "Personel listesi alınamadı.", "error");
      });
  });

  const gorevListe = $("#evrakGorevPersonelListesi");
  const gorevListeSelect = $("#evrak_gorev_liste");

  function gorevSecimGuncelle() {
    $("#evrakGorevSecilenSayi").text(gorevListe.find(".uets-sevk-kisi.secili").length);
  }

  if (gorevListeSelect.length && $.fn.select2) {
    gorevListeSelect.select2({ dropdownParent: $("#modalEvrakGorev"), width: "100%", minimumResultsForSearch: 8 });
  }

  $(document).on("click", "#evrakGorevPersonelListesi .uets-sevk-kisi", gorevSecimGuncelle);

  $("#evrak_gorev_ara").on("input", function () {
    const q = $(this).val().toLocaleLowerCase("tr-TR").trim();
    let gorunen = 0;
    gorevListe.find(".uets-sevk-kisi").each(function () {
      const eslesme = !q || String($(this).data("arama")).indexOf(q) !== -1;
      $(this).toggleClass("d-none", !eslesme);
      if (eslesme) gorunen++;
    });
    gorevListe.find(".uets-sevk-bos").toggleClass("d-none", gorunen > 0);
  });

  $(document).on("click", ".btn-evrak-gorev", function () {
    const id = $(this).data("id");
    $("#evrakGorevEvrakId").val(id);
    $("#evrak_gorev_baslik, #evrak_gorev_aciklama, #evrak_gorev_tarih, #evrak_gorev_saat, #evrak_gorev_ara").val("");
    gorevListeSelect.empty().trigger("change");
    gorevListe.html('<div class="text-center text-muted py-4"><i class="bx bx-loader-alt bx-spin font-size-20"></i></div>');
    gorevSecimGuncelle();
    $("#modalEvrakGorev").modal("show");
    $.post(sevkApi, { action: "evrak-gorev-hazirla", id: id }, null, "json")
      .done(function (res) {
        if (res.status !== "success") {
          gorevListe.empty();
          Swal.fire("Hata", res.message || "Görev bilgileri alınamadı.", "error");
          return;
        }
        const d = res.data || {};
        $("#evrak_gorev_baslik").val(d.baslik || "");
        $("#evrak_gorev_aciklama").val(d.aciklama || "");
        const listeler = d.listeler || [];
        gorevListeSelect.empty();
        if (!listeler.length) {
          gorevListeSelect.append(new Option("Evrak Görevleri (otomatik oluşturulur)", "", true, true));
        }
        listeler.forEach(function (l, i) {
          gorevListeSelect.append(new Option(l.baslik, l.id, i === 0, i === 0));
        });
        gorevListeSelect.trigger("change");
        const rows = d.kullanicilar || [];
        if (!rows.length) {
          gorevListe.html('<div class="text-center text-muted py-4 font-size-13">Atanabilecek personel bulunamadı.</div>');
          return;
        }
        let html = "";
        rows.forEach(function (u) {
          const ad = u.adi + (u.ben ? " (Ben)" : "");
          const arama = (ad + " " + (u.unvan || "")).toLocaleLowerCase("tr-TR");
          html += '<div class="uets-sevk-kisi" data-arama="' + escapeHtml(arama) + '">' +
            '<input type="checkbox" value="' + escapeHtml(u.id) + '">' +
            '<span class="uets-sevk-avatar">' + escapeHtml(sevkBasHarf(u.adi)) + "</span>" +
            '<span class="uets-sevk-bilgi"><span class="uets-sevk-ad">' + escapeHtml(ad) + "</span>" +
            (u.unvan ? '<span class="uets-sevk-unvan">' + escapeHtml(u.unvan) + "</span>" : "") + "</span>" +
            '<i class="bx bx-check-circle uets-sevk-tik"></i></div>';
        });
        gorevListe.html(html + '<div class="uets-sevk-bos d-none text-center text-muted py-3 font-size-13">Eşleşen personel yok.</div>');
      })
      .fail(function () {
        gorevListe.empty();
        Swal.fire("Hata", "Görev bilgileri alınamadı.", "error");
      });
  });

  $("#btnEvrakGorevKaydet").on("click", function () {
    const baslik = $.trim($("#evrak_gorev_baslik").val());
    const atanan = gorevListe.find(".uets-sevk-kisi.secili input").map(function () { return this.value; }).get();
    if (!baslik) {
      Swal.fire("Uyarı", "Görev başlığı zorunludur.", "warning");
      return;
    }
    if (!atanan.length) {
      Swal.fire("Uyarı", "Lütfen görevin atanacağı en az bir personel seçiniz.", "warning");
      return;
    }
    const btn = $(this);
    const btnHtml = btn.html();
    btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Oluşturuluyor...');
    $.post(sevkApi, {
      action: "evrak-gorev-olustur",
      id: $("#evrakGorevEvrakId").val(),
      baslik: baslik,
      aciklama: $("#evrak_gorev_aciklama").val(),
      tarih: $("#evrak_gorev_tarih").val(),
      saat: $("#evrak_gorev_saat").val(),
      liste_id: gorevListeSelect.val() || "",
      atanan_user_ids: atanan,
    }, null, "json")
      .done(function (res) {
        if (res.status === "success") {
          $("#modalEvrakGorev").modal("hide");
          Swal.fire({ icon: "success", title: "Görev oluşturuldu", text: res.message, timer: 1800, showConfirmButton: false });
        } else {
          Swal.fire("Hata", res.message || "Görev oluşturulamadı.", "error");
        }
      })
      .fail(function () {
        Swal.fire("Hata", "Görev oluşturulamadı.", "error");
      })
      .always(function () {
        btn.prop("disabled", false).html(btnHtml);
      });
  });
  $("#btnUetsSevkKaydet").on("click", function () {
    const alan = sevkListe.find(".uets-sevk-kisi.secili input").map(function () { return this.value; }).get();
    if (!alan.length) {
      Swal.fire("Uyarı", "Lütfen sevk edilecek en az bir personel seçiniz.", "warning");
      return;
    }
    const btn = $(this);
    const btnHtml = btn.html();
    const kilitler = $("#modalUetsSevk [data-bs-dismiss], #modalUetsSevk .btn-close");
    btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Sevk ediliyor...');
    kilitler.prop("disabled", true);
    sevkListe.css({ "pointer-events": "none", opacity: 0.6 });
    $("#uets_sevk_notu, #uets_sevk_ara").prop("disabled", true);
    $.post(sevkApi, {
      action: "uets-sevk-et",
      id: $("#uetsSevkEvrakId").val(),
      alan_user_ids: alan,
      sevk_notu: $("#uets_sevk_notu").val(),
    }, null, "json")
      .done(function (res) {
        if (res.status === "success") {
          $("#modalUetsSevk").modal("hide");
          Swal.fire({ icon: "success", title: "Sevk edildi", text: res.message, timer: 1800, showConfirmButton: false });
        } else {
          Swal.fire("Hata", res.message || "Sevk işlemi yapılamadı.", "error");
        }
      })
      .fail(function () {
        Swal.fire("Hata", "Sevk işlemi yapılamadı.", "error");
      })
      .always(function () {
        btn.prop("disabled", false).html(btnHtml);
        kilitler.prop("disabled", false);
        sevkListe.css({ "pointer-events": "", opacity: "" });
        $("#uets_sevk_notu, #uets_sevk_ara").prop("disabled", false);
      });
  });

  const onayIslem = {
    onay_sunuldu: ["Onaya sunuldu", "primary", "bx-send"],
    onay_imzalandi: ["İmzalandı", "success", "bx-pen"],
    onay_tamamlandi: ["Onaylandı", "success", "bx-check-double"],
    onay_iade: ["İmzacı iade etti", "danger", "bx-undo"],
    onay_geri_alindi: ["Geri alındı", "warning", "bx-revision"],
  };

  $(document).on("click", ".btn-onay-tarihce", function () {
    $("#onayTarihceKonu").text($(this).data("subject") || "-");
    $("#onayTarihceListe").html('<div class="text-muted py-2"><i class="bx bx-loader-alt bx-spin"></i> Yükleniyor...</div>');
    $("#modalOnayTarihce").modal("show");
    $.post(sevkApi, { action: "evrak-onay-tarihcesi", id: $(this).data("id") }, null, "json")
      .done(function (res) {
        if (res.status !== "success") {
          $("#onayTarihceListe").html('<div class="alert alert-danger mb-0">' + escapeHtml(res.message || "Tarihçe alınamadı.") + "</div>");
          return;
        }
        if (!(res.data || []).length) {
          $("#onayTarihceListe").html('<div class="alert alert-light border text-center text-muted mb-0">Bu evrak için henüz onay hareketi bulunmuyor.</div>');
          return;
        }
        let html = '<ul class="list-group list-group-flush border rounded-3">';
        res.data.forEach(function (r) {
          const d = onayIslem[r.islem] || [r.islem, "secondary", "bx-info-circle"];
          html += '<li class="list-group-item py-2"><div class="d-flex justify-content-between align-items-center gap-2">' +
            '<div><span class="badge bg-' + d[1] + "-subtle text-" + d[1] + " border border-" + d[1] + '-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold"><i class="bx ' + d[2] + '"></i> ' + escapeHtml(d[0]) + "</span> " +
            '<strong class="font-size-12">' + escapeHtml(r.islem_yapan) + "</strong></div>" +
            '<span class="font-size-12 text-muted text-nowrap">' + escapeHtml(r.tarih) + "</span></div>" +
            (r.aciklama ? '<div class="font-size-12 text-muted mt-1">' + escapeHtml(r.aciklama) + "</div>" : "") + "</li>";
        });
        $("#onayTarihceListe").html(html + "</ul>");
      })
      .fail(function () {
        $("#onayTarihceListe").html('<div class="alert alert-danger mb-0">Tarihçe alınamadı.</div>');
      });
  });

  function karsiTarihAyarla(deger) {
    const el = $("#karsi_evrak_tarihi")[0];
    if (!el) return;
    if (!el._flatpickr && typeof $.fn.flatpickr === "function") $(el).flatpickr({ dateFormat: "d.m.Y", allowInput: true });
    if (el._flatpickr) {
      if (deger) el._flatpickr.setDate(deger, false, "d.m.Y");
      else el._flatpickr.clear();
    } else {
      el.value = deger || "";
    }
  }

  $(document).on("click", ".evrak-karsi-no", function () {
    const id = $(this).data("id");
    $("#karsiNoEvrakId").val(id);
    $("#karsi_evrak_no, #karsi_evrak_aciklama").val("");
    karsiTarihAyarla("");
    $("#karsiNoKonu, #karsiNoKurum, #karsiNoBizimNo").text("-");
    $("#karsiNoGecmis").html('<div class="text-muted py-2"><i class="bx bx-loader-alt bx-spin"></i> Yükleniyor...</div>');
    if ($("#modalKarsiNo").parent()[0] !== document.body) $("#modalKarsiNo").appendTo("body");
    $("#modalKarsiNo").modal("show");
    $.post(sevkApi, { action: "evrak-karsi-no-getir", id: id }, null, "json")
      .done(function (res) {
        if (res.status !== "success") {
          $("#karsiNoGecmis").html('<div class="alert alert-danger mb-0">' + escapeHtml(res.message || "Bilgi alınamadı.") + "</div>");
          return;
        }
        const d = res.data;
        $("#karsiNoKonu").text(d.konu || "-");
        $("#karsiNoKurum").text(d.kurum_adi || "-");
        $("#karsiNoBizimNo").text(d.evrak_no || "-");
        $("#karsi_evrak_no").val(d.karsi_evrak_no || "");
        $("#karsi_evrak_aciklama").val(d.karsi_evrak_aciklama || "");
        karsiTarihAyarla(d.karsi_evrak_tarihi || "");
        if (!(d.gecmis || []).length) {
          $("#karsiNoGecmis").html('<div class="alert alert-light border text-center text-muted mb-0">Henüz karşı kurum numarası girilmemiş.</div>');
          return;
        }
        let html = '<ul class="list-group list-group-flush border rounded-3">';
        d.gecmis.forEach(function (r) {
          html += '<li class="list-group-item py-2"><div class="d-flex justify-content-between gap-2"><strong class="font-size-12">' + escapeHtml(r.islem_yapan) + "</strong>" +
            '<span class="font-size-12 text-muted text-nowrap">' + escapeHtml(r.tarih) + "</span></div>" +
            '<div class="font-size-12 text-muted mt-1">' + escapeHtml(r.aciklama) + "</div></li>";
        });
        $("#karsiNoGecmis").html(html + "</ul>");
      })
      .fail(function () {
        $("#karsiNoGecmis").html('<div class="alert alert-danger mb-0">Bilgi alınamadı.</div>');
      });
  });

  $("#karsiNoForm").on("submit", function (e) {
    e.preventDefault();
    const no = String($("#karsi_evrak_no").val() || "").trim();
    if (!no) {
      Swal.fire("Eksik Bilgi", "Karşı kurum evrak numarasını giriniz.", "warning");
      return;
    }
    const btn = $("#btnKarsiNoKaydet").prop("disabled", true);
    $.post(sevkApi, {
      action: "evrak-karsi-no-kaydet",
      id: $("#karsiNoEvrakId").val(),
      karsi_evrak_no: no,
      karsi_evrak_tarihi: $("#karsi_evrak_tarihi").val(),
      karsi_evrak_aciklama: $("#karsi_evrak_aciklama").val(),
    }, null, "json")
      .done(function (res) {
        if (res.status === "success") {
          $("#modalKarsiNo").modal("hide");
          Swal.fire("Başarılı!", res.message, "success").then(() => location.reload());
        } else {
          Swal.fire("Hata!", res.message || "Kaydedilemedi.", "error");
        }
      })
      .fail(function () {
        Swal.fire("Hata!", "Sunucu ile iletişim kurulurken bir hata oluştu.", "error");
      })
      .always(function () { btn.prop("disabled", false); });
  });

  $(document).on("click", "#btnTarihceYazdir", function () {
    const govde = $("#modalUetsTarihce .modal-body").clone();
    govde.find(".bx-spin").closest("div").remove();
    const pencere = window.open("", "_blank");
    if (!pencere) {
      Swal.fire("Engellendi", "Yazdırma penceresi açılamadı; tarayıcınızın açılır pencere engelini kapatın.", "warning");
      return;
    }
    const baslik = "Evrak Tarihçesi";
    pencere.document.write('<!doctype html><html lang="tr"><head><meta charset="utf-8"><title>' + baslik + '</title><style>' +
      'body{font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#111;margin:20px}h1{font-size:18px;margin:0 0 4px}h6{font-size:13px;margin:16px 0 6px}' +
      '.bg-light{background:#f3f4f6;border:1px solid #d1d5db;padding:8px 10px;border-radius:4px;margin:10px 0}' +
      'table{width:100%;border-collapse:collapse}th,td{border:1px solid #9ca3af;padding:4px 6px;text-align:left;vertical-align:top}th{background:#e5e7eb}' +
      'ul{list-style:none;padding:0;margin:0}li{border:1px solid #d1d5db;padding:6px 8px;margin-bottom:4px}.text-muted{color:#555}.badge{border:1px solid #9ca3af;padding:0 6px;border-radius:8px;font-size:11px}' +
      '.row{display:flex;flex-wrap:wrap}.col-sm-6{width:50%;box-sizing:border-box;padding:2px 6px 4px 0}.col-12{width:100%}.text-uppercase{text-transform:uppercase;font-size:10px}.fw-semibold{font-weight:600}' +
      '.alert{border:1px solid #d1d5db;padding:8px;text-align:center}.bx{display:none}.text-nowrap{white-space:nowrap}.foot{margin-top:18px;font-size:11px;color:#555}' +
      '</style></head><body><h1>' + baslik + '</h1>' + govde.html() +
      '<div class="foot">Yazdırma tarihi: ' + new Date().toLocaleString("tr-TR") + '</div></body></html>');
    pencere.document.close();
    pencere.focus();
    setTimeout(function () { pencere.print(); }, 300);
  });

  $(document).on("click", ".btn-uets-tarihce", function () {
    const id = $(this).data("id");
    const full = String($(this).data("full")) === "1";
    const gidenEvrak = String($(this).data("tip")) === "giden";
    $("#uetsSevkZinciri").toggle(!gidenEvrak).prev("h6").toggle(!gidenEvrak);
    $("#uetsTarihceKonu").text($(this).data("subject") || "-");
    $("#uetsTarihceEvrakBilgi").html('<div class="col-12 text-muted font-size-12"><i class="bx bx-loader-alt bx-spin"></i> Evrak bilgileri yükleniyor...</div>');
    $.post(sevkApi, { action: "evrak-tarihce", id: id }, null, "json").done(function (res) {
      let html = "";
      (res.evrak || []).forEach(function (satir) {
        if (!satir[1] || satir[0] === "Konu") return;
        html += '<div class="col-sm-6"><div class="text-muted font-size-11 text-uppercase">' + escapeHtml(satir[0]) + '</div><div class="fw-semibold">' + escapeHtml(satir[1]) + "</div></div>";
      });
      $("#uetsTarihceEvrakBilgi").html(html);
    }).fail(function () { $("#uetsTarihceEvrakBilgi").empty(); });
    $("#uetsSevkZinciri").html('<div class="text-muted py-2"><i class="bx bx-loader-alt bx-spin"></i> Yükleniyor...</div>');
    $("#uetsDenetimIzi").html("");
    $("#uetsDenetimBlok").toggle(full);
    $("#modalUetsTarihce").modal("show");

    if (!gidenEvrak) $.post(sevkApi, { action: "uets-sevk-gecmisi", id: id }, null, "json").done(function (res) {
      if (res.status !== "success") {
        $("#uetsSevkZinciri").html('<div class="alert alert-danger mb-0">' + escapeHtml(res.message || "Sevk geçmişi alınamadı.") + "</div>");
        return;
      }
      if (!(res.data || []).length) {
        $("#uetsSevkZinciri").html('<div class="alert alert-light border text-center text-muted mb-0">Bu evrak henüz sevk edilmemiş.</div>');
        return;
      }
      let html = '<ul class="list-group list-group-flush border rounded-3">';
      res.data.forEach(function (r) {
        const d = sevkDurum[r.durum] || [r.durum, "secondary"];
        html += '<li class="list-group-item py-2"><div class="d-flex justify-content-between align-items-center">' +
          "<div><strong>" + escapeHtml(r.sevk_eden) + '</strong> <i class="bx bx-right-arrow-alt"></i> <strong>' + escapeHtml(r.alan) + "</strong></div>" +
          '<span class="badge bg-' + d[1] + "-subtle text-" + d[1] + ' border border-' + d[1] + '-subtle rounded-pill px-2 font-size-11">' + escapeHtml(d[0]) + "</span></div>" +
          '<div class="font-size-12 text-muted">Sevk: ' + escapeHtml(r.tarih) +
          (r.goruldu ? " · Görüldü: " + escapeHtml(r.goruldu) : "") +
          (r.iletildi ? " · İletildi: " + escapeHtml(r.iletildi) : "") + "</div>" +
          (r.not ? '<div class="font-size-12 mt-1">Not: ' + escapeHtml(r.not) + "</div>" : "") + "</li>";
      });
      $("#uetsSevkZinciri").html(html + "</ul>");
    });

    if (!full) return;
    $("#uetsDenetimIzi").html('<div class="text-muted py-2"><i class="bx bx-loader-alt bx-spin"></i> Yükleniyor...</div>');
    $.post(sevkApi, { action: "evrak-tarihce", id: id }, null, "json").done(function (res) {
      if (res.status !== "success" || !(res.data || []).length) {
        $("#uetsDenetimIzi").html('<div class="alert alert-light border text-center text-muted mb-0">Kayıt bulunamadı.</div>');
        return;
      }
      let html = '<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0 font-size-12"><thead class="table-light"><tr><th>Tarih</th><th>İşlem</th><th>Yapan</th><th>Hedef</th><th>IP</th></tr></thead><tbody>';
      res.data.forEach(function (r) {
        html += "<tr><td class=\"text-nowrap\">" + escapeHtml(r.tarih) + "</td><td>" + escapeHtml(islemEtiket[r.islem] || r.islem) +
          (r.aciklama ? '<div class="text-muted">' + escapeHtml(r.aciklama) + "</div>" : "") + "</td><td>" + escapeHtml(r.islem_yapan) +
          "</td><td>" + escapeHtml(r.hedef) + "</td><td>" + escapeHtml(r.ip) + "</td></tr>";
      });
      $("#uetsDenetimIzi").html(html + "</tbody></table></div>");
    });
  });
});

$(document).on("click", ".btn-cevap-goster", function (e) {
  e.preventDefault();
  e.stopPropagation();
  const id = $(this).data("id");
  const esc = function (v) { return $("<div>").text(v == null ? "" : String(v)).html(); };
  const $modal = $("#modalCevapYazisi");
  const openPdf = function (cevapId) {
    bootstrap.Modal.getOrCreateInstance($modal[0]).hide();
    
    $('<span class="evrak-pdf-goruntule d-none"></span>').data("id", cevapId).appendTo("body").trigger("click").remove();
  };
  $.post("views/evrak-takip/api.php", { action: "evrak-cevap-yazilari", id: id }, null, "json").done(function (res) {
    if (res.status !== "success") {
      Swal.fire("Hata!", res.message || "Cevap bilgisi alınamadı.", "error");
      return;
    }
    const d = res.data;
    const ekDosyalar = d.dosyalar || [];
    if (d.cevaplar.length === 1 && !ekDosyalar.length && !d.cevap_metni) {
      openPdf(d.cevaplar[0].id);
      return;
    }
    let html = '<div class="bg-light border rounded-3 p-2 mb-3 font-size-13"><strong>Gelen Evrak:</strong> ' + esc(d.evrak_no) + " — " + esc(d.konu) + (d.cevap_tarihi ? ' <span class="text-muted">(Cevap tarihi: ' + esc(d.cevap_tarihi) + ")</span>" : "") + "</div>";
    if (!d.cevaplar.length && !ekDosyalar.length && !d.cevap_metni) {
      html += '<div class="alert alert-light border text-muted mb-0">Bu evrak cevaplandı olarak işaretlenmiş ancak sisteme bağlı bir cevap yazısı bulunamadı.</div>';
    }
    d.cevaplar.forEach(function (c) {
      html += '<div class="d-flex justify-content-between align-items-center border rounded-3 p-2 mb-2"><div class="font-size-13"><div class="fw-semibold">' + esc(c.evrak_no || "-") + " · " + esc(c.tarih) + '</div><div class="text-muted font-size-12">' + esc(c.konu) + '</div></div><button type="button" class="btn btn-sm btn-subtle-primary btn-cevap-pdf" data-id="' + esc(c.id) + '"><i class="bx bx-show"></i> PDF</button></div>';
    });
    ekDosyalar.forEach(function (f) {
      html += '<div class="d-flex justify-content-between align-items-center border rounded-3 p-2 mb-2"><div class="font-size-13 fw-semibold text-truncate me-2" title="' + esc(f.name) + '"><i class="bx bx-paperclip"></i> ' + esc(f.name) + '</div><a class="btn btn-sm btn-subtle-primary" target="_blank" href="' + esc(f.url) + '"><i class="bx bx-show"></i> Aç</a></div>';
    });
    if (d.cevap_metni) {
      html += '<div class="border rounded-3 p-2 mb-2 font-size-13"><div class="text-muted font-size-12 mb-1">Cevap yazısı / açıklama</div><div style="white-space:pre-wrap">' + esc(d.cevap_metni) + '</div></div>';
    }
    $("#cevapYazisiBody").html(html);
    bootstrap.Modal.getOrCreateInstance($modal[0]).show();
  }).fail(function () {
    Swal.fire("Hata!", "Cevap bilgisi alınamadı.", "error");
  });
});

$(document).on("click", ".btn-cevap-pdf", function () {
  bootstrap.Modal.getOrCreateInstance(document.getElementById("modalCevapYazisi")).hide();
  $('<span class="evrak-pdf-goruntule d-none"></span>').data("id", $(this).data("id")).appendTo("body").trigger("click").remove();
});

$(function () {
  const params = new URLSearchParams(window.location.search);
  const acilacakEvrak = params.get("evrak");
  if (!acilacakEvrak) return;
  params.delete("evrak");
  const kalan = params.toString();
  window.history.replaceState(null, "", window.location.pathname + (kalan ? "?" + kalan : ""));
  setTimeout(function () {
    $('<a href="javascript:void(0)" class="evrak-duzenle d-none"></a>').data("id", acilacakEvrak).appendTo("body").trigger("click").remove();
  }, 500);
});
