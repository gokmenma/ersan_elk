<?php
use App\Helper\Date;
use App\Helper\Form;
use App\Model\AparatHareketModel;
use App\Model\AparatStokModel;
use App\Model\AparatTipiModel;
use App\Model\AparatTransferModel;
use App\Model\KesmeAcmaIslemModel;
use App\Service\Gate;

$Tip = new AparatTipiModel();
$Stok = new AparatStokModel();

$bugun = date('Y-m-d');
$ayBasi = date('Y-m-01');

$tipler = $Tip->listele(false);

$superAdmin = Gate::isSuperAdmin();
$yetkiDashboard = Gate::allows('aparat-takip/dashboard') || $superAdmin;
$yetkiGelismis = Gate::allows('aparat_gelismis') || $superAdmin;
$yetkiDepo = Gate::allows('aparat_depo') || $superAdmin;
$yetkiIptal = $yetkiGelismis && (Gate::allows('aparat_iptal') || $superAdmin);
$yetkiSil = $yetkiGelismis && (Gate::allows('aparat_sil') || $superAdmin);
$yetkiSayim = $yetkiGelismis && (Gate::allows('aparat_sayim') || $superAdmin);
$yetkiTanim = $yetkiGelismis && (Gate::allows('aparat_tanim') || $superAdmin);
$yetkiTransfer = $yetkiGelismis && (Gate::allows('aparat_transfer_yonet') || $superAdmin);

// Ekipler listelerde personel adıyla gösterilir; ekip kodu parantez içinde kalır.
$izinliSekmeler = ['pane-stok', 'pane-islemler', 'pane-hareketler', 'pane-transferler', 'pane-sayim', 'pane-raporlar'];
if ($yetkiTanim) {
    $izinliSekmeler[] = 'pane-tanimlar';
}
$istenenSekme = (string) ($_GET['tab'] ?? '');
if ($istenenSekme !== '' && strpos($istenenSekme, 'pane-') !== 0) {
    $istenenSekme = 'pane-' . $istenenSekme;
}
$aktifSekme = in_array($istenenSekme, $izinliSekmeler, true) ? $istenenSekme : 'pane-stok';

$stokSahipleri = $Stok->stokSahipleri();
$ekipOptions = ['' => 'Tüm Personel / Ekipler'];
$ekipSecimOptions = ['' => 'Personel / Ekip Seçiniz'];
foreach ($stokSahipleri as $sahip) {
    $anahtar = $Stok->sahipAnahtari($sahip['sahip_tipi'], (int) $sahip['sahip_id']);
    $etiket = $sahip['sahip_tipi'] === 'personel'
        ? $sahip['baslik'] . ' (' . $sahip['ekip_kodu'] . ')'
        : ($sahip['uyeler'] !== '' ? $sahip['uyeler'] . ' (' . $sahip['ekip_kodu'] . ')' : $sahip['ekip_kodu']);
    $ekipOptions[$anahtar] = $etiket;
    $ekipSecimOptions[$anahtar] = $etiket;
}

$tipOptions = ['' => 'Tüm Aparatlar'];
$tipSecimOptions = ['' => 'Aparat Seçiniz'];
foreach ($tipler as $t) {
    if ((int) $t['is_active'] === 1) {
        $tipOptions[$t['id']] = $t['ad'];
        $tipSecimOptions[$t['id']] = $t['ad'];
    }
}

$hareketTipiOptions = ['' => 'Tüm Hareketler'] + AparatHareketModel::HAREKET_TIPLERI;
$havuzOptions = ['' => 'Tüm Havuzlar'] + AparatHareketModel::HAVUZLAR;


$renkOptions = [];
foreach (AparatTipiModel::RENKLER as $renk) {
    $renkOptions[$renk] = ucfirst($renk);
}
?>

<style>
    .sayim-ozet { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 8px; }
    .sayim-ozet-kutu { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 6px 12px; }
    .sayim-ozet-etiket { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .4px; color: #64748b; }
    .sayim-ozet-deger { font-size: 20px; font-weight: 700; color: #1e293b; line-height: 1.3; }
    .sayim-ozet-deger small { font-size: 12px; font-weight: 500; color: #94a3b8; }
    .sayim-tablo-kap { max-height: calc(100vh - 330px); min-height: 320px; overflow: auto; border: 1px solid #e2e8f0; border-radius: 10px; position: relative; }
    .sayim-tablo { border-collapse: separate; border-spacing: 0; }
    .sayim-tablo thead th { position: sticky; top: 0; z-index: 3; background: #f8fafc; font-size: 12px; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; }
    .sayim-tablo tr.sayim-ekip-satir td { background: #eef2f6; padding: 7px 12px; border-top: 1px solid #e2e8f0; }
    #sayimAksiyonlar:empty { display: none !important; }
    .sayim-ekip-cikar { width: 22px; height: 22px; padding: 0; border: 0; border-radius: 50%; background: transparent; color: #94a3b8; display: inline-flex; align-items: center; justify-content: center; font-size: 16px; opacity: 0; transition: opacity .15s ease, background-color .15s ease; }
    .sayim-ekip-cikar:hover { background: #fee2e2; color: #dc2626; }
    .acma-bekleyen-tablo { max-height: 280px; overflow-y: auto; }
    .sayim-ekip-satir:hover .sayim-ekip-cikar { opacity: 1; }
    .sayim-uyeler { font-size: 12px; color: #64748b; }
    .sayim-ekip-sayac { font-size: 11.5px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: #e2e8f0; color: #475569; }
    .sayim-ekip-sayac.tamam { background: #dcfce7; color: #15803d; }
    .sayim-ekip-sayac.farkli { background: #fef3c7; color: #b45309; }
    .sayim-sayac { display: inline-flex; align-items: center; gap: 4px; }
    .sayim-sayac button { width: 26px; height: 26px; padding: 0; border: 0; border-radius: 50%; background: #f1f5f9; color: #475569; font-size: 16px; line-height: 1; opacity: 0; transition: opacity .15s ease, background-color .15s ease; }
    .sayim-sayac button:hover { background: #e2e8f0; color: #0f172a; }
    .sayim-satir:hover .sayim-sayac button, .sayim-sayac:focus-within button { opacity: 1; }
    input.sayim-giris { width: 72px; max-width: 72px; height: 34px; text-align: center; font-size: 15px; font-weight: 700; color: #0f172a; background: #fff; border: 1.5px solid #e2e8f0; border-radius: 10px; box-shadow: none; -moz-appearance: textfield; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease; }
    input.sayim-giris::-webkit-outer-spin-button, input.sayim-giris::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    input.sayim-giris::placeholder { color: #cbd5e1; font-weight: 400; }
    input.sayim-giris:hover { border-color: #cbd5e1; }
    input.sayim-giris:focus { border-color: #475569; box-shadow: 0 0 0 3px rgba(71, 85, 105, .15); }
    .sayim-satir[data-girilmis="1"] input.sayim-giris { background: #f0fdf4; border-color: #86efac; }
    .sayim-satir[data-farkli="1"] input.sayim-giris { background: #fffbeb; border-color: #fcd34d; }
    input.sayim-aciklama { height: 34px; font-size: 12.5px; color: #334155; background: transparent; border: 1.5px solid transparent; border-radius: 10px; box-shadow: none; transition: border-color .15s ease, background-color .15s ease; }
    input.sayim-aciklama::placeholder { color: #cbd5e1; }
    .sayim-satir:hover input.sayim-aciklama { border-color: #e2e8f0; background: #fff; }
    input.sayim-aciklama:focus { background: #fff; border-color: #475569; box-shadow: 0 0 0 3px rgba(71, 85, 105, .15); }
    .sayim-satir[data-farkli="1"] input.sayim-aciklama:placeholder-shown { background: #fffbeb; border-color: #fde68a; }
    .sayim-satir[data-farkli="1"] input.sayim-aciklama:placeholder-shown::placeholder { color: #b45309; }
    .sayim-satir { transition: background-color .6s ease; }
    .sayim-satir.sayim-kaydedildi { background-color: #dcfce7; }
    .sayim-liste-arama { position: relative; }
    .sayim-liste-arama i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #64748b; font-size: 18px; }
    .sayim-liste-arama input { width: 100%; border: 0; background: #f1f5f9; border-radius: 999px; padding: 9px 14px 9px 42px; font-size: 13.5px; outline: none; color: #0f172a; }
    .sayim-liste-arama input:focus { background: #fff; box-shadow: 0 0 0 2px #cbd5e1; }
    .sayim-chip-grup { display: flex; flex-wrap: wrap; gap: 4px; }
    .sayim-chip-grup button { border: 1px solid #e2e8f0; background: #fff; color: #475569; font-size: 12px; font-weight: 600; padding: 3px 9px; border-radius: 999px; }
    .sayim-chip-grup button:hover { background: #f8fafc; }
    .sayim-chip-grup button.active { background: #dcfce7; border-color: #bbf7d0; color: #166534; }
    .sayim-chip-say { margin-left: 3px; padding: 0 6px; border-radius: 999px; background: #e2e8f0; color: #475569; font-size: 11px; }
    .sayim-chip-grup button.active .sayim-chip-say { background: #bbf7d0; color: #166534; }
    .toplu-tablo-kap { max-height: calc(100vh - 330px); min-height: 240px; overflow: auto; border: 1px solid #e2e8f0; border-radius: 10px; }
    #topluTabloKap { display: flex; flex-direction: column; height: calc(100vh - 330px); }
    #topluTabloKap .toplu-tablo { height: 100%; }
    #topluTabloKap .toplu-tablo tbody tr:not(.toplu-dolgu) { height: 1px; }
    #topluTabloKap .toplu-tablo tbody tr.toplu-dolgu { height: 100%; }
    #topluTabloKap .toplu-tablo tbody tr.toplu-dolgu td { padding: 0 !important; border: 0 !important; height: 100%; }
    .toplu-tablo { border-collapse: separate; border-spacing: 0; margin: 0; }
    .toplu-tablo thead th { position: sticky; top: 0; z-index: 3; background: #f8fafc; font-size: 12px; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; vertical-align: bottom; white-space: nowrap; }
    .toplu-tablo thead th small { display: block; text-transform: none; font-weight: 500; color: #64748b; }
    .toplu-tablo tfoot td { position: sticky; bottom: 0; z-index: 3; background: #f8fafc; border-top: 2px solid #e2e8f0; font-weight: 700; text-align: center; }
    .toplu-tablo tfoot td.eksi { color: #dc2626; }
    .toplu-tablo tbody td { border-bottom: 1px solid #f1f5f9; padding-top: 6px; padding-bottom: 6px; }
    .toplu-grup td { background: #eef2f6; font-weight: 700; color: #334155; padding: 8px 12px; border-top: 1px solid #e2e8f0; }
    .toplu-ekip-ad { font-weight: 600; color: #0f172a; white-space: nowrap; }
    .toplu-ekip-uye { font-size: 12px; color: #64748b; white-space: nowrap; }
    .toplu-mevcut { font-size: 10.5px; color: #94a3b8; margin-top: 2px; }
    .toplu-sayac { display: inline-flex; align-items: center; gap: 4px; }
    .toplu-sayac button { width: 26px; height: 26px; padding: 0; border: 0; border-radius: 50%; background: #f1f5f9; color: #475569; font-size: 16px; line-height: 1; opacity: 0; transition: opacity .15s ease; }
    .toplu-sayac button:hover { background: #e2e8f0; color: #0f172a; }
    .toplu-satir:hover .toplu-sayac button, .toplu-sayac:focus-within button { opacity: 1; }
    .toplu-satir:hover { background: #f8fafc; }
    input.toplu-giris { width: 64px; max-width: 64px; height: 34px; text-align: center; font-size: 15px; font-weight: 700; color: #0f172a; background: #fff; border: 1.5px solid #e2e8f0; border-radius: 10px; box-shadow: none; -moz-appearance: textfield; padding: 0 4px; }
    input.toplu-giris::-webkit-outer-spin-button, input.toplu-giris::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    input.toplu-giris::placeholder { color: #cbd5e1; font-weight: 400; }
    input.toplu-giris:hover { border-color: #cbd5e1; }
    input.toplu-giris:focus { border-color: #475569; box-shadow: 0 0 0 3px rgba(71, 85, 105, .15); }
    input.toplu-giris.dolu { background: #f0fdf4; border-color: #86efac; }
    .swal2-popup.isle-pencere { width: 46rem !important; max-width: 95vw !important; }
    .isle-ozet { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px; }
    .isle-kutu { border-radius: 12px; padding: 10px 14px; border: 1px solid; }
    .isle-kutu.eksik { background: #fef2f2; border-color: #fecaca; }
    .isle-kutu.fazla { background: #f0fdf4; border-color: #bbf7d0; }
    .isle-sayi { font-size: 26px; font-weight: 700; line-height: 1.1; }
    .isle-sayi small { font-size: 13px; font-weight: 500; }
    .isle-kutu.eksik .isle-sayi { color: #dc2626; }
    .isle-kutu.fazla .isle-sayi { color: #16a34a; }
    .isle-etiket { font-size: 12.5px; font-weight: 600; color: #334155; margin-top: 2px; }
    .isle-aciklama { font-size: 12px; color: #64748b; }
    .isle-sifir { display: flex; gap: 10px; align-items: flex-start; border: 1px dashed #cbd5e1; background: #f8fafc; border-radius: 12px; padding: 10px 12px; margin-bottom: 10px; cursor: pointer; font-size: 13px; }
    .isle-sifir small { color: #64748b; font-size: 12px; }
    .isle-sifir .form-check-input { margin-top: 3px; flex: 0 0 auto; }
    .isle-liste { max-height: 260px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
    .isle-ekip { padding: 8px 12px; border-bottom: 1px solid #f1f5f9; }
    .isle-ekip:last-child { border-bottom: 0; }
    .isle-ekip-ad { font-weight: 600; font-size: 13px; color: #0f172a; }
    .isle-ekip-ad small { font-weight: 400; color: #64748b; margin-left: 6px; }
    .isle-chipler { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
    .isle-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12px; border: 1px solid; }
    .isle-chip.eksi { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
    .isle-chip.fazla { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
    .isle-chip.sifir { border-style: dashed; }
    .isle-chip-adet { color: #64748b; }
    .isle-not { display: flex; gap: 8px; margin-top: 10px; padding: 8px 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 12px; color: #1e40af; font-size: 12.5px; }
    .isle-not i { font-size: 18px; margin-top: 1px; flex: 0 0 auto; }
    .dg-sayac { display: inline-flex; align-items: center; gap: 4px; }
    .dg-sayac button { width: 26px; height: 26px; padding: 0; border: 0; border-radius: 50%; background: #f1f5f9; color: #475569; font-size: 16px; line-height: 1; opacity: 0; transition: opacity .15s ease; }
    .dg-sayac button:hover { background: #e2e8f0; color: #0f172a; }
    .dg-satir:hover .dg-sayac button, .dg-sayac:focus-within button { opacity: 1; }
    input.dg-giris { width: 64px; max-width: 64px; height: 34px; text-align: center; font-size: 15px; font-weight: 700; color: #0f172a; background: #fff; border: 1.5px solid #e2e8f0; border-radius: 10px; box-shadow: none; -moz-appearance: textfield; padding: 0 4px; }
    input.dg-giris::-webkit-outer-spin-button, input.dg-giris::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    input.dg-giris::placeholder { color: #cbd5e1; font-weight: 400; }
    input.dg-giris:hover { border-color: #cbd5e1; }
    input.dg-giris:focus { border-color: #475569; box-shadow: 0 0 0 3px rgba(71, 85, 105, .15); }
    input.dg-giris.dolu { background: #f0fdf4; border-color: #86efac; }
    .dg-tablo td, .dg-tablo th { vertical-align: middle; }
    .dg-sonra { font-weight: 700; }
    .dg-sonra.artti { color: #16a34a; }
    .sy-liste { max-height: 320px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
    .sy-satir { display: flex; align-items: center; gap: 10px; padding: 8px 12px; border-bottom: 1px solid #f1f5f9; cursor: pointer; margin: 0; }
    .sy-satir:last-child { border-bottom: 0; }
    .sy-satir:hover { background: #f8fafc; }
    .sy-satir.secili { background: #f0fdf4; }
    .sy-satir .form-check-input { margin: 0; flex: 0 0 auto; }
    .sy-ad { font-weight: 600; font-size: 13.5px; color: #0f172a; }
    .sy-alt { font-size: 12px; color: #64748b; }
    .sy-rozet { margin-left: auto; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: #e2e8f0; color: #475569; white-space: nowrap; }
    .sy-stok { font-size: 11.5px; color: #64748b; white-space: nowrap; min-width: 74px; text-align: right; }
    .sayim-wa-kap { max-height: calc(100vh - 360px); min-height: 260px; overflow-y: auto; padding: 0 8px 8px !important; }
    .sayim-wa-oge { display: flex; gap: 12px; align-items: center; padding: 10px 10px; border-radius: 12px; text-decoration: none; color: inherit; cursor: pointer; }
    .sayim-wa-oge:hover { background: #f8fafc; color: inherit; }
    .sayim-wa-oge.active { background: #eef2f6; }
    .sayim-wa-avatar { --yuzde: 0; --renk: #22c55e; flex: 0 0 48px; width: 48px; height: 48px; border-radius: 50%; padding: 3px; background: conic-gradient(var(--renk) calc(var(--yuzde) * 1%), #e2e8f0 0); }
    .sayim-wa-avatar span { display: flex; align-items: center; justify-content: center; width: 100%; height: 100%; border-radius: 50%; background: #f1f5f9; color: #475569; font-size: 20px; }
    .sayim-wa-govde { flex: 1; min-width: 0; border-bottom: 1px solid #f1f5f9; padding-bottom: 8px; }
    .sayim-wa-oge:last-child .sayim-wa-govde, .sayim-wa-oge.active .sayim-wa-govde, .sayim-wa-oge:hover .sayim-wa-govde { border-bottom-color: transparent; }
    .sayim-wa-baslik { font-size: 14.5px; font-weight: 600; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sayim-wa-zaman { font-size: 11.5px; color: #64748b; white-space: nowrap; margin-left: 8px; }
    .sayim-wa-oge.acik .sayim-wa-zaman { color: #16a34a; }
    .sayim-wa-oge.iptal { opacity: .82; }
    .sayim-wa-oge.iptal .sayim-wa-avatar { background: #fecaca !important; }
    .sayim-wa-oge.iptal .sayim-wa-avatar span { background: #fef2f2; color: #dc2626; }
    .sayim-wa-oge.iptal .sayim-wa-baslik { color: #64748b; text-decoration: line-through; text-decoration-color: rgba(220, 38, 38, .45); }
    .sayim-wa-oge.iptal .sayim-wa-zaman { color: #dc2626; }
    .sayim-wa-alt { font-size: 12.5px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sayim-wa-sag { position: relative; display: inline-flex; align-items: center; margin-left: 8px; min-width: 26px; justify-content: flex-end; }
    .sayim-wa-sag .sayim-wa-rozet { margin-left: 0; }
    .sayim-wa-iptal { position: absolute; right: 0; top: 50%; transform: translateY(-50%); width: 26px; height: 26px; padding: 0; border: 0; border-radius: 50%; background: #fee2e2; color: #dc2626; font-size: 16px; line-height: 1; display: none; align-items: center; justify-content: center; }
    .sayim-wa-iptal:hover { background: #fecaca; }
    .sayim-wa-oge:hover .sayim-wa-iptal, .sayim-wa-oge.active .sayim-wa-iptal { display: inline-flex; }
    .sayim-wa-oge:hover .sayim-wa-sag .sayim-wa-rozet, .sayim-wa-oge.active .sayim-wa-sag .sayim-wa-rozet { visibility: hidden; }
    .sayim-wa-rozet { min-width: 22px; height: 22px; padding: 0 7px; border-radius: 999px; background: #22c55e; color: #fff; font-size: 11.5px; font-weight: 700; line-height: 22px; text-align: center; margin-left: 8px; }
    .sayim-wa-rozet.iptal { background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; font-weight: 600; }
    @media (max-width: 767px) { .sayim-ozet { grid-template-columns: repeat(2, 1fr); } }
</style>
<script>try { document.documentElement.classList.toggle('aparat-summary-hidden', localStorage.getItem('aparat_summary_cards_state') === 'hidden'); } catch (e) {}</script>

<style>
    .aparat-matris th,
    .aparat-matris td {
        vertical-align: middle;
        white-space: nowrap;
    }

    .aparat-matris tbody td,
    .aparat-matris tfoot td,
    #tabloHareketler tbody td,
    #tabloIslemler tbody td,
    #tabloTransferler tbody td {
        padding: 0.32rem 0.55rem !important;
        font-size: 12.5px;
        line-height: 1.25;
    }

    #tabloStokMatris tbody tr,
    #tabloStokMatris tfoot tr.havuz-tiklanabilir {
        cursor: pointer;
    }

    .aparat-matris tbody td.adet-hucre,
    .aparat-matris tfoot td.adet-hucre {
        text-align: center !important;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
    }

    .aparat-matris tbody td.adet-sifir,
    .aparat-matris tfoot td.adet-sifir {
        color: #adb5bd;
        font-weight: 400;
    }

    .aparat-matris tbody td.adet-negatif,
    .aparat-matris tfoot td.adet-negatif {
        color: #f46a6a;
        background-color: rgba(244, 106, 106, .10);
    }

    .apf { border: 1px solid #e2e8f0; border-radius: 14px; background: #f8fafc; overflow: hidden; }
    .apf-sahne { position: relative; height: 250px; margin: 6px 8px 0; }
    .apf-yollar { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .apf-yollar line { stroke: #cbd5e1; stroke-width: 2; stroke-dasharray: 4 5; vector-effect: non-scaling-stroke; transition: stroke .3s ease; }
    .apf-yollar line.aktif { stroke: var(--apf-renk, #475569); stroke-width: 3; animation: apf-akis .6s linear infinite; }
    @keyframes apf-akis { to { stroke-dashoffset: -18; } }
    .apf-dugum { position: absolute; transform: translate(-50%, -50%); display: flex; flex-direction: column; align-items: center; gap: 3px; width: 96px; text-align: center; z-index: 1; }
    .apf-ikon { display: grid; place-items: center; width: 48px; height: 48px; border-radius: 14px; background: #fff; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(15, 23, 42, .07); font-size: 22px; color: #475569; transition: transform .25s ease, border-color .25s ease, box-shadow .25s ease; }
    .apf-dugum--depo .apf-ikon { color: #2563eb; }
    .apf-dugum--ekip .apf-ikon { color: #059669; }
    .apf-dugum--abone .apf-ikon { color: #d97706; }
    .apf-dugum--tedarik .apf-ikon { color: #64748b; background: #f1f5f9; }
    .apf-dugum.vurgu .apf-ikon { transform: scale(1.08); border-color: var(--apf-renk, #475569); box-shadow: 0 0 0 4px rgba(71, 85, 105, .12); }
    .apf-ad { font-size: 12px; font-weight: 700; line-height: 1.15; color: #1e293b; }
    .apf-ad small { display: block; font-size: 10.5px; font-weight: 500; color: #64748b; }
    .apf-sayi { position: absolute; top: -6px; right: 18px; min-width: 22px; height: 22px; padding: 0 6px; border-radius: 999px; background: #1e293b; color: #fff; font-size: 11.5px; font-weight: 700; line-height: 22px; font-variant-numeric: tabular-nums; }
    .apf-sayi.artti { animation: apf-art .5s ease; background: #059669; }
    .apf-sayi.azaldi { animation: apf-art .5s ease; background: #d97706; }
    @keyframes apf-art { 0% { transform: scale(1); } 40% { transform: scale(1.35); } 100% { transform: scale(1); } }
    .apf-aparat { position: absolute; z-index: 2; display: grid; place-items: center; width: 30px; height: 30px; margin: -15px 0 0 -15px; border-radius: 9px; background: var(--apf-renk, #475569); color: #fff; font-size: 17px; box-shadow: 0 6px 14px rgba(15, 23, 42, .25); transition: left 1.2s cubic-bezier(.45, .05, .25, 1), top 1.2s cubic-bezier(.45, .05, .25, 1), opacity .25s ease; }
    .apf-aparat.gizli { opacity: 0; }
    .apf-anlatim { padding: 6px 18px 4px; text-align: center; min-height: 92px; }
    .apf-kim { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .3px; background: #e2e8f0; color: #334155; }
    .apf-kim.siz { background: #dbeafe; color: #1d4ed8; }
    .apf-kim.sistem { background: #d1fae5; color: #047857; }
    .apf-baslik { margin: 6px 0 2px; font-size: 16px; font-weight: 700; color: #0f172a; }
    .apf-metin { margin: 0 auto; max-width: 520px; font-size: 13px; color: #475569; }
    .apf-kontrol { display: flex; align-items: center; gap: 6px; padding: 10px 14px 12px; border-top: 1px solid #e2e8f0; background: #fff; }
    .apf-kontrol .btn { width: 34px; height: 34px; padding: 0; display: inline-grid; place-items: center; font-size: 18px; }
    .apf-adimlar { display: flex; flex: 1; gap: 6px; margin-left: 6px; }
    .apf-adimlar button { flex: 1; height: 8px; border: 0; border-radius: 999px; background: #e2e8f0; padding: 0; position: relative; overflow: hidden; cursor: pointer; }
    .apf-adimlar button.bitti { background: #94a3b8; }
    .apf-adimlar button.aktif::after { content: ""; position: absolute; inset: 0; width: 0; background: var(--apf-renk, #475569); animation: apf-dolum var(--apf-sure, 3.6s) linear forwards; }
    .apf.durdu .apf-adimlar button.aktif::after { animation: none; width: 100%; }
    @keyframes apf-dolum { to { width: 100%; } }
    .apf-ozet { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin: 12px 0 4px; }
    .apf-ozet__kutu { padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 12px; font-size: 13px; color: #1e293b; }
    .apf-ozet__kutu small { display: block; margin-top: 3px; color: #64748b; font-size: 12px; }
    .apf-ozet__etiket { display: inline-block; margin-bottom: 4px; padding: 2px 8px; border-radius: 999px; font-size: 10.5px; font-weight: 700; }
    .apf-ozet__etiket--siz { background: #dbeafe; color: #1d4ed8; }
    .apf-ozet__etiket--sistem { background: #d1fae5; color: #047857; }
    @media (max-width: 575.98px) {
        .apf-sahne { height: 230px; }
        .apf-dugum { width: 74px; }
        .apf-ikon { width: 40px; height: 40px; font-size: 19px; }
        .apf-ad { font-size: 11px; }
        .apf-sayi { right: 6px; }
        .apf-ozet { grid-template-columns: 1fr; }
    }
    [data-bs-theme="dark"] .apf { background: #2a3042; border-color: #32394e; }
    [data-bs-theme="dark"] .apf-ikon { background: #32394e; border-color: #3b4560; }
    [data-bs-theme="dark"] .apf-ad, [data-bs-theme="dark"] .apf-baslik, [data-bs-theme="dark"] .apf-ozet__kutu { color: #e2e8f0; }
    [data-bs-theme="dark"] .apf-metin, [data-bs-theme="dark"] .apf-ad small { color: #a6b0cf; }
    [data-bs-theme="dark"] .apf-kontrol { background: #2a3042; border-color: #32394e; }
    [data-bs-theme="dark"] .apf-ozet__kutu { border-color: #32394e; }
    @media (prefers-reduced-motion: reduce) {
        .apf-aparat, .apf-ikon { transition: none; }
        .apf-yollar line.aktif, .apf-sayi.artti, .apf-sayi.azaldi { animation: none; }
    }

    .aparat-matris td.adet-kritik {
        color: #b45309;
        background-color: rgba(245, 158, 11, .14);
    }

    .aparat-kritik-kutu {
        border: 1px solid #fde68a;
        background: #fffbeb;
        border-radius: 8px;
        padding: 6px 10px;
        font-size: 12.5px;
        height: 100%;
    }

    #summaryCardsContainer {
        overflow: hidden;
        max-height: 1100px;
        opacity: 1;
        transition: max-height .3s ease, opacity .3s ease, margin .3s ease;
    }

    .aparat-summary-hidden #summaryCardsContainer {
        max-height: 0 !important;
        opacity: 0;
        margin-top: 0 !important;
        margin-bottom: 0 !important;
        pointer-events: none;
    }

    .aparat-matris tbody tr.havuz-satiri {
        background-color: rgba(85, 110, 230, .05);
    }

    .aparat-matris tfoot td {
        font-weight: 700;
        border-top: 2px solid #dee2e6;
    }

    .aparat-ozet-kart {
        border-left: 3px solid transparent;
    }

    .aparat-ozet-sayi {
        font-size: 1.35rem;
        font-weight: 700;
        line-height: 1.1;
    }

    .aparat-ozet-etiket {
        font-size: .72rem;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #74788d;
    }

    .aparat-foto-kutu img {
        width: 100%;
        border-radius: .5rem;
        object-fit: cover;
        max-height: 320px;
    }

    .sayim-adet-input {
        max-width: 110px;
    }

    .status-filter-group {
        background: #f8f9fa;
        padding: 4px;
        border-radius: 50px;
        border: 1px solid #e2e8f0;
        display: inline-flex;
        align-items: center;
        gap: 2px;
    }

    .status-filter-group .btn-check + .btn {
        margin-bottom: 0 !important;
        border: none !important;
        border-radius: 50px !important;
        font-size: .75rem;
        font-weight: 600;
        padding: 6px 16px;
        color: #64748b;
        transition: all .2s ease;
        background: transparent !important;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .status-filter-group .btn-check:checked + .btn {
        background: #fff !important;
        color: #0ea5e9;
        box-shadow: 0 1px 3px rgba(0, 0, 0, .08);
    }

    .dataTables_wrapper,
    table.dataTable {
        width: 100% !important;
    }

    .nc-adim {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 22px;
        height: 22px;
        border-radius: 50%;
        background: #556ee6;
        color: #fff;
        font-size: .72rem;
        margin-right: 6px;
    }

    .nc-havuz {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 12px;
        border-radius: 50px;
        background: #f8f9fa;
        border: 1px solid #e2e8f0;
        font-size: .78rem;
        font-weight: 600;
        color: #495057;
    }

    .nc-formul {
        background: #f8f9fa;
        border-left: 3px solid #556ee6;
        padding: 10px 14px;
        border-radius: 6px;
        font-size: .8rem;
        font-weight: 600;
        color: #343a40;
    }

    .nc-kutu {
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 12px;
        font-size: .82rem;
        height: 100%;
    }

    [data-bs-theme="dark"] .nc-havuz,
    [data-bs-theme="dark"] .nc-formul {
        background: #2a3042;
        border-color: #32394e;
        color: #c3cbe4;
    }
</style>

<div class="container-fluid">
    <?php
    $maintitle = "İş Takip";
    $title = "Aparat Takip";
    include 'layouts/breadcrumb.php';
    ?>

    <div class="row align-items-center mb-3">
        <div class="col-lg-5 col-12 d-flex align-items-center gap-3">
            <div class="p-2 bg-primary-subtle text-primary rounded-3 border border-primary-subtle d-flex align-items-center justify-content-center shadow-sm flex-shrink-0" style="width: 44px; height: 44px;">
                <i class="bx bx-package fs-4 text-primary"></i>
            </div>
            <div>
                <h4 class="mb-0 fw-bold text-dark font-size-16">Aparat Takip</h4>
                <p class="text-muted mb-0 font-size-12">Depoya al, ekibe ver, iade al. Kesme, açma ve ekip değişimi otomatik işlenir.</p>
            </div>
        </div>

        <div class="personel-action-toolbar col-lg-7 col-12 d-flex flex-wrap align-items-center justify-content-lg-end gap-2 mt-2 mt-lg-0">
            <div class="<?= $aktifSekme === 'pane-stok' ? 'd-flex' : 'd-none' ?> flex-wrap align-items-center gap-2 tab-aksiyon" data-tab="#pane-stok">
            <?php if ($yetkiDepo): ?>
                <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white btn-depo-hareket" data-tur="depo_giris">
                    <i class="bx bx-plus font-size-16"></i> Depoya Giriş
                </button>
                <button type="button" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm btn-depo-hareket" data-tur="depo_cikis">
                    <i class="bx bx-export font-size-16 text-primary"></i> Ekibe Ver
                </button>
                <button type="button" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm btn-depo-hareket" data-tur="depo_iade">
                    <i class="bx bx-import font-size-16 text-success"></i> İade Al
                </button>
            <?php endif; ?>
            <?php if ($yetkiGelismis && $yetkiDepo): ?>
                <div class="dropdown d-inline-block">
                    <button type="button" class="btn btn-outline-secondary bg-white top-action-btn dropdown-toggle shadow-sm" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        <i class="bx bx-cog font-size-16 text-primary"></i> Diğer
                    </button>
                    <div class="dropdown-menu dropdown-menu-end shadow-lg border-0">
                        <button type="button" class="dropdown-item d-flex align-items-center btn-depo-hareket" data-tur="acilis">
                            <i class="bx bx-box me-2 font-size-16 text-primary"></i> Açılış Stoğu
                        </button>
                        <div class="dropdown-divider"></div>
                        <button type="button" class="dropdown-item d-flex align-items-center btn-depo-hareket" data-tur="hurda">
                            <i class="bx bx-trash me-2 font-size-16 text-warning"></i> Hurdaya Ayır
                        </button>
                        <button type="button" class="dropdown-item d-flex align-items-center btn-depo-hareket" data-tur="kayip">
                            <i class="bx bx-error me-2 font-size-16 text-danger"></i> Kayıp Kaydı
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            </div>
            <?php if ($yetkiGelismis && $yetkiDepo): ?>
                <div class="<?= $aktifSekme === 'pane-islemler' ? 'd-flex' : 'd-none' ?> flex-wrap align-items-center gap-2 tab-aksiyon" data-tab="#pane-islemler">
                    <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white" id="btnManuelIslem">
                        <i class="bx bx-plus font-size-16"></i> Manuel Saha Kaydı
                    </button>
                </div>
            <?php endif; ?>
            <?php if ($yetkiDashboard): ?>
                <a href="index.php?p=aparat-takip/dashboard" class="btn btn-outline-secondary bg-white top-action-btn shadow-sm">
                    <i class="bx bx-pie-chart-alt-2 font-size-16 text-primary"></i> <span class="d-none d-sm-inline">Dashboard</span>
                </a>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" data-bs-toggle="modal" data-bs-target="#modalNasilCalisir" title="Nasıl Çalışır?" aria-label="Nasıl Çalışır?">
                <i class="bx bx-help-circle"></i>
            </button>
            <button type="button" class="btn btn-outline-secondary bg-white top-icon-btn shadow-sm" id="btnToggleSummaryCards" title="Özet Kartları Gizle" aria-label="Özet Kartları Gizle" aria-expanded="true">
                <i class="bx bx-chevron-up"></i>
            </button>
        </div>
    </div>

    <div class="row g-3 mb-3 summary-cards-group" id="summaryCardsContainer">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">DEPODA</span><h3 class="summary-kpi-value my-1" id="ozetDepo">-</h3></div>
                        <div class="summary-kpi-icon bg-primary-subtle text-primary border border-primary-subtle"><i class="bx bx-buildings"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center border-top pt-1">
                        <span class="summary-kpi-subtext">Dağıtılmayı bekleyen</span>
                        <span class="summary-kpi-subtext"><i class="bx bx-trash"></i> <b id="ozetHurda">0</b> · <i class="bx bx-error"></i> <b id="ozetKayip">0</b></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">PERSONELDE</span><h3 class="summary-kpi-value my-1 text-success" id="ozetEkip">-</h3></div>
                        <div class="summary-kpi-icon bg-success-subtle text-success border border-success-subtle"><i class="bx bx-group"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center border-top pt-1">
                        <span class="summary-kpi-subtext" id="ozetEkipAlt">Personel zimmetinde</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">ABONEDE TAKILI</span><h3 class="summary-kpi-value my-1 text-info" id="ozetSaha">-</h3></div>
                        <div class="summary-kpi-icon bg-info-subtle text-info border border-info-subtle"><i class="bx bx-map-pin"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center border-top pt-1">
                        <span class="summary-kpi-subtext">Kesmede takılan, açmada geri gelir</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card summary-kpi-card h-100 mb-0">
                <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                    <div class="d-flex justify-content-between align-items-start">
                        <div><span class="summary-kpi-label">KRİTİK STOK</span><h3 class="summary-kpi-value my-1 text-warning" id="ozetKritik">-</h3></div>
                        <div class="summary-kpi-icon bg-warning-subtle text-warning border border-warning-subtle"><i class="bx bx-error"></i></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center border-top pt-1">
                        <span class="summary-kpi-subtext" id="ozetKritikAlt">Depo: 0 · Ekip: 0</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="aparatKritikUyari" class="card summary-kpi-card border-warning-subtle mb-3 d-none">
        <div class="card-body py-2 px-3">
            <div class="d-flex align-items-center gap-2 mb-1">
                <i class="bx bx-error text-warning fs-5"></i>
                <span class="fw-semibold text-dark">Azalan aparatlar</span>
            </div>
            <div class="row g-2" id="aparatKritikListe" style="max-height: 260px; overflow-y: auto;"></div>
        </div>
    </div>

    <?php if ($yetkiGelismis): ?>
        <div id="aparatKirmaBekleyen" class="alert alert-warning d-none align-items-center gap-2" role="alert">
            <i class="bx bx-time-five fs-4"></i>
            <div class="flex-grow-1">
                Puantajdan gelen <b id="kirmaBekleyenSayi">0</b> adet aparat hareketi (online kesme / açma / kırma), aparat tipi belli olmadığı için işlenmeyi bekliyor.
                Tanımlar sekmesinde bir aparat tipini <b>“Tipi bilinmeyen online işlemlerde bu tip kullanılsın”</b> olarak işaretleyin.
            </div>
        </div>

        <div id="aparatAcmaBekleyen" class="alert alert-warning d-none flex-column gap-2" role="alert">
            <div class="d-flex align-items-center gap-2">
                <i class="bx bx-hourglass fs-4"></i>
                <div class="flex-grow-1">
                    Puantajdan gelen <b id="acmaBekleyenAdet">0</b> adet online açma (<span id="acmaBekleyenKisi">0</span> personel) stoğa işlenmeyi bekliyor.
                    <span class="d-block small">Açma, aparatı “Abonede Takılı” havuzundan personele geri verir; bu havuzdaki bakiye yetmediği için işlenemedi. Bakiye oluştuğunda her senkronda otomatik yeniden denenir.</span>
                </div>
                <button type="button" class="btn btn-sm btn-light border text-dark text-nowrap" id="btnAcmaBekleyenDetay" aria-expanded="false" aria-controls="acmaBekleyenDetay">
                    <i class="bx bx-chevron-down me-1"></i>Detay
                </button>
            </div>
            <div id="acmaBekleyenDetay" class="d-none">
                <div class="table-responsive bg-white rounded-3 border acma-bekleyen-tablo">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>İş Tarihi</th><th>Personel</th><th>Ekip</th><th>Aparat</th><th class="text-center">Gelen</th><th class="text-center">İşlenen</th><th class="text-center">Bekleyen</th></tr></thead>
                        <tbody id="acmaBekleyenGovde"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div id="aparatTutarsizlikUyari" class="alert alert-danger d-none align-items-center gap-2" role="alert">
            <i class="bx bx-error-circle fs-4"></i>
            <div class="flex-grow-1">
                Ana defter ile bakiye tablosu arasında <b id="tutarsizSayi">0</b> satırda fark var.
                <?php if ($yetkiDepo): ?>
                    Bakiyeyi ana defterden yeniden hesaplayabilirsiniz.
                <?php endif; ?>
            </div>
            <?php if ($yetkiDepo): ?>
                <button type="button" class="btn btn-sm btn-danger" id="btnBakiyeOnar">Bakiyeyi Onar</button>
            <?php endif; ?>
        </div>

        <ul class="nav nav-tabs nav-tabs-custom mb-3" role="tablist">
            <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-stok' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-stok" role="tab">
                    <i class="bx bx-table me-1"></i> Stok Durumu</a></li>
            <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-islemler' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-islemler" role="tab">
                    <i class="bx bx-list-ul me-1"></i> Saha İşlemleri</a></li>
            <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-hareketler' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-hareketler" role="tab">
                    <i class="bx bx-transfer-alt me-1"></i> Hareket Dökümü</a></li>
            <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-transferler' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-transferler" role="tab">
                    <i class="bx bx-git-compare me-1"></i> Transferler</a></li>
            <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-sayim' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-sayim" role="tab">
                    <i class="bx bx-check-square me-1"></i> Sayım</a></li>
            <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-raporlar' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-raporlar" role="tab">
                    <i class="bx bx-bar-chart-alt-2 me-1"></i> Raporlar</a></li>
            <?php if ($yetkiTanim): ?>
                <li class="nav-item"><a class="nav-link<?= $aktifSekme === 'pane-tanimlar' ? ' active' : '' ?>" data-bs-toggle="tab" href="#pane-tanimlar" role="tab">
                        <i class="bx bx-cog me-1"></i> Tanımlar</a></li>
            <?php endif; ?>
        </ul>
    <?php endif; ?>

    <div class="tab-content">

        <div class="tab-pane fade<?= $aktifSekme === 'pane-stok' ? ' show active' : '' ?>" id="pane-stok">
            <div class="card summary-kpi-card mb-3" id="aparatListCard">
                <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <div class="bg-primary-subtle text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px;">
                            <i class="bx bx-list-ul fs-5"></i>
                        </div>
                        <div>
                            <h5 class="mb-0 font-size-14 fw-bold">Kimde Kaç Aparat Var?</h5>
                            <p class="text-muted font-size-12 mb-0">Turuncu: azaldı · Kırmızı: bitti/eksi. Alt satırlarda depo ve abonede takılı olanlar.</p>
                        </div>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-primary btn-sm" id="btnStokSifirlariGizle" aria-pressed="true" title="Tüm aparatları 0 olan ekip/personel satırlarını gizle/göster">
                            <i class="bx bx-show me-1"></i> Sıfırları Göster
                        </button>
                        <a class="btn btn-outline-success btn-sm" id="btnStokExcel"
                            href="views/aparat-takip/export-excel.php?tip=stok" title="Excel İndir">
                            <i class="bx bx-download"></i> Excel
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle aparat-matris mb-0 w-100" id="tabloStokMatris" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th data-filter="string">Ekip</th>
                                    <th data-filter="string">Personel</th>
                                    <?php foreach ($tipler as $t): ?>
                                        <th class="text-center<?= (int) $t['is_active'] === 0 ? ' text-muted' : '' ?>" data-filter="number">
                                            <?= htmlspecialchars($t['ad'], ENT_QUOTES, 'UTF-8') ?>
                                            <?php if ((int) $t['is_active'] === 0): ?>
                                                <small class="d-block fw-normal">(pasif)</small>
                                            <?php elseif ((int) $t['ekip_kritik_stok'] > 0): ?>
                                                <small class="d-block fw-normal text-muted">sınır <?= (int) $t['ekip_kritik_stok'] ?></small>
                                            <?php endif; ?>
                                        </th>
                                    <?php endforeach; ?>
                                    <th class="text-center" data-filter="number">Toplam</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                            <tfoot class="table-light"></tfoot>
                        </table>
                    </div>
                    <?php if (empty($tipler)): ?>
                        <div class="alert alert-warning mt-3 mb-0">
                            Henüz aparat tipi tanımlanmamış.
                            <?= $yetkiTanim ? '“Tanımlar” sekmesinden ekleyebilirsiniz.' : 'Yöneticinizden tanımlamasını isteyin.' ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ============ SAHA İŞLEMLERİ ============ -->
        <?php if ($yetkiGelismis): ?>
        <div class="tab-pane fade<?= $aktifSekme === 'pane-islemler' ? ' show active' : '' ?>" id="pane-islemler">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom py-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-6 col-md-2"><?= Form::FormDate('islem_bas', Date::dmY($ayBasi), 'Başlangıç') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormDate('islem_bit', Date::dmY($bugun), 'Bitiş') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormSelect2('islem_ekip', $ekipOptions, '', 'Personel / Ekip', 'bx bx-user') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormSelect2('islem_tip_filtre', ['' => 'Kesme + Açma', 'kesme' => 'Kesme', 'acma' => 'Açma'], '', 'İşlem', 'bx bx-filter') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormSelect2('islem_aparat', $tipOptions, '', 'Aparat', 'bx bx-package') ?></div>
                        <div class="col-6 col-md-2 d-flex gap-2">
                            <button class="btn btn-primary flex-grow-1" id="btnIslemListele"><i class="bx bx-search"></i></button>
                            <a class="btn btn-outline-success" id="btnIslemExcel" href="#" title="Excel"><i class="bx bx-download"></i></a>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                        <div class="status-filter-group shadow-sm" id="islemDurumFiltre">
                            <input type="radio" class="btn-check" name="islem-durum" id="is_durum_aktif" value="aktif" checked>
                            <label class="btn px-3" for="is_durum_aktif"><i class="bx bx-check-circle"></i> Aktif</label>

                            <input type="radio" class="btn-check" name="islem-durum" id="is_durum_tum" value="">
                            <label class="btn px-3" for="is_durum_tum"><i class="bx bx-check-double"></i> İptaller Dahil</label>

                            <input type="radio" class="btn-check" name="islem-durum" id="is_durum_negatif" value="negatif">
                            <label class="btn px-3" for="is_durum_negatif"><i class="bx bx-error"></i> Negatif Stoklu</label>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 w-100" id="tabloIslemler" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th data-filter="date">Tarih</th>
                                    <th data-filter="select">İşlem</th>
                                    <th data-filter="select">Ekip</th>
                                    <th data-filter="string">Personel</th>
                                    <th data-filter="string">Abone No</th>
                                    <th data-filter="string">Sayaç No</th>
                                    <th data-filter="select">Aparat</th>
                                    <th class="text-center" data-filter="number">Adet</th>
                                    <th data-filter="select">Durum</th>
                                    <th class="text-center">Foto</th>
                                    <th class="text-end">İşlem</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ HAREKET DÖKÜMÜ ============ -->
        <div class="tab-pane fade<?= $aktifSekme === 'pane-hareketler' ? ' show active' : '' ?>" id="pane-hareketler">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom py-3">
                    <div class="row g-2 align-items-end">
                        <div class="col-6 col-md-2"><?= Form::FormDate('hrk_bas', Date::dmY($ayBasi), 'Başlangıç') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormDate('hrk_bit', Date::dmY($bugun), 'Bitiş') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormSelect2('hrk_ekip', $ekipOptions, '', 'Personel / Ekip', 'bx bx-user') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormSelect2('hrk_tip', $hareketTipiOptions, '', 'Hareket Tipi', 'bx bx-transfer') ?></div>
                        <div class="col-6 col-md-2"><?= Form::FormSelect2('hrk_havuz', $havuzOptions, '', 'Havuz', 'bx bx-box') ?></div>
                        <div class="col-6 col-md-2 d-flex gap-2">
                            <button class="btn btn-primary flex-grow-1" id="btnHareketListele"><i class="bx bx-search"></i></button>
                            <a class="btn btn-outline-success" id="btnHareketExcel" href="#" title="Excel"><i class="bx bx-download"></i></a>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 w-100" id="tabloHareketler" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th data-filter="date">Tarih</th>
                                    <th data-filter="select">Hareket</th>
                                    <th data-filter="select">Nereden</th>
                                    <th data-filter="select">Nereye</th>
                                    <th data-filter="select">Aparat</th>
                                    <th class="text-center" data-filter="number">Adet</th>
                                    <th data-filter="string">İşi Yapan</th>
                                    <th data-filter="select">Kaydeden</th>
                                    <th data-filter="string">Açıklama</th>
                                    <th class="text-center">İşlem</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ TRANSFERLER ============ -->
        <div class="tab-pane fade<?= $aktifSekme === 'pane-transferler' ? ' show active' : '' ?>" id="pane-transferler">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center gap-2">
                    <div class="status-filter-group shadow-sm" id="transferDurumFiltre">
                        <input type="radio" class="btn-check" name="transfer-durum" id="tr_durum_all" value="" checked>
                        <label class="btn px-3" for="tr_durum_all"><i class="bx bx-check-double"></i> Tümü</label>

                        <input type="radio" class="btn-check" name="transfer-durum" id="tr_durum_bekleyen" value="beklemede">
                        <label class="btn px-3" for="tr_durum_bekleyen"><i class="bx bx-time-five"></i> Beklemede</label>

                        <input type="radio" class="btn-check" name="transfer-durum" id="tr_durum_onayli" value="onaylandi">
                        <label class="btn px-3" for="tr_durum_onayli"><i class="bx bx-check-circle"></i> Onaylandı</label>

                        <input type="radio" class="btn-check" name="transfer-durum" id="tr_durum_red" value="reddedildi">
                        <label class="btn px-3" for="tr_durum_red"><i class="bx bx-x-circle"></i> Reddedildi</label>
                    </div>
                    <div class="ms-auto text-muted small">
                        <i class="bx bx-info-circle"></i> Transferler alan ekibin onayıyla stoğa işlenir.
                    </div>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0 w-100" id="tabloTransferler" style="width:100%">
                            <thead class="table-light">
                                <tr>
                                    <th data-filter="date">Tarih</th>
                                    <th data-filter="select">Veren Ekip</th>
                                    <th data-filter="select">Alan Ekip</th>
                                    <th data-filter="select">Aparat</th>
                                    <th class="text-center" data-filter="number">Adet</th>
                                    <th data-filter="select">Durum</th>
                                    <th data-filter="string">Oluşturan</th>
                                    <th data-filter="string">Onaylayan</th>
                                    <th class="text-end">İşlem</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ SAYIM ============ -->
        <div class="tab-pane fade<?= $aktifSekme === 'pane-sayim' ? ' show active' : '' ?>" id="pane-sayim">
            <div class="row g-3">
                <div class="col-lg-3">
                    <div class="card border-0 shadow-sm h-100 sayim-liste-kart">
                        <div class="card-header bg-transparent border-0 pt-3 pb-2 d-flex align-items-center justify-content-between">
                            <h5 class="mb-0 fw-bold">Sayımlar</h5>
                            <?php if ($yetkiSayim): ?>
                                <button class="btn btn-sm btn-primary rounded-pill px-3" id="btnSayimBaslat"><i class="bx bx-plus me-1"></i>Yeni Sayım</button>
                            <?php endif; ?>
                        </div>
                        <div class="px-3 pb-2">
                            <div class="sayim-liste-arama">
                                <i class="bx bx-search"></i>
                                <input type="search" id="sayimListeArama" placeholder="Sayım ara veya filtrele" autocomplete="off">
                            </div>
                            <div class="sayim-chip-grup mt-2" id="sayimListeFiltre">
                                <button type="button" class="active" data-durum="">Tümü</button>
                                <button type="button" data-durum="acik">Açık</button>
                                <button type="button" data-durum="tamamlandi">Tamamlandı</button>
                                <button type="button" data-durum="iptal">İptal</button>
                            </div>
                        </div>
                        <div class="card-body p-0 sayim-wa-kap">
                            <div id="sayimListesi">
                                <div class="text-muted small p-3">Yükleniyor...</div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-9">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center gap-2">
                            <div>
                                <h6 class="mb-0 fw-bold" id="sayimBaslik">Sayım seçilmedi</h6>
                                <div class="small text-muted" id="sayimAltBaslik"></div>
                            </div>
                            <div class="d-flex flex-wrap justify-content-end gap-2 ms-auto" id="sayimAksiyonlar"></div>
                        </div>
                        <div class="card-body p-2">
                            <div id="sayimDetayIcerik" class="text-muted text-center py-5">
                                <i class="bx bx-list-check fs-1 d-block mb-2"></i>
                                Soldaki listeden bir sayım seçin
                                <?php if ($yetkiSayim): ?>veya yeni bir sayım başlatın<?php endif; ?>.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============ RAPORLAR ============ -->
        <div class="tab-pane fade<?= $aktifSekme === 'pane-raporlar' ? ' show active' : '' ?>" id="pane-raporlar">
            <div class="row g-3">
                <div class="col-12">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center gap-2">
                            <h6 class="mb-0 fw-bold"><i class="bx bx-map-pin me-1 text-danger"></i> Sahada Takılı Aparatlar</h6>
                            <div class="ms-auto d-flex gap-2 align-items-center">
                                <div style="min-width:150px"><?= Form::FormSelect2('rapor_aparat', $tipOptions, '', 'Aparat', 'bx bx-package') ?></div>
                                <div style="width:120px"><?= Form::FormFloatInput('number', 'rapor_min_gun', '', '0', 'Min. Gün', 'bx bx-calendar') ?></div>
                                <button class="btn btn-primary" id="btnSahadaTakili"><i class="bx bx-search"></i></button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0 w-100" id="tabloSahada" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th data-filter="date">Kesme Tarihi</th>
                                            <th class="text-center" data-filter="number">Gün</th>
                                            <th data-filter="string">Abone No</th>
                                            <th data-filter="string">Sayaç No</th>
                                            <th data-filter="select">İlçe / Mahalle</th>
                                            <th data-filter="select">Aparat</th>
                                            <th class="text-center" data-filter="number">Adet</th>
                                            <th data-filter="select">Kesen Ekip</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center gap-2">
                            <h6 class="mb-0 fw-bold"><i class="bx bx-pie-chart-alt me-1 text-primary"></i> Dönemsel Özet</h6>
                            <div class="ms-auto d-flex gap-2 align-items-center">
                                <div style="width:140px"><?= Form::FormDate('ozet_bas', Date::dmY($ayBasi), 'Başlangıç') ?></div>
                                <div style="width:140px"><?= Form::FormDate('ozet_bit', Date::dmY($bugun), 'Bitiş') ?></div>
                                <button class="btn btn-primary" id="btnDonemselOzet"><i class="bx bx-search"></i></button>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0 w-100" id="tabloDonemsel" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th data-filter="select">İşlem</th>
                                            <th data-filter="select">Aparat</th>
                                            <th class="text-center" data-filter="number">Kayıt</th>
                                            <th class="text-center" data-filter="number">Aparat Adedi</th>
                                            <th class="text-center" data-filter="number">Hasarlı</th>
                                            <th class="text-center" data-filter="number">Kayıp</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center gap-2">
                            <div>
                                <h6 class="mb-0 fw-bold"><i class="bx bx-git-compare me-1 text-warning"></i> KASKİ API Karşılaştırması</h6>
                                <small class="text-muted">API'deki aparatlı kesim adedi ile panele girilen kayıtlar</small>
                            </div>
                            <button class="btn btn-primary ms-auto" id="btnApiKarsilastir"><i class="bx bx-search"></i></button>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive" style="max-height:420px;overflow:auto">
                                <table class="table table-sm align-middle mb-0 w-100" id="tabloApiKarsilastirma" style="width:100%">
                                    <thead class="table-light">
                                        <tr>
                                            <th data-filter="date">Tarih</th>
                                            <th data-filter="select">Ekip</th>
                                            <th class="text-center" data-filter="number">API</th>
                                            <th class="text-center" data-filter="number">Panel</th>
                                            <th class="text-center" data-filter="number">Fark</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php endif; ?>
        <!-- ============ TANIMLAR ============ -->
        <?php if ($yetkiTanim): ?>
            <div class="tab-pane fade<?= $aktifSekme === 'pane-tanimlar' ? ' show active' : '' ?>" id="pane-tanimlar">
                <div class="card summary-kpi-card mb-0">
                    <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <div class="bg-primary-subtle text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px;">
                                <i class="bx bx-cog fs-5"></i>
                            </div>
                            <div>
                                <h5 class="mb-0 font-size-14 fw-bold">Aparat Tipleri</h5>
                                <p class="text-muted font-size-12 mb-0">Kritik stok sınırları buradan girilir. Stok hareketi görmüş tipler silinmez, pasife alınır.</p>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary top-action-btn shadow-sm text-white" id="btnTipEkle"><i class="bx bx-plus font-size-16"></i> Yeni Tip</button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0 w-100" id="tabloTipler" style="width:100%">
                                <thead class="table-light">
                                    <tr>
                                        <th class="text-center" data-filter="number">Sıra</th>
                                        <th class="text-center" style="width:60px">Görsel</th>
                                        <th data-filter="string">Ad</th>
                                        <th data-filter="string">Kod</th>
                                        <th data-filter="select">Renk</th>
                                        <th class="text-center" data-filter="number">Depo Kritik</th>
                                        <th class="text-center" data-filter="number">Ekip Kritik</th>
                                        <th data-filter="string">Açıklama</th>
                                        <th data-filter="select">Durum</th>
                                        <th class="text-center" style="width: 90px;">İşlem</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ============ MODAL: NASIL ÇALIŞIR ============ -->
<div class="modal fade" id="modalNasilCalisir" tabindex="-1" data-modal-icon="bx bx-help-circle" data-modal-subtitle="Aparatın depodan aboneye yolculuğu, adım adım">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bx bx-help-circle me-1 text-info"></i> Aparat Takip Nasıl Çalışır?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <div class="apf" id="aparatAkis">
                    <div class="apf-sahne" aria-hidden="true">
                        <svg class="apf-yollar" viewBox="0 0 100 100" preserveAspectRatio="none">
                            <line data-yol="tedarik-depo" x1="9" y1="50" x2="29" y2="50"></line>
                            <line data-yol="depo-ekipA" x1="29" y1="50" x2="58" y2="24"></line>
                            <line data-yol="ekipA-abone" x1="58" y1="24" x2="88" y2="24"></line>
                            <line data-yol="abone-ekipB" x1="88" y1="24" x2="58" y2="78"></line>
                            <line data-yol="ekipB-ekipA" x1="58" y1="78" x2="58" y2="24"></line>
                            <line data-yol="ekipA-depo" x1="58" y1="24" x2="29" y2="50"></line>
                        </svg>

                        <div class="apf-dugum apf-dugum--tedarik" data-dugum="tedarik" style="left:9%;top:50%">
                            <span class="apf-ikon"><i class="bx bx-cart"></i></span>
                            <span class="apf-ad">Satın alma</span>
                        </div>
                        <div class="apf-dugum apf-dugum--depo" data-dugum="depo" style="left:29%;top:50%">
                            <span class="apf-ikon"><i class="bx bx-buildings"></i></span>
                            <span class="apf-ad">Depo</span>
                            <span class="apf-sayi" data-sayi="depo">3</span>
                        </div>
                        <div class="apf-dugum apf-dugum--ekip" data-dugum="ekipA" style="left:58%;top:24%">
                            <span class="apf-ikon"><i class="bx bx-user"></i></span>
                            <span class="apf-ad">Ahmet <small>Ekip 3</small></span>
                            <span class="apf-sayi" data-sayi="ekipA">0</span>
                        </div>
                        <div class="apf-dugum apf-dugum--ekip" data-dugum="ekipB" style="left:58%;top:78%">
                            <span class="apf-ikon"><i class="bx bx-user"></i></span>
                            <span class="apf-ad">Mehmet <small>Ekip 5</small></span>
                            <span class="apf-sayi" data-sayi="ekipB">0</span>
                        </div>
                        <div class="apf-dugum apf-dugum--abone" data-dugum="abone" style="left:88%;top:24%">
                            <span class="apf-ikon"><i class="bx bx-home-alt"></i></span>
                            <span class="apf-ad">Abone <small>sayaçta takılı</small></span>
                            <span class="apf-sayi" data-sayi="abone">0</span>
                        </div>

                        <div class="apf-aparat" id="apfAparat" style="left:9%;top:50%"><i class="bx bx-package"></i></div>
                    </div>

                    <div class="apf-anlatim">
                        <span class="apf-kim" id="apfKim">Siz yaparsınız</span>
                        <h6 class="apf-baslik" id="apfBaslik">Depoya Giriş</h6>
                        <p class="apf-metin" id="apfMetin">Aparat satın alındığında depoya eklenir.</p>
                    </div>

                    <div class="apf-kontrol">
                        <button type="button" class="btn btn-sm btn-outline-secondary bg-white" id="apfGeri" title="Önceki adım" aria-label="Önceki adım"><i class="bx bx-chevron-left"></i></button>
                        <button type="button" class="btn btn-sm btn-primary" id="apfOynat" aria-label="Duraklat"><i class="bx bx-pause"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary bg-white" id="apfIleri" title="Sonraki adım" aria-label="Sonraki adım"><i class="bx bx-chevron-right"></i></button>
                        <div class="apf-adimlar" id="apfAdimlar" role="tablist" aria-label="Adımlar"></div>
                    </div>
                </div>

                <div class="apf-ozet">
                    <div class="apf-ozet__kutu">
                        <span class="apf-ozet__etiket apf-ozet__etiket--siz">Siz yaparsınız</span>
                        <div><b>Depoya Giriş</b> · <b>Ekibe Ver</b> · <b>İade Al</b></div>
                        <small>Sayfanın üstündeki üç buton. Başka bir şey girmenize gerek yok.</small>
                    </div>
                    <div class="apf-ozet__kutu">
                        <span class="apf-ozet__etiket apf-ozet__etiket--sistem">Sistem yapar</span>
                        <div><b>Kesme</b> · <b>Açma</b> · <b>Ekip değişimi</b> · <b>Kritik stok uyarısı</b></div>
                        <small>Personel telefondan kesme/açma girince zimmet kendiliğinden düşer veya geri gelir.</small>
                    </div>
                </div>

                <?php if ($yetkiGelismis): ?>
                <hr>
                <h6 class="fw-bold text-muted">Ayrıntılı işleyiş</h6>
                <p class="text-muted">
                    Aparatlar <b>ekibe</b> zimmetlidir, personele değil. Ekip üyeleri gün gün
                    değişebildiği için aparat araçta/ekipte kalır; ekranlarda ekip kodu yerine
                    o ekipte <b>bugün çalışan personelin adı</b> gösterilir.
                </p>

                <h6 class="fw-bold mt-4"><span class="nc-adim">1</span> Beş havuz</h6>
                <p class="text-muted small mb-2">Her aparat daima bu beş havuzdan birindedir. Toplam adet asla kendiliğinden değişmez.</p>
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <span class="nc-havuz"><i class="bx bx-buildings"></i> Depo</span>
                    <span class="nc-havuz"><i class="bx bx-group"></i> Ekip Stoğu</span>
                    <span class="nc-havuz"><i class="bx bx-map-pin"></i> Sahada Takılı</span>
                    <span class="nc-havuz"><i class="bx bx-trash"></i> Hurda</span>
                    <span class="nc-havuz"><i class="bx bx-error"></i> Kayıp</span>
                </div>
                <div class="nc-formul">Depo + Σ(ekipler) + Sahada takılı + Hurda + Kayıp = Toplam alınan aparat</div>
                <p class="text-muted small mt-2 mb-0">
                    Bu eşitlik her aparat tipi için ayrı tutar. <b>Stok Durumu</b> sekmesindeki tablonun
                    en alt satırı bu toplamı gösterir.
                </p>

                <h6 class="fw-bold mt-4"><span class="nc-adim">2</span> Saha işlemi: kesme ve açma</h6>
                <div class="row g-2">
                    <div class="col-md-6">
                        <div class="nc-kutu border-danger-subtle">
                            <div class="fw-bold text-danger mb-1"><i class="bx bx-water"></i> Kesme</div>
                            Ekip stoğundan <b>−1</b> düşer, aparat <b>Sahada Takılı</b> havuzuna geçer.
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="nc-kutu border-success-subtle">
                            <div class="fw-bold text-success mb-1"><i class="bx bx-droplet"></i> Açma</div>
                            Sahada Takılı havuzundan <b>−1</b> düşer; aparatın durumuna göre:
                            <ul class="mb-0 ps-3 mt-1">
                                <li><b>Alındı</b> → açan ekibin stoğuna +1</li>
                                <li><b>Hasarlı geldi</b> → açan ekibin stoğuna +1; ekip bozuk aparatı depoya iade eder, depo <b>İade Al → Bozuk</b> ile hurdaya ayırır</li>
                                <li><b>Bulunamadı</b> → Kayıp havuzuna +1</li>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="alert alert-info py-2 small mt-2 mb-0">
                    <b>Modülün çözdüğü asıl problem:</b> Ekip-3'ün kestiği aboneyi günler sonra Ekip-5 açarsa,
                    aparat kendiliğinden Ekip-5'in stoğuna geçer. Kimin taktığı ile kimin söktüğünün
                    farklı olması sorun değil, sistemin normal işleyişidir.
                </div>

                <h6 class="fw-bold mt-4"><span class="nc-adim">3</span> Depo ve havuz hareketleri</h6>
                <p class="text-muted small mb-2">Sayfanın üstündeki <b>Depoya Giriş / Ekibe Ver / İade Al</b> butonlarından, hurda/kayıp/açılış ise <b>Diğer</b> menüsünden yapılır.</p>
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr><td class="fw-semibold" style="width:38%">Depo Girişi</td><td>Satın alınan aparatlar depoya eklenir. Toplamı artıran tek hareket.</td></tr>
                        <tr><td class="fw-semibold">Depodan Ekibe Çıkış</td><td>Depo −, ekip + . <b>Ekibin zimmeti budur.</b></td></tr>
                        <tr><td class="fw-semibold">Ekipten Depoya İade</td><td>Ekip −, depo +</td></tr>
                        <tr><td class="fw-semibold">Hurdaya Ayır / Kayıp</td><td>Ekip −, hurda veya kayıp + (gerekçe zorunlu)</td></tr>
                        <tr><td class="fw-semibold">Açılış Stoğu</td><td>Modül devreye girerken ekiplerin elindeki mevcut aparatlar. Bir kereye mahsus.</td></tr>
                    </tbody>
                </table>

                <h6 class="fw-bold mt-4"><span class="nc-adim">4</span> Ekipler arası transfer</h6>
                <p class="text-muted small mb-0">
                    Veren ekip telefondan gönderir → kayıt <b>Beklemede</b> durumuna düşer →
                    <b>alan ekip onaylayana kadar stok değişmez</b>. Alan ekip adedi düzelterek de onaylayabilir.
                    Şef bekleyen bir transferi yalnızca <u>iptal</u> edebilir, onaylayamaz — çift onay
                    "ben verdim / bana gelmedi" tartışmasında sistemin hakem olabilmesi için vardır.
                </p>

                <h6 class="fw-bold mt-4"><span class="nc-adim">5</span> Sayım (mutabakat)</h6>
                <p class="text-muted small mb-0">
                    Şef sayım başlatır, her ekip için tip bazında satır açılır. Sayılan adet girilir,
                    sistem farkı hesaplar. <b>Farkları İşle</b> dendiğinde eksik çıkanlar Kayıp havuzuna yazılır,
                    fazla çıkanlar Kayıp havuzundan düşülür — böylece toplam adet korunur.
                    Farklı çıkan her satır için açıklama zorunludur.
                </p>

                <h6 class="fw-bold mt-4"><span class="nc-adim">6</span> Bilinmesi gereken kurallar</h6>
                <ul class="text-muted small mb-0 ps-3">
                    <li><b>Ana defter esastır.</b> Stok tablosu yalnızca hızlı okuma içindir ve her hareketle aynı anda güncellenir. Aralarında fark oluşursa sayfanın üstünde kırmızı uyarı çıkar, "Bakiyeyi Onar" ile defterden yeniden hesaplanır.</li>
                    <li><b>Kayıt silinmez, iptal edilir.</b> İptalde ters hareket yazılır, iz kaybolmaz.</li>
                    <li><b>Negatif stok engellenmez.</b> Ekipte o tipten aparat yokken kesme girilirse kayıt yine alınır, kırmızı işaretlenir ve şefe raporlanır — saha kilitlenmesin diye.</li>
                    <li><b>Fotoğraf zorunlu.</b> Her saha kaydında sayaç ve aparat fotoğrafı istenir.</li>
                    <li><b>Çevrimdışı çalışır.</b> Kapsama dışında girilen kayıt telefonda kuyruğa alınır, bağlantı gelince gönderilir. Hareket, kaydın gönderildiği güne değil <b>işlemin yapıldığı güne</b> ve o gün geçerli olan ekibe yazılır.</li>
                    <li><b>Mükerrer uyarısı:</b> Aynı abonede aynı gün aynı işlem ikinci kez girilirse kayıt işaretlenir.</li>
                </ul>

                <h6 class="fw-bold mt-4"><span class="nc-adim">7</span> İlk kurulum sırası</h6>
                <ol class="text-muted small mb-0 ps-3">
                    <li><b>Tanımlar</b> sekmesinden aparat tipleri girilir.</li>
                    <li><b>Depo Girişi</b> ile mevcut aparat mevcudu depoya işlenir.</li>
                    <li>Her ekip için <b>Açılış Stoğu</b> ya da <b>Depodan Ekibe Çıkış</b> yapılır.</li>
                    <li>Saha personeli telefonda <b>Hızlı İşlemler → Aparat Takip</b> ekranından kayda başlar.</li>
                </ol>

                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ MODAL: HAVUZ HAREKETİ ============ -->
<div class="modal fade" id="modalHavuz" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="formHavuz">
                <div class="modal-header">
                    <h5 class="modal-title" id="havuzModalBaslik">Depoya Giriş</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <input type="hidden" id="havuz_tur" value="depo_giris">
                        <div class="col-12"><p class="text-muted small mb-0" id="havuzModalAciklama"></p></div>
                        <div class="col-12" id="havuzEkipAlan"><?= Form::FormSelect2('havuz_ekip', $ekipSecimOptions, '', 'Personel / Ekip', 'bx bx-user') ?></div>
                        <div class="col-7"><?= Form::FormSelect2('havuz_aparat', $tipSecimOptions, '', 'Aparat Tipi', 'bx bx-package', 'key', '', 'form-select select2', true) ?></div>
                        <div class="col-5"><?= Form::FormFloatInput('number', 'havuz_adet', '1', '1', 'Adet', 'bx bx-hash', 'form-control', true) ?></div>
                        <div class="col-12 d-none" id="havuzBakiyeBilgi"><span class="badge bg-light text-dark border px-2 py-1 font-size-12" id="havuzBakiyeMetin"></span></div>
                        <div class="col-12 d-none" id="havuzBozukAlan">
                            <div class="form-check form-switch p-2 ps-5 border rounded-3 bg-danger-subtle border-danger-subtle mb-0">
                                <input class="form-check-input" type="checkbox" id="havuz_bozuk">
                                <label class="form-check-label fw-semibold text-danger" for="havuz_bozuk">Aparat bozuk / hasarlı — hurdaya ayır</label>
                                <div class="small text-muted">İşaretlenirse aparat depoya girmez, ekibin zimmetinden düşüp hurdaya geçer.</div>
                            </div>
                        </div>
                        <div class="col-12"><?= Form::FormFloatTextarea('havuz_aciklama', '', 'Açıklama / irsaliye no', 'Açıklama', 'bx bx-note') ?></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============ MODAL: TOPLU HAVUZ HAREKETİ (ekip x aparat) ============ -->
<div class="modal fade" id="modalHavuzToplu" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="topluBaslik">Ekibe Ver</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="toplu_tur" value="depo_cikis">
                <p class="text-muted small mb-2" id="topluAciklama"></p>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <div class="sayim-liste-arama flex-grow-1">
                        <i class="bx bx-search"></i>
                        <input type="search" id="topluArama" placeholder="Ekip veya personel ara" autocomplete="off">
                    </div>
                    <div class="sayim-chip-grup" id="topluFiltre">
                        <button type="button" class="active" data-filtre="tum">Tümü</button>
                        <button type="button" data-filtre="girilen">Girilenler <span class="sayim-chip-say" id="topluSayGirilen">0</span></button>
                    </div>
                </div>
                <div class="toplu-tablo-kap" id="topluTabloKap"></div>
                <div class="row g-2 mt-2 align-items-center">
                    <div class="col-md" id="topluAciklamaAlan"><?= Form::FormFloatInput('text', 'toplu_aciklama', '', 'Açıklama / irsaliye no', 'Açıklama / irsaliye no (tüm kayıtlara yazılır)', 'bx bx-note') ?></div>
                    <div class="col-md-auto d-none" id="topluBozukAlan">
                        <div class="form-check form-switch p-2 ps-5 pe-3 border rounded-3 bg-danger-subtle border-danger-subtle mb-0">
                            <input class="form-check-input" type="checkbox" id="toplu_bozuk">
                            <label class="form-check-label fw-semibold text-danger small" for="toplu_bozuk">Bozuk / hasarlı — hurdaya ayır</label>
                        </div>
                    </div>
                    <div class="col-md-3 d-none" id="topluCezaAlan">
                        <div class="form-floating form-floating-custom">
                            <input type="number" step="0.01" min="0" class="form-control border-danger-subtle" id="toplu_ceza_tutari" placeholder="Aparat Başına Ceza (₺)">
                            <label for="toplu_ceza_tutari" class="text-danger">Aparat Başına Ceza (₺)</label>
                            <div class="form-floating-icon"><i class="bx bx-lira text-danger"></i></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <div class="me-auto small text-muted" id="topluOzetMetin">Henüz adet girilmedi.</div>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                <button type="button" class="btn btn-primary" id="btnTopluKaydet" disabled>Kaydet</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ MODAL: TOPLU DEPOYA GİRİŞ ============ -->
<div class="modal fade" id="modalDepoGiris" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Depoya Giriş</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">Satın alınan veya depoya gelen aparatların adetlerini girin. Gelmeyen aparatları boş bırakın.</p>
                <div class="toplu-tablo-kap" id="dgTabloKap" style="min-height:0"></div>
                <div class="mt-2"><?= Form::FormFloatInput('text', 'dg_aciklama', '', 'Açıklama / irsaliye no', 'Açıklama / irsaliye no (tüm kayıtlara yazılır)', 'bx bx-note') ?></div>
            </div>
            <div class="modal-footer">
                <div class="me-auto small text-muted" id="dgOzetMetin">Henüz adet girilmedi.</div>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                <button type="button" class="btn btn-primary" id="btnDgKaydet" disabled>Kaydet</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ MODAL: AÇIK SAYIMA EKİP / PERSONEL EKLE ============ -->
<?php if ($yetkiSayim): ?>
<div class="modal fade" id="modalSayimEkle" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Sayıma Ekip / Personel Ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body" id="seKap">
                <p class="text-muted small mb-2">Sayımda henüz yer almayan ekip ve personel listelenir. Seçtikleriniz, o anki stokları sistem adedi olarak sayıma eklenir.</p>
                <div class="alert alert-light border small d-none" id="seBosMesaj">Eklenecek ekip veya personel kalmadı, hepsi sayımda.</div>
                <div class="sayim-liste-arama mb-2">
                    <i class="bx bx-search"></i>
                    <input type="search" id="seArama" placeholder="Ekip veya personel ara" autocomplete="off">
                </div>
                <div class="sayim-chip-grup mb-2" id="seGrupFiltre"></div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="seGorunenleriSec">Görünenleri seç</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="seGorunenleriKaldir">Görünenleri kaldır</button>
                    <span class="ms-auto small text-muted" id="seSecimOzet"></span>
                </div>
                <div class="sy-liste" id="seListe"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                <button type="button" class="btn btn-primary" id="btnSayimEkleKaydet" disabled>Sayıma Ekle</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ============ MODAL: MANUEL SAHA KAYDI ============ -->
<?php if ($yetkiGelismis): ?>
<div class="modal fade" id="modalIslem" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form id="formIslem">
                <div class="modal-header">
                    <h5 class="modal-title">Manuel Saha Kaydı</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4"><?= Form::FormSelect2('mi_islem_tipi', ['kesme' => 'Kesme', 'acma' => 'Açma'], 'kesme', 'İşlem Tipi', 'bx bx-transfer', 'key', '', 'form-select select2', true) ?></div>
                        <div class="col-md-4"><?= Form::FormSelect2('mi_ekip', $ekipSecimOptions, '', 'Personel / Ekip', 'bx bx-user', 'key', '', 'form-select select2', true) ?></div>
                        <div class="col-md-4"><?= Form::FormDate('mi_tarih', Date::dmY($bugun), 'Tarih') ?></div>
                        <div class="col-md-4"><?= Form::FormFloatInput('text', 'mi_abone_no', '', 'Abone No', 'Abone No', 'bx bx-user') ?></div>
                        <div class="col-md-4"><?= Form::FormFloatInput('text', 'mi_sayac_no', '', 'Sayaç No', 'Sayaç No', 'bx bx-tachometer') ?></div>
                        <div class="col-md-4"><?= Form::FormFloatInput('text', 'mi_ilce', '', 'İlçe', 'İlçe', 'bx bx-map') ?></div>
                        <div class="col-md-5"><?= Form::FormSelect2('mi_aparat', $tipSecimOptions, '', 'Aparat Tipi', 'bx bx-package') ?></div>
                        <div class="col-md-3"><?= Form::FormFloatInput('number', 'mi_adet', '1', '1', 'Adet', 'bx bx-hash') ?></div>
                        <div class="col-md-4" id="miDurumAlan" style="display:none">
                            <?= Form::FormSelect2('mi_aparat_durumu', KesmeAcmaIslemModel::APARAT_DURUMLARI, 'alindi', 'Aparat Durumu', 'bx bx-check-shield') ?>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="mi_aparatsiz">
                                <label class="form-check-label" for="mi_aparatsiz">Bu işlemde aparat kullanılmadı</label>
                            </div>
                        </div>
                        <div class="col-12"><?= Form::FormFloatTextarea('mi_aciklama', '', 'Açıklama', 'Açıklama', 'bx bx-note') ?></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                    <button type="submit" class="btn btn-primary">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============ MODAL: İŞLEM DETAY ============ -->
<div class="modal fade" id="modalIslemDetay" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Saha İşlem Detayı</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="islemDetayIcerik"></div>
            <div class="modal-footer">
                <?php if ($yetkiIptal): ?>
                    <button type="button" class="btn btn-outline-danger me-auto" id="btnIslemIptal">
                        <i class="bx bx-x-circle me-1"></i> Kaydı İptal Et
                    </button>
                <?php endif; ?>
                <?php if ($yetkiSil): ?>
                    <button type="button" class="btn btn-danger me-auto" id="btnIslemSil">
                        <i class="bx bx-trash me-1"></i> Kaydı Sil
                    </button>
                <?php endif; ?>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<?php endif; ?>
<!-- ============ MODAL: APARAT TİPİ ============ -->
<?php if ($yetkiTanim): ?>
    <div class="modal fade" id="modalTip" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="formTip" enctype="multipart/form-data">
                    <input type="hidden" id="tip_id" value="0">
                    <input type="hidden" id="tip_resim_sil" value="0">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tipModalBaslik">Yeni Aparat Tipi</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-8"><?= Form::FormFloatInput('text', 'tip_ad', '', 'Küresel Aparat', 'Aparat Adı', 'bx bx-package', 'form-control', true, 100) ?></div>
                            <div class="col-4"><?= Form::FormFloatInput('text', 'tip_kod', '', 'KUR', 'Kod', 'bx bx-hash', 'form-control', true, 20) ?></div>
                            <div class="col-6"><?= Form::FormSelect2('tip_renk', $renkOptions, 'primary', 'Renk', 'bx bx-palette') ?></div>
                            <div class="col-6"><?= Form::FormFloatInput('number', 'tip_sira', '1', '1', 'Sıra', 'bx bx-sort') ?></div>
                            <div class="col-6"><?= Form::FormFloatInput('number', 'tip_depo_kritik', '0', '0', 'Depo kritik stok', 'bx bx-buildings') ?></div>
                            <div class="col-6"><?= Form::FormFloatInput('number', 'tip_ekip_kritik', '0', '0', 'Ekip kritik stok', 'bx bx-group') ?></div>
                            <div class="col-12"><p class="text-muted small mb-0">Stok bu sayıya düştüğünde ana sayfada ve personelin telefonunda uyarı çıkar. 0 = uyarı yok.</p></div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="tip_varsayilan_kirma">
                                    <label class="form-check-label" for="tip_varsayilan_kirma">Tipi bilinmeyen online işlemlerde bu tip kullanılsın</label>
                                    <div class="small text-muted">Puantajdan gelen online kesme, açma ve aparat kırma kayıtları bu tipten işlenir. Yalnız bir tip işaretlenebilir.</div>
                                </div>
                            </div>
                            <div class="col-12"><?= Form::FormFloatTextarea('tip_aciklama', '', 'Açıklama', 'Açıklama', 'bx bx-note') ?></div>
                            <div class="col-12">
                                <label for="tip_resim" class="form-label fw-semibold small text-muted mb-1"><i class="bx bx-image me-1"></i> Aparat Görseli (İsteğe Bağlı)</label>
                                <input class="form-control" type="file" id="tip_resim" accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml">
                                <div class="form-text text-muted small">Max 5MB (JPG, PNG, WEBP, GIF, SVG). Görsel şifrelenerek saklanır.</div>
                                <div id="tip_resim_onizleme_kutu" class="d-none mt-2 text-center border rounded p-2 bg-light position-relative">
                                    <img id="tip_resim_img" src="" class="img-thumbnail" style="max-height: 120px; object-fit: contain;" alt="Aparat Önizleme">
                                    <div class="mt-2">
                                        <button type="button" class="btn btn-sm btn-outline-danger" id="btnTipResimSil"><i class="bx bx-trash me-1"></i> Resmi Kaldır</button>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="tip_aktif" checked>
                                    <label class="form-check-label" for="tip_aktif">Aktif</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                        <button type="submit" class="btn btn-primary">Kaydet</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============ MODAL: TIP RESİM BÜYÜK ÖNİZLEME ============ -->
<div class="modal fade" id="modalTipResimOnizleme" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTipResimBaslik">Aparat Görseli</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center p-3">
                <img id="modalTipResimImg" src="" class="img-fluid rounded shadow-sm" style="max-height: 500px; width: auto;" alt="Aparat Görseli">
            </div>
        </div>
    </div>
</div>

<!-- ============ MODAL: SAYIM BAŞLAT ============ -->
<?php if ($yetkiSayim): ?>
    <div class="modal fade" id="modalSayim" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <form id="formSayim">
                    <div class="modal-header">
                        <h5 class="modal-title">Sayım Başlat</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-12"><?= Form::FormFloatInput('text', 'sayim_baslik', 'Aparat Sayımı ' . date('d.m.Y'), '', 'Sayım Başlığı', 'bx bx-clipboard', 'form-control', true, 100) ?></div>
                            <div class="col-12" id="syKap">
                                <label class="form-label small text-muted mb-1">Sayıma dahil edilecek ekip ve personel</label>
                                <div class="sayim-liste-arama mb-2">
                                    <i class="bx bx-search"></i>
                                    <input type="search" id="syArama" placeholder="Ekip veya personel ara" autocomplete="off">
                                </div>
                                <div class="sayim-chip-grup mb-2" id="syGrupFiltre"></div>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="syGorunenleriSec">Görünenleri seç</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="syGorunenleriKaldir">Görünenleri kaldır</button>
                                    <span class="ms-auto small text-muted" id="sySecimOzet"></span>
                                </div>
                                <div class="sy-liste" id="syListe"></div>
                            </div>
                            <div class="col-12"><?= Form::FormFloatTextarea('sayim_aciklama', '', 'Açıklama', 'Açıklama', 'bx bx-note') ?></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                        <button type="submit" class="btn btn-primary">Sayımı Başlat</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="modal fade" id="modalSahipHareketGecmisi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-primary-subtle text-primary rounded-circle d-flex align-items-center justify-content-center" style="width:42px;height:42px;">
                        <i class="bx bx-history fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title mb-0" id="sahipGecmisBaslik">Hareket Geçmişi</h5>
                        <div class="small text-muted" id="sahipGecmisAltBaslik"></div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body p-0">
                <div id="sahipGecmisIcerik" class="p-3"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="modalSayimExcel" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-warning-subtle text-warning rounded-circle d-flex align-items-center justify-content-center" style="width:44px;height:44px;">
                        <i class="bx bx-upload fs-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title mb-0">Excel ile Sayım</h5>
                        <div class="small text-muted">Sayım formunu indirin, doldurup yükleyin.</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-success bg-success bg-opacity-10 border border-success border-opacity-25 mb-3">
                    <div class="d-flex align-items-start">
                        <i class="bx bx-download fs-4 me-2 text-success"></i>
                        <div class="flex-grow-1">
                            <h6 class="mb-1"><strong>Sayım Formunu İndirin</strong></h6>
                            <p class="mb-2 small text-muted">
                                Ekip ve personel ayrı sütunlarda, aparat tipleri ise yan yana sütunlarda yer alır. Hücrelerde şu ana kadar girilen sayılan adetler bulunur; "Sistem Stok" sayfasında sistemdeki adetleri görebilirsiniz.
                            </p>
                            <a href="#" id="btnSayimFormIndir" class="btn btn-sm btn-success">
                                <i class="bx bx-download me-1"></i>Sayım Formunu İndir
                            </a>
                        </div>
                    </div>
                </div>
                <?php if ($yetkiSayim): ?>
                    <div id="sayimExcelYukleBlok">
                        <label for="sayimExcelDosya" class="form-label">Excel Dosyası Seçin (.xlsx)</label>
                        <input class="form-control" type="file" id="sayimExcelDosya" accept=".xlsx">
                        <div class="form-text">
                            Satırda en az bir adet girilmişse boş hücreler 0 kabul edilir. Tamamen boş ekip satırları ve TOPLAM satırı atlanır.
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                <?php if ($yetkiSayim): ?>
                    <button type="button" class="btn btn-primary" id="btnSayimExcelGonder" disabled>Yükle</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
    window.aparatYetki = {
        depo: <?= $yetkiDepo ? 'true' : 'false' ?>,
        iptal: <?= $yetkiIptal ? 'true' : 'false' ?>,
        sil: <?= $yetkiSil ? 'true' : 'false' ?>,
        sayim: <?= $yetkiSayim ? 'true' : 'false' ?>,
        tanim: <?= $yetkiTanim ? 'true' : 'false' ?>,
        transfer: <?= $yetkiTransfer ? 'true' : 'false' ?>,
        gelismis: <?= $yetkiGelismis ? 'true' : 'false' ?>
    };
    window.aparatSonKayipCeza = <?= json_encode((new AparatHareketModel())->sonKayipCezaTutari()) ?>;
    window.aparatEkipler = <?= json_encode(array_values(array_map(fn($e) => [
        'id' => (int) $e['sahip_id'],
        'adi' => $e['ekip_kodu'],
        'uyeler' => $e['uyeler'],
        'grup' => $e['grup'],
    ], array_filter($stokSahipleri, fn($e) => $e['sahip_tipi'] === 'ekip'))), JSON_UNESCAPED_UNICODE) ?>;
    window.aparatPersoneller = <?= json_encode(array_values(array_map(fn($p) => [
        'id' => (int) $p['sahip_id'],
        'adi' => $p['baslik'],
        'gorev' => $p['gorev'],
        'ekip' => $p['ekip_kodu'],
        'grup' => $p['grup'],
    ], array_filter($stokSahipleri, fn($p) => $p['sahip_tipi'] === 'personel'))), JSON_UNESCAPED_UNICODE) ?>;
    window.aparatTipleri = <?= json_encode(array_map(fn($t) => [
        'id' => (int) $t['id'],
        'ad' => $t['ad'],
        'kod' => $t['kod'],
        'renk' => $t['renk'],
        'aktif' => (int) $t['is_active'],
        'depo_kritik' => (int) $t['depo_kritik_stok'],
        'ekip_kritik' => (int) $t['ekip_kritik_stok'],
    ], $tipler), JSON_UNESCAPED_UNICODE) ?>;
</script>
<script src="views/aparat-takip/js/list.js?v=<?= filemtime(__DIR__ . '/js/list.js') ?>"></script>
