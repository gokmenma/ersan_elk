$(function () {
  const toggleBtn = $("#btnToggleSummaryCards");
  const updateToggleState = () => {
    const isHidden = $("html").hasClass("servis-summary-hidden");
    toggleBtn.attr("aria-expanded", !isHidden);
    toggleBtn.attr("aria-label", isHidden ? "Özet kartlarını göster" : "Özet kartlarını gizle");
    toggleBtn.find("i").attr("class", isHidden ? "bx bx-chevron-down" : "bx bx-chevron-up");
  };
  updateToggleState();

  toggleBtn.on("click", function () {
    const willHide = !$("html").hasClass("servis-summary-hidden");
    $("html").toggleClass("servis-summary-hidden", willHide);
    try {
      localStorage.setItem("servis_summary_cards_state", willHide ? "hidden" : "visible");
    } catch (e) {}
    updateToggleState();
  });

  $(document).on("click", ".status-quick-filter", function () {
    const status = $(this).data("status") || "all";
    $('input[name="servis-status-filter"][value="' + status + '"]').prop("checked", true).trigger("change");
  });

  $(document).on("change", 'input[name="servis-status-filter"]', function () {
    const status = $(this).val();
    $(".status-quick-filter").removeClass("active").filter('[data-status="' + status + '"]').addClass("active");
  });

  $(document).on("click", "#btnExportExcelServis", function () {
    if (typeof servisTable !== "undefined") {
      servisTable.button(".buttons-excel").trigger();
    }
  });

  $(document).on("click", "#btnHeaderPrint", function () {
    window.print();
  });

  $(document).on("click", "#servisTable tbody tr td:not(:last-child)", function () {
    $(this).closest("tr").find(".servis-duzenle").trigger("click");
  });
});
