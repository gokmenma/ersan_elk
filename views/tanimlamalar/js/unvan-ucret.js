const url = "views/tanimlamalar/api.php";
const SUMMARY_KEY = "unvanucret_summary_cards_state";
const SUMMARY_CLASS = "unvanucret-summary-hidden";

$(document).ready(function () {
  let statusFilter = "all";

  $("#unvan_departman").select2({
    dropdownParent: $("#actionModal"),
    width: "100%",
    placeholder: "Departman Seçiniz",
  });

  const dtTable = $("#unvanUcretTable").DataTable(
    applyLengthStateSave({
      ...getDatatableOptions(),
      processing: true,
      serverSide: true,
      ajax: {
        url: url,
        type: "POST",
        data: function (d) {
          d.action = "unvan-ucret-liste";
          d.status_filter = statusFilter;
        },
      },
      columns: [
        { data: "sira", orderable: false, searchable: false },
        { data: "departman" },
        { data: "tur_adi" },
        { data: "unvan_ucret" },
        { data: "aciklama" },
        { data: "actions", orderable: false, searchable: false },
      ],
      order: [[1, "asc"]],
      pageLength: 25,
    }),
  );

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

  function money(v) {
    return new Intl.NumberFormat("tr-TR", { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(v) + " ₺";
  }

  function refreshSummary() {
    $.post(url, { action: "unvan-ucret-ozet" }, function (res) {
      if (res && res.status === "success" && res.summary) {
        const s = res.summary;
        $("#kpi_toplam").text(s.toplam);
        $("#kpi_sub_toplam").text("Departman: " + s.departman);
        $("#kpi_tanimli").text(s.tanimli);
        $("#kpi_tanimsiz").text(s.tanimsiz);
        $("#kpi_ortalama").text(money(s.ortalama));
        $("#kpi_sub_enyuksek").text("En yüksek: " + money(s.en_yuksek));
      }
    }, "json");
  }

  $(".status-quick-filter").on("click", function () {
    $(".status-quick-filter").removeClass("active");
    $(this).addClass("active");
    statusFilter = $(this).data("status");
    dtTable.ajax.reload();
  });

  $("#btnHeaderPrint").on("click", function () {
    window.print();
  });

  function resetForm() {
    $("#actionForm")[0].reset();
    $("#unvan_departman").val("").trigger("change");
    $("#unvan_ucret_id").val(0);
    $("#actionForm").find(".is-invalid").removeClass("is-invalid");
  }

  $(document).on("click", "#actionEkle", function () {
    resetForm();
    $("#actionModalLabel").html('<i class="bx bx-award me-2"></i>Unvan / Ücret Ekle');
  });

  function openEdit(id) {
    const formData = new FormData();
    formData.append("action", "unvan-ucret-getir");
    formData.append("id", id);

    fetch(url, { method: "POST", body: formData })
      .then((response) => response.json())
      .then((data) => {
        if (data.status !== "success") {
          Swal.fire("Hata", data.message || "Kayıt alınamadı.", "error");
          return;
        }
        resetForm();
        $("#unvan_ucret_id").val(id);
        $("#unvan_departman").val(data.data.unvan_departman).trigger("change");
        $("#unvan_adi").val(data.data.tur_adi);
        $("#unvan_ucret").val(data.data.unvan_ucret);
        $("#aciklama").val(data.data.aciklama);
        $("#actionModalLabel").html('<i class="bx bx-edit me-2"></i>Unvan / Ücret Düzenle');
        $("#actionModal").modal("show");
      });
  }

  $(document).on("click", ".duzenle", function (e) {
    e.preventDefault();
    e.stopPropagation();
    openEdit($(this).data("id"));
  });

  $("#unvanUcretTable tbody").on("click", "tr", function (e) {
    if ($(e.target).closest("td:last-child, a, button").length) {
      return;
    }
    const id = $(this).find(".duzenle").data("id");
    if (id) {
      openEdit(id);
    }
  });

  $(document).on("click", "#actionKaydet", function () {
    const form = $("#actionForm");

    form.validate({
      rules: {
        unvan_departman: { required: true },
        unvan_adi: { required: true },
        unvan_ucret: { required: true },
      },
      messages: {
        unvan_departman: { required: "Departman seçiniz" },
        unvan_adi: { required: "Unvan / Görev adı boş bırakılamaz" },
        unvan_ucret: { required: "Ücret tutarı boş bırakılamaz" },
      },
      errorElement: "span",
      highlight: function (element) {
        $(element).addClass("is-invalid");
      },
      unhighlight: function (element) {
        $(element).removeClass("is-invalid");
      },
    });

    if (!form.valid()) {
      return;
    }

    const formData = new FormData(form[0]);
    formData.append("action", "unvan-ucret-kaydet");
    const $btn = $(this).prop("disabled", true);

    fetch(url, { method: "POST", body: formData })
      .then((response) => response.json())
      .then((data) => {
        $btn.prop("disabled", false);
        if (data.status === "success") {
          $("#actionModal").modal("hide");
          Swal.fire({ icon: "success", title: "Başarılı", text: data.message, timer: 1500, showConfirmButton: false });
          dtTable.ajax.reload(null, false);
          refreshSummary();
        } else {
          Swal.fire({ icon: "error", title: "Hata", text: data.message });
        }
      })
      .catch(function () {
        $btn.prop("disabled", false);
        Swal.fire({ icon: "error", title: "Hata", text: "Sunucu ile iletişim kurulamadı." });
      });
  });

  $(document).on("click", ".sil", function (e) {
    e.preventDefault();
    e.stopPropagation();
    const id = $(this).data("id");
    const name = $(this).data("name") || "Bu kayıt";

    Swal.fire({
      title: "Emin misiniz?",
      text: '"' + name + '" kaydını silmek istediğinize emin misiniz?',
      icon: "warning",
      showCancelButton: true,
      confirmButtonColor: "#ea5455",
      cancelButtonColor: "#6c757d",
      confirmButtonText: "Evet, sil!",
      cancelButtonText: "İptal",
    }).then((result) => {
      if (!result.isConfirmed) {
        return;
      }
      const formData = new FormData();
      formData.append("action", "unvan-ucret-sil");
      formData.append("id", id);

      fetch(url, { method: "POST", body: formData })
        .then((response) => response.json())
        .then((data) => {
          if (data.status === "success") {
            Swal.fire({ icon: "success", title: "Silindi", text: data.message, timer: 1500, showConfirmButton: false });
            dtTable.ajax.reload(null, false);
            refreshSummary();
          } else {
            Swal.fire({ icon: "error", title: "Hata", text: data.message });
          }
        });
    });
  });
});
