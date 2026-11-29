<?php
require_once "vendor/autoload.php";
use App\Helper\Security;
use App\Model\UserModel;
use App\Model\SystemLogModel;
use App\Model\UserNotificationPreferenceModel;
use App\Helper\Form;

$User = new UserModel();
$SystemLog = new SystemLogModel();

$userId = $_SESSION["user_id"] ?? $_SESSION["id"] ?? 0;
// Oturumdaki kullanıcının bilgilerini alalım
$currentUser = $User->find((int)$userId);

// Fetch recent 50 logs of user
$logsQuery = "SELECT * FROM system_logs WHERE user_id = ? ORDER BY created_at DESC LIMIT 50";
$stmt = $SystemLog->db->prepare($logsQuery);
$stmt->execute([$userId]);
$loginLogs = $stmt->fetchAll(PDO::FETCH_OBJ);

$showFavoritesBar = (int) ($currentUser->show_favorites_bar ?? 1);
$notificationPreferences = new UserNotificationPreferenceModel();
$userNotificationPreferences = $notificationPreferences->getPreferences((int) $userId);
$adminLockedNotifications = $notificationPreferences->getAdminDisabledMap((int) $userId);
$notificationOptions = [
    UserNotificationPreferenceModel::TYPE_KACAK_CREATED => ['Kaçak İşlemleri', 'Yeni kaçak tutanağı bildirildiğinde haber alın.', 'shield', 'text-info'],
    UserNotificationPreferenceModel::TYPE_IHBAR_CREATED => ['İhbarlar', 'Yeni bir kaçak su ihbarı oluşturulduğunda haber alın.', 'alert-triangle', 'text-danger'],
    UserNotificationPreferenceModel::TYPE_ADVANCE_REQUEST => ['Avans Talepleri', 'Yeni avans taleplerinden haberdar olun.', 'dollar-sign', 'text-success'],
    UserNotificationPreferenceModel::TYPE_LEAVE_REQUEST => ['İzin Talepleri', 'Yeni izin taleplerinden haberdar olun.', 'calendar', 'text-warning'],
    UserNotificationPreferenceModel::TYPE_GENERAL_REQUEST => ['Genel Talepler', 'Öneri, şikâyet, istek ve diğer talepler için bildirim alın.', 'message-square', 'text-primary'],
    UserNotificationPreferenceModel::TYPE_FAULT_REQUEST => ['Arıza Talepleri', 'Yeni arıza taleplerinden haberdar olun.', 'tool', 'text-danger'],
    UserNotificationPreferenceModel::TYPE_SUPPORT => ['Destek Talepleri', 'Destek talepleri, yanıtları ve durum değişiklikleri için bildirim alın.', 'help-circle', 'text-info'],
    UserNotificationPreferenceModel::TYPE_KM => ['KM Bildirimleri', 'KM hatırlatmaları ve manuel onay bildirimlerini alın.', 'truck', 'text-primary'],
    UserNotificationPreferenceModel::TYPE_TASK => ['Görev Bildirimleri', 'Görev zamanı ve görev süreçleri için bildirim alın.', 'check-square', 'text-warning'],
    UserNotificationPreferenceModel::TYPE_DOCUMENT => ['Evrak Bildirimleri', 'Tarafınıza evrak zimmetlendiğinde bildirim alın.', 'file-text', 'text-secondary'],
    UserNotificationPreferenceModel::TYPE_SHIFT => ['Nöbet Bildirimleri', 'Nöbet talebi, değişim ve mazeret bildirimlerini alın.', 'clock', 'text-primary'],
    UserNotificationPreferenceModel::TYPE_EINVOICE => ['E-Fatura Bildirimleri', 'EDM üzerinden yeni bir gelen fatura alındığında bildirim alın.', 'file-plus', 'text-success'],
    UserNotificationPreferenceModel::TYPE_KEP => ['KEP Bildirimleri', 'Yeni gelen KEP ve otomatik KEP alım hataları için bildirim alın.', 'mail', 'text-info'],
    UserNotificationPreferenceModel::TYPE_PAYROLL => ['Bordro Bildirimleri', 'Ücret pusulası itirazı gibi bordro bildirimlerini alın.', 'credit-card', 'text-success'],
    UserNotificationPreferenceModel::TYPE_KESME_ACMA => ['Kesme/Açma Uyarıları', 'Yönetim eşiğini aşan kesme/açma uyarıları için bildirim alın.', 'scissors', 'text-danger'],
    UserNotificationPreferenceModel::TYPE_IK_APPLICATION => ['İşe Alım Başvuruları', 'Yeni aday başvurusu geldiğinde bildirim alın. Yönetici izin verdiyse kullanılabilir.', 'user-plus', 'text-success'],
    UserNotificationPreferenceModel::TYPE_SITE_MESSAGE => ['Site Mesajları', 'Kurumsal siteden yeni iletişim mesajı geldiğinde bildirim alın.', 'mail', 'text-primary'],
];
?>

<?php
$profilAd = trim((string) ($currentUser->adi_soyadi ?? ''));
$profilParcalar = preg_split('/\s+/u', $profilAd, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$profilBasHarf = '';
foreach (array_slice($profilParcalar, 0, 2) as $parca) {
    $profilBasHarf .= mb_strtoupper(mb_substr($parca, 0, 1, 'UTF-8'), 'UTF-8');
}
$profilBasHarf = $profilBasHarf !== '' ? $profilBasHarf : 'K';
$sonGiris = $loginLogs[0]->created_at ?? null;
$bilgiSatirlari = [
    ['Adı Soyadı', $currentUser->adi_soyadi ?? '', 'bx bx-user'],
    ['Kullanıcı Adı', $currentUser->user_name ?? '', 'bx bx-at'],
    ['E-Posta Adresi', $currentUser->email_adresi ?? '', 'bx bx-envelope'],
    ['Telefon', $currentUser->telefon ?? '', 'bx bx-phone'],
];
?>
<link rel="stylesheet" href="views/profil/assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">

<div class="container-fluid">
    <?php
    $maintitle = "Ayarlar";
    $title = "Profil Düzenleme";
    ?>
    <?php include 'layouts/breadcrumb.php'; ?>

    <div class="card summary-kpi-card pf-hero mb-3">
        <div class="pf-hero-body">
            <div class="pf-avatar">
                <div class="pf-avatar-initials"><?= htmlspecialchars($profilBasHarf, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="pf-identity">
                <h3 class="pf-name"><?= htmlspecialchars($profilAd !== '' ? $profilAd : 'Kullanıcı', ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="pf-sub">@<?= htmlspecialchars((string) ($currentUser->user_name ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                <div class="pf-chips">
                    <?php if (!empty($currentUser->email_adresi)): ?>
                        <span class="pf-chip"><i class="bx bx-envelope"></i> <?= htmlspecialchars($currentUser->email_adresi, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <?php if (!empty($currentUser->telefon)): ?>
                        <span class="pf-chip"><i class="bx bx-phone"></i> <?= htmlspecialchars($currentUser->telefon, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                    <span class="pf-chip is-ok"><i class="bx bx-check-shield"></i> Aktif Hesap</span>
                </div>
            </div>
            <div class="pf-stats">
                <div class="pf-stat">
                    <span class="pf-stat-label">Son Etkinlik</span>
                    <span class="pf-stat-value"><?= $sonGiris ? htmlspecialchars(date('d.m.Y H:i', strtotime($sonGiris)), ENT_QUOTES, 'UTF-8') : '-' ?></span>
                </div>
                <div class="pf-stat">
                    <span class="pf-stat-label">Hesap Kaydı</span>
                    <span class="pf-stat-value"><?= count($loginLogs) ?> kayıt</span>
                </div>
            </div>
        </div>
    </div>

    <ul class="nav pf-tabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link active" data-bs-toggle="tab" href="#profil-bilgileri" role="tab">
                <i data-feather="user" class="icon-sm"></i> Profil Bilgileri
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#sistem-ayarlari" role="tab">
                <i data-feather="settings" class="icon-sm"></i> Ayarlar
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#giris-kayitlari" role="tab">
                <i data-feather="log-in" class="icon-sm"></i> Giriş Kayıtları
            </a>
        </li>
    </ul>

    <div class="row">
        <div class="col-xl-12">
            <div class="tab-content">
                <div class="tab-pane active" id="profil-bilgileri" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <div class="card summary-kpi-card h-100 mb-0">
                                <div class="card-body">
                                    <div class="pf-card-title">
                                        <div class="pf-card-icon is-slate"><i class="bx bx-id-card"></i></div>
                                        <div>
                                            <h5>Hesap Bilgileri</h5>
                                            <p>Kişisel bilgileriniz yalnızca görüntülenebilir.</p>
                                        </div>
                                    </div>
                                    <div class="pf-info-list">
                                        <?php foreach ($bilgiSatirlari as [$bilgiEtiket, $bilgiDeger, $bilgiIkon]): ?>
                                            <div class="pf-info-row">
                                                <div class="pf-info-icon"><i class="<?= htmlspecialchars($bilgiIkon, ENT_QUOTES, 'UTF-8') ?>"></i></div>
                                                <div>
                                                    <span class="pf-info-label"><?= htmlspecialchars($bilgiEtiket, ENT_QUOTES, 'UTF-8') ?></span>
                                                    <?php if (trim((string) $bilgiDeger) !== ''): ?>
                                                        <span class="pf-info-value"><?= htmlspecialchars((string) $bilgiDeger, ENT_QUOTES, 'UTF-8') ?></span>
                                                    <?php else: ?>
                                                        <span class="pf-info-value pf-info-empty">Belirtilmemiş</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="pf-lock-note"><i class="bx bx-lock-alt"></i> Bu bilgileri değiştirmek için sistem yöneticinizle iletişime geçin.</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-lg-6">
                            <div class="card summary-kpi-card h-100 mb-0">
                                <div class="card-body">
                                    <div class="pf-card-title">
                                        <div class="pf-card-icon is-amber"><i class="bx bx-key"></i></div>
                                        <div>
                                            <h5>Şifre Değiştir</h5>
                                            <p>Hesabınızın şifresini güncelleyin.</p>
                                        </div>
                                    </div>
                                    <form id="profileForm" autocomplete="off">
                                        <input type="hidden" name="action" value="profil-guncelle">
                                        <div class="pf-pass-wrap">
                                            <?php echo Form::FormFloatInput("password", "password", "", "Yeni Şifre Giriniz", "Yeni Şifre Giriniz", "lock", "form-control", true, null, "new-password"); ?>
                                            <button type="button" class="pf-pass-toggle" id="pfPassToggle" aria-label="Şifreyi göster" title="Şifreyi göster"><i class="bx bx-show"></i></button>
                                        </div>
                                        <div class="pf-meter" id="pfMeter" data-level="0"><span></span><span></span><span></span><span></span></div>
                                        <div class="pf-meter-text" id="pfMeterText"></div>
                                        <ul class="pf-rules">
                                            <li data-rule="len"><i class="bx bx-check-circle"></i> En az 6 karakter</li>
                                            <li data-rule="mix"><i class="bx bx-check-circle"></i> Harf ve rakam birlikte</li>
                                            <li data-rule="up"><i class="bx bx-check-circle"></i> Büyük harf veya özel karakter (güçlü şifre için)</li>
                                        </ul>
                                        <div class="text-end mt-4">
                                            <button type="submit" class="btn btn-primary top-action-btn shadow-sm text-white"><i class="bx bx-key font-size-16 align-middle me-2"></i> Şifreyi Güncelle</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                        
                        <!-- Ayarlar Tab -->
                        <div class="tab-pane" id="sistem-ayarlari" role="tabpanel">
<div class="card summary-kpi-card mb-0"><div class="card-body">
                            <h4 class="card-title">Arayüz ve Sistem Tercihleri</h4>
                            <p class="card-title-desc">Kişisel arayüz tercihlerinizi ve görünüm seçeneklerinizi buradan özelleştirebilirsiniz.</p>

                            <form id="settingsForm">
                                <input type="hidden" name="action" value="ayarlari-guncelle">

                                <div class="card border shadow-none mb-3">
                                    <div class="card-body">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div>
                                                <h5 class="font-size-14 mb-1"><i data-feather="star" class="icon-sm text-warning me-1"></i> Sık Kullanılanlar Çubuğu</h5>
                                                <p class="text-muted font-size-13 mb-0">Tüm sayfalarda üst kısımda görüntülenen Sık Kullanılanlar çubuğunu açıp kapatabilirsiniz.</p>
                                            </div>
                                            <div class="form-check form-switch form-switch-md mb-0">
                                                <input class="form-check-input" type="checkbox" name="show_favorites_bar" value="1" id="showFavoritesBarSwitch" <?php echo ($showFavoritesBar === 1) ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="showFavoritesBarSwitch"></label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <h5 class="font-size-15 mt-4 mb-1">Bildirim Tercihleri</h5>
                                <p class="text-muted font-size-13 mb-3">Almak istediğiniz bildirim türlerini kullanıcı hesabınıza özel olarak seçebilirsiniz.</p>

                                <div class="row g-3 mb-3">
                                    <?php foreach ($notificationOptions as $notificationType => [$label, $description, $icon, $iconClass]): ?>
                                        <?php $inputId = 'notification_' . $notificationType; $isAdminLocked = !empty($adminLockedNotifications[$notificationType]); ?>
                                        <div class="col-12 col-xl-6">
                                            <div class="card border shadow-none h-100 mb-0">
                                                <div class="card-body">
                                                    <div class="d-flex align-items-center justify-content-between gap-3">
                                                        <div>
                                                            <h5 class="font-size-14 mb-1"><i data-feather="<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>" class="icon-sm <?= htmlspecialchars($iconClass, ENT_QUOTES, 'UTF-8') ?> me-1"></i> <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></h5>
                                                            <p class="text-muted font-size-13 mb-0"><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></p>
                                                            <?php if ($isAdminLocked): ?>
                                                                <p class="text-danger font-size-12 mb-0 mt-1"><i class="bx bx-lock-alt align-middle"></i> Yönetici tarafından kapatıldı.</p>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="form-check form-switch form-switch-md mb-0 flex-shrink-0">
                                                            <input class="form-check-input" type="checkbox" name="notification_preferences[<?= htmlspecialchars($notificationType, ENT_QUOTES, 'UTF-8') ?>]" value="1" id="<?= htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8') ?>" <?= ($userNotificationPreferences[$notificationType] ?? true) ? 'checked' : '' ?> <?= $isAdminLocked ? 'disabled' : '' ?>>
                                                            <label class="form-check-label" for="<?= htmlspecialchars($inputId, ENT_QUOTES, 'UTF-8') ?>"></label>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <h5 class="font-size-15 mt-4 mb-1">Tarama Verileri ve Önbellek</h5>
                                <p class="text-muted font-size-13 mb-3">Sistem güncellemeleri sonrasında eski tarayıcı dosyalarını silmek ve güncel sürüme geçmek için önbelleği temizleyebilirsiniz.</p>

                                <div class="card border shadow-none mb-3">
                                    <div class="card-body">
                                        <div class="d-flex align-items-center justify-content-between">
                                            <div>
                                                <h5 class="font-size-14 mb-1"><i data-feather="refresh-cw" class="icon-sm text-info me-1"></i> Tarama Verilerini & Önbelleği Temizle</h5>
                                                <p class="text-muted font-size-13 mb-0">Tarayıcıdaki eski statik dosyaları (JS/CSS) ve sayfa önbelleklerini temizler.</p>
                                            </div>
                                            <button type="button" class="btn btn-outline-danger waves-effect waves-light" onclick="clearDesktopAppCache()">
                                                <i class="bx bx-trash font-size-16 align-middle me-1"></i> Önbelleği Temizle
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div class="row mt-3">
                                    <div class="col-12 text-end">
                                        <button type="submit" class="btn btn-primary waves-effect waves-light"><i class="bx bx-save font-size-16 align-middle me-2"></i> Ayarları Kaydet</button>
                                    </div>
                                </div>
                            </form>
                        </div>

</div></div>
                        <!-- Giriş Kayıtları Tab -->
                        <div class="tab-pane" id="giris-kayitlari" role="tabpanel">
<div class="card summary-kpi-card mb-0"><div class="card-body">
                            <div class="pf-card-title">
                                <div class="pf-card-icon is-slate"><i class="bx bx-history"></i></div>
                                <div class="flex-grow-1">
                                    <h5>Son Giriş Kayıtlarınız</h5>
                                    <p>Hesabınıza yapılan son 50 sistemsel işlemi ve giriş kaydını inceleyebilirsiniz.</p>
                                </div>
                                <span class="pf-log-count"><?= count($loginLogs) ?> kayıt</span>
                            </div>
                            
                            <div class="table-responsive">
                                <table class="table table-bordered table-hover table-nowrap align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>İşlem Tipi</th>
                                            <th>Açıklama</th>
                                            <th>Tarih</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if(count($loginLogs) > 0): ?>
                                            <?php foreach($loginLogs as $index => $log): ?>
                                                <tr>
                                                    <td><?php echo $index + 1; ?></td>
                                                    <td>
                                                        <?php 
                                                            $badgeClass = 'bg-info';
                                                            if (strpos($log->action_type, 'Başarısız') !== false) {
                                                                $badgeClass = 'bg-danger';
                                                            } elseif (strpos($log->action_type, 'Başarılı') !== false) {
                                                                $badgeClass = 'bg-success';
                                                            }
                                                        ?>
                                                        <span class="badge <?php echo $badgeClass; ?>-subtle text-<?php echo substr($badgeClass,3); ?> border border-<?php echo substr($badgeClass,3); ?>-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold"><?php echo htmlspecialchars($log->action_type); ?></span>
                                                    </td>
                                                    <td class="pf-log-desc"><?php echo htmlspecialchars($log->description); ?></td>
                                                    <td><?php echo date('d.m.Y H:i:s', strtotime($log->created_at)); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="4" class="text-center">Kayıt bulunamadı.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
</div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {
        if (typeof feather !== 'undefined') {
            feather.replace();
        }

        if ($.fn.inputmask && $('.phone-mask').length > 0) {
            $('.phone-mask').inputmask('(999) 999-9999');
        }

        $('#pfPassToggle').on('click', function() {
            var input = $('#profileForm input[name="password"]');
            var show = input.attr('type') === 'password';
            input.attr('type', show ? 'text' : 'password');
            $(this).find('i').attr('class', show ? 'bx bx-hide' : 'bx bx-show');
            $(this).attr({ 'aria-label': show ? 'Şifreyi gizle' : 'Şifreyi göster', title: show ? 'Şifreyi gizle' : 'Şifreyi göster' });
        });

        $('#profileForm input[name="password"]').on('input', function() {
            var v = $(this).val();
            var rules = {
                len: v.length >= 6,
                mix: /[A-Za-zÇĞİÖŞÜçğıöşü]/.test(v) && /\d/.test(v),
                up: /[A-ZÇĞİÖŞÜ]/.test(v) || /[^A-Za-z0-9ÇĞİÖŞÜçğıöşü]/.test(v)
            };
            $.each(rules, function(k, ok) {
                var li = $('.pf-rules li[data-rule="' + k + '"]');
                li.toggleClass('is-ok', ok);
                li.find('i').attr('class', ok ? 'bx bx-check-circle' : 'bx bx-circle');
            });
            var level = 0;
            if (v.length > 0) {
                level = 1;
                if (rules.len) level = 2;
                if (rules.len && rules.mix) level = 3;
                if (rules.len && rules.mix && rules.up && v.length >= 8) level = 4;
            }
            $('#pfMeter').attr('data-level', level);
            $('#pfMeterText').text(['', 'Çok zayıf', 'Zayıf', 'İyi', 'Güçlü'][level]);
        });

        $('#profileForm').on('submit', function(e) {
            e.preventDefault();
            var formData = new FormData(this);
            
            const submitBtn = $(this).find('button[type="submit"]');
            submitBtn.prop('disabled', true);
            
            $.ajax({
                url: 'views/profil/api.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        Swal.fire({
                            title: 'Başarılı!',
                            text: response.message,
                            icon: 'success',
                            confirmButtonText: 'Tamam',
                            timer: 2000
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire({
                            title: 'Hata!',
                            text: response.message,
                            icon: 'error',
                            confirmButtonText: 'Tamam'
                        });
                        submitBtn.prop('disabled', false);
                    }
                },
                error: function() {
                    Swal.fire({
                        title: 'Hata!',
                        text: 'Sunucu ile iletişim kurulamadı.',
                        icon: 'error',
                        confirmButtonText: 'Tamam'
                    });
                    submitBtn.prop('disabled', false);
                }
            });
        });

        $('#settingsForm').on('submit', function(e) {
            e.preventDefault();
            var formData = new FormData(this);
            
            const submitBtn = $(this).find('button[type="submit"]');
            submitBtn.prop('disabled', true);
            
            $.ajax({
                url: 'views/profil/api.php',
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(response) {
                    if (response.status === 'success') {
                        Swal.fire({
                            title: 'Başarılı!',
                            text: response.message,
                            icon: 'success',
                            confirmButtonText: 'Tamam',
                            timer: 2000
                        }).then(() => {
                            location.reload();
                        });
                    } else {
                        Swal.fire({
                            title: 'Hata!',
                            text: response.message,
                            icon: 'error',
                            confirmButtonText: 'Tamam'
                        });
                        submitBtn.prop('disabled', false);
                    }
                },
                error: function() {
                    Swal.fire({
                        title: 'Hata!',
                        text: 'Sunucu ile iletişim kurulamadı.',
                        icon: 'error',
                        confirmButtonText: 'Tamam'
                    });
                    submitBtn.prop('disabled', false);
                }
            });
        });
    });

    function clearDesktopAppCache() {
        Swal.fire({
            title: 'Tarama Verilerini Temizle',
            text: 'Tarayıcı önbelleği ve geçici sistem verileri temizlenecektir. Güncellenmiş dosyaların yüklenebilmesi için uygulama yeniden başlatılacak. Onaylıyor musunuz?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Evet, Temizle',
            cancelButtonText: 'Vazgeç',
            confirmButtonColor: '#135bec'
        }).then(async (result) => {
            if (result.isConfirmed) {
                try {
                    if ('caches' in window) {
                        const keys = await caches.keys();
                        await Promise.all(keys.map(k => caches.delete(k)));
                    }
                    if ('serviceWorker' in navigator) {
                        const regs = await navigator.serviceWorker.getRegistrations();
                        for (const reg of regs) {
                            await reg.unregister();
                        }
                    }
                    localStorage.removeItem('cevrimdisiSayfaZamani');
                    sessionStorage.clear();
                    
                    Swal.fire({
                        title: 'Başarılı!',
                        text: 'Tarama verileri ve önbellek temizlendi. Sayfa yenileniyor...',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        const url = new URL(window.location.href);
                        url.searchParams.set('cache_bust', Date.now().toString());
                        window.location.href = url.toString();
                    });
                } catch(e) {
                    console.error(e);
                    Swal.fire('Hata!', 'Önbellek temizlenirken bir sorun oluştu.', 'error');
                }
            }
        });
    }
</script>
