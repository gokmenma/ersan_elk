$(function () {
    var apiUrl = "views/demirbas/api.php";
    var SUMMARY_STATE_KEY = "sayac_depo_summary_cards_state";
    var HTML_SUMMARY_CLASS = "sayac-depo-summary-hidden";

    var tables = { kaski: null, depo: null, personel: null, hareket: null };
    var staleTables = { kaski: false, depo: false, personel: false, hareket: false };
    var summaryLoaded = { kaski: false, depo: false, personel: false };

    function escapeHtml(value) {
        return String(value === null || value === undefined ? "" : value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    function formatSayi(value) {
        var n = parseInt(value, 10) || 0;
        return n.toLocaleString("tr-TR");
    }

    function activeTabKey() {
        return $("#sayacDepoTab .nav-link.active").data("tab-key") || "kaski";
    }

    var yuklenenTablolar = {};

    function yukleniyorDurumu(tableId, yukleniyor) {
        if (yukleniyor) yuklenenTablolar[tableId] = true;
        else delete yuklenenTablolar[tableId];
        $("#sayacDepoYukleniyor").toggleClass("d-none", !Object.keys(yuklenenTablolar).length);
    }

    function createTable(selector, options) {
        if ($.fn.DataTable.isDataTable(selector)) {
            return $(selector).DataTable();
        }
        $(selector).on("processing.dt", function (e, settings, yukleniyor) {
            if (e.namespace !== "dt") return;
            $(settings.nTable).parent().toggleClass("dt-soft-loading", !!yukleniyor);
            yukleniyorDurumu(settings.sTableId, !!yukleniyor);
        });
        var merged = $.extend(true, {}, getDatatableOptions(), {
            processing: true,
            serverSide: true,
            pageLength: 25,
        }, options);
        return $(selector).DataTable(applyLengthStateSave(merged));
    }

    // =============================================
    // ÖZET KARTLARI AÇ / KAPAT
    // =============================================
    var $toggleBtn = $("#btnToggleSummaryCards");

    function updateSummaryToggle() {
        var hidden = $("html").hasClass(HTML_SUMMARY_CLASS);
        $toggleBtn
            .attr("aria-expanded", hidden ? "false" : "true")
            .attr("title", hidden ? "Özet Kartları Göster" : "Özet Kartları Gizle");
        $toggleBtn.find("i").attr("class", hidden ? "bx bx-chevron-down" : "bx bx-chevron-up");
    }

    $toggleBtn.on("click", function () {
        var willHide = !$("html").hasClass(HTML_SUMMARY_CLASS);
        $("html").toggleClass(HTML_SUMMARY_CLASS, willHide);
        try { localStorage.setItem(SUMMARY_STATE_KEY, willHide ? "hidden" : "visible"); } catch (e) {}
        updateSummaryToggle();
    });
    updateSummaryToggle();

    // =============================================
    // TABLO TANIMLARI (sekme ilk açıldığında oluşturulur)
    // =============================================
    var tableFactories = {
        kaski: function () {
            return createTable("#kaskiTarihTable", {
                ajax: {
                    url: apiUrl,
                    type: "POST",
                    data: function (d) { d.action = "sayac-kaski-tarih-list"; },
                },
                columns: [
                    {
                        className: "details-control text-center",
                        orderable: false,
                        searchable: false,
                        data: null,
                        defaultContent: '<i class="bx bx-chevron-right fs-5 text-secondary"></i>',
                    },
                    { data: "tarih" },
                    { data: "islem_tipi" },
                    { data: "yon", className: "text-center" },
                    { data: "adet", className: "text-center" },
                ],
                order: [[1, "desc"]],
            });
        },
        depo: function () {
            return createTable("#depoSayacTable", {
                ajax: {
                    url: apiUrl,
                    type: "POST",
                    data: function (d) {
                        d.action = "demirbas-listesi";
                        d.tab = "sayac";
                        d.lokasyon = "bizim_depo";
                        d.status_filter = $('input[name="sayac-status-filter"]:checked').val() || "";
                    },
                },
                columns: [
                    { data: "checkbox", className: "text-center", orderable: false, searchable: false },
                    { data: "demirbas_adi" },
                    { data: "marka_model" },
                    { data: "seri_no" },
                    { data: "stok", className: "text-center" },
                    { data: "durum", className: "text-center" },
                    { data: "aciklama" },
                    { data: "tarih" },
                    { data: "islemler", className: "text-center", orderable: false, searchable: false },
                ],
                order: [[0, "desc"]],
            });
        },
        personel: function () {
            return createTable("#sayacPersonelTable", {
                ajax: {
                    url: apiUrl,
                    type: "POST",
                    data: function (d) { d.action = "sayac-personel-list"; },
                },
                columns: [
                    { data: "sira", className: "text-center", orderable: false, searchable: false },
                    { data: "personel_adi" },
                    { data: "aldigi_yeni", className: "text-center" },
                    { data: "taktigi", className: "text-center" },
                    { data: "elinde_yeni", className: "text-center" },
                    { data: "aldigi_hurda", className: "text-center" },
                    { data: "teslim_hurda", className: "text-center" },
                    { data: "elinde_hurda", className: "text-center" },
                ],
                order: [[1, "asc"]],
            });
        },
        hareket: function () {
            var savedView = "grouped";
            try { savedView = localStorage.getItem("sayac_hareket_view_mode") || "grouped"; } catch (e) {}
            $('input[name="hareket-view-mode"][value="' + savedView + '"]').prop("checked", true);

            return createTable("#hareketTable", {
                ajax: {
                    url: apiUrl,
                    type: "POST",
                    data: function (d) {
                        var viewMode = $('input[name="hareket-view-mode"]:checked').val() || "grouped";
                        d.action = viewMode === "grouped" ? "sayac-depo-hareketleri-grouped" : "sayac-depo-hareketleri";
                        d.status_filter = $('input[name="hareket-status-filter"]:checked').val() || "";
                    },
                },
                columns: [
                    { data: "checkbox", className: "text-center", orderable: false, searchable: false },
                    { data: "id", className: "text-center" },
                    { data: "hareket_tipi" },
                    { data: "demirbas_adi" },
                    { data: "seri_no" },
                    { data: "miktar", className: "text-center" },
                    { data: "lokasyon_personel" },
                    { data: "aciklama" },
                    { data: "tarih" },
                    { data: "islem", className: "text-center", orderable: false, searchable: false },
                ],
                order: [[8, "desc"]],
            });
        },
    };

    function ensureTable(key) {
        if (!tables[key]) {
            tables[key] = tableFactories[key]();
            staleTables[key] = false;
        } else if (staleTables[key]) {
            staleTables[key] = false;
            tables[key].ajax.reload(null, false);
        }
        return tables[key];
    }

    // =============================================
    // ÖZET KARTLARI
    // =============================================
    function loadKaskiSummary() {
        $.post(apiUrl, { action: "sayac-kaski-ozet" }, function (res) {
            if (res.status !== "success") return;
            var alinan = parseInt(res.toplam_alinan_yeni, 10) || 0;
            var iade = parseInt(res.toplam_teslim_hurda, 10) || 0;
            $("#kaskiSummaryToplamAlinan").text(formatSayi(alinan));
            $("#kaskiSummaryIadeEdilen").text(formatSayi(iade));
            $("#kaskiSummaryFark").text(formatSayi(alinan - iade));
            $("#kaskiSummaryOran").text(alinan > 0 ? "%" + (iade * 100 / alinan).toLocaleString("tr-TR", { maximumFractionDigits: 1 }) : "%0");
        }, "json");
    }

    function loadDepoSummary() {
        $.post(apiUrl, { action: "sayac-global-summary" }, function (res) {
            if (res.status !== "success") return;
            $("#sayacCardToplamGiren").text(formatSayi(res.toplam_alinan));
            $("#sayacCardDepoKalan").text(formatSayi(res.yeni_depoda));
            $("#sayacCardTakilan").text(formatSayi(res.takilan));
            $("#sayacCardPersonelZimmetli").text(formatSayi(res.yeni_personelde));
            $("#sayacCardKayipYeni").text(formatSayi(res.kayip_yeni));
            $("#sayacCardToplamHurda").text(formatSayi(res.toplam_hurda));
            $("#sayacCardKaskiyeTeslim").text(formatSayi(res.hurda_kaskiye));
            $("#sayacCardHurda").text(formatSayi(res.hurda_depoda));
            $("#sayacCardPersonelHurda").text(formatSayi(res.hurda_personelde));
        }, "json");
    }

    function loadPersonelSummary() {
        $.post(apiUrl, { action: "sayac-personel-all-summary" }, function (res) {
            if (res.status !== "success") return;
            $("#persKpiVerilen").text(formatSayi(res.toplam_verilen));
            $("#persKpiTakilan").text(formatSayi(res.toplam_takilan));
            $("#persKpiEldeYeni").text(formatSayi(res.elde_kalan_yeni));
            $("#persKpiHurda").text(formatSayi(res.toplam_hurda));
            $("#persKpiTeslimHurda").text(formatSayi(res.toplam_teslim_hurda));
            $("#persKpiEldeHurda").text(formatSayi(res.elde_kalan_hurda));
        }, "json");
    }

    var summaryLoaders = { kaski: loadKaskiSummary, depo: loadDepoSummary, personel: loadPersonelSummary };

    function ensureSummary(key) {
        if (summaryLoaders[key] && !summaryLoaded[key]) {
            summaryLoaded[key] = true;
            summaryLoaders[key]();
        }
    }

    // =============================================
    // SEKME YÖNETİMİ
    // =============================================
    function applyTabChrome(key) {
        $(".depo-only-action").toggleClass("d-none", key !== "depo");
        $("#btnPersoneleZimmetle, #btnSayacKaskiyeTeslim").toggleClass("d-flex", key === "depo");
        $(".tab-toolbar").each(function () {
            $(this).toggleClass("d-none", $(this).data("toolbar-tab") !== key);
        });
        if (key !== "hareket") {
            $("#btnTopluSilHareket").addClass("d-none").removeClass("d-flex");
        } else {
            updateHareketSelectionInfo();
        }

        var $groups = $("#summaryCardsContainer .summary-group");
        $groups.removeClass("is-active").filter('[data-summary-tab="' + key + '"]').addClass("is-active");
        $("#summaryCardsContainer").toggleClass("d-none", !$groups.filter(".is-active").length);
    }

    function activateTab(key) {
        applyTabChrome(key);
        ensureSummary(key);
        ensureTable(key);
        setTimeout(function () {
            if (tables[key]) tables[key].columns.adjust();
        }, 50);
    }

    $('#sayacDepoTab button[data-bs-toggle="tab"]').on("shown.bs.tab", function (e) {
        activateTab($(e.target).data("tab-key"));
    });

    (function initFirstTab() {
        var istenen = new URLSearchParams(window.location.search).get("tab") || window.location.hash.replace("#", "");
        var anahtar = String(istenen || "").replace(/Pane$/, "");
        var $tab = anahtar ? $('#sayacDepoTab button[data-tab-key="' + anahtar + '"]') : $();
        if ($tab.length && !$tab.hasClass("active")) {
            bootstrap.Tab.getOrCreateInstance($tab[0]).show();
        } else {
            activateTab(activeTabKey());
        }
    })();

    function reloadAllTables() {
        var current = activeTabKey();
        Object.keys(tables).forEach(function (key) {
            if (!tables[key]) return;
            if (key === current) {
                tables[key].ajax.reload(null, false);
            } else {
                staleTables[key] = true;
            }
        });
        Object.keys(summaryLoaded).forEach(function (key) { summaryLoaded[key] = false; });
        ensureSummary(current);
    }
    window.reloadSayacTables = reloadAllTables;

    $(document).on("demirbas-saved zimmet-saved iade-saved kaskiye-teslim-saved hurda-iade-saved", function () {
        reloadAllTables();
    });

    $("#btnHeaderExportExcel").on("click", function () {
        $("#exportExcel").trigger("click");
    });

    // =============================================
    // KASKİ TARİH DETAYI (Accordion)
    // =============================================
    $("#kaskiTarihTable tbody").on("click", "tr", function (e) {
        if ($(e.target).closest("button, a, input, .dropdown").length) return;
        var table = tables.kaski;
        if (!table) return;
        var tr = $(this);
        var row = table.row(tr);
        if (!row.data()) return;

        if (tr.hasClass("shown")) {
            row.child.hide();
            tr.removeClass("shown");
            return;
        }

        var data = row.data();
        var dateRaw = data.islem_tarih_raw;
        var islemTipiRaw = data.islem_tipi_raw || data.islem_tipi;
        if (!dateRaw) return;

        tr.addClass("shown");
        row.child('<div class="text-center p-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Detaylar yükleniyor...</div>').show();

        $.post(apiUrl, { action: "sayac-kaski-date-details", tarih: dateRaw, islem_tipi: islemTipiRaw }, function (res) {
            if (res.status === "success") {
                row.child(res.html).show();
            } else {
                row.child('<div class="alert alert-danger m-2">' + escapeHtml(res.message) + "</div>").show();
                tr.removeClass("shown");
            }
        }, "json").fail(function () {
            row.child('<div class="alert alert-danger m-2">Sunucu hatası oluştu.</div>').show();
            tr.removeClass("shown");
        });
    });

    // =============================================
    // FİLTRELER
    // =============================================
    function syncQuickFilterPills() {
        var current = $('input[name="sayac-status-filter"]:checked').val() || "";
        $(".sayac-quick-filter").each(function () {
            $(this).toggleClass("active", String($(this).data("status")) === current);
        });
    }

    $('input[name="sayac-status-filter"]').on("change", function () {
        syncQuickFilterPills();
        clearSayacSelection();
        if (tables.depo) tables.depo.ajax.reload();
        updateBulkActionButtons();
    });

    $(document).on("click", ".sayac-quick-filter", function () {
        var status = String($(this).data("status") || "");
        var $radio = $('input[name="sayac-status-filter"][value="' + status + '"]');
        if (!$radio.prop("checked")) {
            $radio.prop("checked", true).trigger("change");
        }
        if (activeTabKey() !== "depo") {
            bootstrap.Tab.getOrCreateInstance(document.getElementById("depo-tab")).show();
        }
    });
    syncQuickFilterPills();

    $('input[name="hareket-status-filter"]').on("change", function () {
        if (tables.hareket) tables.hareket.ajax.reload();
    });

    $('input[name="hareket-view-mode"]').on("change", function () {
        try { localStorage.setItem("sayac_hareket_view_mode", $(this).val()); } catch (e) {}
        if (tables.hareket) tables.hareket.ajax.reload();
    });

    // Hareket grubu detayı (Accordion)
    $(document).on("click", "#hareketTable .view-details-group, #hareketTable tr.group-row", function (e) {
        if ($(e.target).closest("input, .hareket-select, .hareket-sil-btn, button:not(.view-details-group)").length) return;
        if (!tables.hareket) return;

        var tr = $(this).closest("tr");
        var row = tables.hareket.row(tr);
        if (!row.data()) return;

        if (row.child.isShown()) {
            row.child.hide();
            tr.removeClass("shown");
            tr.find(".view-details-group i").removeClass("bx-chevron-up").addClass("bx-chevron-down");
            return;
        }

        var data = row.data();
        row.child('<div class="text-center p-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Hareketler getiriliyor...</div>').show();
        tr.addClass("shown");
        tr.find(".view-details-group i").removeClass("bx-chevron-down").addClass("bx-chevron-up");

        $.post(apiUrl, {
            action: "sayac-depo-hareketleri-detay",
            gun: data.gun,
            personel_id: data.personel_id,
            status_filter: $('input[name="hareket-status-filter"]:checked').val() || "",
        }, function (res) {
            if (res.status === "success") {
                row.child(res.html).show();
            } else {
                row.child('<div class="alert alert-danger m-2">' + escapeHtml(res.message) + "</div>").show();
            }
        }, "json");
    });

    // Personel satırına tıklayınca detay
    $("#sayacPersonelTable tbody").on("click", "tr", function (e) {
        if ($(e.target).closest("a, button, .hurda-iade-trigger, .personel-detay-link").length) return;
        $(this).find(".personel-detay-link").first().trigger("click");
    });

    $(document).on("keydown", ".personel-detay-link", function (e) {
        if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            $(this).trigger("click");
        }
    });

    // =============================================
    // SATIR SEÇİMİ
    // =============================================
    var globalSeciliSayacIds = [];
    var isTumuSecildi = false;
    var globalSeciliHareketIds = [];
    var isHareketTumuSecildi = false;

    $(document).on("mousedown", "#depoSayacTable tbody td, #hareketTable tbody td", function (e) {
        if (e.which !== 1) return;
        var tagName = String(e.target.tagName || "").toUpperCase();
        if (tagName === "INPUT" || tagName === "LABEL") return;
        if ($(e.target).closest(".custom-checkbox-container, button, a, .dropdown, .details-control, .btn, .dtr-control").length) return;

        var $cb = $(this).closest("tr").find("input.sayac-select, input.hareket-select").first();
        if ($cb.length && !$cb.prop("disabled")) {
            e.preventDefault();
            $cb.prop("checked", !$cb.prop("checked")).trigger("change");
        }
    });

    $(document).on("change", ".sayac-select, .hareket-select", function () {
        $(this).closest("tr").toggleClass("table-active", $(this).prop("checked"));
    });

    function getSelectedIds(selector) {
        var arr = [];
        $(selector + ":checked").each(function () { arr.push($(this).val()); });
        return arr;
    }

    function getAktifSeciliIdler() {
        if (isTumuSecildi && globalSeciliSayacIds.length > 0) {
            return globalSeciliSayacIds;
        }
        return getSelectedIds(".sayac-select");
    }

    function clearSayacSelection() {
        isTumuSecildi = false;
        globalSeciliSayacIds = [];
        $(".sayac-select").prop("checked", false).closest("tr").removeClass("table-active");
        $("#selectAllSayac").prop("checked", false);
        updateSelectionInfo();
        updateBulkActionButtons();
    }

    function fetchFilteredSayacIds(done, fail) {
        if (!tables.depo) return;
        var params = tables.depo.ajax.params();
        params.action = "get-filtered-sayac-ids";
        params.tab = "sayac_bizim_depo";
        $.post(apiUrl, params, function (res) {
            if (res.status === "success") {
                done(res.ids || []);
            } else if (fail) {
                fail(res.message);
            }
        }, "json").fail(function () { if (fail) fail("Sunucu hatası oluştu."); });
    }

    $(document).on("change", "#selectAllSayac", function () {
        if ($(this).prop("checked")) {
            fetchFilteredSayacIds(function (ids) {
                globalSeciliSayacIds = ids;
                isTumuSecildi = true;
                $(".sayac-select").prop("checked", true).closest("tr").addClass("table-active");
                updateSelectionInfo();
                updateBulkActionButtons();
            }, function (msg) {
                $("#selectAllSayac").prop("checked", false);
                Swal.fire("Hata", msg, "error");
            });
        } else {
            clearSayacSelection();
        }
    });

    $(document).on("change", ".sayac-select", function () {
        if (isTumuSecildi && !$(this).prop("checked")) {
            isTumuSecildi = false;
            globalSeciliSayacIds = [];
            $("#selectAllSayac").prop("checked", false);
        }
        updateSelectionInfo();
        updateBulkActionButtons();
    });

    $(document).on("draw.dt", "#depoSayacTable", function () {
        if (isTumuSecildi) {
            $(".sayac-select").prop("checked", true).closest("tr").addClass("table-active");
        }
        updateSelectionInfo();
        updateBulkActionButtons();
        seriAramaUyarisiGuncelle();
    });

    var seriAramaIstegi = null;

    function seriAramaDegerleri() {
        if (!tables.depo) return [];
        var raw = String(tables.depo.column(3).search() || "").trim();
        if (!raw) return [];
        var ayrac = raw.indexOf(":");
        var mod = ayrac > -1 ? raw.slice(0, ayrac) : "contains";
        var deger = ayrac > -1 ? raw.slice(ayrac + 1) : raw;
        if (["null", "not_null", "not_contains", "not_equals"].indexOf(mod) > -1) return [];
        return deger.split("|").map(function (v) { return v.trim(); }).filter(Boolean).slice(0, 20);
    }

    function seriAramaUyarisiGuncelle() {
        if (seriAramaIstegi) {
            seriAramaIstegi.abort();
            seriAramaIstegi = null;
        }
        var degerler = seriAramaDegerleri();
        if (!degerler.length || !tables.depo || tables.depo.page.info().recordsDisplay > 0) {
            $("#sayacSeriAramaUyari").remove();
            return;
        }

        seriAramaIstegi = sayacSeriKontrol(degerler).done(function (res) {
            if (res.status !== "success") return;
            var satirlar = (res.data || []).map(function (d) {
                var mesaj = d.durum === "uygun"
                    ? "Depoda kayıtlı ancak seçili durum veya sütun filtreleriyle eşleşmiyor."
                    : d.mesaj;
                return '<div><code class="text-dark">' + escapeHtml(d.seri) + "</code> — " + escapeHtml(mesaj) + "</div>";
            }).join("");
            var hepsiYok = (res.data || []).every(function (d) { return d.durum === "yok"; });
            var baslik = hepsiYok
                ? "Bu seride sayaç stoklarda bulunmamaktadır."
                : "Aranan seri bizim depoda listelenmiyor.";

            var $wrapper = $("#depoSayacTable_wrapper");
            var $bar = $("#sayacSeriAramaUyari");
            if (!$bar.length) {
                $bar = $('<div id="sayacSeriAramaUyari" class="selection-info-bar selection-info-bar-warning" role="alert"></div>');
                $wrapper.prepend($bar);
            }
            $bar.html(
                '<div class="selection-info-status align-items-start"><i class="bx bx-error-circle me-2 font-size-16"></i>' +
                '<div><div class="mb-1">' + escapeHtml(baslik) + '</div><div class="fw-normal">' + satirlar + "</div></div></div>"
            );
        }).always(function () {
            seriAramaIstegi = null;
        });
    }

    function renderSelectionBar($wrapper, barId, isAll, html) {
        var $info = $("#" + barId);
        if (!html) {
            $info.remove();
            return;
        }
        if (!$info.length) {
            $wrapper.prepend('<div id="' + barId + '"></div>');
            $info = $("#" + barId);
        }
        $info.attr("class", "selection-info-bar" + (isAll ? " selection-info-bar-success" : "")).html(html);
    }

    function updateSelectionInfo() {
        var count = getSelectedIds(".sayac-select").length;
        var total = $(".sayac-select").length;
        var $wrapper = $("#depoSayacTable_wrapper");

        if (isTumuSecildi) {
            renderSelectionBar($wrapper, "sayacSecimInfo", true,
                '<div class="selection-info-status"><i class="bx bx-check-circle me-1"></i> Filtrelenen tüm <strong class="mx-1">' + formatSayi(globalSeciliSayacIds.length) + "</strong> kayıt seçildi</div>" +
                '<div class="selection-info-actions"><button type="button" id="secimTemizle" class="selection-action-btn selection-action-btn-danger"><i class="bx bx-x"></i> Temizle</button></div>');
            return;
        }

        if (count > 0) {
            renderSelectionBar($wrapper, "sayacSecimInfo", false,
                '<div class="selection-info-status"><i class="bx bx-info-circle me-1"></i> Sayfadan <strong class="mx-1">' + count + "</strong> / " + total + " kayıt seçildi</div>" +
                '<div class="selection-info-actions">' +
                '<button type="button" id="secimTumuFiltre" class="selection-action-btn"><i class="bx bx-check-square"></i> Tüm Filtrelenenleri Seç</button>' +
                '<button type="button" id="secimTemizle" class="selection-action-btn selection-action-btn-danger"><i class="bx bx-x"></i> Temizle</button>' +
                "</div>");
        } else {
            renderSelectionBar($wrapper, "sayacSecimInfo", false, "");
        }
    }

    $(document).on("click", "#secimTumuFiltre", function () {
        var $btn = $(this);
        $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm"></span> Bekleyiniz...');
        fetchFilteredSayacIds(function (ids) {
            globalSeciliSayacIds = ids;
            isTumuSecildi = true;
            $(".sayac-select").prop("checked", true).closest("tr").addClass("table-active");
            $("#selectAllSayac").prop("checked", true);
            updateSelectionInfo();
            updateBulkActionButtons();
        }, function (msg) {
            Swal.fire("Hata", msg, "error");
            updateSelectionInfo();
        });
    });

    $(document).on("click", "#secimTemizle", function () {
        clearSayacSelection();
    });

    function updateBulkActionButtons() {
        var filter = $('input[name="sayac-status-filter"]:checked').val() || "";
        var hasSecim = getAktifSeciliIdler().length > 0;
        var canZimmet = true;
        var canKaski = true;

        if (filter === "yeni") {
            canKaski = false;
        } else if (filter === "hurda") {
            canZimmet = false;
        } else if (hasSecim && !isTumuSecildi && tables.depo) {
            var hasHurda = false;
            var hasYeni = false;
            $(".sayac-select:checked").each(function () {
                var rowData = tables.depo.row($(this).closest("tr")).data();
                if (rowData && rowData.DT_RowData) {
                    if (rowData.DT_RowData.durum === "hurda") hasHurda = true;
                    else hasYeni = true;
                }
            });
            if (hasHurda && !hasYeni) canZimmet = false;
            else if (hasYeni && !hasHurda) canKaski = false;
        }

        $("#btnPersoneleZimmetle").prop("disabled", !canZimmet);
        $("#btnSayacKaskiyeTeslim").prop("disabled", !canKaski);
        $("#btnTopluSilSayac").prop("disabled", !hasSecim).toggleClass("disabled", !hasSecim);
    }

    // =============================================
    // SAYAÇ GİR
    // =============================================
    $(document).on("click", "#btnSayacEkle", function () {
        bootstrap.Modal.getOrCreateInstance(document.getElementById("sayacGirModal")).show();
    });

    $('input[name="seri_mod"]').on("change", function () {
        var toplu = $(this).val() === "toplu";
        $("#sayacSeriTekli").toggle(!toplu);
        $("#sayacSeriToplu").toggle(toplu);
    });

    function seriListesiOlustur(start, count) {
        var numPart = start.replace(/\D/g, "");
        var prefix = start.replace(/\d+$/, "");
        var startNum = parseInt(numPart, 10) || 0;
        var seriler = [];
        for (var i = 0; i < count; i++) {
            seriler.push(prefix + (startNum + i));
        }
        return seriler;
    }

    $(document).on("input", "#sayacGirForm #seri_baslangic, #sayacGirForm #seri_adet, #sayacGirForm #seri_bitis", function () {
        var start = $("#sayacGirForm #seri_baslangic").val();
        var end = $("#sayacGirForm #seri_bitis").val();
        var count = parseInt($("#sayacGirForm #seri_adet").val(), 10) || 0;

        if (!start) { $("#sayacSeriOnizleme").hide(); return; }

        if (end) {
            var startNum = parseInt(start.replace(/\D/g, ""), 10) || 0;
            var endNum = parseInt(end.replace(/\D/g, ""), 10) || 0;
            count = endNum - startNum + 1;
            if (count > 0) $("#sayacGirForm #seri_adet").val(count);
        }

        if (count <= 0) { $("#sayacSeriOnizleme").hide(); return; }
        if (count > 500) count = 500;

        var seriler = seriListesiOlustur(start, count);
        var listHtml = seriler.slice(0, 50).map(function (s) {
            return '<span class="badge bg-success-subtle text-success border border-success-subtle">' + escapeHtml(s) + "</span>";
        }).join("");
        if (count > 50) listHtml += '<span class="badge bg-secondary-subtle text-secondary">+' + (count - 50) + " daha...</span>";

        $("#sayacSeriOnizlemeList").html(listHtml);
        $("#sayacSeriToplamBadge").text(count + " adet");
        $("#sayacSeriOnizleme").show();
        $("#sayacGirForm #miktar").val(count);
    });

    $(document).on("click", "#sayacGirKaydet", function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();

        var $btn = $(this);
        if ($btn.prop("disabled")) return;

        var $form = $("#sayacGirForm");
        var formData = new FormData($form[0]);

        if ($form.find('input[name="seri_mod"]:checked').val() === "toplu") {
            var start = $("#sayacGirForm #seri_baslangic").val();
            var count = parseInt($("#sayacGirForm #seri_adet").val(), 10) || 0;
            if (!start || count <= 0) {
                Swal.fire("Uyarı", "Başlangıç seri ve adet giriniz.", "warning");
                return;
            }
            formData.set("action", "demirbas-toplu-kaydet");
            formData.append("seri_listesi", JSON.stringify(seriListesiOlustur(start, count)));
            formData.set("miktar", 1);
        } else {
            formData.set("action", "demirbas-kaydet");
        }
        formData.set("durum", "aktif");

        var oldHtml = $btn.html();
        $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>Kaydediliyor...');

        $.ajax({
            url: apiUrl,
            type: "POST",
            data: formData,
            processData: false,
            contentType: false,
            dataType: "json",
        }).done(function (res) {
            if (res.status === "success") {
                bootstrap.Modal.getOrCreateInstance(document.getElementById("sayacGirModal")).hide();
                Swal.fire("Başarılı", res.message || "Sayaçlar kaydedildi.", "success");
                reloadAllTables();
                $form[0].reset();
                $("#sayacSeriOnizleme").hide();
                $("#sayacSeriTekli").show();
                $("#sayacSeriToplu").hide();
            } else {
                Swal.fire("Hata", res.message || "Kayıt sırasında hata oluştu.", "error");
            }
        }).fail(function () {
            Swal.fire("Hata", "Sunucu hatası oluştu.", "error");
        }).always(function () {
            $btn.prop("disabled", false).html(oldHtml);
        });
    });

    // =============================================
    // PERSONELE ZİMMETLE
    // =============================================
    function openZimmetModal(seciliIdler) {
        if (seciliIdler.length > 0) {
            $("#sayacTopluTabloSecim").removeClass("d-none");
            $("#sayacTekliSecim").addClass("d-none");
            $("#sayacKoliModuToggle").prop("checked", false).closest(".form-switch").hide();
            $("#sayacKoliTipiSecimi, #sayacKoliSecim").addClass("d-none");
            $("#sayac_is_toplu_secim").val("1");
            $("#sayac_secilen_ids").val(JSON.stringify(seciliIdler));
            $("#sayacTopluTabloAdetText").text(seciliIdler.length);
            $("#sayacTeslimMiktarRow").show();
            $("#sayacTeslimMiktarRow .col-md-6:first-child").hide();
            $("#sayacTeslimMiktarRow .col-md-6:last-child").show();
        } else {
            $("#sayacTopluTabloSecim").addClass("d-none");
            $("#sayacTekliSecim").removeClass("d-none");
            $("#sayacKoliModuToggle").prop("checked", false).closest(".form-switch").show();
            $("#sayac_is_toplu_secim").val("0");
            $("#sayacTeslimMiktarRow").show();
            $("#sayacTeslimMiktarRow .col-md-6").show();
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById("sayacZimmetModal")).show();
    }

    $(document).on("click", "#btnPersoneleZimmetle", function () {
        openZimmetModal(getAktifSeciliIdler());
    });

    $(document).on("click", ".sayac-row-zimmet", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if ($(this).data("durum") === "hurda") {
            Swal.fire("Uyarı", "Hurda sayaç personele zimmetlenemez.", "warning");
            return;
        }
        openZimmetModal([String($(this).data("id"))]);
    });

    $(document).on("change", "#sayacKoliModuToggle", function () {
        if ($("#sayac_is_toplu_secim").val() === "1") return;
        var koli = $(this).prop("checked");
        $("#sayacKoliTipiSecimi").toggleClass("d-none", !koli);
        $("#sayacTekliSecim").toggleClass("d-none", koli);
        $("#sayacKoliSecim").toggleClass("d-none", !koli);
    });

    var sayacZimmetEklenenSeriler = [];
    var sayacSeriDurumlari = {};
    var seriKontrolIstegi = null;

    function sayacSeriKontrol(seriler) {
        return $.ajax({
            url: apiUrl,
            type: "POST",
            dataType: "json",
            data: { action: "sayac-seri-kontrol", seriler: JSON.stringify(seriler) },
        });
    }

    var SERI_DURUM_ROZET = {
        uygun: ["success", "bx-check", "Depoda"],
        yok: ["danger", "bx-error-circle", "Stokta yok"],
        personelde: ["warning", "bx-user", "Personelde"],
        takili: ["secondary", "bx-home-alt", "Takılı"],
        kaski: ["info", "bx-buildings", "KASKİ'de"],
        hurda: ["danger", "bx-recycle", "Hurda"],
        arizali: ["warning", "bx-wrench", "Arızalı"],
        pasif: ["secondary", "bx-block", "Pasif"],
        stok_yok: ["danger", "bx-package", "Kalan yok"],
    };

    function seriAnahtari(seri) {
        return String(seri).trim().toLocaleLowerCase("tr-TR");
    }

    function koliSerileriniKontrolEt() {
        var bekleyen = sayacZimmetEklenenSeriler.filter(function (seri) {
            return !sayacSeriDurumlari[seriAnahtari(seri)];
        });
        if (!bekleyen.length) {
            renderSayacKoliList();
            return;
        }
        if (seriKontrolIstegi) seriKontrolIstegi.abort();
        renderSayacKoliList();

        seriKontrolIstegi = sayacSeriKontrol(bekleyen).done(function (res) {
            if (res.status !== "success") {
                Swal.fire("Hata", res.message || "Seri kontrolü yapılamadı.", "error");
                return;
            }
            (res.data || []).forEach(function (d) {
                sayacSeriDurumlari[seriAnahtari(d.seri)] = d;
            });
            renderSayacKoliList();
        }).fail(function (xhr, durum) {
            if (durum !== "abort") Swal.fire("Hata", "Seri kontrolü sırasında sunucu hatası oluştu.", "error");
        }).always(function () {
            seriKontrolIstegi = null;
        });
    }

    function koliSeriSayilari() {
        var sayi = { uygun: 0, uygunsuz: 0, bekleyen: 0 };
        sayacZimmetEklenenSeriler.forEach(function (seri) {
            var d = sayacSeriDurumlari[seriAnahtari(seri)];
            if (!d) sayi.bekleyen++;
            else if (d.durum === "uygun") sayi.uygun++;
            else sayi.uygunsuz++;
        });
        return sayi;
    }

    $(document).on("click", "#btnSayacKoliEkle", function () {
        var input = $("#sayac_koli_baslangic_seri").val().trim();
        if (!input) return;
        var koliTipi = parseInt($('input[name="sayac_koli_tipi"]:checked').val(), 10) || 10;

        input.split(",").forEach(function (part) {
            part = part.trim();
            if (!part) return;
            seriListesiOlustur(part, koliTipi).forEach(function (seri) {
                if (sayacZimmetEklenenSeriler.indexOf(seri) === -1) sayacZimmetEklenenSeriler.push(seri);
            });
        });

        koliSerileriniKontrolEt();
        $("#sayac_koli_baslangic_seri").val("").focus();
    });

    $(document).on("keydown", "#sayac_koli_baslangic_seri", function (e) {
        if (e.key === "Enter") {
            e.preventDefault();
            $("#btnSayacKoliEkle").trigger("click");
        }
    });

    $(document).on("change", "#sayacKoliExcelFile", function () {
        var file = this.files[0];
        if (!file) return;
        var reader = new FileReader();
        reader.onload = function (ev) {
            try {
                var wb = XLSX.read(ev.target.result, { type: "binary" });
                var ws = wb.Sheets[wb.SheetNames[0]];
                XLSX.utils.sheet_to_json(ws, { header: 1 }).forEach(function (row) {
                    if (!row[0]) return;
                    var seri = String(row[0]).trim();
                    if (seri && sayacZimmetEklenenSeriler.indexOf(seri) === -1) sayacZimmetEklenenSeriler.push(seri);
                });
                koliSerileriniKontrolEt();
            } catch (ex) {
                Swal.fire("Hata", "Excel dosyası okunamadı.", "error");
            }
        };
        reader.readAsBinaryString(file);
        $(this).val("");
    });

    function renderSayacKoliList() {
        var $ozet = $("#sayacSeriKontrolOzet");
        if (sayacZimmetEklenenSeriler.length === 0) {
            $("#sayacEklenenKoliler").addClass("d-none").html("");
            $("#sayacToplamKoliBilgisi").addClass("d-none");
            $ozet.addClass("d-none");
            return;
        }

        var koliTipi = parseInt($('input[name="sayac_koli_tipi"]:checked').val(), 10) || 10;
        var html = "";
        sayacZimmetEklenenSeriler.forEach(function (seri, idx) {
            var d = sayacSeriDurumlari[seriAnahtari(seri)];
            var rozet;
            if (!d) {
                rozet = '<span class="font-size-12 text-secondary"><span class="spinner-border spinner-border-sm me-1"></span>Kontrol ediliyor</span>';
            } else {
                var r = SERI_DURUM_ROZET[d.durum] || ["secondary", "bx-help-circle", d.durum];
                rozet = '<span class="badge bg-' + r[0] + '-subtle text-' + r[0] + ' border border-' + r[0] + '-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold" title="' + escapeHtml(d.mesaj) + '">' +
                    '<i class="bx ' + r[1] + ' me-1"></i>' + escapeHtml(r[2]) + "</span>";
            }
            var aciklama = d && d.durum !== "uygun" ? '<div class="font-size-12 text-' + (d.durum === "yok" ? "danger" : "secondary") + '">' + escapeHtml(d.mesaj) + "</div>" : "";
            html += '<div class="list-group-item d-flex justify-content-between align-items-center gap-2 py-1 px-2' + (d && d.durum !== "uygun" ? " bg-light" : "") + '">' +
                '<div><code class="text-dark">' + escapeHtml(seri) + "</code>" + aciklama + "</div>" +
                '<div class="d-flex align-items-center gap-2">' + rozet +
                '<button type="button" class="btn btn-link btn-sm text-danger p-0 sayac-koli-sil" data-idx="' + idx + '" aria-label="' + escapeHtml(seri) + ' serisini kaldır"><i class="bx bx-x"></i></button>' +
                "</div></div>";
        });
        $("#sayacEklenenKoliler").html(html).removeClass("d-none");
        $("#sayacLblKoli").text(Math.ceil(sayacZimmetEklenenSeriler.length / koliTipi));
        $("#sayacLblSayac").text(sayacZimmetEklenenSeriler.length);
        $("#sayacToplamKoliBilgisi").removeClass("d-none");

        var sayi = koliSeriSayilari();
        var metin;
        if (sayi.bekleyen > 0) {
            metin = '<span class="spinner-border spinner-border-sm me-2"></span>' + sayi.bekleyen + " seri depoda kontrol ediliyor...";
        } else if (sayi.uygunsuz > 0) {
            metin = '<i class="bx bx-error me-1"></i><strong class="me-1">' + sayi.uygunsuz + "</strong> seri depoda zimmetlenebilir değil · <strong class=\"mx-1\">" + sayi.uygun + "</strong> uygun";
        } else {
            metin = '<i class="bx bx-check-circle me-1"></i>Tüm seriler (<strong class="mx-1">' + sayi.uygun + "</strong>) depoda ve zimmetlenebilir.";
        }
        $ozet.removeClass("d-none selection-info-bar-success selection-info-bar-warning")
            .addClass(sayi.bekleyen > 0 ? "" : (sayi.uygunsuz > 0 ? "selection-info-bar-warning" : "selection-info-bar-success"));
        $("#sayacSeriKontrolMetin").html(metin);
        $("#btnSayacUygunsuzlariCikar").toggleClass("d-none", sayi.uygunsuz === 0);
    }

    $(document).on("click", ".sayac-koli-sil", function () {
        sayacZimmetEklenenSeriler.splice($(this).data("idx"), 1);
        renderSayacKoliList();
    });

    $(document).on("click", "#btnSayacUygunsuzlariCikar", function () {
        sayacZimmetEklenenSeriler = sayacZimmetEklenenSeriler.filter(function (seri) {
            var d = sayacSeriDurumlari[seriAnahtari(seri)];
            return !d || d.durum === "uygun";
        });
        renderSayacKoliList();
    });

    $(document).on("hidden.bs.modal", "#sayacZimmetModal", function () {
        if (seriKontrolIstegi) seriKontrolIstegi.abort();
        sayacSeriDurumlari = {};
    });

    $(document).on("click", "#sayacZimmetKaydet", function () {
        var isKoli = $("#sayacKoliModuToggle").prop("checked");
        var isTopluTablo = $("#sayac_is_toplu_secim").val() === "1";

        var formData = {
            action: "zimmet-ver",
            personel_id: $("#sayacZimmetForm #personel_id").val(),
            teslim_tarihi: $("#sayacZimmetForm #teslim_tarihi").val(),
            aciklama: $("#sayacZimmetForm #aciklama").val(),
            zimmet_turu: "sayac",
        };

        if (isTopluTablo) {
            formData.is_toplu_secim = "1";
            formData.secilen_ids = $("#sayac_secilen_ids").val();
        } else if (isKoli) {
            if (sayacZimmetEklenenSeriler.length === 0) {
                Swal.fire("Uyarı", "Zimmetlenecek seri numarası ekleyin.", "warning");
                return;
            }
            var sayi = koliSeriSayilari();
            if (sayi.bekleyen > 0) {
                Swal.fire("Lütfen bekleyin", "Seriler depoda kontrol ediliyor.", "info");
                return;
            }
            if (sayi.uygunsuz > 0) {
                var liste = sayacZimmetEklenenSeriler.filter(function (seri) {
                    var d = sayacSeriDurumlari[seriAnahtari(seri)];
                    return d && d.durum !== "uygun";
                }).slice(0, 10).map(function (seri) {
                    return "<li><code>" + escapeHtml(seri) + "</code> — " + escapeHtml(sayacSeriDurumlari[seriAnahtari(seri)].mesaj) + "</li>";
                }).join("");
                Swal.fire({
                    icon: "warning",
                    title: sayi.uygunsuz + " seri zimmetlenemez",
                    html: '<ul class="text-start font-size-13 mb-0">' + liste + "</ul>" + (sayi.uygunsuz > 10 ? '<div class="mt-2 font-size-12 text-secondary">… ve ' + (sayi.uygunsuz - 10) + " seri daha</div>" : "") +
                        '<div class="mt-2 font-size-13">Listeden çıkarıp yalnız uygun ' + sayi.uygun + " seriyi zimmetlemek için \"Uygun olmayanları çıkar\" düğmesini kullanın.</div>",
                });
                return;
            }
            formData.koli_seriler = JSON.stringify(sayacZimmetEklenenSeriler);
            formData.koli_mod = "1";
        } else {
            formData.teslim_miktar = $("#sayacZimmetForm #teslim_miktar").val();
            formData.demirbas_id = $("#sayacZimmetForm #demirbas_id").val();
            if (!formData.demirbas_id) {
                Swal.fire("Uyarı", "Zimmetlenecek sayacı seçin.", "warning");
                return;
            }
        }

        if (!formData.personel_id) {
            Swal.fire("Uyarı", "Personel seçimi zorunludur.", "warning");
            return;
        }

        var $btn = $(this);
        $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span>İşleniyor...');

        $.post(apiUrl, formData, function (res) {
            if (res.status === "success") {
                bootstrap.Modal.getOrCreateInstance(document.getElementById("sayacZimmetModal")).hide();
                Swal.fire("Başarılı", res.message, "success");
                sayacZimmetEklenenSeriler = [];
                sayacSeriDurumlari = {};
                renderSayacKoliList();
                $("#sayacZimmetForm")[0].reset();
                clearSayacSelection();
                reloadAllTables();
            } else {
                Swal.fire("Hata", res.message, "error");
            }
        }, "json").fail(function () {
            Swal.fire("Hata", "Sunucu hatası oluştu.", "error");
        }).always(function () {
            $btn.prop("disabled", false).html('<i class="bx bx-check-square me-1"></i>Zimmet Ver');
        });
    });

    function initAjaxSelect(selector, options) {
        var $el = $(selector);
        if ($el.hasClass("select2-hidden-accessible")) {
            $el.select2("destroy");
        }
        $el.empty().select2($.extend({
            allowClear: true,
            width: "100%",
            dropdownParent: $el.closest(".modal"),
        }, options));
    }

    $(document).on("shown.bs.modal", "#sayacZimmetModal", function () {
        initAjaxSelect("#sayacZimmetModal #personel_id", {
            placeholder: "Personel arayın...",
            minimumInputLength: 2,
            ajax: {
                url: apiUrl,
                type: "POST",
                dataType: "json",
                delay: 250,
                data: function (params) { return { action: "personel-ara", q: params.term }; },
                processResults: function (data) { return { results: data.results || [] }; },
                cache: true,
            },
        });
        initAjaxSelect("#sayacZimmetModal #demirbas_id", {
            placeholder: "Sayaç arayın (seri no, ad, marka)...",
            minimumInputLength: 1,
            ajax: {
                url: apiUrl,
                type: "POST",
                dataType: "json",
                delay: 300,
                data: function (params) { return { action: "demirbas-ara", q: params.term, type: "sayac" }; },
                processResults: function (data) { return { results: data.results || [] }; },
                cache: true,
            },
            language: {
                inputTooShort: function () { return "Seri no, ad veya marka yazın"; },
                searching: function () { return "Depoda aranıyor..."; },
                noResults: function () { return "Bu seride sayaç stoklarda bulunmamaktadır."; },
            },
        });
    });

    $(document).on("shown.bs.modal", "#kasiyeTeslimModal", function () {
        if ($.fn.flatpickr || window.flatpickr) {
            $("#kasiyeTeslimModal .flatpickr").flatpickr({ dateFormat: "d.m.Y", locale: "tr" });
        }
    });

    // =============================================
    // KASKİYE TESLİM
    // =============================================
    function openKaskiModal(ids, isToplu) {
        $("#kasiye_is_toplu").val(isToplu ? "1" : "0");
        $("#kasiye_toplu_ids").val(isToplu ? ids.join(",") : "");
        $("#kasiye_demirbas_id").val(isToplu ? "" : ids[0]);
        $("#kasiyeTopluAdetV2").text(ids.length);
        bootstrap.Modal.getOrCreateInstance(document.getElementById("kasiyeTeslimModal")).show();
    }

    $(document).on("click", "#btnSayacKaskiyeTeslim", function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        var selected = getAktifSeciliIdler();
        if (selected.length === 0) {
            Swal.fire("Uyarı", "Lütfen Kaski'ye iade edilecek sayaçları seçin.", "warning");
            return;
        }
        openKaskiModal(selected, true);
    });

    $(document).on("click", ".sayac-row-kaski, .kaskiye-teslim-btn", function (e) {
        e.preventDefault();
        e.stopPropagation();
        openKaskiModal([String($(this).data("id"))], false);
    });

    var isKaskiyeSubmitting = false;
    $(document).on("submit", "#kasiyeTeslimForm", function (e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        if (isKaskiyeSubmitting) return;
        isKaskiyeSubmitting = true;

        var $form = $(this);
        var isToplu = $("#kasiye_is_toplu").val() === "1";
        var postData = {
            action: isToplu ? "toplu-kasiye-teslim" : "kasiye-teslim",
            tarih: $form.find('[name="tarih"]').val(),
            aciklama: $form.find('[name="aciklama"]').val(),
            teslim_eden: $form.find('[name="teslim_eden"]').val(),
        };
        if (isToplu) {
            postData.ids = JSON.stringify($("#kasiye_toplu_ids").val().split(","));
        } else {
            postData.demirbas_id = $("#kasiye_demirbas_id").val();
        }

        var $btn = $("#btnKasiyeKaydet");
        $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm me-1"></span> İşleniyor...');

        $.post(apiUrl, postData, function (res) {
            if (res.status === "success") {
                bootstrap.Modal.getOrCreateInstance(document.getElementById("kasiyeTeslimModal")).hide();
                Swal.fire("Başarılı", res.message, "success");
                clearSayacSelection();
                reloadAllTables();
            } else {
                Swal.fire("Hata", res.message, "error");
            }
        }, "json").fail(function () {
            Swal.fire("Hata", "Sunucu hatası oluştu.", "error");
        }).always(function () {
            isKaskiyeSubmitting = false;
            $btn.prop("disabled", false).html('<i class="bx bx-check me-1"></i>Evet, Teslim Et');
        });
    });

    // =============================================
    // TEKİL SAYAÇ SİLME
    // =============================================
    $(document).on("click", ".sayac-row-sil", function (e) {
        e.preventDefault();
        e.stopPropagation();
        var id = $(this).data("id");
        var name = $(this).data("name");

        Swal.fire({
            title: "Emin misiniz?",
            html: "<strong>" + escapeHtml(name) + "</strong> kaydı silinecek.",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            confirmButtonText: "Evet, Sil",
            cancelButtonText: "İptal",
        }).then(function (result) {
            if (!result.isConfirmed) return;
            $.post(apiUrl, { action: "demirbas-sil", id: id }, function (res) {
                if (res.status === "success") {
                    Swal.fire("Silindi", res.message, "success");
                    reloadAllTables();
                } else {
                    Swal.fire("Hata", res.message, "error");
                }
            }, "json").fail(function () {
                Swal.fire("Hata", "Sunucu hatası oluştu.", "error");
            });
        });
    });

    // =============================================
    // PERSONEL DETAY MODALI
    // =============================================
    $(document).on("click", ".personel-detay-link", function (e) {
        e.preventDefault();
        var personelId = $(this).data("personel-id");
        $("#personelDetayBaslik").text($(this).data("personel-adi"));
        $("#personelDetayTarihBody").html('<tr><td colspan="7" class="text-center py-3 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Yükleniyor...</td></tr>');
        $("#pdKpiAldigi, #pdKpiTaktigi, #pdKpiEldeYeni, #pdKpiHurda, #pdKpiTeslimHurda, #pdKpiEldeHurda").text("-");

        bootstrap.Modal.getOrCreateInstance(document.getElementById("personelDetayModal")).show();

        $.post(apiUrl, { action: "sayac-personel-summary", personel_id: personelId }, function (res) {
            if (res.status === "success" && res.summary) {
                var s = res.summary;
                $("#pdKpiAldigi").text(formatSayi(s.bizden_toplam_aldigi));
                $("#pdKpiTaktigi").text(formatSayi(s.toplam_taktigi));
                $("#pdKpiEldeYeni").text(formatSayi(s.elinde_kalan_yeni));
                $("#pdKpiHurda").text(formatSayi(s.toplam_hurda));
                $("#pdKpiTeslimHurda").text(formatSayi(s.teslim_edilen_hurda));
                $("#pdKpiEldeHurda").text(formatSayi(s.elinde_kalan_hurda));
            }
        }, "json");

        $.post(apiUrl, { action: "sayac-personel-history", personel_id: personelId }, function (res) {
            if (res.status !== "success" || !res.rows) return;
            var html = "";
            if (res.rows.length === 0) {
                html = '<tr><td colspan="7" class="text-center text-muted py-3">Kayıt bulunamadı</td></tr>';
            } else {
                res.rows.forEach(function (r) {
                    html += '<tr class="personel-tarih-row" role="button" data-personel-id="' + escapeHtml(personelId) + '" data-date="' + escapeHtml(r.gun) + '">' +
                        '<td class="text-center"><i class="bx bx-chevron-right fs-5 text-secondary expand-chevron"></i></td>' +
                        '<td class="fw-medium">' + escapeHtml(r.gun_format) + "</td>" +
                        '<td class="text-center fw-semibold">' + formatSayi(r.alinan) + "</td>" +
                        '<td class="text-center fw-semibold text-success">' + formatSayi(r.taktigi) + "</td>" +
                        '<td class="text-center text-danger">' + formatSayi(r.hurda_alinan) + "</td>" +
                        '<td class="text-center text-secondary">' + formatSayi(r.hurda_teslim) + "</td>" +
                        '<td class="text-center text-secondary">' + formatSayi(r.kayip) + "</td>" +
                        "</tr>";
                });
            }
            $("#personelDetayTarihBody").html(html);
        }, "json");
    });

    $(document).on("click", ".hurda-iade-trigger", function (e) {
        e.preventDefault();
        e.stopPropagation();

        var personelId = $(this).data("personel-id");
        var badgeAdet = parseInt($(this).text().replace(/[^0-9]/g, ""), 10) || 0;
        if (!personelId) return;

        window.prefillHurdaIadeAdet = badgeAdet > 0 ? badgeAdet : null;
        $("#btnHurdaSayacIade").trigger("click");

        setTimeout(function () {
            $("#direct_kaski").prop("checked", false).trigger("change");
            var $personelSelect = $("#hurda_personel_id");
            if (!$personelSelect.length) return;
            if (!$personelSelect.find("option[value='" + personelId + "']").length) {
                $("#hurdaPersonelTum").prop("checked", true).trigger("change");
            }
            $personelSelect.val(personelId).trigger("change");
            if (window.prefillHurdaIadeAdet > 0) {
                setTimeout(function () { $("#hurda_iade_adet").val(window.prefillHurdaIadeAdet); }, 350);
            }
        }, 250);
    });

    $(document).on("click", ".personel-tarih-row", function () {
        var $row = $(this);
        if ($row.hasClass("expanded")) {
            $row.removeClass("expanded").find(".expand-chevron").css("transform", "rotate(0deg)");
            $row.next(".personel-detail-row").remove();
            return;
        }

        $(".personel-tarih-row.expanded").each(function () {
            $(this).removeClass("expanded").find(".expand-chevron").css("transform", "rotate(0deg)");
            $(this).next(".personel-detail-row").remove();
        });

        $row.addClass("expanded").find(".expand-chevron").css("transform", "rotate(90deg)");
        var $detailRow = $('<tr class="personel-detail-row"><td colspan="7" class="p-3 text-center text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Detaylar yükleniyor...</td></tr>');
        $row.after($detailRow);

        $.post(apiUrl, { action: "sayac-personel-daily-details", personel_id: $row.data("personel-id"), date: $row.data("date") }, function (res) {
            if (res.status !== "success" || !res.data) {
                $detailRow.find("td").html('<span class="text-danger">Veri yüklenemedi.</span>');
                return;
            }
            if (res.data.length === 0) {
                $detailRow.find("td").html('<span class="text-muted">Bu tarihte detay bulunamadı.</span>');
                return;
            }
            var html = '<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0 text-start">' +
                '<thead class="table-light"><tr><th>Saat</th><th class="text-center">İşlem</th><th>Sayaç</th><th>Seri No</th><th class="text-center">Durum</th></tr></thead><tbody>';
            res.data.forEach(function (d) {
                html += "<tr>" +
                    "<td>" + escapeHtml(d.tarih) + "</td>" +
                    '<td class="text-center">' + d.tip + "</td>" +
                    "<td>" + escapeHtml(d.demirbas) + "</td>" +
                    '<td class="text-nowrap">' + escapeHtml(d.seri_no) + "</td>" +
                    '<td class="text-center">' + d.durum_badge + "</td>" +
                    "</tr>";
            });
            html += "</tbody></table></div>";
            $detailRow.find("td").removeClass("text-center text-muted").html(html);
        }, "json").fail(function () {
            $detailRow.find("td").html('<span class="text-danger">Sunucu hatası.</span>');
        });
    });

    // =============================================
    // HAREKET SİLME
    // =============================================
    $(document).on("click", ".hareket-sil-btn", function (e) {
        e.stopPropagation();
        var hareketId = $(this).data("id");
        Swal.fire({
            title: "Emin misiniz?",
            text: "Bu hareket kaydı silinecek!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            confirmButtonText: "Evet, Sil",
            cancelButtonText: "İptal",
        }).then(function (result) {
            if (!result.isConfirmed) return;
            $.post(apiUrl, { action: "hareket-sil", hareket_id: hareketId }, function (res) {
                if (res.status === "success") {
                    Swal.fire("Silindi", res.message, "success");
                    reloadAllTables();
                } else {
                    Swal.fire("Hata", res.message, "error");
                }
            }, "json");
        });
    });

    // =============================================
    // TOPLU SAYAÇ SİLME
    // =============================================
    $(document).on("click", "#btnTopluSilSayac", function () {
        var selected = getAktifSeciliIdler();
        if (selected.length === 0) {
            Swal.fire("Uyarı", "Lütfen silinecek kayıtları seçin.", "warning");
            return;
        }
        Swal.fire({
            title: "Emin misiniz?",
            text: "Seçili " + formatSayi(selected.length) + " kayıt silinecek!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            confirmButtonText: "Evet, Sil",
            cancelButtonText: "İptal",
        }).then(function (result) {
            if (!result.isConfirmed) return;

            Swal.fire({
                title: "Lütfen Bekleyiniz...",
                text: "Seçili " + formatSayi(selected.length) + " kayıt siliniyor...",
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: function () { Swal.showLoading(); },
            });

            var postData = {
                action: "bulk-demirbas-sil",
                ids: JSON.stringify(selected),
                all_filtered: isTumuSecildi ? 1 : 0,
            };
            if (isTumuSecildi && tables.depo) {
                postData = $.extend(tables.depo.ajax.params(), postData, { tab: "sayac_bizim_depo" });
            }

            $.post(apiUrl, postData, function (res) {
                Swal.close();
                if (res.status === "success") {
                    Swal.fire("Başarılı", res.message, "success");
                    clearSayacSelection();
                    reloadAllTables();
                } else {
                    Swal.fire("Hata", res.message, "error");
                }
            }, "json").fail(function () {
                Swal.fire("Hata", "Sunucu hatası oluştu.", "error");
            });
        });
    });

    // =============================================
    // HAREKET TOPLU SEÇİM / SİLME
    // =============================================
    function getAktifSeciliHareketIdleri() {
        if (isHareketTumuSecildi && globalSeciliHareketIds.length > 0) {
            return globalSeciliHareketIds;
        }
        return getSelectedIds(".hareket-select");
    }

    function updateHareketSelectionInfo() {
        var selectedOnPage = $(".hareket-select:checked").length;
        var totalOnPage = $(".hareket-select").length;
        var $wrapper = $("#hareketTable_wrapper");

        if (isHareketTumuSecildi) {
            renderSelectionBar($wrapper, "hareketSecimInfo", true,
                '<div class="selection-info-status"><i class="bx bx-check-circle me-1"></i> Filtrelenen tüm <strong class="mx-1">' + formatSayi(globalSeciliHareketIds.length) + "</strong> hareket kaydı seçildi</div>" +
                '<div class="selection-info-actions"><button type="button" id="hareketSecimTemizle" class="selection-action-btn selection-action-btn-danger"><i class="bx bx-x"></i> Temizle</button></div>');
        } else if (selectedOnPage > 0) {
            renderSelectionBar($wrapper, "hareketSecimInfo", false,
                '<div class="selection-info-status"><i class="bx bx-info-circle me-1"></i> Sayfadan <strong class="mx-1">' + selectedOnPage + "</strong> / " + totalOnPage + " hareket kaydı seçildi</div>" +
                '<div class="selection-info-actions">' +
                '<button type="button" id="hareketSecimTumuFiltre" class="selection-action-btn"><i class="bx bx-check-square"></i> Tüm Filtrelenenleri Seç</button>' +
                '<button type="button" id="hareketSecimTemizle" class="selection-action-btn selection-action-btn-danger"><i class="bx bx-x"></i> Temizle</button>' +
                "</div>");
        } else {
            renderSelectionBar($wrapper, "hareketSecimInfo", false, "");
        }

        $("#selectAllHareket").prop("checked", selectedOnPage > 0 && selectedOnPage === totalOnPage);

        var hasSecim = selectedOnPage > 0 || isHareketTumuSecildi;
        var showBtn = hasSecim && activeTabKey() === "hareket";
        $("#btnTopluSilHareket").toggleClass("d-none", !showBtn).toggleClass("d-flex", showBtn);
    }

    $(document).on("change", "#selectAllHareket", function () {
        if (!$(this).prop("checked")) {
            isHareketTumuSecildi = false;
            globalSeciliHareketIds = [];
        }
        $(".hareket-select").prop("checked", $(this).prop("checked")).each(function () {
            $(this).closest("tr").toggleClass("table-active", $(this).prop("checked"));
        });
        updateHareketSelectionInfo();
    });

    $(document).on("change", ".hareket-select", function () {
        if (isHareketTumuSecildi && !$(this).prop("checked")) {
            isHareketTumuSecildi = false;
            globalSeciliHareketIds = [];
        }
        updateHareketSelectionInfo();
    });

    $(document).on("click", "#hareketSecimTumuFiltre", function () {
        if (!tables.hareket) return;
        var params = tables.hareket.ajax.params();
        params.action = "get-filtered-hareket-ids";
        params.status_filter = $('input[name="hareket-status-filter"]:checked').val() || "";

        var $btn = $(this);
        $btn.prop("disabled", true).html('<span class="spinner-border spinner-border-sm"></span> Bekleyiniz...');

        $.post(apiUrl, params, function (res) {
            if (res.status === "success") {
                globalSeciliHareketIds = res.ids || [];
                isHareketTumuSecildi = true;
                $(".hareket-select").prop("checked", true).closest("tr").addClass("table-active");
            }
            updateHareketSelectionInfo();
        }, "json");
    });

    $(document).on("click", "#hareketSecimTemizle", function () {
        isHareketTumuSecildi = false;
        globalSeciliHareketIds = [];
        $(".hareket-select").prop("checked", false).closest("tr").removeClass("table-active");
        $("#selectAllHareket").prop("checked", false);
        updateHareketSelectionInfo();
    });

    $(document).on("draw.dt", "#hareketTable", function () {
        if (isHareketTumuSecildi) {
            $(".hareket-select").prop("checked", true).closest("tr").addClass("table-active");
        }
        updateHareketSelectionInfo();
    });

    $(document).on("click", "#btnTopluSilHareket", function () {
        var selected = getAktifSeciliHareketIdleri();
        if (selected.length === 0) {
            Swal.fire("Uyarı", "Lütfen silinecek hareketleri seçin.", "warning");
            return;
        }
        Swal.fire({
            title: "Emin misiniz?",
            text: "Seçili " + formatSayi(selected.length) + " hareket kaydı silinecek!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            confirmButtonText: "Evet, Sil",
            cancelButtonText: "İptal",
        }).then(function (result) {
            if (!result.isConfirmed) return;

            Swal.fire({
                title: "Lütfen Bekleyiniz...",
                text: "İşlem yapılıyor...",
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: function () { Swal.showLoading(); },
            });

            var postData = {
                action: "bulk-hareket-sil",
                ids: JSON.stringify(selected),
                all_filtered: isHareketTumuSecildi ? 1 : 0,
            };
            if (isHareketTumuSecildi && tables.hareket) {
                postData = $.extend(tables.hareket.ajax.params(), postData, {
                    status_filter: $('input[name="hareket-status-filter"]:checked').val() || "",
                });
            }

            $.post(apiUrl, postData, function (res) {
                Swal.close();
                if (res.status === "success") {
                    Swal.fire("Başarılı", res.message, "success");
                    isHareketTumuSecildi = false;
                    globalSeciliHareketIds = [];
                    $("#selectAllHareket").prop("checked", false);
                    reloadAllTables();
                    updateHareketSelectionInfo();
                } else {
                    Swal.fire("Hata", res.message, "error");
                }
            }, "json");
        });
    });

    updateBulkActionButtons();
});
