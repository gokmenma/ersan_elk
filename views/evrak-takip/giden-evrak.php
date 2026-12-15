<?php
require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Form;
use App\Helper\Security;
use App\Model\EvrakTakipModel;
use App\Model\FirmaModel;
use App\Model\PersonelModel;
use App\Model\SettingsModel;
use App\Service\IcraUstYaziService;
use App\Service\Gate;

$Evrak = new EvrakTakipModel();
$Personel = new PersonelModel();
$Settings = new SettingsModel();
$firmaId = (int) ($_SESSION['firma_id'] ?? 0);
$canSendKep = Gate::allows('evrak-takip/kep');
$firma = (new FirmaModel())->find($firmaId);
$settings = (object) $Settings->getAllSettingsAsKeyValue($firmaId);
$personeller = $Personel->all(false, 'all_with_external');
$gelenEvraklar = $Evrak->getGelenEvraklar();
$signingUsers = $Evrak->getSigningUsers();

$encryptedId = (string) ($_GET['id'] ?? '');
$record = null;
if ($encryptedId !== '') {
    $recordId = (int) Security::decrypt($encryptedId);
    $record = $recordId > 0 ? $Evrak->getById($recordId) : null;
    if (!$record || $record->evrak_tipi !== 'giden') {
        echo '<div class="alert alert-danger">Giden evrak bulunamadı.</div>';
        return;
    }
}

$kepSettingsModel = new \App\Model\KepSettingsModel();
$kepSettings = $kepSettingsModel->getSettings($firmaId, null, true);
$kepMesajModel = new \App\Model\KepMesajModel();
$kepMesaj = $record ? $kepMesajModel->getByEvrakId($firmaId, (int) $record->id) : null;
$kepDelilModel = new \App\Model\KepDelilModel();
$kepDelilleri = $kepMesaj ? $kepDelilModel->getDelillerByMesajId((int) $kepMesaj['id']) : [];

$icraUstYazi = new IcraUstYaziService();
$icraPersonelOptions = $icraUstYazi->icrasiOlanPersoneller();

$prefill = [];
$icraParam = (string) ($_GET['icra_id'] ?? '');
if ($icraParam !== '' && !$record) {
    try {
        $taslak = $icraUstYazi->build((int) Security::decrypt($icraParam));
        $prefill = [
            'konu' => $taslak['konu'],
            'kurum_adi' => $taslak['kurum_adi'],
            'ilgiler' => $taslak['ilgiler'],
            'aciklama' => $taslak['aciklama_html'],
            'ilgili_personel_id' => $taslak['personel_id'],
        ];
    } catch (\Throwable $e) {
        error_log('Giden evrak icra ön doldurma hatası: ' . $e->getMessage());
    }
}

$cevapGelen = null;
$cevapAiGelenId = '';
$cevapBaglam = [];
$cevapParam = (string) ($_GET['cevap_id'] ?? '');
if ($cevapParam !== '' && !$record) {
    $cevapGelenId = (int) Security::decrypt($cevapParam);
    $adayGelen = $cevapGelenId > 0 ? $Evrak->getById($cevapGelenId) : false;
    if ($adayGelen && $adayGelen->evrak_tipi === 'gelen') {
        $cevapGelen = $adayGelen;
        $gelenTarih = !empty($adayGelen->tarih) ? date('d.m.Y', strtotime((string) $adayGelen->tarih)) : '';
        $gelenNo = trim((string) $adayGelen->evrak_no);
        $gelenKurum = trim((string) $adayGelen->kurum_adi);
        if ($gelenTarih !== '' && $gelenNo !== '') {
            $cevapIlgi = $gelenKurum !== ''
                ? "{$gelenTarih} tarihli ve {$gelenKurum}'nın {$gelenNo} sayılı yazısı."
                : "{$gelenTarih} tarihli ve {$gelenNo} sayılı yazınız.";
        } elseif ($gelenTarih !== '') {
            $cevapIlgi = "{$gelenTarih} tarihli yazınız.";
        } elseif ($gelenNo !== '') {
            $cevapIlgi = "{$gelenNo} sayılı yazınız.";
        } else {
            $cevapIlgi = '';
        }
        $gelenKonu = trim((string) $adayGelen->konu);
        $prefill = [
            'konu' => $gelenKonu !== '' && !preg_match('/\bhk\.?$/iu', $gelenKonu) ? $gelenKonu . ' Hk.' : $gelenKonu,
            'kurum_adi' => $gelenKurum,
            'ilgiler' => $cevapIlgi,
            'personel_id' => $adayGelen->personel_id ?? '',
            'ilgili_personel_id' => $adayGelen->ilgili_personel_id ?? '',
        ];
        $cevapBaglam = [
            'gelen_evrak_no' => $gelenNo,
            'gelen_evrak_tarihi' => $gelenTarih,
            'gelen_kurum' => $gelenKurum,
            'gelen_konu' => trim((string) $adayGelen->konu),
        ];
        if (!empty($adayGelen->dosya_yolu) || $Evrak->getAttachments((int) $adayGelen->id)) {
            $cevapAiGelenId = Security::encrypt((int) $adayGelen->id);
        }
    } else {
        error_log('Giden evrak cevap ön doldurma: geçersiz veya erişilemeyen gelen evrak.');
    }
}

$value = static fn(string $field, mixed $default = '') => $record->$field ?? ($prefill[$field] ?? $default);
$defaultEvrakNo = $record ? ($record->evrak_no ?? '') : 'Kayıtta Alacak';
$dateValue = $record && !empty($record->tarih) ? date('d.m.Y', strtotime($record->tarih)) : date('d.m.Y');

$personelOptions = ['' => 'Seçiniz...'];
foreach ($personeller as $personel) {
    $personelOptions[$personel->id] = $personel->adi_soyadi;
}
$gelenOptions = ['' => 'İlişkili gelen evrak seçiniz...'];
$gelenEvrakMap = [];
$ilgiOptions = ['' => ''];
foreach ($gelenEvraklar as $gelen) {
    $encId = Security::encrypt($gelen->id);
    $ilgiOptions[$encId] = [
        'name' => ($gelen->evrak_no ?: '-') . ' — ' . $gelen->konu,
        'data' => [
            'no' => (string) $gelen->evrak_no,
            'konu' => (string) $gelen->konu,
            'tarih' => !empty($gelen->tarih) ? date('d.m.Y', strtotime($gelen->tarih)) : '',
            'kurum' => (string) $gelen->kurum_adi,
        ],
    ];
    $gelenOptions[$encId] = ($gelen->evrak_no ?: '-') . ' — ' . $gelen->konu . ' (' . date('d.m.Y', strtotime($gelen->tarih)) . ')';
    $gelenEvrakMap[$encId] = [
        'id' => $encId,
        'evrak_no' => (string) ($gelen->evrak_no ?: ''),
        'tarih' => !empty($gelen->tarih) ? date('d.m.Y', strtotime($gelen->tarih)) : '',
        'konu' => (string) ($gelen->konu ?: ''),
        'kurum_adi' => (string) ($gelen->kurum_adi ?: ''),
    ];
}
$selectedSignerIds = json_decode((string) ($record->imza_kullanici_ids ?? '[]'), true) ?: [];
if ($record && $selectedSignerIds !== []) {
    $existingSigners = $Evrak->getSigningUsersByIds($selectedSignerIds);
    $signingUserIds = array_map(fn($u) => (int) $u->id, $signingUsers);
    foreach ($existingSigners as $exUser) {
        if (!in_array((int) $exUser->id, $signingUserIds, true)) {
            $exUser->adi_soyadi .= ' (Pasif)';
            $signingUsers[] = $exUser;
        }
    }
}

$signingUsersList = [];
$signingUserMap = [];
foreach ($signingUsers as $user) {
    $encId = Security::encrypt((int) $user->id);
    $user->enc_id = $encId;
    $signingUserMap[(int) $user->id] = $user;
    $signingUsersList[] = [
        'id' => $encId,
        'raw_id' => (int) $user->id,
        'name' => (string) $user->adi_soyadi,
        'title' => (string) ($user->imza_unvani ?? ''),
    ];
}

$currentUserId = (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
$defaultSignersRaw = $Evrak->getDefaultSigners($currentUserId, $firmaId);
$defaultSignersList = [];
foreach ($defaultSignersRaw as $defItem) {
    $uid = (int) ($defItem['user_id'] ?? 0);
    if (isset($signingUserMap[$uid])) {
        $user = $signingUserMap[$uid];
        $defaultSignersList[] = [
            'id' => $user->enc_id,
            'raw_id' => (int) $user->id,
            'name' => (string) $user->adi_soyadi,
            'title' => (string) ($user->imza_unvani ?? ''),
            'kimin_adina' => (string) ($defItem['kimin_adina'] ?? ''),
        ];
    }
}

$savedKiminAdina = json_decode((string) ($record->imza_kimin_adina_json ?? '[]'), true) ?: [];
$initialSelectedSigners = [];
foreach ($selectedSignerIds as $idx => $id) {
    $id = (int) $id;
    if (isset($signingUserMap[$id])) {
        $user = $signingUserMap[$id];
        $initialSelectedSigners[] = [
            'id' => $user->enc_id,
            'raw_id' => (int) $user->id,
            'name' => (string) $user->adi_soyadi,
            'title' => (string) ($user->imza_unvani ?? ''),
            'kimin_adina' => (string) ($savedKiminAdina[$idx] ?? ''),
        ];
    }
}
if (!$record && $initialSelectedSigners === [] && $defaultSignersList !== []) {
    $initialSelectedSigners = $defaultSignersList;
    $savedKiminAdina = array_column($defaultSignersList, 'kimin_adina');
}
$selectedRelated = !empty($record->ilgili_evrak_id) ? Security::encrypt($record->ilgili_evrak_id) : ($cevapGelen ? Security::encrypt((int) $cevapGelen->id) : '');
$solLogoPath = (string) ($settings->sol_logo_yolu ?? $firma->logo_yolu ?? '');
$sagLogoPath = (string) ($settings->sag_logo_yolu ?? '');
$onayDurumu = $record->onay_durumu ?? 'taslak';
$kilitli = $record && $onayDurumu !== 'taslak';
if ($record && $onayDurumu === 'taslak') {
    $Evrak->ensureApprovalRowsForDrafts();
}
$onayKayitlari = $record ? $Evrak->getApprovalState((int) $record->id) : [];
$bekleyenImzam = false;
$onaylananSayisi = 0;
foreach ($onayKayitlari as $onayKaydi) {
    if ($onayKaydi['durum'] === 'onaylandi') {
        $onaylananSayisi++;
    } elseif ((int) $onayKaydi['kullanici_id'] === $currentUserId) {
        $bekleyenImzam = true;
    }
}
$siradakiImzaci = $record ? $Evrak->getNextPendingSigner((int) $record->id) : null;
$siraBende = $siradakiImzaci && (int) $siradakiImzaci->kullanici_id === $currentUserId;
$geriAlinabilir = $record ? $Evrak->canRevokeApproval($record, $currentUserId) : false;
$iadeGerekcesi = trim((string) ($record->e_imza_iade_gerekcesi ?? ''));
$iadeEden = '';
if ($iadeGerekcesi !== '' && !empty($record->e_imza_iade_kullanici_id)) {
    $iadeEdenUser = (new \App\Model\UserModel())->find((int) $record->e_imza_iade_kullanici_id);
    $iadeEden = (string) ($iadeEdenUser->adi_soyadi ?? '');
}

$existingAttachments = [];
if ($record) {
    foreach ($Evrak->getAttachments((int) $record->id) as $attachment) {
        $existingAttachments[] = [
            'id' => Security::encrypt($attachment->id),
            'name' => $attachment->dosya_adi,
            'path' => $attachment->dosya_yolu,
            'size' => (int) $attachment->dosya_boyutu,
            'date' => $attachment->olusturma_tarihi,
        ];
    }
}
$kayitliKanal = (string) ($record->gonderim_kanali ?? 'normal');
$gonderimKanali = $record && ($kayitliKanal === 'kep' || !empty($record->kep_mesaj_id) || !empty($kepMesaj)) ? 'kep' : (in_array($kayitliKanal, ['posta', 'uyap', 'elden'], true) ? $kayitliKanal : 'normal');
$onayTuru = (string) ($record->onay_turu ?? 'eimza');
$onayTuruMetni = match ($onayTuru) {
    'islak_imza' => 'ıslak imza',
    'mobil_imza' => 'mobil imza',
    default => 'elektronik imza',
};
$kepAlicilarValue = (string) ($value('kep_alicilar', '') ?: $value('alici_kep', ''));
$gonderimTuruOptions = [];
if ($canSendKep || $gonderimKanali === 'kep') {
    $gonderimTuruOptions['kep'] = 'Kayıtlı Elektronik Posta (KEP)';
}
$gonderimTuruOptions += [
    'normal' => 'Normal Gönderim',
    'posta' => 'Posta ile Gönderim (PTT / Kargo)',
    'uyap' => 'UYAP Üzerinden Gönderim',
    'elden' => 'Elden Teslim',
];
?>

<div class="container-fluid">
    <?php $maintitle = 'Evrak Takip'; $title = $record ? 'Giden Evrak Düzenle' : 'Yeni Giden Evrak'; include 'layouts/breadcrumb.php'; ?>

    <?php if ($cevapGelen): ?>
        <div class="cevap-banner mb-3">
            <span class="cevap-banner-ikon"><i class="bx bx-reply"></i></span>
            <div class="flex-grow-1 min-w-0">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <span class="fw-bold">Gelen evraka cevap hazırlanıyor</span>
                    <?php if (!empty($cevapGelen->cevap_verildi_mi)): ?>
                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold"><i class="bx bx-error-circle"></i> Daha önce cevaplandı olarak işaretlenmiş</span>
                    <?php endif; ?>
                </div>
                <div class="cevap-banner-bilgi">
                    <span><i class="bx bx-hash"></i> <?php echo htmlspecialchars((string) ($cevapGelen->evrak_no ?: '-'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="text-truncate" title="<?php echo htmlspecialchars((string) $cevapGelen->konu, ENT_QUOTES, 'UTF-8'); ?>"><i class="bx bx-text"></i> <?php echo htmlspecialchars((string) $cevapGelen->konu, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span><i class="bx bx-buildings"></i> <?php echo htmlspecialchars((string) $cevapGelen->kurum_adi, ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <div class="cevap-banner-not">Muhatap, konu ve ilgi alanları bu evraktan dolduruldu. Kayıt sonrasında gelen evrak "cevap verildi" olarak işaretlenir.</div>
            </div>
        </div>
        <style>
            .cevap-banner { display: flex; gap: 14px; align-items: flex-start; padding: 14px 16px; background: #fff; border: 1px solid #e2e8f0; border-left: 4px solid #0891b2; border-radius: 12px; box-shadow: 0 2px 10px rgba(15,23,42,.05); }
            .cevap-banner-ikon { width: 40px; height: 40px; border-radius: 10px; background: #ecfeff; color: #0891b2; display: inline-flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0; }
            .cevap-banner-bilgi { display: flex; flex-wrap: wrap; gap: 6px 18px; font-size: 13px; color: #334155; }
            .cevap-banner-bilgi span { display: inline-flex; align-items: center; gap: 5px; min-width: 0; max-width: 100%; }
            .cevap-banner-bilgi i { color: #64748b; }
            .cevap-banner-not { margin-top: 4px; font-size: 12px; color: #64748b; }
            html[data-theme-preset="macos-dark"] .cevap-banner, body[data-layout-mode="dark"] .cevap-banner { background: rgba(255,255,255,.04); border-color: rgba(255,255,255,.1); border-left-color: #22d3ee; }
            html[data-theme-preset="macos-dark"] .cevap-banner-bilgi, body[data-layout-mode="dark"] .cevap-banner-bilgi { color: #e2e8f0; }
</style>
    <?php endif; ?>

    <?php if ($kilitli): ?>
        <div class="alert <?php echo $onayDurumu === 'onaylandi' ? 'alert-success' : 'alert-warning'; ?> d-flex align-items-start border-0 shadow-sm mb-3">
            <i data-feather="lock" class="icon-sm me-2 mt-1"></i>
            <div>
                <?php if ($onayDurumu === 'onaylandi'): ?>
                    <div class="fw-bold">Bu evrak <?php echo htmlspecialchars($onayTuruMetni, ENT_QUOTES, 'UTF-8'); ?> akışıyla onaylanmıştır.</div>
                    <div class="small">
                        Onay tarihi: <?php echo $record->e_imza_onay_tarihi ? htmlspecialchars(date('d.m.Y H:i', strtotime($record->e_imza_onay_tarihi)), ENT_QUOTES, 'UTF-8') : '-'; ?>
                        &nbsp;•&nbsp; İmza süreci tamamlandığı için evrak kalıcı olarak kilitlendi; içeriği değiştirilemez ve geri alınamaz. Düzeltme gerekiyorsa yeni bir evrak düzenlenmelidir.
                    </div>
                <?php else: ?>
                    <div class="fw-bold">Evrak <?php echo htmlspecialchars($onayTuruMetni, ENT_QUOTES, 'UTF-8'); ?> onayına sunuldu (<?php echo $onaylananSayisi . '/' . count($onayKayitlari); ?> imza tamamlandı).</div>
                    <div class="small">
                        <?php if ($siradakiImzaci): ?>
                            Sırada <strong><?php echo htmlspecialchars((string) $siradakiImzaci->adi_soyadi, ENT_QUOTES, 'UTF-8'); ?></strong> bulunuyor<?php echo $siraBende ? ' — <strong>imza sırası sizde</strong>' : ''; ?>.
                        <?php endif; ?>
                        Süreç tamamlanana kadar evrak içeriği değiştirilemez.
                        <?php if ($geriAlinabilir): ?>
                            Düzeltme gerekiyorsa <strong>İşlemler &rsaquo; Evrakı Üzerime Geri Al</strong> ile taslağa döndürebilirsiniz.
                        <?php else: ?>
                            Düzeltme gerekiyorsa evrakı oluşturan kullanıcı süreci geri alabilir.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($iadeGerekcesi !== ''): ?>
        <div class="alert alert-danger d-flex align-items-start border-0 shadow-sm mb-3">
            <i data-feather="corner-up-left" class="icon-sm me-2 mt-1"></i>
            <div>
                <div class="fw-bold">
                    Evrak imzalanmadan iade edildi<?php echo $iadeEden !== '' ? ' — ' . htmlspecialchars($iadeEden, ENT_QUOTES, 'UTF-8') : ''; ?>
                    <?php if (!empty($record->e_imza_iade_tarihi)): ?>
                        <span class="fw-normal small">(<?php echo htmlspecialchars(date('d.m.Y H:i', strtotime((string) $record->e_imza_iade_tarihi)), ENT_QUOTES, 'UTF-8'); ?>)</span>
                    <?php endif; ?>
                </div>
                <div class="small"><strong>Gerekçe:</strong> <?php echo nl2br(htmlspecialchars($iadeGerekcesi, ENT_QUOTES, 'UTF-8')); ?></div>
                <div class="small text-muted mt-1">Gerekli düzeltmeleri yaptıktan sonra evrakı yeniden onaya sunabilirsiniz.</div>
            </div>
        </div>
    <?php endif; ?>

    <form id="gidenEvrakForm" enctype="multipart/form-data">
        <input type="hidden" name="action" value="evrak-kaydet">
        <input type="hidden" name="id" value="<?php echo htmlspecialchars($encryptedId, ENT_QUOTES, 'UTF-8'); ?>">
        <input type="hidden" name="evrak_tipi" value="giden">
        <input type="hidden" name="yazi_tipi" value="times_new_roman">
        <input type="hidden" name="ek_duzen_json" id="ek_duzen_json" value="[]">
        <input type="hidden" name="silinen_ek_ids_json" id="silinen_ek_ids_json" value="[]">
        <input type="hidden" name="gonderim_kanali" id="gonderim_kanali" value="<?php echo htmlspecialchars($gonderimKanali, ENT_QUOTES, 'UTF-8'); ?>">

        <div class="card border-0 shadow-sm overflow-hidden">
            <div class="card-header bg-white d-flex align-items-center justify-content-between px-4 py-3" style="padding:1rem 1.5rem !important">
                <div><h5 class="mb-1 fw-bold"><?php echo $record ? 'Giden Evrak Düzenle' : 'Giden Evrak Ekle'; ?></h5><div class="text-muted small">Resmî yazı içeriğini ve evrak bilgilerini düzenleyin</div></div>
                <div class="d-flex align-items-center gap-2">
                    <?php if (!$kilitli): ?><button type="button" id="btnEvrakSablonlari" class="btn btn-outline-secondary"><i data-feather="copy" class="icon-xs me-1"></i> Şablonlar</button><?php endif; ?>
                    <button type="button" id="btnIcraUstYaziAc" class="btn btn-outline-success me-2"><i data-feather="file-plus" class="icon-xs me-1"></i> İcra Üst Yazısı</button>
                    <button type="button" id="btnAiTaslakAc" class="btn btn-outline-primary me-2"><i data-feather="zap" class="icon-xs me-1"></i> Yapay Zekâ ile Oluştur</button>
                    <?php if ($solLogoPath): ?><img src="<?php echo htmlspecialchars($solLogoPath, ENT_QUOTES, 'UTF-8'); ?>" alt="Sol logo" onerror="this.remove()" style="max-width:52px;max-height:45px;object-fit:contain" title="Sol Logo"><?php endif; ?>
                    <?php if ($sagLogoPath): ?><img src="<?php echo htmlspecialchars($sagLogoPath, ENT_QUOTES, 'UTF-8'); ?>" alt="Sağ logo" onerror="this.remove()" style="max-width:52px;max-height:45px;object-fit:contain" title="Sağ Logo"><?php endif; ?>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="row g-0">
                    <div class="col-xl-8 border-end">
                        <ul class="nav nav-tabs px-3 pt-3" id="gidenEvrakTabs" role="tablist">
                            <li class="nav-item"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#gidenIlgiTab" type="button"><i data-feather="link" class="icon-xs me-1"></i> İlgi <span class="badge bg-light text-muted border ms-1" id="ilgiSekmeSayisi">0</span></button></li>
                            <li class="nav-item"><button class="nav-link active fw-bold" data-bs-toggle="tab" data-bs-target="#gidenIcerikTab" type="button"><i data-feather="file-text" class="icon-xs me-1"></i> İçerik</button></li>
                            <li class="nav-item"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#gidenEklerTab" type="button"><i data-feather="paperclip" class="icon-xs me-1"></i> Ekler</button></li>
                            <li class="nav-item"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#gidenImzaTab" type="button"><i data-feather="edit-3" class="icon-xs me-1"></i> İmza <span id="imzaSecimSayac" class="badge bg-light text-muted border ms-1">0/3</span></button></li>
                            <li class="nav-item ms-auto"><button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#gidenIliskiliTab" type="button"><i data-feather="users" class="icon-xs me-1"></i> Zimmet</button></li>
                        </ul>
                        <div class="tab-content p-3">
                            <div class="tab-pane fade show active" id="gidenIcerikTab">
                                <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 p-2 bg-light-subtle border rounded-3 gap-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <i data-feather="file-minus" class="icon-sm text-warning"></i>
                                        <div>
                                            <span class="fw-bold text-dark small d-block">Üst Yazı Durumu</span>
                                            <span class="small text-muted" style="font-size:11px">Metin yazmadan sadece eklerle evrak göndermek için aktifleştirin.</span>
                                        </div>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input class="form-check-input" type="checkbox" name="ust_yazi_gerekli_degil" id="ust_yazi_gerekli_degil" value="1" <?php echo !empty($value('ust_yazi_gerekli_degil')) ? 'checked' : ''; ?> <?php echo $kilitli ? 'disabled' : ''; ?>>
                                        <label class="form-check-label fw-bold text-dark small ms-1" for="ust_yazi_gerekli_degil">Üst Yazı Gerekli Değil</label>
                                    </div>
                                </div>
                                <div id="ustYaziMetinBilgisi" class="alert alert-info py-3 px-3 mb-3 small d-none border-0 shadow-sm">
                                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                        <div>
                                            <div class="fw-bold"><i data-feather="info" class="icon-xs me-1"></i> Üst yazı gerekli değil seçeneği aktif.</div>
                                            <div class="text-muted mt-1">Bu evrak resmî yazı gövdesi olmadan doğrudan eklenen belgelerle sevk edilecektir.</div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-primary" id="btnEklereGit">
                                            <i data-feather="paperclip" class="icon-xs me-1"></i> Ekler Sekmesine Git
                                        </button>
                                    </div>
                                </div>
                                <div id="editorContainer">
                                    <textarea id="giden_evrak_icerik" name="aciklama" class="form-control"><?php echo htmlspecialchars((string) $value('aciklama'), ENT_QUOTES, 'UTF-8'); ?></textarea>
                                    <div class="form-text mt-2">Varsayılan Times New Roman 12 puntodur. Summernote içindeki yazı tipi değişiklikleri PDF'e aktarılır.</div>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="gidenIlgiTab">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="small fw-bold text-uppercase text-muted">İlgi Tanımı</span>
                                    <span class="badge bg-light text-muted border" id="ilgiSayisi">0 ilgi</span>
                                </div>
                                <div class="ilgi-ekle-kutu mb-3">
                                    <div class="small text-muted mb-1"><i class="bx bx-search-alt me-1"></i>Gelen evraklardan ara ve seçerek ekle (<?php echo count($gelenEvraklar); ?> evrak)</div>
                                    <?php echo Form::FormSelect2('ilgiGelenEvrakSelect', $ilgiOptions, '', 'Gelen Evrak Seç', 'file-plus', 'key', '', 'form-select ilgi-select2', false, 'width:100%', '', 'ilgiGelenEvrakSelect'); ?>
                                </div>
                                <div id="ilgiBosUyari" class="alert alert-warning small d-none">Henüz ilgi eklenmemiş. Aşağıdan gelen evrak seçebilir veya serbest metin yazabilirsiniz.</div>
                                <div id="ilgiListe" class="ilgi-liste mb-3"></div>
                                <?php echo Form::FormFloatTextarea('ilgiler', $value('ilgiler'), 'İlgi — Her satıra bir kayıt', 'Serbest İlgi Metni (her satıra bir kayıt)', 'link', 'form-control', false, '110px'); ?>
                                <div class="form-text mb-2">Yukarıdaki listeyle eş zamanlıdır; elle de yazabilirsiniz. Satırları sürükleyerek veya okla sıralayabilirsiniz. PDF'de a), b), c) şeklinde sıralanır.</div>
                            </div>
                            <div class="tab-pane fade" id="gidenImzaTab">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="small fw-bold text-uppercase text-muted" style="font-size:0.7rem">İmza Yetkilileri</span>
                                                <span id="imzaVarsayilanDurumRozet" class="badge bg-success-subtle text-success border border-success-subtle rounded-pill d-none" style="font-size:0.68rem">
                                                    <i class="bx bxs-star me-1"></i>Varsayılan
                                                </span>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if (!$kilitli): ?>
                                                    <button type="button" id="btnImzaVarsayilanUygula" class="btn btn-sm btn-light border py-0 px-2 d-none" style="font-size:0.75rem;line-height:1.7" title="Kayıtlı varsayılan imza yetkililerini yükle">
                                                        <i class="bx bx-revision me-1"></i>Varsayılanı Uygula
                                                    </button>
                                                    <button type="button" id="btnImzaVarsayilanKaydet" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size:0.75rem;line-height:1.7" title="Seçili imza yetkililerini yeni giden evraklar için varsayılan olarak kaydet">
                                                        <i class="bx bx-star me-1"></i>Varsayılan Yap
                                                    </button>
                                                    <button type="button" id="btnImzaVarsayilanTemizle" class="btn btn-sm btn-outline-danger py-0 px-2 d-none" style="font-size:0.75rem;line-height:1.7" title="Kayıtlı varsayılan imza tercihini kaldır">
                                                        <i class="bx bx-trash-alt"></i>
                                                    </button>
                                                <?php endif; ?>
                                                <span class="small text-muted" style="font-size:0.7rem"><i class="bx bx-info-circle me-1"></i>En fazla 3 imza</span>
                                            </div>
                                        </div>

                                        <div id="imzaSeciciContainer" class="ilgi-ekle-kutu mb-3">
                                            <div class="small text-muted mb-1"><i class="bx bx-search-alt me-1"></i>İmza yetkilisi seçerek ekle (en fazla 3)</div>
                                            <?php
                                            $imzaOptions = ['' => '+ İmza Yetkilisi Seç ve Ekle...'];
                                            foreach ($signingUsersList as $su) {
                                                $imzaOptions[$su['id']] = $su['name'] . ($su['title'] ? ' — ' . $su['title'] : '');
                                            }
                                            echo Form::FormSelect2('imza_kullanici_ekle_select', $imzaOptions, '', 'İmza Yetkilisi Seç', 'edit-3', 'key', '', 'form-select giden-select2', false, 'width:100%', '', 'imza_kullanici_ekle_select');
                                            ?>
                                        </div>

                                        <!-- İnteraktif İmza Kartları Listesi -->
                                        <div id="imzaSiraListesi" class="d-flex flex-column gap-2"></div>

                                        <!-- Gizli Senkronizasyon Alanları (Form POST & Validation İçin) -->
                                        <select name="imza_kullanici_ids[]" id="imza_kullanici_ids" multiple class="d-none"></select>
                                        <input type="hidden" name="kimin_adina_1" id="kimin_adina_1" value="<?php echo htmlspecialchars($savedKiminAdina[0] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="kimin_adina_2" id="kimin_adina_2" value="<?php echo htmlspecialchars($savedKiminAdina[1] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="kimin_adina_3" id="kimin_adina_3" value="<?php echo htmlspecialchars($savedKiminAdina[2] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                            </div>
                            <div class="tab-pane fade" id="gidenIliskiliTab">
                                <div class="d-grid gap-3" style="max-width:640px">
                                         <input type="hidden" name="ilgili_evrak_id" id="ilgili_evrak_id" value="<?php echo htmlspecialchars((string) $selectedRelated, ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo Form::FormSelect2('personel_id', $personelOptions, $value('personel_id'), 'Zimmetlenen Personel', 'user-check', 'key', '', 'form-select giden-select2'); ?>
                                        <?php echo Form::FormSelect2('ilgili_personel_id', $personelOptions, $value('ilgili_personel_id'), 'İlgili Personel', 'user', 'key', '', 'form-select giden-select2'); ?>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="gidenEklerTab">
                                <div class="border rounded-3 p-3">
                                    <div class="d-flex align-items-center justify-content-between mb-3"><span class="fw-bold">Seç ve Ekle</span><i data-feather="plus" class="icon-sm"></i></div>
                                    <input type="file" id="ek_dosyalari" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.odt,.ods">
                                </div>
                                <div class="d-flex align-items-center justify-content-between mt-3 mb-2">
                                    <span class="small fw-bold text-muted">Eklenen Belgeler:</span>
                                    <span class="small text-muted">Belgeler aşağıdaki sırayla PDF ek listesinde gösterilir.</span>
                                </div>
                                <div id="ekBosUyari" class="alert alert-warning small">Henüz eklenmiş belge bulunmuyor.</div>
                                <div id="ekDosyaListesi" class="border rounded-3 overflow-hidden"></div>
                                <div class="mt-3">
                                    <?php echo Form::FormFloatTextarea('ekler', $value('ekler'), 'Ekler — Her satıra bir kayıt', 'Ek Metni (İsteğe Bağlı)', 'paperclip', 'form-control', false, '90px'); ?>
                                    <div class="form-text">Resmî yazıda Ek alanının görünmesini istiyorsanız doldurunuz; her satır ayrı bir ek olarak yazılır.</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-xl-4 bg-light-subtle">
                        <div class="p-3 d-grid gap-3 giden-meta-panel" style="overflow-y:auto">
                            <?php if ($onayKayitlari !== []): ?>
                                <div>
                                    <div class="small fw-bold text-uppercase text-muted mb-2">E-İmza Durumu</div>
                                    <div id="imzaDurumListesi" class="border rounded-3 overflow-hidden bg-white">
                                        <?php foreach ($onayKayitlari as $onayKaydi): ?>
                                            <?php $buSirada = $siradakiImzaci && (int) $siradakiImzaci->kullanici_id === (int) $onayKaydi['kullanici_id']; ?>
                                            <div class="d-flex align-items-center justify-content-between px-2 py-2 border-bottom <?php echo $buSirada && $kilitli ? 'bg-warning-subtle' : ''; ?>">
                                                <span class="small fw-semibold text-dark">
                                                    <span class="badge bg-light text-muted me-1" style="font-size:9px"><?php echo (int) $onayKaydi['sira']; ?></span>
                                                    <?php echo htmlspecialchars((string) $onayKaydi['adi_soyadi'], ENT_QUOTES, 'UTF-8'); ?>
                                                </span>
                                                <?php if ($onayKaydi['durum'] === 'onaylandi'): ?>
                                                    <span class="badge bg-success-subtle text-success fw-bold" style="font-size:9px" title="<?php echo $onayKaydi['onay_tarihi'] ? htmlspecialchars(date('d.m.Y H:i', strtotime((string) $onayKaydi['onay_tarihi'])), ENT_QUOTES, 'UTF-8') : ''; ?>">İMZALADI</span>
                                                <?php elseif ($buSirada && $kilitli): ?>
                                                    <span class="badge bg-warning text-dark fw-bold" style="font-size:9px">SIRADA</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary-subtle text-secondary fw-bold" style="font-size:9px">BEKLİYOR</span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="form-text mt-1">İmzalar yukarıdaki sırayla atılır; sırası gelmeyen kullanıcı imzalayamaz.</div>
                                </div>
                            <?php endif; ?>
                            
                            <div>
                                <div class="small fw-bold text-uppercase text-muted mb-2">Evrak Bilgileri</div>
                                <div class="d-grid gap-2">
                                    <?php echo Form::FormFloatInput('text', 'tarih', $dateValue, 'Evrak Tarihi', 'Evrak Tarihi', 'calendar', 'form-control flatpickr', true); ?>
                                    <?php echo Form::FormFloatInput('text', 'evrak_no', $defaultEvrakNo, 'Sayı', 'Sayı / Evrak No', 'hash', 'form-control', false, null, 'off', true); ?>
                                    <?php echo Form::FormFloatInput('text', 'konu', $value('konu'), 'Konu', 'Konu', 'type', 'form-control', true); ?>
                                    <?php echo Form::FormFloatInput('text', 'kurum_adi', $value('kurum_adi'), 'Muhatap', 'Muhatap Kurum / Kişi', 'home', 'form-control', true); ?>
                                    <?php
                                    $muhatapTipi = (string) $value('muhatap_tipi', 'kurum') === 'gercek_kisi' ? 'gercek_kisi' : 'kurum';
                                    $muhatapTcDuz = '';
                                    if ($muhatapTipi === 'gercek_kisi' && (string) $value('muhatap_tc') !== '') {
                                        $muhatapTcCozulen = Security::decrypt((string) $value('muhatap_tc'));
                                        $muhatapTcDuz = $muhatapTcCozulen ? (string) $muhatapTcCozulen : '';
                                    }
                                    echo Form::FormSelect2('muhatap_tipi', ['kurum' => 'Kurum / Firma', 'gercek_kisi' => 'Gerçek Kişi (Personel / Şahıs)'], $muhatapTipi, 'Muhatap Türü', 'users', 'key', '', 'form-select giden-select2');
                                    ?>
                                    <div id="gidenGercekKisiPanel" class="border rounded-3 p-2 d-none">
                                        <div class="d-flex align-items-center justify-content-between gap-2">
                                            <div class="small" id="gidenGercekKisiOzet"></div>
                                            <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" id="btnGercekKisiSec"><i class="bx bx-user-plus me-1"></i>Kişi Seç</button>
                                        </div>
                                        <div class="form-text">Gerçek kişi muhatapta T.C. Kimlik No zorunludur.</div>
                                    </div>
                                    <input type="hidden" name="muhatap_tc" id="muhatap_tc" value="<?php echo htmlspecialchars($muhatapTcDuz, ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" name="muhatap_personel_id" id="muhatap_personel_id" value="<?php echo htmlspecialchars((string) $value('muhatap_personel_id'), ENT_QUOTES, 'UTF-8'); ?>">
                                    <input type="hidden" id="muhatap_gorev" value="">
                                    <?php echo Form::FormSelect2('gonderim_turu_secimi', $gonderimTuruOptions, $gonderimKanali, 'Evrak Gönderim Türü', 'send', 'key', '', 'form-select giden-select2'); ?>
                                    <div id="gidenDisGonderimPanel" class="gonderim-dis-panel <?php echo in_array($gonderimKanali, ['posta', 'uyap', 'elden'], true) ? '' : 'd-none'; ?>">
                                        <div id="gidenDisGonderimBilgi" class="small mb-2"></div>
                                        <?php echo Form::FormFloatInput('text', 'gonderim_referans_no', $value('gonderim_referans_no'), 'UYAP evrak no / PTT barkod no', 'Gönderim Referans No (İsteğe Bağlı)', 'hash', 'form-control', false, 120, 'off'); ?>
                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            <button type="button" id="btnDisGonderimCevapYukle" class="btn btn-sm btn-outline-primary"><i class="bx bx-upload me-1"></i>Gönderilen Cevabı Yükle</button>
                                        </div>
                                    </div>
                                    <div id="gidenKepAliciPanel" class="<?php echo $gonderimKanali === 'kep' ? '' : 'd-none'; ?>">
                                        <?php echo Form::FormFloatTextarea('kep_alicilar', $kepAlicilarValue, 'kurum@hs01.kep.tr', 'Alıcı KEP Adresi', 'at-sign', 'form-control font-monospace', false, '74px', 2); ?>
                                        <div class="d-flex align-items-center justify-content-between mt-1 gap-2">
                                            <div id="gidenKepDogrulamaSonuc" class="small text-muted">KEP seçildiğinde alıcı adresi zorunludur.</div>
                                            <button type="button" id="btnGidenKepDogrula" class="btn btn-sm btn-outline-info flex-shrink-0" <?php echo $kilitli ? 'disabled' : ''; ?>><i class="bx bx-search"></i> Doğrula</button>
                                        </div>
                                        <div class="mt-2">
                                            <?php echo Form::FormFloatInput('text', 'kep_ileti_detayi', $value('kep_ileti_detayi'), 'Detsis No', 'İleti Detayı (Detsis No)', 'info', 'form-control', false, 500, 'off'); ?>
                                            <div class="small text-muted mt-1">Tebligatta istenen Detsis numarasını giriniz (örn. 36888054).</div>
                                        </div>
                                    </div>
                                    <?php echo Form::FormFloatInput('text', 'muhatap_alt_birim', $value('muhatap_alt_birim'), 'Muhatap Alt Birimi', 'Alt Birim / Bölüm', 'layers'); ?>
                                    <?php echo Form::FormFloatTextarea('muhatap_adres', $value('muhatap_adres'), 'Muhatap Adresi', 'Muhatap Adresi', 'map-pin', 'form-control', false, '90px'); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="giden-action-bar d-flex align-items-center justify-content-between py-3 px-4 bg-white border-top shadow-lg">
            <div>
                <?php if (!$kilitli): ?>
                    <button type="button" id="btnFormuTemizle" class="btn btn-outline-danger px-3" title="Tüm evrak bilgilerini sıfırla"><i data-feather="trash-2" class="icon-xs me-1"></i> Formu Temizle</button>
                <?php else: ?>
                    <span class="small text-muted d-flex align-items-center"><i data-feather="lock" class="icon-xs me-1"></i> Evrak elektronik imza sürecinde kilitli</span>
                <?php endif; ?>
            </div>
            <div class="d-flex gap-2">
                <a href="index?p=evrak-takip/list" class="btn btn-light px-4"><i class="bx bx-arrow-back me-1"></i>Listeye Dön</a>
                <button type="button" id="btnGidenPdfOnizle" class="btn btn-outline-primary px-4"><i data-feather="eye" class="icon-xs me-1"></i> Önizle</button>
                <?php
                $imzalayabilir = $onayDurumu === 'onay_bekliyor' && $siraBende;
                $islemVar = !$kilitli || $imzalayabilir || ($kilitli && $geriAlinabilir);
                ?>
                <?php if ($islemVar): ?>
                    <div class="dropup">
                        <button type="button" id="btnGidenIslemler" class="btn btn-outline-secondary px-4" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false">
                            <i data-feather="settings" class="icon-xs me-1"></i> İşlemler <i class="bx bx-chevron-up ms-1"></i>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 py-2" style="min-width:265px">
                            <?php if (!$kilitli): ?>
                                <li>
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnEImzaOnayaSun">
                                        <i data-feather="send" class="icon-xs text-primary mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold">E-İmza ile Onaya Sun</span>
                                            <span class="d-block small text-muted">Evrak kaydedilir ve imzacılara gönderilir</span>
                                        </span>
                                    </button>
                                </li>
                                <li id="islakImzaOnayaSunItem" class="<?php echo $gonderimKanali !== 'kep' ? '' : 'd-none'; ?>">
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnIslakImzaOnayaSun">
                                        <i class="bx bx-pen icon-xs text-warning mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold">Islak İmza ile Onaya Sun</span>
                                            <span class="d-block small text-muted">Normal gönderim için fiziksel imza onayı başlatır</span>
                                        </span>
                                    </button>
                                </li>
                                <li id="mobilImzaOnayaSunItem">
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnMobilImzaOnayaSun">
                                        <i class="bx bx-mobile-alt icon-xs text-info mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold">Mobil İmza ile Onaya Sun</span>
                                            <span class="d-block small text-muted">Mobil imza onay sürecini başlatır</span>
                                        </span>
                                    </button>
                                </li>
                            <?php endif; ?>
                            <?php if ($imzalayabilir): ?>
                                <?php
                                $onayButtonId = match ($onayTuru) {
                                    'islak_imza' => 'btnIslakImzaOnayla',
                                    'mobil_imza' => 'btnMobilImzaOnayla',
                                    default => 'btnEImzaOnayla',
                                };
                                $onayButtonMetni = match ($onayTuru) {
                                    'islak_imza' => 'Islak İmza ile Onayla',
                                    'mobil_imza' => 'Mobil İmza ile Onayla',
                                    default => 'E-İmza ile Onayla',
                                };
                                $onayButtonAciklama = match ($onayTuru) {
                                    'islak_imza' => 'Fiziksel imzanızı attığınızı teyit eder',
                                    'mobil_imza' => 'Telefonunuza gelen Turkcell Mobil İmza mesajını onaylarsınız',
                                    default => 'Kendi imzanızı bu evraka ekler',
                                };
                                ?>
                                <li>
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="<?php echo htmlspecialchars($onayButtonId, ENT_QUOTES, 'UTF-8'); ?>" data-id="<?php echo htmlspecialchars($encryptedId, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i data-feather="check-circle" class="icon-xs text-success mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold"><?php echo htmlspecialchars($onayButtonMetni, ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="d-block small text-muted"><?php echo htmlspecialchars($onayButtonAciklama, ENT_QUOTES, 'UTF-8'); ?></span>
                                        </span>
                                    </button>
                                </li>
                                <?php if ($onayTuru === 'eimza' && \App\Service\MobilImzaPadesService::isEnabled((int) ($_SESSION['firma_id'] ?? 0))): ?>
                                <li>
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnMobilImzaIleImzala" data-id="<?php echo htmlspecialchars($encryptedId, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i class="bx bx-mobile-alt icon-xs text-info mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold">Mobil İmza ile İmzala</span>
                                            <span class="d-block small text-muted">Akıllı kart yerine Turkcell Mobil İmza kullanır</span>
                                        </span>
                                    </button>
                                </li>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($imzalayabilir): ?>
                                <li>
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnEImzaIade" data-id="<?php echo htmlspecialchars($encryptedId, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i data-feather="corner-up-left" class="icon-xs text-danger mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold">Düzeltilmek Üzere İade Et</span>
                                            <span class="d-block small text-muted">İmzalamadan gerekçeyle hazırlayana geri gönderir</span>
                                        </span>
                                    </button>
                                </li>
                            <?php endif; ?>
                            <?php if ($kilitli && $geriAlinabilir): ?>
                                <li>
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnEImzaGeriAl" data-id="<?php echo htmlspecialchars($encryptedId, ENT_QUOTES, 'UTF-8'); ?>">
                                        <i data-feather="rotate-ccw" class="icon-xs text-info mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold">Evrakı Üzerime Geri Al</span>
                                            <span class="d-block small text-muted">İmza süreci iptal edilir, evrak taslağa döner</span>
                                        </span>
                                    </button>
                                </li>
                            <?php endif; ?>
                            <?php if ($record && $onayDurumu === 'onaylandi'): ?>
                                <li><hr class="dropdown-divider"></li>
                                <?php if ($canSendKep && empty($record->kep_mesaj_id) && empty($kepMesaj)): ?>
                                    <li>
                                        <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnGidenKepIslemlerGonder">
                                            <i class="bx bx-mail-send font-size-18 text-info mt-1"></i>
                                            <span>
                                                <span class="d-block fw-semibold text-info">KEP İletisi Olarak Gönder</span>
                                                <span class="d-block small text-muted">PTT KEP üzerinden muhatabın KEP adresine iletir</span>
                                            </span>
                                        </button>
                                    </li>
                                <?php endif; ?>
                                <li>
                                    <button type="button" class="dropdown-item d-flex align-items-start gap-2 py-2" id="btnUetsGonderModalAc">
                                        <i data-feather="upload-cloud" class="icon-xs text-primary mt-1"></i>
                                        <span>
                                            <span class="d-block fw-semibold text-primary">UETS ile Gönder</span>
                                            <span class="d-block small text-muted">E-Tebligat olarak alıcının UETS adresine iletir</span>
                                        </span>
                                    </button>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php if ($record && $onayDurumu === 'onaylandi'): ?>
                    <?php if ($canSendKep && empty($record->kep_mesaj_id) && empty($kepMesaj)): ?>
                        <button type="button" id="btnGidenKepHizliGonder" class="btn btn-info text-white px-4 me-2">
                            <i class="bx bx-mail-send font-size-16 align-middle me-1"></i> KEP ile Gönder
                        </button>
                    <?php else: ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 me-2 font-size-12 fw-semibold d-inline-flex align-items-center">
                            <i class="bx bx-check-double font-size-16 me-1"></i> KEP Sevk Edildi
                        </span>
                    <?php endif; ?>
                    <button type="button" id="btnUetsHizliGonder" class="btn btn-success px-4 me-2">
                        <i data-feather="upload-cloud" class="icon-xs me-1"></i> UETS ile Gönder
                    </button>
                <?php endif; ?>
                <?php if (!$kilitli): ?>
                    <button type="submit" id="btnGidenKaydet" class="btn btn-primary px-5"><i data-feather="save" class="icon-xs me-1"></i> Kaydet</button>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<style>
    .ilgi-liste { display: flex; flex-direction: column; gap: 6px; }
    .ilgi-liste:empty { display: none; }
    .ilgi-satir { display: flex; align-items: flex-start; gap: 10px; padding: 8px 10px; border: 1px solid var(--bs-border-color, #e3e6ef); border-radius: 10px; background: var(--bs-body-bg, #fff); }
    .ilgi-harf { flex: 0 0 24px; width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; background: var(--bs-primary-bg-subtle, #e7ebff); color: var(--bs-primary, #556ee6); }
    .ilgi-metin { flex: 1; min-width: 0; font-size: 12.5px; line-height: 1.4; word-break: break-word; }
    #gidenEvrakTabs .nav-link .badge, #gidenEvrakTabs .nav-link.active .badge { background-color: #e2e8f0 !important; color: #334155 !important; }
    #gidenEvrakTabs .nav-link #imzaSecimSayac.bg-primary-subtle { background-color: #dbeafe !important; color: #1d4ed8 !important; }
    #gidenEvrakTabs .nav-link #imzaSecimSayac.bg-success-subtle { background-color: #dcfce7 !important; color: #15803d !important; }
    .imza-bos { text-align: center; padding: 28px 16px; border: 1px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; color: #475569; }
    .imza-bos i { display: block; font-size: 30px; color: #64748b; margin-bottom: 6px; }
    .imza-kart { display: flex; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; overflow: hidden; }
    .imza-kart-sira { flex: 0 0 34px; display: flex; align-items: center; justify-content: center; background: #475569; color: #fff; font-weight: 700; font-size: 14px; }
    .imza-kart-govde { flex: 1; min-width: 0; padding: 12px 14px; display: grid; gap: 10px; }
    .imza-kart-ust { display: flex; align-items: center; gap: 10px; }
    .imza-avatar { flex: 0 0 38px; width: 38px; height: 38px; border-radius: 50%; background: #e2e8f0; color: #334155; font-weight: 700; font-size: 13px; display: inline-flex; align-items: center; justify-content: center; }
    .imza-ad { font-size: 14px; font-weight: 600; color: #0f172a; }
    .imza-unvan { font-size: 12px; color: #64748b; }
    .imza-konum-rozet { flex: 0 0 auto; font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 999px; background: #eef2f7; color: #475569; border: 1px solid #e2e8f0; }
    .imza-islem { flex: 0 0 auto; display: inline-flex; gap: 4px; }
    .imza-islem button { width: 28px; height: 28px; border-radius: 50%; border: 1px solid #e2e8f0; background: #fff; color: #475569; display: inline-flex; align-items: center; justify-content: center; font-size: 16px; padding: 0; }
    .imza-islem button:hover:not(:disabled) { background: #f1f5f9; }
    .imza-islem button:disabled { opacity: .35; cursor: default; }
    .imza-islem .imza-sil { color: #dc2626; border-color: #fecaca; }
    .imza-islem .imza-sil:hover { background: #fee2e2 !important; }
    .imza-vekil-etiket { font-size: 11px; font-weight: 600; color: #64748b; margin-bottom: 4px; display: block; }
    .imza-vekil-satir { display: flex; gap: 6px; align-items: center; }
    .imza-vekil-satir .form-control { height: 34px; font-size: 12.5px; }
    .imza-hizli { flex: 0 0 auto; height: 34px; padding: 0 10px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; color: #475569; font-size: 11.5px; font-weight: 600; white-space: nowrap; }
    .imza-hizli:hover { background: #e2e8f0; }
    .gonderim-dis-panel { border: 1px dashed #cbd5e1; border-radius: 10px; background: #f8fafc; padding: 10px 12px; }
    .ilgi-satir { align-items: center; }
    .ilgi-tut { flex: 0 0 auto; cursor: grab; color: #94a3b8; font-size: 18px; line-height: 1; }
    .ilgi-pdf { flex: 0 0 auto; width: 26px; height: 26px; border-radius: 50%; border: 0; background: #fee2e2; color: #dc2626; display: inline-flex; align-items: center; justify-content: center; font-size: 15px; padding: 0; }
    .ilgi-pdf:hover { background: #dc2626; color: #fff; }
    .ilgi-sira-btn { flex: 0 0 auto; display: inline-flex; flex-direction: column; }
    .ilgi-sira-btn button { border: 0; background: transparent; color: #64748b; padding: 0; line-height: 1; font-size: 16px; }
    .ilgi-sira-btn button:hover:not(:disabled) { color: #0f172a; }
    .ilgi-sira-btn button:disabled { opacity: .3; cursor: default; }
    .ilgi-surukleniyor { opacity: .45; }
    .ilgi-hedef { border-color: #475569 !important; box-shadow: 0 0 0 2px rgba(71,85,105,.25); }
    .ilgi-sil { flex: 0 0 auto; border: 0; background: transparent; color: var(--bs-danger, #f46a6a); padding: 0 2px; line-height: 1; font-size: 18px; }
    .ilgi-ekle-kutu { padding: 10px; border: 1px dashed var(--bs-border-color, #ced4da); border-radius: 10px; background: var(--bs-tertiary-bg, #f8f9fb); }
    .ilgi-opt-baslik { font-weight: 600; font-size: 12.5px; }
    .ilgi-opt-alt { font-size: 11px; opacity: .75; }
</style>
<style>
.giden-action-bar{position:fixed;left:250px;right:0;bottom:0;z-index:1020;margin:0;transition:left .2s ease}
@media(min-width:992px){body[data-sidebar-size="sm"] .giden-action-bar{left:60px}}
#gidenEvrakForm>.card{margin-bottom:0}
#imzaDurumListesi>div:last-child{border-bottom:0!important}
#gidenEvrakForm.evrak-kilitli .note-editable{background:#f8f9fa}
#gidenEvrakForm.evrak-kilitli .select2-container{pointer-events:none;opacity:.85}
#ekDosyaListesi:empty{display:none}.ek-dosya-satiri{background:#fff;border-bottom:1px solid var(--bs-border-color);padding:14px 16px}.ek-dosya-satiri:last-child{border-bottom:0}
#gidenPdfLoader.giden-pdf-hidden,#gidenPdfFrame.giden-pdf-hidden{display:none!important}
#evrakAiContextMenu{position:fixed;z-index:1090;min-width:220px;display:none}
#evrakAiContextMenu .dropdown-item{cursor:pointer;padding:.65rem .9rem}
.ai-secim-onizleme{max-height:130px;overflow:auto;white-space:pre-wrap}
.giden-meta-panel::-webkit-scrollbar,#gidenEklerTab::-webkit-scrollbar,#gidenImzaTab::-webkit-scrollbar,#gidenIliskiliTab::-webkit-scrollbar,#gidenIlgiTab::-webkit-scrollbar,#gidenEvrakForm .note-editable::-webkit-scrollbar{width:6px}
.giden-meta-panel::-webkit-scrollbar-thumb,#gidenEklerTab::-webkit-scrollbar-thumb,#gidenIlgiTab::-webkit-scrollbar-thumb,#gidenEvrakForm .note-editable::-webkit-scrollbar-thumb{background-color:rgba(0,0,0,0.15);border-radius:4px}
.giden-meta-panel::-webkit-scrollbar-thumb:hover,#gidenEklerTab::-webkit-scrollbar-thumb:hover,#gidenIlgiTab::-webkit-scrollbar-thumb:hover,#gidenEvrakForm .note-editable::-webkit-scrollbar-thumb:hover{background-color:rgba(0,0,0,0.3)}
#gidenDigerAlanlarAccordion .accordion-button{background-color:#fff;border-radius:6px;font-family:inherit}
#gidenDigerAlanlarAccordion .accordion-button:not(.collapsed){background-color:#f8f9fa;box-shadow:none}
#gidenDigerAlanlarAccordion .accordion-button:not(.collapsed) .text-muted{color:#556ee6!important}
#gidenDigerAlanlarAccordion .accordion-button::after{display:none!important}
#gidenDigerAlanlarAccordion .accordion-icon{transition:transform .2s ease-in-out}
#gidenDigerAlanlarAccordion .accordion-button:not(.collapsed) .accordion-icon{transform:rotate(45deg)}
@media(min-width:992px){html,body{overflow:hidden!important}.page-content{padding-bottom:70px!important}}
@media(max-width:991.98px){.giden-action-bar{left:0}html,body{overflow:auto!important}}

/* Giden Evrak Koyu Tema Uyumu */
[data-bs-theme="dark"] #gidenEvrakForm .card-header,
html[data-theme-preset="macos-dark"] #gidenEvrakForm .card-header,
body[data-layout-mode="dark"] #gidenEvrakForm .card-header {
    background-color: #1a1c22 !important;
    border-color: rgba(255, 255, 255, 0.08) !important;
}
[data-bs-theme="dark"] .col-xl-4.bg-light-subtle,
html[data-theme-preset="macos-dark"] .col-xl-4.bg-light-subtle,
body[data-layout-mode="dark"] .col-xl-4.bg-light-subtle {
    background-color: #16181d !important;
}
[data-bs-theme="dark"] .ek-dosya-satiri,
html[data-theme-preset="macos-dark"] .ek-dosya-satiri,
body[data-layout-mode="dark"] .ek-dosya-satiri {
    background-color: #1a1c22 !important;
    border-color: rgba(255, 255, 255, 0.08) !important;
}
[data-bs-theme="dark"] #gidenDigerAlanlarAccordion .accordion-button,
html[data-theme-preset="macos-dark"] #gidenDigerAlanlarAccordion .accordion-button,
body[data-layout-mode="dark"] #gidenDigerAlanlarAccordion .accordion-button {
    background-color: #1e2025 !important;
    color: #f1f3f9 !important;
}
[data-bs-theme="dark"] #gidenDigerAlanlarAccordion .accordion-button:not(.collapsed),
html[data-theme-preset="macos-dark"] #gidenDigerAlanlarAccordion .accordion-button:not(.collapsed),
body[data-layout-mode="dark"] #gidenDigerAlanlarAccordion .accordion-button:not(.collapsed) {
    background-color: rgba(59, 130, 246, 0.1) !important;
    color: #60a5fa !important;
}
[data-bs-theme="dark"] #gidenEvrakForm.evrak-kilitli .note-editable,
html[data-theme-preset="macos-dark"] #gidenEvrakForm.evrak-kilitli .note-editable,
body[data-layout-mode="dark"] #gidenEvrakForm.evrak-kilitli .note-editable {
    background-color: #181a1f !important;
    color: #e2e8f0 !important;
}
[data-bs-theme="dark"] .giden-action-bar,
html[data-theme-preset="macos-dark"] .giden-action-bar,
body[data-layout-mode="dark"] .giden-action-bar {
    background-color: #181a1f !important;
    border-top: 1px solid rgba(255, 255, 255, 0.08) !important;
}
[data-bs-theme="dark"] #evrakAiContextMenu,
html[data-theme-preset="macos-dark"] #evrakAiContextMenu,
body[data-layout-mode="dark"] #evrakAiContextMenu {
    background-color: #1e2025 !important;
    border: 1px solid rgba(255, 255, 255, 0.1) !important;
}
[data-bs-theme="dark"] #evrakAiContextMenu .dropdown-item,
html[data-theme-preset="macos-dark"] #evrakAiContextMenu .dropdown-item,
body[data-layout-mode="dark"] #evrakAiContextMenu .dropdown-item {
    color: #f1f3f9 !important;
}
[data-bs-theme="dark"] #evrakAiContextMenu .dropdown-item:hover,
html[data-theme-preset="macos-dark"] #evrakAiContextMenu .dropdown-item:hover,
body[data-layout-mode="dark"] #evrakAiContextMenu .dropdown-item:hover {
    background-color: rgba(255, 255, 255, 0.08) !important;
}
[data-bs-theme="dark"] .modal-content,
html[data-theme-preset="macos-dark"] .modal-content,
body[data-layout-mode="dark"] .modal-content {
    background-color: #1a1c22 !important;
    color: #e2e8f0 !important;
}
</style>

<script>
window.gidenEvrakKilitli = <?php echo $kilitli ? 'true' : 'false'; ?>;
window.gidenIsNewRecord = <?php echo $record ? 'false' : 'true'; ?>;
window.gidenExistingAttachments = <?php echo json_encode($existingAttachments, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.gidenGelenEvraklarMap = <?php echo json_encode($gelenEvrakMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.gidenSigningUsersList = <?php echo json_encode($signingUsersList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.gidenInitialSelectedSigners = <?php echo json_encode($initialSelectedSigners, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.gidenDefaultSigners = <?php echo json_encode($defaultSignersList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
window.gidenKepSettings = <?php echo json_encode($kepSettings ? ['has_settings' => !empty($kepSettings['has_user_credentials']), 'kep_adresi' => $kepSettings['kep_adresi']] : ['has_settings' => false], JSON_UNESCAPED_UNICODE); ?>;
window.gidenKepMesaj = <?php echo json_encode($kepMesaj ? ['kep_id' => $kepMesaj['kep_id'], 'durum' => $kepMesaj['durum']] : null, JSON_UNESCAPED_UNICODE); ?>;
window.gidenKepCanSendApproved = <?php echo $record && $onayDurumu === 'onaylandi' && $canSendKep && empty($kepMesaj) && empty($record->kep_mesaj_id) ? 'true' : 'false'; ?>;
window.gidenKepAutoStart = <?php echo $canSendKep && (string) ($_GET['kep_gonder'] ?? '') === '1' ? 'true' : 'false'; ?>;
</script>

<div class="modal fade" id="evrakSablonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content border-0 shadow">
        <div class="modal-header"><div><h5 class="modal-title"><i data-feather="copy" class="icon-sm text-primary me-1"></i> Giden Evrak Şablonları</h5><div class="small text-muted mt-1">Tam evrak şablonunu yükleyin veya mevcut formu şablon olarak saklayın.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-7"><div id="evrakSablonListesi" class="list-group"><div class="text-center text-muted py-4">Şablonlar yükleniyor...</div></div></div>
                <div class="col-md-5 border-start">
                    <input type="hidden" id="evrakSablonId">
                    <label for="evrakSablonAdi" class="form-label fw-semibold">Şablon adı</label>
                    <input type="text" id="evrakSablonAdi" class="form-control" maxlength="150" placeholder="Örn. Personel görevlendirme yazısı">
                    <div id="evrakSablonKayitModu" class="alert alert-primary py-2 px-3 small mt-2 mb-2">Yeni şablon oluşturulacak.</div>
                    <div class="form-text mb-3">Tarih, evrak no, metin, muhatap, imzacılar ve ek dosyalar birlikte saklanır.</div>
                    <button type="button" id="btnEvrakSablonKaydet" class="btn btn-primary w-100"><i data-feather="save" class="icon-xs me-1"></i> Mevcut Formu Şablon Olarak Kaydet</button>
                    <button type="button" id="btnEvrakSablonYeni" class="btn btn-light w-100 mt-2">Yeni şablon adı gir</button>
                </div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Kapat</button></div>
    </div></div>
</div>

<div id="evrakAiContextMenu" class="dropdown-menu shadow border-0 p-1">
    <button type="button" id="btnAiSecimDuzenleAc" class="dropdown-item rounded"><i class="bx bx-magic-wand text-primary me-2"></i>Yapay Zekâ ile Düzenle</button>
</div>

<div class="modal fade" id="evrakAiSecimModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content border-0 shadow">
        <div class="modal-header"><div><h5 class="modal-title"><i class="bx bx-magic-wand text-primary me-1"></i> Seçili Metni Düzenle</h5><div class="small text-muted mt-1">Yalnızca seçtiğiniz bölüm değiştirilecektir.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <label class="form-label small fw-semibold text-muted">Seçili metin</label>
            <div id="aiSeciliMetinOnizleme" class="ai-secim-onizleme border rounded bg-light p-2 small mb-3"></div>
            <label for="aiSecimTalimat" class="form-label fw-semibold">Nasıl düzenlensin?</label>
            <textarea id="aiSecimTalimat" class="form-control" rows="4" maxlength="2000" placeholder="Örnek: Daha resmî ve hukuki bir dille, anlamı ve rakamları değiştirmeden düzenle."></textarea>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <button type="button" class="btn btn-sm btn-light ai-hizli-talimat" data-talimat="Anlamı ve tüm somut bilgileri koruyarak daha resmî, akademik ve hukuki bir dille düzenle.">Resmîleştir</button>
                <button type="button" class="btn btn-sm btn-light ai-hizli-talimat" data-talimat="Anlamı ve tüm somut bilgileri koruyarak daha kısa ve açık hâle getir.">Kısalt</button>
                <button type="button" class="btn btn-sm btn-light ai-hizli-talimat" data-talimat="Anlamı değiştirmeden anlatım ve dil bilgisi hatalarını düzelt.">Dilbilgisini Düzelt</button>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button><button type="button" id="btnAiSecimUygula" class="btn btn-primary px-4"><i class="bx bx-magic-wand me-1"></i>Düzenle ve Uygula</button></div>
    </div></div>
</div>

<div class="modal fade" id="icraUstYaziModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content border-0 shadow">
        <div class="modal-header"><div><h5 class="modal-title"><i data-feather="file-plus" class="icon-sm text-success me-1"></i> İcra Üst Yazısı Oluştur</h5><div class="small text-muted mt-1">Personelin kayıtlı icra dosyalarından resmî yazı metnini hazırlar.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="alert alert-info small"><strong>Bilgi:</strong> Metin, sistemdeki icra kayıtlarından üretilir. Yeni gelen icra dosyasının önce personel kartına eklenmiş olması gerekir.</div>
            <div class="mb-3">
                <?php echo Form::FormSelect2('icraUstYaziPersonel', $icraPersonelOptions, '', 'Personel', 'user', 'key', '', 'form-select icra-ust-yazi-select2'); ?>
            </div>
            <label class="form-label fw-semibold">Yeni Gelen İcra Dosyası</label>
            <div id="icraUstYaziListe" class="border rounded-3 overflow-hidden">
                <div class="p-3 text-muted small text-center bg-light">Önce personel seçiniz.</div>
            </div>
        </div>
        <div class="modal-footer justify-content-end"><button type="button" class="btn btn-light me-1" data-bs-dismiss="modal">Vazgeç</button><button type="button" id="btnIcraUstYaziOlustur" class="btn btn-success px-4" disabled><i data-feather="file-plus" class="icon-xs me-1"></i> Metni Oluştur</button></div>
    </div></div>
</div>

<div class="modal fade" id="evrakAiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content border-0 shadow">
        <div class="modal-header py-3">
            <div class="d-flex align-items-center gap-3">
                <span class="ai-modal-ikon"><i class="bx bx-bolt-circle"></i></span>
                <div><h5 class="modal-title mb-0">Yapay Zekâ ile Evrak Oluştur</h5><div class="small text-muted">Gelen evrakı inceleyerek resmî cevap taslağı hazırlar.</div></div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
        </div>
        <div class="modal-body p-4">
            <div class="ai-adim">
                <div class="ai-adim-baslik"><span class="ai-adim-no">1</span> Kaynak belge</div>
                <?php if ($cevapAiGelenId !== ''): ?>
                <div class="ai-kaynak-kart" id="aiOtomatikGelen" data-gelen-id="<?= htmlspecialchars($cevapAiGelenId, ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="ai-kaynak-ikon"><i class="bx bx-file"></i></span>
                    <div class="flex-grow-1" style="min-width:0">
                        <div class="fw-semibold text-truncate" title="<?= htmlspecialchars(trim((string) ($cevapGelen->evrak_no ?? '')) . ' — ' . trim((string) ($cevapGelen->konu ?? '')), ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars(trim((string) ($cevapGelen->evrak_no ?? '')) . ' — ' . trim((string) ($cevapGelen->konu ?? '')), ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="small text-muted">Cevaplanan evrak otomatik okunacak, dosya yüklemenize gerek yok.</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none flex-shrink-0" id="btnAiFarkliBelge">Farklı belge seç</button>
                </div>
                <?php endif; ?>
                <div id="aiDosyaAlani" class="<?= $cevapAiGelenId !== '' ? 'd-none mt-2' : ''; ?>">
                    <input type="file" id="aiGelenEvrak" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp">
                    <div class="form-text">PDF, JPG, PNG veya WEBP — en fazla 12 MB</div>
                </div>
            </div>
            <div class="ai-adim">
                <div class="ai-adim-baslik"><span class="ai-adim-no">2</span> Cevabın yönü <span class="text-muted fw-normal">(isteğe bağlı)</span></div>
                <div class="mb-2 d-flex flex-wrap gap-2" id="aiHizliSenaryolar">
                    <button type="button" class="ai-chip" data-ai-senaryo="Personel şirketimizde halen çalışmaktadır. Haciz müzekkeresi işleme alınmış olup kesintiler yasal sınırlar içinde yapılarak icra dairesi hesabına yatırılacaktır."><i class="bx bx-user-check"></i> Çalışıyor — kesinti yapılacak</button>
                    <button type="button" class="ai-chip" data-ai-senaryo="Personel şirketimizden ayrılmıştır. Ayrılış tarihini ve varsa ayrılışta yapılacak ödemeler üzerindeki haczi belirt."><i class="bx bx-log-out"></i> Personel ayrıldı</button>
                    <button type="button" class="ai-chip" data-ai-senaryo="Personel kayıtlarımızda bulunmamaktadır, bu nedenle haciz uygulanamamıştır. Kişi şirketimiz personeli değildir."><i class="bx bx-user-x"></i> Personelimiz değil</button>
                    <button type="button" class="ai-chip" data-ai-senaryo="Personelin sırada bekleyen başka icra dosyaları bulunduğundan bu dosyadaki kesintiye sıra geldiğinde başlanacaktır."><i class="bx bx-time-five"></i> Sırada bekliyor</button>
                </div>
                <textarea id="aiTalimat" class="form-control" rows="4" maxlength="4000" placeholder="Boş bırakırsanız belgenin talebine ve personel kayıtlarına göre cevap hazırlanır. Örnek: Kesintiye bu ay başlanacağını belirt."></textarea>
                <div class="d-flex justify-content-between small text-muted mt-1"><span>Hazır seçeneklere tıklayınca metin eklenir; düzenleyebilirsiniz.</span><span id="aiTalimatSayac">0 / 4000</span></div>
            </div>
            <div class="ai-not"><i class="bx bx-info-circle"></i><span>Belge okunarak tür, dosya numarası ve borçlu/ilgili kişi tespit edilir; kişi T.C. kimlik no ile personel kayıtlarıyla eşleştirilir. Kayıtlarda olmayan bilgiler uydurulmaz, köşeli parantezle işaretlenir. Taslak doğrudan kaydedilmez; alanlara aktarıldıktan sonra kontrol edip düzenleyebilirsiniz.</span></div>
        </div>
        <div class="modal-footer justify-content-between"><button type="button" id="btnAiTemizle" class="btn btn-link text-muted text-decoration-none"><i class="bx bx-refresh me-1"></i> Temizle</button><div><button type="button" class="btn btn-light me-1" data-bs-dismiss="modal">Vazgeç</button><button type="button" id="btnAiTaslakOlustur" class="btn btn-primary px-4"><i data-feather="zap" class="icon-xs me-1"></i> Taslağı Oluştur</button></div></div>
    </div></div>
</div>
<style>
    #evrakAiModal .ai-modal-ikon { width: 44px; height: 44px; border-radius: 12px; background: #eef2f6; color: #475569; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; flex-shrink: 0; }
    #evrakAiModal .ai-adim { margin-bottom: 1.25rem; }
    #evrakAiModal .ai-adim-baslik { font-weight: 700; font-size: 13px; margin-bottom: .6rem; display: flex; align-items: center; gap: 8px; }
    #evrakAiModal .ai-adim-no { width: 22px; height: 22px; border-radius: 50%; background: #475569; color: #fff; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; }
    #evrakAiModal .ai-kaynak-kart { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid #bbf7d0; background: #f0fdf4; border-radius: 12px; }
    #evrakAiModal .ai-kaynak-ikon { width: 36px; height: 36px; border-radius: 10px; background: #dcfce7; color: #15803d; display: inline-flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
    #evrakAiModal .ai-chip { border: 1px solid #e2e8f0; background: #fff; color: #334155; border-radius: 999px; padding: 6px 12px; font-size: 12.5px; display: inline-flex; align-items: center; gap: 6px; transition: background .15s, border-color .15s; }
    #evrakAiModal .ai-chip:hover { background: #f1f5f9; border-color: #cbd5e1; }
    #evrakAiModal .ai-chip.aktif { background: #475569; border-color: #475569; color: #fff; }
    #evrakAiModal .ai-not { display: flex; gap: 8px; padding: 10px 12px; border-radius: 10px; background: #f8fafc; border: 1px solid #eef2f6; font-size: 12px; color: #64748b; }
    #evrakAiModal .ai-not i { font-size: 16px; margin-top: 1px; }
    html[data-theme-preset="macos-dark"] #evrakAiModal .ai-chip, body[data-layout-mode="dark"] #evrakAiModal .ai-chip { background: rgba(255,255,255,.04); border-color: rgba(255,255,255,.12); color: #e2e8f0; }
    html[data-theme-preset="macos-dark"] #evrakAiModal .ai-not, body[data-layout-mode="dark"] #evrakAiModal .ai-not { background: rgba(255,255,255,.04); border-color: rgba(255,255,255,.08); }
    html[data-theme-preset="macos-dark"] #evrakAiModal .ai-kaynak-kart, body[data-layout-mode="dark"] #evrakAiModal .ai-kaynak-kart { background: rgba(34,197,94,.08); border-color: rgba(34,197,94,.25); }
</style>

<div class="modal fade no-upgrade" id="gidenPdfModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content border-0 shadow">
        <div class="modal-header bg-dark text-white py-2.5 px-3">
            <h5 class="modal-title text-white fs-6 mb-0 d-flex align-items-center"><i class="bx bx-file-find me-2 text-warning fs-5"></i> Resmî Yazı Önizleme</h5>
            <div class="ms-auto d-flex align-items-center gap-2">
                <button type="button" id="btnGidenPdfTamEkran" class="btn btn-sm btn-outline-light"><i class="bx bx-fullscreen me-1"></i>Tam Ekran</button>
                <a id="gidenPdfYeniSekme" href="#" target="_blank" class="btn btn-sm btn-outline-light d-none"><i class="bx bx-open-external me-1"></i>Yeni Sekmede Aç</a>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
        </div>
        <div class="modal-body p-0 position-relative" style="min-height:75vh">
            <div id="gidenPdfLoader" class="position-absolute w-100 h-100 bg-white d-flex align-items-center justify-content-center" style="z-index:10"><div class="spinner-border text-primary"></div></div>
            <iframe id="gidenPdfFrame" class="w-100 border-0 giden-pdf-hidden" style="height:75vh" title="Resmi yazı PDF önizlemesi"></iframe>
        </div>
        <div class="modal-footer bg-light py-2 px-3 justify-content-between">
            <span class="small text-muted" id="gidenPdfFooterInfo">Resmî Yazı Önizleme</span>
            <button type="button" class="btn btn-secondary px-4 d-flex align-items-center" data-bs-dismiss="modal"><i class="bx bx-x me-1 fs-5"></i> Kapat</button>
        </div>
    </div></div>
</div>

<div class="modal fade" id="gercekKisiModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content border-0 shadow">
        <div class="modal-header"><div><h5 class="modal-title">Gerçek Kişi Muhatap</h5><div class="small text-muted mt-1">Personel seçin veya kişiyi elle girin. T.C. Kimlik No zorunludur.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <ul class="nav nav-pills nav-justified mb-3" role="tablist">
                <li class="nav-item"><button type="button" class="nav-link active" data-bs-toggle="pill" data-bs-target="#gkPersonelTab"><i class="bx bx-id-card me-1"></i>Personel</button></li>
                <li class="nav-item"><button type="button" class="nav-link" data-bs-toggle="pill" data-bs-target="#gkSahisTab"><i class="bx bx-user me-1"></i>Diğer Kişi</button></li>
            </ul>
            <div class="tab-content">
                <div class="tab-pane fade show active" id="gkPersonelTab">
                    <?php echo Form::FormSelect2('gk_personel', $personelOptions, '', 'Personel', 'user', 'key', '', 'form-select gk-select2', false, 'width:100%', '', 'gk_personel'); ?>
                    <div class="form-text">T.C. Kimlik No personel kaydından alınır.</div>
                </div>
                <div class="tab-pane fade" id="gkSahisTab">
                    <div class="d-grid gap-2">
                        <?php echo Form::FormFloatInput('text', 'gk_ad', '', 'Adı Soyadı', 'Adı Soyadı', 'user', 'form-control', false, 150, 'off'); ?>
                        <?php echo Form::FormFloatInput('text', 'gk_tc', '', 'T.C. Kimlik No', 'T.C. Kimlik No', 'credit-card', 'form-control', false, 11, 'off', false, 'inputmode="numeric"'); ?>
                        <?php echo Form::FormFloatTextarea('gk_adres', '', 'Adres', 'Adres', 'map-pin', 'form-control', false, '80px', 3); ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button><button type="button" class="btn btn-primary" id="btnGercekKisiUygula">Uygula</button></div>
    </div></div>
</div>

<div class="modal fade" id="icerikSablonModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content border-0 shadow">
        <div class="modal-header"><div><h5 class="modal-title"><i data-feather="file-text" class="icon-sm text-primary me-1"></i> İçerik Şablonları</h5><div class="small text-muted mt-1">Yalnızca yazı metnini yükler; konu, muhatap, imzacı ve ekler değişmez.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-md-7"><div id="icerikSablonListesi" class="list-group"><div class="text-center text-muted py-4">Şablonlar yükleniyor...</div></div></div>
                <div class="col-md-5 border-start">
                    <label for="icerikSablonAdi" class="form-label fw-semibold">Şablon adı</label>
                    <input type="text" id="icerikSablonAdi" class="form-control" maxlength="150" placeholder="Örn. Maaş haczi cevabı — çalışıyor">
                    <div class="form-text mb-2">Editördeki mevcut metin bu adla saklanır. Aynı ad varsa güncellenir.</div>
                    <button type="button" id="btnIcerikSablonKaydet" class="btn btn-primary w-100"><i data-feather="save" class="icon-xs me-1"></i> Mevcut İçeriği Şablon Olarak Kaydet</button>
                    <hr>
                    <div class="fw-semibold small mb-1">Değişkenler</div>
                    <div class="form-text mb-2">Şablon metnine yazılır; uygularken formdan doldurulur, bulunamayan <b>[ETİKET]</b> olarak kalır. Tıklayınca imlece eklenir.</div>
                    <div id="icerikDegiskenListesi" class="d-flex flex-wrap gap-1"></div>
                </div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Kapat</button></div>
    </div></div>
</div>

<div class="modal fade" id="modalUetsGonder" tabindex="-1" aria-labelledby="modalUetsGonderTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title font-size-15 fw-bold" id="modalUetsGonderTitle">
                    <i class="bx bx-send me-1"></i> UETS / KEP E-Tebligat Gönder
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <form id="formUetsGonder">
                    <input type="hidden" name="evrak_id" value="<?php echo htmlspecialchars($encryptedId, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="mb-3 position-relative">
                        <?php echo Form::FormFloatInput(
                            'text',
                            'recipient_uets',
                            '',
                            'Örn: 25059-56257-37271',
                            'Alıcı UETS Adresi *',
                            'bx bx-id-card',
                            'form-control font-monospace pe-5',
                            true,
                            null,
                            'off',
                            false,
                            '',
                            false,
                            null
                        ); ?>
                        <button class="btn btn-sm btn-link text-primary position-absolute end-0 top-50 translate-middle-y me-2" type="button" id="btnUetsGonderDogrula" title="Rehberde Doğrula" style="z-index: 5;">
                            <i class="bx bx-search fs-5"></i>
                        </button>
                        <div id="uetsAliciDogrulamaSonuc" class="font-size-12 mt-1"></div>
                    </div>

                    <div class="mb-3">
                        <?php echo Form::FormFloatInput(
                            'text',
                            'barcode',
                            '',
                            'Otomatik üretilir veya giriniz',
                            'Barkod Numarası',
                            'bx bx-barcode',
                            'form-control font-monospace'
                        ); ?>
                    </div>

                    <div class="mb-3">
                        <?php echo Form::FormFloatInput(
                            'text',
                            'recipient_ref',
                            '',
                            'Varsa kurum dosya / esas no',
                            'Alıcı Referans Kodu',
                            'bx bx-file',
                            'form-control'
                        ); ?>
                    </div>

                    <div class="alert alert-warning py-2 font-size-12 mb-0">
                        <i class="bx bx-info-circle me-1"></i> Gönderim yapıldığında evrak standart <strong>EYP (E-Yazışma Paketi)</strong> haline getirilerek UETS kuyruğuna alınır ve 1 tebligat kredisi düşülür.
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="btn btn-secondary px-3" data-bs-dismiss="modal">Vazgeç</button>
                        <button type="submit" class="btn btn-primary px-4" id="btnUetsGonderSubmit">
                            <i class="bx bx-paper-plane me-1"></i> Tebligatı Gönder
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include_once "modal/kep-settings-modal.php"; ?>

<script src="<?php echo \App\Helper\Helper::assetVersion('views/evrak-takip/js/mobil-imza.js'); ?>"></script>
<script>window.gidenCevapBaglam = <?= json_encode($cevapBaglam, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
<script src="<?php echo \App\Helper\Helper::assetVersion('views/evrak-takip/js/giden-evrak.js'); ?>"></script>
<script src="<?php echo \App\Helper\Helper::assetVersion('views/evrak-takip/js/giden-muhatap.js'); ?>"></script>
