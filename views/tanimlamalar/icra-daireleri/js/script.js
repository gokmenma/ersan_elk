$(function () {
  const apiUrl = "views/tanimlamalar/icra-daireleri/api.php";
  const SUMMARY_KEY = "icradaireleri_summary_cards_state";
  const SUMMARY_CLASS = "icradaireleri-summary-hidden";
  let statusFilter = "all";

  if ($.fn.inputmask) {
    $(".mask-iban").inputmask("TR99 9999 9999 9999 9999 9999 99", {
      placeholder: "_",
      showMaskOnHover: false,
      showMaskOnFocus: true,
    });
  }

  const dtTable = $("#icraDaireleriTable").DataTable(
    applyLengthStateSave({
      ...getDatatableOptions(),
      processing: true,
      serverSide: true,
      ajax: {
        url: apiUrl,
        type: "POST",
        data: function (d) {
          d.action = "liste";
          d.status_filter = statusFilter;
        },
      },
      columns: [
        { data: "sira", orderable: false, searchable: false },
        { data: "daire_bilgisi" },
        { data: "konum" },
        { data: "iletisim" },
        { data: "vergi_iban" },
        { data: "durum" },
        { data: "actions", orderable: false, searchable: false },
      ],
      order: [[1, "asc"]],
      pageLength: 25,
    })
  );

  // Özet kartları aç/kapa
  const $container = $("#summaryCardsContainer");
  const $toggle = $("#btnToggleSummaryCards");

  function setSummaryVisible(visible) {
    document.documentElement.classList.toggle(SUMMARY_CLASS, !visible);
    try {
      localStorage.setItem(SUMMARY_KEY, visible ? "visible" : "hidden");
    } catch (e) {}
    $toggle
      .attr("aria-expanded", visible ? "true" : "false")
      .attr("aria-label", visible ? "Özet kartlarını gizle" : "Özet kartlarını göster")
      .attr("title", visible ? "Özet kartlarını gizle" : "Özet kartlarını göster")
      .html(visible ? '<i class="bx bx-chevron-up"></i>' : '<i class="bx bx-chevron-down"></i>');
  }

  if ($container.length && $toggle.length) {
    const hidden = document.documentElement.classList.contains(SUMMARY_CLASS);
    $toggle.attr("aria-expanded", hidden ? "false" : "true");
    $toggle.html(hidden ? '<i class="bx bx-chevron-down"></i>' : '<i class="bx bx-chevron-up"></i>');
    $toggle.on("click", function () {
      setSummaryVisible(document.documentElement.classList.contains(SUMMARY_CLASS));
    });
  }

  function refreshSummary() {
    $.post(
      apiUrl,
      { action: "ozet" },
      function (res) {
        if (res && res.status === "success" && res.summary) {
          const s = res.summary;
          $("#kpi_toplam").text(s.toplam);
          $("#kpi_sub_il").text("İl: " + s.il_sayisi);
          $("#kpi_aktif").text(s.aktif);
          $("#kpi_pasif").text(s.pasif);
          $("#kpi_iban").text(s.iban_tanimli);
        }
      },
      "json"
    );
  }

  // Hızlı durum filtreleri
  $(".status-quick-filter").on("click", function () {
    $(".status-quick-filter").removeClass("active");
    $(this).addClass("active");
    statusFilter = $(this).data("status") || "all";
    dtTable.ajax.reload();
  });

  // Yazdır
  $("#btnHeaderPrint").on("click", function () {
    window.print();
  });

  function resetForm() {
    $("#formIcra")[0].reset();
    $("#icra_id").val(0);
    $("#aktif").prop("checked", true);
    $("#formIcra").find(".is-invalid").removeClass("is-invalid");
  }

  // Modal Aç (Ekle)
  $("#btnEkle").on("click", function () {
    resetForm();
    $("#modalTitle").html('<i class="bx bx-buildings me-2 text-primary"></i>İcra Dairesi Ekle');
    $("#modalIcra").modal("show");
  });

  // Kaydet
  $("#btnKaydet").on("click", function () {
    const form = $("#formIcra");
    if (form[0].checkValidity() === false) {
      form[0].reportValidity();
      return;
    }

    const $btn = $(this);
    const formData = new FormData(form[0]);
    $btn.prop("disabled", true);

    $.ajax({
      url: apiUrl,
      type: "POST",
      data: formData,
      processData: false,
      contentType: false,
      dataType: "json",
      success: function (res) {
        if (res.status === "success") {
          $("#modalIcra").modal("hide");
          Swal.fire({
            icon: "success",
            title: "Başarılı",
            text: res.message,
            timer: 1400,
            showConfirmButton: false,
          });
          dtTable.ajax.reload(null, false);
          refreshSummary();
        } else {
          Swal.fire("Hata", res.message || "İşlem başarısız.", "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Bir sunucu hatası oluştu.", "error");
      },
      complete: function () {
        $btn.prop("disabled", false);
      },
    });
  });

  function openEdit(id) {
    $.ajax({
      url: apiUrl,
      type: "POST",
      data: { action: "getir", id: id },
      dataType: "json",
      success: function (res) {
        if (res.status === "success" && res.data) {
          const d = res.data;
          resetForm();
          $("#icra_id").val(id);
          $("#daire_adi").val(d.daire_adi || "");
          $("#daire_kodu").val(d.daire_kodu || "");
          $("#il").val(d.il || "");
          $("#ilce").val(d.ilce || "");
          $("#adres").val(d.adres || "");
          $("#telefon").val(d.telefon || "");
          $("#faks").val(d.faks || "");
          $("#email").val(d.email || "");
          $("#vergi_dairesi").val(d.vergi_dairesi || "");
          $("#vergi_no").val(d.vergi_no || "");
          $("#iban").val(d.iban || "");
          $("#aktif").prop("checked", d.aktif == 1);

          $("#modalTitle").html('<i class="bx bx-edit me-2 text-primary"></i>İcra Dairesi Düzenle');
          $("#modalIcra").modal("show");
        } else {
          Swal.fire("Hata", res.message || "Kayıt alınamadı.", "error");
        }
      },
      error: function () {
        Swal.fire("Hata", "Kayıt bilgileri alınırken sunucu hatası oluştu.", "error");
      },
    });
  }

  // Düzenle
  $(document).on("click", ".duzenle", function (e) {
    e.preventDefault();
    e.stopPropagation();
    openEdit($(this).data("id"));
  });

  // Satıra tıklama ile düzenle
  $("#icraDaireleriTable tbody").on("click", "tr", function (e) {
    if ($(e.target).closest("td:last-child, a, button").length) {
      return;
    }
    const id = $(this).find(".duzenle").data("id");
    if (id) {
      openEdit(id);
    }
  });

  // Sil
  $(document).on("click", ".sil", function (e) {
    e.preventDefault();
    e.stopPropagation();
    const id = $(this).data("id");
    const name = $(this).data("name") || "Bu icra dairesini";

    Swal.fire({
      title: "Emin misiniz?",
      text: name + " silmek istediğinize emin misiniz?",
      icon: "warning",
      showCancelButton: true,
      confirmButtonText: "Evet, Sil",
      cancelButtonText: "İptal",
      confirmButtonColor: "#f46a6a",
    }).then((result) => {
      if (result.isConfirmed) {
        $.ajax({
          url: apiUrl,
          type: "POST",
          data: { action: "sil", id: id },
          dataType: "json",
          success: function (res) {
            if (res.status === "success") {
              Swal.fire({
                icon: "success",
                title: "Silindi!",
                text: res.message,
                timer: 1400,
                showConfirmButton: false,
              });
              dtTable.ajax.reload(null, false);
              refreshSummary();
            } else {
              Swal.fire("Hata", res.message || "Silme işlemi başarısız.", "error");
            }
          },
          error: function () {
            Swal.fire("Hata", "Silme işlemi sırasında sunucu hatası oluştu.", "error");
          },
        });
      }
    });
  });
});
