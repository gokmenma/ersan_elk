(function ($) {
    "use strict";

    const API = "views/evrak-takip/tutanak-api.php";
    const VARSAYILAN_YETKILI = { ad: "EMEL ÇİNER", unvan: "İDARİ VE MALİ İŞLER MÜDÜRÜ" };

    const tarihTr = (v) => (v ? String(v).split("-").reverse().join(".") : "");
    const esc = (v) => $("<div>").text(v == null ? "" : String(v)).html();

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

            if (typeof flatpickr !== "undefined") {
                $("#tutanakModal .tutanak-tarih").each(function () {
                    flatpickr(this, { dateFormat: "d.m.Y", allowInput: true, locale: "tr", disableMobile: true });
                });
            }
            if (typeof flatpickr !== "undefined") {
                $("#tutanakModal .tutanak-saat").each(function () {
                    flatpickr(this, { enableTime: true, noCalendar: true, dateFormat: "H:i", time_24hr: true, allowInput: true, locale: "tr", disableMobile: true });
                });
            }
            $("#tutanak_turu").on("change", () => this.gruplariGoster());
            $("#tutanak_personel_id").on("change", () => this.bagliYukle());
            $("#tutanakForm").on("submit", (e) => this.kaydet(e));
            $("#tutanakDosyaForm").on("submit", (e) => this.dosyaYukle(e));
        },

        tarihYaz(id, ymd) {
            const el = document.getElementById(id);
            const deger = tarihTr(ymd);
            if (el._flatpickr) {
                if (deger) { el._flatpickr.setDate(deger, false, "d.m.Y"); } else { el._flatpickr.clear(); }
            } else {
                el.value = deger;
            }
        },

        saatYaz(id, saat) {
            const el = document.getElementById(id);
            const deger = saat ? String(saat).substring(0, 5) : "";
            if (el._flatpickr) {
                if (deger) { el._flatpickr.setDate(deger, false, "H:i"); } else { el._flatpickr.clear(); }
            } else {
                el.value = deger;
            }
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
            const simdi = new Date();
            this.tarihYaz("duzenleme_tarihi", simdi.getFullYear() + "-" + String(simdi.getMonth() + 1).padStart(2, "0") + "-" + String(simdi.getDate()).padStart(2, "0"));
            this.saatYaz("duzenleme_saati", String(simdi.getHours()).padStart(2, "0") + ":" + String(simdi.getMinutes()).padStart(2, "0"));
            this.saatYaz("olay_saati", "");
            this.saatYaz("teblig_saati", "");
            this.tarihYaz("olay_tarihi", "");
            this.tarihYaz("teblig_tarihi", "");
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
                if (!$("#tutanak_turu option[value='" + d.tutanak_turu + "']").length) {
                    $("#tutanak_turu").append(new Option("Yazılı Savunmaya Davet ve İhtar Yazısı", d.tutanak_turu));
                }
                $("#tutanak_turu").val(d.tutanak_turu).trigger("change.select2");
                ["duzenleme_yeri", "konu", "olay_aciklamasi", "zarar_etki", "savunma_suresi_gun",
                    "duzenleyen_ad", "duzenleyen_unvan", "sorumlu_ad", "sorumlu_unvan",
                    "tanik1_ad", "tanik1_tc", "tanik1_gorev", "tanik2_ad", "tanik2_tc", "tanik2_gorev"].forEach((k) => $("#" + k).val(d[k] || ""));
                ["duzenleme_tarihi", "olay_tarihi", "teblig_tarihi"].forEach((k) => this.tarihYaz(k, d[k]));
                ["duzenleme_saati", "olay_saati", "teblig_saati"].forEach((k) => this.saatYaz(k, d[k]));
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

        satirOlaylari(kapsam) {
            $(document).off("click.tutanak", kapsam + " .tutanak-duzenle-btn").on("click.tutanak", kapsam + " .tutanak-duzenle-btn", (e) => this.duzenle($(e.currentTarget).data("id")));
            $(document).off("click.tutanakdosya", kapsam + " .tutanak-dosya-btn").on("click.tutanakdosya", kapsam + " .tutanak-dosya-btn", (e) => this.dosyaAc($(e.currentTarget).data("id")));
            $(document).off("click.tutanaksil", kapsam + " .tutanak-sil-btn").on("click.tutanaksil", kapsam + " .tutanak-sil-btn", (e) => this.sil($(e.currentTarget).data("id")));
        },
    };

    window.Tutanak = Tutanak;

})(jQuery);
