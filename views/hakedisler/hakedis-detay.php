<?php
use App\Helper\Form;
use App\Model\HakedisOtomatikMiktarModel;
use App\Model\HakedisDonemModel;
use App\Model\HakedisKalemModel;
use App\Model\HakedisMiktarModel;
use App\Model\HakedisSozlesmeModel;

$hakedisId = $_GET['id'] ?? 0;
if (!$hakedisId) {
    echo "<div class='alert alert-danger'>Hakediş ID bulunamadı.</div>";
    return;
}

$donemModel = new HakedisDonemModel();
$db = $donemModel->getDb();

// Hakediş ve Sözleşme bilgisini alalım
$sql = "SELECT d.*, s.idare_adi, s.isin_adi, s.sozlesme_bedeli, s.isin_yuklenicisi,
               s.isin_bitecegi_tarih as s_bitis_tarihi,
               s.a1_katsayisi as s_a1, s.b1_katsayisi as s_b1, s.b2_katsayisi as s_b2, s.c_katsayisi as s_c,
               s.asgari_ucret_temel as s_asgari, s.motorin_temel as s_motorin, s.ufe_genel_temel as s_ufe, s.makine_ekipman_temel as s_makine,
               s.kdv_orani as s_kdv, s.tevkifat_orani as s_tevkifat,
               s.temel_endeks_ay as s_temel_endeks_ay, s.temel_endeks_yil as s_temel_endeks_yil
        FROM hakedis_donemleri d
        JOIN hakedis_sozlesmeler s ON d.sozlesme_id = s.id
        WHERE d.id = ? AND s.firma_id = ? AND d.silinme_tarihi IS NULL";
$stmt = $db->prepare($sql);
$stmt->execute([$hakedisId, $_SESSION['firma_id']]);
$hakedis = $stmt->fetch(PDO::FETCH_OBJ);

$toplamIsArtisTutari = 0;
if ($hakedis) {
    try {
        $artisStmt = $db->prepare("
            SELECT COALESCE(SUM(d.degisim_miktari * d.birim_fiyat), 0)
            FROM hakedis_is_revizyon_kalemleri d
            INNER JOIN hakedis_is_revizyonlari r ON r.id = d.revizyon_id
            WHERE r.sozlesme_id = ?
        ");
        $artisStmt->execute([$hakedis->sozlesme_id]);
        $toplamIsArtisTutari = floatval($artisStmt->fetchColumn());
    } catch (Throwable $e) {
        $toplamIsArtisTutari = 0;
    }
}
$yeniSozlesmeBedeli = $hakedis ? (floatval($hakedis->sozlesme_bedeli) + $toplamIsArtisTutari) : 0;

if ($hakedis) {
    // Sözleşme bazlı varsayılan değerleri bas (Eğer hakedişte henüz girilmemişse)
    $hakedis->a1_katsayisi = $hakedis->a1_katsayisi ?: $hakedis->s_a1;
    $hakedis->b1_katsayisi = $hakedis->b1_katsayisi ?: $hakedis->s_b1;
    $hakedis->b2_katsayisi = $hakedis->b2_katsayisi ?: $hakedis->s_b2;
    $hakedis->c_katsayisi = $hakedis->c_katsayisi ?: $hakedis->s_c;

    $hakedis->asgari_ucret_temel = $hakedis->asgari_ucret_temel ?: $hakedis->s_asgari;
    $hakedis->motorin_temel = $hakedis->motorin_temel ?: $hakedis->s_motorin;
    $hakedis->ufe_genel_temel = $hakedis->ufe_genel_temel ?: $hakedis->s_ufe;
    $hakedis->makine_ekipman_temel = $hakedis->makine_ekipman_temel ?: $hakedis->s_makine;

    $hakedis->kdv_orani = $hakedis->kdv_orani ?: $hakedis->s_kdv;
    $hakedis->tevkifat_orani = $hakedis->tevkifat_orani ?: $hakedis->s_tevkifat;
}

if (!$hakedis) {
    echo "<div class='alert alert-danger'>Geçerli bir hakediş bulunamadı veya yetkiniz yok.</div>";
    return;
}

$aylar = [
    1 => 'Ocak',
    2 => 'Şubat',
    3 => 'Mart',
    4 => 'Nisan',
    5 => 'Mayıs',
    6 => 'Haziran',
    7 => 'Temmuz',
    8 => 'Ağustos',
    9 => 'Eylül',
    10 => 'Ekim',
    11 => 'Kasım',
    12 => 'Aralık'
];
$donemBaslik = $aylar[$hakedis->hakedis_tarihi_ay] . " " . $hakedis->hakedis_tarihi_yil;
[$sayimBaslangic, $sayimBitis] = (new HakedisOtomatikMiktarModel())->donemAraligi((array) $hakedis);
$sayimAraligi = date('d.m.Y', strtotime($sayimBaslangic)) . ' – ' . date('d.m.Y', strtotime($sayimBitis));
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-12">
            <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                <h4 class="mb-sm-0 font-size-18">Hakediş #
                    <?= $hakedis->hakedis_no ?> -
                    <?= $donemBaslik ?>
                </h4>
                <div class="page-title-right">
                    <ol class="breadcrumb m-0">
                        <li class="breadcrumb-item"><a href="?p=hakedisler/index">Sözleşmeler</a></li>
                        <li class="breadcrumb-item"><a
                                href="?p=hakedisler/sozlesme-detay&id=<?= $hakedis->sozlesme_id ?>">Hakedişler</a></li>
                        <li class="breadcrumb-item active">Detay ve Miktarlar</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>

<div class="row">
    <div class="col-xl-3 col-xxl-2">
        <div class="card overflow-hidden">
            <div class="bg-primary">
                <div class="row">
                    <div class="col-12">
                        <div class="text-white p-3">
                            <h5 class="text-white">Sözleşme Bilgisi</h5>
                            <p class="mb-1"><strong>İdare:</strong>
                                <?= htmlspecialchars($hakedis->idare_adi) ?>
                            </p>
                            <p class="mb-1"><strong>İş Adı:</strong>
                                <?= htmlspecialchars(mb_substr($hakedis->isin_adi, 0, 50)) ?>...
                            </p>
                            <p class="mb-1"><strong>Bedel:</strong>
                                <?= number_format($yeniSozlesmeBedeli, 2, ',', '.') ?> ₺
                                <?php if ($toplamIsArtisTutari != 0): ?>
                                    <span class="d-block text-white-50" style="font-size: 11px;">
                                        (<?= number_format($hakedis->sozlesme_bedeli, 2, ',', '.') ?> ₺
                                        <?= $toplamIsArtisTutari > 0 ? '+' : '-' ?>
                                        <?= number_format(abs($toplamIsArtisTutari), 2, ',', '.') ?> ₺ iş artışı)
                                    </span>
                                <?php endif; ?>
                            </p>
                            <p class="mb-1"><strong>Bitiş Tarihi:</strong>
                                <?= $hakedis->s_bitis_tarihi ? date('d.m.Y', strtotime($hakedis->s_bitis_tarihi)) : '-' ?>
                            </p>
                            <p class="mb-1"><strong>Gerçekleşme Oranı:</strong>
                                <span class="badge bg-soft-success text-success fw-bold p-1 px-2" id="toplamGerceklesmeYuzdesi" style="font-size: 11px;">%0,00</span>
                            </p>
                            <?php if ($hakedis->s_temel_endeks_ay && $hakedis->s_temel_endeks_yil): ?>
                                <p class="mb-1"><strong>Temel Endeks Ayı:</strong>
                                    <span class="badge bg-light text-dark">
                                        <?= $aylar[$hakedis->s_temel_endeks_ay] . ' ' . $hakedis->s_temel_endeks_yil ?>
                                    </span>
                                </p>
                            <?php endif; ?>
                            <?php if ($hakedis->guncel_endeks_ayi): ?>
                                <p class="mb-1"><strong>Güncel Endeks Ayı:</strong>
                                    <span class="badge bg-warning text-dark">
                                        <?= htmlspecialchars($hakedis->guncel_endeks_ayi) ?>
                                    </span>
                                </p>
                            <?php endif; ?>
                            <?php
                            $durumLabels = [
                                'taslak' => ['Taslak', 'bg-secondary'],
                                'hazirlandi' => ['Hazırlandı', 'bg-info'],
                                'tamamlandi' => ['Tamamlandı', 'bg-success'],
                                'onaylandi' => ['Onaylandı', 'bg-primary']
                            ];
                            $dLabel = $durumLabels[$hakedis->durum] ?? ['Taslak', 'bg-secondary'];
                            ?>
                            <p class="mb-0"><strong>Durum:</strong>
                                <span class="badge <?= $dLabel[1] ?>"><?= $dLabel[0] ?></span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header bg-transparent border-bottom">
                <div class="d-flex flex-wrap align-items-center">
                    <h5 class="card-title mt-2 mb-0">Hakediş Özeti</h5>
                </div>
            </div>
            <div class="card-body">
                <form id="hakedisParametreForm">
                    <input type="hidden" name="hakedis_id" value="<?= $hakedis->id ?>">

                    <h6 class="text-primary"><i class="bx bx-cog me-1"></i> Fiyat Farkı Çarpanları</h6>
                    <!-- Burada excel formatındaki Pn, Asgari ücret, vb girişleri dinamik alacağız -->
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label" title="İşçilik Katsayısı (a1)">a1 Katsayısı</label>
                            <input type="number" step="0.000001" class="form-control form-control-sm" name="a1_katsayisi"
                                value="<?= $hakedis->a1_katsayisi ?>">
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label" title="Motorin Katsayısı (b1)">b1 Katsayısı</label>
                            <input type="number" step="0.000001" class="form-control form-control-sm" name="b1_katsayisi"
                                value="<?= $hakedis->b1_katsayisi ?>">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label" title="Yİ-ÜFE Katsayısı (b2)">b2 Katsayısı</label>
                            <input type="number" step="0.000001" class="form-control form-control-sm" name="b2_katsayisi"
                                value="<?= $hakedis->b2_katsayisi ?>">
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label" title="Makine-Ekipman Katsayısı (c)">c Katsayısı</label>
                            <input type="number" step="0.000001" class="form-control form-control-sm" name="c_katsayisi"
                                value="<?= $hakedis->c_katsayisi ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-12 mb-3">
                            <div class="form-check form-switch form-switch-lg text-primary" dir="ltr">
                                <input type="checkbox" class="form-check-input" id="asgari_farki_dahil" name="asgari_farki_dahil_edilsin" value="1" <?= (isset($hakedis->asgari_farki_dahil_edilsin) && $hakedis->asgari_farki_dahil_edilsin == 1) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-bold mt-1" for="asgari_farki_dahil">İşçilik Endeks Farkını Hesaba (Pn) Dahil Et</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" title="Temel Sözleşme Ayı">Temel (Sözleşme Ayı) Endeksi</label>
                        <div id="temelEndeksAlanda">
                            <div class="input-group">
                                <span class="input-group-text bg-light text-muted" style="width: 80px;">A.Ücret</span>
                                <input type="number" step="0.000001" class="form-control" name="asgari_ucret_temel"
                                    value="<?= $hakedis->asgari_ucret_temel ?>" placeholder="Io">
                            </div>
                            <div class="input-group mt-1">
                                <span class="input-group-text bg-light text-muted" style="width: 80px;">Motorin</span>
                                <input type="number" step="0.000001" class="form-control" name="motorin_temel"
                                    value="<?= $hakedis->motorin_temel ?>" placeholder="Mo">
                            </div>
                            <div class="input-group mt-1">
                                <span class="input-group-text bg-light text-muted" style="width: 80px;">TÜFE</span>
                                <input type="number" step="0.000001" class="form-control" name="ufe_genel_temel"
                                    value="<?= $hakedis->ufe_genel_temel ?>" placeholder="ÜFEo">
                            </div>
                            <div class="input-group mt-1">
                                <span class="input-group-text bg-light text-muted" style="width: 80px;">Makine</span>
                                <input type="number" step="0.000001" class="form-control" name="makine_ekipman_temel"
                                    value="<?= $hakedis->makine_ekipman_temel ?>" placeholder="Eo">
                            </div>
                            <!-- Ekstra parametreler yüklendiğinde buraya gelir -->
                            <?php
                            $ekstraParamlar = json_decode($hakedis->ekstra_parametreler ?? '{}', true);
                            if (isset($ekstraParamlar['temel']) && is_array($ekstraParamlar['temel'])):
                                foreach ($ekstraParamlar['temel'] as $key => $val):
                                    ?>
                                    <div class="input-group mt-1 ek-param-row">
                                        <span class="input-group-text bg-light text-muted" style="width: 80px;"
                                            title="<?= htmlspecialchars($key) ?>">
                                            <?= htmlspecialchars(mb_substr($key, 0, 8)) ?>
                                        </span>
                                        <input type="number" step="any" class="form-control"
                                            name="ekstra_temel[<?= htmlspecialchars($key) ?>]"
                                            value="<?= htmlspecialchars($val) ?>">
                                        <button type="button" class="btn btn-outline-danger btn-sm"
                                            onclick="$(this).closest('.input-group').remove()"><i
                                                class="bx bx-trash"></i></button>
                                    </div>
                                <?php endforeach; endif; ?>
                        </div>
                        <div class="mt-2 text-end">
                            <button type="button" class="btn btn-sm btn-soft-secondary"
                                onclick="addEndeksRow('temelEndeksAlanda', 'temel')"><i class="bx bx-plus"></i> Ek Alan
                                Ekle</button>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label text-warning mb-0" title="Uygulama Ayı">Güncel (Hakediş Ayı) Endeksi</label>
                            <button type="button" class="btn btn-sm btn-outline-warning" onclick="fetchGuncelEndeksler()" title="TÜİK ve EPDK verilerini web'den çeker">
                                <i class="bx bx-refresh"></i> Web'den Çek
                            </button>
                        </div>
                        <div id="guncelEndeksAlanda">
                            <div class="input-group border border-warning rounded-2 overflow-hidden">
                                <span class="input-group-text bg-soft-warning text-warning border-warning"
                                    style="width: 80px;">A.Ücret</span>
                                <input type="number" step="0.000001" class="form-control border-warning"
                                    name="asgari_ucret_guncel" value="<?= $hakedis->asgari_ucret_guncel ?>"
                                    placeholder="In">
                            </div>
                            <div class="input-group mt-1 border border-warning rounded-2 overflow-hidden">
                                <span class="input-group-text bg-soft-warning text-warning border-warning"
                                    style="width: 80px;">Motorin</span>
                                <input type="number" step="0.000001" class="form-control border-warning"
                                    name="motorin_guncel" value="<?= $hakedis->motorin_guncel ?>" placeholder="Mn">
                            </div>
                            <div class="input-group mt-1 border border-warning rounded-2 overflow-hidden">
                                <span class="input-group-text bg-soft-warning text-warning border-warning"
                                    style="width: 80px;">TÜFE</span>
                                <input type="number" step="0.000001" class="form-control border-warning"
                                    name="ufe_genel_guncel" value="<?= $hakedis->ufe_genel_guncel ?>"
                                    placeholder="ÜFEn">
                            </div>
                            <div class="input-group mt-1 border border-warning rounded-2 overflow-hidden">
                                <span class="input-group-text bg-soft-warning text-warning border-warning"
                                    style="width: 80px;">Makine</span>
                                <input type="number" step="0.000001" class="form-control border-warning"
                                    name="makine_ekipman_guncel" value="<?= $hakedis->makine_ekipman_guncel ?>"
                                    placeholder="En">
                            </div>
                            <!-- Ekstra parametreler yüklendiğinde buraya gelir -->
                            <?php
                            if (isset($ekstraParamlar['guncel']) && is_array($ekstraParamlar['guncel'])):
                                foreach ($ekstraParamlar['guncel'] as $key => $val):
                                    ?>
                                    <div class="input-group mt-1 border-warning ek-param-row">
                                        <span class="input-group-text bg-soft-warning text-warning border-warning"
                                            style="width: 80px;" title="<?= htmlspecialchars($key) ?>">
                                            <?= htmlspecialchars(mb_substr($key, 0, 8)) ?>
                                        </span>
                                        <input type="number" step="any" class="form-control border-warning"
                                            name="ekstra_guncel[<?= htmlspecialchars($key) ?>]"
                                            value="<?= htmlspecialchars($val) ?>">
                                        <button type="button" class="btn btn-outline-danger btn-sm border-warning"
                                            onclick="$(this).closest('.input-group').remove()"><i
                                                class="bx bx-trash"></i></button>
                                    </div>
                                <?php endforeach; endif; ?>
                        </div>
                        <div class="mt-2 text-end">
                            <button type="button" class="btn btn-sm btn-soft-warning"
                                onclick="addEndeksRow('guncelEndeksAlanda', 'guncel')"><i class="bx bx-plus"></i> Ek
                                Alan Ekle</button>
                        </div>
                    </div>

                    <h6 class="text-primary mt-4"><i class="bx bx-calculator me-1"></i> Kesinti Oranları</h6>
                    <div class="row">
                        <div class="col-6 mb-2">
                            <label class="form-label">KDV (%)</label>
                            <input type="number" step="0.01" class="form-control" name="kdv_orani"
                                value="<?= $hakedis->kdv_orani ?>">
                        </div>
                        <div class="col-6 mb-2">
                            <label class="form-label">Tevkifat</label>
                            <input type="text" class="form-control" name="tevkifat_orani"
                                value="<?= $hakedis->tevkifat_orani ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 mt-2"><i class="bx bx-save me-1"></i>
                        Parametreleri Kaydet</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-xl-9 col-xxl-10">

        <!-- Kalemler ve Miktarlar Ekleme Alanı -->
        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center mb-4">
                    <h5 class="card-title me-2">Hakediş Kalem ve İmalat Girişleri</h5>
                    <div class="ms-auto mt-2 mt-md-0 d-flex align-items-center gap-2">
                        <!-- Navigasyon Butonları (Bordro stilinde) -->
                        <div class="d-flex align-items-center bg-white border rounded shadow-sm p-1 gap-1 me-2">
                            <a href="?p=hakedisler/index"
                                class="btn btn-link btn-sm text-primary text-decoration-none px-3 fw-bold d-flex align-items-center">
                                <i class="bx bx-list-ul fs-5 me-1"></i> Sözleşmelere Dön
                            </a>
                            <div class="vr mx-1" style="height: 20px; align-self: center;"></div>
                            <a href="?p=hakedisler/sozlesme-detay&id=<?= $hakedis->sozlesme_id ?>"
                                class="btn btn-link btn-sm text-info text-decoration-none px-3 fw-bold d-flex align-items-center">
                                <i class="bx bx-file fs-5 me-1"></i> Hakedişlere Dön
                            </a>
                            <div class="vr mx-1" style="height: 20px; align-self: center;"></div>
                       

                        <!-- Excel Çıktısı -->
                        <div class="d-flex align-items-center gap-1">
                            <?php if ($hakedis->durum === 'taslak'): ?>
                                <button type="button" class="btn btn-primary btn-sm px-3" id="btnSistemdenCek"
                                    title="Hakediş ayının saha kayıtlarını sayıp miktarlara yazar">
                                    <i class="bx bx-data me-1"></i> Verileri Sistemden Çek
                                </button>
                                <div class="vr mx-1" style="height: 20px; align-self: center;"></div>
                            <?php endif; ?>
                            <button type="button" class="btn btn-success waves-effect waves-light shadow-success btn-sm px-3"
                                onclick="exportHakedisToExcel(<?= $hakedis->id ?>)">
                                <i class="bx bx-file me-1"></i> Excel Çıktısı Al
                            </button>
                            <div class="vr mx-1" style="height: 20px; align-self: center;"></div>
                            <button type="button" class="btn btn-info waves-effect waves-light shadow-info btn-sm px-3"
                                onclick="$('#templateFileInput').click()" title="Hakedis.xlsx şablonunu günceller">
                                <i class="bx bx-upload me-1"></i> Şablonu Güncelle
                            </button>
                            <input type="file" id="templateFileInput" style="display: none;" accept=".xlsx" onchange="uploadHakedisTemplate(this)">
                        </div>
                         </div>
                    </div>
                </div>

                <div class="alert alert-info py-2 px-3 mb-3" role="note">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <i class="bx bx-info-circle font-size-18"></i>
                        <?php if ($hakedis->durum === 'taslak'): ?>
                            <span>"Bu Ayki Miktar" alanları <strong><?= htmlspecialchars($sayimAraligi, ENT_QUOTES, 'UTF-8') ?></strong> tarihli saha kayıtlarından otomatik dolar; elle değiştirebilirsiniz.</span>
                        <?php else: ?>
                            <span>Bu hakediş taslak olmadığı için miktarlar kilitlidir ve sistemden yeniden çekilmez.</span>
                        <?php endif; ?>
                        <button type="button" class="btn btn-link btn-sm p-0 ms-auto fw-semibold text-reset text-decoration-underline" data-bs-toggle="collapse"
                            data-bs-target="#miktarYardim" aria-expanded="false" aria-controls="miktarYardim">
                            Nasıl çalışır? <i class="bx bx-chevron-down"></i>
                        </button>
                    </div>
                    <div class="collapse" id="miktarYardim">
                        <ul class="mb-0 mt-2 ps-3">
                            <li>Yeni hakediş taslak olarak oluşturulduğunda miktarlar kendiliğinden dolar.</li>
                            <li>Sonradan saha kaydı eklendiyse, hakediş ayı veya veri kaynağı değiştiyse <strong>Verileri Sistemden Çek</strong> butonunu kullanın.</li>
                            <li><strong>Otomatik:</strong> sistemin saydığı miktar. <strong>Elle:</strong> sizin girdiğiniz miktar; yeniden çekmede korunur, <i class="bx bx-revision"></i> simgesiyle sistem sayısına döner.</li>
                            <li>Sözleşme miktarı dolduysa yalnızca kalan kadar yazılır, aşan adet satırda gösterilir.</li>
                            <li>Hangi kayıtların hangi kaleme sayılacağını İşlemler sütunundaki <i class="bx bx-data"></i> <strong>Veri Kaynağı</strong> butonundan belirlersiniz. Tanım sözleşmenin sonraki hakedişlerinde de geçerlidir.</li>
                        </ul>
                    </div>
                </div>
                <div class="alert alert-warning py-2 px-3 mb-3 d-none" role="alert" id="miktarUyarisi"></div>

                <!-- Main dynamic table for Kalemler & Miktarlar (İcmal structure) -->
                <div class="table-responsive">
                    <table class="table table-bordered align-middle table-hover" id="miktarlarTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">Sıra</th>
                                <th>İmalatın Cinsi (Kalem)</th>
                                <th class="text-center" style="width: 120px;">Sözleşme Miktarı / Birim</th>
                                <th style="width: 130px;">Teklif Birim Fiyat (TL)</th>
                                <th class="text-center" style="width: 100px;">Önceki T. Miktar</th>
                                <th class="text-center" style="width: 100px;">Bu Ayki Miktar</th>
                                <th class="text-bg-warning text-center" style="width: 100px;">Toplam Miktar</th>
                                <th class="text-center" style="width: 100px;">Gerçekleşme %</th>
                                <th>Bu Ayki Tutar (TL)</th>
                                <th>İşlemler</th>
                            </tr>
                        </thead>
                        <tbody id="kalemlerBody">
                            <tr>
                                <td colspan="9" class="text-center"><i class="bx bx-loader bx-spin"></i> Veriler
                                    Yükleniyor...</td>
                            </tr>
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="8" class="text-end font-size-15 h5">Bu Ayki Hakediş Tutarı (İmalat):</th>
                                <th colspan="2" class="font-size-15 text-primary h5" id="toplamImalatTutar">0,00 ₺</th>
                            </tr>
                            <tr>
                                <th colspan="8" class="text-end font-size-15 h5 text-success">Hesaplanan Fiyat Farkı:
                                </th>
                                <th colspan="2" class="font-size-15 text-success h5" id="hesaplananFiyatFarki">0,00 ₺
                                </th>
                            </tr>
                            <tr>
                                <th colspan="8" class="text-end font-size-15 h5 text-info">Fiyat Farkı Dahil Toplam:
                                </th>
                                <th colspan="2" class="font-size-15 text-info h5" id="fiyatFarkiDahilToplam">0,00 ₺
                                </th>
                            </tr>
                            <tr>
                                <th colspan="8" class="text-end font-size-15 h5 text-danger">Bu Ayki KDV Dahil Toplam:
                                </th>
                                <th colspan="2" class="font-size-15 text-danger h5" id="kdvDahilToplam">0,00 ₺</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

            </div>
        </div>
    </div>
</div>
</div> <!-- end container-fluid -->

<style>
    #kaynakModal .kaynak-satiri .select2-selection--multiple .select2-selection__rendered {
        padding-top: 22px !important;
    }
</style>

<div class="modal fade" id="kaynakModal" tabindex="-1" aria-labelledby="kaynakModalBaslik" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="kaynakModalBaslik">Veri Kaynağı</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="fw-semibold mb-1" id="kaynakModalKalem"></div>
                <p class="text-muted font-size-12">Bu kaleme yazılacak saha kayıtlarını seçin. Her satır kendi oranıyla toplanır. Satır yoksa miktar yalnızca elle girilir.</p>
                <div id="kaynakSatirlari"></div>
                <button type="button" class="btn btn-sm btn-soft-secondary" id="btnKaynakSatirEkle">
                    <i class="bx bx-plus"></i> Satır Ekle
                </button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Vazgeç</button>
                <button type="button" class="btn btn-primary" id="btnKaynakKaydet"><i class="bx bx-save me-1"></i> Kaydet</button>
            </div>
        </div>
    </div>
</div>

<template id="kaynakSatirSablonu">
    <div class="kaynak-satiri border rounded-3 p-3 mb-3">
        <div class="row g-2">
            <div class="col-md-7">
                <?= Form::FormSelect2('kaynak___NO__', HakedisOtomatikMiktarModel::KAYNAKLAR, 'endeks_okuma', 'Veri Kaynağı', 'database', 'key', '', 'form-select select2 kaynak-turu') ?>
            </div>
            <div class="col-md-5">
                <?= Form::FormSelect2('mod___NO__', HakedisOtomatikMiktarModel::SECIM_MODLARI, 'secilenler', 'Seçim Şekli', 'filter', 'key', '', 'form-select select2 kaynak-modu') ?>
            </div>
            <div class="col-12">
                <?= Form::FormSelect2('degerler___NO__', [], null, 'Sonuçlar / Durumlar', 'list', 'key', '', 'form-select select2 kaynak-degerleri', false, 'width:100%', 'multiple') ?>
            </div>
            <div class="col-md-4">
                <?= Form::FormFloatInput('number', 'oran___NO__', '100', 'Oran (%)', 'Oran (%)', 'percent', 'form-control kaynak-orani', false, null, 'off', false, 'min="0.01" max="100" step="0.01"') ?>
            </div>
            <div class="col-md-8 d-flex align-items-center justify-content-end">
                <button type="button" class="btn btn-sm btn-outline-danger kaynak-satir-sil"><i class="bx bx-trash me-1"></i> Satırı Kaldır</button>
            </div>
        </div>
    </div>
</template>

<script>
    var currentHakedisId = <?= $hakedis->id ?>;
    var hakedisTaslak = <?= $hakedis->durum === 'taslak' ? 'true' : 'false' ?>;
    var oncekiMiktarKilitli = <?= (int) $hakedis->hakedis_no > 1 ? 'true' : 'false' ?>;
    var currentSozlesmeId = <?= $hakedis->sozlesme_id ?>;
    var currentHakedisAy = <?= $hakedis->hakedis_tarihi_ay ?>;
    var currentHakedisYil = <?= $hakedis->hakedis_tarihi_yil ?>;
    var sozlesmeBedeli = <?= (float)$yeniSozlesmeBedeli ?>;
</script>