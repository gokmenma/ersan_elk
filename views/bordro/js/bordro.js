// Turkish toUpper Helper
function turkishToUpper(str) {
  if (!str) return "";
  var letters = {
    i: "İ",
    ş: "Ş",
    ğ: "Ğ",
    ü: "Ü",
    ö: "Ö",
    ç: "Ç",
    ı: "I",
  };
  return str
    .replace(/(([iışğüöçı]))/g, function (letter) {
      return letters[letter];
    })
    .toUpperCase();
}

const monthMap = {
  OCAK: 1,
  ŞUBAT: 2,
  MART: 3,
  NİSAN: 4,
  MAYIS: 5,
  HAZİRAN: 6,
  TEMMUZ: 7,
  AĞUSTOS: 8,
  EYLÜL: 9,
  EKİM: 10,
  KASIM: 11,
  ARALIK: 12,
};

function renderBordroDetailFooterSummary(summary) {
  if (summary) {
    let footerHtml = '';
    
    // Brut Toplam
    footerHtml += `
      <div class="d-flex flex-column bordro-footer-kpi rounded px-3 py-2 text-center"
           style="min-width: 120px; cursor: pointer;"
           data-bs-toggle="popover"
           data-bs-trigger="hover"
           data-bs-html="true"
           data-bs-placement="top"
           data-bs-custom-class="bordro-dark-popover"
           data-bs-content="${(summary.brut_toplam_detay || '').replace(/"/g, '&quot;')}">
        <div class="kpi-label small text-muted mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Brüt Toplamı <i class="bx bx-info-circle"></i></div>
        <div class="kpi-value fw-bold text-dark" style="font-size: 0.95rem;">${summary.brut_toplam}</div>
      </div>
    `;
    
    // Kesinti Toplam
    footerHtml += `
      <div class="d-flex flex-column bordro-footer-kpi rounded px-3 py-2 text-center" style="min-width: 120px;">
        <div class="kpi-label small text-muted mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Kesintiler Toplamı</div>
        <div class="kpi-value fw-bold text-danger" style="font-size: 0.95rem; color:#ef4444;">${summary.kesinti_toplam}</div>
      </div>
    `;
    
    // Net Maas
    footerHtml += `
      <div class="d-flex flex-column bordro-footer-kpi kpi-net rounded px-3 py-2 text-center" style="min-width: 130px;">
        <div class="kpi-label small text-success mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 800; letter-spacing: 0.5px;">Ödenecek Net Maaş</div>
        <div class="kpi-value fw-bold text-success" style="font-size: 1.05rem; color:#10b981;">${summary.net_maas}</div>
      </div>
    `;
    
    // Banka
    if (summary.banka) {
      footerHtml += `
        <div class="d-flex flex-column bordro-footer-kpi rounded px-3 py-2 text-center" 
             style="min-width: 120px; cursor: pointer;"
             data-bs-toggle="popover" 
             data-bs-trigger="hover" 
             data-bs-html="true" 
             data-bs-placement="top" 
             data-bs-custom-class="bordro-dark-popover"
             data-bs-content="${(summary.banka_detay || '').replace(/"/g, '&quot;')}">
          <div class="kpi-label small text-muted mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Banka Ödemesi</div>
          <div class="kpi-value fw-bold text-primary" style="font-size: 0.95rem; color:#3b82f6;">${summary.banka}</div>
        </div>
      `;
    }
    
    // Elden
    if (summary.elden) {
      footerHtml += `
        <div class="d-flex flex-column bordro-footer-kpi rounded px-3 py-2 text-center" style="min-width: 120px;">
          <div class="kpi-label small text-muted mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Elden Ödeme</div>
          <div class="kpi-value fw-bold text-warning" style="font-size: 0.95rem; color:#f59e0b;">${summary.elden}</div>
        </div>
      `;
    }
    
    // Sodexo
    if (summary.sodexo) {
      footerHtml += `
        <div class="d-flex flex-column bordro-footer-kpi rounded px-3 py-2 text-center" style="min-width: 120px;">
          <div class="kpi-label small text-muted mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Sodexo Ödemesi</div>
          <div class="kpi-value fw-bold text-success" style="font-size: 0.95rem; color:#10b981;">${summary.sodexo}</div>
        </div>
      `;
    }
    
    // Diger
    if (summary.diger) {
      footerHtml += `
        <div class="d-flex flex-column bordro-footer-kpi rounded px-3 py-2 text-center" style="min-width: 120px;">
          <div class="kpi-label small text-muted mb-1" style="font-size: 0.68rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Diğer Ödemeler</div>
          <div class="kpi-value fw-bold text-secondary" style="font-size: 0.95rem; color:#6b7280;">${summary.diger}</div>
        </div>
      `;
    }
    
    $("#bordroDetailFooterSummary").html(footerHtml);
  } else {
    $("#bordroDetailFooterSummary").html('');
  }
}

function bordroOzetGuncelle() {
  if (!$("#bordroTable").length || !$.fn.DataTable.isDataTable("#bordroTable")) return;
  const satirlar = $("#bordroTable").DataTable().rows({ search: "applied" }).nodes().toArray();
  const toplam = { alacak: 0, net: 0, icra: 0, banka: 0, sodexo: 0, elden: 0 };

  satirlar.forEach(function (tr) {
    Object.keys(toplam).forEach(function (kod) {
      toplam[kod] += parseFloat(tr.getAttribute("data-" + kod)) || 0;
    });
  });
  toplam.kesinti = toplam.alacak - toplam.net;

  const para = function (deger) {
    return (Math.round(deger * 100) / 100 || 0).toLocaleString("tr-TR", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  };
  const oran = function (pay, payda) {
    if (payda <= 0) return "%0";
    return "%" + ((pay / payda) * 100).toLocaleString("tr-TR", {
      minimumFractionDigits: 1,
      maximumFractionDigits: 1,
    });
  };

  const alan = $("#bordroOzetAlani");
  Object.keys(toplam).forEach(function (kod) {
    alan.find('[data-kpi="' + kod + '"]').text(para(toplam[kod]));
  });
  alan.find('[data-kpi-alt="kesinti"]').text("Hakedişin " + oran(toplam.kesinti, toplam.alacak));
  alan.find('[data-kpi-alt="icra"]').text("Kesintinin " + oran(toplam.icra, toplam.kesinti));
  alan.find('[data-kpi-alt="banka"]').text("Netin " + oran(toplam.banka, toplam.net));
  alan.find('[data-kpi-alt="elden"]').text("Netin " + oran(toplam.elden, toplam.net));
  $("#bordroOzetPersonelSayisi").text(satirlar.length);
}

// Satırlar çizildikten hemen sonra çağrılır; sayfanın sonundaki kütüphaneleri beklemez.
function initBordroTable() {
  if (!$("#bordroTable").length || $.fn.DataTable.isDataTable("#bordroTable")) return;
  const start = performance.now();
  const options = getDatatableOptions();
  const originalInitComplete = options.initComplete;
  Object.assign(options, {
    responsive: false,
    deferRender: true,
    autoWidth: false,
    deferAdvancedFilters: true,
    columnDefs: [{ orderable: false, targets: [0, 1, -1] }],
    order: [[4, "asc"]],
    pageLength: 25,
    buttons: [],
    initComplete: function (settings, json) {
      if (typeof originalInitComplete === "function") {
        originalInitComplete.call(this, settings, json);
      }
      window.bordroClientTiming = {
        datatable_ms: performance.now() - start,
        before_dom_ready: document.readyState === "loading",
      };
      // Genel yerleşim preloader'ı window.load sonrasında ayrıca 350 ms bekler.
      // DataTables çekirdeği hazır olduğunda bu katmana artık ihtiyaç yoktur.
      $("#status, #preloader").stop(true, true).hide();
      const api = this.api();
      const initFilters = function () {
        const filterStart = performance.now();
        try {
          if (typeof initAdvancedFilters === "function") initAdvancedFilters(api, settings);
          api.columns.adjust();
          bordroGorselleriYenile($("#bordroTable tbody"));
          bordroOzetGuncelle();
          window.bordroClientTiming.filters_ms = performance.now() - filterStart;
          $("#bordroTable").trigger("bordro:filters-ready");
        } catch (error) {
          window.bordroClientTiming.filters_error = String(error);
          console.error("Bordro tablo hazırlığı tamamlanamadı:", error);
        } finally {
          // Filtreler ve son yerleşim tarayıcı tarafından çizildikten sonra tabloyu göster.
          requestAnimationFrame(function () {
            $("#bordroTable").addClass("dt-ready");
            if (window.Pace && typeof window.Pace.stop === "function") {
              window.Pace.stop();
            }
            $("#bordro-loader")
              .attr("aria-busy", "false")
              .stop(true, true)
              .fadeOut(120);
            $("#bordroTable").closest(".bordro-table-responsive").addClass("table-ready");
            window.bordroClientTiming.table_ready_ms = performance.now();
            $("#bordroTable").trigger("bordro:table-ready");
          });
        }
      };
      // İki çizim arası bırak: ilk sayfa, filtre işinden önce ekrana gelsin.
      requestAnimationFrame(function () {
        requestAnimationFrame(function () {
          if (typeof window.requestIdleCallback === "function") {
            window.requestIdleCallback(initFilters, { timeout: 500 });
          } else {
            window.setTimeout(initFilters, 0);
          }
        });
      });
    },
  });
  $("#bordroTable").DataTable(applyLengthStateSave(options));
  $("#bordroTable").on("draw.dt", function () {
    bordroGorselleriYenile($("#bordroTable tbody"));
    bordroOzetGuncelle();
  });
}

// Açıklamaların içeriği DOM'a ilk kez üzerine gelindiğinde girer.
$(document).on("mouseenter focusin", "#bordroTable .hover-popover-trigger", function () {
  const template = this.querySelector("template.bordro-row-popover");
  if (template) {
    this.appendChild(template.content.cloneNode(true));
    template.remove();
  }
});

$(document).ready(function () {
  // Özet Alanı Toggle Başlangıç Senkronizasyonu
  var isOzetCollapsed = localStorage.getItem('bordro_ozet_collapsed') === 'true';
  if (isOzetCollapsed) {
    $('#bordroOzetAlani').hide();
    $('#iconToggleBordroOzet').removeClass('bx-chevron-up').addClass('bx-chevron-down');
    $('#btnToggleBordroOzet').attr('title', 'Özet Kartları Göster');
  } else {
    $('#bordroOzetAlani').show();
    $('#iconToggleBordroOzet').removeClass('bx-chevron-down').addClass('bx-chevron-up');
    $('#btnToggleBordroOzet').attr('title', 'Özet Kartları Gizle');
  }
  $('#bordroOzetPreloadStyle').remove();

  // Özet Alanı Toggle Buton Tıklama Olayı
  $('#btnToggleBordroOzet').on('click', function () {
    var $ozet = $('#bordroOzetAlani');
    var $icon = $('#iconToggleBordroOzet');
    var $btn = $(this);
    var willHide = $ozet.is(':visible');

    if (willHide) {
      $ozet.stop(true, true).slideUp(200);
      $icon.removeClass('bx-chevron-up').addClass('bx-chevron-down');
      $btn.attr('title', 'Özet Kartları Göster');
      localStorage.setItem('bordro_ozet_collapsed', 'true');
    } else {
      $ozet.stop(true, true).slideDown(200);
      $icon.removeClass('bx-chevron-down').addClass('bx-chevron-up');
      $btn.attr('title', 'Özet Kartları Gizle');
      localStorage.setItem('bordro_ozet_collapsed', 'false');
    }
  });

  // Flatpickr Başlat
  if (typeof flatpickr !== "undefined" || $.fn.flatpickr) {
    $(".bordro-page .flatpickr").filter(function () {
      return !this._flatpickr && !$(this).closest(".modal").length;
    }).flatpickr({
      dateFormat: "d.m.Y",
      locale: "tr",
      allowInput: true
    });
  }

  // Erken başlatılamayan (ör. farklı yerleşimde kullanılan) sayfalar için yedek yol.
  initBordroTable();
  bordroGorselleriYenile($("#bordroTable tbody"));

  // Yıl değiştiğinde sayfayı yenile
  $("#yilSelect").on("change", function () {
    const yil = $(this).val();
    if (yil) {
      window.location.href = "index.php?p=bordro/list&yil=" + yil;
    }
  });

  // Dönem değiştiğinde sayfayı yenile
  $("#donemSelect").on("change", function () {
    const donemId = $(this).val();
    const yil = $("#yilSelect").val();
    if (donemId) {
      window.location.href =
        "index.php?p=bordro/list&yil=" + yil + "&donem=" + donemId;
    }
  });

  // Dönem Sil butonu
  $("#donemSil").on("click", function () {
    const donemId = $("#donemSelect").val();
    const donemAdi = $("#donemSelect option:selected").text();

    if (!donemId) {
      Swal.fire({
        icon: "warning",
        title: "Uyarı",
        text: "Silinecek bir dönem seçili değil.",
      });
      return;
    }

    Swal.fire({
      title: "Dönemi Silmek İstediğinize Emin misiniz?",
      html: `<strong>${donemAdi}</strong> dönemi ve bu döneme ait tüm bordro kayıtları silinecek!<br><br><span class="text-danger"><i class="bx bx-error-circle"></i> Bu işlem geri alınamaz.</span>`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: "views/bordro/api.php",
          type: "POST",
          data: {
            action: "donem-sil",
            donem_id: donemId,
          },
          dataType: "json",
          beforeSend: function () {
            Swal.fire({
              title: "Siliniyor...",
              text: "Dönem silme işlemi gerçekleştiriliyor.",
              allowOutsideClick: false,
              didOpen: () => {
                Swal.showLoading();
              },
            });
          },
          success: function (response) {
            if (response.status === "success") {
              showToast(response.message, "success");
              setTimeout(() => {
                // Yılı koruyarak sayfayı yenile
                const yil = $("#yilSelect").val();
                window.location.href = "index.php?p=bordro/list&yil=" + yil;
              }, 1000);
            } else {
              showToast(response.message, "error");
            }
          },
          error: function () {
            showToast("Bir hata oluştu.", "error");
          },
        });
      }
    });
  });

  // Yeni Dönem Formu - Form submit'i engelle
  $("#formYeniDonem").on("submit", function (e) {
    e.preventDefault();
    e.stopPropagation();
    console.log("Form submit triggered");

    const formData = new FormData(this);
    formData.append("action", "donem-ekle");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      beforeSend: function () {
        console.log("AJAX request starting...");
        $('#formYeniDonem button[type="submit"]')
          .prop("disabled", true)
          .html('<i class="bx bx-loader bx-spin me-1"></i>Oluşturuluyor...');
      },
      success: function (response) {
        console.log("Response:", response);
        if (response.status === "success") {
          showToast(response.message, "success");
          setTimeout(() => {
            window.location.href =
              "index.php?p=bordro/list&donem=" + response.donem_id;
          }, 1000);
        } else {
          showToast(response.message, "error");
        }
      },
      error: function (xhr, status, error) {
        console.log("AJAX Error:", status, error);
        showToast("Bir hata oluştu: " + error, "error");
      },
      complete: function () {
        $('#formYeniDonem button[type="submit"]')
          .prop("disabled", false)
          .html('<i class="bx bx-check me-1"></i>Dönem Oluştur');
      },
    });

    return false;
  });

  // Dönem Ay/Yıl Değiştiğinde Bilgileri Güncelle
  function updateDonemBilgileri() {
    const ayVal = $("#donem_ay").val();
    const yilVal = $("#donem_yil").val();

    if (ayVal && yilVal) {
      const ayAd = $("#donem_ay option:selected").text();
      const donemAdi = turkishToUpper(ayAd) + " " + yilVal;
      $("#donem_adi_hidden").val(donemAdi);

      // Başlangıç ve Bitiş tarihlerini hesapla
      const month = parseInt(ayVal) - 1;
      const year = parseInt(yilVal);

      const firstDayDate = new Date(year, month, 1);
      const lastDayDate = new Date(year, month + 1, 0);

      const fDay = String(firstDayDate.getDate()).padStart(2, "0");
      const fMonth = String(firstDayDate.getMonth() + 1).padStart(2, "0");
      const fYear = firstDayDate.getFullYear();
      const firstDay = `${fDay}.${fMonth}.${fYear}`;

      const lDay = String(lastDayDate.getDate()).padStart(2, "0");
      const lMonth = String(lastDayDate.getMonth() + 1).padStart(2, "0");
      const lYear = lastDayDate.getFullYear();
      const lastDay = `${lDay}.${lMonth}.${lYear}`;

      $("#baslangic_tarihi").val(firstDay);
      $("#bitis_tarihi").val(lastDay);
    }
  }

  $(document).on("change", "#donem_ay, #donem_yil", function () {
    updateDonemBilgileri();
  });

  // Modal açıldığında ilk hesaplamayı yap
  $("#yeniDonemModal").on("shown.bs.modal", function () {
    updateDonemBilgileri();
  });

  // Düzenleme Modalı İçin Bilgi Güncelleme
  function updateEditDonemBilgileri() {
    const ayVal = $("#edit_donem_ay").val();
    const yilVal = $("#edit_donem_yil").val();
    if (ayVal && yilVal) {
      const ayAd = $("#edit_donem_ay option:selected").text();
      const donemAdi = turkishToUpper(ayAd) + " " + yilVal;
      $("#edit_donem_adi_hidden").val(donemAdi);
    }
  }

  $(document).on("change", "#edit_donem_ay, #edit_donem_yil", function () {
    updateEditDonemBilgileri();
  });

  // Dönem Adı Düzenle Butonu
  $(document).on("click", "#btnEditDonemAdi, #btnHeaderEditDonem", function () {
    const currentName = $("#displayDonemAdi").text().trim();
    const parts = currentName.split(" ");

    if (parts.length >= 2) {
      const year = parts.pop();
      const monthName = turkishToUpper(parts.join(" "));
      const monthIndex = monthMap[monthName] || "";

      $("#edit_donem_ay").val(monthIndex).trigger("change.select2");
      $("#edit_donem_yil").val(year).trigger("change.select2");
      $("#edit_donem_adi_hidden").val(currentName);
    }
    showModal("modalDonemGuncelle");
  });

  // Dönem Güncelle Formu
  $("#formDonemGuncelle").on("submit", function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append("action", "donem-guncelle");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      beforeSend: function () {
        $('#formDonemGuncelle button[type="submit"]')
          .prop("disabled", true)
          .html('<i class="bx bx-loader bx-spin me-1"></i>Güncelleniyor...');
      },
      success: function (response) {
        if (response.status === "success") {
          hideModal("modalDonemGuncelle");
          $("#displayDonemAdi").text(response.donem_adi);
          // Dönem selectbox'ındaki metni de güncelle
          const donemId = formData.get("donem_id");
          $(`#donemSelect option[value="${donemId}"]`).text(response.donem_adi);
          $("#donemSelect").trigger("change.select2");

          Swal.fire({
            icon: "success",
            title: "Başarılı!",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          });
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function () {
        showToast("Bir hata oluştu.", "error");
      },
      complete: function () {
        $('#formDonemGuncelle button[type="submit"]')
          .prop("disabled", false)
          .html('<i class="bx bx-save me-1"></i>Güncelle');
      },
    });
  });

  $(document).on("change", "#baslangic_tarihi", function () {
    let baslangic = $(this).val();
    let bitis = ayinSonGununuGetir(baslangic);

    if (bitis) {
      $("#bitis_tarihi").val(bitis);
    }
  });

  // Personelleri Güncelle
  $("#btnRefreshPersonel").on("click", function () {
    const donemId = $("#donemSelect").val();
    if (!donemId) return;

    Swal.fire({
      title: "Personeller Güncelleniyor",
      text: "Dönem tarihlerine uygun personeller ekleniyor...",
      allowOutsideClick: false,
      didOpen: () => {
        Swal.showLoading();
      },
    });

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: "personel-guncelle",
        donem_id: donemId,
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          showToast(response.message, "success");
          setTimeout(() => {
            bordroTabloYenile();
          }, 1000);
        } else {
          showToast(response.message, "error");
        }
      },
      error: function () {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: "Bir hata oluştu.",
        });
      },
    });
  });

  // Checkbox işlemleri
  $("#selectAll").on("change", function () {
    const isChecked = $(this).prop("checked");
    const table = $("#bordroTable").DataTable();
    // Tüm sayfalardaki checkboxları seç/kaldır
    const $checkboxes = table.$(".personel-check");
    $checkboxes.prop("checked", isChecked);
    
    // Satır renklerini güncelle
    $checkboxes.each(function() {
        if (isChecked) {
            $(this).closest("tr").addClass("selected-row");
        } else {
            $(this).closest("tr").removeClass("selected-row");
        }
    });

    updateButtonStates();
  });

  $(document).on("change", ".personel-check", function () {
    // Satır rengini güncelle
    if ($(this).is(":checked")) {
        $(this).closest("tr").addClass("selected-row");
    } else {
        $(this).closest("tr").removeClass("selected-row");
    }

    updateButtonStates();
    const table = $("#bordroTable").DataTable();
    const allCheckboxes = table.$(".personel-check");
    const checkedCheckboxes = table.$(".personel-check:checked");
    const allChecked =
      allCheckboxes.length > 0 &&
      checkedCheckboxes.length === allCheckboxes.length;
    $("#selectAll").prop("checked", allChecked);
  });

  // Maaş Hesapla
  $("#btnHesapla").on("click", function () {
    let selectedIds = getSelectedIds();

    // Eğer hiç personel seçilmemişse tümünü seç (tüm sayfalardan)
    if (selectedIds.length === 0) {
      const table = $("#bordroTable").DataTable();
      table.$(".personel-check").each(function () {
        selectedIds.push($(this).val());
      });
    }

    if (selectedIds.length === 0) {
      Swal.fire({
        icon: "warning",
        title: "Uyarı",
        text: "Hesaplanacak personel bulunamadı.",
      });
      return;
    }

    Swal.fire({
      title: "Maaş Hesaplanıyor",
      text: selectedIds.length + " personelin maaşı hesaplanıyor...",
      allowOutsideClick: false,
      didOpen: () => {
        Swal.showLoading();
      },
    });

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: "maas-hesapla",
        donem_id: $("#donemSelect").val(),
        personel_ids: selectedIds,
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          // Onay bekleyen kesinti veya icra uyarısı varsa göster
          if (response.warning) {
            var detailsHtml = response.warning_details
              ? '<div class="mt-3 mb-2 text-start px-2"><strong>Uyarı Detayları:</strong></div>' +
                '<div class="border rounded p-3 bg-light text-start shadow-sm mx-2">' +
                response.warning_details +
                "</div>"
              : "";

            Swal.fire({
              icon: "warning",
              title: "Maaş Hesaplandı - Uyarılar",
              html:
                '<p class="mb-3">' +
                response.message +
                "</p>" +
                '<div class="alert alert-warning text-start mb-2 mx-1">' +
                '<p class="mb-0 small">' +
                response.warning +
                "</p>" +
                "</div>" +
                detailsHtml +
                '<p class="text-muted small mt-3">Detaylar için ilgili personelin yönetim sayfasını ziyaret edebilirsiniz.</p>',
              confirmButtonText: "Sistemi Yenile",
              width: "650px",
              customClass: {
                htmlContainer: "px-0",
              },
              didOpen: () => {
                if (typeof feather !== "undefined") {
                  feather.replace();
                }
              },
            }).then(() => {
              bordroTabloYenile();
            });
          } else {
            Swal.fire({
              icon: "success",
              title: "Başarılı!",
              text: response.message,
              confirmButtonText: "Tamam",
            }).then(() => {
              bordroTabloYenile();
            });
          }
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function () {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: "Bir hata oluştu.",
        });
      },
    });
  });

  // Personeli Dönemden Çıkar
  $(document).on("click", ".btn-remove", function () {
    const id = $(this).data("id");
    const row = $(this).closest("tr");
    const personelAdi =
      $(this).data("ad") || row.find("td:eq(4)").find("a").text().trim();

    Swal.fire({
      title: "Emin misiniz?",
      text: personelAdi + " dönemden çıkarılacak!",
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Çıkar",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: "views/bordro/api.php",
          type: "POST",
          data: {
            action: "personel-cikar",
            id: id,
          },
          dataType: "json",
          success: function (response) {
            if (response.status === "success") {
              row.fadeOut(300, function () {
                $(this).remove();
              });
              showToast(response.message, "success");
            } else {
              showToast(response.message, "error");
            }
          },
        });
      }
    });
  });

  // Helper for loading placeholder in bordro detail modal
  function showBordroDetailLoading(titleText) {
    if (titleText) {
      $("#bordroDetailModal .modal-title").html('<i class="bx bx-show me-2"></i>' + titleText);
    }
    $("#bordroDetailContent").html(`
      <div class="text-center py-5">
        <div class="spinner-border text-primary mb-3" role="status" style="width: 3.5rem; height: 3.5rem;">
          <span class="visually-hidden">Yükleniyor...</span>
        </div>
        <h5 class="fw-bold text-dark">Bordro Detayları Yükleniyor</h5>
        <p class="text-muted small mb-0">Lütfen bekleyin, hesaplama ve döküm verileri hazırlanıyor...</p>
      </div>
    `);
    renderBordroDetailFooterSummary(null);
    showModal("bordroDetailModal");
  }

  // Detay Görüntüle
  $(document).on("click", ".btn-detail", function () {
    const id = $(this).data("id");
    console.log("Bordro Detay tıklandı, ID:", id);

    showBordroDetailLoading("Bordro Detayı");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: "get-detail",
        id: id,
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          $("#bordroDetailContent").html(response.html);
          renderBordroDetailFooterSummary(response.summary);

          // Initialize popovers in the footer summary
          var popoverTriggerList = [].slice.call(document.querySelectorAll('#bordroDetailFooterSummary [data-bs-toggle="popover"]'));
          popoverTriggerList.map(function (popoverTriggerEl) {
              return new bootstrap.Popover(popoverTriggerEl, {
                  container: '#bordroDetailModal',
                  customClass: 'bordro-dark-popover',
                  sanitize: false
              });
          });

          showModal("bordroDetailModal");
        } else {
          $("#bordroDetailContent").html('<div class="alert alert-danger my-4 mx-3 text-center"><i class="bx bx-error-circle me-1"></i> ' + (response.message || "Detaylar getirilemedi.") + '</div>');
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function (xhr, status, error) {
        console.error("Detay getirme hatası:", error);
        $("#bordroDetailContent").html('<div class="alert alert-danger my-4 mx-3 text-center"><i class="bx bx-error-circle me-1"></i> Detaylar yüklenirken bir bağlantı hatası oluştu.</div>');
      },
    });
  });

  const oldDetailLayoutStorageKey = "bordro_old_detail_layout";
  const oldDetailPanelStateStorageKey = "bordro_old_detail_panel_states";
  const oldDetailNetFullwidthStorageKey = "bordro_old_detail_net_fullwidth";

  function applyOldDetailLayout(layout) {
    const normalizedLayout = layout === "side" ? "side" : "stacked";
    const $view = $("#bordroDetailContent .bordro-compact-view");
    if (!$view.length) return;

    $view.toggleClass("layout-side", normalizedLayout === "side");
    const $button = $view.find(".btn-toggle-old-detail-layout");
    $button.attr("aria-pressed", normalizedLayout === "side" ? "true" : "false");
    $button.find(".layout-switch-label").text(normalizedLayout === "side" ? "Yan Yana" : "Alt Alta");
    $button.find("i").attr("class", normalizedLayout === "side" ? "bx bx-columns me-1" : "bx bx-list-ul me-1");
  }

  function getSavedOldDetailLayout() {
    try {
      return localStorage.getItem(oldDetailLayoutStorageKey) === "side" ? "side" : "stacked";
    } catch (e) {
      return "stacked";
    }
  }

  function applyOldDetailNetFullwidth(isFull) {
    const $view = $("#bordroDetailContent .bordro-compact-view");
    if (!$view.length) return;
    $view.toggleClass("net-fullwidth", isFull === true);
    const $btn = $view.find("#btnToggleNetExpand");
    if ($btn.length) {
      $btn.attr("title", isFull ? "Yan yana 4 kolona dön" : "Altta tam satır yap");
      $btn.attr("aria-label", isFull ? "Yan yana 4 kolona dön" : "Altta tam satır yap");
    }
  }

  function getSavedOldDetailNetFullwidth() {
    try {
      return localStorage.getItem(oldDetailNetFullwidthStorageKey) === "true";
    } catch (e) {
      return false;
    }
  }

  function getSavedOldDetailPanelStates() {
    const defaults = { contract: false, official: false };
    try {
      const saved = JSON.parse(localStorage.getItem(oldDetailPanelStateStorageKey) || "{}");
      return {
        contract: saved.contract === true,
        official: saved.official === true,
      };
    } catch (e) {
      return defaults;
    }
  }

  function saveOldDetailPanelState(panelKey, isOpen) {
    const states = getSavedOldDetailPanelStates();
    states[panelKey] = isOpen;
    try {
      localStorage.setItem(oldDetailPanelStateStorageKey, JSON.stringify(states));
    } catch (e) {}
  }

  function applyOldDetailPanelStates() {
    const states = getSavedOldDetailPanelStates();
    $("#bordroDetailContent .bordro-main-calculation-collapse").each(function () {
      const panelKey = $(this).data("panel-key");
      const collapse = bootstrap.Collapse.getOrCreateInstance(this, { toggle: false });
      if (states[panelKey] === true) {
        collapse.show();
      } else {
        collapse.hide();
      }
    });
  }

  function toggleOldDetailPanel(trigger) {
    const targetSelector = $(trigger).attr("data-collapse-target");
    const target = targetSelector ? document.querySelector(targetSelector) : null;
    if (!target || target.classList.contains("collapsing")) return;

    const collapse = bootstrap.Collapse.getOrCreateInstance(target, { toggle: false });
    if (target.classList.contains("show")) {
      collapse.hide();
    } else {
      collapse.show();
    }
  }

  $(document).on("click", ".calculation-toggle", function (event) {
    event.preventDefault();
    toggleOldDetailPanel(this);
  });

  window.addEventListener("click", function (event) {
    const button = event.target.closest ? event.target.closest(".btn-sozlesme-parca-detay") : null;
    if (!button) return;
    event.preventDefault();
    event.stopPropagation();
    const template = document.getElementById(button.dataset.template || "");
    if (!template) return;
    const title = document.createElement("div");
    title.textContent = "Sözleşme Hakedişi Detayı";
    const subtitle = document.createElement("div");
    subtitle.className = "font-size-13 text-muted fw-normal mt-1";
    subtitle.textContent = button.dataset.personel || "";
    title.appendChild(subtitle);
    Swal.fire({
      title: title,
      html: template.innerHTML,
      customClass: { popup: "swal-sozlesme-detay" },
      showCloseButton: true,
      confirmButtonText: "Kapat",
    });
  }, true);

  $(document).on("keydown", ".calculation-toggle", function (event) {
    if (event.key !== "Enter" && event.key !== " ") return;
    event.preventDefault();
    toggleOldDetailPanel(this);
  });

  $(document).on("shown.bs.collapse hidden.bs.collapse", ".bordro-main-calculation-collapse", function (event) {
    if (event.target !== this) return;
    const isOpen = event.type === "shown";
    saveOldDetailPanelState($(this).data("panel-key"), isOpen);
    const targetSelector = "#" + this.id;
    $("#bordroDetailContent .calculation-toggle").filter(function () {
      return $(this).attr("data-collapse-target") === targetSelector;
    }).attr("aria-expanded", isOpen ? "true" : "false");
  });

  $(document).on("click", ".btn-toggle-old-detail-layout", function () {
    const nextLayout = $("#bordroDetailContent .bordro-compact-view").hasClass("layout-side") ? "stacked" : "side";
    try {
      localStorage.setItem(oldDetailLayoutStorageKey, nextLayout);
    } catch (e) {}
    applyOldDetailLayout(nextLayout);
  });

  $(document).on("click", "#btnToggleNetExpand", function (event) {
    event.preventDefault();
    const $view = $("#bordroDetailContent .bordro-compact-view");
    const nextFull = !$view.hasClass("net-fullwidth");
    try {
      localStorage.setItem(oldDetailNetFullwidthStorageKey, nextFull ? "true" : "false");
    } catch (e) {}
    applyOldDetailNetFullwidth(nextFull);
  });

  // Eski Detay Görüntüle (seçilebilir alt alta / yan yana görünüm)
  $(document).on("click", ".btn-detail-old", function () {
    const id = $(this).data("id");
    console.log("Bordro Eski Detay tıklandı, ID:", id);

    showBordroDetailLoading("Bordro Detayı");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: "get-detail-old",
        id: id,
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          $("#bordroDetailContent").html(response.html);
          applyOldDetailLayout(getSavedOldDetailLayout());
          applyOldDetailNetFullwidth(getSavedOldDetailNetFullwidth());
          applyOldDetailPanelStates();
          renderBordroDetailFooterSummary(null);
          showModal("bordroDetailModal");
        } else {
          $("#bordroDetailContent").html('<div class="alert alert-danger my-4 mx-3 text-center"><i class="bx bx-error-circle me-1"></i> ' + (response.message || "Detaylar getirilemedi.") + '</div>');
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function (xhr, status, error) {
        console.error("Eski detay getirme hatası:", error);
        $("#bordroDetailContent").html('<div class="alert alert-danger my-4 mx-3 text-center"><i class="bx bx-error-circle me-1"></i> Detaylar yüklenirken bir bağlantı hatası oluştu.</div>');
      },
    });
  });

  // İcra Detay Görüntüle
  $(document).on("click", ".btn-icra-detail", function () {
    const id = $(this).data("id");
    $("#icra_detay_personel_ad").text("Yükleniyor...");
    $("#icra_detay_content").html(`
      <div class="text-center py-4">
        <div class="spinner-border text-danger mb-2" role="status" style="width: 2.5rem; height: 2.5rem;">
          <span class="visually-hidden">Yükleniyor...</span>
        </div>
        <div class="text-muted fw-semibold">İcra detayları yükleniyor...</div>
      </div>
    `);
    showModal("modalIcraDetay");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: "get-icra-detail",
        id: id,
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          $("#icra_detay_personel_ad").text(response.personel_ad);
          $("#icra_detay_content").html(response.html);
          showModal("modalIcraDetay");
        } else {
          $("#icra_detay_content").html('<div class="alert alert-danger my-2 text-center">' + (response.message || "İcra detayı bulunamadı.") + '</div>');
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function (xhr, status, error) {
        console.error("İcra detay getirme hatası:", error);
        $("#icra_detay_content").html('<div class="alert alert-danger my-2 text-center">İcra detayları yüklenirken bir hata oluştu.</div>');
        Swal.fire({
          icon: "error",
          title: "Sistem Hatası",
          text: "Detaylar yüklenirken bir hata oluştu.",
        });
      },
    });
  });

  // Dönem Durum Toggle (Açık/Kapalı)
  $(document).on("click", "#btnDonemDurumToggle", function (e) {
    e.preventDefault();
    const status = $(this).data("status");
    const isClose = status === "acik";
    const action = isClose ? "donem-kapat" : "donem-ac";
    const title = isClose
      ? "Dönemi Kapatmak İstediğinize Emin misiniz?"
      : "Dönemi Açmak İstediğinize Emin misiniz?";
    const text = isClose
      ? "Dönem kapatıldığında hesaplama ve personel değişikliği yapılamaz!"
      : "Dönem açıldığında hesaplama ve personel değişikliği yapılabilir.";
    const icon = isClose ? "warning" : "question";
    const confirmColor = isClose ? "#d33" : "#28a745";
    const confirmText = isClose ? "Evet, Kapat" : "Evet, Aç";

    Swal.fire({
      title: title,
      text: text,
      icon: icon,
      showCancelButton: true,
      confirmButtonColor: confirmColor,
      cancelButtonColor: "#6c757d",
      confirmButtonText: confirmText,
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        donemDurumGuncelle(action, isClose, false);
      }
    });
  });

  // Dönem Durum Switch'i (Açık/Kapalı - Geriye dönük uyumluluk)
  $("#switchDonemDurum").on("change", function () {
    const isChecked = $(this).prop("checked");
    const action = isChecked ? "donem-kapat" : "donem-ac";
    const title = isChecked
      ? "Dönemi Kapatmak İstediğinize Emin misiniz?"
      : "Dönemi Açmak İstediğinize Emin misiniz?";
    const text = isChecked
      ? "Dönem kapatıldığında hesaplama ve personel değişikliği yapılamaz!"
      : "Dönem açıldığında hesaplama ve personel değişikliği yapılabilir.";
    const icon = isChecked ? "warning" : "question";
    const confirmColor = isChecked ? "#d33" : "#28a745";
    const confirmText = isChecked ? "Evet, Kapat" : "Evet, Aç";

    Swal.fire({
      title: title,
      text: text,
      icon: icon,
      showCancelButton: true,
      confirmButtonColor: confirmColor,
      cancelButtonColor: "#6c757d",
      confirmButtonText: confirmText,
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        donemDurumGuncelle(action, isChecked, false);
      } else {
        $(this).prop("checked", !isChecked);
      }
    });
  });

  // Dönem durumu güncelleme fonksiyonu
  function donemDurumGuncelle(action, isChecked, forceClose) {
    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: action,
        donem_id: $("#donemSelect").val(),
        force_close: forceClose ? "1" : "0",
        csrf_token: window.bordroYayinConfig?.csrf_token || "",
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı!",
            text: response.message,
            confirmButtonText: "Tamam",
          }).then(() => {
            bordroTabloYenile();
          });
        } else if (response.status === "warning") {
          // Bekleyen avans/izin uyarısı
          const mutabakatUyarisi = response.warnings.some(function (w) {
            return /mutabakat|^— /i.test(String(w));
          });
          const talepUyarisi = response.warnings.some(function (w) {
            return /onaylanmamış (avans|izin)/i.test(String(w));
          });
          const incelemeHedefi =
            mutabakatUyarisi && !talepUyarisi
              ? "index.php?p=puantaj/mutabakat"
              : "index.php?p=talepler/list";
          const incelemeEtiketi =
            mutabakatUyarisi && !talepUyarisi
              ? "Mutabakatı İncele"
              : "Talepleri İncele";
          let warningHtml =
            '<div class="text-start"><p class="mb-2">' +
            response.message +
            "</p><ul class='mb-0 ps-3'>";
          response.warnings.forEach(function (w) {
            warningHtml +=
              '<li class="text-warning"><i class="bx bx-error me-1"></i>' +
              escapeBordroHtml(w) +
              "</li>";
          });
          warningHtml += "</ul></div>";

          Swal.fire({
            icon: "warning",
            title: "Dikkat Edilmesi Gerekenler Var!",
            html: warningHtml,
            showCancelButton: true,
            showDenyButton: true,
            confirmButtonColor: "#d33",
            denyButtonColor: "#6c757d",
            cancelButtonColor: "#28a745",
            confirmButtonText: '<i class="bx bx-lock me-1"></i>Yine de Kapat',
            denyButtonText: '<i class="bx bx-x me-1"></i>İptal',
            cancelButtonText:
              '<i class="bx bx-check-circle me-1"></i>' + incelemeEtiketi,
          }).then((result) => {
            if (result.isConfirmed) {
              // Zorla kapat
              donemDurumGuncelle(action, isChecked, true);
            } else if (result.dismiss === Swal.DismissReason.cancel) {
              window.location.href = incelemeHedefi;
            } else {
              $("#switchDonemDurum").prop("checked", false);
            }
          });
        } else if (response.status === "validation_error") {
          const errors = Array.isArray(response.errors) ? response.errors : [];
          let errorHtml = `
            <div class="text-start">
              <div class="alert alert-danger border-0 py-2 px-3 mb-3" style="font-size:13px;">
                <i class="bx bx-shield-x me-1"></i>
                ${escapeBordroHtml(response.message || "Bordro mutabakat hataları giderilmelidir.")}
              </div>
              <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="fw-semibold text-dark">Kontrol Sonuçları</span>
                <span class="badge bg-danger-subtle text-danger rounded-pill">${Number(response.error_count || errors.length)} hata</span>
              </div>
              <div class="bordro-validation-error-list" style="max-height:340px; overflow-y:auto; padding-right:4px;">
          `;
          errors.forEach(function (item, index) {
            errorHtml += `
              <div class="border rounded-3 p-3 mb-2 bg-white text-start">
                <div class="d-flex align-items-start gap-2">
                  <span class="badge bg-danger-subtle text-danger rounded-circle flex-shrink-0">${index + 1}</span>
                  <div class="min-w-0">
                    <div class="fw-bold text-dark mb-1">${escapeBordroHtml(item.personel || "Bordro kaydı")}</div>
                    <div class="text-muted" style="font-size:12px; line-height:1.45;">${escapeBordroHtml(item.detay || "Mutabakat hatası")}</div>
                  </div>
                </div>
              </div>`;
          });
          errorHtml += `
              </div>
              <div class="text-muted mt-3" style="font-size:12px;">
                <i class="bx bx-info-circle me-1"></i>
                Hatalı personelleri yeniden hesapladıktan sonra dönem kapatma işlemini tekrar deneyin.
              </div>
            </div>`;

          Swal.fire({
            icon: "error",
            title: escapeBordroHtml(response.title || "Bordro Mutabakatı Tamamlanmadı"),
            html: errorHtml,
            width: 680,
            confirmButtonText: '<i class="bx bx-check me-1"></i>Tamam',
            customClass: { popup: "bordro-validation-popup" },
          });
          $("#switchDonemDurum").prop("checked", !isChecked);
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
          $("#switchDonemDurum").prop("checked", !isChecked);
        }
      },
      error: function () {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: "Bir hata oluştu.",
        });
        $("#switchDonemDurum").prop("checked", !isChecked);
      },
    });
  }



  // Gelir Ekle Form
  $("#formGelirEkle").on("submit", function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append("action", "gelir-ekle");

    uploadExcelFile(formData, "Gelirler Ekleniyor", "#gelirEkleModal");
  });

  // Kesinti Ekle Form
  $("#formKesintiEkle").on("submit", function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append("action", "kesinti-ekle");

    uploadExcelFile(formData, "Kesintiler Ekleniyor", "#kesintiEkleModal");
  });

  // Ödeme Dağıt (Excel) Form
  $("#formOdemeEkle").on("submit", function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append("action", "odeme-dagit-excel");

    uploadExcelFile(formData, "Ödemeler Dağıtılıyor", "#odemeEkleModal");
  });

  // Personel Resimi Tooltip Preview
  $(document).on("mouseenter", ".personel-img-zoom", function () {
    const preview = $(this).siblings(".img-preview-tooltip").find("img")[0];
    if (preview && preview.dataset.src) {
      preview.src = preview.dataset.src;
      delete preview.dataset.src;
    }
    $(this).siblings(".img-preview-tooltip").stop().fadeIn(200);
  }).on("mouseleave", ".personel-img-zoom", function () {
    $(this).siblings(".img-preview-tooltip").stop().fadeOut(150);
  });

  // Filtrelenmiş ID'leri al
  function getFilteredIds() {
    const table = $("#bordroTable").DataTable();
    const info = table.page.info();

    // Eğer filtre uygulanmışsa (toplam kayıt ile filtrelenmiş kayıt sayısı farklıysa)
    if (info.recordsDisplay < info.recordsTotal) {
      const rows = table.rows({ filter: "applied" }).nodes();
      const ids = [];
      $(rows).each(function () {
        const id = $(this).data("id");
        if (id) ids.push(id);
      });
      return ids;
    }
    return [];
  }

  // Dışa aktarılacak ID'leri al (Önce seçili olanlar, seçim yoksa filtrelenmişler)
  function getExportIds() {
    const selectedIds = typeof getSelectedIds === "function" ? getSelectedIds() : [];
    if (selectedIds && selectedIds.length > 0) {
      return selectedIds;
    }
    return getFilteredIds();
  }

  // Excel Export
  $("#btnExportExcel").on("click", function () {
    const donemId = $("#donemSelect").val();
    if (donemId) {
      let url = "views/bordro/export-excel.php?donem_id=" + donemId;
      const ids = getExportIds();
      if (ids.length > 0) {
        url += "&ids=" + ids.join(",");
      }
      window.location.href = url;
    }
  });

  // Excel Export (Banka Formatı)
  $("#btnExportExcelBanka").on("click", function () {
    const donemId = $("#donemSelect").val();
    if (donemId) {
      let url = "views/bordro/excel-banka-export.php?donem_id=" + donemId;
      const ids = getExportIds();
      if (ids.length > 0) {
        url += "&ids=" + ids.join(",");
      }
      window.location.href = url;
    }
  });

  // Excel Export (Sodexo Formatı)
  $("#btnExportExcelSodexo").on("click", function () {
    const donemId = $("#donemSelect").val();
    if (donemId) {
      let url = "views/bordro/excel-sodexo-export.php?donem_id=" + donemId;
      const ids = getExportIds();
      if (ids.length > 0) {
        url += "&ids=" + ids.join(",");
      }
      window.location.href = url;
    }
  });

  // Excel Export (Yemek/Eş Yardımı - Muhasebe Listesi)
  $("#btnExportExcelYemek").on("click", function () {
    const donemId = $("#donemSelect").val();
    if (donemId) {
      let url = "views/bordro/excel-yemek-export.php?donem_id=" + donemId;
      const ids = getExportIds();
      if (ids.length > 0) {
        url += "&ids=" + ids.join(",");
      }
      window.location.href = url;
    }
  });

  // Seçili personellerin bordro detaylarını tek kontrol dosyasında gösterir.
  $("#btnExportBordroKontrol").on("click", function () {
    const donemId = $("#donemSelect").val();
    const ids = typeof getSelectedIds === "function" ? getSelectedIds() : [];
    if (!donemId) return;
    if (!ids.length) {
      Swal.fire({
        icon: "info",
        title: "Personel Seçimi Gerekli",
        text: "Bordro Kontrol dosyası için tablodan en az bir personel seçin.",
      });
      return;
    }
    window.location.href = "views/bordro/excel-kontrol-export.php?donem_id="
      + encodeURIComponent(donemId) + "&ids=" + encodeURIComponent(ids.join(","));
  });

  $("#btnExportBordroArsiv").on("click", async function () {
    try {
      const response = await fetch("views/bordro/excel-arsiv-export.php?action=periods", {
        credentials: "same-origin",
        headers: { "X-Requested-With": "XMLHttpRequest" },
      });
      const payload = await response.json();
      if (!response.ok || payload.status !== "success") throw new Error(payload.message || "Dönemler alınamadı.");
      if (!payload.data.length) throw new Error("Dışa aktarılabilecek kapalı bordro dönemi bulunamadı.");

      const result = await Swal.fire({
        title: "Bordro Dönemlerini Seçin",
        html: '<div class="text-start small text-muted mb-2">İndirmek istediğiniz bir veya birden fazla dönemi seçin.</div><div class="form-check border-bottom pb-2 mb-2"><input class="form-check-input" type="checkbox" id="archivePeriodAll"><label class="form-check-label fw-semibold" for="archivePeriodAll">Tüm dönemleri seç</label></div><div id="archivePeriodList" class="text-start" style="max-height:320px;overflow-y:auto"></div>',
        width: 560,
        showCancelButton: true,
        confirmButtonText: '<i class="mdi mdi-download me-1"></i>Seçilenleri İndir',
        cancelButtonText: "Vazgeç",
        focusConfirm: false,
        didOpen: function () {
          const list = document.getElementById("archivePeriodList");
          payload.data.forEach(function (period) {
            const row = document.createElement("div");
            row.className = "form-check py-2 border-bottom";
            const input = document.createElement("input");
            input.className = "form-check-input archive-period-check";
            input.type = "checkbox";
            input.value = String(period.id);
            input.id = "archivePeriod" + period.id;
            const label = document.createElement("label");
            label.className = "form-check-label d-flex justify-content-between gap-2";
            label.htmlFor = input.id;
            const name = document.createElement("span");
            name.textContent = period.donem_adi;
            const status = document.createElement("span");
            status.className = period.muhurlu == 1 ? "badge bg-success-subtle text-success" : "badge bg-warning-subtle text-warning";
            status.textContent = period.muhurlu == 1 ? "Mühürlü" : "Eski kayıt";
            label.append(name, status);
            row.append(input, label);
            list.appendChild(row);
          });
          document.getElementById("archivePeriodAll").addEventListener("change", function () {
            document.querySelectorAll(".archive-period-check").forEach((item) => { item.checked = this.checked; });
          });
        },
        preConfirm: function () {
          const ids = Array.from(document.querySelectorAll(".archive-period-check:checked")).map((item) => item.value);
          if (!ids.length) {
            Swal.showValidationMessage("En az bir dönem seçmelisiniz.");
            return false;
          }
          return ids;
        },
      });
      if (result.isConfirmed) {
        window.location.href = "views/bordro/excel-arsiv-export.php?donem_ids=" + encodeURIComponent(result.value.join(","));
      }
    } catch (error) {
      Swal.fire({ icon: "error", title: "Arşiv Hazırlanamadı", text: error.message });
    }
  });

  $(document).on("click", ".btn-odeme", function () {
    const id = $(this).data("id");
    const ad = $(this).data("ad");
    const net = parseFloat($(this).data("net")) || 0;
    const banka = parseFloat($(this).data("banka")) || 0;
    const sodexo = parseFloat($(this).data("sodexo")) || 0;
    const icra = parseFloat($(this).data("icra")) || 0;
    const diger = parseFloat($(this).data("diger")) || 0;

    $("#odeme_bordro_id").val(id);
    $("#odeme_personel_ad").text(ad);
    $("#odeme_net_maas").text(formatMoney(net) + " ₺ (Net Alacağı)");
    $("#odeme_icra_tutari").val(icra); // Hidden input if added or just for calc
    $("#banka_odemesi").val(banka);
    $("#sodexo_odemesi").val(sodexo);
    $("#diger_odeme").val(diger);

    // Toplam alacak değerini sakla (Sodexo limit kontrolü için)
    $("#formOdemeDagit").data("toplam_alacak", $(this).data("toplam_alacak"));

    hesaplaEldenOdeme();
    showModal("odemeDagitModal");
  });

  // Ödeme inputları değiştiğinde elden ödemeyi hesapla
  $("#banka_odemesi, #sodexo_odemesi, #diger_odeme").on("input", function () {
    hesaplaEldenOdeme();
  });

  // Ödeme Dağıt Form Submit
  $("#formOdemeDagit").on("submit", function (e) {
    e.preventDefault();

    const formData = new FormData(this);
    formData.append("action", "odeme-dagit");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          hideModal("odemeDagitModal");
          Swal.fire({
            icon: "success",
            title: "Başarılı!",
            text: response.message,
            confirmButtonText: "Tamam",
          }).then(() => {
            bordroTabloYenile();
          });
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
    });
  });

  // Ödeme Dağıtımı Varsayılana Dön
  $("#btnOdemeReset").on("click", function () {
    const id = $("#odeme_bordro_id").val();
    if (!id) return;

    Swal.fire({
      title: "Emin misiniz?",
      text: "Manuel yaptığınız tüm ödeme dağılımları silinecek ve varsayılan sistem hesaplamasına dönülecektir.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#f1b44c",
      confirmButtonText: "Evet, Varsayılana Dön",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: "views/bordro/api.php",
          type: "POST",
          data: {
            action: "odeme-reset",
            id: id,
          },
          dataType: "json",
          success: function (response) {
            if (response.status === "success") {
              hideModal("odemeDagitModal");
              Swal.fire({
                icon: "success",
                title: "Başarılı!",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              }).then(() => {
                bordroTabloYenile();
              });
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
          error: function () {
            Swal.fire("Hata", "Bir hata oluştu.", "error");
          },
        });
      }
    });
  });

  // Tüm Ödeme Dağıtımlarını Sıfırla (Toplu)
  $("#btnBulkOdemeReset").on("click", function () {
    const donemId = $("#donemSelect").val();
    if (!donemId) return;

    Swal.fire({
      title: "Tüm Ödeme Dağıtımları Sıfırlansın mı?",
      text: "Bu dönemdeki TÜM personellerin manuel ödeme dağılımları silinecek ve sistem varsayılanlarına dönülecektir. Bu işlem biraz zaman alabilir.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#f1b44c",
      confirmButtonText: "Evet, Tümünü Sıfırla",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: "views/bordro/api.php",
          type: "POST",
          data: {
            action: "odeme-reset-all",
            donem_id: donemId,
          },
          dataType: "json",
          beforeSend: function () {
            Swal.fire({
              title: "Sıfırlanıyor...",
              text: "Tüm dağıtımlar sıfırlanıyor ve maaşlar tekrar hesaplanıyor. Lütfen bekleyin...",
              allowOutsideClick: false,
              didOpen: () => {
                Swal.showLoading();
              },
            });
          },
          success: function (response) {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Başarılı!",
                text: response.message,
                confirmButtonText: "Tamam",
              }).then(() => {
                bordroTabloYenile();
              });
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
          error: function () {
            Swal.fire("Hata", "Bir hata oluştu.", "error");
          },
        });
      }
    });
  });

  // Satırda Sodexo Düzenleme İkonu
  $(document).on("click", ".btn-edit-sodexo-inline", function () {
    const parent = $(this).closest(".sodexo-wrapper");
    const span = parent.find(".sodexo-value");
    const input = parent.find(".update-sodexo");
    const icon = $(this);

    span.addClass("d-none");
    icon.addClass("d-none");
    input.removeClass("d-none").focus();
  });

  // Input odağını kaybettiğinde eski haline dön
  $(document).on("blur", ".update-sodexo", function () {
    const input = $(this);
    const parent = input.closest(".sodexo-wrapper");
    const span = parent.find(".sodexo-value");
    const icon = parent.find(".btn-edit-sodexo-inline");

    // Eğer değer değişmediyse veya değişim işlemi devam ediyorsa/bittiyse gizle
    // Not: change event'i blur'dan önce tetiklenir
    setTimeout(() => {
      input.addClass("d-none");
      span.removeClass("d-none");
      icon.removeClass("d-none");
    }, 200);
  });

  // Satırda Sodexo Güncelleme
  $(document).on("change", ".update-sodexo", function () {
    const input = $(this);
    const id = input.data("id");
    const toplam_alacak = parseFloat(input.data("toplam_alacak")) || 0;
    const net = parseFloat(input.data("net")) || 0;
    const banka = parseFloat(input.data("banka")) || 0;
    const diger = parseFloat(input.data("diger")) || 0;
    const icra = parseFloat(input.data("icra")) || 0;
    const parent = input.closest(".sodexo-wrapper");
    const span = parent.find(".sodexo-value");
    const oldSodexo = parseFloat(input.attr("data-current-val")) || 0;

    // IMask değerinden sayıya çevir
    let val = input.val();
    val = val.replace("₺", "").replace(/\./g, "").replace(",", ".");
    const sodexo = parseFloat(val) || 0;

    // Üst sınır kontrolü (%25)
    const maxSodexo = toplam_alacak * 0.25;
    if (sodexo > maxSodexo) {
      Swal.fire({
        icon: "warning",
        title: "Üst Sınır Uyarısı",
        text: `Sodexo tutarı toplam alacağın %25'ini (${formatMoney(maxSodexo)} ₺) geçemez!`,
      });
      // Değeri geri al
      span.text(formatMoney(oldSodexo) + " ₺");
      input.val(formatMoney(oldSodexo));
      return;
    }

    const elden = Math.max(0, net - banka - sodexo - icra - diger);

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: {
        action: "odeme-dagit",
        id: id,
        banka_odemesi: banka,
        sodexo_odemesi: sodexo,
        diger_odeme: diger,
      },
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          // Toastify ile bildirim ver
          Toastify({
            text: "Sodexo tutarı güncellendi. Bordroyu tekrar hesaplamanız gerekmektedir.",
            duration: 3000, // Mesaj biraz daha uzun olduğu için süreyi azıcık artırdım
            gravity: "top",
            position: "center",
            style: {
              background: "#000",
              borderRadius: "6px",
            },
          }).showToast();

          // Span ve Input değerlerini güncelle
          span.text(formatMoney(sodexo) + " ₺");
          input.attr("data-current-val", sodexo);

          // Elden hücresini güncelle
          const eldenTd = input.closest("tr").find(".td-elden");
          eldenTd.text(formatMoney(elden) + " ₺");

          input.closest("tr").attr({ "data-sodexo": sodexo });
          if (eldenTd.length) {
            input.closest("tr").attr("data-elden", elden);
          }
          bordroOzetGuncelle();

          // Inputu gizle, span'ı göster
          input.addClass("d-none");
          span.removeClass("d-none");
          parent.find(".btn-edit-sodexo-inline").removeClass("d-none");
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function () {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: "Bir hata oluştu.",
        });
      },
    });
  });

  // Enter tuşuna basıldığında inputu kapat
  $(document).on("keypress", ".update-sodexo", function (e) {
    if (e.which == 13) {
      $(this).blur();
    }
  });

  // Personel Gelir Ekle Butonu
  $(document).on("click", ".btn-gelir-ekle, .btn-detail-ekodeme", function () {
    console.log("Gelir Ekle/Detay tıklandı");
    const id = $(this).data("id");
    const ad = $(this).data("ad");
    const donemId = $("#donemSelect").val();

    console.log("Personel ID:", id, "Ad:", ad, "Dönem:", donemId);

    $("#gelir_personel_id").val(id);
    $("#gelir_personel_ad").text(ad);
    $("#gelir_edit_id").val(0); // Reset edit ID

    const form = $("#formPersonelGelirEkle");
    if (form.length > 0) {
      form.trigger("reset");
      // Bugünün tarihini varsayılan yap
      const today = moment().format("DD.MM.YYYY");
      form.find("input[name='tarih']").val(today);
      form
        .find("button[type='submit']")
        .html('<i class="bx bx-save me-1"></i>Kaydet');
    } else {
      console.error("Form #formPersonelGelirEkle bulunamadı!");
    }

    // Kart vurgusunu kaldır
    $(".card.border-primary").removeClass(
      "border-primary bg-primary bg-opacity-10",
    );

    // Listeyi getir
    loadGelirListesi(id, donemId);

    // Accordion'ı aç (ekle butonuysa) veya kapat (detay butonuysa)
    if ($(this).hasClass("btn-detail-ekodeme")) {
      $("#collapseGelir").removeClass("show");
    } else {
      $("#collapseGelir").addClass("show");
    }

    showModal("modalPersonelGelirEkle");
  });

  // Personel Kesinti Ekle Butonu
  $(document).on(
    "click",
    ".btn-kesinti-ekle, .btn-detail-kesinti",
    function () {
      console.log("Kesinti Ekle/Detay tıklandı");
      const id = $(this).data("id");
      const ad = $(this).data("ad");
      const donemId = $("#donemSelect").val();
      const maas = $(this).data("maas");
      const maasDurumu = $(this).data("maas-durumu");

      console.log(
        "Personel ID:",
        id,
        "Ad:",
        ad,
        "Dönem:",
        donemId,
        "Maaş:",
        maas,
        "Durum:",
        maasDurumu,
      );

      $("#kesinti_personel_id").val(id);
      $("#formPersonelKesintiEkle").attr("data-maas", maas);
      $("#formPersonelKesintiEkle").attr("data-maas-durumu", maasDurumu);
      $("#kesinti_personel_ad").text(ad);
      $("#kesinti_edit_id").val(0); // Reset edit ID

      const form = $("#formPersonelKesintiEkle");
      if (form.length > 0) {
        form.trigger("reset");
        // Bugünün tarihini varsayılan yap
        const today = moment().format("DD.MM.YYYY");
        form.find("input[name='tarih']").val(today);
        form
          .find("button[type='submit']")
          .html('<i class="bx bx-save me-1"></i>Kaydet');

        // UI Reset
        $("#div_ucretsiz_izin_secenek").addClass("d-none");
        $("#div_kesinti_gun").addClass("d-none");
        $("#div_kesinti_tutar").removeClass("d-none");
        $("#kesinti_tip_tutar").prop("checked", true);
        $("#kesinti_kanal_banka").prop("checked", true);
      } else {
        console.error("Form #formPersonelKesintiEkle bulunamadı!");
      }

      // Kart vurgusunu kaldır
      $(".card.border-danger").removeClass(
        "border-danger bg-danger bg-danger bg-opacity-10",
      );

      // Listeyi getir
      loadKesintiListesi(id, donemId);

      // Accordion'ı kapalı getir
      $("#collapseKesinti").removeClass("show");

      showModal("modalPersonelKesintiEkle");
    },
  );

  // Gelir Düzenle Butonu
  $(document).on("click", ".btn-edit-gelir", function () {
    const id = $(this).data("id");
    const tur = $(this).data("tur");
    const tutar = $(this).data("tutar");
    const aciklama = $(this).data("aciklama");
    const tarih = $(this).data("tarih");

    // Önceki aktif karttan class'ı kaldır
    $(".card.border-primary").removeClass(
      "border-primary bg-primary bg-opacity-10",
    );

    // Tıklanan butona ait kartı bul ve aktif class'ı ekle
    $(this)
      .closest(".card")
      .addClass("border-primary bg-primary bg-opacity-10");

    $("#formPersonelGelirEkle input[name='id']").val(id);
    $("#formPersonelGelirEkle select[name='ek_odeme_tur']")
      .val(tur)
      .trigger("change");
    $("#formPersonelGelirEkle input[name='gelir_tutar']").val(tutar);
    $("#formPersonelGelirEkle input[name='aciklama']").val(aciklama);
    const gelirTarihInput = document.getElementById("gelir_tarih");
    if (gelirTarihInput && gelirTarihInput._flatpickr) {
      gelirTarihInput._flatpickr.setDate(tarih || moment().format("DD.MM.YYYY"), true);
    } else {
      $("#formPersonelGelirEkle input[name='tarih']").val(tarih || "");
    }

    $("#formPersonelGelirEkle button[type='submit']").html(
      '<i class="bx bx-check-circle me-1"></i>Güncelle',
    );

    // Accordion'ı aç
    $("#collapseGelir").addClass("show");
  });

  // Kesinti Düzenle Butonu
  $(document).on("click", ".btn-edit-kesinti", function () {
    const id = $(this).data("id");
    const tur = $(this).data("tur");
    const tutar = $(this).data("tutar");
    const aciklama = $(this).data("aciklama");
    const tarih = $(this).data("tarih");
    const bankaMatrahi = $(this).data("banka-matrahi");

    // Önceki aktif karttan class'ı kaldır
    $(".card.border-danger").removeClass(
      "border-danger bg-danger bg-opacity-10",
    );

    // Tıklanan butona ait kartı bul ve aktif class'ı ekle
    $(this).closest(".card").addClass("border-danger bg-danger bg-opacity-10");

    $("#formPersonelKesintiEkle input[name='id']").val(id);
    $("#formPersonelKesintiEkle select[name='kesinti_tur']")
      .val(tur)
      .trigger("change");

    // Edit modunda kanal bilgisini buton niteliğinden al
    if (bankaMatrahi !== undefined && (bankaMatrahi === 0 || bankaMatrahi === "0")) {
      $("#kesinti_kanal_elden").prop("checked", true);
    } else {
      $("#kesinti_kanal_banka").prop("checked", true);
    }

    $("#formPersonelKesintiEkle input[name='kesinti_tutar']").val(tutar);
    $("#formPersonelKesintiEkle input[name='aciklama']").val(aciklama);
    const kesintiTarihInput = document.getElementById("kesinti_tarih");
    if (kesintiTarihInput && kesintiTarihInput._flatpickr) {
      kesintiTarihInput._flatpickr.setDate(tarih || moment().format("DD.MM.YYYY"), true);
    } else {
      $("#formPersonelKesintiEkle input[name='tarih']").val(tarih || "");
    }

    $("#formPersonelKesintiEkle button[type='submit']").html(
      '<i class="bx bx-check-circle me-1"></i>Güncelle',
    );

    // Accordion'ı aç
    $("#collapseKesinti").addClass("show");
  });

  // Gelir Silme Butonu
  $(document).on("click", ".btn-delete-gelir", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    const personelId = $("#gelir_personel_id").val();
    const donemId = $("#donemSelect").val();

    console.log("Gelir silme isteği:", { id, personelId, donemId });

    Swal.fire({
      title: "Silmek istediğinize emin misiniz?",
      text: "Bu işlem geri alınamaz!",
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: "views/bordro/api.php",
          type: "POST",
          data: {
            action: "personel-ek-odeme-sil",
            id: id,
            personel_id: personelId,
            donem_id: donemId,
          },
          dataType: "json",
          success: function (response) {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Silindi!",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              });

              loadGelirListesi(personelId, donemId);

              // Edit modundaysa ve silinen kayıt editlenen kayıt ise formu resetle
              if ($("#gelir_edit_id").val() == id) {
                $("#gelir_edit_id").val(0);
                $("#formPersonelGelirEkle")[0].reset();
                $("#formPersonelGelirEkle button[type='submit']").html(
                  '<i class="bx bx-save me-1"></i>Kaydet',
                );
                $("#collapseGelir").removeClass("show");
              }
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
          error: function (xhr, status, error) {
            console.error("Delete Error:", error);
            Swal.fire("Hata", "Bir hata oluştu: " + error, "error");
          },
        });
      }
    });
  });

  // Kesinti Silme Butonu
  $(document).on("click", ".btn-delete-kesinti", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    const personelId = $("#kesinti_personel_id").val();
    const donemId = $("#donemSelect").val();

    console.log("Kesinti silme isteği:", { id, personelId, donemId });

    Swal.fire({
      title: "Silmek istediğinize emin misiniz?",
      text: "Bu işlem geri alınamaz!",
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: "views/bordro/api.php",
          type: "POST",
          data: {
            action: "personel-kesinti-sil",
            id: id,
            personel_id: personelId,
            donem_id: donemId,
          },
          dataType: "json",
          success: function (response) {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Silindi!",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              });

              loadKesintiListesi(personelId, donemId);

              // Edit modundaysa ve silinen kayıt editlenen kayıt ise formu resetle
              if ($("#kesinti_edit_id").val() == id) {
                $("#kesinti_edit_id").val(0);
                $("#formPersonelKesintiEkle")[0].reset();
                $("#kesinti_kanal_banka").prop("checked", true);
                $("#formPersonelKesintiEkle button[type='submit']").html(
                  '<i class="bx bx-save me-1"></i>Kaydet',
                );
                $("#collapseKesinti").removeClass("show");
              }
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
          error: function (xhr, status, error) {
            console.error("Delete Error:", error);
            Swal.fire("Hata", "Bir hata oluştu: " + error, "error");
          },
        });
      }
    });
  });

  // Personel Gelir Ekle Form Submit
  $("#formPersonelGelirEkle").on("submit", function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append("action", "personel-gelir-ekle");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          hideModal("modalPersonelGelirEkle");
          Swal.fire({
            icon: "success",
            title: "Başarılı!",
            text: response.message,
            confirmButtonText: "Tamam",
          }).then(() => {
            bordroTabloYenile();
          });
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
        }
      },
      error: function () {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: "Bir hata oluştu.",
        });
      },
    });
  });

  // Personel Kesinti Ekle Form Submit
  $("#formPersonelKesintiEkle").on("submit", function (e) {
    e.preventDefault();
    const form = $(this);
    const submitBtn = form.find("button[type='submit']");
    const originalHtml = submitBtn.html();

    // Disable button and show spinner to prevent multiple submissions
    submitBtn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>İşlem yapılıyor...');

    const formData = new FormData(this);
    formData.append("action", "personel-kesinti-ekle");

    $.ajax({
      url: "views/bordro/api.php",
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          hideModal("modalPersonelKesintiEkle");
          Swal.fire({
            icon: "success",
            title: "Başarılı!",
            text: response.message,
            confirmButtonText: "Tamam",
          }).then(() => {
            bordroTabloYenile();
          });
        } else {
          Swal.fire({
            icon: "error",
            title: "Hata!",
            text: response.message,
          });
          submitBtn.prop("disabled", false).html(originalHtml);
        }
      },
      error: function () {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: "Bir hata oluştu.",
        });
        submitBtn.prop("disabled", false).html(originalHtml);
      },
    });
  });

  // Kesinti Türü Değişince
  $(document).on("change", "select[name='kesinti_tur']", function () {
    const tur = $(this).val();
    const form = $("#formPersonelKesintiEkle");
    const maasDurumu = form.attr("data-maas-durumu");

    // Kesinti kanalı otomatik eşleştirme (Tanımlı parametreye göre)
    if (tur && window.kesintiKanallari && window.kesintiKanallari[tur]) {
      if (window.kesintiKanallari[tur] === "elden") {
        $("#kesinti_kanal_elden").prop("checked", true);
      } else {
        $("#kesinti_kanal_banka").prop("checked", true);
      }
    }

    if (tur === "izin_kesinti") {
      $("#div_ucretsiz_izin_secenek").removeClass("d-none");

      // Eğer prim usulü ise gün seçeneğini gizle
      if (maasDurumu === "Prim Usulü") {
        $("#kesinti_tip_gun").prop("disabled", true);
        $("label[for='kesinti_tip_gun']").addClass("d-none");
        $("#kesinti_tip_tutar").prop("checked", true).trigger("change");
      } else {
        $("#kesinti_tip_gun").prop("disabled", false);
        $("label[for='kesinti_tip_gun']").removeClass("d-none");
      }
    } else {
      $("#div_ucretsiz_izin_secenek").addClass("d-none");
      $("#div_kesinti_gun").addClass("d-none");
      $("#div_kesinti_tutar").removeClass("d-none");
    }
  });

  // Kesinti Tipi (Tutar/Gün) Değişince
  $(document).on("change", "input[name='rad_kesinti_tip']", function () {
    const tip = $(this).val();
    if (tip === "gun") {
      $("#div_kesinti_gun").removeClass("d-none");
      $("#div_kesinti_tutar").addClass("d-none");
      $("#kesinti_tutar").prop("required", false);
      $("#kesinti_gun_sayisi").prop("required", true).focus();
    } else {
      $("#div_kesinti_gun").addClass("d-none");
      $("#div_kesinti_tutar").removeClass("d-none");
      $("#kesinti_tutar").prop("required", true);
      $("#kesinti_gun_sayisi").prop("required", false);
    }
  });

  // Gün Sayısı Değişince Tutar Hesapla
  $(document).on("input", "#kesinti_gun_sayisi", function () {
    const gun = parseFloat($(this).val()) || 0;
    const form = $("#formPersonelKesintiEkle");
    const maas = parseFloat(form.attr("data-maas")) || 0;

    if (gun > 0 && maas > 0) {
      const gunluk = maas / 30;
      const toplam = (gunluk * gun).toFixed(2);
      $("#kesinti_tutar").val(toplam);
    } else {
      $("#kesinti_tutar").val(0);
    }
  });
});

function getSelectedIds() {
  const ids = [];
  const table = $("#bordroTable").DataTable();
  table.$(".personel-check:checked").each(function () {
    ids.push($(this).val());
  });
  return ids;
}

function updateButtonStates() {
  const table = $("#bordroTable").DataTable();
  const selectedCount = table.$(".personel-check:checked").length;
  // Maaş hesapla butonu her zaman aktif kalsın (seçim yoksa hepsini hesaplar)
  // Sadece export butonu seçim varsa aktif olsun (o da hepsi için çalışabilir ama mevcut yapıyı koruyalım)
  $("#btnExportExcel").prop("disabled", selectedCount === 0);
}

function uploadExcelFile(formData, title, modalId) {
  Swal.fire({
    title: title,
    text: "Excel dosyası işleniyor...",
    allowOutsideClick: false,
    didOpen: () => {
      Swal.showLoading();
    },
  });

  $.ajax({
    url: "views/bordro/api.php",
    type: "POST",
    data: formData,
    processData: false,
    contentType: false,
    dataType: "json",
    success: function (response) {
      if (response.status === "success") {
        hideModal(modalId.replace("#", ""));
        Swal.fire({
          icon: "success",
          title: "Başarılı!",
          text: response.message,
          confirmButtonText: "Tamam",
        }).then(() => {
          bordroTabloYenile();
        });
      } else {
        Swal.fire({
          icon: "error",
          title: "Hata!",
          text: response.message,
        });
      }
    },
    error: function (xhr, status, error) {
      Swal.fire({
        icon: "error",
        title: "Hata!",
        text: "Dosya yüklenirken bir hata oluştu: " + error,
      });
    },
  });
}

function hesaplaEldenOdeme() {
  const net =
    parseFloat(
      $("#odeme_net_maas")
        .text()
        .split("(")[0]
        .replace(/[^\d,]/g, "")
        .replace(",", "."),
    ) || 0;
  let banka = parseFloat($("#banka_odemesi").val()) || 0;
  const sodexo = parseFloat($("#sodexo_odemesi").val()) || 0;
  const diger = parseFloat($("#diger_odeme").val()) || 0;
  const toplam_alacak =
    parseFloat($("#formOdemeDagit").data("toplam_alacak")) || 0;

  // Sodexo limit kontrolü (%25)
  const maxSodexo = toplam_alacak * 0.25;
  if (sodexo > maxSodexo + 0.01) {
    $("#sodexo_odemesi").addClass("is-invalid");
    if (!$("#sodexo_limit_warning").length) {
      $("#sodexo_odemesi").after(
        `<div id="sodexo_limit_warning" class="text-danger small mt-1">Sodexo limiti: ${formatMoney(
          maxSodexo
        )} ₺ (%25)</div>`
      );
    } else {
      $("#sodexo_limit_warning").text(
        `Sodexo limiti: ${formatMoney(maxSodexo)} ₺ (%25)`
      );
    }
  } else {
    $("#sodexo_odemesi").removeClass("is-invalid");
    $("#sodexo_limit_warning").remove();
  }

  const maxBanka = Math.max(0, net - sodexo - diger);
  if (banka > maxBanka) {
    banka = maxBanka;
    $("#banka_odemesi").val(Number.isInteger(banka) ? banka : banka.toFixed(2));
  }

  const elden = net - banka - sodexo - diger;
  $("#elden_odeme_goster").text(formatMoney(elden >= 0 ? elden : 0) + " ₺");

  if (elden < 0) {
    $("#elden_odeme_goster")
      .addClass("text-danger")
      .removeClass("text-warning");
  } else {
    $("#elden_odeme_goster")
      .removeClass("text-danger")
      .addClass("text-warning");
  }
}

function formatMoney(amount) {
  return new Intl.NumberFormat("tr-TR", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount);
}

function escapeBordroHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function formatKayitTarihi(value) {
  if (!value) return "-";
  const [datePart, timePart = ""] = String(value).split(" ");
  const parts = datePart.split("-");
  if (parts.length !== 3) return escapeBordroHtml(value);
  return `${parts[2]}.${parts[1]}.${parts[0]}${timePart ? ` ${timePart.slice(0, 5)}` : ""}`;
}

function loadGelirListesi(personelId, donemId) {
  $("#listPersonelGelirler").html(
    '<div class="text-center py-3"><div class="spinner-border text-success" role="status"></div></div>',
  );

  $.ajax({
    url: "views/bordro/api.php",
    type: "POST",
    data: {
      action: "get-personel-ek-odeme-listesi",
      personel_id: personelId,
      donem_id: donemId,
    },
    dataType: "json",
    success: function (response) {
      if (response.status === "success") {
        let html = "";
        console.log(response.data);

        if (response.data.length === 0) {
          html =
            '<div class="text-center text-muted py-3"><i class="bx bx-info-circle fs-1 mb-2"></i><br>Kayıtlı gelir bulunamadı.</div>';
        } else {
          html = `
            <div class="table-responsive">
              <table class="table table-sm table-hover table-bordered mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Tarih</th>
                    <th>Tür</th>
                    <th>Açıklama</th>
                    <th class="text-end">Tutar</th>
                    <th>Kayıt Yapan / Kayıt Tarihi</th>
                    <th class="text-center">İşlem</th>
                  </tr>
                </thead>
                <tbody>`;
          response.data.forEach((item) => {
            const fullDate = item.tarih
              ? item.tarih
              : item.created_at
                ? item.created_at
                : "";
            const dateStr = fullDate.split(" ")[0];
            const formattedDate = dateStr
              ? new Date(dateStr).toLocaleDateString("tr-TR")
              : "-";
            html += `
                  <tr>
                    <td>${formattedDate}</td>
                    <td><span class="badge bg-success bg-opacity-10 text-success">${escapeBordroHtml(item.etiket || item.parametre_adi || item.tur || "Diğer")}</span></td>
                    <td class="small">${escapeBordroHtml(item.aciklama || "-")}</td>
                    <td class="text-end fw-bold text-success">+${formatMoney(item.tutar)} ₺</td>
                    <td>
                      <div class="fw-semibold">${escapeBordroHtml(item.kayit_yapan_ad_soyad || "Sistem")}</div>
                      <div class="text-muted small">${formatKayitTarihi(item.created_at)}</div>
                    </td>
                    <td class="text-center">
                      <div class="d-flex justify-content-center gap-1">
                        <button type="button" class="btn btn-sm btn-soft-success btn-edit-gelir" 
                            data-id="${item.id}" 
                            data-tur="${item.tur}" 
                            data-tutar="${item.tutar}" 
                            data-tarih="${dateStr || ""}" 
                            data-aciklama="${item.aciklama || ""}">
                            <i class="bx bx-edit"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-gelir" data-id="${item.id}">
                            <i class="bx bx-trash"></i>
                        </button>
                      </div>
                    </td>
                  </tr>`;
          });
          html += `</tbody></table></div>`;
        }
        $("#listPersonelGelirler").html(html);
      }
    },
  });
}

function loadKesintiListesi(personelId, donemId) {
  $("#listPersonelKesintiler").html(
    '<div class="text-center py-3"><div class="spinner-border text-danger" role="status"></div></div>',
  );

  $.ajax({
    url: "views/bordro/api.php",
    type: "POST",
    data: {
      action: "get-personel-kesinti-listesi",
      personel_id: personelId,
      donem_id: donemId,
    },
    dataType: "json",
    success: function (response) {
      if (response.status === "success") {
        let html = "";

        if (response.data.length === 0) {
          html =
            '<div class="text-center text-muted py-3"><i class="bx bx-info-circle fs-1 mb-2"></i><br>Kayıtlı kesinti bulunamadı.</div>';
        } else {
          const kesintiMap = {
            İZİN_KESİNTİ: "Ücretsiz İzin",
            DİĞER_KESİNTİ: "Diğer Kesinti",
            ÖZEL_KESİNTİ: "Özel Kesinti",
            AVANS: "Avans",
            İCRA: "İcra",
            NAFAKA: "Nafaka",
            izin_kesinti: "Ücretsiz İzin",
            diger: "Diğer Kesinti",
            ozel_kesinti: "Özel Kesinti",
            icra: "İcra",
            avans: "Avans",
            nafaka: "Nafaka",
          };

          html = `
            <div class="table-responsive">
              <table class="table table-sm table-hover table-bordered mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Tarih</th>
                    <th>Tür</th>
                    <th>Açıklama</th>
                    <th class="text-end">Tutar</th>
                    <th>Kayıt Yapan / Kayıt Tarihi</th>
                    <th class="text-center">İşlem</th>
                  </tr>
                </thead>
                <tbody>`;

          response.data.forEach((item) => {
            if (item.tur === 'icra' || item.tur === 'İCRA' || item.tur === 'ICRA') return;
            const turLabel = item.parametre_adi || kesintiMap[item.tur] || item.tur.replace(/_/g, " ");
            const statusBadge = item.durum === 'beklemede' ? ' <span class="badge bg-warning small ms-1" style="font-size:10px;">Beklemede</span>' : '';
            const isElden = (item.banka_matrahina_ekle !== null && parseInt(item.banka_matrahina_ekle, 10) === 0);
            const kanalBadge = window.bordroEldenGizli ? '' : isElden
              ? '<span class="badge bg-warning bg-opacity-25 text-warning border border-warning ms-1" style="font-size:10px;"><i class="bx bx-wallet me-1"></i>Elden</span>'
              : '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary-subtle ms-1" style="font-size:10px;"><i class="bx bx-building-house me-1"></i>Banka</span>';
            const fullDate = item.tarih || item.olusturma_tarihi || "";
            const dateStr = fullDate.split(" ")[0];
            let formattedDate = "";

            if (dateStr) {
                if (dateStr.includes("-")) {
                    const parts = dateStr.split("-");
                    formattedDate = `${parts[2]}.${parts[1]}.${parts[0]}`;
                } else if (dateStr.includes(".")) {
                    formattedDate = dateStr;
                } else {
                    formattedDate = new Date(dateStr).toLocaleDateString("tr-TR");
                }
            } else {
                formattedDate = "-";
            }

            html += `
                  <tr>
                    <td>${formattedDate}</td>
                    <td>
                        <span class="badge bg-danger bg-opacity-10 text-danger">${escapeBordroHtml(turLabel)}</span>
                        ${statusBadge}
                        ${kanalBadge}
                    </td>
                    <td class="small">${escapeBordroHtml(item.aciklama || "-")}</td>
                    <td class="text-end fw-bold text-danger">-${formatMoney(item.tutar)} ₺</td>
                    <td>
                      <div class="fw-semibold">${escapeBordroHtml(item.kayit_yapan_ad_soyad || "Sistem")}</div>
                      <div class="text-muted small">${formatKayitTarihi(item.olusturma_tarihi)}</div>
                    </td>
                    <td class="text-center">
                      <div class="d-flex justify-content-center gap-1">
                        <button type="button" class="btn btn-sm btn-soft-primary btn-edit-kesinti" 
                            data-id="${item.id}" 
                            data-tur="${item.tur}" 
                            data-tutar="${item.tutar}" 
                            data-tarih="${dateStr || ""}" 
                            data-aciklama="${item.aciklama || ""}"
                            data-banka-matrahi="${item.banka_matrahina_ekle !== undefined && item.banka_matrahina_ekle !== null ? item.banka_matrahina_ekle : 1}">
                            <i class="bx bx-edit"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-delete-kesinti" data-id="${item.id}">
                            <i class="bx bx-trash"></i>
                        </button>
                      </div>
                    </td>
                  </tr>`;
          });
          html += `</tbody></table></div>`;
        }
        $("#listPersonelKesintiler").html(html);
      }
    },
  });
}

// Bordro Detay Yazdır/PDF
$(document).on("click", "#btnPrintBordro", function () {
  const printContent = document.getElementById("bordroDetailContent");
  if (!printContent) return;

  const printWindow = window.open("", "_blank", "width=900,height=700");
  if (!printWindow) {
    Swal.fire({
      icon: "error",
      title: "Hata!",
      text: "Popup penceresi engellenmiş olabilir. Lütfen popup engelleyiciyi devre dışı bırakın.",
    });
    return;
  }

  const printStyles = `
    <style>
      @page {
        size: A4;
        margin: 15mm;
      }
      * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
      }
      body {
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        font-size: 12px;
        line-height: 1.4;
        color: #333;
        background: white;
        padding: 20px;
      }
      .row {
        display: flex;
        flex-wrap: wrap;
        margin: 0 -10px;
      }
      .col-md-3, .col-md-4, .col-md-6, .col-12 {
        padding: 0 10px;
        margin-bottom: 15px;
      }
      .col-md-3 { width: 25%; }
      .col-md-4 { width: 33.33%; }
      .col-md-6 { width: 50%; }
      .col-12 { width: 100%; }
      .card {
        border: 1px solid #ddd;
        border-radius: 6px;
        margin-bottom: 15px;
        overflow: hidden;
      }
      .card-header {
        padding: 8px 12px;
        font-weight: bold;
        font-size: 11px;
        border-bottom: 1px solid #ddd;
      }
      .card-body {
        padding: 10px 12px;
      }
      .bg-danger { background-color: #dc3545 !important; color: white !important; }
      .bg-warning { background-color: #ffc107 !important; color: #333 !important; }
      .bg-success { background-color: #28a745 !important; color: white !important; }
      .bg-primary { background-color: #0d6efd !important; color: white !important; }
      .border-danger { border-color: #dc3545 !important; }
      .border-warning { border-color: #ffc107 !important; }
      .border-success { border-color: #28a745 !important; }
      .text-danger { color: #dc3545 !important; }
      .text-warning { color: #856404 !important; }
      .text-success { color: #28a745 !important; }
      .text-primary { color: #0d6efd !important; }
      .text-muted { color: #6c757d !important; }
      .text-end { text-align: right; }
      .text-center { text-align: center; }
      .fw-bold { font-weight: bold; }
      .fw-medium { font-weight: 500; }
      .fs-5 { font-size: 14px; }
      table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11px;
      }
      table td, table th {
        padding: 5px 8px;
        border-bottom: 1px solid #eee;
      }
      table.table-sm td, table.table-sm th {
        padding: 4px 6px;
      }
      .table-light { background-color: #f8f9fa; }
      .table-success { background-color: #d4edda !important; }
      .table-warning { background-color: #fff3cd !important; }
      h6 {
        font-size: 13px;
        margin-bottom: 10px;
        padding-bottom: 6px;
        border-bottom: 2px solid #0d6efd;
      }
      .border {
        border: 1px solid #ddd !important;
      }
      .rounded {
        border-radius: 6px;
      }
      .p-3 {
        padding: 10px;
      }
      .mb-0 { margin-bottom: 0; }
      .mb-3 { margin-bottom: 15px; }
      .mt-3 { margin-top: 15px; }
      .mt-4 { margin-top: 20px; }
      .me-1, .me-2 { margin-right: 5px; }
      .ps-3 { padding-left: 10px; }
      .pe-3 { padding-right: 10px; }
      .py-2 { padding-top: 6px; padding-bottom: 6px; }
      small { font-size: 10px; }
      .d-block { display: block; }
      .h-100 { height: 100%; }
      .print-header {
        text-align: center;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 2px solid #0d6efd;
      }
      .print-header h3 {
        color: #0d6efd;
        margin: 0;
        font-size: 18px;
      }
      .print-header small {
        color: #666;
        font-size: 11px;
      }
      .print-footer {
        margin-top: 30px;
        padding-top: 15px;
        border-top: 1px solid #ddd;
        text-align: center;
        font-size: 10px;
        color: #666;
      }
      @media print {
        body { padding: 0; }
        .card { page-break-inside: avoid; }
      }
      i.bx { display: none; }
      .bg-opacity-10 { opacity: 0.9; }
    </style>
  `;

  const personelAdi =
    printContent.querySelector(".fw-bold")?.textContent || "Bordro";

  printWindow.document.write(`
    <!DOCTYPE html>
    <html>
    <head>
      <meta charset="UTF-8">
      <title>Bordro Detayı - ${personelAdi}</title>
      ${printStyles}
    </head>
    <body>
      <div class="print-header">
        <h3>BORDRO DETAY RAPORU</h3>
        <small>Oluşturulma Tarihi: ${new Date().toLocaleString("tr-TR")}</small>
      </div>
      ${printContent.innerHTML}
      <div class="print-footer">
        Bu belge bordro sisteminden otomatik olarak oluşturulmuştur.
      </div>
    </body>
    </html>
  `);

  printWindow.document.close();

  // Sayfa yüklendikten sonra yazdır
  printWindow.onload = function () {
    printWindow.focus();
    printWindow.print();
  };
});

/**
 * Bootstrap Modal'ı güvenli bir şekilde açar
 * @param {string} modalId - Modal elementinin ID'si (başında # olmadan)
 */
function showModal(modalId) {
  console.log("showModal çağrıldı:", modalId);
  const el = document.getElementById(modalId);
  if (!el) {
    console.error("Modal element bulunamadı:", modalId);
    return;
  }

  try {
    if (window.bootstrap && window.bootstrap.Modal) {
      const modal = bootstrap.Modal.getOrCreateInstance(el);
      modal.show();
      console.log("Bootstrap 5 Modal açıldı");
    } else if ($.fn.modal) {
      $(el).modal("show");
      console.log("jQuery Bootstrap Modal açıldı");
    } else {
      console.error("Bootstrap Modal kütüphanesi bulunamadı!");
      // Fallback: Manuel olarak class ekle (yetersiz ama denenebilir)
      $(el).addClass("show").css("display", "block");
      $("body")
        .addClass("modal-open")
        .append('<div class="modal-backdrop fade show"></div>');
    }
  } catch (e) {
    console.error("Modal açılırken hata oluştu:", e);
  }
}

/**
 * Bootstrap Modal'ı güvenli bir şekilde kapatır
 * @param {string} modalId - Modal elementinin ID'si (başında # olmadan)
 */
function hideModal(modalId) {
  console.log("hideModal çağrıldı:", modalId);
  const el = document.getElementById(modalId);
  if (!el) return;

  try {
    if (window.bootstrap && window.bootstrap.Modal) {
      const modal = bootstrap.Modal.getInstance(el);
      if (modal) modal.hide();
    } else if ($.fn.modal) {
      $(el).modal("hide");
    } else {
      $(el).removeClass("show").css("display", "none");
      $(".modal-backdrop").remove();
      $("body").removeClass("modal-open");
    }
  } catch (e) {
    console.error("Modal kapatılırken hata oluştu:", e);
  }
}



function bordroGorselleriYenile($kapsam) {
  if (!$kapsam || !$kapsam.length) return;

  if (typeof feather !== "undefined" && $kapsam.find("[data-feather]").length > 0) {
    try {
      feather.replace();
    } catch (e) {
      console.warn("feather.replace error:", e);
    }
  }

  if (window.bootstrap && bootstrap.Tooltip) {
    $kapsam.find('[data-bs-toggle="tooltip"]').each(function () {
      if (!bootstrap.Tooltip.getInstance(this)) {
        new bootstrap.Tooltip(this);
      }
    });
  }
}

function bordroSeciliDonemId() {
  return (
    $("#donemSelect").val() || $('select[name="donemSelect"]').val() || ""
  );
}

function bordroDonemDurumUygula(donemKapali, personelGorsun) {
  const kapali = parseInt(donemKapali, 10) === 1;
  const gorsun = parseInt(personelGorsun, 10) === 1;

  const $durumToggle = $("#btnDonemDurumToggle");
  if ($durumToggle.length) {
    $durumToggle.attr("data-status", kapali ? "kapali" : "acik");
    $durumToggle.data("status", kapali ? "kapali" : "acik");
    $durumToggle.html(
      '<span><i class="mdi ' +
        (kapali ? "mdi-lock-open text-success" : "mdi-lock text-warning") +
        ' fs-5 me-2"></i>' +
        (kapali ? "Dönemi Aç" : "Dönemi Kapat") +
        '</span><span class="badge ' +
        (kapali
          ? "bg-danger-subtle text-danger"
          : "bg-success-subtle text-success") +
        ' ms-3" style="font-size: 10px;">' +
        (kapali ? "KAPALI" : "AÇIK") +
        "</span>"
    );
  }

  $("#btnRefreshPersonel, #btnHesapla").prop("disabled", kapali);
  $(
    "#donemSil, #btnBulkOdemeReset, " +
      '[data-bs-target="#gelirEkleModal"], ' +
      '[data-bs-target="#kesintiEkleModal"], ' +
      '[data-bs-target="#odemeEkleModal"]'
  )
    .filter(".dropdown-item")
    .toggleClass("disabled", kapali);

  $("#switchDonemDurum").prop("checked", kapali);
}

function bordroTabloYenile(options) {
  options = options || {};
  const donemId = bordroSeciliDonemId();
  const tabloHazir =
    $("#bordroTable").length &&
    $.fn.DataTable &&
    $.fn.DataTable.isDataTable("#bordroTable");

  if (!donemId || !tabloHazir) {
    location.reload();
    return;
  }

  if (window.Pace && typeof window.Pace.restart === "function") {
    window.Pace.restart();
  }
  $("#bordroTable").closest(".bordro-table-responsive").removeClass("table-ready");
  $("#bordro-loader")
    .attr("aria-busy", "true")
    .stop(true, true)
    .css("display", "flex")
    .hide()
    .fadeIn(150);

  $.ajax({
    url: "views/bordro/api.php",
    type: "POST",
    data: { action: "tablo-yenile", donem_id: donemId },
    dataType: "json",
    success: function (response) {
      if (!response || response.status !== "success") {
        location.reload();
        return;
      }

      $(".tooltip").remove();
      $("#bordroOzetAlani").html(response.ozet_html);

      const table = $("#bordroTable").DataTable();
      const yeniSatirlar = $("<tbody></tbody>")
        .html(response.tbody_html)
        .children("tr");
      const bosListe =
        yeniSatirlar.length === 0 ||
        (yeniSatirlar.length === 1 && yeniSatirlar.find("td[colspan]").length > 0);

      table.clear();
      if (!bosListe) {
        table.rows.add(yeniSatirlar);
      }
      table.draw(false);

      bordroDonemDurumUygula(response.donem_kapali, response.personel_gorsun);

      if (response.donem_adi) {
        $("#displayDonemAdi").text(response.donem_adi);
      }

      $("#selectAll").prop("checked", false);
      if (typeof updateButtonStates === "function") {
        updateButtonStates();
      }

      bordroGorselleriYenile($("#bordroOzetAlani"));

      if (typeof options.done === "function") {
        options.done(response);
      }
    },
    error: function () {
      location.reload();
    },
    complete: function () {
      if (window.Pace && typeof window.Pace.stop === "function") {
        window.Pace.stop();
      }
      $("#bordro-loader").attr("aria-busy", "false").fadeOut(200);
      $("#bordroTable").closest(".bordro-table-responsive").addClass("table-ready");
    },
  });
}
