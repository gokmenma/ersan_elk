(function ($) {
    "use strict";

    const API = "views/evrak-takip/tutanak-api.php";
    const VARSAYILAN_YETKILI = { ad: "EMEL ÇİNER", unvan: "İDARİ VE MALİ İŞLER MÜDÜRÜ" };

    const esc = (v) => $("<div>").text(v == null ? "" : String(v)).html();
    const tarihTr = (v) => (v ? v.split("-").reverse().join(".") : "");

    function bildir(tip, mesaj) {
        if (window.Swal) {
            Swal.fire({ icon: tip, title: mesaj, timer: tip === "success" ? 1600 : undefined, showConfirmButton: tip !== "success" });
        } else {
            alert(mesaj);
        }
    }

    const Tutanak = {
        modal: null,
        dosyaModal: null,
        sabitPersonel: "",
        sonrasi: null,

        init(sonrasi) {
            this.sonrasi = sonrasi;
            const el = document.getElementById("tutanakModal");
            if (!el || this.el === el) return;
            if (this.modal) {
                this.modal.dispose();
                this.dosyaModal.dispose();
            }
            this.el = el;
            this.modal = new bootstrap.Modal(el);
            this.dosyaModal = new bootstrap.Modal(document.getElementById("tutanakDosyaModal"));
            this.sabitPersonel = el.dataset.sabitPersonel || "";

            $("#tutanakModal .select2").each(function () {
                $(this).select2({ dropdownParent: $("#tutanakModal"), width: "100%" });
            });

            $("#tutanak_turu").on("change", () => this.gruplariGoster());
            $("#tutanak_personel_id").on("change", () => this.bagliYukle());
            $("#tutanakForm").on("submit", (e) => this.kaydet(e));
            $("#tutanakDosyaForm").on("submit", (e) => this.dosyaYukle(e));
        },

        gruplariGoster() {
            const tur = $("#tutanak_turu").val();
            $("#tutanakModal .tutanak-grup").each(function () {
                const turler = String(this.dataset.turler || "").split(",");
                $(this).toggleClass("d-none", !turler.includes(tur));
            });
        },

        bagliYukle(secilen) {
            const personel = $("#tutanak_personel_id").val();
            const $s = $("#ust_tutanak_id");
            $s.empty().append(new Option("Bağlı tutanak yok", "", false, false));
            if (!personel) {
                $s.trigger("change.select2");
                return $.Deferred().resolve().promise();
            }
            return $.post(API, { action: "tutanak-bagli-listele", personel_id: personel }, null, "json").done((r) => {
                (r.data || []).forEach((o) => $s.append(new Option(o.text, o.id, false, o.id === secilen)));
                $s.trigger("change.select2");
            });
        },

        yeni(personel) {
            const f = document.getElementById("tutanakForm");
            f.reset();
            $("#tutanak_id").val("");
            $("#tutanakModalLabel").text("Yeni Tutanak");
            const p = personel || this.sabitPersonel || "";
            $("#tutanak_personel_id").val(p).trigger("change.select2");
            $("#tutanak_personel_id").prop("disabled", !!this.sabitPersonel);
            $("#tutanak_turu").val("olay_tespit").trigger("change.select2");
            $("#duzenleyen_ad").val(VARSAYILAN_YETKILI.ad);
            $("#duzenleyen_unvan").val(VARSAYILAN_YETKILI.unvan);
            $("#savunma_suresi_gun").val(3);
            this.gruplariGoster();
            this.bagliYukle();
            this.modal.show();
        },

        duzenle(id) {
            $.post(API, { action: "tutanak-detay", id }, null, "json").done((r) => {
                if (r.status !== "success") return bildir("error", r.message || "Tutanak alınamadı.");
                const d = r.data;
                const f = document.getElementById("tutanakForm");
                f.reset();
                $("#tutanak_id").val(d.id);
                $("#tutanakModalLabel").text("Tutanağı Düzenle");
                $("#tutanak_personel_id").val(d.personel_id).trigger("change.select2").prop("disabled", true);
                $("#tutanak_turu").val(d.tutanak_turu).trigger("change.select2");
                ["duzenleme_tarihi", "duzenleme_yeri", "olay_tarihi", "konu", "olay_aciklamasi", "zarar_etki", "savunma_suresi_gun",
                    "teblig_tarihi", "duzenleyen_ad", "duzenleyen_unvan", "sorumlu_ad", "sorumlu_unvan",
                    "tanik1_ad", "tanik1_tc", "tanik1_gorev", "tanik2_ad", "tanik2_tc", "tanik2_gorev"].forEach((k) => $("#" + k).val(d[k] || ""));
                ["duzenleme_saati", "olay_saati", "teblig_saati"].forEach((k) => $("#" + k).val(d[k] ? String(d[k]).substring(0, 5) : ""));
                $("#imza_imtina").prop("checked", parseInt(d.imza_imtina, 10) === 1);
                this.gruplariGoster();
                this.bagliYukle(d.ust_tutanak_id).always(() => this.modal.show());
            }).fail(() => bildir("error", "Tutanak alınamadı."));
        },

        kaydet(e) {
            e.preventDefault();
            if (!$("#tutanak_personel_id").val()) return bildir("warning", "Lütfen personel seçiniz.");
            const $btn = $("#btnTutanakKaydet").prop("disabled", true);
            const veri = $("#tutanakForm").serializeArray();
            if (!veri.some((x) => x.name === "personel_id")) {
                veri.push({ name: "personel_id", value: $("#tutanak_personel_id").val() });
            }
            $.post(API, $.param(veri), null, "json").done((r) => {
                if (r.status === "success") {
                    this.modal.hide();
                    bildir("success", r.message);
                    if (typeof this.sonrasi === "function") this.sonrasi();
                } else {
                    bildir("error", r.message || "Kaydedilemedi.");
                }
            }).fail((x) => bildir("error", (x.responseJSON && x.responseJSON.message) || "Kaydedilemedi."))
                .always(() => $btn.prop("disabled", false));
        },

        dosyaAc(id) {
            $("#tutanak_dosya_id").val(id);
            $("#tutanak_dosya").val("");
            this.dosyaModal.show();
        },

        dosyaYukle(e) {
            e.preventDefault();
            $.ajax({
                url: API, type: "POST", data: new FormData(e.target), processData: false, contentType: false, dataType: "json",
            }).done((r) => {
                if (r.status === "success") {
                    this.dosyaModal.hide();
                    bildir("success", r.message);
                    if (typeof this.sonrasi === "function") this.sonrasi();
                } else {
                    bildir("error", r.message || "Yüklenemedi.");
                }
            }).fail((x) => bildir("error", (x.responseJSON && x.responseJSON.message) || "Yüklenemedi."));
        },

        sil(id) {
            const calistir = () => $.post(API, { action: "tutanak-sil", id }, null, "json").done((r) => {
                if (r.status === "success") {
                    bildir("success", r.message);
                    if (typeof this.sonrasi === "function") this.sonrasi();
                } else {
                    bildir("error", r.message || "Silinemedi.");
                }
            }).fail(() => bildir("error", "Silinemedi."));
            if (!window.Swal) return confirm("Tutanak silinsin mi?") && calistir();
            Swal.fire({ icon: "warning", title: "Tutanak silinsin mi?", text: "Bağlı evrak takip kaydı da silinir.", showCancelButton: true, confirmButtonText: "Sil", cancelButtonText: "Vazgeç" })
                .then((s) => s.isConfirmed && calistir());
        },

        eylemHtml(r) {
            const dosya = r.dosya_var
                ? `<a href="${esc(r.dosya_url)}" target="_blank" rel="noopener" class="btn btn-subtle-success table-action-btn" title="İmzalı Dosya"><i class="bx bx-paperclip"></i></a>`
                : "";
            return `<div class="action-btn-group d-flex justify-content-center gap-1">
                <a href="${esc(r.yazdir_url)}" target="_blank" rel="noopener" class="btn btn-subtle-primary table-action-btn" title="Yazdır"><i class="bx bx-printer"></i></a>
                ${dosya}
                <button type="button" class="btn btn-subtle-info table-action-btn tutanak-dosya-btn" data-id="${esc(r.id)}" title="İmzalı Dosya Yükle"><i class="bx bx-upload"></i></button>
                <button type="button" class="btn btn-subtle-warning table-action-btn tutanak-duzenle-btn" data-id="${esc(r.id)}" title="Düzenle"><i class="bx bx-edit"></i></button>
                <button type="button" class="btn btn-subtle-danger table-action-btn tutanak-sil-btn" data-id="${esc(r.id)}" title="Sil"><i class="bx bx-trash"></i></button>
            </div>`;
        },

        satirOlaylari(kapsam) {
            $(document).off("click.tutanak", kapsam + " .tutanak-duzenle-btn").on("click.tutanak", kapsam + " .tutanak-duzenle-btn", (e) => this.duzenle($(e.currentTarget).data("id")));
            $(document).off("click.tutanakdosya", kapsam + " .tutanak-dosya-btn").on("click.tutanakdosya", kapsam + " .tutanak-dosya-btn", (e) => this.dosyaAc($(e.currentTarget).data("id")));
            $(document).off("click.tutanaksil", kapsam + " .tutanak-sil-btn").on("click.tutanaksil", kapsam + " .tutanak-sil-btn", (e) => this.sil($(e.currentTarget).data("id")));
        },
    };

    window.Tutanak = Tutanak;

    $(function () {
        const tabloEl = $("#tutanakTable");
        if (!tabloEl.length) return;

        const anahtar = "evrak_tutanak_summary_cards_state";
        const $toggle = $("#btnToggleSummaryCards");
        const guncelle = () => {
            const gizli = $("html").hasClass("tutanak-summary-hidden");
            $toggle.attr("aria-expanded", !gizli).attr("title", gizli ? "Özet Kartları Göster" : "Özet Kartları Gizle")
                .attr("aria-label", gizli ? "Özet kartlarını göster" : "Özet kartlarını gizle")
                .find("i").attr("class", gizli ? "bx bx-chevron-down" : "bx bx-chevron-up");
        };
        guncelle();
        $toggle.on("click", () => {
            const gizle = !$("html").hasClass("tutanak-summary-hidden");
            $("html").toggleClass("tutanak-summary-hidden", gizle);
            try { localStorage.setItem(anahtar, gizle ? "hidden" : "visible"); } catch (e) { }
            guncelle();
        });

        let turFiltre = "";

        const tablo = tabloEl.DataTable(applyLengthStateSave({
            ...getDatatableOptions(),
            processing: true,
            serverSide: true,
            order: [[1, "desc"]],
            ajax: {
                url: API,
                type: "POST",
                data: (d) => { d.action = "tutanak-listele"; d.tur_filtre = turFiltre; },
                dataSrc: (json) => {
                    const s = json.summary || {};
                    $("#stat_toplam").text(s.toplam || 0);
                    $("#stat_olay").text(s.olay_tespit || 0);
                    $("#stat_savunma").text(s.savunma_istemi || 0);
                    $("#stat_devam").text(s.suresi_devam || 0);
                    $("#stat_imtina").text(s.imtina || 0);
                    $("#stat_imzasiz").text(s.imzasiz || 0);
                    return json.data || [];
                },
            },
            columns: [
                { data: "sira", orderable: false, searchable: false, className: "text-center", render: (v) => `<span class="row-index-badge">${esc(v)}</span>` },
                { data: "tarih", render: (v, t, r) => t === "display" ? `${esc(tarihTr(v))}${r.saat ? ` <span class="text-muted font-size-11">${esc(r.saat)}</span>` : ""}` : v },
                { data: "personel_adi", render: (v) => `<span class="fw-medium">${esc(v)}</span>` },
                { data: "tur", render: (v, t, r) => t === "display" ? `<span class="badge bg-${esc(r.tur_renk)}-subtle text-${esc(r.tur_renk)} border border-${esc(r.tur_renk)}-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">${esc(r.tur_etiket)}</span>` : v },
                { data: "konu", render: (v) => `<span class="text-secondary font-size-12">${esc(v)}</span>` },
                { data: "evrak_no", render: (v) => v ? `<span class="badge-stat-tag">${esc(v)}</span>` : "" },
                { data: "savunma_son_tarihi", render: (v) => v ? esc(tarihTr(v)) : "" },
                { data: "dosya_var", orderable: false, searchable: false, className: "text-center", render: (v) => v ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Yüklü</span>' : '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Bekliyor</span>' },
                { data: null, orderable: false, searchable: false, className: "text-center", width: "170px", render: (v, t, r) => Tutanak.eylemHtml(r) },
            ],
            createdRow: (row, data) => $(row).css("cursor", "pointer").data("tutanak", data),
        }));

        Tutanak.init(() => tablo.ajax.reload(null, false));
        Tutanak.satirOlaylari("#tutanakTable");

        tabloEl.on("click", "tbody tr", function (e) {
            if ($(e.target).closest("td:last-child, a, button").length) return;
            const d = $(this).data("tutanak");
            if (d) Tutanak.duzenle(d.id);
        });

        $("#btnYeniTutanak").on("click", () => Tutanak.yeni());

        $(".status-quick-filter").on("click", function () {
            turFiltre = String($(this).data("tur") || "");
            $(".status-quick-filter").removeClass("active");
            $(this).addClass("active");
            tablo.ajax.reload();
        });
    });

})(jQuery);
