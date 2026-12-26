/**
 * Araç Takip Modülü - JavaScript
 * Araç CRUD, Zimmet, Yakıt ve KM işlemleri
 */

const AracTakip = {
  apiUrl: "views/arac-takip/api.php",

  // =============================================
  // YARDIMCI FONKSİYONLAR
  // =============================================
  formatMoney: function (amount) {
    return new Intl.NumberFormat("tr-TR", {
      style: "currency",
      currency: "TRY",
      minimumFractionDigits: 2,
    }).format(amount || 0);
  },

  formatNumber: function (num) {
    return new Intl.NumberFormat("tr-TR").format(num || 0);
  },

  formatDate: function (dateStr) {
    if (!dateStr) return "-";
    const date = new Date(dateStr);
    return date.toLocaleDateString("tr-TR");
  },

  formatDateTime: function (dateStr) {
    if (!dateStr) return "-";
    const parts = String(dateStr).trim().split(" ");
    if (parts.length >= 2) {
      const dParts = parts[0].split("-");
      if (dParts.length === 3) {
        const timeParts = parts[1].substring(0, 5);
        return `${dParts[2]}.${dParts[1]}.${dParts[0]} ${timeParts}`;
      }
    }
    const date = new Date(dateStr);
    if (isNaN(date.getTime())) return dateStr;
    return date.toLocaleString("tr-TR", {
      day: "2-digit",
      month: "2-digit",
      year: "numeric",
      hour: "2-digit",
      minute: "2-digit"
    });
  },

  showLoading: function (selector) {
    const table = $(selector).closest("table");
    const colCount = table.find("thead tr:first th").length || 9;
    let tds = "";
    for (let i = 0; i < colCount; i++) {
      if (i === 0)
        tds += `<td class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary" role="status"></div></td>`;
      else if (i === 1) tds += `<td class="text-muted py-4">Yükleniyor...</td>`;
      else tds += `<td></td>`;
    }
    $(selector).html(`<tr>${tds}</tr>`);
  },

  initDataTable: function (selector) {
    if ($.fn.DataTable) {
      // Önce mevcut tabloyu yok et (varsa)
      if ($.fn.DataTable.isDataTable(selector)) {
        $(selector).DataTable().clear().destroy();
      }
      // Tüm ekstra header satırlarını temizle (DataTable eklentileri tarafından eklenmiş olabilir)
      $(selector).find("thead tr:not(:first)").remove();
      // data-filter sütunlarının header sınıflarını temizle (gelişmiş filtreleme için)
      $(selector).find("thead th").removeClass("dt-header-with-filter");

      let options = {};
      if (typeof getDatatableOptions === "function") {
        options = getDatatableOptions();
      } else {
        options = {
          language: {
            url: "//cdn.datatables.net/plug-ins/1.13.7/i18n/tr.json",
          },
          pageLength: 10,
        };
      }

      // Sadece araç tablosu için sayfa uzunluğunu hatırla
      if (selector === "#aracTable") {
        options = applyLengthStateSave(options);
      } else {
        options.stateSave = false;
      }

      // Excel butonu için DOM düzenlemesi (B ekle)
      if (options.dom && options.dom.indexOf("B") === -1) {
        options.dom = "B" + options.dom;
      } else if (!options.dom) {
        options.dom = "Bfrtip";
      }

      // Excel butonu konfigürasyonu
      options.buttons = [
        {
          extend: "excelHtml5",
          className: "d-none", // Butonu gizle
          text: "Excel",
          exportOptions: {
            columns: ":visible:not(:last-child)", // Son sütun (İşlemler) hariç
          },
        },
      ];

      if (selector === "#aracTable") {
        const aracFiltre = new URLSearchParams(window.location.search).get("filter") || "";
        $(selector).one("draw.dt error.dt", function () {
          $("#arac-list-loader").removeClass("show");
        });
        Object.assign(options, {
          responsive: false,
          processing: true,
          serverSide: true,
          ajax: {
            url: this.apiUrl,
            type: "POST",
            data: function (d) {
              d.action = "arac-ajax-list";
              d.filter = aracFiltre;
            },
          },
          columns: [
            { data: "sira", className: "text-center", orderable: false, searchable: false },
            { data: "tip", className: "text-center" },
            { data: "plaka" },
            { data: "departmani" },
            { data: "mulkiyet" },
            { data: "zimmetli" },
            { data: "zimmet_tarihi", className: "text-center align-middle" },
            { data: "durum", className: "text-center" },
            { data: "yakit", className: "text-center" },
            { data: "guncel_km", className: "text-end fw-bold" },
            { data: "muayene", className: "text-center align-middle" },
            { data: "sigorta", className: "text-center align-middle" },
            { data: "kasko", className: "text-center align-middle" },
            { data: "actions", className: "text-center", orderable: false, searchable: false },
          ],
          order: [[2, "asc"]],
          createdRow: function (row, data) {
            $(row)
              .attr("data-created-by", data.created_by || "")
              .attr("data-created-at", data.created_at || "");
          },
        });
      }

      $(selector).DataTable(options);
    }
  },

  recalculatePuantajTable: function () {
    const table = $("#puantajTable");
    if (!table.length) return;

    let grandTotal = 0;
    const dayTotals = {
      yapilan: {},
      baslangic: {},
      bitis: {},
    };

    // Satır bazlı (Araç bazlı) toplamları hesapla
    table.find("tbody tr").each(function () {
      const tr = $(this);
      const aracId = tr.find("td[data-arac-id]").first().data("arac-id");
      if (!aracId) return;

      let rowTotal = 0;

      // Her günü işle
      tr.find("td[data-day]").each(function () {
        const cell = $(this);
        const day = cell.data("day");
        const type = cell.data("type");
        const val = parseInt(cell.text().replace(/\./g, "")) || 0;

        if (type === "yapilan") {
          rowTotal += val;
          dayTotals.yapilan[day] = (dayTotals.yapilan[day] || 0) + val;
        } else if (type === "baslangic") {
          dayTotals.baslangic[day] = (dayTotals.baslangic[day] || 0) + val;
        } else if (type === "bitis") {
          dayTotals.bitis[day] = (dayTotals.bitis[day] || 0) + val;
        }
      });

      // Satır toplamını yaz
      tr.find('td[data-type="row-total"]').text(
        AracTakip.formatNumber(rowTotal),
      );
      grandTotal += rowTotal;
    });

    // Günlük (Sütun bazlı) toplamları güncelle
    Object.keys(dayTotals.yapilan).forEach((day) => {
      table
        .find(`tfoot td[data-day="${day}"][data-type="col-yapilan"]`)
        .text(AracTakip.formatNumber(dayTotals.yapilan[day]) || "-");
      table
        .find(`tfoot td[data-day="${day}"][data-type="col-baslangic"]`)
        .text(AracTakip.formatNumber(dayTotals.baslangic[day]) || "-");
      table
        .find(`tfoot td[data-day="${day}"][data-type="col-bitis"]`)
        .text(AracTakip.formatNumber(dayTotals.bitis[day]) || "-");
    });

    // Genel toplamı güncelle
    $("#puantajGrandTotal").text(AracTakip.formatNumber(grandTotal));
  },

  kmKaydetChain: function (startRow) {
    const nextRows = startRow.nextAll(
      'tr.km-quick-row[data-needs-update="true"]',
    );
    if (nextRows.length > 0) {
      this.kmKaydetSequential(nextRows.toArray());
    }
  },

  kmKaydetSequential: function (rows) {
    if (rows.length === 0) return;

    const tr = $(rows.shift());
    const aracId = tr.data("arac-id");
    const date = tr.data("date");
    const kmId = tr.data("id");
    const baslangic = tr
      .find('.km-editable[data-type="baslangic"]')
      .text()
      .trim()
      .replace(/\D/g, "");
    const bitis = tr
      .find('.km-editable[data-type="bitis"]')
      .text()
      .trim()
      .replace(/\D/g, "");

    const bVal = parseInt(baslangic) || 0;
    const eVal = parseInt(bitis) || 0;

    tr.removeAttr("data-needs-update");
    tr.find('.km-editable[data-type="baslangic"]').removeClass("text-info");

    // Sadece mevcut kaydı olan satırları güncelle (yeni boş kayıt yaratma)
    if (!kmId && eVal <= 0) {
      // Kayıt yok ve bitiş de girilmemiş - sadece görsel güncelleme, atla
      this.kmKaydetSequential(rows);
      return;
    }

    // Eğer bVal ve eVal ikisi de 0 ise (ve ID varsa) bu da gereksiz bir update olabilir,
    // ancak kullanıcı belki temizlemek istemiştir. Yine de bitis 0 ise yapılan 0 gidecek.

    $.post(
      AracTakip.apiUrl,
      {
        action: "km-kaydet-inline",
        id: kmId || "",
        arac_id: aracId,
        tarih: date,
        baslangic_km: bVal,
        bitis_km: eVal,
      },
      (response) => {
        if (response.status === "success") {
          if (response.id)
            tr.attr("data-id", response.id).data("id", response.id);
          // Sıradakini kaydet
          this.kmKaydetSequential(rows);
        }
      },
    );
  },

  recalculateModalChain: function (startRow) {
    const tbody = startRow.closest("tbody");
    let lastBitis = 0;

    // Başlangıç değerini bul: Ya bu satırın başlangıcı ya da bir önceki satırın bitişi
    const prevTr = startRow.prev("tr.km-quick-row");
    if (prevTr.length) {
      lastBitis =
        parseInt(
          prevTr
            .find('.km-editable[data-type="bitis"]')
            .text()
            .replace(/\D/g, ""),
        ) || 0;
      if (lastBitis === 0) {
        lastBitis =
          parseInt(
            prevTr
              .find('.km-editable[data-type="baslangic"]')
              .text()
              .replace(/\D/g, ""),
          ) || 0;
      }
    }

    // Seçilen satırdan sonuna kadar tüm günleri tara
    let rowsToProcess = startRow.nextAll("tr.km-quick-row").addBack();

    rowsToProcess.each(function () {
      const tr = $(this);
      const baslangicTd = tr.find('.km-editable[data-type="baslangic"]');
      const bitisTd = tr.find('.km-editable[data-type="bitis"]');
      const yapilanTd = tr.find(".yapilan-km");

      let currentBaslangic =
        parseInt(baslangicTd.text().replace(/\D/g, "")) || 0;
      let currentBitis = parseInt(bitisTd.text().replace(/\D/g, "")) || 0;

      // Eğer bu satırın başlangıcı boşsa veya bir önceki bitişten farklıysa
      if (lastBitis > 0) {
        if (!tr.is(startRow)) {
          const oldBaslangic = baslangicTd.text().trim().replace(/\D/g, "");
          if (oldBaslangic != lastBitis) {
            baslangicTd
              .text(AracTakip.formatNumber(lastBitis))
              .addClass("text-info");
            currentBaslangic = lastBitis;

            // Sadece mevcut kaydı olanları veya kullanıcının bitiş girdiği yeni kayıtları işaretle
            const kmId = tr.data("id");
            if (kmId || currentBitis > 0) {
              tr.attr("data-needs-update", "true");
            }
          }
        }
      }

      // Arka plan tablosunu (arka plandakini) anlık güncelle
      const aracEncrypt = tr.data("arac-encrypt");
      const day = tr.data("day");
      if (aracEncrypt && day) {
        $(
          `#puantajTable td[data-arac-id="${aracEncrypt}"][data-day="${day}"][data-type="baslangic"]`,
        ).text(baslangicTd.text());
        $(
          `#puantajTable td[data-arac-id="${aracEncrypt}"][data-day="${day}"][data-type="bitis"]`,
        ).text(bitisTd.text());
        // Yapılan KM hesaplanacak ve aşağıda basılacak
      }

      const yapilan =
        currentBitis > 0
          ? currentBitis >= currentBaslangic
            ? currentBitis - currentBaslangic
            : "Hata"
          : 0;

      const formattedYapilan =
        yapilan === "Hata"
          ? "Hata"
          : yapilan > 0
            ? AracTakip.formatNumber(yapilan)
            : "-";

      if (yapilan === "Hata") {
        yapilanTd
          .text("Hata")
          .addClass("text-danger")
          .removeClass("text-primary");
      } else if (yapilan > 0) {
        yapilanTd
          .text(formattedYapilan)
          .addClass("text-primary")
          .removeClass("text-danger");
      } else {
        yapilanTd.text("-").removeClass("text-primary text-danger");
      }

      if (aracEncrypt && day) {
        $(
          `#puantajTable td[data-arac-id="${aracEncrypt}"][data-day="${day}"][data-type="yapilan"]`,
        )
          .text(formattedYapilan)
          .toggleClass("text-primary", yapilan > 0)
          .toggleClass("text-danger", yapilan === "Hata");
      }

      // Bir sonraki satır için bu satırın bitişini ayarla
      if (currentBitis > 0) {
        lastBitis = currentBitis;
      } else {
        // Eğer bitiş yoksa, başlangıç bir sonraki gün için referans olabilir
        lastBitis = currentBaslangic;
      }
    });

    // Genel toplamı güncelle
    let genelToplam = 0;
    tbody.find(".yapilan-km").each(function () {
      const val = parseInt($(this).text().replace(/\./g, "")) || 0;
      genelToplam += val;
    });
    tbody
      .closest("table")
      .find("tfoot .text-primary")
      .text(AracTakip.formatNumber(genelToplam) + " KM");
  },

  // =============================================
  // ARAÇ İŞLEMLERİ
  // =============================================
  aracKaydet: function () {
    const form = $("#aracForm");
    const formData = new FormData(form[0]);
    formData.append("action", "arac-kaydet");
    const yeniKayitOncesiId = form.find("input[name='id']").val() || "";

    const btn = $("#btnAracKaydet");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          const bitir = function () {
            Swal.fire({
              icon: "success",
              title: "Başarılı",
              text: response.message,
              timer: 1500,
              showConfirmButton: false,
            }).then(() => {
              $("#aracModal").modal("hide");
              location.reload();
            });
          };
          const yeniAracId = response.data && response.data.id ? response.data.id : 0;
          if (!yeniAracId || !AracTakip.aiRuhsatDosyasi || yeniAracId == yeniKayitOncesiId) {
            bitir();
            return;
          }
          const ruhsatData = new FormData();
          ruhsatData.append("action", "arac-ruhsat-yukle");
          ruhsatData.append("arac_id", yeniAracId);
          ruhsatData.append("ruhsat_dosyasi", AracTakip.aiRuhsatDosyasi);
          $.ajax({
            url: AracTakip.apiUrl,
            type: "POST",
            data: ruhsatData,
            processData: false,
            contentType: false,
            dataType: "json",
          }).done(function (res) {
            AracTakip.aiRuhsatDosyasi = null;
            if (res && res.status === "success") {
              bitir();
            } else {
              Swal.fire("Uyarı", "Araç kaydedildi ancak ruhsat görseli yüklenemedi: " + ((res && res.message) || "Bilinmeyen hata") + " Araç kartından tekrar yükleyebilirsiniz.", "warning").then(function () {
                $("#aracModal").modal("hide");
                location.reload();
              });
            }
          }).fail(function () {
            AracTakip.aiRuhsatDosyasi = null;
            Swal.fire("Uyarı", "Araç kaydedildi ancak ruhsat görseli yüklenemedi. Araç kartından tekrar yükleyebilirsiniz.", "warning").then(function () {
              $("#aracModal").modal("hide");
              location.reload();
            });
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  aiRuhsatDosyasi: null,

  ruhsatAiAnaliz: async function () {
    const input = $("#aracRuhsatAiDosya")[0];
    const sonuc = $("#aracRuhsatAiSonuc");
    const goster = function (html, cls) {
      sonuc.removeClass("d-none text-muted text-danger text-success text-warning").addClass(cls).html(html);
    };
    const kacir = function (metin) {
      return $("<div>").text(metin).html();
    };
    const file = input && input.files[0];
    if (!file) {
      goster("Önce ruhsat dosyasını seçiniz.", "text-warning");
      return;
    }
    if (file.size > 8 * 1024 * 1024) {
      goster("Dosya en fazla 8 MB olabilir.", "text-danger");
      return;
    }
    if (!window.AracRuhsatOcr || !window.AracRuhsatAyristirici) {
      goster("Yerel OCR bileşenleri yüklenemedi. Sayfayı yenileyip tekrar deneyiniz.", "text-danger");
      return;
    }

    const btn = $("#btnAracRuhsatAi");
    const original = btn.html();
    btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-2"></span>Okunuyor...');
    const ilerleme = function (yuzde, mesaj) {
      goster(
        '<div class="d-flex align-items-center gap-2"><span class="spinner-border spinner-border-sm"></span><span>' +
          kacir(mesaj) + " (%" + Math.round(yuzde) + ')</span></div><div class="progress mt-1" style="height:4px"><div class="progress-bar" style="width:' +
          Math.round(yuzde) + '%"></div></div>',
        "text-muted"
      );
    };
    ilerleme(2, "Hazırlanıyor");

    try {
      const parcalar = await window.AracRuhsatOcr.hamMetinler(file, ilerleme);
      const analiz = window.AracRuhsatAyristirici.analiz(parcalar);
      const etiketler = analiz.etiketler;
      const dolan = [];
      const kontrol = [];
      Object.keys(etiketler).forEach(function (alan) {
        const bilgi = analiz.alanlar[alan];
        if (!bilgi || !bilgi.deger) return;
        const el = $("#aracForm").find('[name="' + alan + '"]');
        if (!el.length) return;
        if (alan === "muayene_bitis_tarihi" && el[0]._flatpickr) {
          el[0]._flatpickr.setDate(bilgi.deger, true, "d.m.Y");
        } else {
          el.val(bilgi.deger).trigger("change");
        }
        const kutu = el.closest(".form-floating");
        kutu.addClass("arac-ai-doldu");
        setTimeout(function () { kutu.removeClass("arac-ai-doldu"); }, 1800);
        dolan.push(etiketler[alan]);
        if (alan === "sase_no" && !bilgi.dogrulandi) kontrol.push(etiketler[alan]);
        if (bilgi.aday_sayisi > 1) kontrol.push(etiketler[alan]);
      });

      if (!dolan.length) {
        goster("Ruhsattan okunabilen bilgi bulunamadı. Belgenin tamamı görünecek şekilde, düz ve net bir fotoğraf deneyiniz.", "text-warning");
        return;
      }
      AracTakip.aiRuhsatDosyasi = file;
      $("#aracAiPanel").addClass("arac-ai-dolu");
      $("#ruhsatYeniAracUyari")
        .removeClass("d-none text-muted")
        .addClass("text-success")
        .empty()
        .append('<i class="bx bx-check-circle me-1"></i>')
        .append($("<span></span>").text("Ruhsat görseli (" + file.name + ") araç kaydedilirken otomatik eklenecek."));
      const kalan = Object.keys(etiketler).filter(function (a) { return dolan.indexOf(etiketler[a]) === -1; }).map(function (a) { return etiketler[a]; });
      const kontrolListesi = kontrol.filter(function (a, i) { return kontrol.indexOf(a) === i; });
      goster(
        '<i class="bx bx-check-circle me-1"></i><b>' + dolan.length + " alan dolduruldu:</b> " + kacir(dolan.join(", ")) +
          (kalan.length ? '<br><span class="text-muted">Okunamayan, elle giriniz: ' + kacir(kalan.join(", ")) + ".</span>" : "") +
          (kontrolListesi.length ? '<br><span class="text-warning"><i class="bx bx-error-circle me-1"></i>Özellikle kontrol ediniz: ' + kacir(kontrolListesi.join(", ")) + ".</span>" : "") +
          '<br><span class="text-muted">OCR hata yapabilir; bilgileri ruhsatla karşılaştırıp Kaydet\'e basınız.</span>',
        "text-success"
      );
    } catch (hata) {
      console.error("Ruhsat OCR hatası:", hata);
      goster("Ruhsat okunamadı. Dosyayı kontrol edip tekrar deneyiniz.", "text-danger");
    } finally {
      btn.prop("disabled", false).html(original);
    }
  },

  aracDuzenle: function (id) {
    const self = this;
    $.post(this.apiUrl, { action: "arac-detay", id: id }, function (response) {
      if (response.status === "success") {
        const data = response.data;
        $("#aracModal")
          .find(".modal-title")
          .html('<i class="bx bx-edit me-2"></i>Araç Düzenle');
        $("#aracAiPanel").parent().addClass("d-none");

        // Form alanlarını doldur
        Object.keys(data).forEach(function (key) {
          const val = data[key];
          const inputs = $("#aracModal").find('[name="' + key + '"]');

          inputs.each(function () {
            const input = $(this);
            if (input.hasClass("flatpickr") && val) {
              let formattedDate = val;
              // Eğer veri yyyy-mm-dd formatındaysa dd.mm.yyyy'ye çevir
              if (val.includes("-") && !val.includes(".")) {
                const parts = val.split(" ")[0].split("-");
                if (parts.length === 3) {
                  formattedDate = `${parts[2]}.${parts[1]}.${parts[0]}`;
                }
              }

              // Önce input değerini ayarla (mask ve görüntü için)
              input.val(formattedDate);

              // Sonra varsa Flatpickr'ı güncelle
              if (this._flatpickr) {
                this._flatpickr.setDate(formattedDate, false);
              }
            } else if (input.is("select")) {
              input.val(val);
              if (input.hasClass("select2")) {
                input.trigger("change");
              }
            } else {
              input.val(val);
            }
          });
        });

        AracTakip.ruhsatAlaniniGuncelle(data);
        AracTakip.policeAlaniniGuncelle(data.id);

        $("#aracModal").modal("show");
      } else {
        Swal.fire("Hata", response.message, "error");
      }
    });
  },

  // =============================================
  // RUHSAT GÖRSELİ İŞLEMLERİ (Şifreli Saklama)
  // =============================================
  ruhsatAlaniniGuncelle: function (data) {
    const aracId = data.id || "";
    $("#aracForm input[name='id']").val(aracId);

    $("#ruhsatYeniAracUyari, #ruhsatMevcutAlani, #ruhsatYuklemeAlani, #btnRuhsatEkle").addClass("d-none");

    if (!aracId) {
      $("#ruhsatYeniAracUyari").removeClass("d-none");
      return;
    }

    if (data.ruhsat_var) {
      const boyutKb = data.ruhsat_boyutu ? Math.round(data.ruhsat_boyutu / 1024) : 0;
      const icon = data.ruhsat_mime_tipi === "application/pdf" ? "bx-file-blank" : "bx-image";
      const tarih = data.ruhsat_yukleme_tarihi
        ? new Date(String(data.ruhsat_yukleme_tarihi).replace(" ", "T")).toLocaleDateString("tr-TR")
        : new Date().toLocaleDateString("tr-TR");
      $("#ruhsatDosyaIkon").attr("class", "bx " + icon + " fs-5 text-primary me-1 align-middle");
      $("#ruhsatDosyaAdi").text(data.ruhsat_orijinal_ad || "Ruhsat Görseli");
      $("#ruhsatDosyaMeta").text(boyutKb + " KB");
      $("#ruhsatDosyaTarih").text(tarih);
      $("#btnRuhsatGoruntule").data("id", data.ruhsat_gorsel_id);
      $("#ruhsatMevcutAlani").removeClass("d-none");
    } else {
      $("#btnRuhsatEkle").removeClass("d-none");
    }
  },

  ruhsatYukle: function (aracId, file) {
    const formData = new FormData();
    formData.append("action", "arac-ruhsat-yukle");
    formData.append("arac_id", aracId);
    formData.append("ruhsat_dosyasi", file);

    const progress = $("#ruhsatUploadProgress");
    progress.removeClass("d-none").find(".progress-bar").css("width", "0%");

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      xhr: function () {
        const xhr = $.ajaxSettings.xhr();
        if (xhr.upload) {
          xhr.upload.addEventListener("progress", function (e) {
            if (e.lengthComputable) {
              const pct = Math.round((e.loaded / e.total) * 100);
              progress.find(".progress-bar").css("width", pct + "%");
            }
          });
        }
        return xhr;
      },
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          });
          AracTakip.ruhsatAlaniniGuncelle({
            id: aracId,
            ruhsat_var: true,
            ruhsat_orijinal_ad: response.data.ruhsat_orijinal_ad,
            ruhsat_mime_tipi: response.data.ruhsat_mime_tipi,
            ruhsat_boyutu: response.data.ruhsat_boyutu,
            ruhsat_gorsel_id: response.data.ruhsat_gorsel_id,
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Ruhsat yüklenirken bir hata oluştu.", "error");
      },
      complete: function () {
        progress.addClass("d-none");
        $("#ruhsatDosyaInput").val("");
      },
    });
  },

  ruhsatPaylas: async function (encId) {
    const btn = $("#btnRuhsatPaylas");
    if (!encId || btn.prop("disabled")) return;
    btn.prop("disabled", true);
    try {
      const yanit = await $.ajax({
        url: this.apiUrl,
        type: "POST",
        dataType: "json",
        data: { action: "arac-ruhsat-paylas", id: encId },
      });
      if (yanit.status !== "success") {
        Swal.fire("Hata", $("<i>").text(yanit.message || "Paylaşım bağlantısı oluşturulamadı.").html(), "error");
        return;
      }
      AracTakip.ruhsatPaylasPenceresi(encId, yanit.data);
    } catch (e) {
      Swal.fire("Hata", "Paylaşım bağlantısı oluşturulamadı.", "error");
    } finally {
      btn.prop("disabled", false);
    }
  },

  ruhsatPaylasPenceresi: function (encId, veri) {
    const mesaj = veri.plaka + " plakalı araç ruhsatı: " + veri.url;
    const konu = veri.plaka + " Araç Ruhsatı";
    const e = encodeURIComponent;
    const hedefler = [
      { ad: "WhatsApp", ikon: "bxl-whatsapp", sinif: "whatsapp", href: "https://wa.me/?text=" + e(mesaj) },
      { ad: "E-posta", ikon: "bx-envelope", sinif: "eposta", href: "mailto:?subject=" + e(konu) + "&body=" + e(mesaj) },
      { ad: "Gmail", ikon: "bxl-google", sinif: "gmail", href: "https://mail.google.com/mail/?view=cm&fs=1&su=" + e(konu) + "&body=" + e(mesaj) },
      { ad: "Telegram", ikon: "bxl-telegram", sinif: "telegram", href: "https://t.me/share/url?url=" + e(veri.url) + "&text=" + e(konu) },
      { ad: "İndir", ikon: "bx-download", sinif: "indir", indir: true },
    ];
    let kullanildi = false;
    let iptalIstendi = false;

    const iptalEt = function () {
      return $.post(AracTakip.apiUrl, { action: "arac-ruhsat-paylasim-iptal", id: veri.id }, null, "json");
    };

    const icerik = $('<div class="ruhsat-paylas"></div>');
    const liste = $('<div class="ruhsat-paylas-hedefler"></div>').appendTo(icerik);
    hedefler.forEach(function (h) {
      const oge = $("<a></a>", { class: "ruhsat-paylas-hedef", href: h.href || "#" });
      if (h.href && h.href.indexOf("https:") === 0) oge.attr({ target: "_blank", rel: "noopener noreferrer" });
      $("<span></span>", { class: "ruhsat-paylas-ikon " + h.sinif }).append($("<i></i>", { class: "bx " + h.ikon })).appendTo(oge);
      $("<span></span>").text(h.ad).appendTo(oge);
      oge.on("click", function (olay) {
        if (h.indir) {
          olay.preventDefault();
          AracTakip.ruhsatIndir(encId);
          return;
        }
        kullanildi = true;
      });
      liste.append(oge);
    });

    const kutu = $('<div class="ruhsat-paylas-baglanti"></div>').appendTo(icerik);
    const alan = $("<input>", { type: "text", readonly: true, "aria-label": "Paylaşım bağlantısı" }).val(veri.url).appendTo(kutu);
    const kopyala = $('<button type="button">Kopyala</button>').appendTo(kutu);
    alan.on("focus", function () { this.select(); }).on("copy", function () { kullanildi = true; });
    kopyala.on("click", async function () {
      let tamam = false;
      try {
        await navigator.clipboard.writeText(veri.url);
        tamam = true;
      } catch (hata) {
        alan[0].focus();
        alan[0].select();
        tamam = document.execCommand("copy");
      }
      if (tamam) kullanildi = true;
      kopyala.text(tamam ? "Kopyalandı" : "Ctrl+C ile kopyalayın");
      setTimeout(function () { kopyala.text("Kopyala"); }, 2000);
    });

    const not = $('<div class="ruhsat-paylas-not"></div>').appendTo(icerik);
    $("<span></span>").text("Bağlantıyı alan herkes belgeyi açabilir. Son geçerlilik: " + veri.bitis).appendTo(not);
    $('<button type="button">Bağlantıyı iptal et</button>').appendTo(not).on("click", async function () {
      const dugme = $(this).prop("disabled", true);
      try {
        const yanit = await iptalEt();
        if (yanit.status !== "success") throw new Error();
        iptalIstendi = true;
        Swal.fire("Bağlantı İptal Edildi", "Bu bağlantı artık açılamaz.", "success");
      } catch (hata) {
        dugme.prop("disabled", false).text("İptal edilemedi, tekrar deneyin");
      }
    });

    Swal.fire({
      title: "Paylaş",
      html: icerik[0],
      target: "#aracModal",
      width: 470,
      showConfirmButton: false,
      showCloseButton: true,
      customClass: { popup: "ruhsat-paylas-popup" },
      didClose: function () {
        if (!kullanildi && !iptalIstendi) iptalEt();
      },
    });
  },

  ruhsatIndir: async function (encId) {
    try {
      const yanit = await fetch(
        "views/arac-takip/ruhsat-goruntule.php?amac=paylas&id=" + encodeURIComponent(encId),
        { credentials: "same-origin" }
      );
      const blob = yanit.ok ? await yanit.blob() : null;
      if (!blob || !/^(application\/pdf|image\/)/.test(blob.type)) throw new Error();
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = $("#ruhsatDosyaAdi").text().trim() || "Ruhsat";
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(function () { URL.revokeObjectURL(url); }, 10000);
    } catch (e) {
      Swal.fire("Hata", "Ruhsat belgesi indirilemedi.", "error");
    }
  },

  ruhsatSil: function (aracId) {
    Swal.fire({
      title: "Emin misiniz?",
      text: "Ruhsat görseli kalıcı olarak silinecek.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "Vazgeç",
      confirmButtonColor: "#f46a6a",
    }).then((result) => {
      if (!result.isConfirmed) return;

      $.post(this.apiUrl, { action: "arac-ruhsat-sil", arac_id: aracId }, function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Silindi",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          });
          AracTakip.ruhsatAlaniniGuncelle({ id: aracId, ruhsat_var: false });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      });
    });
  },

  aracSil: function (id, plaka) {
    Swal.fire({
      title: "Emin misiniz?",
      html: `<b>${plaka}</b> plakalı aracı silmek istediğinize emin misiniz?<br><br>
             <textarea id="swal-input-aciklama" class="form-control" placeholder="Lütfen silme nedeni giriniz..." rows="3"></textarea>`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
      preConfirm: () => {
        const aciklama = document.getElementById('swal-input-aciklama').value.trim();
        if (!aciklama) {
          Swal.showValidationMessage('Silme işlemi için açıklama girmek zorunludur!');
          return false;
        }
        return aciklama;
      }
    }).then((result) => {
      if (result.isConfirmed) {
        $.post(
          this.apiUrl,
          { action: "arac-sil", id: id, aciklama: result.value },
          function (response) {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Silindi",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              }).then(() => location.reload());
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
        );
      }
    });
  },

  // =============================================
  // ZİMMET İŞLEMLERİ
  // =============================================
  zimmetVer: function () {
    const formData = new FormData($("#zimmetForm")[0]);
    formData.append("action", "zimmet-ver");

    const btn = $("#btnZimmetKaydet");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(() => {
            $("#zimmetModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  zimmetIade: function (zimmetId, plaka) {
    $("#iade_zimmet_id").val(zimmetId);
    $("#iade-arac-plaka").empty().append(`<span class="fw-bold text-dark">${plaka}</span> plakalı aracın iadesi`);
    $("#zimmetIadeForm")[0].reset();

    const today = new Date().toLocaleDateString("tr-TR");
    $("#iade_tarihi").val(today);

    // Initialize or re-init flatpickr
    if ($("#iade_tarihi").length > 0 && !$("#iade_tarihi")[0]._flatpickr) {
      $("#iade_tarihi").flatpickr({
        locale: "tr",
        dateFormat: "d.m.Y",
        allowInput: true,
      });
    }

    if ($("#iade_tarihi")[0] && $("#iade_tarihi")[0]._flatpickr) {
      $("#iade_tarihi")[0]._flatpickr.setDate(today);
    }

    $("#zimmetIadeModal").modal("show");
  },

  zimmetIadeKaydet: function () {
    const iadeKm = $("#iade_km").val();
    const iadeTarihi = $("#iade_tarihi").val();

    if (!iadeKm || iadeKm <= 0) {
      Swal.fire("Uyarı", "Lütfen geçerli bir iade KM giriniz.", "warning");
      return;
    }
    if (!iadeTarihi) {
      Swal.fire("Uyarı", "Lütfen iade tarihini giriniz.", "warning");
      return;
    }

    const formData = new FormData($("#zimmetIadeForm")[0]);
    formData.append("action", "zimmet-iade");

    const btn = $("#btnZimmetIadeKaydet");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> İşleniyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(() => {
            $("#zimmetIadeModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  aracIslemGecmisi: function (aracId, plaka) {
    const esc = (v) =>
      $("<div>").text(v === null || v === undefined || v === "" ? "-" : String(v)).html();
    const liste = $("#islemGecmisiListe");
    $("#islemGecmisiPlaka").text(plaka || "");
    $("#islemGecmisiEkleyen, #islemGecmisiGuncelleyen").text("-");
    $("#islemGecmisiEklemeTarihi, #islemGecmisiGuncellemeTarihi").text("");
    liste.html('<div class="text-center p-4 text-muted"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Yükleniyor...</div>');

    const modalEl = document.getElementById("aracIslemGecmisiModal");
    if (!modalEl) return;
    (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).show();

    const turRenk = {
      "Ekleme": "success", "Excel Ekleme": "success", "Güncelleme": "primary",
      "Excel Güncelleme": "primary", "Yeniden Aktifleştirme": "info", "Silme": "danger",
      "Zimmet Verme": "warning", "Zimmet İade": "secondary",
      "Ruhsat Yükleme": "info", "Ruhsat Silme": "danger",
    };

    $.post(this.apiUrl, { action: "arac-islem-gecmisi", arac_id: aracId }, (response) => {
      if (response.status !== "success") {
        liste.html(`<div class="alert alert-danger mb-0">${esc(response.message || "İşlem geçmişi alınamadı.")}</div>`);
        return;
      }
      const d = response.data || {};
      $("#islemGecmisiEkleyen").text(d.olusturan || "Kayıt tutulmamış");
      $("#islemGecmisiEklemeTarihi").text(d.olusturma_tarihi || "");
      $("#islemGecmisiGuncelleyen").text(d.guncelleyen || "-");
      $("#islemGecmisiGuncellemeTarihi").text(d.guncelleyen ? d.guncelleme_tarihi || "" : "");

      if (!d.loglar || d.loglar.length === 0) {
        liste.html('<div class="text-center p-4 text-muted"><i class="bx bx-info-circle me-1"></i>Bu araç için henüz işlem kaydı bulunmuyor. Kayıtlar bu özellik eklendikten sonraki işlemlerden itibaren tutulur.</div>');
        return;
      }

      let html = '<ul class="list-group list-group-flush">';
      d.loglar.forEach((l) => {
        const renk = turRenk[l.islem_turu] || "secondary";
        let farkHtml = "";
        if (l.degisiklikler && l.degisiklikler.length) {
          farkHtml = '<div class="table-responsive mt-2"><table class="table table-sm table-bordered mb-0 font-size-12"><thead class="table-light"><tr><th>Alan</th><th>Eski</th><th>Yeni</th></tr></thead><tbody>';
          l.degisiklikler.forEach((f) => {
            farkHtml += `<tr><td class="fw-semibold">${esc(f.alan)}</td><td class="text-danger">${esc(f.eski)}</td><td class="text-success">${esc(f.yeni)}</td></tr>`;
          });
          farkHtml += "</tbody></table></div>";
        }
        html += `<li class="list-group-item px-0">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div>
                <span class="badge bg-${renk}-subtle text-${renk} border border-${renk}-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">${esc(l.islem_turu)}</span>
                <span class="ms-2 fw-semibold"><i class="bx bx-user me-1 text-muted"></i>${esc(l.kullanici)}</span>
              </div>
              <span class="text-muted font-size-12 text-nowrap" title="IP: ${esc(l.ip)}"><i class="bx bx-time-five me-1"></i>${esc(l.tarih)}</span>
            </div>
            <div class="text-muted font-size-12 mt-1">${esc(l.aciklama)}</div>
            ${farkHtml}
          </li>`;
      });
      liste.html(html + "</ul>");
    }, "json").fail(() => {
      liste.html('<div class="alert alert-danger mb-0">İşlem geçmişi alınamadı.</div>');
    });
  },

  zimmetGaleriButonu: function (zimmetId, gruplar) {
    if (!gruplar || gruplar.length === 0) return '<span class="text-muted">-</span>';
    const dugmeler = gruplar.map((g) => {
      const iade = g.tur === "iade";
      const etiket = (iade ? "İade" : "Teslim") + (g.coklu ? " " + g.no : "");
      return `<button type="button" class="btn btn-sm btn-subtle-${iade ? "warning" : "primary"} py-0 px-2 font-size-11 fw-semibold text-nowrap zimmet-galeri-ac" data-id="${zimmetId}" data-grup="${g.anahtar}" title="${etiket} · ${g.tarih} · ${g.adet} resim"><i class="bx bx-images me-1"></i>${etiket} <span class="ms-1">${g.adet}</span></button>`;
    });
    return `<div class="d-inline-flex flex-column gap-1">${dugmeler.join("")}</div>`;
  },

  zimmetGaleriAc: function (zimmetId, grup, baslik) {
    if (typeof GLightbox === "undefined") {
      Swal.fire("Hata", "Galeri bileşeni yüklenemedi.", "error");
      return;
    }
    const modalEl = document.getElementById("zimmetGaleriModal");
    const grid = $("#zimmetGaleriGrid");
    $("#zimmetGaleriBaslik").text(baslik || "Zimmet Resimleri");
    grid.html('<div class="text-center text-muted p-4 w-100"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Yükleniyor...</div>');
    if (document.activeElement) document.activeElement.blur();
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    $.post(this.apiUrl, { action: "zimmet-foto-listele", zimmet_id: zimmetId }, (response) => {
      const liste = response.status === "success" ? (response.data || []).filter((f) => !grup || f.grup === grup) : [];
      if (liste.length === 0) {
        grid.html('<div class="text-center text-muted p-4 w-100">Bu kayıt için resim bulunmuyor.</div>');
        return;
      }
      const url = (f) => "views/arac-takip/zimmet-foto-goruntule.php?id=" + encodeURIComponent(f.id);
      const esc = (v) => $("<div>").text(v || "").html();
      let html = "";
      liste.forEach((f) => {
        if (f.is_pdf) {
          html += `<div class="col-4 col-md-3 col-lg-2"><a href="${url(f)}" target="_blank" class="d-flex flex-column align-items-center justify-content-center border rounded bg-light text-danger text-decoration-none ratio ratio-1x1" title="${esc(f.orijinal_ad)}"><span class="d-flex flex-column align-items-center justify-content-center"><i class="bx bxs-file-pdf fs-1"></i><small>PDF</small></span></a></div>`;
        } else {
          html += `<div class="col-4 col-md-3 col-lg-2"><a href="${url(f)}" class="zimmet-galeri-item d-block ratio ratio-1x1 border rounded overflow-hidden bg-light" data-type="image" data-gallery="zimmet-galeri" data-title="${f.foto_turu === "iade" ? "İade" : "Teslim"}" data-description="${esc(f.orijinal_ad)}"><img src="${url(f)}&thumb=1" loading="lazy" decoding="async" alt="" class="w-100 h-100" style="object-fit:cover;" onerror="this.style.visibility='hidden'"></a></div>`;
        }
      });
      grid.html(html);
      if (this._zimmetGaleri) this._zimmetGaleri.destroy();
      this._zimmetGaleri = GLightbox({ selector: ".zimmet-galeri-item", loop: true, touchNavigation: true, preload: false, zoomable: true });
    }, "json").fail(() => {
      grid.html('<div class="text-center text-danger p-4 w-100">Resimler alınamadı.</div>');
    });
  },

  zimmetGecmisi: function(aracId, plaka) {
    console.log("Arac Takip: Zimmet geçmişi isteniyor.", {aracId, plaka});
    $("#gecmisAracPlaka").text(plaka);
    $("#btnZimmetGecmisiExcel").attr("data-arac-id", aracId);
    const tbody = $("#zimmetGecmisiTableBody");
    tbody.html('<tr><td colspan="8" class="text-center p-4 text-muted"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Yükleniyor...</td></tr>');
    
    const modalEl = document.getElementById('zimmetGecmisiModal');
    if (modalEl) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const m = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            m.show();
        } else {
            $(modalEl).modal("show");
        }
    } else {
        console.error("Zimmet Geçmişi Modalı bulunamadı!");
        return;
    }

    $.post(this.apiUrl, { action: "zimmet-gecmisi", arac_id: aracId }, (response) => {
        if (response.status === "success") {
            let html = "";
            if (response.data && response.data.length > 0) {
                response.data.forEach((z, index) => {
                    const durumBadge = z.durum === "aktif" 
                        ? '<span class="badge bg-success">Aktif</span>' 
                        : '<span class="badge bg-secondary">İade Edildi</span>';
                    
                    const fotoHtml = this.zimmetGaleriButonu(z.id, z.foto_gruplari);

                    html += `<tr>
                        <td class="text-center">${index + 1}</td>
                        <td><strong>${z.personel_adi || 'Bilinmiyor'}</strong></td>
                        <td class="text-center">${z.zimmet_tarihi_fmt || '-'}</td>
                        <td class="text-center">${z.iade_tarihi_fmt || '-'}</td>
                        <td class="text-center fw-bold">${z.teslim_km ? this.formatNumber(z.teslim_km) + ' km' : '-'}</td>
                        <td class="text-center fw-bold">${z.iade_km ? this.formatNumber(z.iade_km) + ' km' : '-'}</td>
                        <td class="text-center">
                            <small class="d-block fw-bold">${z.olusturan_kullanici_adi || '-'}</small>
                            <small class="text-muted" style="font-size: 0.7rem;">${z.olusturma_tarihi_fmt || '-'}</small>
                        </td>
                        <td class="text-center">${fotoHtml}</td>
                        <td class="text-center">${durumBadge}</td>
                        <td class="text-center">
                            <button type="button" class="btn btn-xs btn-soft-primary arac-zimmet-duzenle" data-id="${z.id}" title="Düzenle / Fotoğraf Ekle">
                                <i class="bx bx-edit"></i> Düzenle
                            </button>
                        </td>
                    </tr>`;
                });
            } else {
                html = '<tr><td colspan="10" class="text-center text-muted p-4">Bu araca ait zimmet geçmişi bulunmamaktadır.</td></tr>';
            }
            tbody.html(html);
        } else {
            tbody.html(`<tr><td colspan="9" class="text-center text-danger p-4">Hata: ${response.message}</td></tr>`);
        }
    }).fail((xhr) => {
        console.error("API Hatası:", xhr);
        tbody.html('<tr><td colspan="9" class="text-center text-danger p-4">Sunucu hatası oluştu.</td></tr>');
    });
  },

  zimmetFotolariGoster: function (zimmetId) {
    const body = $("#zimmetFotoModalBody");
    body.html('<div class="text-center p-4 text-muted"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Yükleniyor...</div>');

    const modalEl = document.getElementById("zimmetFotoModal");
    const m = (typeof bootstrap !== "undefined" && bootstrap.Modal)
      ? (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl))
      : null;
    if (m) m.show(); else $(modalEl).modal("show");

    $.post(this.apiUrl, { action: "zimmet-foto-listele", zimmet_id: zimmetId }, (response) => {
      if (response.status !== "success") {
        body.html(`<div class="text-center text-danger p-4">${response.message || "Fotoğraflar yüklenemedi."}</div>`);
        return;
      }
      if (!response.data || response.data.length === 0) {
        body.html('<div class="text-center text-muted p-4">Bu zimmet için fotoğraf bulunmuyor.</div>');
        return;
      }

      const gruplar = { teslim: [], iade: [] };
      response.data.forEach((f) => (gruplar[f.foto_turu] || gruplar.teslim).push(f));

      let html = "";
      const bolum = (baslik, liste) => {
        if (liste.length === 0) return "";
        let cards = liste.map((f) => {
          const url = "views/arac-takip/zimmet-foto-goruntule.php?id=" + encodeURIComponent(f.id);
          const onizleme = f.is_pdf
            ? `<a href="${url}" target="_blank" class="d-flex align-items-center justify-content-center bg-light rounded" style="height:120px;"><i class="bx bxs-file-pdf text-danger" style="font-size:3rem;"></i></a>`
            : `<a href="${url}" target="_blank"><img src="${url}" class="img-fluid rounded" style="height:120px;width:100%;object-fit:cover;"></a>`;
          return `<div class="col-6 col-md-3 mb-3">
                    <div class="border rounded p-1 position-relative">
                      ${onizleme}
                      <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 m-1 py-0 px-1 zimmet-foto-sil" data-id="${f.id}" title="Sil"><i class="bx bx-x"></i></button>
                    </div>
                  </div>`;
        }).join("");
        return `<h6 class="fw-bold text-muted mb-2">${baslik}</h6><div class="row">${cards}</div>`;
      };

      html += bolum('<i class="bx bx-log-in-circle me-1"></i>Teslim Fotoğrafları', gruplar.teslim);
      html += bolum('<i class="bx bx-log-out-circle me-1 mt-2"></i>İade Fotoğrafları', gruplar.iade);
      body.html(html);
    }).fail(() => {
      body.html('<div class="text-center text-danger p-4">Sunucu hatası oluştu.</div>');
    });
  },

  zimmetFotoSil: function (fotoId, btnEl) {
    Swal.fire({
      title: "Emin misiniz?",
      text: "Fotoğraf kalıcı olarak silinecek.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "Vazgeç",
      confirmButtonColor: "#f46a6a",
    }).then((result) => {
      if (!result.isConfirmed) return;
      $.post(this.apiUrl, { action: "zimmet-foto-sil", id: fotoId }, (response) => {
        if (response.status === "success") {
          $(btnEl).closest(".col-6").remove();
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      });
    });
  },

  devirEsc: function (v) {
    return $("<div>").text(v === null || v === undefined ? "" : String(v)).html().replace(/"/g, "&quot;");
  },

  devirTarihPicker: function (selector, saatli) {
    const el = $(selector)[0];
    if (!el || typeof flatpickr === "undefined") return;
    if (el._flatpickr) el._flatpickr.destroy();
    flatpickr(el, {
      locale: "tr",
      allowInput: true,
      enableTime: !!saatli,
      time_24hr: true,
      dateFormat: saatli ? "d.m.Y H:i" : "d.m.Y",
    });
  },

  devirSimdi: function () {
    const d = new Date();
    const p = (n) => String(n).padStart(2, "0");
    return `${p(d.getDate())}.${p(d.getMonth() + 1)}.${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`;
  },

  devirPost: function (data, btn, onSuccess) {
    const originalText = btn ? btn.html() : "";
    if (btn) btn.html('<i class="bx bx-loader-alt bx-spin me-1"></i> İşleniyor...').prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: data,
      processData: !(data instanceof FormData),
      contentType: data instanceof FormData ? false : "application/x-www-form-urlencoded; charset=UTF-8",
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({ icon: "success", title: "Başarılı", text: response.message, timer: 1800, showConfirmButton: false });
          onSuccess && onSuccess(response);
        } else {
          Swal.fire("Hata", response.message || "İşlem tamamlanamadı.", "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        if (btn) btn.html(originalText).prop("disabled", false);
      },
    });
  },

  geciciTeslimHazirla: function (d, zimmetSecimli) {
    $("#geciciTeslimForm")[0].reset();
    $("#gecici_teslim_zimmet_id").val(d.id || "");
    $("#gecici-teslim-plaka").text(d.plaka ? `${d.plaka} plakalı araç` : "Teslim edilecek aracı seçin");
    $("#gecici-teslim-asil").text(d.asil || "-");
    $("#gecici-teslim-veren").text(d.kullanan || "-");
    $("#gecici-zimmet-sec-wrap").toggleClass("d-none", !zimmetSecimli);
    $("#gecici-teslim-bilgi").toggleClass("d-none", !!zimmetSecimli && !d.id);
    $("#btnGeciciTeslimKaydet").prop("disabled", !!zimmetSecimli && !d.id);

    const select = $("#gecici_teslim_alan_personel_id");
    const haric = [String(d.kullananId || ""), String(d.asilId || "")];
    select.find("option").each(function () {
      $(this).prop("disabled", haric.includes(String($(this).val())));
    });
    select.val(null).trigger("change");
  },

  geciciTeslimTarihleriniKur: function () {
    this.devirTarihPicker("#gecici_teslim_tarihi", true);
    this.devirTarihPicker("#gecici_planlanan_iade", false);
    $("#gecici_teslim_tarihi")[0]._flatpickr
      ? $("#gecici_teslim_tarihi")[0]._flatpickr.setDate(this.devirSimdi(), true, "d.m.Y H:i")
      : $("#gecici_teslim_tarihi").val(this.devirSimdi());
  },

  geciciTeslimAc: function (el) {
    this.geciciTeslimHazirla($(el).data(), false);
    this.geciciTeslimTarihleriniKur();
    $("#geciciTeslimModal").modal("show");
  },

  geciciYeniAc: function () {
    const self = this;
    $.post(this.apiUrl, { action: "zimmet-listesi" }, function (response) {
      if (response.status !== "success") {
        Swal.fire("Hata", response.message || "Zimmet listesi alınamadı.", "error");
        return;
      }
      self.geciciZimmetler = {};
      const secenekler = (response.data || [])
        .filter((z) => z.durum === "aktif")
        .map((z) => {
          self.geciciZimmetler[z.id] = z;
          const kullanan = z.gecici_devir_alan_adi || z.personel_adi;
          const bekleyen = z.bekleyen_talep_alan_adi ? " · onay bekliyor" : "";
          return `<option value="${z.id}">${self.devirEsc(z.plaka)} — ${self.devirEsc(kullanan)}${bekleyen}</option>`;
        });

      self.geciciTeslimHazirla({}, true);
      $("#gecici_zimmet_sec").html('<option value=""></option>' + secenekler.join("")).val(null).trigger("change");
      self.geciciTeslimTarihleriniKur();
      $("#geciciTeslimModal").modal("show");
    }, "json").fail(function () {
      Swal.fire("Hata", "Zimmet listesi alınamadı.", "error");
    });
  },

  geciciZimmetSecildi: function (zimmetId) {
    const z = (this.geciciZimmetler || {})[zimmetId];
    if (!z) {
      this.geciciTeslimHazirla({}, true);
      return;
    }
    const alanSecimi = $("#gecici_zimmet_sec").val();
    this.geciciTeslimHazirla({
      id: z.id,
      plaka: z.plaka,
      asil: z.personel_adi,
      kullanan: z.gecici_devir_alan_adi || z.personel_adi,
      kullananId: z.kullanan_personel_id,
      asilId: z.personel_id,
    }, true);
    $("#gecici_zimmet_sec").val(alanSecimi);
    $("#gecici-teslim-bilgi").removeClass("d-none");
  },

  geciciTeslimKaydet: function () {
    if (!$("#gecici_teslim_alan_personel_id").val()) {
      Swal.fire("Uyarı", "Teslim alacak personeli seçiniz.", "warning");
      return;
    }
    if (!$("#gecici_teslim_tarihi").val()) {
      Swal.fire("Uyarı", "Teslim tarihini giriniz.", "warning");
      return;
    }
    const formData = new FormData($("#geciciTeslimForm")[0]);
    formData.append("action", "zimmet-gecici-devir");
    this.devirPost(formData, $("#btnGeciciTeslimKaydet"), () => {
      $("#geciciTeslimModal").modal("hide");
      AracTakip.devirListeleriniYenile();
    });
  },

  geciciIadeAc: function (el) {
    const d = $(el).data();
    $("#geciciTeslimIadeForm")[0].reset();
    $("#gecici_iade_devir_id").val(d.devirId);
    $("#gecici-iade-bilgi").text(`${d.plaka || ""} · ${d.kullanan || "-"} → ${d.asil || "-"}`);
    $("#gecici_iade_km").attr("min", d.km || 0);

    this.devirTarihPicker("#gecici_iade_tarihi", true);
    $("#gecici_iade_tarihi")[0]._flatpickr
      ? $("#gecici_iade_tarihi")[0]._flatpickr.setDate(this.devirSimdi(), true, "d.m.Y H:i")
      : $("#gecici_iade_tarihi").val(this.devirSimdi());

    $("#geciciTeslimIadeModal").modal("show");
  },

  geciciIadeKaydet: function () {
    if (!$("#gecici_iade_tarihi").val()) {
      Swal.fire("Uyarı", "Geri alma tarihini giriniz.", "warning");
      return;
    }
    const formData = new FormData($("#geciciTeslimIadeForm")[0]);
    formData.append("action", "zimmet-gecici-devir-iade");
    this.devirPost(formData, $("#btnGeciciTeslimIadeKaydet"), () => {
      $("#geciciTeslimIadeModal").modal("hide");
      AracTakip.devirListeleriniYenile();
    });
  },

  geciciTeslimIptal: function (devirId, zimmetId) {
    Swal.fire({
      title: "Geçici teslimi iptal et",
      text: "Bekleyen talep ya da hatalı girilen kayıt iptal edilir. Kayıt silinmez, iptal olarak işaretlenir.",
      input: "text",
      inputPlaceholder: "İptal gerekçesi",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "İptal Et",
      cancelButtonText: "Vazgeç",
      confirmButtonColor: "#f46a6a",
      inputValidator: (v) => (!v || !v.trim() ? "İptal gerekçesi zorunludur." : undefined),
    }).then((r) => {
      if (!r.isConfirmed) return;
      this.devirPost({ action: "zimmet-gecici-devir-iptal", devir_id: devirId, iptal_notu: r.value }, null, () => {
        AracTakip.devirListeleriniYenile();
        if ($("#zimmetDevirGecmisiModal").hasClass("show")) AracTakip.zimmetDevirGecmisi(zimmetId);
      });
    });
  },

  zimmetDevirGecmisi: function (zimmetId) {
    const self = this;
    const tbody = $("#zimmetDevirGecmisiBody");
    tbody.html('<tr><td colspan="11" class="text-center p-4 text-muted"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Yükleniyor...</td></tr>');
    $("#devirGecmisiPlaka, #devirGecmisiAsil").text("");

    const modalEl = document.getElementById("zimmetDevirGecmisiModal");
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    $.post(this.apiUrl, { action: "zimmet-devir-gecmisi", zimmet_id: zimmetId }, function (response) {
      if (response.status !== "success") {
        tbody.html(`<tr><td colspan="11" class="text-center p-4 text-danger">${self.devirEsc(response.message || "Kayıtlar alınamadı.")}</td></tr>`);
        return;
      }
      const d = response.data;
      $("#devirGecmisiPlaka").text(d.plaka);
      $("#devirGecmisiAsil").text(`Asıl zimmet sahibi: ${d.asil_personel_adi} · Zimmet tarihi: ${d.zimmet_tarihi}`);

      if (!d.hareketler.length) {
        tbody.html('<tr><td colspan="11" class="text-center p-4 text-muted">Bu zimmet için personeller arası teslim hareketi bulunmuyor.</td></tr>');
        return;
      }

      const durumlar = self.devirDurumRozetleri;
      const e = (v) => (v === null || v === undefined || v === "" ? "-" : self.devirEsc(v));

      tbody.html(d.hareketler.map((h) => {
        const notlar = [h.aciklama, h.iade_notu, h.red_nedeni].filter(Boolean).map((n) => self.devirEsc(n)).join("<br>") || "-";
        const islem = h.durum === "aktif" || h.durum === "beklemede"
          ? `<button type="button" class="btn btn-sm btn-soft-danger zimmet-gecici-iptal" data-devir-id="${h.id}" data-zimmet-id="${zimmetId}" title="Hatalı kaydı iptal et"><i class="bx bx-x"></i></button>`
          : "";
        return `<tr class="${h.durum === "iptal" ? "text-decoration-line-through text-muted" : ""}">
            <td>${e(h.veren_personel_adi)}</td>
            <td class="fw-semibold">${e(h.alan_personel_adi)}</td>
            <td class="text-center">${e(h.teslim_tarihi)}</td>
            <td class="text-center">${e(h.planlanan_iade_tarihi)}</td>
            <td class="text-center">${e(h.iade_tarihi)}</td>
            <td class="text-center">${e(h.teslim_km)}</td>
            <td class="text-center">${e(h.iade_km)}</td>
            <td class="small text-wrap" style="min-width:180px">${notlar}</td>
            <td class="text-center small">${e(h.olusturan)}<br><span class="text-muted">${e(h.olusturma_tarihi)}</span></td>
            <td class="text-center">${durumlar[h.durum] || e(h.durum)}</td>
            <td class="text-center">${islem}</td>
          </tr>`;
      }).join(""));
    }).fail(function () {
      tbody.html('<tr><td colspan="11" class="text-center p-4 text-danger">Kayıtlar alınamadı.</td></tr>');
    });
  },

  devirDurumRozetleri: {
    beklemede: '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Onay Bekliyor</span>',
    aktif: '<span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Teslimde</span>',
    iade_edildi: '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Geri Alındı</span>',
    tamamlandi: '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Asıl Sahibe Döndü</span>',
    reddedildi: '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Reddedildi</span>',
    iptal: '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">İptal</span>',
  },

  geciciDurumFiltre: "",
  geciciVeri: [],

  devirListeleriniYenile: function () {
    if ($("#zimmetContent").hasClass("active")) this.zimmetListesiYukle();
    if ($("#geciciContent").hasClass("active")) this.geciciListesiYukle();
  },

  geciciListesiYukle: function () {
    const self = this;
    const tbody = $("#geciciTableBody");
    if ($.fn.DataTable.isDataTable("#geciciTable")) {
      $("#geciciTable").DataTable().clear().destroy();
    }
    self.showLoading(tbody);

    $.post(this.apiUrl, { action: "zimmet-gecici-teslim-listesi" }, function (response) {
      if (response.status !== "success") {
        tbody.html(`<tr><td colspan="11" class="text-center text-danger py-4">${self.devirEsc(response.message || "Kayıtlar alınamadı.")}</td></tr>`);
        return;
      }
      self.geciciVeri = response.data || [];
      const ozet = response.ozet || {};
      $("#geciciDurumFiltre [data-ozet]").each(function () {
        $(this).text(ozet[$(this).data("ozet")] || 0);
      });
      const bekleyen = parseInt(ozet.beklemede || 0, 10);
      $("#geciciBekleyenSayi").text(bekleyen);
      self.geciciTabloCiz();
    }).fail(function () {
      tbody.html('<tr><td colspan="11" class="text-center text-danger py-4">Kayıtlar alınamadı.</td></tr>');
    });
  },

  geciciTabloCiz: function () {
    const self = this;
    const e = (v) => (v === null || v === undefined || v === "" ? "-" : self.devirEsc(v));
    const gruplar = { kapanan: ["iade_edildi", "tamamlandi"], iptal_red: ["reddedildi", "iptal"] };
    const f = self.geciciDurumFiltre;
    const satirlar = self.geciciVeri.filter((h) => !f || (gruplar[f] ? gruplar[f].includes(h.durum) : h.durum === f));

    if ($.fn.DataTable.isDataTable("#geciciTable")) {
      $("#geciciTable").DataTable().clear().destroy();
    }

    const html = satirlar.map((h, i) => {
      const tarih = h.durum === "beklemede" || h.durum === "reddedildi"
        ? `<span class="text-muted small">Talep:</span> ${e(h.talep_tarihi)}`
        : e(h.teslim_tarihi);
      const km = [h.teslim_km, h.iade_km].some((v) => v !== null && v !== "")
        ? `${e(h.teslim_km)} → ${e(h.iade_km)}` : "-";
      const not = [h.aciklama, h.iade_notu, h.red_nedeni].filter(Boolean).map((n) => self.devirEsc(n)).join(" | ");
      const menu = [];
      if (h.durum === "aktif") {
        menu.push(`<li><a class="dropdown-item text-warning zimmet-gecici-geri-al" href="javascript:void(0);" data-devir-id="${h.id}" data-plaka="${self.devirEsc(h.plaka)}" data-kullanan="${self.devirEsc(h.alan_personel_adi)}" data-asil="${self.devirEsc(h.asil_personel_adi)}" data-km="${h.teslim_km || ""}"><i class="bx bx-undo me-2"></i> Asıl Sahibe Geri Al</a></li>`);
      }
      if (h.durum === "aktif" || h.durum === "beklemede") {
        menu.push(`<li><a class="dropdown-item text-danger zimmet-gecici-iptal" href="javascript:void(0);" data-devir-id="${h.id}" data-zimmet-id="${h.zimmet_id}"><i class="bx bx-x-circle me-2"></i> ${h.durum === "beklemede" ? "Talebi İptal Et" : "Kaydı İptal Et"}</a></li>`);
      }
      menu.push(`<li><a class="dropdown-item text-secondary zimmet-devir-gecmisi" href="javascript:void(0);" data-id="${h.zimmet_id}"><i class="bx bx-list-ul me-2"></i> Teslim Hareketleri</a></li>`);

      return `<tr title="${not}">
          <td class="text-center">${i + 1}</td>
          <td><strong>${e(h.plaka)}</strong><br><small class="text-muted">${e(h.marka_model)}</small></td>
          <td>${e(h.asil_personel_adi)}</td>
          <td>${e(h.veren_personel_adi)}</td>
          <td class="fw-semibold">${e(h.alan_personel_adi)}</td>
          <td>${tarih}${h.planlanan_iade_tarihi ? `<br><small class="text-muted">Planlanan: ${e(h.planlanan_iade_tarihi)}</small>` : ""}</td>
          <td>${e(h.iade_tarihi)}</td>
          <td class="text-center small">${km}</td>
          <td class="text-center">${h.kaynak === "pwa" ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 font-size-11">Personel</span>' : '<span class="badge bg-light text-muted border rounded-pill px-2 py-1 font-size-11">Yönetim</span>'}</td>
          <td class="text-center">${self.devirDurumRozetleri[h.durum] || e(h.durum)}</td>
          <td class="text-center">
            <div class="dropdown">
              <button class="btn btn-soft-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bx bx-dots-vertical-rounded"></i></button>
              <ul class="dropdown-menu dropdown-menu-end">${menu.join("")}</ul>
            </div>
          </td>
        </tr>`;
    }).join("");

    $("#geciciTableBody").html(html);
    self.initDataTable("#geciciTable");
  },

  zimmetListesiYukle: function () {
    const self = this;
    if ($.fn.DataTable.isDataTable("#zimmetTable")) {
      $("#zimmetTable").DataTable().clear().destroy();
    }
    const tbody = $("#zimmetTableBody");
    self.showLoading(tbody);

    $.post(this.apiUrl, { action: "zimmet-listesi" }, function (response) {
      if (response.status === "success") {
        let html = "";
        if (response.data && response.data.length > 0) {
          response.data.forEach(function (z, index) {
            const durumBadge =
              z.durum === "aktif"
                ? '<span class="badge bg-success">Aktif</span>'
                : '<span class="badge bg-secondary">İade Edildi</span>';

            html += `<tr data-created-by="${z.olusturan_kullanici_adi || ''}" data-created-at="${self.formatDateTime(z.olusturma_tarihi) || ''}">
                            <td class="text-center">${index + 1}</td>
                            <td><strong>${z.plaka}</strong><br><small class="text-muted">${z.marka || ""} ${z.model || ""}</small></td>
                            <td>${z.personel_adi}${z.gecici_devir_id ? `<br><span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill font-size-11 mt-1" title="Geçici teslim: ${self.devirEsc(z.gecici_devir_teslim_tarihi)}${z.gecici_devir_planlanan_iade ? ' · Planlanan geri alma: ' + self.devirEsc(z.gecici_devir_planlanan_iade) : ''}"><i class="bx bx-transfer-alt me-1"></i>Şu an: ${self.devirEsc(z.gecici_devir_alan_adi)}</span>` : ''}${z.bekleyen_talep_alan_adi ? `<br><span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill font-size-11 mt-1"><i class="bx bx-time-five me-1"></i>Onay bekliyor: ${self.devirEsc(z.bekleyen_talep_alan_adi)}</span>` : ''}</td>
                            <td>${self.formatDate(z.zimmet_tarihi)}</td>
                            <td>${z.iade_tarihi ? self.formatDate(z.iade_tarihi) : "-"}</td>
                            <td class="text-center">${durumBadge}</td>
                            <td class="text-center">
                                <div class="dropdown">
                                    <button class="btn btn-soft-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bx bx-dots-vertical-rounded"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <a class="dropdown-item text-primary arac-zimmet-duzenle" href="javascript:void(0);" data-id="${z.id}">
                                                <i class="bx bx-edit me-2"></i> Düzenle
                                            </a>
                                        </li>
                                        ${z.durum === "aktif" ? `
                                            <li>
                                                <a class="dropdown-item text-warning zimmet-iade" href="javascript:void(0);" data-id="${z.id}" data-plaka="${z.plaka}">
                                                    <i class="bx bx-undo me-2"></i> İade Al
                                                </a>
                                            </li>
                                        ` : ''}
                                        ${z.durum === "aktif" ? `
                                            <li>
                                                <a class="dropdown-item text-info zimmet-gecici-teslim" href="javascript:void(0);" data-id="${z.id}" data-plaka="${self.devirEsc(z.plaka)}" data-asil="${self.devirEsc(z.personel_adi)}" data-kullanan="${self.devirEsc(z.gecici_devir_alan_adi || z.personel_adi)}" data-kullanan-id="${z.kullanan_personel_id || ''}" data-asil-id="${z.personel_id || ''}">
                                                    <i class="bx bx-transfer-alt me-2"></i> ${z.gecici_devir_id ? 'Başka Personele Geçici Teslim' : 'Geçici Teslim Et'}
                                                </a>
                                            </li>
                                        ` : ''}
                                        ${z.gecici_devir_id ? `
                                            <li>
                                                <a class="dropdown-item text-warning zimmet-gecici-geri-al" href="javascript:void(0);" data-devir-id="${z.gecici_devir_id}" data-plaka="${self.devirEsc(z.plaka)}" data-kullanan="${self.devirEsc(z.gecici_devir_alan_adi)}" data-asil="${self.devirEsc(z.personel_adi)}" data-km="${z.gecici_devir_teslim_km || ''}">
                                                    <i class="bx bx-undo me-2"></i> Geçici Teslimi Geri Al
                                                </a>
                                            </li>
                                        ` : ''}
                                        <li>
                                            <a class="dropdown-item text-secondary zimmet-devir-gecmisi" href="javascript:void(0);" data-id="${z.id}">
                                                <i class="bx bx-list-ul me-2"></i> Teslim Hareketleri
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-primary zimmet-form-yazdir" href="javascript:void(0);" data-id="${z.id}">
                                                <i class="bx bx-printer me-2"></i> Zimmet Formu Yazdır
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-info arac-zimmet-gecmisi" href="javascript:void(0);" data-id="${z.arac_id}" data-plaka="${z.plaka}">
                                                <i class="bx bx-history me-2"></i> Zimmet Geçmişi
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>`;
          });
        }
        tbody.html(html);
        self.initDataTable("#zimmetTable");
      } else {
        const colCount =
          $("#zimmetTable").find("thead tr:first th").length || 7;
        let tds = `<td>-</td><td>${response.message || "Veri yükleniyor..."}</td>`;
        for (let i = 2; i < colCount; i++) tds += "<td></td>";
        tbody.html(`<tr>${tds}</tr>`);
      }
    }).fail(function (xhr) {
      const colCount = $("#zimmetTable").find("thead tr:first th").length || 7;
      let tds = `<td>-</td><td>Hata: ${xhr.statusText}</td>`;
      for (let i = 2; i < colCount; i++) tds += "<td></td>";
      tbody.html(`<tr>${tds}</tr>`);
    });
  },

  // =============================================
  // YAKIT KAYDI İŞLEMLERİ
  // =============================================
  yakitKaydet: function () {
    const formData = new FormData($("#yakitForm")[0]);
    formData.append("action", "yakit-kaydet");

    const btn = $("#btnYakitKaydet");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(() => {
            $("#yakitModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  yakitSil: function (id) {
    Swal.fire({
      title: "Emin misiniz?",
      html: `Bu yakıt kaydını silmek istediğinize emin misiniz?<br><br>
             <textarea id="swal-input-aciklama" class="form-control" placeholder="Lütfen silme nedeni giriniz..." rows="3"></textarea>`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
      preConfirm: () => {
        const aciklama = document.getElementById('swal-input-aciklama').value.trim();
        if (!aciklama) {
          Swal.showValidationMessage('Silme işlemi için açıklama girmek zorunludur!');
          return false;
        }
        return aciklama;
      }
    }).then((result) => {
      if (result.isConfirmed) {
        $.post(
          this.apiUrl,
          { action: "yakit-sil", id: id, aciklama: result.value },
          function (response) {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Silindi",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              }).then(() => location.reload());
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
        );
      }
    });
  },
  yakitTopluSil: function () {
    const self = this;
    const selectedIds = [];
    $(".yakit-checkbox:checked").each(function () {
      selectedIds.push($(this).val());
    });

    if (selectedIds.length === 0) {
      Swal.fire("Uyarı", "Lütfen silinecek en az bir yakıt kaydı seçin.", "warning");
      return;
    }

    Swal.fire({
      title: "Toplu Silme Onayı",
      html: `Seçilen <strong>${selectedIds.length}</strong> adet yakıt kaydını silmek istediğinize emin misiniz?<br><br>
             <textarea id="swal-input-toplu-aciklama" class="form-control" placeholder="Lütfen silme nedeni giriniz..." rows="3"></textarea>`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Hepsini Sil",
      cancelButtonText: "İptal",
      preConfirm: () => {
        const aciklama = document.getElementById("swal-input-toplu-aciklama").value.trim();
        if (!aciklama) {
          Swal.showValidationMessage("Silme işlemi için açıklama girmek zorunludur!");
          return false;
        }
        return aciklama;
      }
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: "Siliniyor...",
          text: "Kayıtlar siliniyor, lütfen bekleyin.",
          allowOutsideClick: false,
          didOpen: () => {
            Swal.showLoading();
          }
        });

        $.post(
          self.apiUrl,
          { action: "yakit-toplu-sil", ids: selectedIds, aciklama: result.value },
          function (response) {
            if (response.status === "success") {
              Swal.fire("Başarılı", response.message, "success");
              $("#checkAllYakit").prop("checked", false);
              $("#btnYakitTopluSil").hide();
              const baslangic = $("#yakit-filtre-baslangic").val();
              const bitis = $("#yakit-filtre-bitis").val();
              const aracId = $("#yakit-filtre-arac").val();
              const departman = $("#yakit-filtre-departman").val();
              const personelId = $("#yakit-filtre-personel").val();
              self.yakitListesiYukle(aracId, baslangic, bitis, departman, personelId);
            } else {
              Swal.fire("Hata", response.message || "Silme işlemi başarısız oldu.", "error");
            }
          }
        ).fail(function () {
          Swal.fire("Hata", "Sunucu ile iletişim kurulurken bir hata oluştu.", "error");
        });
      }
    });
  },

  yakitListesiYukle: function (aracId = null, baslangic = null, bitis = null, departman = null, personelId = null) {
    const self = this;
    if ($.fn.DataTable.isDataTable("#yakitTable")) {
      $("#yakitTable").DataTable().clear().destroy();
    }
    const tbody = $("#yakitTableBody");
    self.showLoading(tbody);
    $("#checkAllYakit").prop("checked", false);
    $("#btnYakitTopluSil").hide();

    const data = { action: "yakit-listesi" };
    if (aracId) data.arac_id = aracId;
    if (baslangic) data.baslangic = baslangic;
    if (bitis) data.bitis = bitis;
    if (departman) data.departman = departman;
    if (personelId) data.personel_id = personelId;

    $.post(this.apiUrl, data, function (response) {
      if (response.status === "success") {
        let html = "";
        if (response.data && response.data.length > 0) {
          response.data.forEach(function (y, index) {
            html += `<tr data-litre="${parseFloat(y.yakit_miktari) || 0}" data-tutar="${parseFloat(y.toplam_tutar) || 0}" data-created-by="${y.olusturan_kullanici_adi || ''}" data-created-at="${self.formatDateTime(y.olusturma_tarihi) || ''}">
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input yakit-checkbox" value="${y.id}">
                            </td>
                            <td class="text-center">${index + 1}</td>
                            <td><strong>${y.plaka}</strong></td>
                            <td><small>${y.zimmetli_personel || '<span class="text-muted">Boşta</span>'}</small></td>
                            <td>${self.formatDate(y.tarih)}</td>
                            <td><small class="text-muted">${self.formatDateTime(y.olusturma_tarihi)}</small></td>
                            <td class="text-end"><a href="arac-puantaj?arac_id=${y.arac_id}" class="text-primary fw-bold" title="Puantajda Görüntüle">${self.formatNumber(y.km)} km</a></td>
                            <td class="text-end">${self.formatNumber(y.yakit_miktari)} L</td>
                            <td class="text-end">${self.formatMoney(y.birim_fiyat)}</td>
                            <td class="text-end">${self.formatMoney(y.brut_tutar)}</td>
                            <td class="text-end">${self.formatNumber(y.iskonto)}%</td>
                            <td class="text-end">${self.formatMoney(y.toplam_tutar)}</td>
                            <td>${y.istasyon || "-"}</td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button class="btn btn-primary yakit-duzenle" data-id="${y.id}" title="Düzenle"><i class="bx bx-edit"></i></button>
                                    <button class="btn btn-danger yakit-sil" data-id="${y.id}" title="Sil"><i class="bx bx-trash"></i></button>
                                </div>
                            </td>
                        </tr>`;
          });
        }
        tbody.html(html);
        self.initDataTable("#yakitTable");

        // Genel arama ve kolon filtreleri tabloyu her yeniden çizdiğinde
        // özet kartlarını ekranda kalan kayıtlar üzerinden güncelle.
        $("#yakitTable")
          .off("draw.dt.yakitSummary")
          .on("draw.dt.yakitSummary", function () {
            self.updateYakitSummaryCards();
          });
        self.updateYakitSummaryCards();
      } else {
        const colCount = $("#yakitTable").find("thead tr:first th").length || 14;
        let tds = `<td>-</td><td>${response.message || "Veri yükleniyor..."}</td>`;
        for (let i = 2; i < colCount; i++) tds += "<td></td>";
        tbody.html(`<tr>${tds}</tr>`);
      }
    }).fail(function (xhr) {
      const colCount = $("#yakitTable").find("thead tr:first th").length || 14;
      let tds = `<td>-</td><td>Hata: ${xhr.statusText}</td>`;
      for (let i = 2; i < colCount; i++) tds += "<td></td>";
      tbody.html(`<tr>${tds}</tr>`);
    });
  },

  // =============================================
  // KM KAYDI İŞLEMLERİ
  // =============================================
  kmKaydet: function () {
    const baslangic = parseInt($("#kmForm #baslangic_km").val()) || 0;
    const bitis = parseInt($("#kmForm #bitis_km").val()) || 0;

    if (bitis < baslangic) {
      Swal.fire({
        icon: "warning",
        title: "Hata",
        text: "Bitiş KM, başlangıç KM'den küçük olamaz.",
      });
      return;
    }

    const formData = new FormData($("#kmForm")[0]);
    formData.append("action", "km-kaydet");

    const btn = $("#btnKmKaydet");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(() => {
            $("#kmModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  kmSil: function (id, fromPuantaj = false) {
    Swal.fire({
      title: "Emin misiniz?",
      html: `Bu KM kaydını silmek istediğinize emin misiniz?<br><br>
             <textarea id="swal-input-aciklama" class="form-control" placeholder="Lütfen silme nedeni giriniz..." rows="3"></textarea>`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
      preConfirm: () => {
        const aciklama = document.getElementById('swal-input-aciklama').value.trim();
        if (!aciklama) {
          Swal.showValidationMessage('Silme işlemi için açıklama girmek zorunludur!');
          return false;
        }
        return aciklama;
      }
    }).then((result) => {
      if (result.isConfirmed) {
        $.post(this.apiUrl, { action: "km-sil", id: id, aciklama: result.value }, function (response) {
          if (response.status === "success") {
            Swal.fire({
              icon: "success",
              title: "Silindi",
              text: response.message,
              timer: 1500,
              showConfirmButton: false,
            }).then(() => {
              if (fromPuantaj && typeof window.loadReport === 'function') {
                window.loadReport();
              } else {
                location.reload();
              }
            });
          } else {
            Swal.fire("Hata", response.message, "error");
          }
        });
      }
    });
  },

  kmListesiYukle: function (aracId = null, baslangic = null, bitis = null, departman = null) {
    const self = this;
    if ($.fn.DataTable.isDataTable("#kmTable")) {
      $("#kmTable").DataTable().clear().destroy();
    }
    const tbody = $("#kmTableBody");
    self.showLoading(tbody);

    const data = { action: "km-listesi" };
    if (aracId) data.arac_id = aracId;
    if (baslangic) data.baslangic = baslangic;
    if (bitis) data.bitis = bitis;
    if (departman) data.departman = departman;

    $.post(this.apiUrl, data, function (response) {
      if (response.status === "success") {
        let html = "";
        if (response.data && response.data.length > 0) {
          response.data.forEach(function (k, index) {
            let yapilanKm = parseFloat(k.yapilan_km) || 0;
            if (yapilanKm < 0) yapilanKm = 0;

            html += `<tr data-km="${yapilanKm}" data-created-by="${k.olusturan_kullanici_adi || ''}" data-created-at="${self.formatDateTime(k.olusturma_tarihi) || ''}">
                            <td class="text-center">${index + 1}</td>
                            <td><strong>${k.plaka}</strong></td>
                            <td><small>${k.zimmetli_personel || '<span class="text-muted">Boşta</span>'}</small></td>
                            <td>${self.formatDate(k.tarih)}</td>
                            <td class="text-end">
                                <div class="d-flex flex-column align-items-end">
                                    <a href="arac-puantaj?arac_id=${k.arac_id}" class="text-primary fw-bold" title="Puantajda Görüntüle">${self.formatNumber(k.baslangic_km)} km</a>
                                    ${k.sabah_personel ? `<span class="badge bg-light text-dark border p-1 mt-1" style="font-size: 0.65rem;"><i class='bx bx-sun me-1'></i>${k.sabah_personel}</span>` : ''}
                                </div>
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-column align-items-end">
                                    <a href="arac-puantaj?arac_id=${k.arac_id}" class="text-primary fw-bold" title="Puantajda Görüntüle">${self.formatNumber(k.bitis_km)} km</a>
                                    ${k.aksam_personel ? `<span class="badge bg-light text-dark border p-1 mt-1" style="font-size: 0.65rem;"><i class='bx bx-moon me-1'></i>${k.aksam_personel}</span>` : ''}
                                </div>
                            </td>
                            <td class="text-end fw-bold ${yapilanKm > 0 ? 'text-success' : 'text-muted'}">${self.formatNumber(yapilanKm)} km</td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <button class="btn btn-primary km-duzenle" data-id="${k.id}" title="Düzenle"><i class="bx bx-edit"></i></button>
                                    <button class="btn btn-danger km-sil" data-id="${k.id}" title="Sil"><i class="bx bx-trash"></i></button>
                                </div>
                            </td>
                        </tr>`;
          });
        }
        tbody.html(html);
        self.initDataTable("#kmTable");

        // DataTables draw eventine özet kart hesaplama fonksiyonunu bağla
        $("#kmTable").off("draw.dt_summary").on("draw.dt_summary", function () {
          self.updateKmSummaryCards();
        });
        self.updateKmSummaryCards();
      } else {
        const colCount = $("#kmTable").find("thead tr:first th").length || 7;
        let tds = `<td>-</td><td>${response.message || "Veri yükleniyor..."}</td>`;
        for (let i = 2; i < colCount; i++) tds += "<td></td>";
        tbody.html(`<tr>${tds}</tr>`);
      }
    }).fail(function (xhr) {
      const colCount = $("#kmTable").find("thead tr:first th").length || 7;
      let tds = `<td>-</td><td>Hata: ${xhr.statusText}</td>`;
      for (let i = 2; i < colCount; i++) tds += "<td></td>";
      tbody.html(`<tr>${tds}</tr>`);
    });
  },

  openKmModalWithData: function (aracId, date) {
    this.resetKmModal();

    // Tarih formatını dd.mm.yyyy -> yyyy-mm-dd dönüştür (eğer nokta içeriyorsa)
    let dbDate = date;
    if (date.includes(".")) {
      const parts = date.split(".");
      if (parts.length === 3) {
        dbDate = `${parts[2]}-${parts[1]}-${parts[0]}`;
      }
    }

    $("#kmModal #arac_id").val(aracId).trigger("change");
    $("#kmModal #tarih").val(dbDate);

    $("#kmModal").modal("show");

    // Focus on bitis_km after modal is shown
    $("#kmModal").one("shown.bs.modal", function () {
      setTimeout(() => {
        $("#kmModal #bitis_km").focus();
      }, 300);
    });
  },

  // =============================================
  // RAPORLAR
  // =============================================
  aylikRaporYukle: function () {
    const self = this;
    const yil = $("#raporYil").val() || new Date().getFullYear();
    const ay = $("#raporAy").val() || new Date().getMonth() + 1;
    const aracId = $("#raporArac").val() || "";

    const container = $("#raporContent");
    self.showLoading(container);

    $.post(
      this.apiUrl,
      {
        action: "aylik-rapor",
        yil: yil,
        ay: ay,
        arac_id: aracId,
      },
      function (response) {
        if (response.status === "success") {
          const data = response.data;
          let html = "";

          // Genel Özet Kartları
          html += `<div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-primary text-white">
                            <div class="card-body text-center">
                                <h4 class="mb-1">${self.formatNumber(data.genel_km?.toplam_km || 0)} km</h4>
                                <small>Toplam KM</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-success text-white">
                            <div class="card-body text-center">
                                <h4 class="mb-1">${self.formatNumber(data.genel_yakit?.toplam_litre || 0)} L</h4>
                                <small>Toplam Yakıt</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-warning text-white">
                            <div class="card-body text-center">
                                <h4 class="mb-1">${self.formatMoney(data.genel_yakit?.toplam_tutar || 0)}</h4>
                                <small>Toplam Maliyet</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-info text-white">
                            <div class="card-body text-center">
                                <h4 class="mb-1">${self.formatMoney(data.genel_yakit?.ortalama_birim_fiyat || 0)}</h4>
                                <small>Ort. Birim Fiyat</small>
                            </div>
                        </div>
                    </div>
                </div>`;

          // Araç Bazlı Tablo
          html += `<div class="table-responsive">
                    <table id="raporTable" class="table table-bordered table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Plaka</th>
                                <th>Marka/Model</th>
                                <th class="text-end">Toplam KM</th>
                                <th class="text-end">Toplam Yakıt (L)</th>
                                <th class="text-end">Toplam Maliyet</th>
                                <th class="text-end">Ort. Tüketim (L/100km)</th>
                            </tr>
                        </thead>
                        <tbody>`;

          if (data.yakit_ozet && data.yakit_ozet.length > 0) {
            data.yakit_ozet.forEach(function (item) {
              html += `<tr>
                            <td><strong>${item.plaka}</strong></td>
                            <td>${item.marka || ""} ${item.model || ""}</td>
                            <td class="text-end">${self.formatNumber(item.toplam_km)} km</td>
                            <td class="text-end">${self.formatNumber(item.toplam_litre)} L</td>
                            <td class="text-end">${self.formatMoney(item.toplam_tutar)}</td>
                            <td class="text-end">${item.ortalama_tuketim || 0} L/100km</td>
                        </tr>`;
            });
          }

          html += "</tbody></table></div>";
          container.html(html);
          self.initDataTable("#raporTable");
        }
      }
    );
  },

  getYakitPersonelleri: function (departman = null) {
    const self = this;
    const personelSelect = $("#yakit-filtre-personel");
    if (!personelSelect.length) return;

    $.post(this.apiUrl, { action: "get-yakit-personelleri", departman: departman }, function (response) {
      if (response.status === "success") {
        const currentVal = personelSelect.val();
        personelSelect.empty().append('<option value="">Tüm Personeller</option>');
        response.data.forEach(function (p) {
          personelSelect.append(`<option value="${p.id}">${p.adi_soyadi}</option>`);
        });
        if (currentVal && personelSelect.find(`option[value="${currentVal}"]`).length) {
          personelSelect.val(currentVal);
        }
        personelSelect.trigger("change.select2");
      }
    });
  },

  initListContextMenu: function () {
    const contextMenu = $("#arac-context-menu");
    if (!contextMenu.length) return;

    $(document).on("contextmenu", "#aracTable tbody tr, #zimmetTable tbody tr, #geciciTable tbody tr, #servisTable tbody tr", function (e) {
      // Input veya textarea üzerinde sağ tıklandığında engelleme
      if ($(e.target).is("input, textarea, select")) return;

      e.preventDefault();
      
      const tr = $(this);
      const dropdownMenu = tr.find(".dropdown-menu");
      if (dropdownMenu.length === 0) return;

      // Aktif satır vurgusu
      $(".context-menu-active").removeClass("context-menu-active");
      tr.addClass("context-menu-active");

      const x = e.clientX;
      const y = e.clientY;
      const menuItems = $("#context-menu-items");
      
      // Dropdown içindeki menü elemanlarını kopyala
      menuItems.empty();
      
      // Plaka bilgisini al
      let plaka = tr.find("strong").first().text();
      if (!plaka) {
          plaka = tr.find("td:nth-child(2) strong").text();
      }
      $("#context-arac-plaka").text(plaka || "Seçili Araç");

      // Ekleyen kullanıcı bilgisi
      const createdBy = tr.attr("data-created-by") || tr.data("created-by") || "";
      const createdAt = tr.attr("data-created-at") || tr.data("created-at") || "";
      const userInfoEl = $("#context-arac-user-info");
      const userTextEl = $("#context-arac-user-text");

      if (createdBy) {
          let text = `Ekleyen: <strong class="text-dark">${createdBy}</strong>`;
          if (createdAt) text += ` <span class="text-muted ms-1 font-size-10">(${createdAt})</span>`;
          userTextEl.html(text);
          userInfoEl.removeClass("d-none");
      } else {
          userInfoEl.addClass("d-none");
      }

      dropdownMenu.find("li").each(function() {
          const li = $(this);
          const originalA = li.find("a");
          
          if (originalA.length > 0) {
              const clonedA = originalA.clone();
              clonedA.addClass("context-link");
              menuItems.append(clonedA);
          } else if (li.find("hr").length > 0) {
              menuItems.append('<div class="dropdown-divider"></div>');
          }
      });

      // Menü konumlandırma ve gösterim
      contextMenu.show();
      
      const menuWidth = contextMenu.outerWidth();
      const menuHeight = contextMenu.outerHeight();
      const windowWidth = $(window).width();
      const windowHeight = $(window).height();

      let left = x;
      let top = y;

      if (x + menuWidth > windowWidth) left = x - menuWidth;
      if (y + menuHeight > windowHeight) top = y - menuHeight;

      contextMenu.css({
          left: left + "px",
          top: top + "px"
      });
    });

    // Menü dışına tıklandığında kapat
    $(document).on("mousedown", function (e) {
      if (!$(e.target).closest("#arac-context-menu").length) {
          contextMenu.hide();
          $(".context-menu-active").removeClass("context-menu-active");
      }
    });

    // Context link tıklandığında menüyü kapat
    $(document).on("click", ".context-link", function() {
      contextMenu.hide();
      $(".context-menu-active").removeClass("context-menu-active");
    });
  },

  // =============================================
  // PUANTAJ CONTEXT MENU
  // =============================================
  initPuantajContextMenu: function () {
    const menu = $("#kmContextMenu");
    if (!menu.length) return;

    // Body'ye taşı (Konumlandırma sorunlarını önlemek için)
    menu.appendTo("body");

    $(document).on("contextmenu", ".km-ctx-target", function (e) {
      const td = $(this);
      const kmId = td.attr("data-km-id");
      const aracId = td.attr("data-arac-id");

      if (!kmId) return;

      e.preventDefault();
      e.stopPropagation();

      $(".km-cell-active").removeClass("km-cell-active");
      td.addClass("km-cell-active");

      menu.data("km-id", kmId);
      menu.data("arac-id", aracId);

      let posX = e.clientX;
      let posY = e.clientY;

      const menuWidth = menu.outerWidth();
      const menuHeight = menu.outerHeight();
      const winWidth = $(window).width();
      const winHeight = $(window).height();

      if (posX + menuWidth > winWidth) posX -= menuWidth;
      if (posY + menuHeight > winHeight) posY -= menuHeight;

      menu.css({
        display: "block",
        left: posX,
        top: posY,
      });

      // Dışarı tıklayınca kapat
      $(document).one("mousedown", function (de) {
        if (!$(de.target).closest("#kmContextMenu").length) {
          menu.hide();
          td.removeClass("km-cell-active");
        }
      });
    });

    // Düzenle
    $("#ctxKmDuzenle").on("click", function () {
      const aracId = menu.data("arac-id");
      if (!aracId) return;

      const year = $('select[name="year"]').val();
      const month = $('select[name="month"]').val();

      $("#aracOzelPuantajContent").html(
        '<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">Puantaj detayları yükleniyor...</p></div>',
      );
      $("#aracOzelPuantajModal").modal("show");

      $.get(
        AracTakip.apiUrl,
        {
          action: "get-arac-ozel-puantaj",
          id: aracId,
          month: month,
          year: year,
        },
        function (html) {
          $("#aracOzelPuantajContent").html(html);
        },
      );
      menu.hide();
    });

    // Sil
    $("#ctxKmSil").on("click", function () {
      const kmId = menu.data("km-id");
      if (kmId) {
        AracTakip.kmSil(kmId, true);
      }
      menu.hide();
    });
  },

  // =============================================
  // EXCEL İŞLEMLERİ
  // =============================================
  yakitExcelYukle: function () {
    const formData = new FormData($("#excelUploadForm")[0]);
    formData.append("action", "yakit-excel-yukle");

    const btn = $("#btnExcelYukle");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Yükleniyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          let msg = response.message;

          if (response.updatedDetails && response.updatedDetails.length > 0) {
            msg += `<br><br><details><summary class="text-primary fw-bold" style="cursor:pointer;">Güncellenen Kayıtlar (${response.updatedDetails.length})</summary>
            <ul class="text-start small mt-2 mb-0" style="max-height: 150px; overflow-y: auto;">`;
            response.updatedDetails.forEach(d => msg += `<li>${d}</li>`);
            msg += `</ul></details>`;
          }

          if (response.addedDetails && response.addedDetails.length > 0) {
            msg += `<br><details><summary class="text-success fw-bold" style="cursor:pointer;">Yeni Eklenen Kayıtlar (${response.addedDetails.length})</summary>
            <ul class="text-start small mt-2 mb-0" style="max-height: 150px; overflow-y: auto;">`;
            response.addedDetails.forEach(d => msg += `<li>${d}</li>`);
            msg += `</ul></details>`;
          }

          if (response.errors && response.errors.length > 0) {
            msg += "<br><br><strong>Hatalar:</strong><ul class='text-start small text-danger' style='max-height: 150px; overflow-y: auto;'>";
            response.errors.forEach(function (e) {
              msg += "<li>" + e + "</li>";
            });
            msg += "</ul>";
          }

          Swal.fire({
            icon: "success",
            title: "İşlem Tamamlandı",
            html: msg,
            width: '600px',
            confirmButtonText: "Tamam",
          }).then(() => {
            $("#excelModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  yakitDuzenle: function (id) {
    const self = this;
    $.post(this.apiUrl, { action: "yakit-detay", id: id }, function (response) {
      if (response.status === "success") {
        const data = response.data;
        $("#yakitModal")
          .find(".modal-title")
          .html('<i class="bx bx-edit me-2"></i>Yakıt Kaydı Düzenle');

        // Form alanlarını doldur
        Object.keys(data).forEach(function (key) {
          const input = $("#yakitModal").find('[name="' + key + '"]');
          if (input.length) {
            if (input.hasClass("flatpickr") && data[key]) {
              console.log(data[key]);
              // Flatpickr tarih formatı
              if (input[0]._flatpickr) {
                input[0]._flatpickr.setDate(data[key]);
              } else {
                input.val(self.formatDate(data[key]));
              }
            } else if (input.is("select")) {
              input.val(data[key]).trigger("change");
            } else {
              input.val(data[key]);
            }
          }
        });

        $("#yakitModal").modal("show");
      } else {
        Swal.fire("Hata", response.message, "error");
      }
    });
  },

  kmDuzenle: function (id) {
    const self = this;
    $.post(this.apiUrl, { action: "km-detay", id: id }, function (response) {
      if (response.status === "success") {
        const data = response.data;
        $("#kmModal")
          .find(".modal-title")
          .html('<i class="bx bx-edit me-2"></i>KM Kaydı Düzenle');

        // Form alanlarını doldur
        Object.keys(data).forEach(function (key) {
          const input = $("#kmModal").find('[name="' + key + '"]');
          if (input.length) {
            if (input.hasClass("flatpickr") && data[key]) {
              // Flatpickr tarih formatı
              if (input[0]._flatpickr) {
                input[0]._flatpickr.setDate(data[key]);
              } else {
                input.val(self.formatDate(data[key]));
              }
            } else if (input.is("select")) {
              input.val(data[key]).trigger("change");
            } else {
              input.val(data[key]);
            }
          }
        });

        $("#kmModal").modal("show");
      } else {
        Swal.fire("Hata", response.message, "error");
      }
    });
  },

  // =============================================
  // ARAÇ EXCEL YÜKLEME
  // =============================================
  aracExcelYukle: function () {
    const formData = new FormData($("#aracExcelUploadForm")[0]);
    formData.append("action", "arac-excel-yukle");

    const btn = $("#btnAracExcelYukle");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Yükleniyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          let msg = response.message;
          if (response.errors && response.errors.length > 0) {
            msg += "<br><br><strong>Hatalar:</strong><ul>";
            response.errors.forEach(function (e) {
              msg += "<li>" + e + "</li>";
            });
            msg += "</ul>";
          }
          Swal.fire({
            icon: "success",
            title: "İşlem Tamamlandı",
            html: msg,
            confirmButtonText: "Tamam",
          }).then(() => {
            $("#aracExcelModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  // =============================================
  // SERVİS İŞLEMLERİ
  // =============================================
  servisKaydet: function () {
    const form = $("#servisForm");
    const iadeTarihi = $("#servisForm [name='iade_tarihi']").val();
    const ikamePlaka = $("#servisForm [name='ikame_plaka']").val();
    const ikameIadeKm = $("#servisForm [name='ikame_iade_km']").val();

    if (iadeTarihi && ikamePlaka && !ikameIadeKm) {
      Swal.fire({
        icon: "warning",
        title: "Eksik Bilgi",
        text: "İkame araç iade KM bilgisini girmelisiniz.",
      }).then(() => {
        $("#servis-ikame-tab").tab("show");
        setTimeout(() => {
          $("#servisForm [name='ikame_iade_km']").focus();
        }, 200);
      });
      return;
    }

    const confirmed = $("#servisForm").data("ikame-confirmed");

    if (!ikamePlaka && !confirmed) {
      Swal.fire({
        title: "İkame Araç",
        text: "İkame araç kaydı yapılacak mı?",
        icon: "question",
        showCancelButton: true,
        confirmButtonText: "Evet",
        cancelButtonText: "Hayır",
        confirmButtonColor: "#3085d6",
        cancelButtonColor: "#6c757d",
      }).then((result) => {
        if (result.isConfirmed) {
          $("#servis-ikame-tab").tab("show");
          setTimeout(() => {
            $("#servisForm [name='ikame_plaka']").focus();
          }, 200);
        } else {
          $("#servisForm").data("ikame-confirmed", true);
          this.servisKaydet();
        }
      });
      return;
    }

    const ikameId = $("#servisForm [name='ikame_arac_id']").val();
    const formData = new FormData(form[0]);
    formData.append("action", "servis-kaydet");

    const btn = $("#btnServisKaydet");
    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Kaydediliyor...')
      .prop("disabled", true);

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: function (response) {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(() => {
            $("#servisModal").modal("hide");
            AracTakip.servisListesiYukle();
          });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir hata oluştu.", "error");
      },
      complete: function () {
        btn.html(originalText).prop("disabled", false);
      },
    });
  },

  servisDuzenle: function (id, showCikisTab = false) {
    const self = this;
    $.post(
      this.apiUrl,
      { action: "servis-detay", id: id },
      function (response) {
        if (response.status === "success") {
          const data = response.data;
          $("#servisModal")
            .find(".modal-title")
            .html('<i class="bx bx-edit me-2"></i>Servis Kaydı Düzenle');

          // Form alanlarını doldur
          Object.keys(data).forEach(function (key) {
            const input = $("#servisModal").find('[name="' + key + '"]');
            if (input.length) {
              if (input.hasClass("flatpickr") && data[key]) {

                const dateVal = data[key];
                if (input[0]._flatpickr) {
                  // Eğer tarih dmY (dd.mm.yyyy) ise parçala, değilse direkt setDate
                  if (dateVal.includes(".")) {
                    const parts = dateVal.split(".");
                    if (parts.length === 3) {
                      const date = new Date(parts[2], parts[1] - 1, parts[0]);
                      input[0]._flatpickr.setDate(date);
                    }
                  } else {
                    input[0]._flatpickr.setDate(dateVal);
                  }
                } else {
                  input.val(dateVal);
                }
              } else if (input.is("select")) {
                input.val(data[key]).trigger("change");
              } else {
                input.val(data[key]);
              }
            }

          });

          $("#servisModal").modal("show");
          if (showCikisTab) {
            setTimeout(() => {
              $('#servis-cikis-tab').tab('show');
            }, 100);
          } else {
            setTimeout(() => {
              $('#servis-giris-tab').tab('show');
            }, 100);
          }
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
    );
  },

  servisSil: function (id) {
    Swal.fire({
      title: "Emin misiniz?",
      html: `Bu servis kaydını silmek istediğinize emin misiniz?<br><br>
             <textarea id="swal-input-aciklama" class="form-control" placeholder="Lütfen silme nedeni giriniz..." rows="3"></textarea>`,
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#d33",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
      preConfirm: () => {
        const aciklama = document.getElementById('swal-input-aciklama').value.trim();
        if (!aciklama) {
          Swal.showValidationMessage('Silme işlemi için açıklama girmek zorunludur!');
          return false;
        }
        return aciklama;
      }
    }).then((result) => {
      if (result.isConfirmed) {
        $.post(
          this.apiUrl,
          { action: "servis-sil", id: id, aciklama: result.value },
          function (response) {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Silindi",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              }).then(() => AracTakip.servisListesiYukle());
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
        );
      }
    });
  },

  servisListesiYukle: function (aracId = null, baslangic = null, bitis = null) {
    const self = this;
    if ($.fn.DataTable.isDataTable("#servisTable")) {
      $("#servisTable").DataTable().clear().destroy();
    }
    const tbody = $("#servisTableBody");
    self.showLoading(tbody);

    const data = { action: "servis-listesi" };
    if (aracId) data.arac_id = aracId;
    if (baslangic) data.baslangic = baslangic;
    if (bitis) data.bitis = bitis;

    $.post(this.apiUrl, data, function (response) {
      if (response.status === "success") {
        let html = "";
        if (response.data && response.data.length > 0) {
          response.data.forEach(function (s, index) {
            const sJson = JSON.stringify(s).replace(/"/g, '&quot;');
            
            let ikameBadgeClass = "bg-warning text-dark";
            let ikameTitle = "İkame Detayları";
            if (s.ikame_iade_tarihi) {
                ikameBadgeClass = "bg-success-subtle text-success";
                ikameTitle = "İkame İade Edildi (Detaylar için tıkla)";
            }
            
            const ikameInfo = s.ikame_plaka ? `<span class="badge ${ikameBadgeClass} ikame-detay-btn" style="cursor:pointer;" data-json="${sJson}" title="${ikameTitle}"><i class="bx bx-transfer me-1"></i>${s.ikame_plaka}</span>` : '<span class="text-muted">-</span>';

            const actionButtons = `
                <div class="dropdown">
                    <a href="javascript:void(0);" class="text-muted" data-bs-toggle="dropdown" aria-expanded="false" style="padding: 0.5rem; display: inline-block; line-height: 1;">
                        <i class="bx bx-dots-vertical-rounded" style="font-size: 1.4rem;"></i>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0" style="min-width: 160px; border-radius: 8px;">
                        ${!s.iade_tarihi ? `<li><a class="dropdown-item servis-duzenle-cikis text-success fw-bold py-2" href="#" data-id="${s.id}"><i class="bx bx-log-out-circle me-1" style="font-size: 1.1rem; vertical-align: middle;"></i> Servis Çıkış Kaydı</a></li><li><hr class="dropdown-divider my-1"></li>` : ''}
                        <li><a class="dropdown-item servis-duzenle text-warning py-2" href="#" data-id="${s.id}"><i class="bx bx-edit me-1" style="font-size: 1.1rem; vertical-align: middle;"></i> Düzenle</a></li>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li><a class="dropdown-item servis-sil text-danger py-2" href="#" data-id="${s.id}"><i class="bx bx-trash me-1" style="font-size: 1.1rem; vertical-align: middle;"></i> Sil</a></li>
                    </ul>
                </div>
            `;

            html += `<tr data-tutar="${parseFloat(s.tutar) || 0}" data-durum="${s.iade_tarihi ? 'tamamlandi' : 'devam'}" data-created-by="${s.olusturan_kullanici_adi || ''}" data-created-at="${self.formatDateTime(s.olusturma_tarihi) || ''}">
                            <td class="text-center">${index + 1}</td>
                            <td><strong>${s.plaka || "-"}</strong><br><small>${s.marka || ""} ${s.model || ""}</small></td>
                            <td>${self.formatDate(s.servis_tarihi)}</td>
                            <td>${s.iade_tarihi ? self.formatDate(s.iade_tarihi) : "-"}</td>
                            <td class="text-end">${self.formatNumber(s.giris_km)} km</td>
                            <td class="text-end">${self.formatNumber(s.cikis_km)} km</td>
                            <td class="text-truncate" style="max-width: 200px;" title="${s.servis_nedeni}">${s.servis_nedeni || "-"}</td>
                            <td class="text-truncate" style="max-width: 150px;" title="${s.yapilan_islemler || ""}">${s.yapilan_islemler || "-"}</td>
                            <td class="text-center">${ikameInfo}</td>
                            <td class="text-center">
                                ${actionButtons}
                            </td>
                        </tr>`;
          });
        } else {
          const colCount = $("#servisTable").find("thead tr:first th").length || 9;
          let tds =
            '<td class="text-center py-4 text-muted">-</td><td class="py-4 text-muted">Kayıt bulunamadı.</td>';
          for (let i = 2; i < colCount; i++) tds += "<td></td>";
          html = `<tr>${tds}</tr>`;
        }
        tbody.html(html);
        self.initDataTable("#servisTable");

        // DataTables draw eventine özet kart hesaplama fonksiyonunu bağla
        $("#servisTable").off("draw.dt_summary").on("draw.dt_summary", function () {
          self.updateServisSummaryCards();
        });
        self.updateServisSummaryCards();
      } else {
        const colCount =
          $("#servisTable").find("thead tr:first th").length || 7;
        let tds = `<td>-</td><td>${response.message || "Veri yükleniyor..."}</td>`;
        for (let i = 2; i < colCount; i++) tds += "<td></td>";
        tbody.html(`<tr>${tds}</tr>`);
      }
    }).fail(function (xhr) {
      const colCount = $("#servisTable").find("thead tr:first th").length || 7;
      let tds = `<td>-</td><td>Hata: ${xhr.statusText}</td>`;
      for (let i = 2; i < colCount; i++) tds += "<td></td>";
      tbody.html(`<tr>${tds}</tr>`);
    });
  },

  // =============================================
  // KM ONAY İŞLEMLERİ
  // =============================================
  kmOnayla: function (id, aracId, km, plaka, tur, tarih) {
    const now = new Date();
    const currentHour = now.getHours();
    const todayStr = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');

    if (tarih === todayStr && tur === 'aksam' && currentHour < 13) {
        Swal.fire({
            icon: 'warning',
            title: 'Onay Engellendi',
            text: 'Bugün için henüz akşam KM onayı yapılamaz. Lütfen saat 13:00\'dan sonra tekrar deneyiniz.',
            confirmButtonText: 'Tamam'
        });
        return;
    }

    const turText = tur === 'sabah' ? '<span class="text-warning">SABAH (Başlangıç)</span>' : '<span class="text-info">AKŞAM (Bitiş)</span>';
    Swal.fire({
      title: "Kilometre Onayı",
      html: `<b>${plaka}</b> plakalı aracın bildirilen ${turText} <b>${km} KM</b> değerini onaylıyor musunuz?<br><br><small class="text-muted">Bu işlem aracın güncel KM değerini güncelleyecektir.</small>`,
      icon: "question",
      showCancelButton: true,
      confirmButtonColor: "#34c38f",
      cancelButtonColor: "#f46a6a",
      confirmButtonText: "Evet, Onayla",
      cancelButtonText: "Vazgeç",
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: "İşlem Yapılıyor",
          text: "Lütfen bekleyiniz...",
          allowOutsideClick: false,
          didOpen: () => {
            Swal.showLoading();
          }
        });

        $.post(
          this.apiUrl,
          { action: "km-onay-ver", id: id },
          (response) => {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Onaylandı",
                text: response.message,
                timer: 1500,
                showConfirmButton: false,
              }).then(() => location.reload());
            } else {
              Swal.fire("Hata", response.message, "error").then(() => {
                  if (response.message && response.message.indexOf("Sayfa yenileniyor") !== -1) {
                      location.reload();
                  }
              });
            }
          },
        ).fail(() => {
          Swal.fire("Hata", "Sunucu hatası oluştu. Lütfen tekrar deneyiniz.", "error");
        });
      }
    });
  },

  kmTopluOnayla: function (ids) {
    if (!ids || ids.length === 0) return;

    Swal.fire({
      title: "Toplu KM Onayı",
      html: `Seçilen <b>${ids.length}</b> adet KM bildirimini onaylamak istediğinize emin misiniz?`,
      icon: "question",
      showCancelButton: true,
      confirmButtonColor: "#34c38f",
      cancelButtonColor: "#f46a6a",
      confirmButtonText: "Evet, Hepsini Onayla",
      cancelButtonText: "Vazgeç",
    }).then((result) => {
      if (result.isConfirmed) {
        Swal.fire({
          title: "İşlem Yapılıyor",
          text: "Lütfen bekleyiniz...",
          allowOutsideClick: false,
          didOpen: () => {
            Swal.showLoading();
          }
        });

        $.post(
          this.apiUrl,
          { action: "km-onay-toplu-onayla", ids: ids },
          (response) => {
            if (response.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Başarılı",
                text: response.message,
                timer: 2000,
                showConfirmButton: false,
              }).then(() => location.reload());
            } else {
              Swal.fire("Hata", response.message, "error");
            }
          },
        ).fail(() => {
          Swal.fire("Hata", "Sunucu hatası oluştu. Lütfen tekrar deneyiniz.", "error");
        });
      }
    });
  },

  kmReddet: function (id) {
    $("#kmRedForm")[0].reset();
    $("#red_bildirim_id").val(id);
    $("#kmRedModal").modal("show");
  },

  kmRedKaydet: function () {
    const formData = new FormData($("#kmRedForm")[0]);
    const btn = $("#btnKmReddetSubmit");
    const originalText = btn.html();

    btn.html('<i class="bx bx-loader-alt bx-spin me-1"></i> Reddediliyor...')
       .prop("disabled", true);

    Swal.fire({
      title: "İşlem Yapılıyor",
      text: "Lütfen bekleyiniz...",
      allowOutsideClick: false,
      didOpen: () => {
        Swal.showLoading();
      }
    });

    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      success: (response) => {
        if (response.status === "success") {
          Swal.fire({
            icon: "success",
            title: "Reddedildi",
            text: response.message,
            timer: 1500,
            showConfirmButton: false,
          }).then(() => {
            $("#kmRedModal").modal("hide");
            location.reload();
          });
        } else {
          Swal.fire("Hata", response.message, "error").then(() => {
              if (response.message && response.message.indexOf("Sayfa yenileniyor") !== -1) {
                  location.reload();
              }
          });
        }
      },
      error: () => {
        Swal.fire("Hata", "Sunucu hatası oluştu. Lütfen tekrar deneyiniz.", "error");
      },
      complete: () => {
        btn.html(originalText).prop("disabled", false);
      }
    });
  },

  // =============================================
  // SİGORTA, KASKO & MUAYENE BELGELERİ (Şifreli Saklama)
  // =============================================
  policeAlaniniGuncelle: function (aracId) {
    $("#pol_baslangic_tarihi, #pol_bitis_tarihi").each(function () {
      if (!this._flatpickr && typeof flatpickr === "function") {
        flatpickr(this, { dateFormat: "d.m.Y", locale: "tr", allowInput: true });
      }
    });
    $("#policeForm").addClass("d-none");
    if ($.fn.select2) {
      const turSelect = $("#pol_turu");
      if (turSelect.hasClass("select2-hidden-accessible")) {
        turSelect.select2("destroy");
      }
      turSelect.select2({
        dropdownParent: $("#aracModal .modal-dialog"),
        width: "100%",
      });
    }
    if (!aracId) {
      $("#sigorta_bitis_tarihi, #kasko_bitis_tarihi, #muayene_bitis_tarihi").prop("readonly", false).attr("title", "").each(function () {
        if (this._flatpickr) this._flatpickr.set("clickOpens", true);
      });
      $("#policeYeniAracUyari").removeClass("d-none");
      $("#btnPoliceFormAc").addClass("d-none");
      $("#policeListe").addClass("d-none").empty();
      return;
    }
    $("#policeYeniAracUyari").addClass("d-none");
    $("#btnPoliceFormAc").removeClass("d-none");
    AracTakip.policeListele(aracId);
  },

  policeListele: function (aracId) {
    $.post(this.apiUrl, { action: "arac-police-listele", arac_id: aracId }, function (response) {
      const liste = $("#policeListe").empty();
      const policeVarMi = response.status === "success" ? response.data : [];
      ["sigorta", "kasko", "muayene"].forEach(function (tur) {
        const varMi = policeVarMi.some(function (p) { return p.police_turu === tur; });
        const input = $("#" + tur + "_bitis_tarihi");
        input.prop("readonly", varMi).attr("title", varMi ? "Bu tarih poliçe kayıtlarından otomatik güncellenir." : "");
        if (input[0] && input[0]._flatpickr) {
          input[0]._flatpickr.set("clickOpens", !varMi);
        }
      });
      if (response.status !== "success" || !response.data.length) {
        liste.addClass("d-none");
        return;
      }
      const turAdi = { sigorta: "Trafik Sigortası", kasko: "Kasko", muayene: "Araç Muayenesi" };
      const tablo = $('<table class="table table-sm table-bordered align-middle mb-0 font-size-12"></table>');
      tablo.append(
        "<thead><tr><th>Tür</th><th>Şirket / Belge No</th><th>Dönem</th><th class=\"text-end\">Prim</th><th class=\"text-center\" style=\"width:100px\">İşlem</th></tr></thead>"
      );
      const tbody = $("<tbody></tbody>");
      response.data.forEach(function (p) {
        const durum = p.gecerli === null ? "" : p.gecerli
          ? ' <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Geçerli</span>'
          : ' <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill">Bitti</span>';
        const tr = $("<tr></tr>");
        tr.append($("<td></td>").text(turAdi[p.police_turu] || p.police_turu));
        tr.append(
          $("<td></td>")
            .text((p.sirket_adi || "-") + " / " + (p.police_no || "-"))
        );
        tr.append(
          $("<td></td>")
            .text((p.baslangic_tarihi || "?") + " - " + (p.bitis_tarihi || "?"))
            .append(durum)
        );
        tr.append(
          $('<td class="text-end"></td>').text(
            p.prim_tutari !== null
              ? Number(p.prim_tutari).toLocaleString("tr-TR", { minimumFractionDigits: 2 }) + " ₺"
              : "-"
          )
        );
        const islem = $('<td class="text-center"></td>');
        if (p.dosya_var) {
          islem.append(
            $('<button type="button" class="btn btn-sm btn-outline-primary me-1 btn-police-goruntule" title="Görüntüle"><i class="bx bx-show"></i></button>').attr("data-id", p.id)
          );
        }
        islem.append(
          $('<button type="button" class="btn btn-sm btn-outline-danger btn-police-sil" title="Sil"><i class="bx bx-trash"></i></button>').attr("data-id", p.id)
        );
        tr.append(islem);
        tbody.append(tr);
      });
      tablo.append(tbody);
      liste.append($('<div class="table-responsive"></div>').append(tablo)).removeClass("d-none");
    });
  },

  policeEvrakTarihiniYansit: function (tur, tarih) {
    if (!tarih) return;
    const input = $("#" + tur + "_bitis_tarihi");
    input.val(tarih);
    if (input[0] && input[0]._flatpickr) {
      input[0]._flatpickr.setDate(tarih, false);
    }
  },

  policeKaydet: function () {
    const aracId = $("#aracForm input[name='id']").val();
    if (!aracId) return;
    if (!$("#pol_bitis_tarihi").val()) {
      Swal.fire("Uyarı", "Belge bitiş tarihi zorunludur.", "warning");
      return;
    }

    const formData = new FormData();
    formData.append("action", "arac-police-kaydet");
    formData.append("arac_id", aracId);
    formData.append("police_turu", $("#pol_turu").val());
    formData.append("sirket_adi", $("#pol_sirket_adi").val());
    formData.append("police_no", $("#pol_police_no").val());
    formData.append("baslangic_tarihi", $("#pol_baslangic_tarihi").val());
    formData.append("bitis_tarihi", $("#pol_bitis_tarihi").val());
    formData.append("prim_tutari", $("#pol_prim_tutari").val());
    const dosya = $("#polDosyaInput")[0].files[0];
    if (dosya) formData.append("police_dosyasi", dosya);

    const btn = $("#btnPoliceKaydet");
    btn.prop("disabled", true);
    $.ajax({
      url: this.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      success: function (response) {
        if (response.status === "success") {
          AracTakip.policeEvrakTarihiniYansit(response.data.police_turu, response.data.bitis_tarihi);
          AracTakip.policeFormuTemizle();
          AracTakip.policeListele(aracId);
          Swal.fire({ icon: "success", title: "Başarılı", text: response.message, timer: 1500, showConfirmButton: false });
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Poliçe kaydedilirken bir hata oluştu.", "error");
      },
      complete: function () {
        btn.prop("disabled", false);
      },
    });
  },

  policeFormuTemizle: function () {
    $("#policeForm").addClass("d-none");
    $("#pol_sirket_adi, #pol_police_no, #pol_baslangic_tarihi, #pol_bitis_tarihi, #pol_prim_tutari, #polDosyaInput").val("");
    $("#pol_baslangic_tarihi, #pol_bitis_tarihi").each(function () {
      if (this._flatpickr) this._flatpickr.clear();
    });
    $("#pol_turu").val("sigorta").trigger("change");
  },

  policeSil: function (encId) {
    const aracId = $("#aracForm input[name='id']").val();
    Swal.fire({
      title: "Emin misiniz?",
      text: "Belge kaydı silinecek.",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Evet, sil",
      cancelButtonText: "Vazgeç",
    }).then(function (result) {
      if (!result.isConfirmed) return;
      $.post(AracTakip.apiUrl, { action: "arac-police-sil", id: encId }, function (response) {
        if (response.status === "success") {
          AracTakip.policeEvrakTarihiniYansit(response.data.police_turu, response.data.bitis_tarihi);
          AracTakip.policeListele(aracId);
        } else {
          Swal.fire("Hata", response.message, "error");
        }
      }, "json");
    });
  },

  // =============================================
  // MODAL RESETLEME
  // =============================================
  resetAracModal: function () {
    $("#aracForm")[0].reset();
    $('#aracForm input[name="id"]').val("");
    $("#aracAiPanel").parent().removeClass("d-none");
    AracTakip.aiRuhsatDosyasi = null;
    $("#aracRuhsatAiDosya").val("");
    $("#ruhsatYeniAracUyari")
      .removeClass("text-success")
      .addClass("text-muted")
      .html('<i class="bx bx-info-circle me-1"></i>Ruhsat görseli yükleyebilmek için önce aracı kaydedin.');
    $("#aracAiPanel").removeClass("arac-ai-dolu");
    $("#aracRuhsatAiSonuc").addClass("d-none").empty();
    $("#aracModal")
      .find(".modal-title")
      .html('<i class="bx bx-car me-2"></i>Yeni Araç Ekle');
    $("#ruhsatMevcutAlani, #ruhsatYuklemeAlani, #btnRuhsatEkle").addClass("d-none");
    $("#ruhsatYeniAracUyari").removeClass("d-none");
    $("#ruhsatDosyaInput").val("");
    $("#btnRuhsatGoruntule").removeData("id");
    AracTakip.policeAlaniniGuncelle(null);
    AracTakip.policeFormuTemizle();
  },

  resetZimmetModal: function () {
    $("#zimmetForm")[0].reset();
    $("#zimmetModal #arac_id").val(null).trigger("change");
    $("#zimmetModal #personel_id").val(null).trigger("change");
  },

  resetYakitModal: function () {
    $("#yakitForm")[0].reset();
    $('#yakitForm input[name="id"]').val("");
    $("#yakitModal #arac_id").val(null).trigger("change");
    $("#yakitModal")
      .find(".modal-title")
      .html('<i class="bx bx-gas-pump me-2"></i>Yakıt Kaydı Ekle');
  },

  resetKmModal: function () {
    $("#kmForm")[0].reset();
    $('#kmForm input[name="id"]').val("");
    $("#kmModal #arac_id").val(null).trigger("change");
  },

  resetServisModal: function () {
    $("#servisForm")[0].reset();
    $('#servisForm input[name="id"]').val("");
    $("#servisForm #arac_id").val(null).trigger("change");
    $("#servisForm #ikame_arac_id").val("");
    
    // Flatpickr alanlarını temizle
    $("#servisForm .flatpickr").each(function() {
      if (this._flatpickr) this._flatpickr.clear();
      $(this).val("");
    });

    $("#servisForm").data("ikame-confirmed", false);

    $("#ikameAracBilgiCard").hide();
    $("#servisModal")
      .find(".modal-title")
      .html('<i class="bx bx-wrench me-2"></i>Yeni Servis Kaydı');
    $('#servis-giris-tab').tab('show');
  },

  // KM Excel Yükleme İşlemleri
  initKmExcelUpload: function () {
    const self = this;
    const kmFileInput = document.getElementById("kmExcelFile");
    const kmUploadZone = document.getElementById("kmUploadZone");

    if (!kmUploadZone || !kmFileInput) return;

    $("#kmExcelYukleModal").on("show.bs.modal", function () {
      // Reset state
      $("#kmUploadDefault").removeClass("d-none");
      $("#kmUploadSelected").addClass("d-none");
      $("#kmUploadProgress").addClass("d-none");
      $("#kmUploadResult").addClass("d-none").html("");
      $("#btnKmExcelYukleSubmit").prop("disabled", true);
      $("#kmExcelFile").val("");
    });

    kmFileInput.addEventListener("change", function () {
      if (this.files.length > 0) {
        onKmFileSelected(this.files[0]);
      }
    });

    // Drag-and-drop
    kmUploadZone.addEventListener("dragover", function (e) {
      e.preventDefault();
      $(this).addClass("dragover");
    });
    kmUploadZone.addEventListener("dragleave", function () {
      $(this).removeClass("dragover");
    });
    kmUploadZone.addEventListener("drop", function (e) {
      e.preventDefault();
      $(this).removeClass("dragover");
      const file = e.dataTransfer.files[0];
      if (file) {
        kmFileInput.files = e.dataTransfer.files;
        onKmFileSelected(file);
      }
    });

    function onKmFileSelected(file) {
      const allowed = ["xlsx", "xls"];
      const ext = file.name.split(".").pop().toLowerCase();
      if (!allowed.includes(ext)) {
        showKmResult(
          "danger",
          '<i class="mdi mdi-alert-circle me-1"></i>Sadece .xlsx veya .xls dosyası kabul edilir.',
        );
        return;
      }
      $("#kmUploadDefault").addClass("d-none");
      $("#kmUploadSelected").removeClass("d-none");
      $("#kmUploadFileName").text(
        file.name + " (" + (file.size / 1024).toFixed(1) + " KB)",
      );
      $("#btnKmExcelYukleSubmit").prop("disabled", false);
    }

    $("#btnKmExcelYukleSubmit").on("click", function () {
      const file = kmFileInput.files[0];
      if (!file) return;

      const formData = new FormData();
      formData.append("action", "km-excel-yukle");
      formData.append("excel_file", file);

      $("#kmUploadProgress").removeClass("d-none");
      $("#kmUploadResult").addClass("d-none").html("");
      $(this).prop("disabled", true);

      $.ajax({
        url: self.apiUrl,
        type: "POST",
        data: formData,
        processData: false,
        contentType: false,
        success: function (response) {
          $("#kmUploadProgress").addClass("d-none");

          if (response.status === "success") {
            let html = `<div class="alert alert-success py-2 mb-2">
                                <i class="mdi mdi-check-circle me-1"></i>
                                <strong>${response.success} kayıt</strong> başarıyla kaydedildi.
                                ${response.skip > 0 ? `<span class="text-muted"> (${response.skip} satır atlandı)</span>` : ""}
                            </div>`;

            if (
              response.unmatchedPlates &&
              response.unmatchedPlates.length > 0
            ) {
              html += `<div class="alert alert-warning py-2 mb-2">
                                    <strong><i class="mdi mdi-car-off me-1"></i>Eşleşmeyen Plakalar (${response.unmatchedPlates.length}):</strong>
                                    <div class="mt-1 d-flex flex-wrap gap-1">
                                        ${response.unmatchedPlates.map((p) => `<span class="badge bg-warning text-dark">${p}</span>`).join("")}
                                    </div>
                                    <small class="text-muted d-block mt-1">Bu plakalar sistemde bulunamadı veya pasif durumda.</small>
                                </div>`;
            }

            if (response.errors && response.errors.length > 0) {
              html += `<div class="alert alert-danger py-2 mb-0">
                                    <strong><i class="mdi mdi-alert me-1"></i>Hatalar (${response.errors.length}):</strong>
                                    <ul class="mb-0 mt-1 ps-3 small">
                                        ${response.errors.map((e) => `<li>${e}</li>`).join("")}
                                    </ul>
                                </div>`;
            }

            if (response.debugDate) {
              html += `<div class="alert alert-info py-1 mb-2 small">
                                    <i class="mdi mdi-information-outline me-1"></i>
                                    <strong>Tarih Kontrolü:</strong> ${response.debugDate}
                                    <br><small>Eğer bu tarih yanlışsa, puantajda doğru ayı göremiyor olabilirsiniz.</small>
                                </div>`;
            }

            if (response.success > 0) {
              html += `<div class="mt-2 text-end">
                                    <button type="button" class="btn btn-sm btn-primary" id="btnKmYukleSonrasiYenile">
                                        <i class="mdi mdi-refresh me-1"></i> Tabloyu Yenile
                                    </button>
                                </div>`;
            }

            showKmResult(null, html);
          } else {
            showKmResult(
              "danger",
              '<i class="mdi mdi-alert-circle me-1"></i>' +
                (response.message || "Bilinmeyen hata."),
            );
          }
          $("#btnKmExcelYukleSubmit").prop("disabled", false);
        },
        error: function (xhr) {
          $("#kmUploadProgress").addClass("d-none");
          showKmResult(
            "danger",
            '<i class="mdi mdi-alert-circle me-1"></i>Sunucu hatası: ' +
              xhr.responseText.substring(0, 200),
          );
          $("#btnKmExcelYukleSubmit").prop("disabled", false);
        },
      });
    });

    $(document).on("click", "#btnKmYukleSonrasiYenile", function () {
      $("#kmExcelYukleModal").modal("hide");
      if (typeof loadReport === "function") {
        loadReport();
      } else if (self.activeTab === "km" || $("#kmTable").length > 0) {
        self.kmListesiYukle(
          $("#km-filtre-arac").val(),
          $("#km-filtre-baslangic").val(),
          $("#km-filtre-bitis").val(),
        );
      } else {
        location.reload();
      }
    });

    function showKmResult(type, html) {
      const el = $("#kmUploadResult");
      el.removeClass("d-none");
      if (type) {
        el.html(`<div class="alert alert-${type} py-2 mb-0">${html}</div>`);
      } else {
        el.html(html);
      }
    }
  },

  aylikRaporYukle: function () {
    const baslangic = $("#rapor-filtre-baslangic").val();
    const bitis = $("#rapor-filtre-bitis").val();
    const aracId = $("#rapor-filtre-arac").val();
    const btn = $("#btnRaporYukle");
    const container = $("#raporIcerik");

    const originalText = btn.html();
    btn
      .html('<i class="bx bx-loader-alt bx-spin me-1"></i> Yükleniyor...')
      .prop("disabled", true);
    container.html(
      '<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div><p class="mt-3">Rapor hazırlanıyor...</p></div>',
    );

    $.post(
      this.apiUrl,
      {
        action: "aylik-rapor",
        baslangic: baslangic,
        bitis: bitis,
        arac_id: aracId,
      },
      function (response) {
        if (response.status === "success") {
          const yakitOzet = response.data.yakit_ozet || [];
          const kmOzet = response.data.km_ozet || [];

          if (yakitOzet.length === 0 && kmOzet.length === 0) {
            container.html(
              '<div class="alert alert-info">Seçilen kriterlere uygun veri bulunamadı.</div>',
            );
            return;
          }

          // Merge arrays based on arac_id
          const map = {};

          yakitOzet.forEach((y) => {
            map[y.arac_id] = { ...y };
          });

          kmOzet.forEach((k) => {
            if (!map[k.arac_id]) {
              map[k.arac_id] = {
                arac_id: k.arac_id,
                plaka: k.plaka,
                marka: k.marka,
                model: k.model,
                toplam_litre: 0,
                toplam_tutar: 0,
              };
            }
            map[k.arac_id].toplam_km = k.toplam_km;
          });

          const merged = Object.values(map);

          let maxKm = 0;
          let maxKmPlaka = "-";
          let maxLitre = 0;
          let maxLitrePlaka = "-";
          let maxTutar = 0;
          let maxTutarPlaka = "-";

          merged.forEach((m) => {
            const km = parseFloat(m.toplam_km) || 0;
            const litre = parseFloat(m.toplam_litre) || 0;
            const tutar = parseFloat(m.toplam_tutar) || 0;

            if (km > maxKm) {
              maxKm = km;
              maxKmPlaka = m.plaka;
            }
            if (litre > maxLitre) {
              maxLitre = litre;
              maxLitrePlaka = m.plaka;
            }
            if (tutar > maxTutar) {
              maxTutar = tutar;
              maxTutarPlaka = m.plaka;
            }
          });

          let html = `
          <div class="row g-3 mb-4">
              <div class="col-xl col-md-4">
                  <div class="card border-0 shadow-sm h-100 bordro-summary-card" style="--card-color: #0ea5e9; border-bottom: 3px solid var(--card-color) !important;">
                      <div class="card-body p-3">
                          <div class="icon-label-container">
                              <div class="icon-box" style="background: rgba(14, 165, 233, 0.1);">
                                  <i class="bx bx-tachometer fs-4" style="color: #0ea5e9;"></i>
                              </div>
                              <span class="text-muted small fw-bold" style="font-size: 0.65rem;">EN ÇOK YAPAN</span>
                          </div>
                          <p class="text-muted mb-1 small fw-bold" style="letter-spacing: 0.5px; opacity: 0.7;">EN ÇOK KM YAPAN ARAÇ</p>
                          <h4 class="mb-1 fw-bold bordro-text-heading">${maxKmPlaka}</h4>
                          <span class="text-primary fw-bold" style="font-size: 0.85rem;">${AracTakip.formatNumber(maxKm)} km</span>
                      </div>
                  </div>
              </div>
              <div class="col-xl col-md-4">
                  <div class="card border-0 shadow-sm h-100 bordro-summary-card" style="--card-color: #2a9d8f; border-bottom: 3px solid var(--card-color) !important;">
                      <div class="card-body p-3">
                          <div class="icon-label-container">
                              <div class="icon-box" style="background: rgba(42, 157, 143, 0.1);">
                                  <i class="bx bx-gas-pump fs-4" style="color: #2a9d8f;"></i>
                              </div>
                              <span class="text-muted small fw-bold" style="font-size: 0.65rem;">LİTRE BAZINDA</span>
                          </div>
                          <p class="text-muted mb-1 small fw-bold" style="letter-spacing: 0.5px; opacity: 0.7;">EN ÇOK YAKIT TÜKETEN</p>
                          <h4 class="mb-1 fw-bold bordro-text-heading">${maxLitrePlaka}</h4>
                          <span class="text-success fw-bold" style="font-size: 0.85rem;">${AracTakip.formatNumber(maxLitre)} L</span>
                      </div>
                  </div>
              </div>
              <div class="col-xl col-md-4">
                  <div class="card border-0 shadow-sm h-100 bordro-summary-card" style="--card-color: #E76F51; border-bottom: 3px solid var(--card-color) !important;">
                      <div class="card-body p-3">
                          <div class="icon-label-container">
                              <div class="icon-box" style="background: rgba(231, 111, 81, 0.1);">
                                  <i class="bx bx-money fs-4" style="color: #E76F51;"></i>
                              </div>
                              <span class="text-muted small fw-bold" style="font-size: 0.65rem;">TUTAR BAZINDA</span>
                          </div>
                          <p class="text-muted mb-1 small fw-bold" style="letter-spacing: 0.5px; opacity: 0.7;">EN YÜKSEK MALİYET</p>
                          <h4 class="mb-1 fw-bold bordro-text-heading">${maxTutarPlaka}</h4>
                          <span class="text-danger fw-bold" style="font-size: 0.85rem;">${AracTakip.formatMoney(maxTutar)} ₺</span>
                      </div>
                  </div>
              </div>
          </div>
          
          <div class="table-responsive">
              <table class="table table-hover table-bordered nowrap w-100 report-dataTable">
                  <thead class="table-light">
                      <tr>
                          <th class="text-center" style="width:5%">Sıra</th>
                          <th>Plaka</th>
                          <th>Araç Bilgisi</th>
                          <th class="text-end">Yapılan KM</th>
                          <th class="text-end">Tüketim (Litre)</th>
                          <th class="text-end">Maliyet</th>
                          <th class="text-end">Ort. Tüketim (L/100km)</th>
                      </tr>
                  </thead>
                  <tbody>
        `;

          merged.forEach((item, index) => {
            const km = parseFloat(item.toplam_km) || 0;
            const litre = parseFloat(item.toplam_litre) || 0;
            const tutar = parseFloat(item.toplam_tutar) || 0;
            const ort = km > 0 ? (litre / km) * 100 : 0;

            html += `
                <tr>
                    <td class="text-center">${index + 1}</td>
                    <td class="fw-bold">${item.plaka}</td>
                    <td><span class="small text-muted">${item.marka || ""} ${item.model || ""}</span></td>
                    <td class="text-end text-primary fw-bold">${AracTakip.formatNumber(km)} km</td>
                    <td class="text-end text-success fw-bold">${AracTakip.formatNumber(litre)} L</td>
                    <td class="text-end text-danger fw-bold">${AracTakip.formatMoney(tutar)}</td>
                    <td class="text-end">${AracTakip.formatNumber(ort.toFixed(2))} L</td>
                </tr>
            `;
          });

          html += `
                  </tbody>
              </table>
          </div>
        `;

          container.html(html);

          if (typeof destroyAndInitDataTable === "function") {
            destroyAndInitDataTable(".report-dataTable", {
              pageLength: 25,
              order: []
            });
          } else if ($.fn.DataTable) {
            $(".report-dataTable").DataTable();
          }
        } else {
          container.html(
            '<div class="alert alert-danger">' +
              (response.message || "Hata oluştu.") +
              "</div>",
          );
        }
      },
    )
      .fail(function () {
        container.html(
          '<div class="alert alert-danger">Sunucu hatası oluştu.</div>',
        );
      })
      .always(function () {
        btn.html(originalText).prop("disabled", false);
      });
  },

  updateYakitSummaryCards: function () {
    const tableEl = $("#yakitTable");
    if (!tableEl.length || !$.fn.DataTable.isDataTable(tableEl)) return;
    const table = tableEl.DataTable();
    let totalLitre = 0, totalTutar = 0, count = 0;
    table.rows({ search: "applied" }).nodes().each(function (tr) {
      totalLitre += parseFloat(tr.getAttribute("data-litre")) || 0;
      totalTutar += parseFloat(tr.getAttribute("data-tutar")) || 0;
      count++;
    });
    const avgPrice = totalLitre > 0 ? totalTutar / totalLitre : 0;
    $("#yakit-toplam-litre").html(AracTakip.formatNumber(totalLitre) + ' <span style="font-size: 0.85rem; font-weight: 600;">L</span>');
    $("#yakit-toplam-maliyet").html(AracTakip.formatMoney(totalTutar));
    $("#yakit-ortalama-fiyat").html(AracTakip.formatMoney(avgPrice));
    $("#yakit-kayit-sayisi").text(count);
  },

  updateKmSummaryCards: function () {
    const tableEl = $("#kmTable");
    if (!tableEl.length || !$.fn.DataTable.isDataTable(tableEl)) return;
    const table = tableEl.DataTable();
    let totalKm = 0, count = 0;
    table.rows({ search: "applied" }).nodes().each(function (tr) {
      totalKm += parseFloat(tr.getAttribute("data-km")) || 0;
      count++;
    });
    const avgKm = count > 0 ? totalKm / count : 0;
    $("#km-toplam-yol").html(AracTakip.formatNumber(totalKm) + ' <span style="font-size: 0.85rem; font-weight: 600;">km</span>');
    $("#km-ortalama-yol").html(AracTakip.formatNumber(avgKm) + ' <span style="font-size: 0.85rem; font-weight: 600;">km</span>');
    $("#km-kayit-sayisi").text(count);
  },

  updateServisSummaryCards: function () {
    const tableEl = $("#servisTable");
    if (!tableEl.length || !$.fn.DataTable.isDataTable(tableEl)) return;
    const table = tableEl.DataTable();
    let totalMaliyet = 0, count = 0, servistekiCount = 0;
    table.rows({ search: "applied" }).nodes().each(function (tr) {
      totalMaliyet += parseFloat(tr.getAttribute("data-tutar")) || 0;
      if (tr.getAttribute("data-durum") === "devam") servistekiCount++;
      count++;
    });
    $("#servis-toplam-maliyet").html(AracTakip.formatMoney(totalMaliyet));
    $("#servis-toplam-kayit").text(count);
    $("#servis-servisteki-arac").text(servistekiCount);
  },
};

// =============================================
// EVENT LISTENERS
// =============================================
$(document).ready(function () {
  // DataTable başlat
  AracTakip.initDataTable("#aracTable");
  AracTakip.initKmExcelUpload();

  // Sekme bazlı UI güncellemeleri
  function updateAracTakipUI() {
    const activeTabBtn = $("#aracTab .nav-link.active");
    if (activeTabBtn.length === 0) return;

    const target =
      activeTabBtn.attr("data-bs-target") || activeTabBtn.attr("href");
    if (!target) return;

    const tabName = target.replace("#", "").replace("Content", "");

    // Excel menüsü görünürlüğü
    if (tabName === "yakit") {
      $("#liExcelYakitYukle").show();
      $("#liExcelAracYukle").hide();
      $("#liExcelKmYukle").hide();
    } else if (tabName === "arac") {
      $("#liExcelYakitYukle").hide();
      $("#liExcelAracYukle").show();
      $("#liExcelKmYukle").hide();
    } else if (tabName === "km") {
      $("#liExcelYakitYukle").hide();
      $("#liExcelAracYukle").hide();
      $("#liExcelKmYukle").show();
    } else {
      $("#liExcelYakitYukle").hide();
      $("#liExcelAracYukle").hide();
      $("#liExcelKmYukle").hide();
    }

    // Yeni Ekle butonu görünürlüğü (Rapor ve KM Onay sekmesinde gizle)
    if (tabName === "rapor" || tabName === "kmOnay") {
      $("#btnYeniEkle").attr("style", "display: none !important");
    } else {
      $("#btnYeniEkle").attr("style", "display: block !important");
    }
  }

  const TURKISH_MONTH_NAMES = [
    "Ocak",
    "Şubat",
    "Mart",
    "Nisan",
    "Mayıs",
    "Haziran",
    "Temmuz",
    "Ağustos",
    "Eylül",
    "Ekim",
    "Kasım",
    "Aralık",
  ];

  function formatPeriodLabel(month, year) {
    return `${TURKISH_MONTH_NAMES[month - 1]} ${year}`;
  }

  function parsePeriodValue(periodRaw) {
    const normalizedValue = (periodRaw || "").trim();
    if (!normalizedValue) return null;

    const dotMatch = normalizedValue.match(/^(0?[1-9]|1[0-2])[.\/-](\d{4})$/);
    if (dotMatch) {
      return {
        month: parseInt(dotMatch[1], 10),
        year: parseInt(dotMatch[2], 10),
      };
    }

    const isoMatch = normalizedValue.match(/^(\d{4})-(0?[1-9]|1[0-2])$/);
    if (isoMatch) {
      return {
        month: parseInt(isoMatch[2], 10),
        year: parseInt(isoMatch[1], 10),
      };
    }

    const textMatch = normalizedValue.match(/^([A-Za-zCĞIİOÖSŞUÜcğıiösşuü]+)\s+(\d{4})$/i);
    if (textMatch) {
      const monthName = textMatch[1]
        .replace(/İ/g, "i")
        .replace(/I/g, "i")
        .replace(/ı/g, "i")
        .replace(/Ğ/g, "g")
        .replace(/ğ/g, "g")
        .replace(/Ü/g, "u")
        .replace(/ü/g, "u")
        .replace(/Ş/g, "s")
        .replace(/ş/g, "s")
        .replace(/Ö/g, "o")
        .replace(/ö/g, "o")
        .replace(/Ç/g, "c")
        .replace(/ç/g, "c")
        .toLowerCase();
      const monthIndex = [
        "ocak",
        "subat",
        "mart",
        "nisan",
        "mayis",
        "haziran",
        "temmuz",
        "agustos",
        "eylul",
        "ekim",
        "kasim",
        "aralik",
      ].indexOf(monthName);

      if (monthIndex !== -1) {
        return {
          month: monthIndex + 1,
          year: parseInt(textMatch[2], 10),
        };
      }
    }

    return null;
  }

  function getDateRangeForType(type) {
    const mode = $(`input[name="${type}DateMode"]:checked`).val() || "range";

    if (mode === "period") {
      const periodRaw = ($(`#${type}-filtre-donem`).val() || "").trim();
      const parsedPeriod = parsePeriodValue(periodRaw);

      let month;
      let year;

      if (parsedPeriod) {
        month = parsedPeriod.month;
        year = parsedPeriod.year;
      } else {
        const now = new Date();
        month = now.getMonth() + 1;
        year = now.getFullYear();
      }

      const paddedMonth = String(month).padStart(2, "0");
      const lastDay = new Date(year, month, 0).getDate();
      const baslangic = `01.${paddedMonth}.${year}`;
      const bitis = `${String(lastDay).padStart(2, "0")}.${paddedMonth}.${year}`;

      $(`#${type}-filtre-baslangic`).val(baslangic);
      $(`#${type}-filtre-bitis`).val(bitis);
      if (!periodRaw || !parsedPeriod) {
        $(`#${type}-filtre-donem`).val(formatPeriodLabel(month, year));
      }

      return { baslangic, bitis };
    }

    return {
      baslangic: $(`#${type}-filtre-baslangic`).val(),
      bitis: $(`#${type}-filtre-bitis`).val(),
    };
  }

  function syncDateModeUI(type) {
    const mode = $(`input[name="${type}DateMode"]:checked`).val() || "range";
    const isPeriod = mode === "period";
    $(`.${type}-range-field`).toggleClass("d-none", isPeriod);
    $(`.${type}-period-field`).toggleClass("d-none", !isPeriod);
    if (isPeriod) {
      getDateRangeForType(type);
    }
  }

  function syncAllDateModeUI() {
    syncDateModeUI("yakit");
    syncDateModeUI("km");
    syncDateModeUI("servis");
  }

  function initMonthPickers() {
    if (typeof flatpickr === "undefined") return;

    $(".month-picker").each(function () {
      if (this._flatpickr) return;

      const input = this;
      const initialPeriod = parsePeriodValue(input.value);
      const config = {
        locale: "tr",
        allowInput: true,
        dateFormat: "F Y",
        defaultDate: initialPeriod
          ? new Date(initialPeriod.year, initialPeriod.month - 1, 1)
          : new Date(),
        onChange: function () {
          const type = (input.id || "").split("-")[0];
          if (type) {
            getDateRangeForType(type);
          }
        },
        onClose: function () {
          const type = (input.id || "").split("-")[0];
          if (type) {
            getDateRangeForType(type);
          }
        },
      };

      if (typeof monthSelectPlugin !== "undefined") {
        config.plugins = [
          new monthSelectPlugin({
            shorthand: false,
            dateFormat: "F Y",
            altFormat: "F Y",
            theme: "light",
          }),
        ];
      }

      flatpickr(input, config);
    });
  }

  function loadTabList(type) {
    const dateRange = getDateRangeForType(type);

    if (type === "yakit") {
      AracTakip.yakitListesiYukle(
        $("#yakit-filtre-arac").val(),
        dateRange.baslangic,
        dateRange.bitis,
        $("#yakit-filtre-departman").val(),
        $("#yakit-filtre-personel").val()
      );
    } else if (type === "km") {
      AracTakip.kmListesiYukle(
        $("#km-filtre-arac").val(),
        dateRange.baslangic,
        dateRange.bitis,
        $("#km-filtre-departman").val()
      );
    } else if (type === "servis") {
      AracTakip.servisListesiYukle(
        $("#servis-filtre-arac").val(),
        dateRange.baslangic,
        dateRange.bitis,
      );
    }
  }

  initMonthPickers();
  syncAllDateModeUI();
  setTimeout(syncAllDateModeUI, 0);

  $(document).on(
    "change",
    'input[name="yakitDateMode"], input[name="kmDateMode"], input[name="servisDateMode"]',
    function () {
      const match = (this.name || "").match(/^([a-z]+)DateMode$/);
      if (!match) return;
      syncDateModeUI(match[1]);
    },
  );

  $(document).on(
    "change",
    "#yakit-filtre-donem, #km-filtre-donem, #servis-filtre-donem",
    function () {
      const type = (this.id || "").split("-")[0];
      if (type) {
        getDateRangeForType(type);
      }
    },
  );

  // Excele Aktar Butonu
  $(document).on("click", "#btnExceleAktar", function (e) {
    e.preventDefault();
    const activeTabObj = $(".tab-pane.active");
    const activeTabId = activeTabObj.attr("id");
    
    // Araçlar sekmesiyse özel exportu kullan
    if (activeTabId === "aracContent") {
      const urlParams = new URLSearchParams(window.location.search);
      const filter = urlParams.get("filter") || "";
      window.location.href = AracTakip.apiUrl + "?action=arac-excel-aktar&filter=" + filter;
      return;
    }

    // KM sekmesiyse sunucu taraflı normal excel indirme kullan
    if (activeTabId === "kmContent") {
      const dateRange = getDateRangeForType("km");
      const aracId = $("#km-filtre-arac").val() || "";
      const departman = $("#km-filtre-departman").val() || "";

      const queryParams = new URLSearchParams({
        action: "km-excel-aktar",
        baslangic: dateRange.baslangic || "",
        bitis: dateRange.bitis || "",
        arac_id: aracId,
        departman: departman
      });

      window.location.href = AracTakip.apiUrl + "?" + queryParams.toString();
      return;
    }

    const table = activeTabObj.find("table");
    if (table.length && $.fn.DataTable.isDataTable(table)) {
      table.DataTable().button(".buttons-excel").trigger();
    } else {
      Swal.fire({
        icon: "warning",
        title: "Uyarı",
        text: "Aktif sekmede dışa aktarılacak veri bulunamadı.",
        confirmButtonText: "Tamam",
      });
    }
  });

  // Excel'den Araç Yükle
  $(document).on("click", "#btnAracExcelYukle", (e) => {
    e.preventDefault();
    AracTakip.aracExcelYukle();
  });

  // Yeni Ekle Butonu
  $(document).on("click", "#btnYeniEkle", function (e) {
    e.preventDefault();
    const activeTabBtn = $("#aracTab .nav-link.active");
    const activeTabId = activeTabBtn.attr("id");
    let modalId = "";

    switch (activeTabId) {
      case "arac-tab":
        AracTakip.resetAracModal();
        modalId = "#aracModal";
        break;
      case "zimmet-tab":
        AracTakip.resetZimmetModal();
        modalId = "#zimmetModal";
        break;
      case "yakit-tab":
        AracTakip.resetYakitModal();
        modalId = "#yakitModal";
        break;
      case "km-tab":
        AracTakip.resetKmModal();
        modalId = "#kmModal";
        break;
      case "servis-tab":
        AracTakip.resetServisModal();
        modalId = "#servisModal";
        break;
      case "gecici-tab":
        AracTakip.geciciYeniAc();
        return;
    }

    if (modalId) {
      $(modalId).modal("show");
    }
  });

  // Modal sıfırlama işlemleri
  $("#aracModal").on("hidden.bs.modal", () => AracTakip.resetAracModal());
  $("#zimmetModal").on("hidden.bs.modal", () => AracTakip.resetZimmetModal());
  $("#yakitModal").on("hidden.bs.modal", () => AracTakip.resetYakitModal());
  $("#kmModal").on("hidden.bs.modal", () => AracTakip.resetKmModal());
  $("#servisModal").on("hidden.bs.modal", () => AracTakip.resetServisModal());

  // Kaydetme ve Silme İşlemleri
  $(document).on("click", "#btnAracRuhsatAi", function () {
    AracTakip.ruhsatAiAnaliz();
  });
  $(document).on("click", "#btnAracKaydet", (e) => {
    e.preventDefault();
    AracTakip.aracKaydet();
  });
  $(document).on("click", ".arac-duzenle", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) AracTakip.aracDuzenle(id);
  });
  $(document).on("click", ".arac-sil", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    const plaka = $(this).data("plaka");
    if (id) AracTakip.aracSil(id, plaka);
  });
  $(document).on("change", "#ruhsatDosyaInput", function () {
    const file = this.files[0];
    const aracId = $("#aracForm input[name='id']").val();
    if (file && aracId) {
      AracTakip.ruhsatYukle(aracId, file);
    }
  });
  $(document).on("click", "#btnRuhsatEkle", function () {
    $("#ruhsatYuklemeAlani").removeClass("d-none");
    $(this).addClass("d-none");
  });
  $(document).on("click", "#btnRuhsatVazgec", function () {
    $("#ruhsatDosyaInput").val("");
    $("#ruhsatYuklemeAlani").addClass("d-none");
    if ($("#ruhsatMevcutAlani").hasClass("d-none")) {
      $("#btnRuhsatEkle").removeClass("d-none");
    }
  });
  $(document).on("click", "#btnRuhsatDegistir", function () {
    $("#ruhsatYuklemeAlani").removeClass("d-none");
  });
  $(document).on("click", "#btnRuhsatGoruntule", function () {
    const encId = $(this).data("id");
    if (encId) {
      window.open("views/arac-takip/ruhsat-goruntule.php?id=" + encodeURIComponent(encId), "_blank");
    }
  });
  $(document).on("click", "#btnRuhsatPaylas", function () {
    AracTakip.ruhsatPaylas($("#btnRuhsatGoruntule").data("id"));
  });
  $(document).on("click", "#btnPoliceFormAc", function () {
    $("#policeForm").toggleClass("d-none");
  });
  $(document).on("click", "#btnPoliceVazgec", function () {
    AracTakip.policeFormuTemizle();
  });
  $(document).on("click", "#btnPoliceKaydet", function () {
    AracTakip.policeKaydet();
  });
  $(document).on("click", ".btn-police-goruntule", function () {
    const encId = $(this).data("id");
    if (encId) {
      window.open("views/arac-takip/police-goruntule.php?id=" + encodeURIComponent(encId), "_blank");
    }
  });
  $(document).on("click", ".btn-police-sil", function () {
    const encId = $(this).data("id");
    if (encId) AracTakip.policeSil(encId);
  });
  $(document).on("click", "#btnRuhsatSil", function () {
    const aracId = $("#aracForm input[name='id']").val();
    if (aracId) AracTakip.ruhsatSil(aracId);
  });
  $(document).on("click", ".zimmet-form-yazdir", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) window.open(AracTakip.apiUrl + "?action=zimmet-form-yazdir&zimmet_id=" + encodeURIComponent(id), "_blank");
  });
  $(document).on("click", ".arac-zimmet-gecmisi", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    const plaka = $(this).data("plaka");
    if (id) AracTakip.zimmetGecmisi(id, plaka);
  });
  $(document).on("click", ".arac-islem-gecmisi", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) AracTakip.aracIslemGecmisi(id, $(this).data("plaka"));
  });
  $(document).on("click", ".yakit-duzenle", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) AracTakip.yakitDuzenle(id);
  });
  $(document).on("click", ".km-duzenle", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) AracTakip.kmDuzenle(id);
  });
  $(document).on("click", "#btnZimmetKaydet", (e) => {
    e.preventDefault();
    AracTakip.zimmetVer();
  });
  $(document).on("click", ".zimmet-iade", function (e) {
    e.preventDefault();
    AracTakip.zimmetIade($(this).data("id"), $(this).data("plaka"));
  });
  $(document).on("click", "#btnZimmetIadeKaydet", (e) => {
    e.preventDefault();
    AracTakip.zimmetIadeKaydet();
  });
  $(document).on("change", "#gecici_zimmet_sec", function () {
    AracTakip.geciciZimmetSecildi($(this).val());
  });
  $(document).on("click", ".zimmet-gecici-teslim", function (e) {
    e.preventDefault();
    AracTakip.geciciTeslimAc(this);
  });
  $(document).on("click", "#btnGeciciTeslimKaydet", (e) => {
    e.preventDefault();
    AracTakip.geciciTeslimKaydet();
  });
  $(document).on("click", ".zimmet-gecici-geri-al", function (e) {
    e.preventDefault();
    AracTakip.geciciIadeAc(this);
  });
  $(document).on("click", "#btnGeciciTeslimIadeKaydet", (e) => {
    e.preventDefault();
    AracTakip.geciciIadeKaydet();
  });
  $(document).on("click", ".zimmet-devir-gecmisi", function (e) {
    e.preventDefault();
    AracTakip.zimmetDevirGecmisi($(this).data("id"));
  });
  $(document).on("click", "#geciciDurumFiltre [data-durum]", function () {
    $("#geciciDurumFiltre [data-durum]").removeClass("active");
    $(this).addClass("active");
    AracTakip.geciciDurumFiltre = $(this).data("durum") || "";
    AracTakip.geciciTabloCiz();
  });
  $(document).on("click", ".zimmet-gecici-iptal", function (e) {
    e.preventDefault();
    AracTakip.geciciTeslimIptal($(this).data("devir-id"), $(this).data("zimmet-id"));
  });
  $(document).on("click", ".zimmet-galeri-ac", function (e) {
    e.preventDefault();
    e.stopPropagation();
    AracTakip.zimmetGaleriAc($(this).data("id"), $(this).attr("data-grup"), $(this).attr("title"));
  });
  $(document).on("click", ".zimmet-foto-goster", function (e) {
    e.preventDefault();
    AracTakip.zimmetFotolariGoster($(this).data("id"));
  });
  $(document).on("click", ".zimmet-gecmis-thumb", function (e) {
    e.preventDefault();
    const url = $(this).attr("data-url");
    $("#gecmisFotoOnizlemeImg").attr("src", url);
    const modalEl = document.getElementById('zimmetGecmisFotoOnizlemeModal');
    if (modalEl) {
        if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            const m = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
            m.show();
        } else {
            $(modalEl).modal("show");
        }
    }
  });
  $(document).on("click", ".zimmet-foto-sil", function (e) {
    e.preventDefault();
    AracTakip.zimmetFotoSil($(this).data("id"), this);
  });
  $(document).on("click", ".zimmet-hizli", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    const plaka = $(this).data("plaka");
    const km = $(this).data("km");

    AracTakip.resetZimmetModal();
    $("#zimmetModal").modal("show");

    // Modal içindeki select2'nin yüklendiğinden emin olmak için hafif gecikme
    setTimeout(() => {
      $("#zimmetModal #arac_id").val(id).trigger("change");
      if (km) {
        $("#zimmetModal #teslim_km").val(km);
      }
    }, 200);
  });
  $(document).on("click", "#btnYakitKaydet", (e) => {
    e.preventDefault();
    AracTakip.yakitKaydet();
  });
  $(document).on("click", ".yakit-sil", function (e) {
    e.preventDefault();
    AracTakip.yakitSil($(this).data("id"));
  });
  $(document).on("click", "#btnKmKaydet", (e) => {
    e.preventDefault();
    AracTakip.kmKaydet();
  });
  $(document).on("click", ".km-sil", function (e) {
    e.preventDefault();
    AracTakip.kmSil($(this).data("id"));
  });
  $(document).on("click", "#btnServisKaydet", (e) => {
    e.preventDefault();
    AracTakip.servisKaydet();
  });
  $(document).on("click", ".servis-duzenle-cikis", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) AracTakip.servisDuzenle(id, true);
  });
  $(document).on("click", ".servis-duzenle", function (e) {
    e.preventDefault();
    const id = $(this).data("id");
    if (id) AracTakip.servisDuzenle(id);
  });
  $(document).on("click", ".servis-sil", function (e) {
    e.preventDefault();
    AracTakip.servisSil($(this).data("id"));
  });

  // KM Onay İşlemleri
  $(document).on("click", ".btn-km-onayla", function (e) {
    e.preventDefault();
    const btn = $(this);
    AracTakip.kmOnayla(
      btn.data("id"),
      btn.data("arac-id"),
      btn.data("km"),
      btn.data("plaka"),
      btn.data("tur"),
      btn.data("tarih")
    );
  });

  $(document).on("click", ".btn-km-reddet", function (e) {
    e.preventDefault();
    AracTakip.kmReddet($(this).data("id"));
  });
  $(document).on("submit", "#kmRedForm", function (e) {
    e.preventDefault();
    AracTakip.kmRedKaydet();
  });
  $(document).on("click", "#btnExcelYukle", (e) => {
    e.preventDefault();
    AracTakip.yakitExcelYukle();
  });
  $(document).on("click", "#btnRaporYukle", (e) => {
    e.preventDefault();
    AracTakip.aylikRaporYukle();
  });
  $(document).on("click", "#btnYakitFiltrele", (e) => {
    e.preventDefault();
    loadTabList("yakit");
  });
  $(document).on("click", "#btnKmFiltrele", (e) => {
    e.preventDefault();
    loadTabList("km");
  });
  $(document).on("click", "#btnServisFiltrele", (e) => {
    e.preventDefault();
    loadTabList("servis");
  });

  // KM Inline Düzenleme (Excel-like)
  $(document).on("focus", ".km-editable", function () {
    const td = $(this);
    td.data("old-val", td.text().trim().replace(/\D/g, ""));

    const range = document.createRange();
    range.selectNodeContents(this);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  });

  $(document).on("keydown", ".km-editable", function (e) {
    const currentTd = $(this);
    const currentTr = currentTd.closest("tr");
    const type = currentTd.data("type");

    if (e.key === "Enter" || e.key === "ArrowDown") {
      e.preventDefault();
      const nextTr = currentTr.next("tr");
      if (nextTr.length) {
        nextTr.find(`.km-editable[data-type="${type}"]`).focus();
      } else {
        $(this).blur();
      }
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      const prevTr = currentTr.prev("tr");
      if (prevTr.length) {
        prevTr.find(`.km-editable[data-type="${type}"]`).focus();
      }
    } else if (e.key === "ArrowRight" && type === "baslangic") {
      // Check if cursor is at the end of text? Or just jump? Jump is easier for "excel-like"
      if (window.getSelection().anchorOffset === $(this).text().length) {
        e.preventDefault();
        currentTr.find('.km-editable[data-type="bitis"]').focus();
      }
    } else if (e.key === "ArrowLeft" && type === "bitis") {
      if (window.getSelection().anchorOffset === 0) {
        e.preventDefault();
        currentTr.find('.km-editable[data-type="baslangic"]').focus();
      }
    }
  });

  $(document).on("input", ".km-editable", function () {
    const tr = $(this).closest("tr");
    const table = tr.closest("table");

    // Modal içindeki geniş tabloda ise zincirleme hesapla
    if (table.hasClass("report-table")) {
      AracTakip.recalculateModalChain(tr);
    } else {
      // Ana puantaj tablosundaki basit satır hesaplaması
      const baslangic =
        parseInt(
          tr
            .find('.km-editable[data-type="baslangic"]')
            .text()
            .replace(/\D/g, ""),
        ) || 0;
      const bitis =
        parseInt(
          tr.find('.km-editable[data-type="bitis"]').text().replace(/\D/g, ""),
        ) || 0;
      const yapilan = bitis - baslangic;

      const yapilanTd = tr.find(".yapilan-km");
      if (bitis > 0 && bitis < baslangic) {
        yapilanTd
          .text("Hata")
          .addClass("text-danger")
          .removeClass("text-primary");
      } else if (yapilan >= 0) {
        yapilanTd
          .text(AracTakip.formatNumber(yapilan))
          .addClass("text-primary")
          .removeClass("text-danger");
      } else {
        yapilanTd.text("-").removeClass("text-primary text-danger");
      }
    }
  });

  $(document).on("input blur", ".km-editable", function () {
    const td = $(this);
    const valText = td.text().trim();
    const val = parseInt(valText.replace(/\D/g, "")) || 0;
    if (valText !== "" && val === 0) {
      td.addClass("km-cell-zero");
    } else {
      td.removeClass("km-cell-zero");
    }
  });

  $(document).on("blur", ".km-editable", function () {
    const td = $(this);
    const tr = td.closest("tr");
    const aracId = tr.data("arac-id");
    const date = tr.data("date");
    const kmId = tr.data("id");
    const currentValRaw = td.text().trim().replace(/\D/g, "");

    // Değişiklik yoksa çık
    if (td.data("old-val") === currentValRaw) return;

    const baslangic = tr
      .find('.km-editable[data-type="baslangic"]')
      .text()
      .trim()
      .replace(/\D/g, "");
    const bitis = tr
      .find('.km-editable[data-type="bitis"]')
      .text()
      .trim()
      .replace(/\D/g, "");

    const bVal = baslangic === "" ? 0 : parseInt(baslangic);
    const eVal = bitis === "" ? 0 : parseInt(bitis);

    if (isNaN(bVal) || isNaN(eVal)) return;

    if (eVal > 0 && eVal < bVal) {
      td.addClass("bg-soft-danger");
      setTimeout(() => td.removeClass("bg-soft-danger"), 2000);
      return;
    }

    // Görsel geri bildirim (Kaydediliyor...)
    td.addClass("bg-soft-warning");

    $.post(
      AracTakip.apiUrl,
      {
        action: "km-kaydet-inline",
        id: kmId,
        arac_id: aracId,
        tarih: date,
        baslangic_km: bVal,
        bitis_km: eVal,
      },
      function (response) {
        td.removeClass("bg-soft-warning");
        if (response.status === "success") {
          td.addClass("bg-soft-success");
          setTimeout(() => td.removeClass("bg-soft-success"), 1000);
          td.data("old-val", currentValRaw);

          // Success notification
          if (window.toastr) {
            toastr.success(response.message || "KM güncellendi.");
          } else if (window.Swal) {
            Swal.fire({
              icon: "success",
              title: "Başarılı",
              text: response.message || "KM güncellendi.",
              toast: true,
              position: "top-end",
              showConfirmButton: false,
              timer: 2000,
            });
          }

          // Modal kapandığında tabloyu yenilemek için flag
          window._kmModalChanged = true;

          // ID'yi güncelle
          if (response.id) {
            tr.attr("data-id", response.id).data("id", response.id);
          }

          // Ana puantaj tablosunu (arka plandakini) güncelle
          const aracEncrypt = tr.data("arac-encrypt");
          const day = tr.data("day");
          const type = td.data("type");
          const formattedVal = AracTakip.formatNumber(parseInt(currentValRaw));

          if (aracEncrypt && day) {
            const backgroundCell = $(
              `#puantajTable td[data-arac-id="${aracEncrypt}"][data-day="${day}"][data-type="${type}"]`,
            );
            if (backgroundCell.length) {
              backgroundCell.text(formattedVal).addClass("bg-soft-success");
              const valInt = parseInt(currentValRaw) || 0;
              if (currentValRaw !== "" && valInt === 0) {
                backgroundCell.addClass("km-cell-zero");
              } else {
                backgroundCell.removeClass("km-cell-zero");
              }
              setTimeout(
                () => backgroundCell.removeClass("bg-soft-success"),
                1000,
              );
            }
          }

          // Backend'den gelen yapılan KM'yi her iki tabloda da güncelle
          if (response.yapilan !== undefined) {
            const yapilanTd = tr.find(".yapilan-km");
            const formattedYapilan =
              response.yapilan > 0
                ? AracTakip.formatNumber(response.yapilan)
                : "-";

            yapilanTd
              .text(formattedYapilan)
              .toggleClass("text-primary", response.yapilan > 0);

            if (aracEncrypt && day) {
              const backgroundYapilanCell = $(
                `#puantajTable td[data-arac-id="${aracEncrypt}"][data-day="${day}"][data-type="yapilan"]`,
              );
              if (backgroundYapilanCell.length) {
                backgroundYapilanCell
                  .text(formattedYapilan)
                  .toggleClass("text-primary", response.yapilan > 0)
                  .addClass("bg-soft-success");
                setTimeout(
                  () => backgroundYapilanCell.removeClass("bg-soft-success"),
                  1000,
                );
              }
            }
          }

          // Otomatik Başlangıç KM taşıma (Eğer Bitiş girildiyse sonraki günün başlangıcına yaz)
          if (type === "bitis" && currentValRaw > 0) {
            const nextTr = tr.next("tr.km-quick-row");
            if (nextTr.length) {
              const nextBaslangicTd = nextTr.find(
                '.km-editable[data-type="baslangic"]',
              );
              const nextBaslangicVal = nextBaslangicTd
                .text()
                .trim()
                .replace(/\D/g, "");
              // Eğer sonraki günün başlangıcı boşsa veya güncellenebilir durumdaysa otomatik doldur
              if (nextBaslangicVal === "" || nextBaslangicVal == 0) {
                nextBaslangicTd.text(
                  AracTakip.formatNumber(parseInt(currentValRaw)),
                );
                // Not: Blur tetiklemiyoruz çünkü kullanıcı henüz oraya dokunmadı, sadece görsel kolaylık.
              }
            }
          }

          // Tablo genel toplamlarını yeniden hesapla
          AracTakip.recalculatePuantajTable();

          // Zincirleme kaydet (Diğer etkilenen günleri de veritabanına yaz)
          AracTakip.kmKaydetChain(tr);
        } else {
          td.addClass("bg-soft-danger");
          console.error("KM Kaydetme Hatası:", response.message);
          // Toast hata mesajı (eğer toast kütüphanesi varsa)
          if (window.toastr) {
            toastr.error(response.message);
          } else if (window.Swal) {
            Swal.fire({
              icon: "error",
              title: "Hata",
              text: response.message,
              toast: true,
              position: "top-end",
              showConfirmButton: false,
              timer: 3000,
            });
          }
        }
      },
    ).fail(function () {
      td.removeClass("bg-soft-warning").addClass("bg-soft-danger");
    });
  });

  // İstatistik Modal
  $(document).on(
    "click",
    "#btnYakitIstatistik, #btnKmIstatistik",
    function (e) {
      const type = $(this).data("type");
      $("#istatistikModalBody").html(
        '<div class="text-center py-5"><div class="spinner-border text-primary"></div><p class="mt-2">Yükleniyor...</p></div>',
      );
      $.get(
        `views/arac-takip/modal_arac_${type}_istatistik.php`,
        {
          baslangic: $(`#${type}-filtre-baslangic`).val(),
          bitis: $(`#${type}-filtre-bitis`).val(),
          arac_id: $(`#${type}-filtre-arac`).val(),
          personel_id: $(`#${type}-filtre-personel`).val(),
        },
        (html) => $("#istatistikModalBody").html(html),
      ).fail(() =>
        $("#istatistikModalBody").html(
          '<div class="alert alert-danger">Hata oluştu.</div>',
        ),
      );
    },
  );

  // Select2
  if ($.fn.select2) {
    $(".select2").select2({
      dropdownParent: $(".modal.show").length ? $(".modal.show") : $("body"),
    });
    $(".modal").on("shown.bs.modal", function () {
      $(this)
        .find(".select2")
        .each(function () {
          const modal = $(this).closest(".modal");
          $(this).select2({
            dropdownParent: modal.is("#aracModal") ? modal.find(".modal-dialog") : modal,
          });
        });
      if (typeof feather !== "undefined") feather.replace();
    });
  }

  // Tab Değişiklikleri
  $('#aracTab button[data-bs-toggle="tab"]').on("shown.bs.tab", function (e) {
    const target = $(e.target).attr("data-bs-target");
    if (!target) return;
    const tabName = target.replace("#", "").replace("Content", "");
    const url = new URL(window.location);
    url.searchParams.set("tab", tabName);
    window.history.replaceState({}, "", url);

    if (target === "#zimmetContent") AracTakip.zimmetListesiYukle();
    else if (target === "#geciciContent") AracTakip.geciciListesiYukle();
    else if (target === "#yakitContent") loadTabList("yakit");
    else if (target === "#kmContent") loadTabList("km");
    else if (target === "#servisContent") loadTabList("servis");
    else if (target === "#raporContent") AracTakip.aylikRaporYukle();
    else if (
      target === "#aracContent" &&
      !$.fn.DataTable.isDataTable("#aracTable")
    )
      AracTakip.initDataTable("#aracTable");

    if (tabName === "yakit" || tabName === "km" || tabName === "servis") {
      syncDateModeUI(tabName);
    }

    // Excel Yükleme Butonu Görünürlüğü
    if (tabName === "yakit") {
      $("#liExcelYakitYukle").show();
      $("#liExcelAracYukle").hide();
    } else if (tabName === "arac") {
      $("#liExcelYakitYukle").hide();
      $("#liExcelAracYukle").show();
    } else {
      $("#liExcelYakitYukle").hide();
      $("#liExcelAracYukle").hide();
    }

    updateAracTakipUI();
  });

  // Başlangıç Yüklemesi
  const activeTabBtn = $("#aracTab .nav-link.active");
  if (activeTabBtn.length > 0) {
    const activeTarget = activeTabBtn.attr("data-bs-target");
    if (activeTarget === "#zimmetContent") AracTakip.zimmetListesiYukle();
    else if (activeTarget === "#geciciContent") AracTakip.geciciListesiYukle();
    else if (activeTarget === "#yakitContent") loadTabList("yakit");
    else if (activeTarget === "#kmContent") loadTabList("km");
    else if (activeTarget === "#servisContent") loadTabList("servis");
    else if (activeTarget === "#raporContent") AracTakip.aylikRaporYukle();
    updateAracTakipUI();
  }

  // İkame Detay Modal Listener
  $(document).on("click", ".ikame-detay-btn", function () {
    const s = $(this).data("json");
    $("#ikame-detay-plaka").text(s.ikame_plaka || "-");
    $("#ikame-detay-marka-model").text(`${s.ikame_marka || ""} ${s.ikame_model || ""}`.trim() || "-");
    $("#ikame-detay-alis-tarih").text(AracTakip.formatDate(s.ikame_alis_tarihi));
    $("#ikame-detay-iade-tarih").text(AracTakip.formatDate(s.ikame_iade_tarihi));
    $("#ikame-detay-teslim-km").text(s.ikame_teslim_km ? AracTakip.formatNumber(s.ikame_teslim_km) + " km" : "-");
    $("#ikame-detay-iade-km").text(s.ikame_iade_km ? AracTakip.formatNumber(s.ikame_iade_km) + " km" : "-");
    $("#ikameDetayModal").modal("show");
  });

  // Zimmet Geçmişi Excel Aktar
  $(document).on("click", "#btnZimmetGecmisiExcel", function() {
    const aracId = $(this).attr("data-arac-id");
    if (aracId) {
        window.location.href = AracTakip.apiUrl + "?action=zimmet-gecmisi-excel&arac_id=" + aracId;
    }
  });

  // Yakıt Kayıtları Toplu Seçim ve Silme
  function updateYakitSelection() {
    const checkedCount = $(".yakit-checkbox:checked").length;
    const totalCount = $(".yakit-checkbox").length;
    $("#selectedYakitCount").text(checkedCount);
    if (checkedCount > 0) {
      $("#btnYakitTopluSil").fadeIn(150);
    } else {
      $("#btnYakitTopluSil").fadeOut(150);
    }
    if (totalCount > 0 && checkedCount === totalCount) {
      $("#checkAllYakit").prop("checked", true).prop("indeterminate", false);
    } else if (checkedCount > 0) {
      $("#checkAllYakit").prop("checked", false).prop("indeterminate", true);
    } else {
      $("#checkAllYakit").prop("checked", false).prop("indeterminate", false);
    }
  }

  $(document).on("change", "#checkAllYakit", function () {
    const isChecked = $(this).is(":checked");
    $(".yakit-checkbox").prop("checked", isChecked);
    updateYakitSelection();
  });

  $(document).on("change", ".yakit-checkbox", function () {
    updateYakitSelection();
  });

  $(document).on("click", "#btnYakitTopluSil", function () {
    AracTakip.yakitTopluSil();
  });

  // Yakıt Filtreleri
  $(document).on("change", "#yakit-filtre-departman", function() {
    const dept = $(this).val();
    AracTakip.getYakitPersonelleri(dept);
  });

  $(document).on("click", "#btnYakitTemizle", function() {
    // Tarihleri bu ayın başına ve sonuna çek
    const now = new Date();
    const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
    const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    
    const formatDate = (date) => {
      let d = date.getDate();
      let m = date.getMonth() + 1;
      let y = date.getFullYear();
      return (d < 10 ? '0' + d : d) + '.' + (m < 10 ? '0' + m : m) + '.' + y;
    };

    $("#yakit-filtre-baslangic").val(formatDate(firstDay));
    $("#yakit-filtre-bitis").val(formatDate(lastDay));
    $("#yakit-filtre-arac").val("").trigger("change");
    $("#yakit-filtre-departman").val("").trigger("change");
    $("#yakit-filtre-personel").val("").trigger("change");
    
    AracTakip.yakitListesiYukle(null, formatDate(firstDay), formatDate(lastDay), null, null);
  });

  // Araç Zimmet Düzenle Modal Aç
  $(document).on("click", ".arac-zimmet-duzenle", function(e) {
    e.preventDefault();
    const zimmetId = $(this).data("id");
    if (!zimmetId) return;

    $.post(AracTakip.apiUrl, { action: "arac-zimmet-detay-get", zimmet_id: zimmetId }, function(response) {
      if (response.status === "success") {
        const d = response.data || response;
        $("#arac_duzenle_zimmet_id").val(d.zimmet.id);
        $("#arac_duzenle_plaka").text(d.plaka || "-");
        $("#arac_duzenle_personel").text(d.personel_adi || "-");
        $("#arac_duzenle_durum").html(d.durum_badge);
        $("#arac_duzenle_zimmet_tarihi").val(d.zimmet_tarihi_fmt || "");
        $("#arac_duzenle_teslim_km").val(d.zimmet.teslim_km || "");
        $("#arac_duzenle_notlar").val(d.zimmet.notlar || "");

        if (d.is_iade == 1) {
          $("#arac_duzenle_iade_section").removeClass("d-none");
          $("#arac_duzenle_iade_tarihi").val(d.iade_tarihi_fmt || "");
          $("#arac_duzenle_iade_km").val(d.zimmet.iade_km || "");
        } else {
          $("#arac_duzenle_iade_section").addClass("d-none");
          $("#arac_duzenle_iade_tarihi").val("");
          $("#arac_duzenle_iade_km").val("");
        }

        // Mevcut fotoğrafları render et
        let mevcuttorHtml = "";
        if (d.fotolar && d.fotolar.length > 0) {
          d.fotolar.forEach((foto) => {
            let viewUrl = "views/arac-takip/zimmet-foto-goruntule.php?id=" + encodeURIComponent(foto.id);
            mevcuttorHtml += `
              <div class="position-relative d-inline-block border rounded p-1 bg-white me-2 mb-2 text-center" style="width: 55px; height: 55px; vertical-align: top;">
                ${foto.is_pdf ? `
                  <a href="${viewUrl}" target="_blank" class="text-danger d-block lh-1" title="${foto.orijinal_ad || 'PDF Dosyası'}">
                    <i class="bx bxs-file-pdf font-size-26" style="margin-top: 5px;"></i>
                  </a>
                ` : `
                  <a href="${viewUrl}" target="_blank">
                    <img src="${viewUrl}" class="rounded" style="width: 45px; height: 45px; object-fit: cover;">
                  </a>
                `}
                <button type="button" class="btn btn-sm btn-danger position-absolute top-0 end-0 p-0 rounded-circle d-flex align-items-center justify-content-center sil-arac-foto" data-id="${foto.id}" style="width: 16px; height: 16px; margin-top: -4px; margin-right: -4px;" title="Fotoğrafı Sil">
                  <i class="bx bx-x font-size-12"></i>
                </button>
              </div>
            `;
          });
        } else {
          mevcuttorHtml = '<span class="text-muted small">Bu araç zimmetine ait henüz yüklenmiş fotoğraf yok.</span>';
        }
        $("#arac_duzenle_mevcut_fotolar").html(mevcuttorHtml);

        if (typeof flatpickr !== "undefined") {
          flatpickr("#arac_duzenle_zimmet_tarihi, #arac_duzenle_iade_tarihi", {
            dateFormat: "d.m.Y",
            locale: "tr"
          });
        }

        const modalEl = document.getElementById("aracZimmetDuzenleModal");
        if (modalEl) {
          const m = (typeof bootstrap !== "undefined" && bootstrap.Modal)
            ? (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl))
            : null;
          if (m) m.show(); else $(modalEl).modal("show");
        }
      } else {
        Swal.fire("Hata!", response.message, "error");
      }
    }, "json").fail(function(xhr) {
      console.error(xhr);
      Swal.fire("Hata!", "Sunucu hatası oluştu.", "error");
    });
  });

  // Araç Zimmet Fotoğrafı Sil
  $(document).on("click", ".sil-arac-foto", function(e) {
    e.preventDefault();
    const btn = $(this);
    const fotoId = btn.data("id");
    if (!fotoId) return;

    Swal.fire({
      title: "Emin misiniz?",
      text: "Bu fotoğraf silinecektir!",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal"
    }).then((result) => {
      if (result.isConfirmed) {
        $.post(AracTakip.apiUrl, { action: "zimmet-foto-sil", id: fotoId }, function(res) {
          if (res.status === "success") {
            btn.closest(".position-relative").remove();
            Swal.fire("Silindi!", res.message, "success");
          } else {
            Swal.fire("Hata!", res.message, "error");
          }
        }, "json");
      }
    });
  });

  // Araç Zimmet Düzenleme Formu Gönderimi
  $(document).on("submit", "#aracZimmetDuzenleForm", function(e) {
    e.preventDefault();
    const form = this;
    const formData = new FormData(form);
    formData.append("action", "arac-zimmet-guncelle");

    const btn = $("#btnAracZimmetDuzenleKaydet");
    btn.prop("disabled", true).html('<i class="spinner-border spinner-border-sm me-1"></i> Kaydediliyor...');

    $.ajax({
      url: AracTakip.apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      success: function(response) {
        btn.prop("disabled", false).html('<i class="bx bx-save me-1"></i>Değişiklikleri Kaydet');
        if (response.status === "success") {
          const modalEl = document.getElementById("aracZimmetDuzenleModal");
          if (modalEl) {
            const m = (typeof bootstrap !== "undefined" && bootstrap.Modal) ? bootstrap.Modal.getInstance(modalEl) : null;
            if (m) m.hide(); else $(modalEl).modal("hide");
          }
          Swal.fire("Başarılı!", response.message, "success");
          AracTakip.zimmetListesiYukle();
          const aracId = $("#btnZimmetGecmisiExcel").attr("data-arac-id");
          if (aracId) {
            const plaka = $("#gecmisAracPlaka").text();
            AracTakip.zimmetGecmisi(aracId, plaka);
          }
        } else {
          Swal.fire("Hata!", response.message, "error");
        }
      },
      error: function(xhr) {
        btn.prop("disabled", false).html('<i class="bx bx-save me-1"></i>Değişiklikleri Kaydet');
        console.error(xhr);
        Swal.fire("Hata!", "Sunucu hatası oluştu.", "error");
      }
    });
  });

  // Başlangıçta personelleri yükle
  if ($("#yakit-filtre-personel").length) {
    AracTakip.getYakitPersonelleri($("#yakit-filtre-departman").val());
  }

  // Context Menüleri Başlat
  AracTakip.initPuantajContextMenu();
  AracTakip.initListContextMenu();
});
