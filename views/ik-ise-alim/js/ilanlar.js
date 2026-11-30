$(document).ready(function () {
    const API = 'views/ik-ise-alim/api.php';
    let durumFiltre = 'all';
    let aktifLink = null;
    let qrIndirilecek = null;

    const esc = (v) => $('<div>').text(v == null ? '' : String(v)).html();
    const durumRozet = {
        taslak: '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Taslak</span>',
        yayinda: '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Yayında</span>',
        kapali: '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Kapalı</span>'
    };

    const toggleBtn = $('#btnToggleSummaryCards');
    const updateToggleState = () => {
        const gizli = $('html').hasClass('ikilan-summary-hidden');
        toggleBtn.attr('aria-expanded', !gizli);
        toggleBtn.find('i').attr('class', gizli ? 'bx bx-chevron-down' : 'bx bx-chevron-up');
    };
    updateToggleState();
    toggleBtn.on('click', function () {
        const gizle = !$('html').hasClass('ikilan-summary-hidden');
        $('html').toggleClass('ikilan-summary-hidden', gizle);
        try { localStorage.setItem('ikilan_summary_cards_state', gizle ? 'hidden' : 'visible'); } catch (e) {}
        updateToggleState();
    });

    $('#ikilanModal .select2').select2({ dropdownParent: $('#ikilanModal'), width: '100%' });

    const tablo = $('#ikilanTable').DataTable(applyLengthStateSave({
        ...getDatatableOptions(),
        processing: true,
        serverSide: true,
        ajax: {
            url: API,
            type: 'POST',
            data: function (d) {
                d.action = 'ilan-ajax-list';
                d.durum_filtre = durumFiltre;
            },
            dataSrc: function (json) {
                const s = json.summary || {};
                $('#stat_toplam').text(s.toplam || 0);
                $('#stat_sub_toplam').text(`Taslak: ${s.taslak || 0} | Kapalı: ${s.kapali || 0}`);
                $('#stat_yayinda').text(s.yayinda || 0);
                $('#stat_taslak').text(s.taslak || 0);
                $('#stat_basvuru').text(s.basvuru || 0);
                return json.data;
            }
        },
        columns: [
            { data: null, className: 'text-center', width: '50px', orderable: false, searchable: false, render: (d, t, r, m) => m.row + m.settings._iDisplayStart + 1 },
            { data: 'baslik', render: (d) => `<span class="fw-semibold">${esc(d)}</span>` },
            { data: 'departman', render: (d) => esc(d || '-') },
            { data: 'durum', render: (d) => durumRozet[d] || esc(d) },
            { data: 'goruntuleme_sayisi', className: 'text-center', render: (d) => `<span class="badge bg-info-subtle text-info border border-info-subtle rounded-pill px-2 py-1 font-size-11"><i class="bx bx-show"></i> ${esc(d)}</span>` },
            { data: 'basvuru_sayisi', className: 'text-center', orderable: true },
            { data: 'olumlu_sayisi', className: 'text-center', render: (d) => `<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11">${esc(d)}</span>` },
            { data: 'created_at', render: (d) => esc((d || '').substring(0, 10).split('-').reverse().join('.')) },
            {
                data: null, className: 'text-center', width: '180px', orderable: false, searchable: false,
                render: (d, t, r) => `<div class="action-btn-group">
                    <a href="index.php?p=ik-ise-alim/basvurular&ilan=${encodeURIComponent(r.enc_id)}" class="btn btn-subtle-primary table-action-btn" title="Başvurular"><i class="bx bx-user-check"></i></a>
                    <button type="button" class="btn btn-subtle-success table-action-btn btn-ilan-paylas" data-id="${esc(r.enc_id)}" title="WhatsApp ile Paylaş"><i class="bx bxl-whatsapp"></i></button>
                    <button type="button" class="btn btn-subtle-info table-action-btn btn-ilan-qr" data-id="${esc(r.enc_id)}" title="QR Kod"><i class="mdi mdi-qrcode"></i></button>
                    <button type="button" class="btn btn-subtle-warning table-action-btn btn-ilan-duzenle" data-id="${esc(r.enc_id)}" title="Düzenle"><i class="bx bx-edit"></i></button>
                    <button type="button" class="btn btn-subtle-danger table-action-btn btn-ilan-sil" data-id="${esc(r.enc_id)}" title="Sil"><i class="bx bx-trash"></i></button>
                </div>`
            }
        ],
        createdRow: function (row) {
            $(row).find('td:not(:last-child)').attr('style', 'cursor: pointer !important');
        },
        order: [[7, 'desc']]
    }));

    $('.status-quick-filter').on('click', function () {
        durumFiltre = $(this).data('status');
        $('.status-quick-filter').removeClass('active');
        $(this).addClass('active');
        tablo.ajax.reload();
    });

    let sorular = [];
    let adim = 1;
    let duzenlenen = -1;

    const TIP_AD = { kisa: 'Kısa cevap', uzun: 'Uzun cevap', secenek: 'Seçenek', cok: 'Çoklu seçim' };
    const secenekliMi = (t) => t === 'secenek' || t === 'cok';
    const TIP_RENK = { kisa: 'info', uzun: 'secondary', secenek: 'warning', cok: 'success' };
    const seceneklerAyir = (metin) => [...new Set(String(metin || '').split(/[\n,;]+/).map((x) => x.trim().substring(0, 100)).filter(Boolean))].slice(0, 20);
    const tipDugmeleri = (aktif, sinif) => Object.keys(TIP_AD).map((t) => `<button type="button" class="btn btn-sm ${t === aktif ? 'btn-primary text-white' : 'btn-outline-secondary'} ${sinif}" data-tip="${t}">${TIP_AD[t]}</button>`).join('');

    const soruCiz = () => {
        const html = sorular.map((q, i) => {
            if (i === duzenlenen) {
                return `<div class="soru-satir duzenleniyor flex-wrap"><span class="no">${i + 1}</span><input type="text" class="form-control form-control-sm soru-duzenle-input" maxlength="300" value="${esc(q.soru)}" aria-label="Soruyu düzenle">
                    <button type="button" class="btn btn-subtle-success btn-ikon btn-soru-kaydet" data-i="${i}" title="Kaydet" aria-label="Kaydet"><i class="bx bx-check"></i></button>
                    <button type="button" class="btn btn-subtle-secondary btn-ikon btn-soru-iptal" title="Vazgeç" aria-label="Vazgeç"><i class="bx bx-undo"></i></button>
                    <div class="w-100 d-flex flex-wrap gap-2 ps-4" data-duzen-tip="${esc(q.tip)}"><div class="btn-group" role="group" aria-label="Soru tipi">${tipDugmeleri(q.tip, 'duzen-tip')}</div>
                    <input type="text" class="form-control form-control-sm flex-grow-1 duzen-secenek${secenekliMi(q.tip) ? '' : ' d-none'}" placeholder="Seçenekler (virgülle ayırın)" value="${esc((q.secenekler || []).join(', '))}" aria-label="Seçenekler"></div></div>`;
            }
            const sec = secenekliMi(q.tip) ? `<span class="d-block font-size-11 text-muted">${(q.secenekler || []).map(esc).join(' · ')}</span>` : '';
            return `<div class="soru-satir"><span class="no">${i + 1}</span><span class="metin">${esc(q.soru)}${sec}</span>
                <span class="badge bg-${TIP_RENK[q.tip]}-subtle text-${TIP_RENK[q.tip]} border border-${TIP_RENK[q.tip]}-subtle rounded-pill font-size-11">${TIP_AD[q.tip]}</span>
                <button type="button" class="btn btn-subtle-secondary btn-ikon btn-soru-yukari" data-i="${i}" title="Yukarı taşı" aria-label="Yukarı taşı"${i === 0 ? ' disabled' : ''}><i class="bx bx-chevron-up"></i></button>
                <button type="button" class="btn btn-subtle-secondary btn-ikon btn-soru-asagi" data-i="${i}" title="Aşağı taşı" aria-label="Aşağı taşı"${i === sorular.length - 1 ? ' disabled' : ''}><i class="bx bx-chevron-down"></i></button>
                <button type="button" class="btn btn-subtle-warning btn-ikon btn-soru-duzenle" data-i="${i}" title="Düzenle" aria-label="Soruyu düzenle"><i class="bx bx-edit"></i></button>
                <button type="button" class="btn btn-subtle-danger btn-ikon btn-soru-sil" data-i="${i}" title="Sil" aria-label="Soruyu sil"><i class="bx bx-trash"></i></button></div>`;
        }).join('');
        $('#soruListe').html(html || '<div class="soru-bos"><i class="bx bx-help-circle"></i> Henüz soru eklenmedi. Aşağıdan yazın veya hazır öneriyi seçin.</div>');
        $('#sorular').val(JSON.stringify(sorular));
        $('#soruSayac').text(`${sorular.length} soru`);
        const mevcut = sorular.map((q) => q.soru);
        $('.soru-oneri').each(function () { $(this).toggleClass('d-none', mevcut.includes($(this).data('soru'))); });
        if (duzenlenen >= 0) $('#soruListe .soru-duzenle-input').trigger('focus');
    };
    const yeniTip = () => $('#yeniSoruTip .btn-primary').data('tip') || 'kisa';
    const tipSec = ($grup, tip) => {
        $grup.find('[data-tip]').removeClass('btn-primary text-white').addClass('btn-outline-secondary');
        $grup.find(`[data-tip="${tip}"]`).removeClass('btn-outline-secondary').addClass('btn-primary text-white');
    };
    const soruEkle = (metin, tip, secenekler) => {
        const v = (metin !== undefined ? metin : $('#yeniSoru').val()).trim();
        if (!v) return;
        const t = tip || yeniTip();
        const sec = secenekler || (secenekliMi(t) ? seceneklerAyir($('#yeniSecenekler').val()) : []);
        if (secenekliMi(t) && sec.length < 2) { $('#yeniSecenekler').addClass('is-invalid').trigger('focus'); return; }
        $('#yeniSecenekler').removeClass('is-invalid');
        sorular.push({ soru: v, tip: t, secenekler: sec });
        if (metin === undefined) { $('#yeniSoru').val('').trigger('focus'); $('#yeniSecenekler').val(''); }
        soruCiz();
    };
    const duzenlemeKaydet = () => {
        if (duzenlenen < 0) return;
        const $satir = $('#soruListe .duzenleniyor');
        const v = $satir.find('.soru-duzenle-input').val().trim();
        const tip = $satir.find('.duzen-tip.btn-primary').data('tip') || sorular[duzenlenen].tip;
        const sec = secenekliMi(tip) ? seceneklerAyir($satir.find('.duzen-secenek').val()) : [];
        if (!v) { sorular.splice(duzenlenen, 1); }
        else if (secenekliMi(tip) && sec.length < 2) { $satir.find('.duzen-secenek').addClass('is-invalid').trigger('focus'); return; }
        else { sorular[duzenlenen] = { soru: v, tip: tip, secenekler: sec }; }
        duzenlenen = -1;
        soruCiz();
    };
    $('#btnSoruEkle').on('click', () => soruEkle());
    $('#yeniSoru, #yeniSecenekler').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); soruEkle(); } });
    $('#yeniSoruTip').on('click', '[data-tip]', function () {
        tipSec($('#yeniSoruTip'), $(this).data('tip'));
        $('#yeniSecenekWrap').toggleClass('d-none', !secenekliMi($(this).data('tip')));
    });
    $('#soruListe').on('click', '.duzen-tip', function () {
        const $satir = $(this).closest('.duzenleniyor');
        tipSec($satir.find('.btn-group'), $(this).data('tip'));
        $satir.find('.duzen-secenek').toggleClass('d-none', !secenekliMi($(this).data('tip')));
    });
    $('.soru-oneri').on('click', function () {
        const sec = String($(this).data('secenek') || '');
        soruEkle($(this).data('soru'), $(this).data('tip') || 'uzun', sec ? seceneklerAyir(sec) : []);
    });
    $('#soruListe').on('click', '.btn-soru-sil', function () { duzenlenen = -1; sorular.splice(parseInt($(this).data('i'), 10), 1); soruCiz(); });
    $('#soruListe').on('click', '.btn-soru-duzenle', function () { duzenlenen = parseInt($(this).data('i'), 10); soruCiz(); });
    $('#soruListe').on('click', '.btn-soru-kaydet', duzenlemeKaydet);
    $('#soruListe').on('click', '.btn-soru-iptal', function () { duzenlenen = -1; soruCiz(); });
    $('#soruListe').on('keydown', '.soru-duzenle-input, .duzen-secenek', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); duzenlemeKaydet(); }
        else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); duzenlenen = -1; soruCiz(); }
    });
    const soruTasi = (i, yon) => {
        const j = i + yon;
        if (j < 0 || j >= sorular.length) return;
        [sorular[i], sorular[j]] = [sorular[j], sorular[i]];
        soruCiz();
    };
    $('#soruListe').on('click', '.btn-soru-yukari', function () { soruTasi(parseInt($(this).data('i'), 10), -1); });
    $('#soruListe').on('click', '.btn-soru-asagi', function () { soruTasi(parseInt($(this).data('i'), 10), 1); });
    $('.kriter-chip[data-ekle]').on('click', function () {
        const alan = $('#ai_kriterleri');
        const mevcut = alan.val();
        alan.val(mevcut + (mevcut && !mevcut.endsWith('\n') ? '\n' : '') + $(this).data('ekle')).trigger('focus');
    });

    const formAlanlariUygula = (harita) => {
        $('.fo-satir').each(function () {
            const k = $(this).data('k');
            const d = harita && harita[k];
            const aktif = d ? !!d.aktif : true;
            $(this).find('.fo-a').prop('checked', aktif);
            $(this).find('.fo-z').prop('checked', aktif && (d ? !!d.zorunlu : $(this).closest('.fo-grup').data('grup') === 'kisisel')).prop('disabled', !aktif);
            $(this).toggleClass('fo-kapali', !aktif);
        });
        formAlanlariYaz();
    };
    const formAlanlariYaz = () => {
        const harita = {};
        $('.fo-satir').each(function () {
            const aktif = $(this).find('.fo-a').prop('checked');
            harita[$(this).data('k')] = { a: aktif ? 1 : 0, z: aktif && $(this).find('.fo-z').prop('checked') ? 1 : 0 };
        });
        $('#form_alanlari').val(JSON.stringify(harita));
    };
    $('.fo-grup').on('change', '.fo-a', function () {
        const $s = $(this).closest('.fo-satir');
        const aktif = $(this).prop('checked');
        $s.toggleClass('fo-kapali', !aktif);
        $s.find('.fo-z').prop('disabled', !aktif);
        if (!aktif) $s.find('.fo-z').prop('checked', false);
        formAlanlariYaz();
    });
    $('.fo-grup').on('change', '.fo-z', formAlanlariYaz);
    $('.fo-grup').on('click', '.fo-grup-ac, .fo-grup-kapat', function () {
        const ac = $(this).hasClass('fo-grup-ac');
        $(this).closest('.fo-grup').find('.fo-a').each(function () { $(this).prop('checked', ac).trigger('change'); });
    });

    const adimGoster = (n) => {
        adim = Math.min(4, Math.max(1, n));
        $('.ikm-panel').addClass('d-none').filter(`[data-adim="${adim}"]`).removeClass('d-none');
        $('.ikm-step').removeClass('active').filter(`[data-adim="${adim}"]`).addClass('active');
        $('#btnGeri').css('visibility', adim === 1 ? 'hidden' : 'visible');
        $('#btnIleri').toggle(adim < 4);
    };
    $('.ikm-step').on('click', function () { adimGoster(parseInt($(this).data('adim'), 10)); });
    $('#btnIleri').on('click', function () { adimGoster(adim + 1); });
    $('#btnGeri').on('click', function () { adimGoster(adim - 1); });

    const tarihAlan = document.getElementById('gecerlilik_tarihi');
    const tarihFp = window.flatpickr ? window.flatpickr(tarihAlan, { locale: 'tr', dateFormat: 'd.m.Y', allowInput: true, minDate: null, disableMobile: true, appendTo: document.getElementById('ikilanModal') }) : null;
    const trTarih = (iso) => (iso ? iso.split('-').reverse().join('.') : '');
    const isoTarih = (tr) => { const m = /^(\d{2})\.(\d{2})\.(\d{4})$/.exec((tr || '').trim()); return m ? `${m[3]}-${m[2]}-${m[1]}` : ''; };

    const formuSifirla = () => {
        $('#ikilanForm')[0].reset();
        duzenlenen = -1;
        if (tarihFp) tarihFp.clear();
        $('#ilan_id').val('');
        $('#durum').val('taslak').trigger('change.select2');
        sorular = [];
        formAlanlariUygula(null);
        tipSec($('#yeniSoruTip'), 'kisa');
        $('#yeniSecenekWrap').addClass('d-none');
        $('#yeniSecenekler').val('');
        soruCiz();
        adimGoster(1);
    };

    $('#btnYeniIlan').on('click', function () {
        formuSifirla();
        $('#ikilanModalLabel').text('Yeni İlan');
        $('#ikilanModal').modal('show');
    });

    const duzenleAc = (id) => {
        $.post(API, { action: 'ilan-getir', id: id }, function (res) {
            if (res.status !== 'success') { Swal.fire('Hata', res.message || 'İlan alınamadı.', 'error'); return; }
            formuSifirla();
            const d = res.data;
            $('#ilan_id').val(d.id);
            ['baslik', 'departman', 'gorev', 'calisma_yeri', 'aciklama', 'aranan_nitelikler', 'ai_kriterleri'].forEach((k) => $('#' + k).val(d[k] || ''));
            if (tarihFp) tarihFp.setDate(trTarih(d.gecerlilik_tarihi), false, 'd.m.Y'); else $('#gecerlilik_tarihi').val(trTarih(d.gecerlilik_tarihi));
            formAlanlariUygula(d.form_alanlari);
            sorular = Array.isArray(d.sorular) ? d.sorular.map((q) => ({ soru: q.soru, tip: q.tip, secenekler: q.secenekler || [] })) : [];
            soruCiz();
            $('#durum').val(d.durum).trigger('change.select2');
            $('#ikilanModalLabel').text('İlanı Düzenle');
            $('#ikilanModal').modal('show');
        }, 'json').fail(() => Swal.fire('Hata', 'İlan alınamadı.', 'error'));
    };

    $('#ikilanTable tbody').on('click', 'tr td:not(:last-child)', function () {
        const veri = tablo.row($(this).closest('tr')).data();
        if (veri) duzenleAc(veri.enc_id);
    });
    $('#ikilanTable tbody').on('click', '.btn-ilan-duzenle', function () { duzenleAc($(this).data('id')); });

    $('#ikilanForm').on('submit', function (e) {
        e.preventDefault();
        if (!$('#baslik').val().trim()) { adimGoster(1); $('#baslik').addClass('is-invalid').trigger('focus'); return; }
        $('#baslik').removeClass('is-invalid');
        duzenlemeKaydet();
        formAlanlariYaz();
        const tr = $('#gecerlilik_tarihi').val().trim();
        if (tr !== '' && !isoTarih(tr)) { adimGoster(1); Swal.fire('Uyarı', 'Son başvuru tarihi gg.aa.yyyy biçiminde olmalıdır.', 'warning'); return; }
        const veriDizi = $(this).serializeArray().map((o) => (o.name === 'gecerlilik_tarihi' ? { name: o.name, value: isoTarih(tr) } : o));
        const btn = $('#btnIlanKaydet').prop('disabled', true);
        $.post(API, $.param(veriDizi), function (res) {
            if (res.status === 'success') {
                $('#ikilanModal').modal('hide');
                tablo.ajax.reload(null, false);
                showToast(res.message, 'success');
            } else {
                Swal.fire('Hata', res.message || 'İlan kaydedilemedi.', 'error');
            }
        }, 'json').fail(() => Swal.fire('Hata', 'İlan kaydedilemedi.', 'error')).always(() => btn.prop('disabled', false));
    });

    $('#ikilanTable tbody').on('click', '.btn-ilan-sil', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'İlan silinsin mi?', text: 'İlan kapatılır ve başvuru bağlantısı çalışmaz; başvurular korunur.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Sil', cancelButtonText: 'Vazgeç' }).then((r) => {
            if (!r.isConfirmed) return;
            $.post(API, { action: 'ilan-sil', id: id }, function (res) {
                if (res.status === 'success') { tablo.ajax.reload(null, false); showToast(res.message, 'success'); }
                else Swal.fire('Hata', res.message || 'İlan silinemedi.', 'error');
            }, 'json');
        });
    });

    $('#ikilanTable tbody').on('click', '.btn-ilan-paylas', function () {
        const baslik = tablo.row($(this).closest('tr')).data().baslik;
        $.post(API, { action: 'ilan-link', id: $(this).data('id') }, function (res) {
            if (res.status !== 'success') { Swal.fire('Hata', res.message || 'Bağlantı alınamadı.', 'error'); return; }
            aktifLink = res.data;
            $('#linkIlanAd').text(baslik);
            $('#linkBalon').text(res.data.mesaj);
            $('#linkUrl').val(res.data.link);
            $('#linkTelefon').val('');
            $('#linkYayindaDegil').toggleClass('d-none', !!res.data.yayinda);
            $('#ikilanLinkModal').modal('show');
        }, 'json').fail(() => Swal.fire('Hata', 'Bağlantı alınamadı.', 'error'));
    });

    const dosyaAdiUret = (baslik) => 'is-ilani-qr-' + (String(baslik || 'ilan').replace(/İ/g, 'I').replace(/ı/g, 'i').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^A-Za-z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase().substring(0, 60) || 'ilan') + '.png';

    const qrKutuphane = (cb) => {
        if (window.qrcode) { cb(true); return; }
        const sc = document.createElement('script');
        sc.src = 'https://cdnjs.cloudflare.com/ajax/libs/qrcode-generator/1.4.4/qrcode.min.js';
        sc.onload = () => cb(true);
        sc.onerror = () => cb(false);
        document.head.appendChild(sc);
    };

    const logoluQrUret = (link, logoUrl, cb) => {
        qrKutuphane((ok) => {
            if (!ok) { cb(null); return; }
            try {
                const qr = window.qrcode(0, 'H');
                qr.addData(link);
                qr.make();
                const kaynak = new Image();
                kaynak.onerror = () => cb(null);
                kaynak.onload = () => {
                    const N = 1200;
                    const tuval = document.createElement('canvas');
                    tuval.width = N; tuval.height = N;
                    const c = tuval.getContext('2d');
                    c.fillStyle = '#fff'; c.fillRect(0, 0, N, N);
                    c.imageSmoothingEnabled = false;
                    c.drawImage(kaynak, 0, 0, N, N);
                    const bitir = (logo) => {
                        if (logo) {
                            const pay = Math.round(N * 0.015);
                            let lw = N * 0.26;
                            let lh = lw * logo.height / logo.width;
                            if (lh > N * 0.22) { lw = lw * (N * 0.22) / lh; lh = N * 0.22; }
                            c.fillStyle = '#fff';
                            c.fillRect((N - lw) / 2 - pay, (N - lh) / 2 - pay, lw + 2 * pay, lh + 2 * pay);
                            c.imageSmoothingEnabled = true;
                            c.drawImage(logo, (N - lw) / 2, (N - lh) / 2, lw, lh);
                        }
                        try { cb(tuval.toDataURL('image/png')); } catch (e) { cb(null); }
                    };
                    const logo = new Image();
                    logo.onload = () => bitir(logo);
                    logo.onerror = () => bitir(null);
                    logo.src = logoUrl;
                };
                kaynak.src = qr.createDataURL(10, 12);
            } catch (e) { cb(null); }
        });
    };

    const baslikEkle = (qrUrl, baslik, cb) => {
        const img = new Image();
        img.onerror = () => cb(qrUrl);
        img.onload = () => {
            try {
                const W = img.naturalWidth || 1200;
                const alan = Math.round(W * 0.2);
                const tuval = document.createElement('canvas');
                tuval.width = W; tuval.height = W + alan;
                const c = tuval.getContext('2d');
                c.fillStyle = '#fff'; c.fillRect(0, 0, W, W + alan);
                c.drawImage(img, 0, 0, W, W);
                const aile = getComputedStyle(document.body).fontFamily || 'Arial, sans-serif';
                const metin = String(baslik || '').toLocaleUpperCase('tr-TR');
                let boy = Math.round(W * 0.06);
                let satirlar = [];
                const sar = () => {
                    c.font = `700 ${boy}px ${aile}`;
                    const kelimeler = metin.split(/\s+/).filter(Boolean);
                    const out = []; let satir = '';
                    kelimeler.forEach((k) => { const t = satir ? satir + ' ' + k : k; if (c.measureText(t).width <= W * 0.9 || !satir) satir = t; else { out.push(satir); satir = k; } });
                    if (satir) out.push(satir);
                    return out;
                };
                satirlar = sar();
                while ((satirlar.length > 2 || satirlar.some((s) => c.measureText(s).width > W * 0.92)) && boy > W * 0.034) { boy -= 2; satirlar = sar(); }
                satirlar = satirlar.slice(0, 2);
                c.fillStyle = '#111'; c.textAlign = 'center'; c.textBaseline = 'middle';
                const satirYuk = boy * 1.2;
                const ilkY = W + alan / 2 - ((satirlar.length - 1) * satirYuk) / 2;
                satirlar.forEach((s, i) => c.fillText(s, W / 2, ilkY + i * satirYuk));
                cb(tuval.toDataURL('image/png'));
            } catch (e) { cb(qrUrl); }
        };
        img.src = qrUrl;
    };

    $('#ikilanTable tbody').on('click', '.btn-ilan-qr', function () {
        const baslik = tablo.row($(this).closest('tr')).data().baslik;
        const id = $(this).data('id');
        const img = $('#qrBuyukGorsel').addClass('d-none').off('load error');
        $('#qrBuyukYok').removeClass('d-none').text('QR oluşturuluyor...');
        $('#qrIlanAd').text(baslik);
        $('#btnQrIndir').prop('disabled', true);
        qrIndirilecek = null;
        $('#ikilanQrModal').modal('show');

        const goster = (veri) => {
            qrIndirilecek = veri;
            img.on('load', function () { img.removeClass('d-none'); $('#qrBuyukYok').addClass('d-none'); }).attr('src', veri.qr);
            $('#btnQrIndir').prop('disabled', false);
        };
        const yedekYol = () => {
            $.post(API, { action: 'ilan-link', id: id }, function (res) {
                if (res.status !== 'success' || !res.data.link) { $('#qrBuyukYok').text('QR oluşturulamadı.'); return; }
                $('#qrYayindaDegil').toggleClass('d-none', !!res.data.yayinda);
                logoluQrUret(res.data.qr_link || res.data.link, 'assets/images/logo.png', (url) => {
                    if (url) baslikEkle(url, baslik, (son) => goster({ qr: son, dosya_adi: dosyaAdiUret(baslik), link: res.data.link }));
                    else $('#qrBuyukYok').text('QR oluşturulamadı. Bağlantıyı kopyalayıp bir QR aracıyla üretebilirsiniz.');
                });
            }, 'json').fail(() => $('#qrBuyukYok').text('QR oluşturulamadı.'));
        };

        $.post(API, { action: 'ilan-qr', id: id }, function (res) {
            if (res.status === 'success' && res.data.qr) {
                $('#qrYayindaDegil').toggleClass('d-none', !!res.data.yayinda);
                baslikEkle(res.data.qr, baslik, (son) => goster(Object.assign({}, res.data, { qr: son })));
            } else {
                yedekYol();
            }
        }, 'json').fail(yedekYol);
    });

    const panoyaKopyala = (metin, bildirim) => {
        const bitir = () => showToast(bildirim, 'success');
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(metin).then(bitir);
            return;
        }
        const t = $('<textarea>').val(metin).css({ position: 'fixed', opacity: 0 }).appendTo('body');
        t[0].select();
        document.execCommand('copy');
        t.remove();
        bitir();
    };
    $('#btnQrIndir').on('click', function () {
        if (!qrIndirilecek) return;
        const a = document.createElement('a');
        a.href = qrIndirilecek.qr;
        a.download = qrIndirilecek.dosya_adi;
        document.body.appendChild(a);
        a.click();
        a.remove();
    });
    $('#btnLinkKopyala').on('click', () => panoyaKopyala($('#linkUrl').val(), 'Bağlantı kopyalandı.'));
    $('#btnMesajKopyala').on('click', () => panoyaKopyala($('#linkBalon').text(), 'Mesaj kopyalandı.'));

    $('#btnWhatsappPaylas').on('click', function () {
        const mesaj = $('#linkBalon').text();
        let no = ($('#linkTelefon').val() || '').replace(/\D/g, '');
        if (no.length === 11 && no[0] === '0') no = '9' + no;
        else if (no.length === 10 && no[0] === '5') no = '90' + no;
        const hedef = no.length >= 11 && no.length <= 15 ? no : '';
        window.open('https://wa.me/' + hedef + '?text=' + encodeURIComponent(mesaj), '_blank', 'noopener');
    });
});
