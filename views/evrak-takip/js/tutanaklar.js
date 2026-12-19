(function ($) {
    "use strict";

    const API = "views/evrak-takip/tutanak-api.php";
    const VARSAYILAN_YETKILI = { ad: "EMEL ÇİNER", unvan: "İDARİ VE MALİ İŞLER MÜDÜRÜ" };

    const TUR_META = {
        olay_tespit: { renk: "danger", ikon: "bx bx-error-circle", bilgi: "Çalışanın olay veya durumunu tespit eder. İmzalı nüsha yüklenince evrak takibe numara alarak kaydedilir." },
        savunma_istemi: { renk: "warning", ikon: "bx bx-envelope", bilgi: "Çalışandan yazılı savunma ister; tebliğ tarihinden itibaren savunma süresi işler." },
        tebellug_imtina: { renk: "info", ikon: "bx bx-block", bilgi: "Çalışan tebligatı teslim almaktan imtina ettiğinde, tanıklar huzurunda düzenlenir." },
        savunma_imtina: { renk: "secondary", ikon: "bx bx-user-x", bilgi: "Süre içinde savunma verilmediğinde veya verilmekten imtina edildiğinde düzenlenir." },
    };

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
            $("#tutanak_turu").on("change", () => { this.gruplariGoster(); this.hataTemizle(); });
            this.yardimcilar(el);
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

        yardimcilar(el) {
            const self = this;
            $(el).on("input", "[data-sayac]", function () { self.sayacGuncelle(this); });
            $(el).on("input", ".tn-tc", function () { this.value = this.value.replace(/\D/g, "").slice(0, 11); });
            $(el).on("input change", ".is-invalid", function () { self.hataKaldir(this); });
            $(el).on("change", "#tutanak_personel_id", function () { self.hataKaldir(this); });
            $("#btnTanik2Ekle").on("click", () => { this.tanik2Ac(true); $("#tanik2_ad").trigger("focus"); });
            $("#btnTanik2Kaldir").on("click", () => { $("#tanik2_ad, #tanik2_tc, #tanik2_gorev").val(""); this.tanik2Ac(false); });
            $(el).on("keydown", (e) => {
                if ((e.ctrlKey || e.metaKey) && e.key === "Enter") { e.preventDefault(); $("#tutanakForm").trigger("submit"); }
            });
            el.addEventListener("shown.bs.modal", () => this.ilkAlanaOdaklan());
        },

        tanik2Ac(ac) {
            $("#tanik2Alanlar").toggleClass("d-none", !ac);
            $("#btnTanik2Ekle").toggleClass("d-none", ac);
            $("#btnTanik2Kaldir").toggleClass("d-none", !ac);
        },

        tanik2Durum() {
            const dolu = ["tanik2_ad", "tanik2_tc", "tanik2_gorev"].some((k) => String($("#" + k).val() || "").trim() !== "");
            this.tanik2Ac(dolu);
        },

        sayacGuncelle(alan) {
            const max = parseInt(alan.dataset.sayac, 10) || 0;
            const $s = $('[data-sayac-for="' + alan.id + '"]');
            $s.text(alan.value.length + " / " + max).toggleClass("tn-sayac-dolu", max > 0 && alan.value.length >= max * 0.9);
        },

        sayaclariYenile() {
            $("#tutanakModal [data-sayac]").each((_, a) => this.sayacGuncelle(a));
        },

        hataGoster(id, mesaj) {
            const $el = $("#" + id);
            $el.addClass("is-invalid").closest(".form-floating, .form-floating-select2, .col-md-6, .col-md-3, .col-md-4, .col-12").first().addClass("tn-invalid");
            $el.next(".select2-container").addClass("tn-invalid");
            const $e = $('.tn-error[data-for="' + id + '"]');
            if (mesaj) $e.text(mesaj);
            $e.addClass("show");
        },

        hataKaldir(el) {
            const id = el.id;
            $(el).removeClass("is-invalid");
            $('.tn-error[data-for="' + id + '"]').removeClass("show");
            $(el).next(".select2-container").removeClass("tn-invalid");
        },

        hataTemizle() {
            $("#tutanakModal .is-invalid").removeClass("is-invalid");
            $("#tutanakModal .tn-invalid").removeClass("tn-invalid");
            $("#tutanakModal .tn-error").removeClass("show");
        },

        dogrula() {
            this.hataTemizle();
            const tur = $("#tutanak_turu").val();
            const hatalar = [];
            if (!$("#tutanak_personel_id").val()) hatalar.push("tutanak_personel_id");
            if (!String($("#duzenleme_tarihi").val() || "").trim()) hatalar.push("duzenleme_tarihi");
            if (["olay_tespit", "savunma_istemi", "savunma_imtina"].includes(tur) && !String($("#olay_aciklamasi").val() || "").trim()) hatalar.push("olay_aciklamasi");
            if (tur === "savunma_istemi" && !String($("#teblig_tarihi").val() || "").trim()) hatalar.push("teblig_tarihi");
            ["tanik1_tc", "tanik2_tc"].forEach((k) => {
                const v = String($("#" + k).val() || "");
                if (v !== "" && v.length !== 11 && !$("#" + k).closest(".d-none").length) hatalar.push(k);
            });
            hatalar.forEach((id) => this.hataGoster(id));
            if (hatalar.length) {
                const hedef = document.getElementById(hatalar[0]);
                if (hedef) {
                    hedef.scrollIntoView({ behavior: "smooth", block: "center" });
                    if ($(hedef).hasClass("select2-hidden-accessible")) { $(hedef).next(".select2-container").find(".select2-selection").trigger("focus"); } else { hedef.focus({ preventScroll: true }); }
                }
            }
            return hatalar.length === 0;
        },

        ilkAlanaOdaklan() {
            const $p = $("#tutanak_personel_id");
            if (!$p.val() && !$p.prop("disabled")) return $p.select2("open");
            const $hedef = $("#olay_aciklamasi:visible, #teblig_tarihi:visible").first();
            if ($hedef.length && !$("#tutanak_id").val()) $hedef.trigger("focus");
        },

        gruplariGoster() {
            const tur = $("#tutanak_turu").val();
            $("#tutanakModal .tutanak-grup").each(function () {
                const turler = String(this.dataset.turler || "").split(",");
                $(this).toggleClass("d-none", !turler.includes(tur));
            });
            const meta = TUR_META[tur] || TUR_META.olay_tespit;
            $("#tutanakHeader").removeClass("modal-header-danger modal-header-warning modal-header-info modal-header-primary").addClass("modal-header-" + (meta.renk === "secondary" ? "primary" : meta.renk));
            $("#tutanakHeaderIcon").attr("class", meta.ikon);
            $("#tutanakTurBilgi").attr("data-renk", meta.renk).find("span").text(meta.bilgi);
            $('[data-tn-baslik="olay"]').text(tur === "tebellug_imtina" ? "Konu" : tur === "savunma_imtina" ? "İmtina Bilgileri" : "Olay Bilgileri");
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
            $("#tutanakModalSubtitle").text("Yeni kayıt oluşturmak için bilgileri doldurun.");
            const p = personel || this.sabitPersonel || "";
            $("#tutanak_personel_id").val(p).trigger("change.select2");
            $("#tutanak_personel_id").prop("disabled", !!this.sabitPersonel);
            $("#tutanak_turu").val("olay_tespit").trigger("change.select2");
            $("#duzenleyen_ad").val(VARSAYILAN_YETKILI.ad);
            $("#duzenleyen_unvan").val(VARSAYILAN_YETKILI.unvan);
            $("#savunma_suresi_gun").val(3);
            this.hataTemizle();
            this.tanik2Durum();
            this.sayaclariYenile();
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
                $("#tutanakModalSubtitle").text("Kayıt bilgilerini aşağıdan güncelleyebilirsiniz.");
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
                this.hataTemizle();
                this.tanik2Durum();
                this.sayaclariYenile();
                this.gruplariGoster();
                this.bagliYukle(d.ust_tutanak_id).always(() => this.modal.show());
            }).fail(() => bildir("error", "Tutanak alınamadı."));
        },

        kaydet(e) {
            e.preventDefault();
            if (!this.dogrula()) return;
            const $btn = $("#btnTutanakKaydet").prop("disabled", true).data("html", $("#btnTutanakKaydet").html())
                .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Kaydediliyor');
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
                .always(() => $btn.prop("disabled", false).html($btn.data("html")));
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
