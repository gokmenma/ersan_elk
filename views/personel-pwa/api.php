<?php
/**
 * Personel PWA - API Endpoint
 * Tüm AJAX isteklerini yönetir
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

session_start();

ini_set('error_log', dirname(dirname(__DIR__)) . '/pwa_api_error.log');
ini_set('log_errors', 1);

require_once dirname(dirname(__DIR__)) . '/bootstrap.php';

use App\Model\PersonelModel;
use App\Model\BordroPersonelModel;
use App\Model\PersonelIzinleriModel;
use App\Model\AvansModel;
use App\Service\MailGonderService;
use App\Model\PushSubscriptionModel;
use App\Model\BildirimModel;
use App\Model\UserNotificationPreferenceModel;
use App\Model\UserModel;
use App\Model\PersonelHareketleriModel;
use App\Model\PersonelIcralariModel;
use App\Model\AracZimmetModel;
use App\Model\ZimmetDevirModel;
use App\Model\AracKmBildirimModel;
use App\Model\PermissionPolicyModel;
use App\Model\EkipTakibiModel;
use App\Service\PushNotificationService;
use App\Service\Gate;
use App\Helper\Security;
use App\Helper\PwaSifrePolitikasi;
use App\Service\ImageUploadService;

// Oturum kontrolü (logout hariç)
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$pwaRequestId = bin2hex(random_bytes(6));
header('X-Request-Id: ' . $pwaRequestId);

// POST verisi post_max_size aşıldığı için temizlenmişse anlaşılır hata dön
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)) {
    echo json_encode(['success' => false, 'message' => 'Yüklenen dosya veya video boyutu sunucu limitini aşıyor.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$MailGonderService = new MailGonderService();

if ($action !== 'login' && $action !== 'logout' && !isset($_SESSION['personel_id'])) {
    echo json_encode(['success' => false, 'message' => 'Oturum süresi doldu']);
    exit;
}

$personel_id = $_SESSION['personel_id'] ?? 0;

if ($personel_id > 0) {
    $PersonelModel = new PersonelModel();
    $personel = $PersonelModel->find($personel_id);
    $isPassive = $personel && (
        !empty($personel->silinme_tarihi)
        || (int) ($personel->aktif_mi ?? 0) === 0
        || (!empty($personel->isten_cikis_tarihi) && $personel->isten_cikis_tarihi !== '0000-00-00')
    );

    if (!$personel || $isPassive) {
        setcookie('remember_token', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
        session_destroy();
        $msg = $isPassive ? 'Hesabınız pasif durumdadır.' : 'Oturum süresi doldu';
        echo json_encode(['success' => false, 'error' => $msg, 'redirect' => 'login.php']);
        exit;
    }
    if (!empty($_SESSION['pwa_sifre_degistir_zorunlu']) && !in_array($action, ['changePassword', 'logout', 'login'], true)) {
        echo json_encode(['success' => false, 'message' => 'Devam etmeden önce şifrenizi değiştirmelisiniz.', 'redirect' => 'sifre-degistir.php'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    // Firma ID'yi oturuma ekleyelim (Model'ler için gerekli)
    if (!isset($_SESSION['firma_id']) && isset($personel->firma_id)) {
        $_SESSION['firma_id'] = $personel->firma_id;
    }

    // Okuma Ekip Şefi mi? (Kısıtlama için) - sadece ihtiyaç duyulunca hesaplanır
    function isOkumaSefiMi(PersonelModel $PersonelModel, $personel, int $personel_id): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }

        $cached = false;
        if (isset($personel) && stripos($personel->departman ?? '', 'Endeks Okuma') !== false) {
            $ekipGecmisi = $PersonelModel->getEkipGecmisi($personel_id);
            foreach ($ekipGecmisi as $g) {
                if (($g->ekip_sefi_mi ?? 0) == 1 && (empty($g->bitis_tarihi) || $g->bitis_tarihi >= date('Y-m-d'))) {
                    $cached = true;
                    break;
                }
            }
        }
        return $cached;
    }

    // KASKI Kaçak Bildirim Personeli Yetki Koruması
    $isKaskiKacak = ($personel->personel_tipi ?? 'standart') === 'kaski_kacak';
    if ($isKaskiKacak) {
        $allowedKaskiActions = [
            'login', 'logout', 'get_profile', 'update_profile', 'update_password', 'change_password',
            'get_theme', 'save_theme', 'subscribe_push', 'unsubscribe_push',
            'get_notifications', 'mark_notification_read', 'check_updates',
            // Yalnız kendisine yayınlanan resmî döküm ve beyan/inceleme işlemleri.
            'bordro-yayin-liste', 'bordro-yayin-detay', 'bordro-yayin-goruntule',
            'bordro-yayin-beyan', 'bordro-yayin-talep',
            // Kaçak işlemleri
            'kacak_kaydet', 'kacak_foto_yukle', 'kacak_video_yukle', 'kacak_video_chunk',
            'kacak_kayitlar', 'kacak_ozet', 'kacak_detay', 'kacak_foto_sil', 'kacak_sil',
            'kacak_guncelle', 'kacak_ekip_adaylari', 'kacak_kuyruk_senkron',
            'kacak_sicil_duzeltme_talepleri', 'kacak_sicil_duzeltme_kaydet',
            'getKacakKayitlar', 'updateKacakBildirim', 'deleteKacakBildirim', 'deleteKacakFoto',
            'appendKacakMedia',
            'getKacakSahaFotoLimit', 'uploadKacakSahaFoto', 'uploadKacakVideo', 'uploadKacakVideoChunk',
            'uploadKacakBildirim', 'getKacakSicilTalepleri', 'saveKacakSicilTalep',
            'pwaTransferResolve', 'pwaTransferIdentity', 'pwaTransferPhoto', 'pwaVideoStart', 'pwaVideoStatus', 'pwaVideoChunk', 'pwaVideoComplete'
        ];

        if (!in_array($action, $allowedKaskiActions, true) && stripos($action, 'kacak') === false) {
            echo json_encode(['success' => false, 'message' => 'Bu işlem için yetkiniz bulunmamaktadır.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}

if (!in_array($action, ['login', 'logout'], true)) {
    $permissionPolicy = new PermissionPolicyModel();
    if ($permissionPolicy->isReady()) {
        Gate::authorizeApiPolicy('personel-pwa/api', (string) $action);
    }
}

// Response helper
function response($success, $data = null, $message = '')
{
    if (isset($GLOBALS['pwaTransfer'])) {
        if ($success && is_array($data) && !empty($data['id'])) {
            $data['target_token'] = Security::encrypt((int) $data['id']);
            unset($data['id']);
        }
        $GLOBALS['pwaTransfer']->finish(['success' => (bool) $success, 'data' => $data, 'message' => $message]);
    }
    echo json_encode([
        'success' => $success,
        'data' => $data,
        'message' => $message
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Yanıtı istemciye hemen gönderip bağlantıyı kapatır; betik arka planda sürer.
 * Eşzamanlı çalışan aktarım (pwaTransfer) varsa gönderilmez ve false döner.
 */
function responseEarly($success, $data = null, $message = ''): bool
{
    if (isset($GLOBALS['pwaTransfer']) || headers_sent()) {
        return false;
    }

    ignore_user_abort(true);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $json = json_encode(['success' => $success, 'data' => $data, 'message' => $message], JSON_UNESCAPED_UNICODE);
    header('Content-Encoding: none');
    header('Connection: close');
    header('Content-Length: ' . strlen((string) $json));
    echo $json;
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    return true;
}

/**
 * Aparat takip ekranı yalnızca kesme-açma departmanındaki personele açıktır.
 */
function aparatYetkiKontrol($personel): void
{
    $departman = $personel->departman ?? '';
    if (stripos($departman, 'Kesme-Açma') === false && stripos($departman, 'Kesme Açma') === false) {
        response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
    }
}

/**
 * Yalnızca iş kuralı doğrulamaları kullanıcıya gösterilir; sistem hataları sızmaz.
 */
function aparatHataMesaji(Throwable $e, string $varsayilan = 'İşlem gerçekleştirilemedi.'): string
{
    return get_class($e) === Exception::class && $e->getMessage() !== '' ? $e->getMessage() : $varsayilan;
}

function pwaIniBytes(string $value): int
{
    $value = trim($value);
    if ($value === '') {
        return 0;
    }

    $number = (float) $value;
    $unit = strtolower(substr($value, -1));
    return match ($unit) {
        'g' => (int) ($number * 1024 * 1024 * 1024),
        'm' => (int) ($number * 1024 * 1024),
        'k' => (int) ($number * 1024),
        default => (int) $number,
    };
}

/**
 * PWA ihbar formundan gelen videoları kaydeder.
 * Video kaybı kaydın tamamını geçersiz kılmaz; hata loglanıp devam edilir.
 */
function pwaIhbarVideoYukle(App\Model\IhbarModel $model, int $ihbarId, string $kaynak = 'bildirim', ?int $ekleyenPersonelId = null): int
{
    $yuklenen = 0;
    if (empty($_FILES['videolar']) || empty($_FILES['videolar']['name'][0])) {
        return $yuklenen;
    }

    $sureler = $_POST['video_sureleri'] ?? [];
    $kapaklar = $_POST['video_kapaklari'] ?? [];
    $maxFiles = min(count($_FILES['videolar']['name']), App\Model\IhbarModel::MAX_VIDEO);

    for ($i = 0; $i < $maxFiles; $i++) {
        if (($_FILES['videolar']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        try {
            $sonuc = $model->storeUploadedVideo(
                [
                    'name' => $_FILES['videolar']['name'][$i],
                    'tmp_name' => $_FILES['videolar']['tmp_name'][$i],
                    'error' => $_FILES['videolar']['error'][$i],
                    'size' => $_FILES['videolar']['size'][$i],
                ],
                $ihbarId,
                isset($sureler[$i]) && is_numeric($sureler[$i]) ? (int) ceil((float) $sureler[$i]) : null,
                isset($kapaklar[$i]) ? (string) $kapaklar[$i] : null,
                $kaynak
            );

            $model->addVideo($ihbarId, $sonuc['yol'], $sonuc['kapak'], $sonuc['sure_saniye'], $kaynak, $ekleyenPersonelId);
            $yuklenen++;
        } catch (Throwable $e) {
            error_log('PWA ihbar videosu yüklenemedi (ihbar ' . $ihbarId . '): ' . $e->getMessage());
        }
    }

    return $yuklenen;
}

function pwaIhbarLog(string $event, array $context = []): void
{
    global $pwaRequestId, $action, $personel_id;

    $logDir = dirname(dirname(__DIR__)) . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }

    $fileInfo = [];
    foreach (($_FILES['fotograflar']['error'] ?? []) as $index => $error) {
        $fileInfo[] = [
            'index' => (int) $index,
            'error' => (int) $error,
            'size' => (int) ($_FILES['fotograflar']['size'][$index] ?? 0),
            'type' => (string) ($_FILES['fotograflar']['type'][$index] ?? ''),
            'extension' => strtolower(pathinfo((string) ($_FILES['fotograflar']['name'][$index] ?? ''), PATHINFO_EXTENSION)),
        ];
    }

    $record = [
        'time' => date('c'),
        'request_id' => $pwaRequestId,
        'event' => $event,
        'action' => $action,
        'personel_id' => (int) ($personel_id ?? 0),
        'method' => $_SERVER['REQUEST_METHOD'] ?? '',
        'content_length' => (int) ($_SERVER['CONTENT_LENGTH'] ?? 0),
        'content_type' => $_SERVER['CONTENT_TYPE'] ?? '',
        'post_max_size' => ini_get('post_max_size'),
        'upload_max_filesize' => ini_get('upload_max_filesize'),
        'files' => $fileInfo,
        'context' => $context,
    ];

    @file_put_contents(
        $logDir . '/personel_ihbar.log',
        json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
        FILE_APPEND | LOCK_EX
    );
}

/**
 * Resim yollarını PWA için düzeltir
 */
require_once __DIR__ . '/partials/pwa-image-url.php';

function handleYardimFileUpload($file)
{
    $uploadDir = dirname(dirname(__DIR__)) . '/uploads/yardim/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, $allowedTypes)) {
        throw new Exception('Sadece resim formatları desteklenmektedir.');
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception('Maksimum dosya boyutu 5MB\'dır.');
    }

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileName = 'bilet_' . uniqid() . '_' . time() . '.' . $ext;

    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
        throw new Exception('Dosya kaydedilemedi.');
    }

    return 'uploads/yardim/' . $fileName;
}

function pwaGetUsersByPermissionName(string $permissionName): array
{
    return (new \App\Model\UserRoleAssignmentModel())->activeUsersWithPermission(
        $permissionName,
        !empty($_SESSION['owner_id']) ? (int) $_SESSION['owner_id'] : null
    );
}

function pwaExtractUserEmail($user): string
{
    return trim((string) ($user->email_adresi ?? ''));
}

function pwaBuildTicketAdminLink(int $ticketId): string
{
    $encryptedId = Security::encrypt($ticketId);
    $appBase = trim($_ENV['APP_BASE'] ?? $_SERVER['HTTP_HOST'] ?? 'app.ersantr.com', " \t\n\r\0\x0B\"'");
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
    
    // APP_BASE already contains host, ensure it's absolute
    if (strpos($appBase, 'http') === 0) {
        return rtrim($appBase, '/') . '/index?p=yardim/view&id=' . urlencode($encryptedId);
    }
    return $protocol . '://' . $appBase . '/index?p=yardim/view&id=' . urlencode($encryptedId);
}

function pwaBuildTicketRoute(int $ticketId): string
{
    // For push notifications, we should also use absolute URL if intended for admin
    $encryptedId = Security::encrypt($ticketId);
    $appBase = trim($_ENV['APP_BASE'] ?? $_SERVER['HTTP_HOST'] ?? 'app.ersantr.com', " \t\n\r\0\x0B\"'");
    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
    
    if (strpos($appBase, 'http') === 0) {
        return rtrim($appBase, '/') . '/index?p=yardim/view&id=' . urlencode($encryptedId);
    }
    return $protocol . '://' . $appBase . '/index?p=yardim/view&id=' . urlencode($encryptedId);
}

function pwaNotifyAdminsForNewSupportTicket($ticket, string $ilkMesaj, int $personelId, MailGonderService $mailService): void
{
    $admins = pwaGetUsersByPermissionName('admin_destek_talebi');
    if (empty($admins)) {
        return;
    }

    $bildirimModel = new BildirimModel();
    $personelModel = new PersonelModel();
    $personel = $personelModel->find($personelId);
    $personelAdi = $personel->adi_soyadi ?? ($ticket->personel_adi ?? 'Personel');

    $ticketId = (int) ($ticket->id ?? 0);
    $ticketRef = (string) ($ticket->ref_no ?? $ticketId);
    $ticketKonu = (string) ($ticket->konu ?? '-');
    $snippet = mb_substr(trim($ilkMesaj), 0, 240);

    $emails = [];
    foreach ($admins as $admin) {
        $bildirimModel->createNotification(
            (int) $admin->id,
            'Yeni Destek Talebi',
            $personelAdi . ' tarafından yeni destek talebi açıldı. Konu: ' . $ticketKonu,
            pwaBuildTicketRoute($ticketId),
            'message-square',
            'warning',
            UserNotificationPreferenceModel::TYPE_SUPPORT
        );

        $email = pwaExtractUserEmail($admin);
        if ($email !== '') {
            $emails[] = strtolower($email);
        }

        // Push bildirimi (Email ile aynı kişilere)
        try {
            $pushService = new PushNotificationService();
            $pushService->sendToUser((int)$admin->id, [
                'title' => 'Yeni Destek Talebi',
                'body' => $personelAdi . ' tarafından yeni destek talebi açıldı. Konu: ' . $ticketKonu,
                'url' => pwaBuildTicketRoute($ticketId)
            ], true, UserNotificationPreferenceModel::TYPE_SUPPORT);
        } catch (Exception $e) {
            error_log('Push bildirim hatası (PWA New Ticket Admin): ' . $e->getMessage());
        }
    }

    $emails = array_values(array_unique($emails));
    if (empty($emails)) {
        return;
    }

    $ticketLink = pwaBuildTicketAdminLink($ticketId);
    $mailContent = "
        <h3>Yeni Destek Talebi</h3>
        <p><strong>Talep No:</strong> #" . htmlspecialchars($ticketRef, ENT_QUOTES, 'UTF-8') . "</p>
        <p><strong>Talep Eden:</strong> " . htmlspecialchars((string) $personelAdi, ENT_QUOTES, 'UTF-8') . "</p>
        <p><strong>Konu:</strong> " . htmlspecialchars($ticketKonu, ENT_QUOTES, 'UTF-8') . "</p>
        <p><strong>Mesaj:</strong><br>" . nl2br(htmlspecialchars($snippet, ENT_QUOTES, 'UTF-8')) . "</p>
        <p><a href=\"" . htmlspecialchars($ticketLink, ENT_QUOTES, 'UTF-8') . "\">Talebi Görüntüle</a></p>
    ";

    $mailService->gonder($emails, 'Yeni Destek Talebi - #' . $ticketRef, $mailContent);
}

function pwaNotifyApproversForSupportTicket($ticket, string $ilkMesaj, int $personelId, MailGonderService $mailService): void
{
    $approvers = pwaGetUsersByPermissionName('destek_talebi_onaylama');
    if (empty($approvers)) {
        return;
    }

    $bildirimModel = new BildirimModel();
    $personelModel = new PersonelModel();
    $personel = $personelModel->find($personelId);
    $personelAdi = $personel->adi_soyadi ?? ($ticket->personel_adi ?? 'Personel');

    $ticketId = (int) ($ticket->id ?? 0);
    $ticketRef = (string) ($ticket->ref_no ?? $ticketId);
    $ticketKonu = (string) ($ticket->konu ?? '-');
    $snippet = mb_substr(trim($ilkMesaj), 0, 240);

    $emails = [];
    foreach ($approvers as $approver) {
        $bildirimModel->createNotification(
            (int) $approver->id,
            'Destek Talebi Onay Bekliyor',
            $personelAdi . ' tarafından açılan destek talebi onay bekliyor. Konu: ' . $ticketKonu,
            pwaBuildTicketRoute($ticketId),
            'check-circle',
            'warning',
            UserNotificationPreferenceModel::TYPE_SUPPORT
        );

        $email = pwaExtractUserEmail($approver);
        if ($email !== '') {
            $emails[] = strtolower($email);
        }

        // Push bildirimi (Email ile aynı kişilere)
        try {
            $pushService = new PushNotificationService();
            $pushService->sendToUser((int)$approver->id, [
                'title' => 'Destek Talebi Onay Bekliyor',
                'body' => $personelAdi . ' tarafından açılan destek talebi onay bekliyor. Konu: ' . $ticketKonu,
                'url' => pwaBuildTicketRoute($ticketId)
            ], true, UserNotificationPreferenceModel::TYPE_SUPPORT);
        } catch (Exception $e) {
            error_log('Push bildirim hatası (PWA Ticket Approval Pending): ' . $e->getMessage());
        }
    }

    $emails = array_values(array_unique($emails));
    if (empty($emails)) {
        return;
    }

    $ticketLink = pwaBuildTicketAdminLink($ticketId);
    $mailContent = "
        <h3>Onay Bekleyen Destek Talebi</h3>
        <p><strong>Talep No:</strong> #" . htmlspecialchars($ticketRef, ENT_QUOTES, 'UTF-8') . "</p>
        <p><strong>Talep Eden:</strong> " . htmlspecialchars((string) $personelAdi, ENT_QUOTES, 'UTF-8') . "</p>
        <p><strong>Konu:</strong> " . htmlspecialchars($ticketKonu, ENT_QUOTES, 'UTF-8') . "</p>
        <p><strong>Mesaj:</strong><br>" . nl2br(htmlspecialchars($snippet, ENT_QUOTES, 'UTF-8')) . "</p>
        <p><a href=\"" . htmlspecialchars($ticketLink, ENT_QUOTES, 'UTF-8') . "\">Talebi İncele</a></p>
    ";

    $mailService->gonder($emails, 'Destek Talebi Onay Bekliyor - #' . $ticketRef, $mailContent);
}

function pwaPersonelHasApprovalBypassPermission(int $personelId): bool
{
    foreach (['admin_destek_talebi', 'destek_talebi_onaylama'] as $permissionName) {
        foreach (pwaGetUsersByPermissionName($permissionName) as $user) {
            if ((int) ($user->personel_id ?? 0) === $personelId) {
                return true;
            }
        }
    }
    return false;
}

try {
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    $postMaxBytes = pwaIniBytes((string) ini_get('post_max_size'));
    $postLimitExceeded = $contentLength > 0 && $postMaxBytes > 0 && $contentLength > $postMaxBytes;

    if ($postLimitExceeded || ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && $contentLength > 0)) {
        pwaIhbarLog('post_max_exceeded', [
            'content_length' => $contentLength,
            'post_max_size' => ini_get('post_max_size'),
        ]);
        response(
            false,
            ['request_id' => $pwaRequestId],
            'Yüklenen fotoğrafların veya medyanın toplam boyutu sunucu yükleme sınırını (' . ini_get('post_max_size') . ') aşıyor. Lütfen daha az veya daha küçük dosya seçiniz.'
        );
    }

    if (str_starts_with($action, 'bordro-yayin-') || in_array($action, ['getBordrolar', 'getBordroDetay'], true)) {
        require __DIR__ . '/bordro-yayin-api.php';
    }
    require __DIR__ . '/partials/reliable-transfer-api.php';
    switch ($action) {
        case 'debugSession':
            response(true, $_SESSION);
            break;

        case 'whoami':
            $PersonelModel = new PersonelModel();
            $p = $PersonelModel->find($personel_id);
            response(true, $p);
            break;

        case 'update_hizli_islemler':
            $PersonelModel = new PersonelModel();
            $rawItems = $_POST['hizli_islemler'] ?? [];
            if (is_string($rawItems)) {
                $rawItems = json_decode($rawItems, true) ?? [];
            }
            if (!is_array($rawItems)) {
                response(false, null, 'Geçersiz veri biçimi.');
            }

            $success = $PersonelModel->saveHizliIslemler($personel_id, $rawItems);
            if ($success) {
                try {
                    $LogModel = new \App\Model\SystemLogModel();
                    $LogModel->logAction(
                        0,
                        'PWA Hızlı İşlemler Güncellendi',
                        "[Personel PWA] " . ($personel->adi_soyadi ?? 'Personel') . " (ID: $personel_id) hızlı işlem butonlarını güncelledi.",
                        \App\Model\SystemLogModel::LEVEL_INFO
                    );
                } catch (\Exception $e) {}

                response(true, [
                    'hizli_islemler' => $PersonelModel->getHizliIslemler($personel_id)
                ], 'Hızlı işlemler başarıyla güncellendi.');
            } else {
                response(false, null, 'Hızlı işlemler güncellenirken bir hata oluştu.');
            }
            break;

        case 'update_ana_sayfa_siralama':
            $PersonelModel = new PersonelModel();
            $rawItems = $_POST['siralama'] ?? [];
            if (is_string($rawItems)) {
                $rawItems = json_decode($rawItems, true) ?? [];
            }
            if (!is_array($rawItems)) {
                response(false, null, 'Geçersiz veri biçimi.');
            }

            if ($PersonelModel->saveAnaSayfaSiralama($personel_id, $rawItems)) {
                try {
                    $LogModel = new \App\Model\SystemLogModel();
                    $LogModel->logAction(
                        0,
                        'PWA Ana Sayfa Sıralaması Güncellendi',
                        "[Personel PWA] " . ($personel->adi_soyadi ?? 'Personel') . " (ID: $personel_id) ana sayfa kart sırasını güncelledi.",
                        \App\Model\SystemLogModel::LEVEL_INFO
                    );
                } catch (\Exception $e) {
                    error_log('Ana sayfa sıralama log hatası: ' . $e->getMessage());
                }

                response(true, [
                    'siralama' => $PersonelModel->getAnaSayfaSiralama($personel_id)
                ], 'Ana sayfa sıralaması kaydedildi.');
            } else {
                response(false, null, 'Sıralama kaydedilemedi.');
            }
            break;

        // ===== Yardım Bilet İşlemleri =====
        case 'create-ticket':
            $destekBiletModel = new \App\Model\DestekBiletModel();

            $konu = trim($_POST['konu'] ?? '');
            $kategori = trim($_POST['kategori'] ?? 'Genel');
            $oncelik = trim($_POST['oncelik'] ?? 'orta');
            $mesaj = trim($_POST['mesaj'] ?? '');

            if (empty($konu) || empty($mesaj)) {
                response(false, null, 'Konu ve mesaj gereklidir');
            }

            $dosyaYolu = null;
            if (isset($_FILES['dosya']) && $_FILES['dosya']['error'] === UPLOAD_ERR_OK) {
                $dosyaYolu = handleYardimFileUpload($_FILES['dosya']);
            }

            $canBypassApproval = pwaPersonelHasApprovalBypassPermission((int) $personel_id);
            $onayDurumu = $canBypassApproval ? 'onaylandi' : 'beklemede';

            $biletId = $destekBiletModel->createTicket($personel_id, $konu, $kategori, $oncelik, $mesaj, $dosyaYolu, $onayDurumu);

            try {
                $ticket = $destekBiletModel->getTicketDetails($biletId);
                if ($ticket) {
                    if ($onayDurumu === 'onaylandi') {
                        pwaNotifyAdminsForNewSupportTicket($ticket, $mesaj, $personel_id, $MailGonderService);
                    } else {
                        pwaNotifyApproversForSupportTicket($ticket, $mesaj, $personel_id, $MailGonderService);
                    }
                }
            } catch (Exception $e) {
                error_log('PWA destek talebi admin bildirim/mail hatası: ' . $e->getMessage());
            }

            response(true, [
                'bilet_id' => $biletId,
                'requires_approval' => ($onayDurumu === 'beklemede')
            ], $onayDurumu === 'beklemede'
                ? 'Destek talebiniz onaya gönderildi. Onay sonrası yöneticiler tarafından görülebilir.'
                : 'Destek talebiniz başarıyla oluşturuldu.');
            break;

        case 'get-tickets-pwa':
            $destekBiletModel = new \App\Model\DestekBiletModel();
            $tickets = $destekBiletModel->getPersonelTickets($personel_id);
            $stats = $destekBiletModel->getStats($personel_id);

            echo json_encode([
                'success' => true,
                'tickets' => $tickets,
                'stats' => $stats,
                'active_ticket_count' => $destekBiletModel->countActiveTickets($personel_id)
            ], JSON_UNESCAPED_UNICODE);
            exit;

        case 'get-ticket-details':
            $destekBiletModel = new \App\Model\DestekBiletModel();
            $biletId = (int) ($_POST['bilet_id'] ?? 0);
            if (!$biletId) {
                response(false, null, 'Bilet ID gereklidir');
            }

            $ticket = $destekBiletModel->getTicketDetails($biletId);
            if (!$ticket) {
                response(false, null, 'Bilet bulunamadı');
            }

            if ((int) $ticket->personel_id !== (int) $personel_id) {
                response(false, null, 'Yetkisiz erişim');
            }

            $ticket->viewer_is_admin = false;
            $ticket->can_reply = $destekBiletModel->canRequesterReply($biletId);

            echo json_encode([
                'success' => true,
                'ticket' => $ticket
            ], JSON_UNESCAPED_UNICODE);
            exit;

        case 'add-message':
            $destekBiletModel = new \App\Model\DestekBiletModel();
            $biletId = (int) ($_POST['bilet_id'] ?? 0);
            $mesaj = trim($_POST['mesaj'] ?? '');

            if (!$biletId || empty($mesaj)) {
                response(false, null, 'Bilet ID ve mesaj gereklidir');
            }

            $ticket = $destekBiletModel->getTicketDetails($biletId);
            if (!$ticket) {
                response(false, null, 'Bilet bulunamadı');
            }

            if ((int) $ticket->personel_id !== (int) $personel_id) {
                response(false, null, 'Yetkisiz erişim');
            }

            if (($ticket->durum ?? '') === 'kapali') {
                response(false, null, 'Bu talep kapatılmıştır. Yeni mesaj gönderemezsiniz.');
            }

            if (($ticket->onay_durumu ?? 'onaylandi') !== 'onaylandi') {
                response(false, null, 'Bu destek talebi henüz onaylanmadı. Onay sonrası mesajlaşabilirsiniz.');
            }

            if (!$destekBiletModel->canRequesterReply($biletId)) {
                response(false, null, 'Yeni mesaj göndermek için yönetici yanıtını beklemelisiniz.');
            }

            $dosyaYolu = null;
            if (isset($_FILES['dosya']) && $_FILES['dosya']['error'] === UPLOAD_ERR_OK) {
                $dosyaYolu = handleYardimFileUpload($_FILES['dosya']);
            }

            $destekBiletModel->addMessage($biletId, 'personel', $personel_id, $mesaj, $dosyaYolu);

            response(true, null, 'Mesajınız başarıyla gönderildi.');
            break;

        case 'update-status':
            $destekBiletModel = new \App\Model\DestekBiletModel();
            $biletId = (int) ($_POST['bilet_id'] ?? 0);
            $durum = trim((string) ($_POST['durum'] ?? ''));

            if (!$biletId || !in_array($durum, ['acik', 'yanitlandi', 'personel_yaniti', 'kapali'], true)) {
                response(false, null, 'Geçersiz parametreler');
            }

            $ticket = $destekBiletModel->getTicketDetails($biletId);
            if (!$ticket) {
                response(false, null, 'Bilet bulunamadı');
            }

            if ((int) $ticket->personel_id !== (int) $personel_id) {
                response(false, null, 'Yetkisiz erişim');
            }

            $destekBiletModel->updateStatus($biletId, $durum);
            response(true, null, 'Bilet durumu güncellendi.');
            break;

        case 'logout':
            session_destroy();
            setcookie('remember_token', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
            response(true, null, 'Oturum kapatıldı');
            break;

        // ===== İcra İşlemleri =====
        case 'getIcralar':
            $PersonelIcralariModel = new PersonelIcralariModel();
            $icralar = $PersonelIcralariModel->getPersonelIcralariWithKesintiler($personel_id);

            $data = array_map(function ($item) {
                return [
                    'id' => $item->id,
                    'dosya_no' => $item->dosya_no ?? null,
                    'alacakli' => $item->alacakli ?? null,
                    'icra_dairesi' => $item->icra_dairesi ?? null,
                    'toplam_borc' => $item->toplam_borc ?? 0,
                    'kalan_tutar' => $item->kalan_tutar ?? ($item->toplam_borc ?? 0),
                    'toplam_kesilen' => $item->toplam_kesilen ?? 0,
                    'kesinti_orani' => $item->kesinti_orani ?? 0,
                    'kesinti_turu' => $item->kesinti_turu ?? null, // oran veya tutar
                    'aylik_kesinti_tutari' => $item->aylik_kesinti_tutari ?? 0,
                    'durum' => $item->durum ?? null,
                    'sira' => $item->sira ?? 0,
                    'created_at' => isset($item->created_at) ? date('d.m.Y', strtotime($item->created_at)) : '-'
                ];
            }, $icralar);

            response(true, $data);
            break;

        case 'getIcraKesintileri':
            $icra_id = $_POST['icra_id'] ?? 0;
            if (!$icra_id) {
                response(false, null, 'İcra ID eksik.');
            }

            $PersonelIcralariModel = new PersonelIcralariModel();

            // Güvenlik: Bu icra dosyası bu personele mi ait kontrol et
            $personelZimmet = $PersonelIcralariModel->find($icra_id);
            if (!$personelZimmet || $personelZimmet->personel_id != $personel_id) {
                response(false, null, 'İcra dosyası bulunamadı veya yetkiniz yok.');
            }

            $kesintiler = $PersonelIcralariModel->getIcraKesintileri($icra_id);

            $data = array_map(function ($item) {
                return [
                    'id' => $item->id,
                    'donem_adi' => $item->donem_adi ?? null,
                    'tutar' => $item->tutar ?? 0,
                    'aciklama' => $item->aciklama ?? '',
                    'tarih' => isset($item->olusturma_tarihi) ? date('d.m.Y', strtotime($item->olusturma_tarihi)) : '-'
                ];
            }, $kesintiler);

            response(true, $data);
            break;

        // ===== Dashboard =====
        case 'getDashboardData':
            $BordroModel = new BordroPersonelModel();
            $ozet = $BordroModel->getPersonelFinansalOzet($personel_id);

            $toplam_hakedis = $ozet->toplam_hakedis ?? 0;
            $alinan_odeme = $ozet->alinan_odeme ?? 0;
            $kalan_bakiye = $toplam_hakedis - $alinan_odeme;

            response(true, [
                'total_earning' => $toplam_hakedis,
                'received_payment' => $alinan_odeme,
                'remaining_balance' => $kalan_bakiye,
                'son_donem_adi' => $ozet->son_donem_adi ?? null
            ]);
            break;

        case 'getWorkStats':
            $today = date('Y-m-d');
            $startOfMonth = date('Y-m-01');
            $endOfMonth = date('Y-m-t');
            $firmaId = $_SESSION['firma_id'] ?? 0;

            $PersonelModel = new \App\Model\PersonelModel();
            $personelDetails = $PersonelModel->find($personel_id);
            $isSayacSokmeTakma = (stripos($personelDetails->departman ?? '', 'Sayaç Sökme Takma') !== false);
            $isKacakKontrol = (stripos($personelDetails->departman ?? '', 'Kaçak') !== false);

            $db = (new \App\Model\Model('tanimlamalar'))->getDb();

            $adminFilter = "AND tn.is_turu_ucret > 0 AND tn.rapor_sekmesi IS NOT NULL AND tn.rapor_sekmesi != ''";
            
            // Okuma Şefleri için 1 Nisan 2026 öncesi kesme açma işlerini gizleyelim
            $cutoffDate = '2026-04-01';
            $cutoffFilter = "";
            if (isOkumaSefiMi($PersonelModel, $personel, $personel_id)) {
                $cutoffFilter = " AND (tn.rapor_sekmesi != 'kesme' OR t.tarih >= '$cutoffDate')";
            }

            // Günlük Toplam
            $sqlIslerDaily = "SELECT SUM(t.sonuclanmis) as toplam 
                            FROM yapilan_isler t
                            LEFT JOIN tanimlamalar tn ON t.is_emri_sonucu_id = tn.id
                            WHERE t.personel_id = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih = ? $adminFilter $cutoffFilter";
            $stmt = $db->prepare($sqlIslerDaily);
            $stmt->execute([$personel_id, $firmaId, $today]);
            $dailyIsler = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);

            // Aylık Toplam
            $sqlIslerMonthly = "SELECT SUM(t.sonuclanmis) as toplam 
                            FROM yapilan_isler t
                            LEFT JOIN tanimlamalar tn ON t.is_emri_sonucu_id = tn.id
                            WHERE t.personel_id = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ? $adminFilter $cutoffFilter";
            $stmt = $db->prepare($sqlIslerMonthly);
            $stmt->execute([$personel_id, $firmaId, $startOfMonth, $endOfMonth]);
            $monthlyIsler = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);

            // Günlük Sayaç Değişim
            $sqlSayacDaily = "SELECT SUM(is_sayisi) as toplam FROM sayac_degisim WHERE personel_id = ? AND firma_id = ? AND silinme_tarihi IS NULL AND tarih = ?";
            $stmt = $db->prepare($sqlSayacDaily);
            $stmt->execute([$personel_id, $firmaId, $today]);
            $dailySayac = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);
            
            // Aylık Sayaç Değişim
            $sqlSayacMonthly = "SELECT SUM(is_sayisi) as toplam FROM sayac_degisim WHERE personel_id = ? AND firma_id = ? AND silinme_tarihi IS NULL AND tarih BETWEEN ? AND ?";
            $stmt = $db->prepare($sqlSayacMonthly);
            $stmt->execute([$personel_id, $firmaId, $startOfMonth, $endOfMonth]);
            $monthlySayac = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);

            $dailyIsler += $dailySayac;
            $monthlyIsler += $monthlySayac;

            // Rapor Sekmesi Bazlı Dağılım (Günlük)
            $sqlSekmeDaily = "SELECT tn.rapor_sekmesi, SUM(t.sonuclanmis) as toplam 
                             FROM yapilan_isler t
                             LEFT JOIN tanimlamalar tn ON t.is_emri_sonucu_id = tn.id
                             WHERE t.personel_id = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih = ? $adminFilter $cutoffFilter
                             GROUP BY tn.rapor_sekmesi";
            $stmt = $db->prepare($sqlSekmeDaily);
            $stmt->execute([$personel_id, $firmaId, $today]);
            $dailySekme = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

            // Rapor Sekmesi Bazlı Dağılım (Aylık)
            $sqlSekmeMonthly = "SELECT tn.rapor_sekmesi, SUM(t.sonuclanmis) as toplam 
                               FROM yapilan_isler t
                               LEFT JOIN tanimlamalar tn ON t.is_emri_sonucu_id = tn.id
                               WHERE t.personel_id = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ? $adminFilter $cutoffFilter
                               GROUP BY tn.rapor_sekmesi";
            $stmt = $db->prepare($sqlSekmeMonthly);
            $stmt->execute([$personel_id, $firmaId, $startOfMonth, $endOfMonth]);
            $monthlySekme = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

            // Endeks okuma (Sadece Sayaç Sökme Takma olmayanlar için)
            $dailyEndeks = 0;
            $monthlyEndeks = 0;

            if (!$isSayacSokmeTakma) {
                $sqlEndeksDaily = "SELECT SUM(t.okunan_abone_sayisi) as toplam 
                                   FROM endeks_okuma t 
                                   LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                                   WHERE t.personel_id = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih = ?
                                   AND def.tur_adi REGEXP 'EK[İI]P-?[[:space:]]?[0-9]+'";
                $stmt = $db->prepare($sqlEndeksDaily);
                $stmt->execute([$personel_id, $firmaId, $today]);
                $dailyEndeks = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);

                $sqlEndeksMonthly = "SELECT SUM(t.okunan_abone_sayisi) as toplam 
                                     FROM endeks_okuma t 
                                     LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                                     WHERE t.personel_id = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?
                                     AND def.tur_adi REGEXP 'EK[İI]P-?[[:space:]]?[0-9]+'";
                $stmt = $db->prepare($sqlEndeksMonthly);
                $stmt->execute([$personel_id, $firmaId, $startOfMonth, $endOfMonth]);
                $monthlyEndeks = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);
            }

            // Günlük Kaçak Kontrol (Onaylanmış + Bekleyen dahil)
            $sqlKacakDaily = "SELECT SUM(COALESCE(sayi, 1)) as toplam 
                             FROM kacak_kontrol 
                             WHERE (bildiren_personel_id = ? OR FIND_IN_SET(?, personel_ids)) 
                               AND firma_id = ? 
                               AND silinme_tarihi IS NULL 
                               AND onay_durumu IN ('onaylandi', 'beklemede') 
                               AND NOT (durum = 'iptal' AND hakedisten_dus = 1) 
                               AND tarih = ?";
            $stmt = $db->prepare($sqlKacakDaily);
            $stmt->execute([$personel_id, $personel_id, $firmaId, $today]);
            $dailyKacak = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);

            // Aylık Kaçak Kontrol (Onaylanmış + Bekleyen dahil)
            $sqlKacakMonthly = "SELECT SUM(COALESCE(sayi, 1)) as toplam 
                               FROM kacak_kontrol 
                               WHERE (bildiren_personel_id = ? OR FIND_IN_SET(?, personel_ids)) 
                                 AND firma_id = ? 
                                 AND silinme_tarihi IS NULL 
                                 AND onay_durumu IN ('onaylandi', 'beklemede') 
                                 AND NOT (durum = 'iptal' AND hakedisten_dus = 1) 
                                 AND tarih BETWEEN ? AND ?";
            $stmt = $db->prepare($sqlKacakMonthly);
            $stmt->execute([$personel_id, $personel_id, $firmaId, $startOfMonth, $endOfMonth]);
            $monthlyKacak = (int) ($stmt->fetch(PDO::FETCH_OBJ)->toplam ?? 0);

            $dailyTotal = $dailyIsler + $dailyEndeks + $dailyKacak;
            $monthlyTotal = $monthlyIsler + $monthlyEndeks + $monthlyKacak;

            // ---- YENİ: SIRALAMA EKLENMESİ ----
            $departman = isset($personelDetails->departman) ? trim($personelDetails->departman) : '';
            $aktifEkipGecmisi = $PersonelModel->getEkipGecmisi($personel_id);
            $aktifEkipId = null;
            $aktifEkipBolge = '';
            foreach ($aktifEkipGecmisi as $gecmis) {
                if (empty($gecmis->bitis_tarihi) || $gecmis->bitis_tarihi >= date('Y-m-d')) {
                    $aktifEkipId = $gecmis->ekip_kodu_id;
                    break;
                }
            }
            if ($aktifEkipId) {
                $TanimlamalarModel = new \App\Model\TanimlamalarModel();
                $ekip = $TanimlamalarModel->find($aktifEkipId);
                if ($ekip) {
                    $aktifEkipBolge = $ekip->ekip_bolge ?? '';
                }
            }

            if ($departman === '') {
                if ($aktifEkipId) {
                    $TanimlamalarModel = new \App\Model\TanimlamalarModel();
                    $ekip = $TanimlamalarModel->find($aktifEkipId);
                    if ($ekip && !empty($ekip->tur_adi)) {
                        $departman = trim($ekip->tur_adi);
                    }
                }
                if ($departman === '') {
                    $departman = 'Genel';
                }
            }

            // Tüm aktif personelleri departman ve bölgesine göre çekelim
            $allActiveQuery = "SELECT p.id, p.departman, 
                (SELECT t.ekip_bolge FROM personel_ekip_gecmisi peg 
                 LEFT JOIN tanimlamalar t ON peg.ekip_kodu_id = t.id
                 WHERE peg.personel_id = p.id AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi >= CURDATE())
                 ORDER BY peg.baslangic_tarihi DESC LIMIT 1) as bolge 
                FROM personel p 
                WHERE p.firma_id = ? AND p.silinme_tarihi IS NULL 
                AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00')";
            $stmt = $PersonelModel->getDb()->prepare($allActiveQuery);
            $stmt->execute([$firmaId]);
            $tumPersoneller = $stmt->fetchAll(PDO::FETCH_OBJ);

            $departmanPersonelIds = [];
            $ekipPersonelIds = [];

            foreach ($tumPersoneller as $p) {
                $pDept = isset($p->departman) ? trim($p->departman) : '';
                if ($pDept !== '') {
                    if (mb_strtolower($pDept, 'UTF-8') === mb_strtolower($departman, 'UTF-8')) {
                        $departmanPersonelIds[] = $p->id;
                    }
                } else {
                    $pEkipId = null;
                    $pEkipGecmisi = $PersonelModel->getEkipGecmisi($p->id);
                    foreach ($pEkipGecmisi as $gecmis) {
                        if (empty($gecmis->bitis_tarihi) || $gecmis->bitis_tarihi >= date('Y-m-d')) {
                            $pEkipId = $gecmis->ekip_kodu_id;
                            break;
                        }
                    }
                    $pDeptCalculated = '';
                    if ($pEkipId) {
                        $TanimlamalarModel = new \App\Model\TanimlamalarModel();
                        $pEkip = $TanimlamalarModel->find($pEkipId);
                        if ($pEkip && !empty($pEkip->tur_adi)) {
                            $pDeptCalculated = trim($pEkip->tur_adi);
                        }
                    }
                    if ($pDeptCalculated === '') {
                        $pDeptCalculated = 'Genel';
                    }

                    if (mb_strtolower($pDeptCalculated, 'UTF-8') === mb_strtolower($departman, 'UTF-8')) {
                        $departmanPersonelIds[] = $p->id;
                    }
                }

                if ($aktifEkipBolge && isset($p->bolge) && trim(mb_strtolower($p->bolge, 'UTF-8')) === trim(mb_strtolower($aktifEkipBolge, 'UTF-8'))) {
                    $ekipPersonelIds[] = $p->id;
                }
            }
            if (!in_array($personel_id, $departmanPersonelIds))
                $departmanPersonelIds[] = $personel_id;
            if ($aktifEkipBolge && !in_array($personel_id, $ekipPersonelIds))
                $ekipPersonelIds[] = $personel_id;

            // Aylık skor tablosu hesabı
            $skorSorgusu = "SELECT personel_id, SUM(toplam) as skor FROM (
                SELECT t.personel_id, t.sonuclanmis as toplam
                FROM yapilan_isler t
                LEFT JOIN tanimlamalar tn ON t.is_emri_sonucu_id = tn.id
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?
                AND tn.is_turu_ucret > 0 AND tn.rapor_sekmesi IS NOT NULL AND tn.rapor_sekmesi != ''
                UNION ALL
                SELECT t.personel_id, t.okunan_abone_sayisi as toplam
                FROM endeks_okuma t
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?
                AND def.tur_adi REGEXP 'EK[İI]P-?[[:space:]]?[0-9]+'
                UNION ALL
                SELECT t.personel_id, t.is_sayisi as toplam
                FROM sayac_degisim t
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?
                UNION ALL
                SELECT t.bildiren_personel_id as personel_id, COALESCE(t.sayi, 1) as toplam
                FROM kacak_kontrol t
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?
                AND t.onay_durumu IN ('onaylandi', 'beklemede') AND NOT (t.durum = 'iptal' AND t.hakedisten_dus = 1)
            ) AS birlesik GROUP BY personel_id";

            $stmt = $db->prepare($skorSorgusu);
            $stmt->execute([
                $firmaId, $startOfMonth, $endOfMonth, 
                $firmaId, $startOfMonth, $endOfMonth, 
                $firmaId, $startOfMonth, $endOfMonth,
                $firmaId, $startOfMonth, $endOfMonth
            ]);
            $skorlarArray = $stmt->fetchAll(PDO::FETCH_OBJ);

            $skorMap = [];
            foreach ($skorlarArray as $sk) {
                $skorMap[$sk->personel_id] = (int) $sk->skor;
            }

            $departmanSiralama = [];
            foreach ($departmanPersonelIds as $id) {
                $departmanSiralama[$id] = $skorMap[$id] ?? 0;
            }
            arsort($departmanSiralama);

            $ekipSiralama = [];
            foreach ($ekipPersonelIds as $id) {
                $ekipSiralama[$id] = $skorMap[$id] ?? 0;
            }
            arsort($ekipSiralama);

            $myDeptRank = array_search($personel_id, array_keys($departmanSiralama)) !== false ? array_search($personel_id, array_keys($departmanSiralama)) + 1 : 0;
            $myEkipRank = array_search($personel_id, array_keys($ekipSiralama)) !== false ? array_search($personel_id, array_keys($ekipSiralama)) + 1 : 0;
            // ------------------------------------

            response(true, [
                'today' => $dailyTotal,
                'month' => $monthlyTotal,
                'is_sayac_ekibi' => $isSayacSokmeTakma,
                'is_kacak_ekibi' => $isKacakKontrol,
                'departman' => $departman,
                'ekip_bolge' => $aktifEkipBolge,
                'siralama' => [
                    'departman_sira' => $myDeptRank,
                    'departman_kisi' => count($departmanPersonelIds),
                    'ekip_sira' => $myEkipRank,
                    'ekip_kisi' => count($ekipPersonelIds)
                ],
                'details' => [
                    'daily_isler' => $dailyIsler,
                    'daily_endeks' => $dailyEndeks,
                    'daily_kacak' => $dailyKacak,
                    'monthly_isler' => $monthlyIsler,
                    'monthly_endeks' => $monthlyEndeks,
                    'monthly_kacak' => $monthlyKacak,
                    'daily_sekme' => $dailySekme,
                    'monthly_sekme' => $monthlySekme
                ]
            ]);
            break;

        // ===== Ekip Takibi (Endeks Okuma Şef) =====
        case 'getEkipTakibiData':
            $PersonelModel = new PersonelModel();
            $TanimlamalarModel = new \App\Model\TanimlamalarModel();
            $EkipTakibiModel = new EkipTakibiModel();

            // 1. Personelin ekip şefi olduğu aktif ekip kodunu bul
            $ekipGecmisi = $PersonelModel->getEkipGecmisi($personel_id);
            $sefEkipKoduId = null;
            foreach ($ekipGecmisi as $g) {
                if (($g->ekip_sefi_mi ?? 0) == 1 && (empty($g->bitis_tarihi) || $g->bitis_tarihi >= date('Y-m-d'))) {
                    $sefEkipKoduId = $g->ekip_kodu_id;
                    break;
                }
            }

            if (!$sefEkipKoduId) {
                response(false, null, 'Ekip şefi kaydı bulunamadı');
            }

            // 2. O ekip kodunun bölgesini bul
            $ekipKodu = $TanimlamalarModel->find($sefEkipKoduId);
            if (!$ekipKodu) {
                response(false, null, 'Ekip kodu bulunamadı');
            }
            $bolge = trim($ekipKodu->ekip_bolge ?? '');

            if (empty($bolge)) {
                response(false, null, 'Ekip kodunun bölge bilgisi tanımlı değil');
            }

            // 3. Aynı bölgedeki tüm ekip kodlarını bul
            $bolgeEkipleri = $TanimlamalarModel->getEkipKodlariByBolgeAll($bolge);

            // 4. Tarih parametreleri
            $startDate = !empty($_POST['start_date']) ? substr(trim($_POST['start_date']), 0, 10) : date('Y-m-01');
            $endDate = !empty($_POST['end_date']) ? substr(trim($_POST['end_date']), 0, 10) : date('Y-m-d');
            if ($startDate > $endDate) {
                $temp = $startDate;
                $startDate = $endDate;
                $endDate = $temp;
            }
            $isSingleDay = ($startDate === $endDate);
            $firmaId = $_SESSION['firma_id'] ?? 0;
            $ekiplerData = $EkipTakibiModel->getEkipPerformansi(
                $bolgeEkipleri,
                (int) $firmaId,
                $startDate,
                $endDate
            );

            response(true, [
                'bolge' => $bolge,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'is_single_day' => $isSingleDay,
                'ekipler' => $ekiplerData
            ]);
            break;

        case 'getDelayedReadings':
            $PersonelModel = new PersonelModel();
            $TanimlamalarModel = new \App\Model\TanimlamalarModel();
            $EkipTakibiModel = new EkipTakibiModel();

            // 1. Personelin ekip şefi olduğu aktif ekip kodunu bul
            $ekipGecmisi = $PersonelModel->getEkipGecmisi($personel_id);
            $sefEkipKoduId = null;
            foreach ($ekipGecmisi as $g) {
                if (($g->ekip_sefi_mi ?? 0) == 1 && (empty($g->bitis_tarihi) || $g->bitis_tarihi >= date('Y-m-d'))) {
                    $sefEkipKoduId = $g->ekip_kodu_id;
                    break;
                }
            }

            if (!$sefEkipKoduId) {
                response(false, null, 'Ekip şefi kaydı bulunamadı');
            }

            // 2. O ekip kodunun bölgesini bul
            $ekipKodu = $TanimlamalarModel->find($sefEkipKoduId);
            if (!$ekipKodu) {
                response(false, null, 'Ekip kodu bulunamadı');
            }
            $bolge = trim($ekipKodu->ekip_bolge ?? '');

            if (empty($bolge)) {
                response(false, null, 'Bölge bilgisi tanımlı değil');
            }

            $firmaId = $_SESSION['firma_id'] ?? 0;
            response(true, $EkipTakibiModel->getGecikenOkumalar($bolge, (int) $firmaId));
            break;

        // ===== Bordro İşlemleri =====
        case 'getBordroStats':
            $AvansModel = new AvansModel();
            $BordroModel = new BordroPersonelModel();

            $limit = $AvansModel->getAvansLimiti($personel_id);
            $bekleyenler = $AvansModel->getBekleyenAvanslar($personel_id);
            $yayinlar = (new \App\Model\BordroYayinModel())->personelListe((int) $personel->firma_id, (int) $personel_id);
            $yillikNet = 0;
            foreach ($yayinlar as $yayin) {
                if ($yayin['durum'] === 'arsiv') continue;
                if (substr($yayin['baslangic'], 0, 4) === date('Y')) $yillikNet += $yayin['banka_net_kurus'];
            }
            $talepDurumu = $AvansModel->avansTalepDurumu($personel_id);

            response(true, [
                'yearly_net' => $yillikNet / 100,
                'advance_limit' => $limit,
                'pending_requests' => count($bekleyenler),
                'avans_talep_edebilir' => $talepDurumu['izinli'],
                'avans_talep_mesaji' => $talepDurumu['mesaj']
            ]);
            break;

        // ===== Avans İşlemleri =====
        case 'getAvansTalepleri':
            $AvansModel = new AvansModel();
            $avanslar = $AvansModel->getPersonelAvanslari($personel_id);

            $data = array_map(function ($item) {
                $durum_text = 'Beklemede';
                if ($item->durum == 'onaylandi')
                    $durum_text = 'Onaylandı';
                if ($item->durum == 'reddedildi')
                    $durum_text = 'Reddedildi';
                if (stripos((string) $item->durum, 'iptal') !== false)
                    $durum_text = 'İptal';

                return [
                    'id' => $item->id,
                    'tutar' => $item->tutar,
                    'tarih' => date('d.m.Y', strtotime($item->talep_tarihi)),
                    'durum' => $item->durum,
                    'durum_text' => $durum_text,
                    'aciklama' => $item->aciklama,
                    'odeme_sekli' => $item->odeme_sekli
                ];
            }, $avanslar);

            response(true, $data);
            break;

        case 'createAvansTalebi':
            $tutar = floatval($_POST['tutar'] ?? 0);
            $odeme_sekli = $_POST['odeme_sekli'] ?? 'tek';
            $aciklama = $_POST['aciklama'] ?? '';

            $AvansModel = new AvansModel();

            $talepDurumu = $AvansModel->avansTalepDurumu($personel_id);
            if (!$talepDurumu['izinli']) {
                response(false, null, $talepDurumu['mesaj']);
                break;
            }

            $limit = $AvansModel->getAvansLimiti($personel_id);
            if ($tutar > $limit) {
                response(false, null, 'Talep edilen tutar avans limitinizi (' . number_format($limit, 2, ',', '.') . ' TL) aşamaz.');
                break;
            }

            $AvansModel->saveWithAttr([
                'personel_id' => $personel_id,
                'tutar' => $tutar,
                'odeme_sekli' => $odeme_sekli,
                'aciklama' => $aciklama,
                'durum' => 'beklemede',
                'kayit_yapan' => $personel_id,
                'talep_tarihi' => date('Y-m-d H:i:s')
            ]);
            $newId = $AvansModel->getDb()->lastInsertId();
            (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'Avans Talebi Oluşturma', number_format($tutar, 2, ',', '.') . ' TL avans talebi oluşturuldu (PWA)', (int) $newId);

            $erkenYanitGonderildi = responseEarly(true, null, 'Avans talebiniz başarıyla oluşturuldu');

            // Bildirim ve Mail Gönderimi
            try {
                $logFile = dirname(dirname(__DIR__)) . '/debug_bildirim.log';
                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Avans talebi süreci başladı. Personel ID: $personel_id\n", FILE_APPEND);

                $UserModel = new UserModel();
                $PersonelModel = new PersonelModel();
                $talep_eden = $PersonelModel->find($personel_id);
                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Talep eden: " . ($talep_eden->adi_soyadi ?? 'Bulunamadı') . "\n", FILE_APPEND);

                // 1. Uygulama İçi Bildirimler (Email bağımsız)
                $bildirimKullanicilari = $UserModel->getInAppBildirimKullanicilari('avans');
                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Bildirim gidecek kullanıcı sayısı: " . count($bildirimKullanicilari) . "\n", FILE_APPEND);

                foreach ($bildirimKullanicilari as $kullanici) {
                    try {
                        $BildirimModel = new BildirimModel();
                        $res = $BildirimModel->createNotification(
                            $kullanici->id,
                            'Yeni Avans Talebi',
                            ($talep_eden->adi_soyadi ?? 'Personel') . ' ' . number_format($tutar, 2, ',', '.') . ' TL avans talep etti.',
                            'index.php?p=talepler/list&tab=avans&id=' . $newId,
                            'bx-money',
                            'success',
                            \App\Model\UserNotificationPreferenceModel::TYPE_ADVANCE_REQUEST
                        );
                        file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Bildirim oluşturuldu. Kullanıcı: {$kullanici->id}, Sonuç: $res\n", FILE_APPEND);

                        // Push Bildirim
                        try {
                            $pushService = new PushNotificationService();
                            $pushService->sendToUser($kullanici->id, [
                                'title' => '💰 Yeni Avans Talebi',
                                'body' => ($talep_eden->adi_soyadi ?? 'Personel') . ' ' . number_format($tutar, 2, ',', '.') . ' TL avans talep etti.',
                                'url' => \App\Helper\MobileSpa::url('/talepler')
                            ], false, \App\Model\UserNotificationPreferenceModel::TYPE_ADVANCE_REQUEST);
                        } catch (Exception $e) {
                            file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Push bildirim hatası: " . $e->getMessage() . "\n", FILE_APPEND);
                        }
                    } catch (Exception $e) {
                        file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Bildirim oluşturma hatası: " . $e->getMessage() . "\n", FILE_APPEND);
                    }
                }

                // 2. Mail Gönderimi (Sadece email adresi olanlara)
                $mailKullanicilari = $UserModel->getMailBildirimKullanicilari('avans');
                foreach ($mailKullanicilari as $kullanici) {
                    try {
                        $mail_content = "
                            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                                <h2 style='color: #5b73e8;'>Yeni Avans Talebi</h2>
                                <p><strong>" . ($talep_eden->adi_soyadi ?? 'Personel') . "</strong> tarafından <strong>" . number_format($tutar, 2, ',', '.') . " TL</strong> tutarında avans talebi oluşturuldu.</p>
                                <p>Talebi incelemek için sisteme giriş yapabilirsiniz.</p>
                            </div>
                        ";

                        $MailGonderService->gonder(
                            [$kullanici->email_adresi],
                            'Yeni Avans Talebi - ' . ($talep_eden->adi_soyadi ?? 'Personel'),
                            $mail_content
                        );
                    } catch (Exception $e) {
                        error_log('Avans mail gönderme hatası: ' . $e->getMessage());
                    }
                }
            } catch (Exception $e) {
                error_log('Avans bildirim süreci hatası: ' . $e->getMessage());
            }

            if ($erkenYanitGonderildi) {
                \App\Service\TalepAiOnAnalizService::sessizTetikle('avans', (int) $newId);
                exit;
            }
            response(true, null, 'Avans talebiniz başarıyla oluşturuldu');
            break;

        case 'updateAvansTalebi':
            $id = $_POST['id'] ?? 0;
            $tutar = floatval($_POST['tutar'] ?? 0);
            $odeme_sekli = $_POST['odeme_sekli'] ?? 'tek';
            $aciklama = $_POST['aciklama'] ?? '';

            $AvansModel = new AvansModel();
            $avans = $AvansModel->find($id);

            if ($avans && $avans->personel_id == $personel_id && $avans->durum == 'beklemede') {
                $talepDurumu = $AvansModel->avansTalepDurumu($personel_id);
                if (!$talepDurumu['izinli']) {
                    response(false, null, $talepDurumu['mesaj']);
                    break;
                }

                $limit = $AvansModel->getAvansLimiti($personel_id);
                $available_limit = $limit + floatval($avans->tutar);
                if ($tutar > $available_limit) {
                    response(false, null, 'Talep edilen tutar avans limitinizi (' . number_format($available_limit, 2, ',', '.') . ' TL) aşamaz.');
                    break;
                }

                $AvansModel->saveWithAttr([
                    'id' => $id,
                    'tutar' => $tutar,
                    'odeme_sekli' => $odeme_sekli,
                    'aciklama' => $aciklama
                ]);
                (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'Avans Talebi Güncelleme', number_format($tutar, 2, ',', '.') . ' TL olarak güncellendi (PWA)', (int) $id);
                response(true, null, 'Avans talebiniz güncellendi');
            } else {
                response(false, null, 'İşlem yapılamaz');
            }
            break;

        case 'deleteAvansTalebi':
            $id = $_POST['id'] ?? 0;
            $AvansModel = new AvansModel();
            $avans = $AvansModel->find($id);

            if ($avans && $avans->personel_id == $personel_id && $avans->durum == 'beklemede') {
                $yeni_aciklama = $avans->aciklama . ' (Personel tarafından iptal edildi)';
                $AvansModel->saveWithAttr([
                    'id' => $id,
                    'durum' => 'iptal edildi',
                    'aciklama' => trim($yeni_aciklama)
                ]);
                (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'Avans Talebi İptal', 'Avans talebi personel tarafından iptal edildi (PWA)', (int) $id);
                response(true, null, 'Avans talebi iptal edildi');
            } else {
                response(false, null, 'İşlem yapılamaz');
            }
            break;

        // ===== İzin İşlemleri =====
        case 'getIzinTurleri':
            $IzinModel = new PersonelIzinleriModel();
            $medeniDurum = $personel->medeni_durum ?? null;
            $izinTurleri = $IzinModel->getPersonnelVisibleLeaveTypes((int) $_SESSION['firma_id'], $medeniDurum);

            $data = array_map(function ($item) use ($IzinModel) {
                return [
                    'id' => $item->id, // ID'yi value olarak kullanacağız
                    'tur_adi' => $item->tur_adi,
                    'renk' => $item->renk ?? 'bg-primary/10 text-primary',
                    'ikon' => $item->ikon ?? 'event',
                    'aciklama' => $item->aciklama,
                    'kisa_kod' => $item->kisa_kod,
                    'ucretli_mi' => (int) ($item->ucretli_mi ?? 0),
                    'is_yillik' => $IzinModel->isAnnualLeaveType($item),
                    'is_hastalik' => $IzinModel->isSickLeaveType($item),
                    'is_babalik' => $IzinModel->isPaternityLeaveType($item),
                    'is_evlilik' => $IzinModel->isMarriageLeaveType($item),
                    'is_saatlik' => $IzinModel->isHourlyLeaveType($item)
                ];
            }, $izinTurleri);

            response(true, $data);
            break;

        case 'getIzinStats':
            $IzinModel = new PersonelIzinleriModel();
            $entitlement = $IzinModel->calculateLeaveEntitlement($personel_id);
            $izinler = $IzinModel->getPersonelIzinleri($personel_id);

            $bekleyen = 0;
            $kullanimlar = [];
            foreach ($izinler as $izin) {
                $durum = mb_strtolower($izin->onay_durumu ?? '', 'UTF-8');
                if ($durum == 'beklemede') {
                    $bekleyen++;
                }

                $etkiler = isset($izin->yillik_izne_etki) && ($izin->yillik_izne_etki == 'Dus' || $izin->yillik_izne_etki == 1);
                $yillik = stripos($izin->izin_tipi_adi ?? '', 'Yıllık') !== false || stripos($izin->izin_tipi_adi ?? '', 'Yillik') !== false;
                $onayli = ($durum == 'onaylandi' || $durum == 'onaylandı' || $durum == 'kabuledildi');
                if ($onayli && $etkiler && $yillik && !empty($izin->baslangic_tarihi)) {
                    $kullanimlar[] = [
                        'id' => $izin->id,
                        'izin_tipi_adi' => $izin->izin_tipi_adi ?? 'Yıllık İzin',
                        'baslangic' => date('d.m.Y', strtotime($izin->baslangic_tarihi)),
                        'bitis' => date('d.m.Y', strtotime($izin->bitis_tarihi)),
                        'toplam_gun' => $izin->toplam_gun
                    ];
                }
            }

            response(true, [
                'kalan_izin' => $entitlement['kalan_izin'],
                'toplam_hakedis' => $entitlement['toplam_hakedis'],
                'kullanilan_izin' => $entitlement['kullanilan_izin'],
                'detay' => $entitlement['detay'],
                'kullanimlar' => $kullanimlar,
                'hastalik_izni' => 0,
                'bekleyen' => $bekleyen
            ]);
            break;

        case 'getIzinler':
            $IzinModel = new PersonelIzinleriModel();
            $izinler = $IzinModel->getPersonelIzinleri($personel_id);

            $data = array_map(function ($item) {
                // Onay durumu kontrolü
                $main_durum = mb_strtolower($item->onay_durumu ?? '', 'UTF-8');
                $cancel_target = mb_strtolower('İptal Edildi', 'UTF-8');

                if ($main_durum === 'iptal edildi' || $main_durum === $cancel_target) {
                    $durum_raw = 'İptal Edildi';
                } else {
                    $durum_raw = $item->onay_durumu_text ?? $item->onay_durumu ?? 'beklemede';
                }

                $durum = mb_strtolower($durum_raw, 'UTF-8');
                $durum_text = mb_convert_case($durum, MB_CASE_TITLE, "UTF-8");

                if ($durum == 'beklemede')
                    $durum_text = 'Beklemede';
                if ($durum == 'onaylandi' || $durum == 'onaylandı') {
                    $durum = 'onaylandi'; // Normalize status for frontend
                    $durum_text = 'Onaylandı';
                }
                if ($durum == 'reddedildi')
                    $durum_text = 'Reddedildi';
                if ($durum == 'iptal edildi' || $durum == $cancel_target) {
                    $durum = 'iptal_edildi'; // Normalize status
                    $durum_text = 'İptal Edildi';
                }

                $izin_tipi_text = $item->izin_tipi_adi ?? 'İzin Türü Belirtilmemiş';
                $renk = 'bg-primary/10 text-primary';
                $ikon = 'event';

                // Red nedenini bul
                $red_nedeni = null;
                if ($durum == 'reddedildi' && !empty($item->onaylar)) {
                    $son_onay = end($item->onaylar);
                    if ($son_onay && $son_onay->durum == 'Reddedildi') {
                        $red_nedeni = $son_onay->aciklama;
                    }
                }

                // Onay detaylarını bul
                $onay_detay = [
                    'aciklama' => null,
                    'onaylayan' => null,
                    'tarih' => null
                ];
                
                if (!empty($item->onaylar)) {
                    $son_onay = end($item->onaylar);
                    if ($son_onay) {
                        $onay_detay['aciklama'] = $son_onay->aciklama;
                        $onay_detay['onaylayan'] = $son_onay->adi;
                        $onay_detay['tarih'] = !empty($son_onay->tarih) ? date('d.m.Y H:i', strtotime($son_onay->tarih)) : null;
                    }
                }

                $surec = [[
                    'tip' => 'talep',
                    'baslik' => 'Talep oluşturuldu',
                    'kisi' => null,
                    'tarih' => !empty($item->olusturma_tarihi) ? date('d.m.Y H:i', strtotime($item->olusturma_tarihi)) : null,
                    'aciklama' => (!empty($item->talep_baslangic_tarihi) && !empty($item->talep_bitis_tarihi))
                        ? date('d.m.Y', strtotime($item->talep_baslangic_tarihi)) . ' - ' . date('d.m.Y', strtotime($item->talep_bitis_tarihi)) . ' (' . (float) $item->talep_gun . ' gün) talep edildi'
                        : null
                ]];
                foreach (($item->onaylar ?? []) as $onay) {
                    $onayDurum = mb_strtolower(trim((string) $onay->durum), 'UTF-8');
                    if (strpos($onayDurum, 'kısmi') !== false || strpos($onayDurum, 'kismi') !== false) {
                        $tip = 'kismi';
                    } elseif ($onayDurum === 'onaylandı' || $onayDurum === 'onaylandi') {
                        $tip = 'onay';
                    } elseif ($onayDurum === 'reddedildi') {
                        $tip = 'red';
                    } elseif ($onayDurum === 'iptal edildi') {
                        $tip = 'iptal';
                    } else {
                        $tip = 'bekliyor';
                    }
                    $surec[] = [
                        'tip' => $tip,
                        'baslik' => trim((string) $onay->durum) !== '' ? trim((string) $onay->durum) : 'İşlem yapıldı',
                        'kisi' => $onay->adi,
                        'tarih' => !empty($onay->tarih) ? date('d.m.Y H:i', strtotime($onay->tarih)) : null,
                        'aciklama' => $onay->aciklama
                    ];
                }

                return [
                    'id' => $item->id,
                    'surec' => $surec,
                    'izin_tipi' => $item->izin_tipi_id,
                    'izin_tipi_text' => $izin_tipi_text,
                    'baslangic' => date('d.m.Y', strtotime($item->baslangic_tarihi)),
                    'bitis' => date('d.m.Y', strtotime($item->bitis_tarihi)),
                    'toplam_gun' => $item->toplam_gun,
                    'baslangic_saati' => !empty($item->baslangic_saati) ? substr($item->baslangic_saati, 0, 5) : null,
                    'izin_saati' => $item->izin_saati !== null ? (float) $item->izin_saati : null,
                    'talep_baslangic' => !empty($item->talep_baslangic_tarihi) ? date('d.m.Y', strtotime($item->talep_baslangic_tarihi)) : null,
                    'talep_bitis' => !empty($item->talep_bitis_tarihi) ? date('d.m.Y', strtotime($item->talep_bitis_tarihi)) : null,
                    'talep_gun' => isset($item->talep_gun) ? $item->talep_gun : null,
                    'talep_tarihi' => date('d.m.Y', strtotime($item->olusturma_tarihi)),
                    'durum' => $durum,
                    'durum_text' => $durum_text,
                    'aciklama' => $item->aciklama,
                    'onay_aciklama' => $onay_detay['aciklama'],
                    'onaylayan' => $onay_detay['onaylayan'],
                    'onay_tarihi' => $onay_detay['tarih'],
                    'red_nedeni' => $red_nedeni,
                    'renk' => $renk,
                    'ikon' => $ikon
                ];
            }, $izinler);

            response(true, $data);
            break;

        case 'getIzinlerByYear':
            $IzinModel = new PersonelIzinleriModel();
            $PersonelModel = new PersonelModel();

            // Get personnel info to calculate year ranges
            $personel = $PersonelModel->find($personel_id);
            if (!$personel || empty($personel->ise_giris_tarihi)) {
                response(true, []);
                break;
            }

            // Get approved leave records
            $izinler = $IzinModel->getPersonelIzinleri($personel_id);

            // Debug log
            $logFile = dirname(dirname(__DIR__)) . '/debug_izin_year.log';
            file_put_contents($logFile, "Total izinler: " . count($izinler) . "\n", FILE_APPEND);

            // Filter only approved and leaves that affect annual leave balance
            $approvedIzinler = array_filter($izinler, function ($izin) use ($logFile) {
                $durum = mb_strtolower($izin->onay_durumu ?? '', 'UTF-8');
                $affectsBalance = isset($izin->yillik_izne_etki) && ($izin->yillik_izne_etki == 'Dus' || $izin->yillik_izne_etki == 1);

                // Only include annual leave types (Yıllık İzin) - exclude other types like maternity/paternity leave
                $isAnnualLeave = stripos($izin->izin_tipi_adi ?? '', 'Yıllık') !== false ||
                    stripos($izin->izin_tipi_adi ?? '', 'Yillik') !== false;

                file_put_contents($logFile, "Izin ID: {$izin->id}, Tip: {$izin->izin_tipi_adi}, Durum: {$durum}, yillik_izne_etki: " . ($izin->yillik_izne_etki ?? 'NULL') . ", isAnnualLeave: " . ($isAnnualLeave ? 'YES' : 'NO') . "\n", FILE_APPEND);

                return ($durum == 'onaylandi' || $durum == 'onaylandı' || $durum == 'kabuledildi') && $affectsBalance && $isAnnualLeave;
            });

            file_put_contents($logFile, "Approved izinler: " . count($approvedIzinler) . "\n", FILE_APPEND);

            // Group by work anniversary year
            $giris = new DateTime($personel->ise_giris_tarihi);
            $bugun = new DateTime();
            $yearGroups = [];

            foreach ($approvedIzinler as $izin) {
                if (empty($izin->baslangic_tarihi))
                    continue;

                $izinDate = new DateTime($izin->baslangic_tarihi);

                // Calculate which work year this leave belongs to
                $yilFarki = $giris->diff($izinDate)->y;
                $workYear = $yilFarki + 1; // Year 1-based

                if ($workYear < 1)
                    continue; // Skip leaves before work start

                if (!isset($yearGroups[$workYear])) {
                    $yearGroups[$workYear] = [];
                }

                $yearGroups[$workYear][] = [
                    'id' => $izin->id,
                    'izin_tipi_adi' => $izin->izin_tipi_adi ?? 'Yıllık İzin',
                    'baslangic' => date('d.m.Y', strtotime($izin->baslangic_tarihi)),
                    'bitis' => date('d.m.Y', strtotime($izin->bitis_tarihi)),
                    'toplam_gun' => $izin->toplam_gun
                ];
            }

            file_put_contents($logFile, "Year groups: " . json_encode($yearGroups) . "\n", FILE_APPEND);

            // Also add all approved leaves under 'all' key for frontend to use
            $allLeaves = [];
            foreach ($approvedIzinler as $izin) {
                if (!empty($izin->baslangic_tarihi)) {
                    $allLeaves[] = [
                        'id' => $izin->id,
                        'izin_tipi_adi' => $izin->izin_tipi_adi ?? 'Yıllık İzin',
                        'baslangic' => date('d.m.Y', strtotime($izin->baslangic_tarihi)),
                        'bitis' => date('d.m.Y', strtotime($izin->bitis_tarihi)),
                        'toplam_gun' => $izin->toplam_gun
                    ];
                }
            }
            $yearGroups['all'] = $allLeaves;

            response(true, $yearGroups);
            break;

        case 'createIzinTalebi':
            $izin_tipi = $_POST['izin_tipi'] ?? '';
            $baslangic = $_POST['baslangic_tarihi'] ?? '';
            $bitis = $_POST['bitis_tarihi'] ?? '';
            $baslangic_saati = trim((string) ($_POST['baslangic_saati'] ?? ''));
            $izin_saati = str_replace(',', '.', trim((string) ($_POST['izin_saati'] ?? '')));

            // Güvenlik: Açıklama alanını temizle (XSS/Script koruması)
            $aciklama = $_POST['aciklama'] ?? '';
            $aciklama = strip_tags($aciklama);
            $aciklama = htmlspecialchars($aciklama, ENT_QUOTES, 'UTF-8');

            if (empty($izin_tipi)) {
                response(false, null, 'Lütfen izin türünü seçiniz.');
            }

            if (empty($baslangic) || (empty($bitis) && $baslangic_saati === '')) {
                response(false, null, 'Lütfen tarihleri seçiniz.');
            }

            $IzinModel = new PersonelIzinleriModel();

            $izinTuru = $IzinModel->getPersonnelVisibleLeaveType($izin_tipi, (int) $_SESSION['firma_id']);
            if (!$izinTuru) {
                response(false, null, 'Geçerli bir izin türü seçiniz.');
            }

            $hastalikMi = $IzinModel->isSickLeaveType($izinTuru);
            $raporUzanti = '';
            if ($hastalikMi) {
                $raporDosya = $_FILES['rapor_belgesi'] ?? null;
                if (!$raporDosya || (int) ($raporDosya['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $raporDosya['tmp_name'])) {
                    response(false, null, 'Hastalık izni için rapor belgesi yüklemeniz zorunludur.');
                }
                if ((int) $raporDosya['size'] <= 0 || (int) $raporDosya['size'] > 5 * 1024 * 1024) {
                    response(false, null, 'Rapor belgesi en fazla 5 MB olabilir.');
                }
                $raporFinfo = finfo_open(FILEINFO_MIME_TYPE);
                $raporMime = (string) finfo_file($raporFinfo, $raporDosya['tmp_name']);
                finfo_close($raporFinfo);
                $raporUzantilar = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
                if (!isset($raporUzantilar[$raporMime])) {
                    response(false, null, 'Rapor belgesi JPG, PNG veya PDF olmalıdır.');
                }
                $raporUzanti = $raporUzantilar[$raporMime];
            }

            $saatlikMi = $IzinModel->isHourlyLeaveType($izinTuru);
            if ($saatlikMi) {
                if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $baslangic_saati)) {
                    response(false, null, 'Lütfen izin başlangıç saatini seçiniz.');
                }
                if (!is_numeric($izin_saati) || (float) $izin_saati < 0.5 || (float) $izin_saati > 8) {
                    response(false, null, 'İzin süresi 0,5 ile 8 saat arasında olmalıdır.');
                }
                $izin_saati = round(((float) $izin_saati) * 2) / 2;
                [$sa, $dk] = array_map('intval', explode(':', $baslangic_saati));
                if ($sa * 60 + $dk + $izin_saati * 60 > 24 * 60) {
                    response(false, null, 'Saatlik izin gün sonunu aşamaz.');
                }
                $bitis = $baslangic;
            } elseif (empty($bitis)) {
                response(false, null, 'Lütfen tarihleri seçiniz.');
            }

            $entitlement = $IzinModel->calculateLeaveEntitlement($personel_id);
            if ($IzinModel->isEntitlementRequiredLeaveType($izinTuru) && (float) $entitlement['kalan_izin'] <= 0) {
                response(false, null, 'İzin hakedişiniz bulunmadığı için ücretli veya yıllık izin talep edemezsiniz. Lütfen mazeret izni seçerek talepte bulunun.');
            }

            if ($IzinModel->isExcuseLeaveType($izinTuru) && trim(htmlspecialchars_decode($aciklama, ENT_QUOTES)) === '') {
                response(false, null, 'Mazeret izni için açıklama girmeniz zorunludur.');
            }

            $normMedeni = mb_strtolower(trim((string) ($personel->medeni_durum ?? '')), 'UTF-8');
            if ($normMedeni === 'bekar' && $IzinModel->isPaternityLeaveType($izinTuru)) {
                response(false, null, 'Bekar personeller babalık izni talebinde bulunamaz.');
            }
            if ($normMedeni === 'evli' && $IzinModel->isMarriageLeaveType($izinTuru)) {
                response(false, null, 'Evli personeller evlilik izni talebinde bulunamaz.');
            }

            // Çakışma Kontrolü
            // Seçilen tarih aralığında (başlangıç ve bitiş dahil) başka bir izin var mı?
            // Durumu 'beklemede', 'onaylandi' veya 'onaylandı' olanları kontrol et.
            $cakismaSayisi = $saatlikMi
                ? $IzinModel->countLeaveConflicts((int) $personel_id, $baslangic, $bitis, $baslangic_saati, (float) $izin_saati)
                : $IzinModel->countLeaveConflicts((int) $personel_id, $baslangic, $bitis);

            if ($cakismaSayisi > 0) {
                response(false, null, $saatlikMi
                    ? 'Seçilen gün ve saat aralığında bekleyen veya onaylanmış başka bir izin talebiniz bulunmaktadır. Lütfen saatleri kontrol ediniz.'
                    : 'Seçilen tarih aralığında bekleyen veya onaylanmış başka bir izin talebiniz bulunmaktadır. Lütfen tarihleri kontrol ediniz.');
            }

            // Gün sayısını hesapla
            $diff = strtotime($bitis) - strtotime($baslangic);
            $toplam_gun = $saatlikMi ? 0 : round($diff / (60 * 60 * 24)) + 1;

            // Tek yıllık izin talebi en fazla 20 gün olabilir.
            if ($IzinModel->isAnnualLeaveType($izinTuru) && $toplam_gun > 20) {
                response(false, null, 'Yıllık izin talepleri en fazla 20 gün olabilir.');
            }

            // $IzinModel zaten yukarıda tanımlandı

            $izinKaydi = [
                'personel_id' => $personel_id,
                'izin_tipi_id' => $izin_tipi,
                'baslangic_tarihi' => $baslangic,
                'bitis_tarihi' => $bitis,
                'toplam_gun' => $toplam_gun,
                'talep_baslangic_tarihi' => $baslangic,
                'talep_bitis_tarihi' => $bitis,
                'talep_gun' => $toplam_gun,
                'aciklama' => $aciklama,
                'olusturma_tarihi' => date('Y-m-d H:i:s')
            ];
            if ($hastalikMi) {
                $raporKlasor = dirname(dirname(__DIR__)) . '/uploads/izin_raporlari/';
                if (!is_dir($raporKlasor) && !mkdir($raporKlasor, 0755, true) && !is_dir($raporKlasor)) {
                    error_log('Izin rapor klasoru olusturulamadi: ' . $raporKlasor);
                    response(false, null, 'Rapor belgesi kaydedilemedi.');
                }
                $raporDosyaAdi = 'rapor_' . (int) $personel_id . '_' . bin2hex(random_bytes(8)) . '.' . $raporUzanti;
                if (!move_uploaded_file($raporDosya['tmp_name'], $raporKlasor . $raporDosyaAdi)) {
                    error_log('Izin rapor dosyasi tasinamadi: ' . $raporDosyaAdi);
                    response(false, null, 'Rapor belgesi kaydedilemedi.');
                }
                $izinKaydi['rapor_belgesi_yolu'] = 'uploads/izin_raporlari/' . $raporDosyaAdi;
            }
            if ($saatlikMi) {
                $izinKaydi['baslangic_saati'] = $baslangic_saati . ':00';
                $izinKaydi['izin_saati'] = $izin_saati;
                $izinKaydi['talep_baslangic_saati'] = $baslangic_saati . ':00';
                $izinKaydi['talep_izin_saati'] = $izin_saati;
                $izinKaydi['yillik_izne_etki'] = 0;
            }
            $IzinModel->saveWithAttr($izinKaydi);
            $newId = $IzinModel->getDb()->lastInsertId();
            (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'İzin Talebi Oluşturma', 'İzin talebi oluşturuldu (PWA)', (int) $newId);

            $erkenYanitGonderildi = responseEarly(true, null, 'İzin talebiniz başarıyla oluşturuldu');

            // İzin onayı yapacak personeli getir ve mail gönder
            // İzin onayı yapacak personeli getir ve bildirim/mail gönder
            try {
                $logFile = dirname(dirname(__DIR__)) . '/debug_bildirim.log';
                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "İzin talebi süreci başladı. Personel ID: $personel_id\n", FILE_APPEND);

                $UserModel = new UserModel();
                $PersonelModel = new PersonelModel();
                $talep_eden = $PersonelModel->find($personel_id);

                // İzin türü adını belirle
                $izin_tipi_text = $izin_tipi;
                $izin_tipleri = [
                    'yillik' => 'Yıllık İzin',
                    'mazeret' => 'Mazeret İzni',
                    'hastalik' => 'Hastalık İzni',
                    'dogum' => 'Doğum / Babalık İzni',
                    'ucretsiz' => 'Ücretsiz İzin'
                ];

                if (isset($izin_tipleri[$izin_tipi])) {
                    $izin_tipi_text = $izin_tipleri[$izin_tipi];
                } elseif (is_numeric($izin_tipi)) {
                    $TanimlamalarModel = new App\Model\TanimlamalarModel();
                    $tur = $TanimlamalarModel->find($izin_tipi);
                    if ($tur) {
                        $izin_tipi_text = $tur->tur_adi;
                    }
                }
                if ($saatlikMi) {
                    $izin_tipi_text .= ' (' . $baslangic_saati . ' - ' . rtrim(rtrim(number_format((float) $izin_saati, 1, ',', ''), '0'), ',') . ' saat)';
                }

                // 1. Uygulama İçi Bildirimler
                // Hem onaylayacak kişiye hem de bildirimleri açık olan yöneticilere gönder
                $bildirimKullanicilari = $UserModel->getInAppBildirimKullanicilari('izin');
                $izin_onayi_yapacak_personel = $UserModel->getIzinOnayPersonel();

                $recipients = [];
                if ($izin_onayi_yapacak_personel && $UserModel->hasUserPermission($izin_onayi_yapacak_personel, 'izin_talepleri')) {
                    $recipients[$izin_onayi_yapacak_personel->id] = $izin_onayi_yapacak_personel;
                }
                foreach ($bildirimKullanicilari as $k) {
                    $recipients[$k->id] = $k;
                }

                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Bildirim gidecek kullanıcı sayısı: " . count($recipients) . "\n", FILE_APPEND);
                foreach ($recipients as $kullanici) {
                    try {
                        $BildirimModel = new BildirimModel();
                        $res = $BildirimModel->createNotification(
                            $kullanici->id,
                            'Yeni İzin Talebi',
                            ($talep_eden->adi_soyadi ?? 'Personel') . ' ' . $izin_tipi_text . ' talep etti.',
                            'index.php?p=talepler/list&tab=izin&id=' . $newId,
                            'calendar',
                            'warning',
                            \App\Model\UserNotificationPreferenceModel::TYPE_LEAVE_REQUEST
                        );
                        file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "İzin bildirimi oluşturuldu. Kullanıcı: {$kullanici->id}, Sonuç: $res\n", FILE_APPEND);

                        // Push Bildirim
                        try {
                            $pushService = new PushNotificationService();
                            $pushService->sendToUser($kullanici->id, [
                                'title' => '📅 Yeni İzin Talebi',
                                'body' => ($talep_eden->adi_soyadi ?? 'Personel') . ' ' . $izin_tipi_text . ' talep etti.',
                                'url' => \App\Helper\MobileSpa::url('/talepler')
                            ], true, \App\Model\UserNotificationPreferenceModel::TYPE_LEAVE_REQUEST);
                        } catch (Exception $e) {
                            file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Push bildirim hatası: " . $e->getMessage() . "\n", FILE_APPEND);
                        }
                    } catch (Exception $e) {
                        file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "İzin bildirim hatası: " . $e->getMessage() . "\n", FILE_APPEND);
                    }
                }

                // 2. Mail Gönderimi (Toplu BCC gönderimi ile SMTP bağlantı sayısını azaltıyoruz)
                $mailKullanicilari = $UserModel->getMailBildirimKullanicilari('izin');
                $emails = [];
                
                if ($izin_onayi_yapacak_personel && !empty($izin_onayi_yapacak_personel->email_adresi) && $UserModel->hasUserPermission($izin_onayi_yapacak_personel, 'izin_talepleri')) {
                    $emails[] = trim($izin_onayi_yapacak_personel->email_adresi);
                }
                
                foreach ($mailKullanicilari as $kullanici) {
                    if (!empty($kullanici->email_adresi)) {
                        $emails[] = trim($kullanici->email_adresi);
                    }
                }
                
                $emails = array_unique($emails);

                if (!empty($emails)) {
                    try {
                        $mail_template_path = dirname(__DIR__) . '/mail-template/izin_onay.php';
                        if (file_exists($mail_template_path)) {
                            $mail_content = file_get_contents($mail_template_path);
                            // İlk kullanıcı adını örnek olarak şablona koyalım (BCC olduğu için hepsi kendi adını göremez ama şablon bozulmaz)
                            $ornek_kullanici = $izin_onayi_yapacak_personel ? ($izin_onayi_yapacak_personel->adi_soyadi ?? 'Yetkili') : 'Yetkili';
                            
                            $replacements = [
                                '{{ONAYLAYAN_AD_SOYAD}}' => $ornek_kullanici,
                                '{{TALEP_EDEN_AD_SOYAD}}' => $talep_eden->adi_soyadi ?? 'Personel',
                                '{{IZIN_TURU}}' => $izin_tipi_text,
                                '{{BASLANGIC_TARIHI}}' => date('d.m.Y', strtotime($baslangic)),
                                '{{BITIS_TARIHI}}' => date('d.m.Y', strtotime($bitis)),
                                '{{ACIKLAMA}}' => !empty($aciklama) ? nl2br(htmlspecialchars($aciklama)) : 'Açıklama belirtilmemiş',
                                '{{ONAY_LINKI}}' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/views/personel/',
                                '{{YIL}}' => date('Y')
                            ];
                            $mail_content = str_replace(array_keys($replacements), array_values($replacements), $mail_content);
                            
                            $MailGonderService->gonder(
                                $emails,
                                'Yeni İzin Talebi - ' . ($talep_eden->adi_soyadi ?? 'Personel'),
                                $mail_content
                            );
                        }
                    } catch (Exception $e) {
                        error_log('İzin talebi toplu mail gönderme hatası: ' . $e->getMessage());
                    }
                }
            } catch (Exception $e) {
                error_log('İzin bildirim süreci hatası: ' . $e->getMessage());
            }

            if ($erkenYanitGonderildi) {
                \App\Service\TalepAiOnAnalizService::sessizTetikle('izin', (int) $newId);
                exit;
            }
            response(true, null, 'İzin talebiniz başarıyla oluşturuldu');

            break;

        case 'cancelIzinTalebi':
            $id = $_POST['id'] ?? 0;
            $IzinModel = new PersonelIzinleriModel();
            $izin = $IzinModel->find($id);

            // Onay durumu kontrolünü esnet (büyük/küçük harf duyarsız)
            $durum = mb_strtolower($izin->onay_durumu ?? '', 'UTF-8');

            if ($izin && $izin->personel_id == $personel_id && $durum == 'beklemede') {
                $yeni_aciklama = $izin->aciklama . ' (Personel tarafından iptal edildi)';
                $IzinModel->saveWithAttr(
                    [
                        'id' => $id,
                        'onay_durumu' => 'iptal edildi',
                        'aciklama' => trim($yeni_aciklama)
                    ]
                );
                
                // İptal durumunu onay_onaylari tablosuna da ekle
                $IzinModel->getDb()->prepare("
                    INSERT INTO izin_onaylari (izin_id, onaylayan_id, onay_durumu, onay_tarihi, aciklama, seviye_no)
                    VALUES (?, ?, 'İptal Edildi', NOW(), 'Personel tarafından iptal edildi', 1)
                ")->execute([$id, $personel_id]);
                (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'İzin Talebi İptal', 'İzin talebi personel tarafından iptal edildi (PWA)', (int) $id);

                response(true, null, 'İzin talebi iptal edildi');
            } else {
                // Debug için detaylı hata mesajı (geliştirme aşamasında)
                // $msg = "İzin: " . ($izin ? 'Var' : 'Yok') . ", PID: " . ($izin->personel_id ?? 'Yok') . " vs $personel_id, Durum: " . ($izin->onay_durumu ?? 'Yok');
                response(false, null, 'İşlem yapılamaz. İzin durumu uygun değil veya yetkiniz yok.');
            }
            break;

        // ===== Talep İşlemleri =====
        case 'getTalepStats':
            $TalepModel = new App\Model\TalepModel();
            $stats = $TalepModel->getStats($personel_id);
            response(true, $stats);
            break;

        case 'getTalepler':
            $TalepModel = new App\Model\TalepModel();
            $talepler = $TalepModel->getPersonelTalepleri($personel_id);

            // Format data for frontend
            $data = array_map(function ($item) {
                $kategori_map = [
                    'ariza' => 'Arıza',
                    'oneri' => 'Öneri',
                    'sikayet' => 'Şikayet',
                    'istek' => 'İstek',
                    'diger' => 'Diğer'
                ];

                $durum_map = [
                    'beklemede' => 'Beklemede',
                    'devam' => 'İnceleniyor',
                    'cozuldu' => 'Çözüldü'
                ];

                $oncelik_map = [
                    'dusuk' => 'Düşük',
                    'orta' => 'Orta',
                    'yuksek' => 'Yüksek'
                ];

                return [
                    'id' => $item->id,
                    'ref_no' => $item->ref_no,
                    'baslik' => $item->baslik ?: $kategori_map[$item->kategori] ?? 'Talep',
                    'kategori' => $item->kategori,
                    'kategori_text' => $kategori_map[$item->kategori] ?? $item->kategori,
                    'konum' => $item->konum,
                    'oncelik' => $item->oncelik,
                    'oncelik_text' => $oncelik_map[$item->oncelik] ?? $item->oncelik,
                    'durum' => $item->durum,
                    'durum_text' => $durum_map[$item->durum] ?? $item->durum,
                    'tarih' => date('d.m.Y H:i', strtotime($item->olusturma_tarihi)),
                    'aciklama' => $item->aciklama,
                    'cozum_aciklama' => $item->cozum_aciklama,
                    'foto' => $item->foto,
                    'latitude' => $item->latitude,
                    'longitude' => $item->longitude,
                    'cozum_tarihi' => $item->cozum_tarihi ? date('d.m.Y H:i', strtotime($item->cozum_tarihi)) : null
                ];
            }, $talepler);

            response(true, $data);
            break;

        case 'createTalepBildirimi':
            $TalepModel = new App\Model\TalepModel();

            $konum = $_POST['konum'] ?? '';
            $kategori = $_POST['kategori'] ?? '';
            $oncelik = $_POST['oncelik'] ?? 'orta';
            $aciklama = $_POST['aciklama'] ?? '';
            $latitude = $_POST['latitude'] ?? null;
            $longitude = $_POST['longitude'] ?? null;

            if (empty($konum) || empty($kategori) || empty($aciklama)) {
                throw new Exception('Lütfen tüm zorunlu alanları doldurun.');
            }

            // Handle file upload
            $foto_path = null;
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === 0) {
                $upload_dir = '../../uploads/talepler/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $file_ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];

                if (in_array($file_ext, $allowed)) {
                    $new_name = uniqid('tlp_') . '.' . $file_ext;
                    if (move_uploaded_file($_FILES['foto']['tmp_name'], $upload_dir . $new_name)) {
                        $foto_path = 'uploads/talepler/' . $new_name;
                        $absolute_foto_path = realpath($upload_dir . $new_name);
                    }
                }
            }

            // Generate Ref No
            $ref_no = $TalepModel->generateRefNo();

            // Map category to title if needed
            $kategori_titles = [
                'ariza' => 'Arıza Bildirimi',
                'oneri' => 'Öneri',
                'sikayet' => 'Şikayet',
                'istek' => 'İstek',
                'diger' => 'Diğer Talep'
            ];
            $baslik = $kategori_titles[$kategori] ?? 'Yeni Talep';

            $TalepModel->saveWithAttr([
                'personel_id' => $personel_id,
                'ref_no' => $ref_no,
                'konum' => $konum,
                'latitude' => $latitude,
                'longitude' => $longitude,
                'kategori' => $kategori,
                'oncelik' => $oncelik,
                'baslik' => $baslik,
                'aciklama' => $aciklama,
                'foto' => $foto_path,
                'durum' => 'beklemede',
                'olusturma_tarihi' => date('Y-m-d H:i:s')
            ]);

            $newId = (int) $TalepModel->getDb()->lastInsertId();
            (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'Genel Talep Oluşturma', $baslik . ' talebi oluşturuldu (PWA)', $newId);

            $erkenYanitGonderildi = responseEarly(true, ['id' => $newId, 'ref_no' => $ref_no], 'Talebiniz başarıyla oluşturuldu. Referans No: ' . $ref_no);

            // Bildirim ve Mail Gönderimi
            try {
                $logFile = dirname(dirname(__DIR__)) . '/debug_bildirim.log';
                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Talep bildirimi süreci başladı. Personel ID: $personel_id\n", FILE_APPEND);

                $UserModel = new UserModel();
                $PersonelModel = new PersonelModel();
                $talep_eden = $PersonelModel->find($personel_id);

                // Kategori bazında bildirim türünü belirle
                $bildirim_turu = ($kategori == 'ariza') ? 'ariza' : 'genel';

                // 1. Uygulama İçi Bildirimler
                $bildirimKullanicilari = $UserModel->getInAppBildirimKullanicilari($bildirim_turu);
                file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Talep bildirimi gidecek kullanıcı sayısı: " . count($bildirimKullanicilari) . "\n", FILE_APPEND);

                foreach ($bildirimKullanicilari as $kullanici) {
                    try {
                        $BildirimModel = new BildirimModel();
                        $notificationPreferenceType = $bildirim_turu === 'ariza'
                            ? \App\Model\UserNotificationPreferenceModel::TYPE_FAULT_REQUEST
                            : \App\Model\UserNotificationPreferenceModel::TYPE_GENERAL_REQUEST;
                        $res = $BildirimModel->createNotification(
                            $kullanici->id,
                            "Yeni {$baslik}",
                            ($talep_eden->adi_soyadi ?? 'Personel') . " yeni bir talep oluşturdu: {$baslik}",
                            'index.php?p=talepler/list&tab=talep&id=' . $newId,
                            'message-square',
                            'info',
                            $notificationPreferenceType
                        );
                        file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Talep bildirimi oluşturuldu. Kullanıcı: {$kullanici->id}, Sonuç: $res\n", FILE_APPEND);

                        // Push Bildirim
                        try {
                            $pushService = new PushNotificationService();
                            $pushService->sendToUser($kullanici->id, [
                                'title' => "📣 Yeni {$baslik}",
                                'body' => ($talep_eden->adi_soyadi ?? 'Personel') . " yeni bir talep oluşturdu.",
                                'url' => \App\Helper\MobileSpa::url('/talepler')
                            ], false, $notificationPreferenceType);
                        } catch (Exception $e) {
                            file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Push bildirim hatası: " . $e->getMessage() . "\n", FILE_APPEND);
                        }
                    } catch (Exception $e) {
                        file_put_contents($logFile, date('[Y-m-d H:i:s] ') . "Talep bildirim hatası: " . $e->getMessage() . "\n", FILE_APPEND);
                    }
                }

                // 2. Mail Gönderimi
                $mailKullanicilari = $UserModel->getMailBildirimKullanicilari($bildirim_turu);
                foreach ($mailKullanicilari as $kullanici) {
                    try {
                        // Öncelik renk haritası
                        $oncelik_renk = [
                            'dusuk' => '#28a745',
                            'orta' => '#ffc107',
                            'yuksek' => '#dc3545'
                        ];

                        $oncelik_text = [
                            'dusuk' => 'Düşük',
                            'orta' => 'Orta',
                            'yuksek' => 'Yüksek'
                        ];

                        $mail_content = "
                            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto;'>
                                <h2 style='color: #5b73e8;'>Yeni {$baslik}</h2>
                                <p>Sayın <strong>{$kullanici->adi_soyadi}</strong>,</p>
                                <p><strong>" . ($talep_eden->adi_soyadi ?? 'Personel') . "</strong> tarafından yeni bir talep bildirimi oluşturuldu.</p>
                                <div style='background-color: #f8f9fa; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                                    <h3 style='margin-top: 0;'>Talep Detayları</h3>
                                    <table style='width: 100%;'>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Referans No:</strong></td>
                                            <td style='padding: 5px;'><span style='background-color: #e3f2fd; padding: 3px 8px; border-radius: 3px; font-weight: bold;'>{$ref_no}</span></td>
                                        </tr>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Personel:</strong></td>
                                            <td style='padding: 5px;'>" . ($talep_eden->adi_soyadi ?? 'Personel') . "</td>
                                        </tr>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Kategori:</strong></td>
                                            <td style='padding: 5px;'>{$baslik}</td>
                                        </tr>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Konum:</strong></td>
                                            <td style='padding: 5px;'>{$konum}</td>
                                        </tr>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Öncelik:</strong></td>
                                            <td style='padding: 5px;'>
                                                <span style='background-color: {$oncelik_renk[$oncelik]}; color: white; padding: 3px 8px; border-radius: 3px; font-weight: bold;'>
                                                    {$oncelik_text[$oncelik]}
                                                </span>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Açıklama:</strong></td>
                                            <td style='padding: 5px;'>" . nl2br(htmlspecialchars($aciklama)) . "</td>
                                        </tr>
                                        <tr>
                                            <td style='padding: 5px;'><strong>Talep Tarihi:</strong></td>
                                            <td style='padding: 5px;'>" . date('d.m.Y H:i') . "</td>
                                        </tr>
                                    </table>
                                </div>
                                <p>Talebi incelemek için sisteme giriş yapabilirsiniz.</p>
                                <hr style='margin: 20px 0;'>
                                <p style='font-size: 12px; color: #666;'>Bu bir otomatik bildirimdir. Lütfen yanıtlamayınız.</p>
                            </div>
                        ";

                        $attachments = [];
                        if (isset($absolute_foto_path) && file_exists($absolute_foto_path)) {
                            $attachments[] = $absolute_foto_path;
                        }

                        $MailGonderService->gonder(
                            [$kullanici->email_adresi],
                            "Yeni {$baslik} - Ref: {$ref_no}",
                            $mail_content,
                            $attachments
                        );
                    } catch (Exception $e) {
                        error_log('Talep bildirimi mail gönderme hatası: ' . $e->getMessage());
                    }
                }
            } catch (Exception $e) {
                error_log('Talep bildirim süreci hatası: ' . $e->getMessage());
            }

            if ($erkenYanitGonderildi) {
                \App\Service\TalepAiOnAnalizService::sessizTetikle('genel', (int) $newId);
                exit;
            }
            response(true, ['id' => $newId, 'ref_no' => $ref_no], 'Talebiniz başarıyla oluşturuldu. Referans No: ' . $ref_no);
            break;

        case 'updateTalepBildirimi':
            $TalepModel = new App\Model\TalepModel();

            $id = (int) ($_POST['id'] ?? 0);
            $konum = $_POST['konum'] ?? '';
            $kategori = $_POST['kategori'] ?? '';
            $oncelik = $_POST['oncelik'] ?? 'orta';
            $aciklama = $_POST['aciklama'] ?? '';
            $latitude = $_POST['latitude'] ?? null;
            $longitude = $_POST['longitude'] ?? null;

            if ($id <= 0) {
                throw new Exception('Geçersiz talep.');
            }

            if (empty($konum) || empty($kategori) || empty($aciklama)) {
                throw new Exception('Lütfen tüm zorunlu alanları doldurun.');
            }

            $stmt = $TalepModel->getDb()->prepare("SELECT id, ref_no, foto, durum FROM personel_talepleri WHERE id = ? AND personel_id = ? AND silinme_tarihi IS NULL LIMIT 1");
            $stmt->execute([$id, $personel_id]);
            $existing = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$existing) {
                response(false, null, 'Talep bulunamadı.');
            }

            if ($existing->durum !== 'beklemede') {
                response(false, null, 'Sadece beklemede olan talepler güncellenebilir.');
            }

            $foto_path = $existing->foto;
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === 0) {
                $upload_dir = '../../uploads/talepler/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $file_ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'webp'];

                if (in_array($file_ext, $allowed)) {
                    $new_name = uniqid('tlp_') . '.' . $file_ext;
                    if (move_uploaded_file($_FILES['foto']['tmp_name'], $upload_dir . $new_name)) {
                        // Yeni dosya başarıyla yüklendi, eskisi varsa silelim
                        if (!empty($existing->foto)) {
                            $old_file = dirname(dirname(__DIR__)) . '/' . $existing->foto;
                            if (file_exists($old_file)) {
                                @unlink($old_file);
                            }
                        }
                        $foto_path = 'uploads/talepler/' . $new_name;
                        $absolute_foto_path = realpath($upload_dir . $new_name);
                    }
                }
            }

            $kategori_titles = [
                'ariza' => 'Arıza Bildirimi',
                'oneri' => 'Öneri',
                'sikayet' => 'Şikayet',
                'istek' => 'İstek',
                'diger' => 'Diğer Talep'
            ];
            $baslik = $kategori_titles[$kategori] ?? 'Yeni Talep';

            $update = $TalepModel->getDb()->prepare("
                UPDATE personel_talepleri 
                SET konum = ?, latitude = ?, longitude = ?, kategori = ?, oncelik = ?, baslik = ?, aciklama = ?, foto = ?
                WHERE id = ? AND personel_id = ? AND durum = 'beklemede' AND silinme_tarihi IS NULL
            ");
            $update->execute([$konum, $latitude, $longitude, $kategori, $oncelik, $baslik, $aciklama, $foto_path, $id, $personel_id]);

            (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'Genel Talep Güncelleme', $baslik . ' talebi güncellendi (PWA)', $id);
            response(true, ['id' => $id, 'ref_no' => $existing->ref_no], 'Talebiniz güncellendi. Referans No: ' . $existing->ref_no);
            break;

        case 'deleteTalepBildirimi':
            $TalepModel = new App\Model\TalepModel();
            $id = (int) ($_POST['id'] ?? 0);

            if ($id <= 0) {
                throw new Exception('Geçersiz talep.');
            }

            // Önce talebi bulup fotoğraf yolunu alalım
            $stmt = $TalepModel->getDb()->prepare("SELECT foto FROM personel_talepleri WHERE id = ? AND personel_id = ? AND silinme_tarihi IS NULL LIMIT 1");
            $stmt->execute([$id, $personel_id]);
            $talep = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$talep) {
                response(false, null, 'Talep bulunamadı.');
            }

            // Artık fotoğrafı silmiyoruz ve soft delete yapmıyoruz, iptal edildi olarak işaretliyoruz
            $delete = $TalepModel->getDb()->prepare("
                UPDATE personel_talepleri 
                SET durum = 'iptal edildi', cozum_aciklama = 'Personel tarafından iptal edildi'
                WHERE id = ? AND personel_id = ? AND durum = 'beklemede' AND silinme_tarihi IS NULL
            ");
            $delete->execute([$id, $personel_id]);

            if ($delete->rowCount() === 0) {
                response(false, null, 'Talep iptal edilemedi (sadece beklemede olan talepler iptal edilebilir).');
            }

            (new \App\Model\SystemLogModel())->logPersonelTalep((int) $personel_id, 'Genel Talep İptal', 'Talep personel tarafından iptal edildi (PWA)', $id);
            response(true, ['id' => $id], 'Talep başarıyla iptal edildi.');
            break;

        // ===== Profil İşlemleri =====
        case 'changePassword':
            $current = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';

            // Validasyon
            if (empty($current) || empty($new)) {
                response(false, null, 'Lütfen tüm alanları doldurun.');
            }

            $ihlal = PwaSifrePolitikasi::ihlalNedeni((string) $new, $personel->dogum_tarihi ?? null);
            if ($ihlal !== null) {
                response(false, null, $ihlal);
            }

            if ($new === $current) {
                response(false, null, 'Yeni şifre mevcut şifrenizle aynı olamaz.');
            }

            // Personeli bul
            $PersonelModel = new PersonelModel();
            $db = $PersonelModel->getDb();
            $stmt = $db->prepare("SELECT id, sifre, dogum_tarihi FROM personel WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $personel_id]);
            $personel = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$personel) {
                response(false, null, 'Personel bulunamadı.');
            }

            // Mevcut şifre kontrolü
            if (empty($personel->sifre)) {
                response(false, null, 'Hesabınızda henüz şifre belirlenmemiş.');
            }

            if (!password_verify($current, $personel->sifre)) {
                response(false, null, 'Mevcut şifreniz hatalı.');
            }

            // Yeni şifreyi hash'le ve kaydet
            $newHashedPassword = password_hash($new, PASSWORD_DEFAULT);
            $updateStmt = $db->prepare("UPDATE personel SET sifre = :sifre WHERE id = :id");
            $result = $updateStmt->execute([
                'sifre' => $newHashedPassword,
                'id' => $personel_id
            ]);

            if ($result) {
                unset($_SESSION['pwa_sifre_degistir_zorunlu']);
                setcookie('remember_token', '', ['expires' => time() - 3600, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
                response(true, null, 'Şifreniz başarıyla değiştirildi.');
            } else {
                response(false, null, 'Şifre değiştirilirken bir hata oluştu.');
            }
            break;

        case 'updateProfileImage':
            if (!isset($_FILES['image']) || $_FILES['image']['error'] != 0) {
                response(false, null, 'Lütfen bir resim seçiniz.');
            }

            // Hedef klasörler
            $mainAppDir = dirname(dirname(__DIR__));
            $pwaDir = __DIR__;

            $uploadDirMain = $mainAppDir . '/assets/images/users/';
            $uploadDirPwa = $pwaDir . '/assets/images/users/';

            $storedImage = (new ImageUploadService())->store(
                $_FILES['image'],
                $uploadDirMain,
                'personel_' . $personel_id,
                800,
                82,
                10 * 1024 * 1024
            );
            $fileName = $storedImage['filename'];
            $targetPathMain = $storedImage['path'];
            $targetPathPwa = $uploadDirPwa . $fileName;

            // DB'ye kaydedilecek yol
            $dbPath = 'assets/images/users/' . $fileName;

            if (is_file($targetPathMain)) {
                if (!is_dir($uploadDirPwa)) {
                    mkdir($uploadDirPwa, 0775, true);
                }
                if (!copy($targetPathMain, $targetPathPwa)) {
                    error_log('PWA profil resmi kopyalanamadı: ' . $targetPathPwa);
                }

                $PersonelModel = new PersonelModel();
                $db = $PersonelModel->getDb();

                // Eski resmi silmek istersek burada yapabiliriz ama şimdilik kalsın

                $stmt = $db->prepare("UPDATE personel SET personel_resim_yolu = ? WHERE id = ?");
                $result = $stmt->execute([$dbPath, $personel_id]);

                if ($result) {
                    response(true, ['image_url' => $dbPath], 'Profil resmi güncellendi.');
                } else {
                    @unlink($targetPathMain); // DB güncellenemezse dosyaları sil
                    @unlink($targetPathPwa);
                    response(false, null, 'Veritabanı güncellenemedi.');
                }
            } else {
                response(false, null, 'Dosya yüklenirken bir hata oluştu.');
            }
            break;

        // ===== Push Notification =====
        case 'get-vapid-key':
            $configPath = dirname(__DIR__) . '/../App/Config/vapid.php';
            $publicKey = '';

            if (file_exists($configPath)) {
                $config = require $configPath;
                $publicKey = $config['publicKey'];
            } else {
                $publicKey = $_ENV['VAPID_PUBLIC_KEY'] ?? '';
            }

            response(true, ['publicKey' => $publicKey]);
            break;

        case 'save-subscription':
            $subscription = json_decode($_POST['subscription'] ?? '{}', true);

            if (empty($subscription) || empty($subscription['endpoint'])) {
                response(false, null, 'Geçersiz abonelik verisi');
            }

            $PushSubscriptionModel = new PushSubscriptionModel();
            $result = $PushSubscriptionModel->saveSubscription(
                $personel_id,
                $subscription['endpoint'],
                $subscription['keys']['p256dh'] ?? null,
                $subscription['keys']['auth'] ?? null
            );

            if ($result) {
                response(true, null, 'Bildirim aboneliği başarıyla kaydedildi');
            } else {
                response(false, null, 'Abonelik kaydedilirken bir hata oluştu');
            }
            break;

        case 'check-subscription-status':
            $PushSubscriptionModel = new PushSubscriptionModel();
            $db = $PushSubscriptionModel->getDb();

            $stmt = $db->prepare("SELECT COUNT(*) FROM push_subscriptions WHERE personel_id = ?");
            $stmt->execute([$personel_id]);
            $count = (int) $stmt->fetchColumn();

            response(true, ['subscribed' => $count > 0, 'count' => $count]);
            break;

        case 'remove-subscription':
            $PushSubscriptionModel = new PushSubscriptionModel();
            $db = $PushSubscriptionModel->getDb();

            // Tüm abonelikleri sil
            $stmt = $db->prepare("DELETE FROM push_subscriptions WHERE personel_id = ?");
            $result = $stmt->execute([$personel_id]);

            if ($result) {
                response(true, null, 'Bildirim aboneliği kaldırıldı');
            } else {
                response(false, null, 'Abonelik kaldırılırken bir hata oluştu');
            }
            break;

        case 'getMyNotifications':
            // Personele gönderilen tüm bildirimleri getir
            $PersonelModel = new PersonelModel();
            $personelData = $PersonelModel->find($personel_id);
            $personelAdi = trim($personelData->adi_soyadi ?? '');
            $personelEmail = trim($personelData->email_adresi ?? '');

            $db = $PersonelModel->getDb();

            // personel_bildirim_durumu tablosu yoksa oluştur
            $db->exec("CREATE TABLE IF NOT EXISTS personel_bildirim_durumu (
                id INT AUTO_INCREMENT PRIMARY KEY,
                personel_id INT NOT NULL,
                mesaj_log_id INT NOT NULL,
                okundu TINYINT(1) DEFAULT 0,
                okunma_tarihi DATETIME NULL,
                silindi TINYINT(1) DEFAULT 0,
                silme_tarihi DATETIME NULL,
                UNIQUE KEY unique_personel_mesaj (personel_id, mesaj_log_id)
            )");


            // Helper function for time ago
            $getTimeAgo = function($datetime) {
                if (empty($datetime) || $datetime === '0000-00-00 00:00:00') {
                    return 'Bilinmiyor';
                }
                $created = new DateTime($datetime);
                $now = new DateTime();
                $diff = $now->diff($created);

                if ($diff->days == 0) {
                    if ($diff->h == 0) {
                        if ($diff->i == 0) {
                            return 'Az önce';
                        }
                        return $diff->i . ' dk önce';
                    }
                    return $diff->h . ' saat önce';
                } elseif ($diff->days == 1) {
                    return 'Dün';
                } elseif ($diff->days < 7) {
                    return $diff->days . ' gün önce';
                }
                return date('d.m.Y H:i', strtotime($datetime));
            };

            $data = [];
            $seenSignatures = [];

            // 1. mesaj_log bildirimlerini çek (Push / Otomatik / Manuel)
            $sql = "SELECT m.*, 
                    COALESCE(pbd.okundu, 0) as okundu,
                    pbd.okunma_tarihi
                    FROM mesaj_log m
                    LEFT JOIN personel_bildirim_durumu pbd ON m.id = pbd.mesaj_log_id AND pbd.personel_id = :personel_id
                    WHERE m.type = 'push' 
                    AND (
                        m.recipients LIKE :rec_personel_id
                        OR (:personel_adi != '' AND m.recipients LIKE :rec_personel_adi)
                        OR m.recipients LIKE '%Tüm Aboneler%'
                        OR m.recipients LIKE '%Tüm Personel%'
                        OR m.recipients LIKE '%Herkes%'
                        OR m.recipients LIKE '%\"all\"%'
                        OR m.recipients LIKE '%\"tum_personel\"%'
                        OR m.recipients LIKE '%\"tum_aboneler\"%'
                        OR m.recipients LIKE '%Test Kullanıcısı%'
                    )
                    AND (pbd.silindi IS NULL OR pbd.silindi = 0)
                    ORDER BY m.created_at DESC 
                    LIMIT 50";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':personel_id' => $personel_id,
                ':rec_personel_id' => '%"personel:' . $personel_id . '"%',
                ':personel_adi' => !empty($personelAdi) ? $personelAdi : '',
                ':rec_personel_adi' => !empty($personelAdi) ? ('%"' . addcslashes(trim(json_encode($personelAdi, JSON_UNESCAPED_UNICODE), '"'), '%_\\') . '"%') : ''
            ]);
            $notifications = $stmt->fetchAll(PDO::FETCH_OBJ);

            foreach ($notifications as $item) {
                $imageUrl = null;
                $targetUrl = null;
                if (!empty($item->attachments)) {
                    $payload = json_decode($item->attachments, true);
                    if (is_array($payload)) {
                        if (!empty($payload['image'])) {
                            $imageUrl = $payload['image'];
                        }
                        if (!empty($payload['url'])) {
                            $targetUrl = $payload['url'];
                        } elseif (!empty($payload['link'])) {
                            $targetUrl = $payload['link'];
                        }
                    }
                }

                $sig = md5(($item->subject ?? '') . '_' . substr($item->created_at ?? '', 0, 16));
                $seenSignatures[$sig] = true;

                $data[] = [
                    'id' => (int) $item->id,
                    'type' => 'push',
                    'title' => $item->subject ?: 'Bildirim',
                    'body' => $item->message ?: '',
                    'image' => $imageUrl,
                    'url' => $targetUrl,
                    'time_ago' => $getTimeAgo($item->created_at),
                    'created_at' => $item->created_at,
                    'okundu' => (bool) $item->okundu
                ];
            }

            // 2. nobet_bildirim_loglari tablosunu çek
            try {
                $nStmt = $db->prepare("SELECT nbl.*, COALESCE(pbd.okundu, 0) as okundu 
                                       FROM nobet_bildirim_loglari nbl
                                       LEFT JOIN personel_bildirim_durumu pbd ON pbd.mesaj_log_id = -(nbl.id) AND pbd.personel_id = :personel_id
                                       WHERE nbl.personel_id = :personel_id 
                                       AND (pbd.silindi IS NULL OR pbd.silindi = 0)
                                       ORDER BY nbl.id DESC LIMIT 30");
                $nStmt->execute([':personel_id' => $personel_id]);
                $nobetLogs = $nStmt->fetchAll(PDO::FETCH_OBJ);
                foreach ($nobetLogs as $nl) {
                    $createdAt = !empty($nl->gonderim_tarihi) && $nl->gonderim_tarihi !== '0000-00-00 00:00:00' ? $nl->gonderim_tarihi : ($nl->bildirim_zamani ?? date('Y-m-d H:i:s'));
                    $sig = md5(($nl->baslik ?? '') . '_' . substr($createdAt, 0, 16));
                    if (isset($seenSignatures[$sig])) {
                        continue;
                    }
                    $seenSignatures[$sig] = true;

                    $data[] = [
                        'id' => 'nobet_log_' . $nl->id,
                        'type' => 'nobet_log',
                        'title' => $nl->baslik ?: 'Nöbet Bildirimi',
                        'body' => $nl->mesaj ?: '',
                        'image' => null,
                        'url' => '?page=nobet',
                        'time_ago' => $getTimeAgo($createdAt),
                        'created_at' => $createdAt,
                        'okundu' => (bool) $nl->okundu
                    ];
                }
            } catch (\Throwable $e) {}

            // 3. Nöbet Değişim Taleplerini Çek (Gelen & Beklemede)
            try {
                $NobetModel = new \App\Model\NobetModel();
                $talepler = $NobetModel->getPersonelDegisimTalepleri($personel_id, 'gelen');
                
                foreach ($talepler as $talep) {
                    if ($talep->durum !== 'beklemede') continue;

                    $tarihFormatli = date('d.m.Y', strtotime($talep->nobet_tarihi));
                    
                    $data[] = [
                        'id' => 'nobet_' . $talep->id,
                        'talep_id' => $talep->id,
                        'type' => 'nobet_degisim',
                        'title' => '🔄 Nöbet Değişim Talebi',
                        'body' => "{$talep->talep_eden_adi}, {$tarihFormatli} tarihli nöbetini sizinle değiştirmek istiyor.",
                        'image' => null,
                        'url' => '?page=nobet',
                        'time_ago' => $getTimeAgo($talep->talep_tarihi),
                        'created_at' => $talep->talep_tarihi,
                        'okundu' => false
                    ];
                }
            } catch (\Throwable $e) {}

            // 5. Tarihe Göre Sırala (En yeniden eskiye)
            usort($data, function($a, $b) {
                return strtotime($b['created_at']) - strtotime($a['created_at']);
            });

            response(true, $data);
            break;

        case 'markNotificationRead':
            $rawId = (string) ($_POST['notification_id'] ?? '');

            if ($rawId === '') {
                response(false, null, 'Bildirim ID gerekli');
            }

            $PersonelModel = new PersonelModel();
            $db = $PersonelModel->getDb();

            if (strpos($rawId, 'nobet_log_') === 0) {
                $nId = (int) str_replace('nobet_log_', '', $rawId);
                $sql = "INSERT INTO personel_bildirim_durumu (personel_id, mesaj_log_id, okundu, okunma_tarihi)
                        VALUES (:personel_id, :mesaj_log_id, 1, NOW())
                        ON DUPLICATE KEY UPDATE okundu = 1, okunma_tarihi = NOW()";
                $stmt = $db->prepare($sql);
                $stmt->execute([':personel_id' => $personel_id, ':mesaj_log_id' => -$nId]);
            } elseif (strpos($rawId, 'sys_') === 0) {
                response(false, null, 'Geçersiz bildirim');
            } else {
                $mesaj_log_id = (int) $rawId;
                $sql = "INSERT INTO personel_bildirim_durumu (personel_id, mesaj_log_id, okundu, okunma_tarihi)
                        VALUES (:personel_id, :mesaj_log_id, 1, NOW())
                        ON DUPLICATE KEY UPDATE okundu = 1, okunma_tarihi = NOW()";
                $stmt = $db->prepare($sql);
                $stmt->execute([':personel_id' => $personel_id, ':mesaj_log_id' => $mesaj_log_id]);
            }

            response(true, null, 'Bildirim okundu olarak işaretlendi');
            break;

        case 'markAllNotificationsRead':
            $PersonelModel = new PersonelModel();
            $personelData = $PersonelModel->find($personel_id);
            $personelAdi = trim($personelData->adi_soyadi ?? '');
            $personelEmail = trim($personelData->email_adresi ?? '');
            $db = $PersonelModel->getDb();


            // Personele ait tüm bildirimleri bul
            $sql = "SELECT id FROM mesaj_log 
                    WHERE type = 'push' 
                    AND (
                        recipients LIKE :rec_personel_id
                        OR (:personel_adi != '' AND recipients LIKE :rec_personel_adi)
                        OR recipients LIKE '%Tüm Aboneler%'
                        OR recipients LIKE '%Tüm Personel%'
                        OR recipients LIKE '%Herkes%'
                        OR recipients LIKE '%\"all\"%'
                        OR recipients LIKE '%\"tum_personel\"%'
                        OR recipients LIKE '%\"tum_aboneler\"%'
                        OR recipients LIKE '%Test Kullanıcısı%'
                    )";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':rec_personel_id' => '%"personel:' . $personel_id . '"%',
                ':personel_adi' => !empty($personelAdi) ? $personelAdi : '',
                ':rec_personel_adi' => !empty($personelAdi) ? ('%"' . addcslashes(trim(json_encode($personelAdi, JSON_UNESCAPED_UNICODE), '"'), '%_\\') . '"%') : ''
            ]);
            $notifications = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $insertSql = "INSERT INTO personel_bildirim_durumu (personel_id, mesaj_log_id, okundu, okunma_tarihi)
                          VALUES (:personel_id, :mesaj_log_id, 1, NOW())
                          ON DUPLICATE KEY UPDATE okundu = 1, okunma_tarihi = NOW()";
            $insertStmt = $db->prepare($insertSql);

            foreach ($notifications as $notifId) {
                $insertStmt->execute([
                    ':personel_id' => $personel_id,
                    ':mesaj_log_id' => $notifId
                ]);
            }

            try {
                $nStmt = $db->prepare("SELECT id FROM nobet_bildirim_loglari WHERE personel_id = :personel_id");
                $nStmt->execute([':personel_id' => $personel_id]);
                $nIds = $nStmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($nIds as $nid) {
                    $insertStmt->execute([
                        ':personel_id' => $personel_id,
                        ':mesaj_log_id' => -$nid
                    ]);
                }
            } catch (\Throwable $e) {}

            response(true, null, 'Tüm bildirimler okundu olarak işaretlendi');
            break;

        case 'deleteNotification':
            $rawId = (string) ($_POST['notification_id'] ?? '');

            if ($rawId === '') {
                response(false, null, 'Bildirim ID gerekli');
            }

            $PersonelModel = new PersonelModel();
            $db = $PersonelModel->getDb();

            if (strpos($rawId, 'nobet_log_') === 0) {
                $nId = (int) str_replace('nobet_log_', '', $rawId);
                $sql = "INSERT INTO personel_bildirim_durumu (personel_id, mesaj_log_id, silindi, silme_tarihi)
                        VALUES (:personel_id, :mesaj_log_id, 1, NOW())
                        ON DUPLICATE KEY UPDATE silindi = 1, silme_tarihi = NOW()";
                $stmt = $db->prepare($sql);
                $stmt->execute([':personel_id' => $personel_id, ':mesaj_log_id' => -$nId]);
            } elseif (strpos($rawId, 'sys_') === 0) {
                response(false, null, 'Geçersiz bildirim');
            } else {
                $mesaj_log_id = (int) $rawId;
                $sql = "INSERT INTO personel_bildirim_durumu (personel_id, mesaj_log_id, silindi, silme_tarihi)
                        VALUES (:personel_id, :mesaj_log_id, 1, NOW())
                        ON DUPLICATE KEY UPDATE silindi = 1, silme_tarihi = NOW()";
                $stmt = $db->prepare($sql);
                $stmt->execute([':personel_id' => $personel_id, ':mesaj_log_id' => $mesaj_log_id]);
            }

            response(true, null, 'Bildirim silindi');
            break;

        case 'deleteAllNotifications':
            $PersonelModel = new PersonelModel();
            $personelData = $PersonelModel->find($personel_id);
            $personelAdi = trim($personelData->adi_soyadi ?? '');
            $personelEmail = trim($personelData->email_adresi ?? '');
            $db = $PersonelModel->getDb();


            $sql = "SELECT id FROM mesaj_log 
                    WHERE type = 'push' 
                    AND (
                        recipients LIKE :rec_personel_id
                        OR (:personel_adi != '' AND recipients LIKE :rec_personel_adi)
                        OR recipients LIKE '%Tüm Aboneler%'
                        OR recipients LIKE '%Tüm Personel%'
                        OR recipients LIKE '%Herkes%'
                        OR recipients LIKE '%\"all\"%'
                        OR recipients LIKE '%\"tum_personel\"%'
                        OR recipients LIKE '%\"tum_aboneler\"%'
                        OR recipients LIKE '%Test Kullanıcısı%'
                    )";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                ':rec_personel_id' => '%"personel:' . $personel_id . '"%',
                ':personel_adi' => !empty($personelAdi) ? $personelAdi : '',
                ':rec_personel_adi' => !empty($personelAdi) ? ('%"' . addcslashes(trim(json_encode($personelAdi, JSON_UNESCAPED_UNICODE), '"'), '%_\\') . '"%') : ''
            ]);
            $notifications = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $insertSql = "INSERT INTO personel_bildirim_durumu (personel_id, mesaj_log_id, silindi, silme_tarihi)
                          VALUES (:personel_id, :mesaj_log_id, 1, NOW())
                          ON DUPLICATE KEY UPDATE silindi = 1, silme_tarihi = NOW()";
            $insertStmt = $db->prepare($insertSql);

            foreach ($notifications as $notifId) {
                $insertStmt->execute([
                    ':personel_id' => $personel_id,
                    ':mesaj_log_id' => $notifId
                ]);
            }

            try {
                $nStmt = $db->prepare("SELECT id FROM nobet_bildirim_loglari WHERE personel_id = :personel_id");
                $nStmt->execute([':personel_id' => $personel_id]);
                $nIds = $nStmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($nIds as $nid) {
                    $insertStmt->execute([
                        ':personel_id' => $personel_id,
                        ':mesaj_log_id' => -$nid
                    ]);
                }
            } catch (\Throwable $e) {}

            response(true, null, 'Tüm bildirimler silindi');
            break;


        // ===== Puantaj / İş Takip =====
        case 'getPuantajData':
            $PersonelModel = new PersonelModel();
            $personelData = $PersonelModel->find($personel_id);

            if (!$personelData) {
                response(true, [
                    'items' => [],
                    'stats' => ['toplam' => 0, 'sonuclanan' => 0, 'acik' => 0]
                ]);
            }

            $startDate = $_POST['start_date'] ?? '';
            $endDate = $_POST['end_date'] ?? '';
            $workType = $_POST['work_type'] ?? '';
            $workResult = $_POST['work_result'] ?? '';
            $raporSekmesi = $_POST['rapor_sekmesi'] ?? '';

            // Okuma Şefleri için 1 Nisan 2026 kısıtlaması (Kesme-Açma İşleri için)
            if (isOkumaSefiMi($PersonelModel, $personel, $personel_id) && $raporSekmesi === 'kesme') {
                $cutoffDate = '2026-04-01';
                if (empty($startDate) || $startDate < $cutoffDate) {
                    $startDate = $cutoffDate;
                }
            }

            if ($raporSekmesi === 'sokme_takma') {
                $firmaId = $_SESSION['firma_id'] ?? 0;
                $db = (new \App\Model\Model('sayac_degisim'))->getDb();
                
                $sql = "SELECT MIN(id) as id, tarih, isemri_sebep as is_emri_tipi, isemri_sonucu as is_emri_sonucu, 
                            SUM(is_sayisi) as sonuclanmis, 0 as acik_olanlar, ekip as ekip_kodu, 
                            'sokme_takma' as rapor_sekmesi, 1 as is_turu_ucret, '' as firma
                        FROM sayac_degisim 
                        WHERE personel_id = ? AND firma_id = ? AND silinme_tarihi IS NULL";
                        
                $params = [$personel_id, $firmaId];
                
                if ($startDate) {
                    $sql .= " AND tarih >= ?";
                    $params[] = $startDate;
                }
                if ($endDate) {
                    $sql .= " AND tarih <= ?";
                    $params[] = $endDate;
                }
                if ($workType) {
                    $sql .= " AND isemri_sebep = ?";
                    $params[] = $workType;
                }
                if ($workResult) {
                    $sql .= " AND (isemri_sonucu = ? OR is_sayisi > 0)";
                    // actually if filtering by result, just filter.
                    // Wait, let's keep it exact:
                    $params[] = $workResult;
                }
                
                $sql .= " GROUP BY tarih, isemri_sebep, isemri_sonucu, ekip ORDER BY tarih DESC";
                
                $stmt = $db->prepare($sql);
                $stmt->execute($params);
                $items = $stmt->fetchAll(PDO::FETCH_OBJ);
                
                $totalSonuclanan = 0;
                foreach ($items as $item) {
                    $totalSonuclanan += (int)$item->sonuclanmis;
                }
                
                response(true, [
                    'items' => $items,
                    'stats' => [
                        'toplam' => $totalSonuclanan,
                        'sonuclanan' => $totalSonuclanan,
                        'acik' => 0
                    ]
                ]);
            }

            $PuantajModel = new \App\Model\PuantajModel();
            $items = $PuantajModel->getFiltered($startDate, $endDate, $personel_id, $workType, $workResult, $raporSekmesi);

            // İstatistikler
            $totalSonuclanan = 0;
            $filteredSonuclanan = 0; // Admin raporuyla eşleşen (ücretli ve tanımlı)
            $totalAcik = 0;

            foreach ($items as $item) {
                $sonuclanan = (int) ($item->sonuclanmis ?? 0);
                $totalSonuclanan += $sonuclanan;
                $totalAcik += (int) ($item->acik_olanlar ?? 0);

                // Admin raporu mantığı: is_turu_ucret > 0 ve rapor_sekmesi tanımlı olanlar
                if (!empty($item->rapor_sekmesi) && ($item->is_turu_ucret > 0)) {
                    $filteredSonuclanan += $sonuclanan;
                }
            }

            response(true, [
                'items' => $items,
                'stats' => [
                    'toplam' => $filteredSonuclanan, // Admin raporu ile tutması için filtrelenmiş toplam
                    'sonuclanan' => $totalSonuclanan, // Gerçek toplam (tüm işler)
                    'acik' => $totalAcik
                ]
            ]);
            break;

        case 'getEndeksData':
            $startDate = $_POST['start_date'] ?? '';
            $endDate = $_POST['end_date'] ?? '';

            $EndeksOkumaModel = new \App\Model\EndeksOkumaModel();
            $items = $EndeksOkumaModel->getFiltered($startDate, $endDate, $personel_id);

            // İstatistikler
            $totalOkunan = 0;
            $totalAbone = 0;

            foreach ($items as $item) {
                $totalOkunan += (int) ($item->okunan_abone_sayisi ?? 0);
                // Diğer istatistikler gerekirse eklenebilir
            }

            response(true, [
                'items' => $items,
                'stats' => [
                    'toplam_okunan' => $totalOkunan
                ]
            ]);
            break;

        case 'getEndeksKarsilastirma':
            if (stripos($personel->departman ?? '', 'Endeks Okuma') === false) {
                response(false, null, 'Endeks karşılaştırması yalnızca Endeks Okuma personeli için gösterilir.');
            }

            $kapsamBolge = null;
            if (stripos($personel->gorev ?? '', 'Şef') !== false && isOkumaSefiMi($PersonelModel, $personel, $personel_id)) {
                foreach ($PersonelModel->getEkipGecmisi($personel_id) as $g) {
                    if (($g->ekip_sefi_mi ?? 0) == 1 && (empty($g->bitis_tarihi) || $g->bitis_tarihi >= date('Y-m-d'))) {
                        $sefEkipKodu = (new \App\Model\TanimlamalarModel())->find($g->ekip_kodu_id);
                        $sefBolge = trim($sefEkipKodu->ekip_bolge ?? '');
                        $kapsamBolge = $sefBolge !== '' ? $sefBolge : null;
                        break;
                    }
                }
            }

            try {
                $karsilastirma = (new \App\Model\EndeksOkumaModel())->getScopedMonthlyComparisonByDay(
                    (int) ($_SESSION['firma_id'] ?? 0),
                    (int) $personel_id,
                    $kapsamBolge
                );
            } catch (\Throwable $e) {
                error_log('PWA endeks karşılaştırma hatası: ' . $e->getMessage());
                response(false, null, 'Endeks karşılaştırması yüklenemedi.');
            }

            response(true, array_merge($karsilastirma, [
                'kapsam' => $kapsamBolge !== null ? 'ekip' : 'kendi',
                'bolge' => $kapsamBolge,
            ]));
            break;

        case 'getKacakKontrolData':
            $startDate = $_POST['start_date'] ?? '';
            $endDate = $_POST['end_date'] ?? '';
            $firmaId = $_SESSION['firma_id'] ?? 0;

            $db = (new \App\Model\Model('kacak_kontrol'))->getDb();
            $sql = "SELECT id, tarih, ekip_adi, sayi, aciklama, olusturma_tarihi
                    FROM kacak_kontrol
                    WHERE (FIND_IN_SET(?, personel_ids) OR FIND_IN_SET(?, personel_ids))
                    AND firma_id = ?
                    AND " . \App\Model\KacakKontrolModel::raporKosulu();

            if (!empty($startDate)) {
                $sql .= " AND tarih >= " . $db->quote($startDate);
            }
            if (!empty($endDate)) {
                $sql .= " AND tarih <= " . $db->quote($endDate);
            }

            $sql .= " ORDER BY tarih DESC, olusturma_tarihi DESC";

            $stmt = $db->prepare($sql);
            $stmt->execute([$personel_id, $personel_id, $firmaId]);
            $items = $stmt->fetchAll(PDO::FETCH_OBJ);

            $total = 0;
            foreach ($items as $item) {
                $total += (int) ($item->sayi ?? 0);
            }

            response(true, [
                'items' => $items,
                'stats' => [
                    'toplam' => $total
                ]
            ]);
            break;

        case 'getSicilDuzeltmeTalepleri':
            $SicilModel = new \App\Model\KacakSicilEksikModel();
            $talepler = $SicilModel->getPersonelTalepleri($personel_id, [
                'durum' => ['beklemede'],
                'limit' => 50,
            ]);

            $liste = [];
            foreach ($talepler as $t) {
                $liste[] = [
                    'id' => (int) $t['id'],
                    'tutanak_no' => $t['tutanak_no'],
                    'tutanak_tarihi' => !empty($t['tutanak_tarihi']) ? date('d.m.Y', strtotime($t['tutanak_tarihi'])) : '',
                    'abone_adi' => $t['abone_adi'],
                    'abone_tc' => $t['abone_tc'],
                    'abone_dogum_tarihi' => $t['abone_dogum_tarihi'],
                    'abone_adres' => $t['abone_adres'],
                    'sayac_no' => $t['sayac_no'],
                    'ilce' => $t['ilce'],
                    'neden' => $t['neden'],
                    'neden_metin' => $t['neden_metin'],
                    'aciklama' => $t['aciklama'],
                    'bekleme_gun' => (int) $t['bekleme_gun'],
                    'tur_sira' => (int) $t['tur_sira'],
                ];
            }

            response(true, ['items' => $liste, 'toplam' => count($liste)]);
            break;

        case 'saveSicilDuzeltme':
            $SicilModel = new \App\Model\KacakSicilEksikModel();
            $sicilId = (int) ($_POST['id'] ?? 0);

            if (!$SicilModel->personelYetkiliMi($sicilId, $personel_id)) {
                response(false, null, 'Bu düzeltme talebi size atanmamış.');
            }

            try {
                $SicilModel->yanitla($sicilId, [
                    'abone_adi' => $_POST['abone_adi'] ?? '',
                    'abone_tc' => $_POST['abone_tc'] ?? '',
                    'abone_dogum_tarihi' => $_POST['abone_dogum_tarihi'] ?? '',
                    'abone_adres' => $_POST['abone_adres'] ?? '',
                    'sayac_no' => $_POST['sayac_no'] ?? '',
                    'yanit_aciklama' => $_POST['yanit_aciklama'] ?? '',
                ], $personel_id, 0);
            } catch (\Exception $e) {
                response(false, null, $e->getMessage());
            }

            $guncel = $SicilModel->getRecord($sicilId);

            if (!empty($guncel['bildiren_user_id'])) {
                $mesaj = ($guncel['tutanak_no'] ?? '-')
                    . ' nolu tutanak için ekip düzeltilmiş bilgiyi girdi. Kontrol edip sicil oluşturabilirsiniz.';
                $link = 'index.php?p=kacak/list&tab=sicil&sicil_id=' . $sicilId;

                try {
                    (new BildirimModel())->createNotification(
                        (int) $guncel['bildiren_user_id'],
                        'Sicil Düzeltmesi Yanıtlandı',
                        $mesaj,
                        $link,
                        'user-check',
                        'success'
                    );
                } catch (\Throwable $e) {
                    error_log('PWA sicil düzeltme bildirimi kaydedilemedi: ' . $e->getMessage());
                }

                try {
                    (new PushNotificationService())->sendToUser((int) $guncel['bildiren_user_id'], [
                        'title' => 'Sicil Düzeltmesi Yanıtlandı',
                        'body' => $mesaj,
                        'url' => $link,
                    ], true);
                } catch (\Throwable $e) {
                    error_log('PWA sicil düzeltme push gönderilemedi: ' . $e->getMessage());
                }
            }

            response(true, null, 'Düzeltilmiş bilgi kuruma iletildi. Teşekkürler.');
            break;

        case 'getPuantajWorkTypes':
            $PuantajModel = new \App\Model\PuantajModel();
            $types = $PuantajModel->getWorkTypes($personel_id);
            
            $db = (new \App\Model\Model('sayac_degisim'))->getDb();
            $firmaId = $_SESSION['firma_id'] ?? 0;
            $stmt = $db->prepare("SELECT DISTINCT isemri_sebep FROM sayac_degisim WHERE personel_id = ? AND firma_id = ? AND silinme_tarihi IS NULL AND isemri_sebep IS NOT NULL AND isemri_sebep != ''");
            $stmt->execute([$personel_id, $firmaId]);
            $sayacTypes = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            $types = array_unique(array_merge($types, $sayacTypes));
            response(true, array_values($types));
            break;

        case 'getPuantajWorkResults':
            $workType = $_POST['work_type'] ?? null;
            $PuantajModel = new \App\Model\PuantajModel();
            $results = $PuantajModel->getWorkResults($personel_id, $workType);

            $db = (new \App\Model\Model('sayac_degisim'))->getDb();
            $firmaId = $_SESSION['firma_id'] ?? 0;
            
            $sql = "SELECT DISTINCT isemri_sonucu FROM sayac_degisim WHERE personel_id = ? AND firma_id = ? AND silinme_tarihi IS NULL AND isemri_sonucu IS NOT NULL AND isemri_sonucu != ''";
            $params = [$personel_id, $firmaId];
            if ($workType) {
                $sql .= " AND isemri_sebep = ?";
                $params[] = $workType;
            }
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $sayacResults = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $results = array_unique(array_merge($results, $sayacResults));
            response(true, array_values($results));
            break;

        case 'getDefterList':
            $TanimlamalarModel = new \App\Model\TanimlamalarModel();
            $firmaId = $_SESSION['firma_id'] ?? 0;
            $startDate = $_POST['start_date'] ?? '';
            $endDate = $_POST['end_date'] ?? '';
            $db = $TanimlamalarModel->getDb();

            // Personelin okuma yaptığı defter+bölge çiftlerini getir
            // Sorgulama tarih aralığına göre endeks_okuma filtrelenir
            // tanimlamalar'dan isim alırken, o tarih aralığında geçerli olan tanım kullanılır
            $sql = "SELECT e.defter as kod, e.bolge,
                        (SELECT tt.defter_mahalle 
                         FROM tanimlamalar tt 
                         WHERE tt.tur_adi = e.defter 
                         AND tt.defter_bolge = e.bolge 
                         AND tt.firma_id = e.firma_id 
                         AND tt.grup = 'defter_kodu' 
                         AND tt.silinme_tarihi IS NULL 
                         AND (tt.baslangic_tarihi IS NULL OR tt.baslangic_tarihi <= ?)
                         AND (tt.bitis_tarihi IS NULL OR tt.bitis_tarihi >= ?)
                         LIMIT 1) as isim,
                        (SELECT tt.id 
                         FROM tanimlamalar tt 
                         WHERE tt.tur_adi = e.defter 
                         AND tt.defter_bolge = e.bolge 
                         AND tt.firma_id = e.firma_id 
                         AND tt.grup = 'defter_kodu' 
                         AND tt.silinme_tarihi IS NULL 
                         AND (tt.baslangic_tarihi IS NULL OR tt.baslangic_tarihi <= ?)
                         AND (tt.bitis_tarihi IS NULL OR tt.bitis_tarihi >= ?)
                         LIMIT 1) as id
                    FROM (
                        SELECT bolge, defter, firma_id 
                        FROM endeks_okuma 
                        WHERE personel_id = ? 
                        AND firma_id = ?
                        AND silinme_tarihi IS NULL 
                        AND okunan_abone_sayisi > 0
                        AND tarih BETWEEN ? AND ?
                        GROUP BY bolge, defter
                    ) e
                    ORDER BY e.bolge ASC, CAST(e.defter AS UNSIGNED) ASC";
            
            $stmt = $db->prepare($sql);
            $stmt->execute([$endDate, $startDate, $endDate, $startDate, $personel_id, $firmaId, $startDate, $endDate]);
            $defterler = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Tanimlamalarda bulunmayan defterler için geçici ID (Composite key) oluştur
            foreach ($defterler as &$d) {
                if (empty($d['id'])) {
                    $d['id'] = "COMP|" . $d['bolge'] . "|" . $d['kod'];
                }
            }

            response(true, $defterler);
            break;

        case 'getDefterSorgu':
            $defterId = $_POST['defter_id'] ?? '';
            $startDate = $_POST['start_date'] ?? '';
            $endDate = $_POST['end_date'] ?? '';
            $firmaId = $_SESSION['firma_id'] ?? 0;

            if (empty($defterId) || empty($startDate) || empty($endDate)) {
                response(false, null, 'Lütfen tüm alanları doldurun.');
            }

            $tur_adi = "";
            $defter_bolge = "";
            $defter_mahalle = "";
            $total_subscribers = 0;

            if (strpos($defterId, 'COMP|') === 0) {
                $parts = explode('|', $defterId);
                $defter_bolge = $parts[1] ?? '';
                $tur_adi = $parts[2] ?? '';
                $defter_mahalle = $tur_adi;
            } else {
                $TanimlamalarModel = new \App\Model\TanimlamalarModel();
                $defterInfo = $TanimlamalarModel->find($defterId);
                if (!$defterInfo) {
                    response(false, null, 'Defter bilgisi bulunamadı.');
                }
                $tur_adi = $defterInfo->tur_adi;
                $defter_bolge = $defterInfo->defter_bolge;
                $defter_mahalle = $defterInfo->defter_mahalle ?: $defterInfo->tur_adi;
                $total_subscribers = $defterInfo->defter_abone_sayisi ?: 0;
            }

            $db = (new \App\Model\Model('endeks_okuma'))->getDb();
            
            // Günlere göre gruplanmış sonuçlar
            $sql = "SELECT tarih, SUM(okunan_abone_sayisi) as count FROM endeks_okuma 
                    WHERE defter = ? AND bolge = ? AND tarih BETWEEN ? AND ? AND firma_id = ? AND silinme_tarihi IS NULL
                    GROUP BY tarih
                    ORDER BY tarih DESC";
            $stmt = $db->prepare($sql);
            $stmt->execute([$tur_adi, $defter_bolge, $startDate, $endDate, $firmaId]);
            $breakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Tüm dönem için durum bazlı özet (Grafik için)
            $sqlStatus = "SELECT sayac_durum as status, SUM(okunan_abone_sayisi) as count 
                          FROM endeks_okuma 
                          WHERE defter = ? AND bolge = ? AND tarih BETWEEN ? AND ? AND firma_id = ? AND silinme_tarihi IS NULL
                          GROUP BY sayac_durum
                          ORDER BY count DESC";
            $stmtStatus = $db->prepare($sqlStatus);
            $stmtStatus->execute([$tur_adi, $defter_bolge, $startDate, $endDate, $firmaId]);
            $statusSummary = $stmtStatus->fetchAll(PDO::FETCH_ASSOC);

            response(true, [
                'name' => $defter_mahalle,
                'code' => $tur_adi,
                'total_subscribers' => $total_subscribers,
                'breakdown' => $breakdown,
                'status_summary' => $statusSummary
            ]);
            break;

        case 'getDefterDailyDetail':
            $defterId = $_POST['defter_id'] ?? '';
            $tarih = $_POST['tarih'] ?? '';
            $firmaId = $_SESSION['firma_id'] ?? 0;

            if (empty($defterId) || empty($tarih)) {
                response(false, null, 'Eksik parametre.');
            }

            $tur_adi = "";
            $defter_bolge = "";
            $defter_mahalle = "";

            if (strpos($defterId, 'COMP|') === 0) {
                $parts = explode('|', $defterId);
                $defter_bolge = $parts[1] ?? '';
                $tur_adi = $parts[2] ?? '';
                $defter_mahalle = $tur_adi; // Composite ID'lerde mahalle adı kod ile aynı
            } else {
                $TanimlamalarModel = new \App\Model\TanimlamalarModel();
                $defterInfo = $TanimlamalarModel->find($defterId);
                if (!$defterInfo) {
                    response(false, null, 'Defter bilgisi bulunamadı.');
                }
                $tur_adi = $defterInfo->tur_adi;
                $defter_bolge = $defterInfo->defter_bolge;
                $defter_mahalle = $defterInfo->defter_mahalle ?: $defterInfo->tur_adi;
            }

            $db = (new \App\Model\Model('endeks_okuma'))->getDb();
            
            // O günün okumalarını durum bazlı grupla
            $sql = "SELECT sayac_durum as status, SUM(okunan_abone_sayisi) as count 
                    FROM endeks_okuma 
                    WHERE defter = ? AND bolge = ? AND tarih = ? AND firma_id = ? AND silinme_tarihi IS NULL
                    GROUP BY sayac_durum
                    ORDER BY count DESC";
            $stmt = $db->prepare($sql);
            $stmt->execute([$tur_adi, $defter_bolge, $tarih, $firmaId]);
            $details = $stmt->fetchAll(PDO::FETCH_ASSOC);

            response(true, [
                'tarih' => $tarih,
                'defter_adi' => $defter_mahalle,
                'defter_kodu' => $tur_adi,
                'details' => $details
            ]);
            break;

        case 'getRecentActivities':
            $PersonelModel = new PersonelModel();
            $db = $PersonelModel->getDb();
            $limit = 10;

            // İzin talepleri
            $izinSql = "SELECT 
                            'izin' as type,
                            id,
                            CASE 
                                WHEN onay_durumu = 'Onaylandı' THEN CONCAT(izin_tipi, ' İzni Onaylandı')
                                WHEN onay_durumu = 'Reddedildi' THEN CONCAT(izin_tipi, ' İzni Reddedildi')
                                WHEN onay_durumu = 'iptal edildi' THEN CONCAT(izin_tipi, ' İzni İptal Edildi')
                                ELSE CONCAT(izin_tipi, ' İzin Talebi')
                            END as title,
                            CONCAT(DATE_FORMAT(baslangic_tarihi, '%d.%m'), ' - ', DATE_FORMAT(bitis_tarihi, '%d.%m'), ' tarihli talebiniz') as description,
                            onay_durumu as status,
                            COALESCE(guncelleme_tarihi, olusturma_tarihi) as activity_date
                        FROM personel_izinleri
                        WHERE personel_id = ? AND silinme_tarihi IS NULL
                        ORDER BY activity_date DESC
                        LIMIT $limit";

            // Avans talepleri
            $avansSql = "SELECT 
                            'avans' as type,
                            id,
                            CASE 
                                WHEN durum = 'onaylandi' THEN 'Avans Talebi Onaylandı'
                                WHEN durum = 'reddedildi' THEN 'Avans Talebi Reddedildi'
                                ELSE 'Avans Talebi Oluşturuldu'
                            END as title,
                            CONCAT(FORMAT(tutar, 0, 'tr_TR'), ' ₺ tutarında avans talebiniz') as description,
                            durum as status,
                            COALESCE(onay_tarihi, talep_tarihi) as activity_date
                        FROM personel_avanslari
                        WHERE personel_id = ? AND silinme_tarihi IS NULL
                        ORDER BY activity_date DESC
                        LIMIT $limit";

            // Genel talepler
            $talepSql = "SELECT 
                            'talep' as type,
                            id,
                            CASE 
                                WHEN durum = 'cozuldu' THEN CONCAT('Talep #', ref_no, ' Çözüldü')
                                WHEN durum = 'devam' THEN CONCAT('Talep #', ref_no, ' İnceleniyor')
                                ELSE CONCAT('Talep #', ref_no, ' Oluşturuldu')
                            END as title,
                            CONCAT(baslik, ' - ', konum) as description,
                            durum as status,
                            COALESCE(cozum_tarihi, olusturma_tarihi) as activity_date
                        FROM personel_talepleri
                        WHERE personel_id = ? AND silinme_tarihi IS NULL
                        ORDER BY activity_date DESC
                        LIMIT $limit";

            // Bordrolar


            // Duyurular ve Etkinlikler
            $duyuruSql = "SELECT
                            'duyuru' as type,
                            id,
                            baslik as title,
                            icerik as description,
                            'yeni' as status,
                            tarih as activity_date,
                            etkinlik_tarihi
                        FROM duyurular
                        WHERE silinme_tarihi IS NULL
                        AND firma_id = ?
                        AND pwa_goster = 1
                        AND durum = 'Yayında'
                        AND (alici_tipi = 'toplu' OR FIND_IN_SET(?, alici_ids))
                        AND (etkinlik_tarihi IS NULL OR DATE(etkinlik_tarihi) >= ?)
                        ORDER BY activity_date DESC
                        LIMIT $limit";

            // Verileri çek
            $activities = [];

            // İzinler
            $stmt = $db->prepare($izinSql);
            $stmt->execute([$personel_id]);
            $izinler = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $activities = array_merge($activities, $izinler);

            // Avanslar
            $stmt = $db->prepare($avansSql);
            $stmt->execute([$personel_id]);
            $avanslar = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $activities = array_merge($activities, $avanslar);

            // Talepler
            $stmt = $db->prepare($talepSql);
            $stmt->execute([$personel_id]);
            $talepler = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $activities = array_merge($activities, $talepler);

            // Bordrolar


            // Duyurular
            $stmt = $db->prepare($duyuruSql);
            $stmt->execute([$_SESSION['firma_id'], $personel_id, date('Y-m-d')]);
            $duyurular = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $activities = array_merge($activities, $duyurular);

            // Tarihe göre sırala (en yeni önce)
            usort($activities, function ($a, $b) {
                return strtotime($b['activity_date']) - strtotime($a['activity_date']);
            });

            // İlk N kaydı al
            $activities = array_slice($activities, 0, $limit);

            // Her etkinlik için formatla
            $formattedActivities = array_map(function ($item) {
                // İkon ve renk belirle
                $iconMap = [
                    'izin' => ['icon' => 'event_available', 'color' => 'blue'],
                    'avans' => ['icon' => 'payments', 'color' => 'green'],
                    'talep' => ['icon' => 'assignment', 'color' => 'orange'],
                    'bordro' => ['icon' => 'receipt_long', 'color' => 'primary'],
                    'duyuru' => ['icon' => 'campaign', 'color' => 'primary']
                ];

                $statusMap = [
                    // İzin durumları
                    'Onaylandı' => ['text' => 'Onaylandı', 'badge' => 'success'],
                    'onaylandi' => ['text' => 'Onaylandı', 'badge' => 'success'],
                    'Reddedildi' => ['text' => 'Reddedildi', 'badge' => 'danger'],
                    'reddedildi' => ['text' => 'Reddedildi', 'badge' => 'danger'],
                    'beklemede' => ['text' => 'Beklemede', 'badge' => 'warning'],
                    'iptal edildi' => ['text' => 'İptal Edildi', 'badge' => 'gray'],
                    // Talep durumları
                    'devam' => ['text' => 'İnceleniyor', 'badge' => 'warning'],
                    'cozuldu' => ['text' => 'Çözüldü', 'badge' => 'success'],
                    // Bordro
                    'tamamlandi' => ['text' => 'Tamamlandı', 'badge' => 'gray'],
                    // Duyuru
                    'yeni' => ['text' => 'Duyuru', 'badge' => 'success']
                ];

                $type = $item['type'];
                $status = strtolower($item['status'] ?? 'beklemede');

                // Göreceli zaman hesapla
                $activityTime = strtotime($item['activity_date']);
                $now = time();
                $diff = $now - $activityTime;

                if ($diff < 60) {
                    $timeAgo = 'Az önce';
                } elseif ($diff < 3600) {
                    $timeAgo = floor($diff / 60) . 'd önce';
                } elseif ($diff < 86400) {
                    $timeAgo = floor($diff / 3600) . 's önce';
                } elseif ($diff < 172800) {
                    $timeAgo = 'Dün';
                } elseif ($diff < 604800) {
                    $timeAgo = floor($diff / 86400) . ' gün önce';
                } else {
                    $timeAgo = date('d M', $activityTime);
                }

                return [
                    'id' => $item['id'],
                    'type' => $type,
                    'icon' => $iconMap[$type]['icon'] ?? 'info',
                    'icon_color' => $iconMap[$type]['color'] ?? 'gray',
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'status' => $status,
                    'status_text' => $statusMap[$status]['text'] ?? ucfirst($status),
                    'status_badge' => $statusMap[$status]['badge'] ?? 'gray',
                    'time_ago' => $timeAgo,
                    'activity_date' => $item['activity_date']
                ];
            }, $activities);

            response(true, $formattedActivities);
            break;

        case 'getEtkinlikSlider':
            $sliderListe = (new \App\Model\DuyuruModel())->getPwaSlider((int) $_SESSION['firma_id'], (int) $personel_id);
            foreach ($sliderListe as &$sliderKayit) {
                $sliderKayit['resim'] = getPwaImageUrl($sliderKayit['resim']);
            }
            unset($sliderKayit);
            response(true, $sliderListe);
            break;

        case 'getAllEtkinlikler':
            $PersonelModel = new PersonelModel();
            $db = $PersonelModel->getDb();

            $duyuruSql = "SELECT id, baslik, icerik, resim, hedef_sayfa, tarih, etkinlik_tarihi
                        FROM duyurular
                        WHERE silinme_tarihi IS NULL 
                        AND pwa_goster = 1
                        AND durum = 'Yayında'
                        AND (alici_tipi = 'toplu' OR FIND_IN_SET(?, alici_ids))
                        ORDER BY id DESC";
            $stmt = $db->prepare($duyuruSql);
            $stmt->execute([$personel_id]);
            $duyurular = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $formattedDuyurular = array_map(function ($d) {
                $tarih_metni = date('d.m.Y H:i', strtotime($d['tarih']));
                $kalan_gun = null;
                $kalan_gun_text = null;
                $gecmis = false;

                if ($d['etkinlik_tarihi']) {
                    $tarih_metni = "Son: " . date('d.m.Y', strtotime($d['etkinlik_tarihi']));

                    $etkinlikDateTime = new DateTime($d['etkinlik_tarihi']);
                    $etkinlikDateTime->setTime(0, 0, 0);
                    $bugun = new DateTime();
                    $bugun->setTime(0, 0, 0);

                    if ($etkinlikDateTime >= $bugun) {
                        $diff = $bugun->diff($etkinlikDateTime);
                        $kalan_gun = $diff->days;
                        $kalan_gun_text = sprintf("%02d", $kalan_gun);
                    } else {
                        $gecmis = true;
                    }
                }

                return [
                    'id' => $d['id'],
                    'baslik' => $d['baslik'],
                    'icerik' => $d['icerik'],
                    'resim' => getPwaImageUrl($d['resim']),
                    'tarih' => $tarih_metni,
                    'kalan_gun' => $kalan_gun_text,
                    'gecmis' => $gecmis,
                    'hedef_sayfa' => $d['hedef_sayfa']
                ];
            }, $duyurular);

            response(true, $formattedDuyurular);
            break;

        // ===== GÖREV TAKİP İŞLEMLERİ =====
        case 'getGorevDurumu':
            $HareketModel = new PersonelHareketleriModel();
            $acikGorev = $HareketModel->getAcikGorev($personel_id);

            $saatlikIzinler = (new PersonelIzinleriModel())->onayliSaatlikIzinler(date('Y-m-d'), date('Y-m-d'), null, (int) $personel_id);
            $saatlikIzin = PersonelIzinleriModel::saatlikIzinDurumu($saatlikIzinler[(int) $personel_id][date('Y-m-d')] ?? []);
            $saatlikIzinYanit = $saatlikIzin ? [
                'durum' => $saatlikIzin['durum'],
                'bas' => $saatlikIzin['bas'],
                'bit' => $saatlikIzin['bit'],
                'bas_dk' => $saatlikIzin['bas_dk'],
                'bit_dk' => $saatlikIzin['bit_dk'],
            ] : null;

            if ($acikGorev) {
                response(true, [
                    'saatlik_izin' => $saatlikIzinYanit,
                    'gorev_var' => true,
                    'baslangic_zamani' => $acikGorev->zaman,
                    'baslangic_saat' => date('H:i', strtotime($acikGorev->zaman)),
                    'baslangic_tarih' => date('d.m.Y', strtotime($acikGorev->zaman)),
                    'konum_enlem' => $acikGorev->konum_enlem,
                    'konum_boylam' => $acikGorev->konum_boylam
                ]);
            } else {
                response(true, [
                    'saatlik_izin' => $saatlikIzinYanit,
                    'gorev_var' => false
                ]);
            }
            break;

        case 'canliKonumGuncelle':
            $HareketModel = new PersonelHareketleriModel();
            if (!$HareketModel->getAcikGorev((int) $personel_id)) {
                response(false, null, 'Canlı konum yalnızca görev açıkken güncellenebilir.');
            }
            $lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);
            $lng = filter_var($_POST['lng'] ?? null, FILTER_VALIDATE_FLOAT);
            $hassasiyet = filter_var($_POST['hassasiyet'] ?? null, FILTER_VALIDATE_FLOAT);
            if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                response(false, null, 'Geçersiz konum bilgisi.');
            }
            $HareketModel->updateCanliKonum(
                (int) $personel_id,
                (int) ($_SESSION['firma_id'] ?? $personel->firma_id ?? 0),
                (float) $lat,
                (float) $lng,
                $hassasiyet === false ? null : (float) $hassasiyet
            );
            response(true, null, 'Canlı konum güncellendi.');
            break;

        case 'checkKonumIstegi':
            $HareketModel = new PersonelHareketleriModel();
            $istekId = $HareketModel->getBekleyenKonumIstegi((int) $personel_id);
            if ($istekId) {
                response(true, ['istek_id' => $istekId]);
            } else {
                response(true, null);
            }
            break;

        case 'yanitlaKonumIstegi':
            $istek_id = $_POST['istek_id'] ?? null;
            $lat = $_POST['lat'] ?? null;
            $lng = $_POST['lng'] ?? null;

            if (!$istek_id || !$lat || !$lng) {
                response(false, null, 'Eksik veri');
            }

            $HareketModel = new PersonelHareketleriModel();
            $result = $HareketModel->respondKonumIstegi((int) $istek_id, (int) $personel_id,
                (int) ($_SESSION['firma_id'] ?? $personel->firma_id ?? 0), (float) $lat, (float) $lng);

            if ($result) {
                try {
                    $degisenAtamalar = (new \App\Model\IhbarModel())->recalculateRecentAutomaticAssignments();
                    $pushService = new PushNotificationService();
                    foreach ($degisenAtamalar as $atananIhbarId => $atananPersonelId) {
                        $pushService->sendToPersonel((int) $atananPersonelId, [
                            'title' => '📍 Yakınınızdaki İhbar',
                            'body' => 'Güncel saha konumlarına göre bir ihbar size yönlendirildi.',
                            'url' => '?page=ihbar&ihbar_id=' . (int) $atananIhbarId . '&tip=gelen'
                        ]);
                    }
                } catch (Exception $e) {
                    error_log('Güncel konum sonrası ihbar hesaplama hatası: ' . $e->getMessage());
                }
                response(true, null, 'Konum iletildi.');
            } else {
                response(false, null, 'Konum iletilemedi.');
            }
            break;

        case 'baslaGorev':
            $konum_enlem = $_POST['konum_enlem'] ?? null;
            $konum_boylam = $_POST['konum_boylam'] ?? null;
            $konum_hassasiyeti = $_POST['konum_hassasiyeti'] ?? null;
            $cihaz_bilgisi = $_POST['cihaz_bilgisi'] ?? $_SERVER['HTTP_USER_AGENT'] ?? null;
            $ip_adresi = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;

            // Konum zorunlu
            if (empty($konum_enlem) || empty($konum_boylam)) {
                response(false, null, 'Konum bilgisi alınamadı. Lütfen konum iznini kontrol edin.');
            }

            // Aktif arac zimmeti olan personel, bugunun sabah KM bildirimini
            // tamamlamadan goreve baslayamaz. Beklemedeki/onayli kayit yeterlidir;
            // reddedilen kayit yeniden girilmelidir.
            $AracZimmetModel = new AracZimmetModel();
            $aktifAracZimmetleri = $AracZimmetModel->getAktifZimmetlerByPersonel($personel_id);
            foreach ($aktifAracZimmetleri as $aktifAracZimmeti) {
                $KmBildirimModel = new AracKmBildirimModel();
                $bugun = date('Y-m-d');
                $sabahKmVar = $KmBildirimModel->hasValidReport(
                    $personel_id,
                    $aktifAracZimmeti->arac_id,
                    $bugun,
                    'sabah'
                );

                if (!$sabahKmVar) {
                    $dun = date('Y-m-d', strtotime('-1 day'));
                    $dunkuAksamKmVar = $KmBildirimModel->hasValidReport(
                        $personel_id,
                        $aktifAracZimmeti->arac_id,
                        $dun,
                        'aksam'
                    );
                    response(false, [
                        'requires_morning_km' => true,
                        'arac_id' => $aktifAracZimmeti->arac_id,
                        'plaka' => $aktifAracZimmeti->plaka,
                        'tarih' => $bugun,
                        'missing_yesterday_evening_km' => $aktifAracZimmeti->zimmet_tarihi <= $dun && !$dunkuAksamKmVar
                    ], $aktifAracZimmeti->plaka . ' plakalı araç için sabah KM bildirimi yapmadan göreve başlayamazsınız.');
                }
            }

            $HareketModel = new PersonelHareketleriModel();

            // Zaten açık görev var mı kontrol
            $acikGorev = $HareketModel->getAcikGorev($personel_id);
            if ($acikGorev) {
                response(false, null, 'Zaten başlamış bir göreviniz var. Önce mevcut görevi bitirin.');
            }

            // Firma ID'yi session'dan al (varsa)
            $firma_id = $_SESSION['firma_id'] ?? null;

            $result = $HareketModel->baslaGorev([
                'personel_id' => $personel_id,
                'konum_enlem' => $konum_enlem,
                'konum_boylam' => $konum_boylam,
                'konum_hassasiyeti' => $konum_hassasiyeti,
                'cihaz_bilgisi' => $cihaz_bilgisi,
                'ip_adresi' => $ip_adresi,
                'firma_id' => $firma_id
            ]);

            if ($result) {
                response(true, [
                    'id' => $result,
                    'baslangic_saat' => date('H:i'),
                    'baslangic_tarih' => date('d.m.Y')
                ], 'Göreve başarıyla başladınız!');
            } else {
                response(false, null, 'Görev başlatılamadı. Lütfen tekrar deneyin.');
            }
            break;

        case 'get-evening-km-status':
            $AracZimmetModel = new AracZimmetModel();
            $aktifAracZimmetleri = $AracZimmetModel->getAktifZimmetlerByPersonel($personel_id);

            if (!$aktifAracZimmetleri) {
                response(true, [
                    'has_active_vehicle' => false,
                    'reported' => true
                ]);
            }

            $KmBildirimModel = new AracKmBildirimModel();
            $eksikAksamZimmeti = null;
            foreach ($aktifAracZimmetleri as $aktifAracZimmeti) {
                if (!$KmBildirimModel->hasValidReport(
                    $personel_id,
                    $aktifAracZimmeti->arac_id,
                    date('Y-m-d'),
                    'aksam'
                )) {
                    $eksikAksamZimmeti = $aktifAracZimmeti;
                    break;
                }
            }
            response(true, [
                'has_active_vehicle' => true,
                'reported' => $eksikAksamZimmeti === null,
                'plaka' => $eksikAksamZimmeti->plaka ?? ($aktifAracZimmetleri[0]->plaka ?? '')
            ]);
            break;

        case 'log-evening-km-skip':
            $AracZimmetModel = new AracZimmetModel();
            $aktifAracZimmetleri = $AracZimmetModel->getAktifZimmetlerByPersonel($personel_id);
            if ($aktifAracZimmetleri) {
                $plakalar = implode(', ', array_map(static fn($zimmet) => (string) $zimmet->plaka, $aktifAracZimmetleri));
                (new \App\Model\SystemLogModel())->logAction(
                    (int) ($_SESSION['user_id'] ?? 0),
                    'Akşam KM Hatırlatması Atlandı',
                    'Personel #' . $personel_id . ', ' . $plakalar . ' plakalı araçlar için akşam KM bildirimini "Şimdi Değil" seçeneğiyle erteledi.',
                    \App\Model\SystemLogModel::LEVEL_INFO
                );
            }
            response(true, null, 'Tercih kaydedildi.');
            break;

        case 'bitirGorev':
            $konum_enlem = $_POST['konum_enlem'] ?? null;
            $konum_boylam = $_POST['konum_boylam'] ?? null;
            $konum_hassasiyeti = $_POST['konum_hassasiyeti'] ?? null;
            $cihaz_bilgisi = $_POST['cihaz_bilgisi'] ?? $_SERVER['HTTP_USER_AGENT'] ?? null;
            $ip_adresi = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;

            // Konum zorunlu
            if (empty($konum_enlem) || empty($konum_boylam)) {
                response(false, null, 'Konum bilgisi alınamadı. Lütfen konum iznini kontrol edin.');
            }

            $HareketModel = new PersonelHareketleriModel();

            // Açık görev var mı kontrol
            $acikGorev = $HareketModel->getAcikGorev($personel_id);
            if (!$acikGorev) {
                response(false, null, 'Bitirilecek aktif bir görev bulunamadı.');
            }

            // Firma ID'yi session'dan al (varsa)
            $firma_id = $_SESSION['firma_id'] ?? null;

            $result = $HareketModel->bitirGorev([
                'personel_id' => $personel_id,
                'konum_enlem' => $konum_enlem,
                'konum_boylam' => $konum_boylam,
                'konum_hassasiyeti' => $konum_hassasiyeti,
                'cihaz_bilgisi' => $cihaz_bilgisi,
                'ip_adresi' => $ip_adresi,
                'firma_id' => $firma_id
            ]);

            if ($result) {
                // Görev süresini hesapla
                $baslangic = new DateTime($acikGorev->zaman);
                $bitis = new DateTime();
                $diff = $baslangic->diff($bitis);
                $sure = '';
                if ($diff->h > 0)
                    $sure .= $diff->h . ' saat ';
                $sure .= $diff->i . ' dakika';

                response(true, [
                    'id' => $result,
                    'bitis_saat' => date('H:i'),
                    'bitis_tarih' => date('d.m.Y'),
                    'calisma_suresi' => $sure
                ], 'Görev başarıyla tamamlandı! Toplam süre: ' . $sure);
            } else {
                response(false, null, 'Görev bitirilemedi. Lütfen tekrar deneyin.');
            }
            break;

        // =====================================================
        // NÖBET İŞLEMLERİ
        // =====================================================
        case 'getNobetler':
            $NobetModel = new \App\Model\NobetModel();
            $yil = $_POST['yil'] ?? date('Y');
            $ay = $_POST['ay'] ?? date('m');
            $firma_id = $personel->firma_id ?? $_SESSION['firma_id'] ?? null;

            $SettingsModel = new \App\Model\SettingsModel();
            $settings = $SettingsModel->getAllSettingsAsKeyValue($firma_id);
            $include_deleted = ($settings['nobet_silinmis_goster'] ?? '0') === '1';

            $baslangic = "$yil-" . str_pad($ay, 2, '0', STR_PAD_LEFT) . "-01";
            $bitis = date('Y-m-t', strtotime($baslangic));

            $nobetler = $NobetModel->getPersonelNobetleri($personel_id, $baslangic, $bitis, $include_deleted, true);

            $data = [];
            foreach ($nobetler as $nobet) {
                $data[] = [
                    'id' => $nobet->id,
                    'nobet_tarihi' => $nobet->nobet_tarihi,
                    'baslangic_saati' => $nobet->baslangic_saati,
                    'bitis_saati' => $nobet->bitis_saati,
                    'nobet_tipi' => $nobet->nobet_tipi,
                    'aciklama' => $nobet->aciklama,
                    'silinmis_mi' => !empty($nobet->silinme_tarihi),
                    'durum' => $nobet->durum ?? 'aktif'
                ];
            }

            response(true, $data);
            break;

        case 'getNobetTalepleri':
            $NobetModel = new \App\Model\NobetModel();
            $talepler = $NobetModel->getPersonelDegisimTalepleri($personel_id, 'hepsi');

            $data = [];
            foreach ($talepler as $talep) {
                $talepTipi = ($talep->talep_edilen_id == $personel_id) ? 'gelen' : 'giden';

                $data[] = [
                    'id' => $talep->id,
                    'nobet_id' => $talep->nobet_id,
                    'nobet_tarihi' => $talep->nobet_tarihi,
                    'talep_eden_adi' => $talep->talep_eden_adi,
                    'talep_edilen_adi' => $talep->talep_edilen_adi,
                    'durum' => $talep->durum,
                    'aciklama' => $talep->aciklama,
                    'talep_tarihi' => $talep->talep_tarihi,
                    'talep_tipi' => $talepTipi
                ];
            }

            response(true, $data);
            break;

        case 'getNobetPersonelleri':
            $firma_id = $personel->firma_id ?? $_SESSION['firma_id'] ?? null;

            // Aynı firmadaki diğer personelleri getir (doğrudan SQL sorgusu)
            $db = new \App\Core\Db();
            $sql = "SELECT id, adi_soyadi, departman FROM personel 
                    WHERE firma_id = :firma_id 
                    AND aktif_mi = 1 
                    AND silinme_tarihi IS NULL 
                    AND id != :personel_id 
                    AND (disardan_sigortali = 0 OR FIND_IN_SET('nobet', gorunum_modulleri))
                    AND (departman LIKE '%Kesme%' OR departman LIKE '%Açma%')
                    ORDER BY adi_soyadi ASC";
            $stmt = $db->db->prepare($sql);
            $stmt->execute([':firma_id' => $firma_id, ':personel_id' => $personel_id]);
            $personeller = $stmt->fetchAll(PDO::FETCH_OBJ);

            $data = [];
            foreach ($personeller as $p) {
                $data[] = [
                    'id' => $p->id,
                    'adi_soyadi' => $p->adi_soyadi,
                    'departman' => $p->departman
                ];
            }

            response(true, $data);
            break;

        case 'createNobetDegisimTalebi':
            $NobetModel = new \App\Model\NobetModel();
            $nobet_id = $_POST['nobet_id'] ?? null;
            $talep_edilen_id = $_POST['talep_edilen_id'] ?? null;
            $aciklama = $_POST['aciklama'] ?? null;

            if (!$nobet_id || !$talep_edilen_id) {
                response(false, null, 'Gerekli alanlar eksik.');
            }

            // Nöbetin bu personele ait olduğunu kontrol et
            $nobet = $NobetModel->find($nobet_id);
            if (!$nobet || $nobet->personel_id != $personel_id) {
                response(false, null, 'Bu nöbet size ait değil.');
            }

            // Nöbet tarihi geçmiş mi kontrol et
            if (strtotime($nobet->nobet_tarihi) < strtotime('today')) {
                response(false, null, 'Geçmiş tarihli nöbetler için talep oluşturamazsınız.');
            }

            // Zaten bekleyen bir talep var mı?
            if ($NobetModel->hasPendingDegisimTalebi($nobet_id, $personel_id)) {
                response(false, null, 'Bu nöbet için zaten bekleyen bir değişim talebiniz bulunuyor. Mevcut talebi iptal edip yenisini oluşturabilirsiniz.');
            }

            $result = $NobetModel->createDegisimTalebi([
                'nobet_id' => $nobet_id,
                'talep_eden_id' => $personel_id,
                'talep_edilen_id' => $talep_edilen_id,
                'aciklama' => $aciklama
            ]);

            if ($result) {
                // Karşı tarafa bildirim gönder
                try {
                    $NobetModel->sendDegisimTalepBildirimi($talep_edilen_id, $personel->adi_soyadi, $nobet->nobet_tarihi);
                } catch (Exception $e) {
                    // Bildirim hatası ana işlemi etkilemesin
                }

                response(true, ['id' => $result], 'Değişim talebiniz oluşturuldu. Karşı tarafın onayı bekleniyor.');
            } else {
                response(false, null, 'Talep oluşturulamadı.');
            }
            break;

        case 'onaylaNobetDegisimTalebi':
            $NobetModel = new \App\Model\NobetModel();
            $talep_id = $_POST['talep_id'] ?? null;

            if (!$talep_id) {
                response(false, null, 'Talep ID gerekli.');
            }

            // Talebin bu personele geldiğini kontrol et
            $sql = "SELECT dt.*, n.nobet_tarihi FROM nobet_degisim_talepleri dt 
                    LEFT JOIN nobetler n ON dt.nobet_id = n.id 
                    WHERE dt.id = :id AND dt.talep_edilen_id = :pid AND dt.durum = 'beklemede'";
            $db = new \App\Core\Db();
            $stmt = $db->db->prepare($sql);
            $stmt->execute([':id' => $talep_id, ':pid' => $personel_id]);
            $talep = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$talep) {
                response(false, null, 'Bu talep size ait değil veya zaten işlem görmüş.');
            }

            $result = $NobetModel->onaylaPersonelTalebi($talep_id);

            if ($result) {
                // Yöneticiye mail ve bildirim
                try {
                    $BildirimModel = new BildirimModel();
                    $BildirimModel->createNotificationWithPush(
                        1, // Admin user_id
                        'Nöbet Değişim Talebi Onayı Bekliyor',
                        $personel->adi_soyadi . " nöbet değişim talebini onayladı. Yönetici onayı bekleniyor.",
                        'index?p=nobet/list',
                        'bell',
                        'primary',
                        UserNotificationPreferenceModel::TYPE_SHIFT
                    );
                } catch (Exception $e) {
                }

                response(true, null, 'Talebi onayladınız. Yönetici onayı bekleniyor.');
            } else {
                response(false, null, 'Onaylama işlemi başarısız.');
            }
            break;

        case 'reddetNobetDegisimTalebi':
            $NobetModel = new \App\Model\NobetModel();
            $talep_id = $_POST['talep_id'] ?? null;

            if (!$talep_id) {
                response(false, null, 'Talep ID gerekli.');
            }

            // Talebin bu personele geldiğini kontrol et
            $db = new \App\Core\Db();
            $sql = "SELECT * FROM nobet_degisim_talepleri WHERE id = :id AND talep_edilen_id = :pid AND durum = 'beklemede'";
            $stmt = $db->db->prepare($sql);
            $stmt->execute([':id' => $talep_id, ':pid' => $personel_id]);
            $talep = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$talep) {
                response(false, null, 'Bu talep size ait değil veya zaten işlem görmüş.');
            }

            $result = $NobetModel->reddetTalebi($talep_id, $personel_id, 'Personel tarafından reddedildi');

            if ($result) {
                // Talep edene bildirim
                try {
                    $NobetModel->sendDegisimSonucBildirimi($talep->talep_eden_id, 'reddedildi', '');
                } catch (Exception $e) {
                }

                response(true, null, 'Talebi reddettiniz.');
            } else {
                response(false, null, 'Reddetme işlemi başarısız.');
            }
            break;

        case 'iptalNobetDegisimTalebi':
            $NobetModel = new \App\Model\NobetModel();
            $talep_id = $_POST['talep_id'] ?? null;

            if (!$talep_id) {
                response(false, null, 'Talep ID gerekli.');
            }

            $result = $NobetModel->iptalDegisimTalebi($talep_id, $personel_id);

            if ($result) {
                response(true, null, 'Değişim talebiniz iptal edildi.');
            } else {
                response(false, null, 'Talep iptal edilemedi veya zaten onaylanmış/iptal edilmiş.');
            }
            break;

        case 'updateNobetDegisimTalebi':
            $NobetModel = new \App\Model\NobetModel();
            $talep_id = $_POST['talep_id'] ?? null;
            $talep_edilen_id = $_POST['talep_edilen_id'] ?? null;
            $aciklama = $_POST['aciklama'] ?? null;

            if (!$talep_id || !$talep_edilen_id) {
                response(false, null, 'Gerekli alanlar eksik.');
            }

            // Talebin bu personele ait ve beklemede olduğunu kontrol et
            $db = new \App\Core\Db();
            $sql = "SELECT id FROM nobet_degisim_talepleri WHERE id = :id AND talep_eden_id = :pid AND durum = 'beklemede'";
            $stmt = $db->db->prepare($sql);
            $stmt->execute([':id' => $talep_id, ':pid' => $personel_id]);
            if (!$stmt->fetch()) {
                response(false, null, 'Bu talep güncellenemez.');
            }

            $result = $NobetModel->updateDegisimTalebi($talep_id, [
                'talep_edilen_id' => $talep_edilen_id,
                'aciklama' => $aciklama
            ]);

            if ($result) {
                response(true, null, 'Değişim talebiniz güncellendi.');
            } else {
                response(false, null, 'Talep güncellenemedi.');
            }
            break;

        case 'createNobetMazeretBildirimi':
            $NobetModel = new \App\Model\NobetModel();
            $nobet_id = $_POST['nobet_id'] ?? null;
            $aciklama = $_POST['aciklama'] ?? null;

            if (!$nobet_id || !$aciklama) {
                response(false, null, 'Gerekli alanlar eksik.');
            }

            // Nöbetin bu personele ait olduğunu kontrol et
            $nobet = $NobetModel->find($nobet_id);
            if (!$nobet || $nobet->personel_id != $personel_id) {
                response(false, null, 'Bu nöbet size ait değil.');
            }

            // Nöbet durumunu mazeret_bildirildi olarak güncelle
            $result = $NobetModel->updateNobet($nobet_id, [
                'durum' => 'mazeret_bildirildi',
                'mazeret_aciklama' => $aciklama,
                'mazeret_tarihi' => date('Y-m-d H:i:s')
            ]);

            if ($result) {
                // Yöneticiye mail ve bildirim
                try {
                    $BildirimModel = new BildirimModel();
                    $tarihFormatli = date('d.m.Y', strtotime($nobet->nobet_tarihi));
                    $BildirimModel->createNotificationWithPush(
                        1, // Admin user_id
                        'Nöbet Mazeret Bildirimi',
                        $personel->adi_soyadi . ", $tarihFormatli tarihli nöbeti için mazeret bildirdi: " . mb_substr($aciklama, 0, 100),
                        'index?p=nobet/list',
                        'bell',
                        'primary',
                        UserNotificationPreferenceModel::TYPE_SHIFT
                    );

                    // Mail gönder - Admin kullanıcıları doğrudan sorgula
                    $dbMail = new \App\Core\Db();
                    $sqlMail = "SELECT email FROM users WHERE role = 'admin' AND email IS NOT NULL AND email != ''";
                    $stmtMail = $dbMail->db->prepare($sqlMail);
                    $stmtMail->execute();
                    $adminler = $stmtMail->fetchAll(PDO::FETCH_OBJ);
                    foreach ($adminler as $admin) {
                        if ($admin->email) {
                            MailGonderService::gonder(
                                [$admin->email],
                                'Nöbet Mazeret Bildirimi - ' . $personel->adi_soyadi,
                                "<p><strong>{$personel->adi_soyadi}</strong>, <strong>$tarihFormatli</strong> tarihli nöbeti için mazeret bildirdi.</p><p><strong>Mazeret:</strong> $aciklama</p>"
                            );
                        }
                    }
                } catch (Exception $e) {
                    error_log("Nöbet mazeret bildirim hatası: " . $e->getMessage());
                }

                response(true, null, 'Mazeret bildiriminiz yöneticiye iletildi.');
            } else {
                response(false, null, 'Mazeret bildirimi kaydedilemedi.');
            }
            break;

        // ============ Nöbet Talep İşlemleri ============
        case 'getMusaitNobetGunleri':
            $yil = $_POST['yil'] ?? date('Y');
            $ay = $_POST['ay'] ?? date('m');
            $firma_id = $personel->firma_id ?? $_SESSION['firma_id'] ?? null;

            $baslangic = "$yil-" . str_pad($ay, 2, '0', STR_PAD_LEFT) . "-01";
            $bitis = date('Y-m-t', strtotime($baslangic));

            $NobetModel = new \App\Model\NobetModel();
            $db = new \App\Core\Db();

            // Bu personelin atanmış nöbetlerini getir (aktif olanlar - durum NULL veya standart)
            $sql = "SELECT DISTINCT nobet_tarihi FROM nobetler 
                    WHERE firma_id = :firma_id 
                    AND personel_id = :personel_id
                    AND nobet_tarihi BETWEEN :bas AND :bit 
                    AND silinme_tarihi IS NULL
                    AND (durum IS NULL OR durum NOT IN ('talep_edildi', 'reddedildi'))";
            $stmt = $db->db->prepare($sql);
            $stmt->execute([':firma_id' => $firma_id, ':personel_id' => $personel_id, ':bas' => $baslangic, ':bit' => $bitis]);
            $assignedDays = $stmt->fetchAll(PDO::FETCH_COLUMN);

            // Bu personelin bekleyen nöbet taleplerini getir (nobetler tablosundan)
            $requestedDays = $NobetModel->getPersonelBekleyenTalepTarihleri($personel_id);

            $allDays = [];
            $gunler_tr = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];

            $current = strtotime($baslangic);
            $end = strtotime($bitis);
            $today = strtotime(date('Y-m-d'));

            while ($current <= $end) {
                $date = date('Y-m-d', $current);
                // Sadece bugün ve sonrası, atanmamış ve talep edilmemiş günleri getir
                if ($current >= $today && !in_array($date, $assignedDays) && !in_array($date, $requestedDays)) {
                    $allDays[] = [
                        'tarih' => $date,
                        'formatli' => date('d.m.Y', $current),
                        'gun' => date('d', $current),
                        'gun_adi' => $gunler_tr[date('w', $current)]
                    ];
                }
                $current = strtotime("+1 day", $current);
            }
            response(true, $allDays);
            break;

        case 'getBireyselNobetTalepleri':
            $yil = $_POST['yil'] ?? date('Y');
            $ay = $_POST['ay'] ?? date('m');
            $baslangic = "$yil-" . str_pad($ay, 2, '0', STR_PAD_LEFT) . "-01";
            $bitis = date('Y-m-t', strtotime($baslangic));

            $NobetModel = new \App\Model\NobetModel();
            $talepler = $NobetModel->getPersonelBekleyenTalepler($personel_id, $baslangic, $bitis);

            response(true, $talepler);
            break;

        case 'iptalEtNobetTalebi':
            $talep_id = $_POST['talep_id'] ?? null;
            if (!$talep_id)
                response(false, null, 'Talep ID gerekli.');

            $NobetModel = new \App\Model\NobetModel();
            $result = $NobetModel->iptalNobetTalebi($talep_id, $personel_id);

            if ($result) {
                response(true, null, 'Nöbet talebi iptal edildi.');
            } else {
                response(false, null, 'İşlem başarısız.');
            }
            break;

        case 'createYeniNobetTalebi':
            $tarih_string = $_POST['tarih'] ?? '';
            $aciklama = $_POST['aciklama'] ?? '';

            if (empty($tarih_string)) {
                response(false, null, 'Lütfen en az bir tarih seçiniz.');
            }

            $tarihler = explode(',', $tarih_string);
            $NobetModel = new \App\Model\NobetModel();
            $firma_id = $personel->firma_id ?? $_SESSION['firma_id'] ?? null;
            $success_count = 0;

            foreach ($tarihler as $tarih) {
                $tarih = trim($tarih);
                if (empty($tarih))
                    continue;

                $result = $NobetModel->addNobetTalebi([
                    'firma_id' => $firma_id,
                    'personel_id' => $personel_id,
                    'nobet_tarihi' => $tarih,
                    'aciklama' => $aciklama
                ]);

                if ($result) {
                    $success_count++;
                }
            }

            if ($success_count > 0) {
                // Yöneticiye bildirim
                try {
                    $BildirimModel = new BildirimModel();
                    $tarih_sayisi = count($tarihler);
                    $mesaj = ($personel->adi_soyadi ?? 'Bir personel') . ", $tarih_sayisi farklı gün için nöbet talep etti.";

                    if ($tarih_sayisi == 1) {
                        $tarihFormatli = date('d.m.Y', strtotime($tarihler[0]));
                        $mesaj = ($personel->adi_soyadi ?? 'Bir personel') . ", $tarihFormatli tarihi için nöbet talep etti.";
                    }

                    $BildirimModel->createNotificationWithPush(
                        1,
                        'Yeni Nöbet Talebi',
                        $mesaj,
                        'index?p=nobet/talepler#talepler',
                        'calendar',
                        'info',
                        UserNotificationPreferenceModel::TYPE_SHIFT
                    );
                } catch (Exception $e) {
                }

                response(true, null, "$success_count adet nöbet talebiniz iletildi. Yönetici onayı bekleniyor.");
            } else {
                response(false, null, 'Talepler oluşturulamadı.');
            }
            break;

        // =====================================================
        // CANLI DESTEK İŞLEMLERİ
        // =====================================================
        case 'check-chat':
            $DestekModel = new \App\Model\DestekModel();
            $destekFirmaId = $personel->firma_id ?? ($_SESSION['firma_id'] ?? null);
            $isWorkingHours = $DestekModel->isWorkingHours($destekFirmaId);
            $outOfHoursMsg = $DestekModel->getOutOfHoursMessage($destekFirmaId);
            $Settings = new \App\Model\SettingsModel();
            $adminDurum = $Settings->getSettings('canli_destek_admin_durum', $destekFirmaId) ?: 'cevrimici';

            // Aktif konuşma var mı? (yeni oluşturma!)
            $existing = $DestekModel->getActiveConversation($personel_id);
            if ($existing) {
                $messages = $DestekModel->getMessages($existing->id);
                $DestekModel->markMessagesAsRead($existing->id, 'personel');
                response(true, [
                    'has_conversation' => true,
                    'konusma_id' => $existing->id,
                    'messages' => $messages,
                    'is_working_hours' => $isWorkingHours,
                    'out_of_hours_message' => $outOfHoursMsg,
                    'admin_durum' => $adminDurum
                ]);
            } else {
                response(true, [
                    'has_conversation' => false,
                    'is_working_hours' => $isWorkingHours,
                    'out_of_hours_message' => $outOfHoursMsg,
                    'admin_durum' => $adminDurum
                ]);
            }
            break;

        case 'start-chat':
            $DestekModel = new \App\Model\DestekModel();
            $destekFirmaId = $personel->firma_id ?? ($_SESSION['firma_id'] ?? null);
            $konu = $_POST['konu'] ?? 'Destek Talebi';
            $isWorkingHours = $DestekModel->isWorkingHours($destekFirmaId);
            $outOfHoursMsg = $DestekModel->getOutOfHoursMessage($destekFirmaId);

            if (!$isWorkingHours) {
                response(false, ['is_working_hours' => false, 'out_of_hours_message' => $outOfHoursMsg], 'Mesai saatleri dışında yeni destek talebi başlatılamaz.');
                break;
            }

            $Settings = new \App\Model\SettingsModel();
            $adminDurum = $Settings->getSettings('canli_destek_admin_durum', $destekFirmaId) ?: 'cevrimici';

            // Aktif konuşma var mı?
            $existing = $DestekModel->getActiveConversation($personel_id);
            if ($existing) {
                $messages = $DestekModel->getMessages($existing->id);
                $DestekModel->markMessagesAsRead($existing->id, 'personel');
                response(true, [
                    'konusma_id' => $existing->id,
                    'messages' => $messages,
                    'is_new' => false,
                    'is_working_hours' => $isWorkingHours,
                    'out_of_hours_message' => $outOfHoursMsg,
                    'admin_durum' => $adminDurum
                ]);
                break;
            }

            // Yeni konuşma başlat
            $konusmaId = $DestekModel->startConversation($personel_id, $konu);

            // Hoşgeldin mesajı
            $DestekModel->sendSystemMessage($konusmaId, 'Merhaba ' . ($personel->adi_soyadi ?? '') . '! 👋 Size nasıl yardımcı olabiliriz?');

            // Mesai dışı kontrolü
            if (!$DestekModel->isWorkingHours($destekFirmaId)) {
                $DestekModel->sendSystemMessage($konusmaId, $DestekModel->getOutOfHoursMessage($destekFirmaId));
            }

            $messages = $DestekModel->getMessages($konusmaId);

            // Yöneticiye bildirim
            try {
                $BildirimModel = new \App\Model\BildirimModel();
                $BildirimModel->createNotificationWithPush(
                    1,
                    'Yeni Destek Talebi',
                    ($personel->adi_soyadi ?? 'Bir personel') . ' canlı destek başlattı.',
                    'index.php?p=home',
                    'chat',
                    'info',
                    UserNotificationPreferenceModel::TYPE_SUPPORT
                );
            } catch (Exception $e) {
            }

            response(true, [
                'konusma_id' => $konusmaId,
                'messages' => $messages,
                'is_new' => true,
                'admin_durum' => $adminDurum
            ]);
            break;

        case 'send-chat-message':
            $DestekModel = new \App\Model\DestekModel();
            $konusmaId = (int) ($_POST['konusma_id'] ?? 0);
            $mesaj = trim($_POST['mesaj'] ?? '');

            if (!$DestekModel->isWorkingHours()) {
                response(false, ['is_working_hours' => false, 'out_of_hours_message' => $DestekModel->getOutOfHoursMessage()], 'Mesai saatleri dışında mesaj gönderilemez.');
                break;
            }

            if (!$konusmaId || empty($mesaj)) {
                response(false, null, 'Mesaj boş olamaz');
                break;
            }

            // Kapalı/çözülmüş konuşmaya mesaj göndermeyi engelle
            $conversation = $DestekModel->getConversation($konusmaId);
            if ($conversation && in_array($conversation->durum, ['kapali', 'cozuldu'])) {
                response(false, null, 'Bu konuşma kapatılmış. Yeni bir destek talebi oluşturabilirsiniz.');
                break;
            }

            $mesajId = $DestekModel->sendMessage($konusmaId, [
                'tip' => 'personel',
                'id' => $personel_id
            ], $mesaj);

            // Mesai dışıysa ve ilk mesajsa otomatik yanıt gönder (sadece ilk mesajda)
            $conversation = $DestekModel->getConversation($konusmaId);
            if (!$DestekModel->isWorkingHours()) {
                // Son 5 dakika içinde sistem mesajı gönderilmiş mi?
                $recentMessages = $DestekModel->getMessages($konusmaId);
                $hasSysMsg = false;
                foreach ($recentMessages as $m) {
                    if (
                        $m->gonderen_tip === 'sistem' &&
                        strtotime($m->created_at) > strtotime('-5 minutes')
                    ) {
                        $hasSysMsg = true;
                        break;
                    }
                }
                if (!$hasSysMsg) {
                    $DestekModel->sendSystemMessage($konusmaId, $DestekModel->getOutOfHoursMessage());
                }
            } else {
                // Mesai içindeyiz, yönetici durumunu kontrol et
                $Settings = new \App\Model\SettingsModel();
                $adminDurum = $Settings->getSettings('canli_destek_admin_durum') ?: 'cevrimici';

                if ($adminDurum !== 'cevrimici') {
                    // Son 5 dakika içinde sistem mesajı gönderilmiş mi?
                    $recentMessages = $DestekModel->getMessages($konusmaId);
                    $hasSysMsg = false;
                    foreach ($recentMessages as $m) {
                        if (
                            $m->gonderen_tip === 'sistem' &&
                            strtotime($m->created_at) > strtotime('-5 minutes')
                        ) {
                            $hasSysMsg = true;
                            break;
                        }
                    }
                    if (!$hasSysMsg) {
                        $durumLabel = $adminDurum === 'mesgul' ? 'meşgul' : 'çevrimdışı';
                        $sysMsg = "🕐 Şu anda destek ekibimiz {$durumLabel}. Mesajınız bize ulaştı, müsait olunduğunda yanıt verilecektir.";
                        $DestekModel->sendSystemMessage($konusmaId, $sysMsg);
                    }
                }
            }

            $opponentLastReadId = $DestekModel->getOpponentLastReadId($konusmaId, 'personel');

            response(true, [
                'message_id' => $mesajId,
                'opponent_last_read_id' => $opponentLastReadId
            ]);
            break;

        case 'get-chat-messages':
            $DestekModel = new \App\Model\DestekModel();
            $konusmaId = (int) ($_POST['konusma_id'] ?? 0);
            $afterId = (int) ($_POST['after_id'] ?? 0);

            if (!$konusmaId) {
                response(false, null, 'Konuşma ID gerekli');
                break;
            }

            $messages = $DestekModel->getMessages($konusmaId, $afterId);
            $DestekModel->markMessagesAsRead($konusmaId, 'personel');

            $isWorkingHours = $DestekModel->isWorkingHours();
            $outOfHoursMsg = $DestekModel->getOutOfHoursMessage();

            $opponentLastReadId = $DestekModel->getOpponentLastReadId($konusmaId, 'personel');

            $Settings = new \App\Model\SettingsModel();
            $adminDurum = $Settings->getSettings('canli_destek_admin_durum') ?: 'cevrimici';

            response(true, [
                'messages' => $messages,
                'is_working_hours' => $isWorkingHours,
                'out_of_hours_message' => $outOfHoursMsg,
                'opponent_last_read_id' => $opponentLastReadId,
                'admin_durum' => $adminDurum
            ]);
            break;

        case 'poll-chat':
            $DestekModel = new \App\Model\DestekModel();
            $konusmaId = (int) ($_POST['konusma_id'] ?? 0);
            $afterId = (int) ($_POST['after_id'] ?? 0);

            if (!$konusmaId) {
                response(false, null, 'Konuşma ID gerekli');
                break;
            }

            $newMessages = $DestekModel->getMessages($konusmaId, $afterId);
            if (!empty($newMessages)) {
                $DestekModel->markMessagesAsRead($konusmaId, 'personel');
            }

            $opponentLastReadId = $DestekModel->getOpponentLastReadId($konusmaId, 'personel');
            $Settings = new \App\Model\SettingsModel();
            $adminDurum = $Settings->getSettings('canli_destek_admin_durum') ?: 'cevrimici';

            response(true, [
                'messages' => $newMessages,
                'has_new' => !empty($newMessages),
                'opponent_last_read_id' => $opponentLastReadId,
                'admin_durum' => $adminDurum
            ]);
            break;

        case 'get-chat-unread':
            $DestekModel = new \App\Model\DestekModel();
            $unread = $DestekModel->getUnreadForPersonel($personel_id);
            response(true, ['count' => $unread]);
            break;

        case 'get-chat-history':
            $DestekModel = new \App\Model\DestekModel();
            $conversations = $DestekModel->getConversationHistory($personel_id, 20);
            response(true, ['conversations' => $conversations]);
            break;

        case 'send-chat-image':
            $DestekModel = new \App\Model\DestekModel();
            $konusmaId = (int) ($_POST['konusma_id'] ?? 0);

            if (!$konusmaId) {
                response(false, null, 'Konuşma ID gerekli');
                break;
            }

            if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                response(false, null, 'Resim dosyası gerekli');
                break;
            }

            // Dosya yükleme
            $uploadDir = dirname(dirname(__DIR__)) . '/uploads/destek/';
            if (!is_dir($uploadDir))
                mkdir($uploadDir, 0755, true);

            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $_FILES['image']['tmp_name']);
            finfo_close($finfo);

            if (!in_array($mimeType, $allowedTypes)) {
                response(false, null, 'Sadece resim dosyaları yüklenebilir');
                break;
            }

            if ($_FILES['image']['size'] > 5 * 1024 * 1024) {
                response(false, null, 'Dosya boyutu 5MB\'dan büyük olamaz');
                break;
            }

            $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $fileName = 'chat_' . uniqid() . '_' . time() . '.' . $ext;
            $filePath = $uploadDir . $fileName;

            if (!move_uploaded_file($_FILES['image']['tmp_name'], $filePath)) {
                response(false, null, 'Dosya yüklenirken hata oluştu');
                break;
            }

            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'];
            $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
            $relPath = str_replace($docRoot, '', $uploadDir);
            $relPath = '/' . ltrim(str_replace('\\', '/', $relPath), '/');
            $fileUrl = "{$protocol}://{$host}{$relPath}{$fileName}";

            $mesajId = $DestekModel->sendMessage($konusmaId, [
                'tip' => 'personel',
                'id' => $personel_id
            ], '📷 Resim', $fileUrl, $mimeType);

            $opponentLastReadId = $DestekModel->getOpponentLastReadId($konusmaId, 'personel');

            response(true, [
                'message_id' => $mesajId,
                'file_url' => $fileUrl,
                'opponent_last_read_id' => $opponentLastReadId
            ]);
            break;

        case 'close-chat':
            $DestekModel = new \App\Model\DestekModel();
            $konusmaId = (int) ($_POST['konusma_id'] ?? 0);

            if (!$konusmaId) {
                response(false, null, 'Konuşma ID gerekli');
                break;
            }

            $DestekModel->updateStatus($konusmaId, 'kapali');
            $DestekModel->sendSystemMessage($konusmaId, '🔒 Konuşma ' . trim((string) ($personel->adi_soyadi ?? 'Personel')) . ' (personel) tarafından kapatıldı.');

            response(true, null, 'Konuşma kapatıldı');
            break;



        case 'update-chat-status':
            $DestekModel = new \App\Model\DestekModel();
            $konusmaId = (int) ($_POST['konusma_id'] ?? 0);
            $durum = $_POST['durum'] ?? '';

            if (!$konusmaId) {
                response(false, null, 'Konuşma ID gerekli');
                break;
            }

            if (!in_array($durum, ['cozuldu', 'kapali'])) {
                response(false, null, 'Geçersiz durum');
                break;
            }

            $DestekModel->updateStatus($konusmaId, $durum);

            if ($durum === 'cozuldu') {
                $DestekModel->sendSystemMessage($konusmaId, '✅ Konuşma ' . trim((string) ($personel->adi_soyadi ?? 'Personel')) . ' (personel) tarafından çözüldü olarak işaretlendi.');
            } else {
                $DestekModel->sendSystemMessage($konusmaId, '🔒 Konuşma ' . trim((string) ($personel->adi_soyadi ?? 'Personel')) . ' (personel) tarafından kapatıldı.');
            }

            response(true, null, $durum === 'cozuldu' ? 'Konuşma çözüldü' : 'Konuşma kapatıldı');
            break;

        case 'get-admin-status':
            $settingsModel = new \App\Model\SettingsModel();
            $adminStatus = $settingsModel->getSettings('canli_destek_admin_durum') ?: 'cevrimici';
            response(true, ['status' => $adminStatus]);
            break;

        // ===== Zimmet İşlemleri =====
        case 'getZimmetler':
            $ZimmetModel = new \App\Model\DemirbasZimmetModel();
            $zimmetler = $ZimmetModel->getByPersonel($personel_id);

            $AracZimmetModel = new \App\Model\AracZimmetModel();
            $aracZimmetler = $AracZimmetModel->getByPersonel($personel_id);

            $data = [];

            // Demirbaş Zimmetleri
            $gecmisSayac = 0;
            foreach ($zimmetler as $item) {
                if ($item->durum !== 'teslim' && ++$gecmisSayac > 50) {
                    continue;
                }
                $durum_map = [
                    'teslim' => ['text' => 'Zimmetli', 'color' => 'amber'],
                    'iade' => ['text' => 'İade Edildi', 'color' => 'emerald'],
                    'kayip' => ['text' => 'Kayıp', 'color' => 'rose'],
                    'arizali' => ['text' => 'Arızalı', 'color' => 'slate']
                ];

                $durum = $durum_map[$item->durum] ?? ['text' => $item->durum, 'color' => 'primary'];

                $data[] = [
                    'id' => $item->id,
                    'type' => 'demirbas',
                    'is_encrypted' => \App\Helper\Security::encrypt($item->id),
                    'demirbas_adi' => $item->demirbas_adi,
                    'demirbas_no' => $item->demirbas_no,
                    'kategori' => $item->kategori_adi,
                    'marka_model' => trim(($item->marka ?? '') . ' ' . ($item->model ?? '')),
                    'seri_no' => $item->seri_no,
                    'miktar' => $item->teslim_miktar,
                    'teslim_tarihi' => date('d.m.Y', strtotime($item->teslim_tarihi)),
                    'durum' => $item->durum,
                    'durum_text' => $durum['text'],
                    'durum_color' => $durum['color']
                ];
            }

            // Araç Zimmetleri
            $zimmetDevirModel = new ZimmetDevirModel();
            $aktifDevirHaritasi = $zimmetDevirModel->getAktifDevirHaritasi(ZimmetDevirModel::TUR_ARAC);
            $bekleyenDevirHaritasi = $zimmetDevirModel->getBekleyenTalepHaritasi(ZimmetDevirModel::TUR_ARAC);
            foreach ($aracZimmetler as $item) {
                $aktifDevir = $item->durum === 'aktif' ? ($aktifDevirHaritasi[(int) $item->id] ?? null) : null;
                $bekleyenDevir = $item->durum === 'aktif' ? ($bekleyenDevirHaritasi[(int) $item->id] ?? null) : null;
                $data[] = [
                    'zimmet_token' => Security::encrypt((int) $item->id),
                    'gecici_kimde' => $aktifDevir->alan_personel_adi ?? null,
                    'gecici_bekleyen' => $bekleyenDevir->alan_personel_adi ?? null,
                    'id' => $item->id,
                    'type' => 'arac',
                    'is_encrypted' => \App\Helper\Security::encrypt($item->id),
                    'demirbas_adi' => $item->plaka,
                    'demirbas_no' => 'ARAÇ',
                    'kategori' => 'Taşıt',
                    'marka_model' => trim(($item->marka ?? '') . ' ' . ($item->model ?? '')),
                    'seri_no' => $item->plaka,
                    'miktar' => 1,
                    'teslim_km' => $item->teslim_km !== null ? (int) $item->teslim_km : null,
                    'teslim_tarihi' => date('d.m.Y', strtotime($item->zimmet_tarihi)),
                    'durum' => $item->durum === 'aktif' ? 'teslim' : 'iade',
                    'durum_text' => $item->durum === 'aktif' ? 'Zimmetli' : 'İade Edildi',
                    'durum_color' => $item->durum === 'aktif' ? 'amber' : 'emerald'
                ];
            }

            // Tarihe göre sırala
            usort($data, function ($a, $b) {
                return strtotime($b['teslim_tarihi']) - strtotime($a['teslim_tarihi']);
            });

            response(true, $data);
            break;

        case 'getZimmetHareketleri':
            $zimmet_id = $_POST['zimmet_id'] ?? 0;
            $type = $_POST['type'] ?? 'demirbas';

            if ($type === 'arac') {
                $ZimmetModel = new \App\Model\AracZimmetModel();
                $zimmet = $ZimmetModel->find($zimmet_id);

                if (!$zimmet || $zimmet->personel_id != $personel_id) {
                    response(false, null, 'Yetkisiz erişim veya kayıt bulunamadı.');
                }

                $data = [];
                $data[] = [
                    'id' => 'z' . $zimmet->id,
                    'tip' => 'zimmet',
                    'tip_text' => '<span class="badge bg-warning">Zimmet</span>',
                    'miktar' => 1,
                    'tarih' => date('d.m.Y', strtotime($zimmet->zimmet_tarihi)),
                    'aciklama' => 'Araç zimmet teslimi. Başlangıç KM: ' . ($zimmet->baslangic_km ?? '-'),
                    'islem_yapan' => '-'
                ];

                if ($zimmet->durum === 'iade_edildi' && $zimmet->iade_tarihi) {
                    $data[] = [
                        'id' => 'i' . $zimmet->id,
                        'tip' => 'iade',
                        'tip_text' => '<span class="badge bg-success">İade</span>',
                        'miktar' => 1,
                        'tarih' => date('d.m.Y', strtotime($zimmet->iade_tarihi)),
                        'aciklama' => 'Araç iade edildi. İade KM: ' . ($zimmet->iade_km ?? '-'),
                        'islem_yapan' => '-'
                    ];
                }

                response(true, $data);
            } else {
                // Güvenlik: Zimmetin bu personele ait olduğunu doğrula
                $ZimmetModel = new \App\Model\DemirbasZimmetModel();
                $zimmet = $ZimmetModel->find($zimmet_id);

                if (!$zimmet || $zimmet->personel_id != $personel_id) {
                    response(false, null, 'Yetkisiz erişim veya kayıt bulunamadı.');
                }

                $HareketModel = new \App\Model\DemirbasHareketModel();
                $hareketler = $HareketModel->getZimmetHareketleri($zimmet_id);

                $data = array_map(function ($h) {
                    return [
                        'id' => $h->id,
                        'tip' => $h->hareket_tipi,
                        'tip_text' => \App\Model\DemirbasHareketModel::getHareketTipiBadge($h->hareket_tipi),
                        'miktar' => $h->miktar,
                        'tarih' => date('d.m.Y', strtotime($h->tarih)),
                        'aciklama' => $h->aciklama,
                        'islem_yapan' => $h->islem_yapan_adi
                    ];
                }, $hareketler);

                response(true, $data);
            }
            break;

        case 'getGeciciTeslimler':
            $ZimmetDevir = new ZimmetDevirModel();
            $AracZimmet = new AracZimmetModel();
            $aktifDevirler = $ZimmetDevir->getAktifDevirHaritasi(ZimmetDevirModel::TUR_ARAC);
            $bekleyenler = $ZimmetDevir->getBekleyenTalepHaritasi(ZimmetDevirModel::TUR_ARAC);
            $tarihFmt = static fn($t) => $t ? date('d.m.Y H:i', strtotime($t)) : null;

            $aracKarti = static function ($zimmetId, $plaka, $markaModel, string $rol, ?object $devir, ?object $bekleyen, ?string $asilAdi) use ($tarihFmt) {
                return [
                    'zimmet_token' => Security::encrypt((int) $zimmetId),
                    'plaka' => $plaka,
                    'marka_model' => $markaModel,
                    'rol' => $rol,
                    'asil_personel_adi' => $asilAdi,
                    'teslim_alma_tarihi' => $devir ? $tarihFmt($devir->teslim_tarihi) : null,
                    'veren_personel_adi' => $devir->veren_personel_adi ?? null,
                    'veren_token' => $devir ? Security::encrypt((int) $devir->veren_personel_id) : null,
                    'planlanan_iade' => ($devir && $devir->planlanan_iade_tarihi) ? date('d.m.Y', strtotime($devir->planlanan_iade_tarihi)) : null,
                    'bekleyen_talep' => $bekleyen ? [
                        'token' => Security::encrypt((int) $bekleyen->id),
                        'alan_personel_adi' => $bekleyen->alan_personel_adi,
                        'talep_tarihi' => $tarihFmt($bekleyen->talep_tarihi),
                    ] : null,
                ];
            };

            $uzerimdekiler = [];
            $baskasindakiler = [];
            foreach ($AracZimmet->getAktifZimmetlerByPersonel($personel_id) as $z) {
                $devir = $aktifDevirler[(int) $z->id] ?? null;
                $markaModel = trim(($z->marka ?? '') . ' ' . ($z->model ?? ''));
                if ($devir) {
                    $baskasindakiler[] = [
                        'plaka' => $z->plaka,
                        'marka_model' => $markaModel,
                        'kimde' => $devir->alan_personel_adi,
                        'teslim_tarihi' => $tarihFmt($devir->teslim_tarihi),
                        'planlanan_iade' => $devir->planlanan_iade_tarihi ? date('d.m.Y', strtotime($devir->planlanan_iade_tarihi)) : null,
                    ];
                    continue;
                }
                $bekleyen = $bekleyenler[(int) $z->id] ?? null;
                if ($bekleyen && (int) $bekleyen->veren_personel_id !== (int) $personel_id) {
                    $bekleyen = null;
                }
                $uzerimdekiler[] = $aracKarti($z->id, $z->plaka, $markaModel, 'asil', null, $bekleyen, $personel->adi_soyadi ?? null);
            }

            foreach ($aktifDevirler as $zimmetId => $devir) {
                if ((int) $devir->alan_personel_id !== (int) $personel_id || $devir->asil_zimmet_durum !== 'aktif') {
                    continue;
                }
                $bekleyen = $bekleyenler[(int) $zimmetId] ?? null;
                if ($bekleyen && (int) $bekleyen->veren_personel_id !== (int) $personel_id) {
                    $bekleyen = null;
                }
                $uzerimdekiler[] = $aracKarti($zimmetId, $devir->nesne_adi, $devir->nesne_detay, 'gecici', $devir, $bekleyen, $devir->asil_personel_adi);
            }

            $gelen = [];
            $gecmis = [];
            $durumMetinleri = [
                'beklemede' => 'Onay Bekliyor',
                'aktif' => 'Teslimde',
                'iade_edildi' => 'Kapandı',
                'tamamlandi' => 'Asıl Sahibine Döndü',
                'reddedildi' => 'Reddedildi',
                'iptal' => 'İptal',
            ];
            foreach ($ZimmetDevir->getPersonelHareketleri(ZimmetDevirModel::TUR_ARAC, (int) $personel_id, 40) as $h) {
                $satir = [
                    'token' => Security::encrypt((int) $h->id),
                    'plaka' => $h->nesne_adi,
                    'marka_model' => $h->nesne_detay,
                    'yon' => (int) $h->alan_personel_id === (int) $personel_id ? 'gelen' : 'giden',
                    'karsi_personel_adi' => (int) $h->alan_personel_id === (int) $personel_id ? $h->veren_personel_adi : $h->alan_personel_adi,
                    'asil_personel_adi' => $h->asil_personel_adi,
                    'asila_donus' => (int) $h->alan_personel_id === (int) $h->asil_personel_id,
                    'durum' => $h->durum,
                    'durum_text' => $durumMetinleri[$h->durum] ?? $h->durum,
                    'talep_tarihi' => $tarihFmt($h->talep_tarihi),
                    'teslim_tarihi' => $h->durum === 'beklemede' ? null : $tarihFmt($h->teslim_tarihi),
                    'iade_tarihi' => $tarihFmt($h->iade_tarihi),
                    'teslim_km' => $h->teslim_sayac,
                    'aciklama' => $h->aciklama,
                    'red_nedeni' => $h->red_nedeni,
                ];
                if ($h->durum === 'beklemede' && $satir['yon'] === 'gelen') {
                    $gelen[] = $satir;
                } elseif ($h->durum !== 'beklemede') {
                    $gecmis[] = $satir;
                }
            }

            response(true, [
                'gelen' => $gelen,
                'uzerimdekiler' => $uzerimdekiler,
                'baskasindakiler' => $baskasindakiler,
                'gecmis' => array_slice($gecmis, 0, 20),
            ]);
            break;

        case 'getGeciciTeslimPersonelleri':
            $liste = [];
            foreach ((new PersonelModel())->all(true, 'arac') as $p) {
                if ((int) $p->id === (int) $personel_id || (int) ($p->aktif_mi ?? 1) !== 1 || ($p->personel_tipi ?? 'standart') === 'kaski_kacak') {
                    continue;
                }
                $liste[] = [
                    'token' => Security::encrypt((int) $p->id),
                    'adi_soyadi' => $p->adi_soyadi,
                    'departman' => $p->departman ?? '',
                ];
            }
            response(true, $liste);
            break;

        case 'createGeciciTeslimTalebi':
            $ZimmetDevir = new ZimmetDevirModel();
            $AracZimmet = new AracZimmetModel();
            $zimmetId = (int) Security::decrypt($_POST['zimmet_token'] ?? '');
            $alanPersonelId = (int) Security::decrypt($_POST['alan_token'] ?? '');
            $teslimKm = (int) ($_POST['teslim_km'] ?? 0);
            $aciklama = trim((string) ($_POST['aciklama'] ?? ''));
            $planlananIade = trim((string) ($_POST['planlanan_iade_tarihi'] ?? ''));

            $zimmet = $zimmetId > 0 ? $AracZimmet->find($zimmetId) : null;
            if (!$zimmet || (int) $zimmet->firma_id !== (int) $personel->firma_id || $zimmet->durum !== 'aktif' || !empty($zimmet->silinme_tarihi)) {
                response(false, null, 'Araç zimmeti bulunamadı.');
            }
            if ($alanPersonelId <= 0 || $alanPersonelId === (int) $personel_id) {
                response(false, null, 'Teslim edeceğiniz personeli seçiniz.');
            }
            $alanPersonel = (new PersonelModel())->find($alanPersonelId);
            if (!$alanPersonel || (int) $alanPersonel->firma_id !== (int) $personel->firma_id || !empty($alanPersonel->silinme_tarihi) || (int) ($alanPersonel->aktif_mi ?? 0) !== 1) {
                response(false, null, 'Seçilen personel bulunamadı.');
            }
            if ($planlananIade !== '') {
                $dt = \DateTime::createFromFormat('!Y-m-d', $planlananIade);
                if (!$dt || $dt->format('Y-m-d') !== $planlananIade || $planlananIade < date('Y-m-d')) {
                    response(false, null, 'Planlanan geri alma tarihi geçersiz.');
                }
            }
            if ($teslimKm < 0 || $teslimKm > 9999999) {
                response(false, null, 'KM değeri geçersiz.');
            }

            try {
                $talepId = $ZimmetDevir->talepOlustur([
                    'zimmet_turu' => ZimmetDevirModel::TUR_ARAC,
                    'kaynak_zimmet_id' => (int) $zimmet->id,
                    'nesne_id' => (int) $zimmet->arac_id,
                    'veren_personel_id' => (int) $personel_id,
                    'alan_personel_id' => $alanPersonelId,
                    'planlanan_iade_tarihi' => $planlananIade ?: null,
                    'teslim_sayac' => $teslimKm > 0 ? $teslimKm : null,
                    'aciklama' => $aciklama !== '' ? mb_substr($aciklama, 0, 1000) : null,
                ], (int) $zimmet->personel_id);
            } catch (\DomainException $e) {
                response(false, null, $e->getMessage());
            } catch (\Throwable $e) {
                error_log('PWA geçici teslim talebi oluşturulamadı: ' . $e->getMessage());
                response(false, null, 'Devir talebi oluşturulamadı.');
            }

            $talep = $ZimmetDevir->getById($talepId);
            $asilaDonus = $alanPersonelId === (int) $zimmet->personel_id;
            $logMetni = "{$personel->adi_soyadi} → {$alanPersonel->adi_soyadi} " . ($asilaDonus ? 'asıl sahibe geri teslim' : 'geçici teslim') . " talebi (Devir #{$talepId}, Zimmet #{$zimmet->id}, PWA)" . ($teslimKm > 0 ? ", KM: {$teslimKm}" : '');
            (new \App\Model\AracIslemLogModel())->ekle((int) $zimmet->arac_id, 'Geçici Teslim Talebi', $logMetni);
            (new \App\Model\SystemLogModel())->logActionForFirm((int) $personel->firma_id, 0, 'Araç Geçici Teslim Talebi', $logMetni, \App\Model\SystemLogModel::LEVEL_INFO);

            try {
                (new PushNotificationService())->sendToPersonel($alanPersonelId, [
                    'title' => '🚗 Araç Teslim Talebi',
                    'body' => "{$personel->adi_soyadi}, {$talep->nesne_adi} plakalı aracı size " . ($asilaDonus ? 'geri teslim etmek istiyor.' : 'geçici olarak teslim etmek istiyor.'),
                    'url' => '?page=zimmetler&tab=gecici',
                ]);
            } catch (\Throwable $e) {
                error_log('Geçici teslim talebi bildirimi gönderilemedi: ' . $e->getMessage());
            }

            response(true, null, $asilaDonus
                ? "{$alanPersonel->adi_soyadi} adlı asıl zimmet sahibine geri teslim talebi gönderildi. Onayladığında geçici teslim kapanacak."
                : "{$alanPersonel->adi_soyadi} adlı personele talep gönderildi. Onayladığında araç onun geçici zimmetine geçecek.");
            break;

        case 'cevaplaGeciciTeslimTalebi':
            $ZimmetDevir = new ZimmetDevirModel();
            $talepId = (int) Security::decrypt($_POST['token'] ?? '');
            $karar = (string) ($_POST['karar'] ?? '');
            $talep = $talepId > 0 ? $ZimmetDevir->getById($talepId) : null;

            if (!$talep || $talep->zimmet_turu !== ZimmetDevirModel::TUR_ARAC || (int) $talep->alan_personel_id !== (int) $personel_id) {
                response(false, null, 'Talep bulunamadı.');
            }
            if ($talep->durum !== 'beklemede') {
                response(false, null, 'Bu talep daha önce yanıtlanmış.');
            }
            if ($talep->asil_zimmet_durum !== 'aktif') {
                response(false, null, 'Aracın asıl zimmeti kapanmış; talep geçersiz.');
            }

            $AracLog = new \App\Model\AracIslemLogModel();
            $SystemLog = new \App\Model\SystemLogModel();
            $bildir = static function (int $alici, string $baslik, string $metin) {
                try {
                    (new PushNotificationService())->sendToPersonel($alici, ['title' => $baslik, 'body' => $metin, 'url' => '?page=zimmetler&tab=gecici']);
                } catch (\Throwable $e) {
                    error_log('Geçici teslim yanıt bildirimi gönderilemedi: ' . $e->getMessage());
                }
            };

            if ($karar === 'onayla') {
                $km = (int) ($_POST['teslim_km'] ?? 0);
                if ($km < 0 || $km > 9999999) {
                    response(false, null, 'KM değeri geçersiz.');
                }
                try {
                    $sonuc = $ZimmetDevir->talepOnayla($talepId, (int) $personel_id, (int) $talep->asil_personel_id, $km > 0 ? $km : null);
                } catch (\DomainException $e) {
                    response(false, null, $e->getMessage());
                } catch (\Throwable $e) {
                    error_log('PWA geçici teslim onaylanamadı: ' . $e->getMessage());
                    response(false, null, 'Talep onaylanamadı.');
                }

                $sonKm = $km > 0 ? $km : (int) $talep->teslim_sayac;
                if ($sonKm > 0) {
                    (new \App\Model\AracModel())->updateKm((int) $talep->nesne_id, $sonKm);
                }

                $logMetni = "{$talep->veren_personel_adi} → {$personel->adi_soyadi} geçici teslim onaylandı (Devir #{$talepId}, Zimmet #{$talep->kaynak_zimmet_id}, PWA)" . ($sonKm > 0 ? ", KM: {$sonKm}" : '');
                $AracLog->ekle((int) $talep->nesne_id, $sonuc === 'tamamlandi' ? 'Geçici Teslim İade' : 'Geçici Teslim', $logMetni);
                $SystemLog->logActionForFirm((int) $personel->firma_id, 0, 'Araç Geçici Teslim Onay', $logMetni, \App\Model\SystemLogModel::LEVEL_INFO);
                $bildir((int) $talep->veren_personel_id, '✅ Araç Teslim Onaylandı', "{$personel->adi_soyadi}, {$talep->nesne_adi} plakalı aracı teslim aldı.");

                response(true, ['durum' => $sonuc], $sonuc === 'tamamlandi'
                    ? 'Aracı teslim aldınız; geçici teslim kapandı.'
                    : 'Aracı teslim aldınız; geçici zimmetinize eklendi.');
            }

            if ($karar === 'reddet') {
                $neden = trim((string) ($_POST['red_nedeni'] ?? ''));
                if ($neden === '') {
                    response(false, null, 'Red gerekçesi giriniz.');
                }
                if (!$ZimmetDevir->talepReddet($talepId, (int) $personel_id, $neden)) {
                    response(false, null, 'Bu talep daha önce yanıtlanmış.');
                }
                $logMetni = "{$talep->veren_personel_adi} → {$personel->adi_soyadi} geçici teslim talebi reddedildi (Devir #{$talepId}). Gerekçe: {$neden}";
                $AracLog->ekle((int) $talep->nesne_id, 'Geçici Teslim Red', $logMetni);
                $SystemLog->logActionForFirm((int) $personel->firma_id, 0, 'Araç Geçici Teslim Red', $logMetni, \App\Model\SystemLogModel::LEVEL_INFO);
                $bildir((int) $talep->veren_personel_id, '❌ Araç Teslim Talebi Reddedildi', "{$personel->adi_soyadi}, {$talep->nesne_adi} plakalı araç talebini reddetti: {$neden}");

                response(true, null, 'Talep reddedildi.');
            }

            response(false, null, 'Geçersiz işlem.');
            break;

        case 'geriCekGeciciTeslimTalebi':
            $ZimmetDevir = new ZimmetDevirModel();
            $talepId = (int) Security::decrypt($_POST['token'] ?? '');
            $talep = $talepId > 0 ? $ZimmetDevir->getById($talepId) : null;
            if (!$talep || $talep->zimmet_turu !== ZimmetDevirModel::TUR_ARAC || (int) $talep->veren_personel_id !== (int) $personel_id) {
                response(false, null, 'Talep bulunamadı.');
            }
            if (!$ZimmetDevir->talepGeriCek($talepId, (int) $personel_id)) {
                response(false, null, 'Bu talep daha önce yanıtlanmış.');
            }
            $logMetni = "{$personel->adi_soyadi} → {$talep->alan_personel_adi} geçici teslim talebi geri çekildi (Devir #{$talepId}).";
            (new \App\Model\AracIslemLogModel())->ekle((int) $talep->nesne_id, 'Geçici Teslim Talebi İptal', $logMetni);
            (new \App\Model\SystemLogModel())->logActionForFirm((int) $personel->firma_id, 0, 'Araç Geçici Teslim Talebi İptal', $logMetni, \App\Model\SystemLogModel::LEVEL_INFO);
            response(true, null, 'Talep geri çekildi.');
            break;

        // ============ Kaçak İşlemleri ============
        case 'getKacakBildirimlerim':
            $KacakModel = new \App\Model\KacakKontrolModel();
            $kacakBas = $_POST['start_date'] ?? '';
            $kacakBit = $_POST['end_date'] ?? '';
            $kayitlar = $KacakModel->getPersonelKayitlari($personel_id, $kacakBas, $kacakBit);

            $liste = [];
            foreach ($kayitlar as $kayit) {
                $kayit['tarih_formatted'] = date('d.m.Y', strtotime($kayit['tarih']));
                $isEkip = (int) $kayit['bildiren_personel_id'] === (int) $personel_id
                    || (!empty($kayit['personel_ids']) && in_array((string) $personel_id, explode(',', $kayit['personel_ids']), true));
                $kayit['duzenlenebilir'] = $isEkip
                    && $kayit['onay_durumu'] === 'beklemede'
                    && $kayit['durum'] !== 'iptal';
                $kayit['edit_token'] = $kayit['duzenlenebilir'] ? Security::encrypt($kayit['id']) : '';
                $kayit['medya_eklenebilir'] = $isEkip
                    && $kayit['onay_durumu'] === 'onaylandi'
                    && $kayit['durum'] !== 'iptal';
                $kayit['media_token'] = $kayit['medya_eklenebilir'] ? Security::encrypt($kayit['id']) : '';
                $kayit['fotograflar'] = array_map(static function ($foto) {
                    $etiket = ['tutanak' => 'Tutanak', 'saha' => 'Saha', 'iptal' => 'İptal'];
                    return [
                        'id' => (int) $foto['id'],
                        'tur' => $foto['tur'],
                        'tur_label' => ($foto['medya_tipi'] ?? 'foto') === 'video'
                            ? 'Video'
                            : ($etiket[$foto['tur']] ?? $foto['tur']),
                        'medya_tipi' => $foto['medya_tipi'] ?? 'foto',
                        'sure_saniye' => $foto['sure_saniye'] !== null ? (int) $foto['sure_saniye'] : null,
                        'kucuk_var' => !empty($foto['kucuk_yol']),
                        'url' => 'kacak-foto.php?id=' . (int) $foto['id'],
                        'kucuk_url' => 'kacak-foto.php?boyut=kucuk&id=' . (int) $foto['id'],
                    ];
                }, $KacakModel->getPhotos((int) $kayit['id']));
                $liste[] = $kayit;
            }

            response(true, [
                'kayitlar' => $liste,
                'istatistik' => $KacakModel->getPersonelIstatistik($personel_id, $kacakBas, $kacakBit),
            ]);
            break;

        case 'updateKacakBildirim':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }
            $KacakModel = new \App\Model\KacakKontrolModel();
            $kacakId = (int) Security::decrypt((string) ($_POST['edit_token'] ?? $_GET['edit_token'] ?? ''));
            if ($kacakId <= 0) {
                response(false, null, 'Düzenlenecek kayıt anahtarı geçersiz veya oturum bilgisi eksik.');
            }
            $kayit = $KacakModel->getRecord($kacakId);
            if (!$kayit || (int) $kayit['bildiren_personel_id'] !== (int) $personel_id) {
                response(false, null, 'Bu kaydı düzenleme yetkiniz bulunmuyor.');
            }
            if ($kayit['onay_durumu'] !== 'beklemede' || $kayit['durum'] === 'iptal') {
                response(false, null, 'Yalnızca onay bekleyen aktif kayıtlar düzenlenebilir.');
            }

            $ekipArkadasiId = (int) ($_POST['ekip_arkadasi_id'] ?? 0);
            $gecerliAday = false;
            foreach ($KacakModel->getEkipAdaylari((int) $personel_id) as $aday) {
                if ((int) $aday['id'] === $ekipArkadasiId) { $gecerliAday = true; break; }
            }
            if (!$gecerliAday) response(false, null, 'Geçerli bir ekip arkadaşı seçin.');

            $ilce = trim((string) ($_POST['ilce'] ?? ''));
            if (!in_array($ilce, \App\Model\KacakKontrolModel::ILCELER, true)) {
                response(false, null, 'Geçerli bir ilçe seçin.');
            }
            $tarih = !empty($_POST['tarih']) && strtotime($_POST['tarih']) ? date('Y-m-d', strtotime($_POST['tarih'])) : date('Y-m-d');
            $minTarih = date('Y-m-d', strtotime('-7 days'));
            if ($tarih > date('Y-m-d')) {
                response(false, null, 'İleri tarihli bildirim yapılamaz.');
            }
            if ($tarih < $minTarih) {
                response(false, null, 'Geriye dönük en fazla 1 hafta (7 gün) önceki bir tarih için bildirim yapılabilir.');
            }

            $duplicate = $KacakModel->findDuplicateRecord([
                'tutanak_no' => trim((string) ($_POST['tutanak_no'] ?? '')),
                'sayac_no' => trim((string) ($_POST['sayac_no'] ?? '')),
                'tarih' => $tarih,
            ], $kacakId);
            if ($duplicate) response(false, null, 'Tutanak veya sayaç bilgisi başka bir kayıtta zaten bulunuyor.');

            $aboneTc = trim((string) ($_POST['abone_tc'] ?? ''));
            if ($aboneTc === '') {
                response(false, null, 'TC Kimlik veya Vergi No alanı zorunludur.');
            }
            if (!ctype_digit($aboneTc) || (strlen($aboneTc) !== 10 && strlen($aboneTc) !== 11)) {
                response(false, null, 'TC Kimlik No 11 haneli veya Vergi No 10 haneli rakamlardan oluşmalıdır.');
            }

            $aboneDogumTarihi = trim((string) ($_POST['abone_dogum_tarihi'] ?? ''));
            if (strlen($aboneTc) === 11 && $aboneDogumTarihi === '') {
                response(false, null, 'TC Kimlik No girildiğinde Doğum Tarihi alanı zorunludur.');
            }
            if ($aboneDogumTarihi !== '' && !strtotime($aboneDogumTarihi)) {
                response(false, null, 'Geçerli bir doğum tarihi giriniz.');
            }

            $hasExistingTutanak = $KacakModel->countPhotos($kacakId, 'tutanak') > 0;
            $hasNewTutanak = !empty($_FILES['tutanak_foto']['name']) && ($_FILES['tutanak_foto']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK;
            if (!$hasExistingTutanak && !$hasNewTutanak) {
                response(false, null, 'Kaçak bildirimi için tutanak fotoğrafı yüklenmesi zorunludur.');
            }

            $ok = $KacakModel->updatePendingByReporter($kacakId, (int) $personel_id, [
                'tarih' => $tarih, 'personel_ids' => [(int) $personel_id, $ekipArkadasiId],
                'ilce' => $ilce, 'tur' => $_POST['tur'] ?? 'Kaçak',
                'tutanak_no' => trim((string) ($_POST['tutanak_no'] ?? '')) ?: null,
                'abone_adi' => trim((string) ($_POST['abone_adi'] ?? '')) ?: null,
                'abone_tc' => $aboneTc,
                'abone_dogum_tarihi' => $aboneDogumTarihi !== '' ? date('Y-m-d', strtotime($aboneDogumTarihi)) : null,
                'abone_tel' => trim((string) ($_POST['abone_tel'] ?? '')) ?: null,
                'sayac_no' => trim((string) ($_POST['sayac_no'] ?? '')) ?: null,
                'sayac_markasi' => trim((string) ($_POST['sayac_markasi'] ?? '')) ?: null,
                'endeks' => trim((string) ($_POST['endeks'] ?? '')) ?: null,
                'sayi' => max(1, (int) ($_POST['sayi'] ?? 1)),
                'aciklama' => trim((string) ($_POST['aciklama'] ?? '')) ?: null,
            ]);
            if (!$ok) response(false, null, 'Kayıt güncellenemedi; durumu değişmiş olabilir.');

            if (!empty($_FILES['tutanak_foto']['name'])) {
                $yol = $KacakModel->storeUploadedFile($_FILES['tutanak_foto'], $kacakId, 'tutanak', $cekim);
                $KacakModel->addPhoto($kacakId, 'tutanak', $yol, $_FILES['tutanak_foto']['name'], (int) $personel_id, null, null,
                    \App\Model\KacakKontrolModel::cekimBilgisiCoz($cekim, $_POST['tutanak_foto_cekim'] ?? null));
            }
            if (!empty($_FILES['saha_fotolari']['name']) && is_array($_FILES['saha_fotolari']['name'])) {
                $kalan = max(0, \App\Model\KacakKontrolModel::MAX_SAHA_FOTO - $KacakModel->countPhotos($kacakId, 'saha'));
                foreach ($_FILES['saha_fotolari']['name'] as $i => $ad) {
                    if ($kalan-- <= 0) break;
                    if (empty($ad) || ($_FILES['saha_fotolari']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                    $dosya = ['name'=>$ad,'tmp_name'=>$_FILES['saha_fotolari']['tmp_name'][$i],'error'=>$_FILES['saha_fotolari']['error'][$i],'size'=>$_FILES['saha_fotolari']['size'][$i]];
                    $yol = $KacakModel->storeUploadedFile($dosya, $kacakId, 'saha', $cekim);
                    $KacakModel->addPhoto($kacakId, 'saha', $yol, $ad, (int) $personel_id, null, null,
                        \App\Model\KacakKontrolModel::cekimBilgisiCoz($cekim, $_POST['saha_fotolari_cekim'][$i] ?? null));
                }
            }
            if (!empty($_FILES['videolar']['name']) && is_array($_FILES['videolar']['name'])) {
                $videoSureleri = $_POST['video_sureleri'] ?? [];
                $videoKapaklari = $_POST['video_kapaklari'] ?? [];
                $videoCekimleri = $_POST['video_cekimleri'] ?? [];
                foreach ($_FILES['videolar']['name'] as $i => $ad) {
                    if (empty($ad) || ($_FILES['videolar']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                    try {
                        $videoSonuc = $KacakModel->storeUploadedVideo(
                            [
                                'name' => $ad,
                                'tmp_name' => $_FILES['videolar']['tmp_name'][$i],
                                'error' => $_FILES['videolar']['error'][$i],
                                'size' => $_FILES['videolar']['size'][$i],
                            ],
                            $kacakId,
                            isset($videoSureleri[$i]) && is_numeric($videoSureleri[$i]) ? (int) ceil((float) $videoSureleri[$i]) : null,
                            isset($videoKapaklari[$i]) ? (string) $videoKapaklari[$i] : null
                        );
                        $KacakModel->addVideo($kacakId, $videoSonuc['yol'], $videoSonuc['kapak'], $videoSonuc['sure_saniye'], $ad, (int) $personel_id, null,
                            \App\Model\KacakKontrolModel::cekimBilgisiCoz(null, $videoCekimleri[$i] ?? null));
                    } catch (\Throwable $e) {
                        error_log('PWA kaçak videosu güncellemede yüklenemedi: ' . $e->getMessage());
                    }
                }
            }
            response(true, ['id' => $kacakId], 'Kaçak bildirimi güncellendi.');
            break;

        case 'appendKacakMedia':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }
            $KacakModel = new \App\Model\KacakKontrolModel();
            $kacakId = (int) Security::decrypt((string) ($_POST['edit_token'] ?? ''));
            $kayit = $kacakId > 0 ? $KacakModel->getRecord($kacakId) : null;
            $isEkip = $kayit && (int) $kayit['bildiren_personel_id'] === (int) $personel_id;
            if ($kayit && !$isEkip && !empty($kayit['personel_ids'])) {
                $isEkip = in_array((int) $personel_id, array_map('intval', explode(',', (string) $kayit['personel_ids'])), true);
            }
            if (!$kayit || !$isEkip || ($kayit['onay_durumu'] ?? '') !== 'onaylandi' || ($kayit['durum'] ?? '') === 'iptal') {
                response(false, null, 'Bu tutanağa medya ekleme yetkiniz bulunmuyor.');
            }
            $ekAciklama = trim((string) ($_POST['aciklama'] ?? ''));
            if (mb_strlen($ekAciklama, 'UTF-8') > 2000) {
                response(false, null, 'Açıklama en fazla 2000 karakter olabilir.');
            }
            if ($ekAciklama !== '' && !$KacakModel->appendApprovedDescription($kacakId, $ekAciklama)) {
                response(false, null, 'Açıklama eklenemedi; tutanağın durumu değişmiş olabilir.');
            }
            response(true, ['id' => $kacakId], 'Ek bilgiler gönderilmeye hazır.');
            break;

        case 'deleteKacakBildirim':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }
            $KacakModel = new \App\Model\KacakKontrolModel();
            $kacakId = (int) Security::decrypt((string) ($_POST['edit_token'] ?? ''));
            if ($kacakId <= 0 || !$KacakModel->softDeletePendingByReporter($kacakId, (int) $personel_id)) {
                response(false, null, 'Kayıt silinemedi. Yalnızca size ait onay bekleyen kayıtlar silinebilir.');
            }
            response(true, ['id' => $kacakId], 'Kaçak bildirimi silindi.');
            break;

        case 'deleteKacakFoto':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }
            $KacakModel = new \App\Model\KacakKontrolModel();
            $fotoId = (int) ($_POST['foto_id'] ?? 0);
            $foto = $KacakModel->getPhoto($fotoId);
            if (!$foto) {
                response(false, null, 'Fotoğraf bulunamadı.');
            }
            $kacakId = (int) $foto['kacak_id'];
            $kayit = $KacakModel->getRecord($kacakId);
            if (!$kayit || (int) $kayit['bildiren_personel_id'] !== (int) $personel_id) {
                response(false, null, 'Bu fotoğrafı silme yetkiniz bulunmuyor.');
            }
            if ($kayit['onay_durumu'] !== 'beklemede' || $kayit['durum'] === 'iptal') {
                response(false, null, 'Yalnızca onay bekleyen aktif kayıtların fotoğrafları silinebilir.');
            }
            if (($foto['tur'] ?? '') === 'tutanak') {
                $tutanakSayisi = $KacakModel->countPhotos($kacakId, 'tutanak');
                if ($tutanakSayisi <= 1) {
                    response(false, null, 'Kaçak bildiriminde tutanak fotoğrafı zorunludur, son tutanak fotoğrafını silemezsiniz.');
                }
            }
            if ($KacakModel->deletePhoto($fotoId)) {
                response(true, ['foto_id' => $fotoId], 'Fotoğraf silindi.');
            } else {
                response(false, null, 'Fotoğraf silinemedi.');
            }
            break;

        case 'analyzeKacakTutanak':
            if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                response(false, null, 'Görsel boyutu sunucu yükleme sınırını aşıyor. Lütfen dosyayı yeniden seçin.');
            }

            $file = $_FILES['tutanak_file'] ?? $_FILES['tutanak_foto'] ?? $_FILES['file'] ?? $_FILES['tutanak'] ?? null;
            if (!$file || empty($file['name'])) {
                response(false, null, 'Lütfen analiz edilecek tutanak dosyasını seçin.');
            }

            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                $err = match ($file['error']) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Tutanak dosyasının boyutu izin verilen sınırı aşıyor.',
                    UPLOAD_ERR_PARTIAL => 'Dosya yüklenirken bağlantı kesildi.',
                    default => 'Tutanak dosyası okunamadı (Kod: ' . $file['error'] . ').'
                };
                response(false, null, $err);
            }

            $KacakModel = new \App\Model\KacakKontrolModel();
            $analizTarihi = !empty($_POST['tarih']) && strtotime($_POST['tarih'])
                ? date('Y-m-d', strtotime($_POST['tarih']))
                : date('Y-m-d');

            $adaylar = [['id' => (int) $personel_id, 'name' => $personel->adi_soyadi]];
            foreach ($KacakModel->getEkipAdaylari($personel_id) as $aday) {
                $adaylar[] = ['id' => (int) $aday['id'], 'name' => $aday['adi_soyadi']];
            }

            try {
                $Analiz = new \App\Service\KacakTutanakAnalizService();
                $satirlar = $Analiz->analyze(
                    $file,
                    $analizTarihi,
                    $Analiz->getPersonelAdaylari($adaylar)
                );
                response(true, $satirlar, 'Tutanak analiz edildi.');
            } catch (\Throwable $e) {
                error_log('PWA kaçak tutanak analizi hatası: ' . $e->getMessage());
                response(false, null, $e->getMessage());
            }
            break;

        case 'getKacakReferans':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }

            $KacakModel = new \App\Model\KacakKontrolModel();
            response(true, [
                'ekip_adaylari' => $KacakModel->getEkipAdaylari((int) $personel_id),
                'ilceler' => \App\Model\KacakKontrolModel::ILCELER,
                'turler' => \App\Model\KacakKontrolModel::TURLER,
                'max_saha_foto' => \App\Model\KacakKontrolModel::MAX_SAHA_FOTO,
            ]);
            break;

        // Saha fotoğrafları tek tek gönderilir; büyük tek istek zayıf sahada
        // gövde/zaman limitlerine takılıyordu. Her istek kendi başına idempotenttir.
        case 'addKacakSahaFoto':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }

            $KacakModel = new \App\Model\KacakKontrolModel();

            if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
                error_log(sprintf(
                    'PWA kaçak saha fotoğrafı PHP sınırında düştü: content_length=%s upload_max_filesize=%s personel=%s',
                    $_SERVER['CONTENT_LENGTH'],
                    ini_get('upload_max_filesize'),
                    $personel_id
                ));
                response(false, null, 'Fotoğrafın boyutu sunucu yükleme sınırını aşıyor.');
            }

            $sahaUuid = trim((string) ($_POST['client_uuid'] ?? ''));
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $sahaUuid)) {
                response(false, null, 'Geçersiz kayıt anahtarı.');
            }

            $sahaKayit = $KacakModel->findByClientUuid($sahaUuid);
            if (!$sahaKayit) {
                response(false, null, 'Fotoğrafın ekleneceği tutanak bulunamadı.');
            }

            if ((int) $sahaKayit['bildiren_personel_id'] !== (int) $personel_id) {
                error_log('PWA kaçak saha fotoğrafı yetkisiz eklenmeye çalışıldı: kacak_id=' . $sahaKayit['id'] . ' personel=' . $personel_id);
                response(false, null, 'Bu tutanağa fotoğraf ekleme yetkiniz yok.');
            }

            $sahaSira = (int) ($_POST['sira'] ?? -1);
            if ($sahaSira < 0 || $sahaSira >= \App\Model\KacakKontrolModel::MAX_SAHA_FOTO) {
                response(false, null, 'Geçersiz fotoğraf sırası.');
            }

            $sahaKacakId = (int) $sahaKayit['id'];
            $sahaToplam = max(0, min(
                \App\Model\KacakKontrolModel::MAX_SAHA_FOTO,
                (int) ($_POST['toplam'] ?? 0)
            ));
            if ($sahaToplam > 0) {
                $KacakModel->updateExpectedPhotoCount($sahaKacakId, $sahaToplam + 1);
            }

            if ($KacakModel->findPhotoBySira($sahaKacakId, 'saha', $sahaSira)) {
                response(true, ['id' => $sahaKacakId, 'tekrar' => true], 'Bu fotoğraf zaten yüklenmişti.');
            }

            if ($KacakModel->countPhotos($sahaKacakId, 'saha') >= \App\Model\KacakKontrolModel::MAX_SAHA_FOTO) {
                response(false, null, 'Bu tutanak için fotoğraf sınırına ulaşıldı.');
            }

            if (empty($_FILES['foto']['name'])) {
                response(false, null, 'Fotoğraf dosyası gelmedi.');
            }

            try {
                $sahaYol = $KacakModel->storeUploadedFile($_FILES['foto'], $sahaKacakId, 'saha', $cekim);
                $KacakModel->addPhoto($sahaKacakId, 'saha', $sahaYol, $_FILES['foto']['name'], (int) $personel_id, null, $sahaSira,
                    \App\Model\KacakKontrolModel::cekimBilgisiCoz($cekim, $_POST['foto_cekim'] ?? null));
            } catch (\Throwable $e) {
                if ($KacakModel->findPhotoBySira($sahaKacakId, 'saha', $sahaSira)) {
                    response(true, ['id' => $sahaKacakId, 'tekrar' => true], 'Bu fotoğraf zaten yüklenmişti.');
                }
                error_log('PWA kaçak saha fotoğrafı yüklenemedi (parçalı): kacak_id=' . $sahaKacakId . ' sira=' . $sahaSira . ' hata=' . $e->getMessage());
                response(false, null, 'Fotoğraf kaydedilemedi.');
            }

            response(true, [
                'id' => $sahaKacakId,
                'sira' => $sahaSira,
                'toplam' => $KacakModel->countPhotos($sahaKacakId, 'saha'),
            ], 'Fotoğraf eklendi.');
            break;

        case 'addKacakVideo':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }

            $KacakModel = new \App\Model\KacakKontrolModel();

            // Video post_max_size sınırını aşarsa PHP gövdeyi tamamen atar;
            // bu durumda hata "tutanak bulunamadı" gibi görünür.
            if (empty($_POST) && empty($_FILES) && !empty($_SERVER['CONTENT_LENGTH'])) {
                error_log(sprintf(
                    'PWA kaçak videosu post_max_size sınırında düştü: content_length=%s post_max_size=%s upload_max_filesize=%s personel=%s',
                    $_SERVER['CONTENT_LENGTH'],
                    ini_get('post_max_size'),
                    ini_get('upload_max_filesize'),
                    $personel_id
                ));
                response(false, null, 'Video sunucunun izin verdiği boyutu (post_max_size: '
                    . ini_get('post_max_size') . ') aşıyor.');
            }

            $editToken = trim((string) ($_POST['edit_token'] ?? $_GET['edit_token'] ?? ''));
            $videoUuid = trim((string) ($_POST['client_uuid'] ?? ''));

            $videoKayit = null;
            if (!empty($editToken)) {
                $kacakId = (int) Security::decrypt($editToken);
                if ($kacakId > 0) {
                    $videoKayit = $KacakModel->getRecord($kacakId);
                }
            } elseif (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $videoUuid)) {
                $videoKayit = $KacakModel->findByClientUuid($videoUuid);
            }

            if (!$videoKayit) {
                response(false, null, 'Videonun ekleneceği tutanak bulunamadı.');
            }

            $isEkip = (int) $videoKayit['bildiren_personel_id'] === (int) $personel_id;
            if (!$isEkip && !empty($videoKayit['personel_ids'])) {
                $pIds = array_map('intval', explode(',', $videoKayit['personel_ids']));
                if (in_array((int) $personel_id, $pIds, true)) {
                    $isEkip = true;
                }
            }

            if (!$isEkip) {
                error_log('PWA kaçak videosu yetkisiz eklenmeye çalışıldı: kacak_id=' . $videoKayit['id'] . ' personel=' . $personel_id);
                response(false, null, 'Bu tutanağa video ekleme yetkiniz yok.');
            }

            if (empty($_FILES['video']['name'])) {
                response(false, null, 'Video dosyası gelmedi.');
            }

            $videoKacakId = (int) $videoKayit['id'];

            try {
                $videoSonuc = $KacakModel->storeUploadedVideo(
                    $_FILES['video'],
                    $videoKacakId,
                    is_numeric($_POST['sure'] ?? null) ? (int) ceil((float) $_POST['sure']) : null,
                    isset($_POST['kapak']) ? (string) $_POST['kapak'] : null
                );
                $KacakModel->addVideo(
                    $videoKacakId,
                    $videoSonuc['yol'],
                    $videoSonuc['kapak'],
                    $videoSonuc['sure_saniye'],
                    $_FILES['video']['name'],
                    (int) $personel_id,
                    null,
                    \App\Model\KacakKontrolModel::cekimBilgisiCoz(null, $_POST['video_cekim'] ?? null)
                );
            } catch (\Throwable $e) {
                error_log('PWA kaçak videosu yüklenemedi: kacak_id=' . $videoKacakId . ' hata=' . $e->getMessage());
                response(false, null, $e->getMessage() !== '' ? $e->getMessage() : 'Video kaydedilemedi.');
            }

            response(true, [
                'id' => $videoKacakId,
                'toplam' => $KacakModel->countVideos($videoKacakId),
            ], 'Video eklendi.');
            break;

        case 'saveKacakBildirim':
            if (stripos($personel->departman ?? '', 'Kaçak') === false) {
                response(false, null, 'Bu işlem için yetkiniz bulunmuyor.');
            }

            $KacakModel = new \App\Model\KacakKontrolModel();

            if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
                error_log(sprintf(
                    'PWA kaçak yüklemesi PHP sınırında düştü: content_length=%s post_max_size=%s upload_max_filesize=%s personel=%s',
                    $_SERVER['CONTENT_LENGTH'],
                    ini_get('post_max_size'),
                    ini_get('upload_max_filesize'),
                    $personel_id
                ));
                response(false, null, 'Yüklenen fotoğrafların toplam boyutu sunucu yükleme sınırını aşıyor. Lütfen fotoğrafların boyutunu küçültün veya daha az fotoğraf seçin.');
            }

            // Çevrimdışı kuyruktan gelen kayıt daha önce işlenmişse tekrar açılmaz.
            // Sunucu kaydı almış ama yanıt sahaya ulaşmamışsa kuyruk aynı UUID ile
            // yeniden dener; burada mevcut kaydın id'si başarı olarak döner.
            $kacakClientUuid = trim((string) ($_POST['client_uuid'] ?? ''));
            if ($kacakClientUuid !== '') {
                if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $kacakClientUuid)) {
                    response(false, null, 'Geçersiz kayıt anahtarı.');
                }

                $mevcutKayit = $KacakModel->findByClientUuid($kacakClientUuid, true);
                if ($mevcutKayit) {
                    if (!empty($mevcutKayit['silinme_tarihi'])) {
                        $KacakModel->restoreRecord((int) $mevcutKayit['id']);
                    }
                    response(true, ['id' => (int) $mevcutKayit['id'], 'tekrar' => true], 'Bu bildirim daha önce iletilmişti.');
                }
            }

            $ekipArkadasiId = (int) ($_POST['ekip_arkadasi_id'] ?? 0);
            if ($ekipArkadasiId <= 0) {
                response(false, null, 'Lütfen ekip arkadaşınızı seçin.');
            }
            if ($ekipArkadasiId === (int) $personel_id) {
                response(false, null, 'Ekip arkadaşı olarak kendinizi seçemezsiniz.');
            }

            $gecerliAday = false;
            foreach ($KacakModel->getEkipAdaylari($personel_id) as $aday) {
                if ((int) $aday['id'] === $ekipArkadasiId) {
                    $gecerliAday = true;
                    break;
                }
            }
            if (!$gecerliAday) {
                response(false, null, 'Seçilen personel geçerli değil.');
            }

            $kacakIlce = trim((string) ($_POST['ilce'] ?? ''));
            if (!in_array($kacakIlce, \App\Model\KacakKontrolModel::ILCELER, true)) {
                response(false, null, 'Lütfen geçerli bir ilçe seçin.');
            }

            if (empty($_FILES['tutanak_foto']['name']) || ($_FILES['tutanak_foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
                    response(false, null, 'Tutanak fotoğrafının boyutu sunucu yükleme sınırını aşıyor.');
                }
                if (!empty($_FILES['tutanak_foto']['error']) && $_FILES['tutanak_foto']['error'] !== UPLOAD_ERR_NO_FILE) {
                    response(false, null, 'Tutanak fotoğrafı yüklenemedi (Hata kodu: ' . $_FILES['tutanak_foto']['error'] . '). Lütfen tekrar deneyin.');
                }
                response(false, null, 'Kaçak bildirimi yapabilmek için tutanak fotoğrafı / resim yüklenmesi zorunludur.');
            }

            $kacakTarih = !empty($_POST['tarih']) && strtotime($_POST['tarih'])
                ? date('Y-m-d', strtotime($_POST['tarih']))
                : date('Y-m-d');

            $minTarih = date('Y-m-d', strtotime('-7 days'));
            if ($kacakTarih > date('Y-m-d')) {
                response(false, null, 'İleri tarihli bildirim yapılamaz.');
            }
            if ($kacakTarih < $minTarih) {
                response(false, null, 'Geriye dönük en fazla 1 hafta (7 gün) önceki bir tarih için bildirim yapılabilir.');
            }

            // Mükerrer kayıt kontrolü (Tutanak No veya Sayaç No + Tarih)
            $tutanakNo = trim((string) ($_POST['tutanak_no'] ?? ''));
            $sayacNo = trim((string) ($_POST['sayac_no'] ?? ''));

            $duplicate = $KacakModel->findDuplicateRecord([
                'tutanak_no' => $tutanakNo,
                'sayac_no' => $sayacNo,
                'tarih' => $kacakTarih,
            ]);

            if ($duplicate) {
                $rec = $duplicate['record'];
                $tarihFmt = !empty($rec['tarih']) ? date('d.m.Y', strtotime($rec['tarih'])) : '';
                if ($duplicate['type'] === 'tutanak_no') {
                    $aboneStr = !empty($rec['abone_adi']) ? " ('" . htmlspecialchars($rec['abone_adi'], ENT_QUOTES, 'UTF-8') . "')" : "";
                    $msg = "Mükerrer Kayıt: '{$tutanakNo}' numaralı kaçak tutanağı daha önce{$aboneStr} {$tarihFmt} tarihinde sisteme bildirilmiştir.";
                } else {
                    $aboneStr = !empty($rec['abone_adi']) ? " (Abone: " . htmlspecialchars($rec['abone_adi'], ENT_QUOTES, 'UTF-8') . ")" : "";
                    $msg = "Mükerrer Kayıt: '{$sayacNo}' numaralı sayaç için {$tarihFmt} tarihinde zaten tutanak bildirimi mevcuttur.{$aboneStr}";
                }
                response(false, null, $msg);
            }

            $aboneTc = trim((string) ($_POST['abone_tc'] ?? ''));
            if ($aboneTc === '') {
                response(false, null, 'TC Kimlik veya Vergi No alanı zorunludur.');
            }
            if (!ctype_digit($aboneTc) || (strlen($aboneTc) !== 10 && strlen($aboneTc) !== 11)) {
                response(false, null, 'TC Kimlik No 11 haneli veya Vergi No 10 haneli rakamlardan oluşmalıdır.');
            }

            $aboneDogumTarihi = trim((string) ($_POST['abone_dogum_tarihi'] ?? ''));
            if (strlen($aboneTc) === 11 && $aboneDogumTarihi === '') {
                response(false, null, 'TC Kimlik No girildiğinde Doğum Tarihi alanı zorunludur.');
            }
            if ($aboneDogumTarihi !== '' && !strtotime($aboneDogumTarihi)) {
                response(false, null, 'Geçerli bir doğum tarihi giriniz.');
            }

            if ($kacakClientUuid !== '') {
                $mevcutKayit = $KacakModel->findByClientUuid($kacakClientUuid, true);
                if ($mevcutKayit) {
                    if (!empty($mevcutKayit['silinme_tarihi'])) {
                        $KacakModel->restoreRecord((int) $mevcutKayit['id']);
                    }
                    response(true, ['id' => (int) $mevcutKayit['id'], 'tekrar' => true], 'Bu bildirim daha önce iletilmişti.');
                }
            }

            try {
                $kacakId = $KacakModel->createRecord([
                    'tarih' => $kacakTarih,
                    'personel_ids' => [(int) $personel_id, $ekipArkadasiId],
                    'bildiren_personel_id' => (int) $personel_id,
                    'kaynak' => 'pwa',
                    'client_uuid' => $kacakClientUuid,
                    'offline_olusturma' => $_POST['offline_olusturma'] ?? null,
                    'beklenen_foto_sayisi' => $_POST['beklenen_foto_sayisi'] ?? 1,
                    'onay_durumu' => 'beklemede',
                    'ilce' => $kacakIlce,
                    'tur' => $_POST['tur'] ?? 'Kaçak',
                    'tutanak_no' => $_POST['tutanak_no'] ?? null,
                    'abone_adi' => $_POST['abone_adi'] ?? null,
                    'abone_tc' => $aboneTc,
                    'abone_dogum_tarihi' => $aboneDogumTarihi !== '' ? date('Y-m-d', strtotime($aboneDogumTarihi)) : null,
                    'abone_tel' => trim((string) ($_POST['abone_tel'] ?? '')) ?: null,
                    'sayac_no' => $_POST['sayac_no'] ?? null,
                    'sayac_markasi' => trim((string) ($_POST['sayac_markasi'] ?? '')) ?: null,
                    'endeks' => $_POST['endeks'] ?? null,
                    'sayi' => $_POST['sayi'] ?? 1,
                    'aciklama' => $_POST['aciklama'] ?? null,
                ]);
            } catch (\Throwable $e) {
                // Aynı kuyruk kaydı iki kez gönderilmişse benzersiz indeks devreye girer;
                // bu durumda hata değil, önceki kayıt döndürülür.
                if ($kacakClientUuid !== '') {
                    $mevcutKayit = $KacakModel->findByClientUuid($kacakClientUuid, true);
                    if ($mevcutKayit) {
                        if (!empty($mevcutKayit['silinme_tarihi'])) {
                            $KacakModel->restoreRecord((int) $mevcutKayit['id']);
                        }
                        response(true, ['id' => (int) $mevcutKayit['id'], 'tekrar' => true], 'Bu bildirim daha önce iletilmişti.');
                    }
                }
                error_log('PWA kaçak bildirimi kaydedilemedi: ' . $e->getMessage());
                response(false, null, 'Bildirim kaydedilemedi.');
            }

            // Tutanak fotoğrafı zorunlu: kaydedilemezse bildirim tamamlanmış sayılmaz.
            // Dosya doğrulama mesajları kullanıcıya yol gösterdiği için aynen
            // iletilir; kayıt/veritabanı hataları genel mesajla döner.
            try {
                $yol = $KacakModel->storeUploadedFile($_FILES['tutanak_foto'], $kacakId, 'tutanak', $tutanakCekim);
            } catch (\Throwable $e) {
                error_log('PWA kaçak tutanak fotoğrafı yüklenemedi: ' . $e->getMessage());
                $KacakModel->softDeleteRecord($kacakId);
                response(false, null, 'Tutanak fotoğrafı yüklenemedi: ' . $e->getMessage());
            }

            try {
                $KacakModel->addPhoto($kacakId, 'tutanak', $yol, $_FILES['tutanak_foto']['name'], (int) $personel_id, null, null,
                    \App\Model\KacakKontrolModel::cekimBilgisiCoz($tutanakCekim, $_POST['tutanak_foto_cekim'] ?? null));
            } catch (\Throwable $e) {
                error_log('PWA kaçak tutanak fotoğrafı kaydedilemedi: ' . $e->getMessage());
                $KacakModel->softDeleteRecord($kacakId);
                response(false, null, 'Tutanak fotoğrafı kaydedilemediği için bildirim tamamlanmadı. Lütfen tekrar deneyin.');
            }

            $sahaAdet = 0;
            $sahaGonderilen = 0;
            if (!empty($_FILES['saha_fotolari']) && is_array($_FILES['saha_fotolari']['name'])) {
                $sahaGonderilen = count($_FILES['saha_fotolari']['name']);
                foreach ($_FILES['saha_fotolari']['name'] as $i => $ad) {
                    if ($sahaAdet >= \App\Model\KacakKontrolModel::MAX_SAHA_FOTO) {
                        break;
                    }
                    if (empty($ad) || $_FILES['saha_fotolari']['error'][$i] !== UPLOAD_ERR_OK) {
                        error_log(sprintf(
                            'PWA kaçak saha fotoğrafı atlandı: kacak_id=%d sira=%d ad=%s upload_error=%s',
                            $kacakId,
                            $i,
                            $ad !== '' ? $ad : '(bos)',
                            $_FILES['saha_fotolari']['error'][$i] ?? 'yok'
                        ));
                        continue;
                    }
                    try {
                        $yol = $KacakModel->storeUploadedFile([
                            'name' => $ad,
                            'tmp_name' => $_FILES['saha_fotolari']['tmp_name'][$i],
                            'error' => $_FILES['saha_fotolari']['error'][$i],
                            'size' => $_FILES['saha_fotolari']['size'][$i],
                        ], $kacakId, 'saha', $sahaCekim);
                        $KacakModel->addPhoto($kacakId, 'saha', $yol, $ad, (int) $personel_id, null, null,
                            \App\Model\KacakKontrolModel::cekimBilgisiCoz($sahaCekim, $_POST['saha_fotolari_cekim'][$i] ?? null));
                        $sahaAdet++;
                    } catch (\Throwable $e) {
                        error_log('PWA kaçak saha fotoğrafı yüklenemedi: ' . $e->getMessage());
                    }
                }
            }

            try {
                $BildirimModel = new \App\Model\BildirimModel();
                $BildirimModel->broadcastByPermission(
                    'kacak/list',
                    'Yeni Kaçak Bildirimi',
                    $personel->adi_soyadi . ', ' . date('d.m.Y', strtotime($kacakTarih)) . ' tarihli '
                    . ($_POST['tur'] ?? 'Kaçak') . ' tutanağı bildirdi (' . $kacakIlce . ').',
                    'index.php?p=kacak/list&tab=onay&kacak_token=' . Security::encrypt($kacakId),
                    'shield',
                    'info',
                    UserNotificationPreferenceModel::TYPE_KACAK_CREATED,
                    true
                );
            } catch (\Throwable $e) {
                error_log('Kaçak bildirimi yöneticilere iletilemedi: ' . $e->getMessage());
            }

            try {
                $kacakLogEk = $kacakClientUuid !== ''
                    ? ' (çevrimdışı kuyruktan, sahada ' . ($_POST['offline_olusturma'] ?? 'bilinmiyor') . ' tarihinde girildi)'
                    : '';
                (new \App\Model\SystemLogModel())->logAction(
                    0,
                    'Kaçak Bildirimi',
                    '[Personel PWA] ' . ($personel->adi_soyadi ?? 'Bilinmeyen') . ' #' . $kacakId
                    . ' numaralı kaçak tutanağını bildirdi' . $kacakLogEk . '.',
                    \App\Model\SystemLogModel::LEVEL_INFO
                );
            } catch (\Throwable $e) {
                error_log('Kaçak bildirimi loglanamadı: ' . $e->getMessage());
            }

            if ($sahaGonderilen > $sahaAdet) {
                error_log(sprintf(
                    'PWA kaçak saha fotoğrafı eksik kaydedildi: kacak_id=%d gonderilen=%d kaydedilen=%d',
                    $kacakId,
                    $sahaGonderilen,
                    $sahaAdet
                ));
            }

            response(true, [
                'id' => $kacakId,
                'saha_gonderilen' => $sahaGonderilen,
                'saha_kaydedilen' => $sahaAdet,
            ], 'Bildiriminiz iletildi. Yönetici onayı bekleniyor.');
            break;

        // ============ Araç KM Bildirim İşlemleri ============
        case 'save-km-report':
            $KmBildirim = new \App\Model\AracKmBildirimModel();
            $AracZimmetModel = new \App\Model\AracZimmetModel();
            $data = $_POST;
            unset($data['action']);
            $id = isset($data['id']) ? intval($data['id']) : 0;
            
            $personel_id = $_SESSION['personel_id'];
            $arac_id = intval($data['arac_id']);
            $tarih = $data['tarih'];
            $tur = $data['tur'];
            $bitis_km = intval($data['bitis_km']);

            if ($arac_id <= 0 || !$AracZimmetModel->hasAktifZimmet((int) $personel_id, $arac_id)) {
                response(false, null, 'Seçilen araç aktif olarak size zimmetli değil.');
            }

            $yeniFotoVar = isset($_FILES['resim']) && $_FILES['resim']['error'] === UPLOAD_ERR_OK;
            $guvenilirOkuma = false;
            $elleGiris = false;
            unset($data['ai_onaylanmama_nedeni'], $data['ai_onay_mi'], $data['onaylanan_km'], $data['onaylayan_id'], $data['onay_tarihi']);
            if ($yeniFotoVar) {
                $okunan = $_SESSION['km_foto_dogrulanan'][$arac_id] ?? null;
                $okunanGecerli = $okunan && time() - (int) $okunan['zaman'] <= 1800 && (int) $okunan['km'] === $bitis_km;
                if (!$okunanGecerli) {
                    $manuelIzin = (int) ($_SESSION['km_manuel_izin'][$arac_id] ?? 0);
                    if ($manuelIzin <= 0 || time() - $manuelIzin > 1800 || $bitis_km <= 0) {
                        response(false, null, 'KM değeri fotoğraftan okunmadı. Lütfen göstergenin fotoğrafını net biçimde yeniden çekin.');
                    }
                    $elleGiris = true;
                }
                $guvenilirOkuma = !$elleGiris && (int) ($okunan['guven'] ?? 0) >= 90;
            } else {
                $mevcutKm = $id > 0 ? $KmBildirim->getPersonelKm($id, (int) $personel_id) : null;
                if ($mevcutKm === null || $mevcutKm !== $bitis_km) {
                    response(false, null, 'KM değeri elle girilemez. Lütfen göstergenin fotoğrafını çekiniz.');
                }
            }

            // KM Doğrulaması (Backend)
            $lastKm = $KmBildirim->getLastKm($arac_id, $tarih, $tur, $id);
            if ($bitis_km < $lastKm) {
                response(false, null, "Hata: Girilen KM değeri ({$bitis_km}), önceki KM değerinden ({$lastKm}) düşük olamaz.");
            }
            if ($elleGiris && $lastKm > 0 && $bitis_km > $lastKm + 20000) {
                response(false, null, "Hata: Elle girilen KM değeri ({$bitis_km}), önceki KM değerinden ({$lastKm}) 20.000 km'den fazla yüksek olamaz.");
            }

            // Mükerrer Kayıt Kontrolü
            if ($KmBildirim->checkDuplicate($arac_id, $tarih, $tur, $id)) {
                $turLabel = $tur === 'sabah' ? 'Sabah' : 'Akşam';
                $tarihF = date('d.m.Y', strtotime($tarih));
                response(false, null, "Hata: {$tarihF} tarihi {$turLabel} dönemi için zaten bir bildiriminiz bulunuyor.");
            }

            // Eğer resim gelmişse yükle
            if (isset($_FILES['resim']) && $_FILES['resim']['error'] === UPLOAD_ERR_OK) {
                // Ana dizini bul (ersan_elk)
                $uploadDir = dirname(dirname(__DIR__)) . '/uploads/km_bildirim/';
                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                    throw new Exception('KM fotoğrafı yükleme dizini oluşturulamadı.');
                }
                if (!is_writable($uploadDir)) {
                    throw new Exception('KM fotoğrafı yükleme dizinine yazılamıyor.');
                }
                
                $storedImage = (new ImageUploadService())->store(
                    $_FILES['resim'],
                    $uploadDir,
                    'km_' . $personel_id,
                    1920,
                    85,
                    15 * 1024 * 1024
                );
                $data['resim_yolu'] = 'uploads/km_bildirim/' . $storedImage['filename'];
            }
            
            $data['personel_id'] = $personel_id;
            $data['firma_id'] = $personel->firma_id ?? $_SESSION['firma_id'] ?? null;
            $data['durum'] = 'beklemede'; // Her kayıtta/güncellemede beklemede olur
            $elleGirisNedeni = 'KM okuma servisi çalışmadığı için personel KM değerini elle girdi; fotoğrafla karşılaştırılarak onaylanmalı.';
            if ($elleGiris) {
                $data['ai_onaylanmama_nedeni'] = $elleGirisNedeni;
            }
            
            // Tarih kontrolü
            if (empty($data['tarih'])) {
                $data['tarih'] = date('Y-m-d');
            }
            
            $result = $KmBildirim->saveWithAttr($data);

            if ($result) {
                $kayitId = $id > 0 ? $id : (int) \App\Helper\Security::decrypt($result);
                $aiSonuc = null;
                if ($elleGiris) {
                    unset($_SESSION['km_manuel_izin'][$arac_id]);
                    $elleLogMesaj = 'Personel ID: ' . (int) $personel_id . ', Araç ID: ' . $arac_id . ', Kayıt ID: ' . $kayitId . ', KM: ' . $bitis_km . ' (okuma servisi kapalıyken elle girildi)';
                    $elleLogKullanici = (int) ($_SESSION['user_id'] ?? 0);
                    if ($elleLogKullanici > 0) {
                        try {
                            (new \App\Model\SystemLogModel())->logAction($elleLogKullanici, 'KM Elle Giriş', $elleLogMesaj, \App\Model\SystemLogModel::LEVEL_WARNING);
                        } catch (\Throwable $logHatasi) {
                            error_log('PWA KM elle giriş logu yazılamadı: ' . $logHatasi->getMessage());
                        }
                    } else {
                        error_log('PWA KM elle giriş: ' . $elleLogMesaj);
                    }
                }

                $erkenYanitGonderildi = responseEarly(
                    true,
                    ['otomatik_onaylandi' => false, 'ai_kontrol_bekliyor' => !$elleGiris],
                    $elleGiris
                        ? 'KM bildiriminiz alındı. Değer elle girildiği için yönetici onayına gönderildi.'
                        : 'KM bildiriminiz alındı. Fotoğraf yapay zekâ ile kontrol ediliyor; onay gerekirse bildirim olarak iletilecek.'
                );
                if ($erkenYanitGonderildi) {
                    set_time_limit(300);
                }

                // Fotoğraf kaydedildikten hemen sonra yapay zekâ kontrolünü çalıştır.
                // Analiz hatası bildirim kaydını bozmaz; kayıt manuel onayda kalır.
                if (!$elleGiris) {
                    try {
                        $aiKontrol = new \App\Service\KmBildirimAiKontrolService();
                        $aiSonuc = $aiKontrol->kontrolEtVeOnayla([$kayitId], null, $guvenilirOkuma);
                    } catch (\Throwable $e) {
                        error_log("PWA KM otomatik AI kontrol hatası (ID {$kayitId}): " . $e->getMessage());
                    }
                }

                $otomatikOnaylandi = (int) ($aiSonuc['onaylanan'] ?? 0) === 1;
                $aiNedeni = $elleGiris ? $elleGirisNedeni : trim((string) ($aiSonuc['sonuclar'][0]['neden'] ?? 'Yapay zekâ doğrulama kuralları karşılanmadı.'));
                $tarihFormatli = date('d.m.Y', strtotime($data['tarih']));
                $turLabel = $data['tur'] === 'sabah' ? 'Sabah' : 'Akşam';
                $bildirimDetayi = "{$tarihFormatli} tarihli {$turLabel} bildirimi: " . $data['bitis_km'] . ' KM.';

                // Başarılı otomatik onaylar için bildirim üretme. Yalnızca manuel
                // kontrol bekleyen kayıtları personele ve yöneticilere bildir.
                if (!$otomatikOnaylandi) {
                    try {
                        $BildirimModel = new \App\Model\BildirimModel();
                        $pwaUserId = (int) ($_SESSION['user_id'] ?? 0);

                    $personelBaslik = 'KM Bildirimi Otomatik Onaylanmadı';
                    $personelMesaj = $bildirimDetayi . ' Yönetici onayına gönderildi. Neden: ' . $aiNedeni;
                    $BildirimModel->broadcastByPermission(
                        'arac-takip/km-onaylari',
                        'KM Bildirimi Otomatik Onaylanmadı',
                        $personel->adi_soyadi . ' – ' . $bildirimDetayi . ' Manuel onay bekliyor. Neden: ' . $aiNedeni,
                        'index?p=arac-takip/km-onaylari',
                        'error-circle',
                        'warning',
                        UserNotificationPreferenceModel::TYPE_KM,
                        true
                    );

                        if ($pwaUserId > 0) {
                            $BildirimModel->createNotification(
                                $pwaUserId,
                                $personelBaslik,
                                $personelMesaj,
                                'index.php?page=ana-sayfa',
                                'error-circle',
                                'warning',
                                UserNotificationPreferenceModel::TYPE_KM
                            );

                            try {
                                $pushService = new \App\Service\PushNotificationService();
                                $pushService->sendToUser($pwaUserId, [
                                    'title' => $personelBaslik,
                                    'body' => $personelMesaj,
                                    'url' => 'index.php?page=ana-sayfa',
                                ], true, UserNotificationPreferenceModel::TYPE_KM);
                            } catch (\Throwable $pushError) {
                                error_log('KM AI personel push bildirimi gönderilemedi: ' . $pushError->getMessage());
                            }
                        }
                    } catch (\Throwable $bildirimError) {
                        error_log('KM AI sonuç bildirimi oluşturulamadı: ' . $bildirimError->getMessage());
                    }
                }

                if ($erkenYanitGonderildi) {
                    exit;
                }

                $mesaj = $otomatikOnaylandi
                    ? 'KM bildiriminiz fotoğrafla eşleşti ve otomatik olarak onaylandı.'
                    : 'KM bildiriminiz otomatik onaylanmadı ve yönetici onayına gönderildi. Neden: ' . $aiNedeni;
                response(true, [
                    'otomatik_onaylandi' => $otomatikOnaylandi,
                    'otomatik_onay_nedeni' => $aiNedeni,
                ], $mesaj);
            } else {
                response(false, null, 'Bildirim kaydedilemedi.');
            }
            break;

        case 'get-km-history':
            $KmBildirim = new \App\Model\AracKmBildirimModel();
            $history = $KmBildirim->getPersonelHistory($personel_id, 20); // Son 20 kayıt
            
            $data = [];
            foreach ($history as $item) {
                $item->tarih_format = date('d.m.Y', strtotime($item->tarih));
                $item->tur_label = $item->tur === 'sabah' ? 'Sabah' : 'Akşam';
                $item->resim_url = !empty($item->resim_yolu) ? 'km-foto.php?id=' . (int) $item->id : null;
                $data[] = $item;
            }
            
            response(true, $data);
            break;
            
        case 'read-km-photo':
            $arac_id = isset($_POST['arac_id']) ? intval($_POST['arac_id']) : 0;
            $AracZimmetModel = new \App\Model\AracZimmetModel();
            if ($arac_id <= 0 || !$AracZimmetModel->hasAktifZimmet((int) $personel_id, $arac_id)) {
                response(false, null, 'Seçilen araç aktif olarak size zimmetli değil.');
            }

            $simdi = time();
            $okumalar = array_values(array_filter(
                (array) ($_SESSION['km_foto_okumalari'] ?? []),
                static fn($zaman) => $simdi - (int) $zaman < 600
            ));
            if (count($okumalar) >= 12) {
                response(false, null, 'Çok sık fotoğraf okutuldu. Lütfen biraz bekleyip tekrar deneyiniz.');
            }
            $okumalar[] = $simdi;
            $_SESSION['km_foto_okumalari'] = $okumalar;

            $dosya = $_FILES['resim'] ?? null;
            if (!$dosya || ($dosya['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || empty($dosya['tmp_name']) || !is_uploaded_file($dosya['tmp_name'])) {
                response(false, null, 'Fotoğraf alınamadı. Lütfen tekrar deneyiniz.');
            }
            if ((int) $dosya['size'] > 8 * 1024 * 1024) {
                response(false, null, 'Fotoğraf çok büyük. Lütfen tekrar çekiniz.');
            }
            $dosyaMime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($dosya['tmp_name']);
            if (!in_array($dosyaMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                response(false, null, 'Yalnızca JPG, PNG veya WEBP fotoğraf okutabilirsiniz.');
            }

            $okumaTarihi = (string) ($_POST['tarih'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $okumaTarihi)) {
                $okumaTarihi = date('Y-m-d');
            }
            $okumaTuru = ($_POST['tur'] ?? '') === 'aksam' ? 'aksam' : 'sabah';
            $oncekiKm = null;
            try {
                $oncekiKm = (int) (new \App\Model\AracKmBildirimModel())->getLastKm($arac_id, $okumaTarihi, $okumaTuru, (int) ($_POST['exclude_id'] ?? 0));
            } catch (\Throwable $e) {
                error_log('PWA KM önceki değer alınamadı: ' . $e->getMessage());
            }

            session_write_close();

            try {
                $okunan = (new \App\Service\KmBildirimAiKontrolService())->fotografKmOku($dosya['tmp_name'], $dosyaMime, ($_POST['kirpim'] ?? '') === '1', $oncekiKm);
            } catch (\Throwable $e) {
                error_log('PWA KM fotoğraf okuma hatası (personel ' . (int) $personel_id . ', araç ' . $arac_id . '): ' . $e->getMessage());
                if ($e->getCode() === \App\Service\KmBildirimAiKontrolService::SERVIS_KULLANILAMIYOR) {
                    $elleGirisDestekli = ($_POST['elle_giris'] ?? '') === '1';
                    @session_start();
                    if ($elleGirisDestekli) {
                        $_SESSION['km_manuel_izin'][$arac_id] = time();
                    }
                    unset($_SESSION['km_foto_dogrulanan'][$arac_id]);
                    session_write_close();
                    $logKullanici = (int) ($_SESSION['user_id'] ?? 0);
                    if ($logKullanici > 0) {
                        try {
                            (new \App\Model\SystemLogModel())->logAction($logKullanici, 'KM Fotoğraf Okuma Servis Hatası', 'Personel ID: ' . (int) $personel_id . ', Araç ID: ' . $arac_id . ', Hata: ' . $e->getMessage(), \App\Model\SystemLogModel::LEVEL_CRITICAL);
                        } catch (\Throwable $logHatasi) {
                            error_log('PWA KM servis hatası logu yazılamadı: ' . $logHatasi->getMessage());
                        }
                    }
                    if (!$elleGirisDestekli) {
                        response(false, ['servis_hatasi' => true, 'elle_giris' => false], 'KM okuma servisi şu anda çalışmıyor. KM değerini elle girebilmek için uygulamayı tamamen kapatıp yeniden açın.');
                    }
                    response(false, ['servis_hatasi' => true, 'elle_giris' => true], 'KM okuma servisi şu anda çalışmıyor; sorun fotoğrafınızda değil. Göstergedeki KM değerini elle yazabilirsiniz, kayıt yönetici onayına gönderilir.');
                }
                response(false, null, 'Fotoğraftan KM okunamadı. Lütfen fotoğrafı yeniden çekiniz.');
            }

            $okunduMu = $okunan['km'] !== null && $okunan['gosterge_gorunur'] && !empty($okunan['dogrulandi']) && $okunan['guven'] >= 90;
            @session_start();
            if ($okunduMu) {
                $_SESSION['km_foto_dogrulanan'][$arac_id] = ['km' => (int) $okunan['km'], 'guven' => (int) $okunan['guven'], 'zaman' => time()];
            } else {
                unset($_SESSION['km_foto_dogrulanan'][$arac_id]);
            }
            session_write_close();
            $logKullanici = (int) ($_SESSION['user_id'] ?? 0);
            $logMesaj = 'Personel ID: ' . (int) $personel_id . ', Araç ID: ' . $arac_id . ', Sonuç: '
                . ($okunduMu ? 'KM ' . $okunan['km'] . ' okundu (güven %' . $okunan['guven'] . ')' : 'okunamadı');
            if ($logKullanici > 0) {
                try {
                    (new \App\Model\SystemLogModel())->logAction($logKullanici, 'KM Fotoğraf Okuma', $logMesaj, \App\Model\SystemLogModel::LEVEL_INFO);
                } catch (\Throwable $logHatasi) {
                    error_log('PWA KM fotoğraf okuma logu yazılamadı: ' . $logHatasi->getMessage());
                }
            } else {
                error_log('PWA KM fotoğraf okuma: ' . $logMesaj);
            }

            response(true, [
                'okundu' => $okunduMu,
                'km' => $okunduMu ? $okunan['km'] : null,
                'guven' => $okunan['guven'],
                'ondalik_hane' => $okunan['ondalik_hane'],
            ], $okunduMu ? 'KM değeri fotoğraftan okundu.' : 'Göstergedeki KM net okunamadı.');
            break;

        case 'get-last-km':
            $arac_id = isset($_POST['arac_id']) ? intval($_POST['arac_id']) : 0;
            $tarih = $_POST['tarih'] ?? date('Y-m-d');
            $tur = $_POST['tur'] ?? 'sabah';
            $exclude_id = isset($_POST['exclude_id']) ? intval($_POST['exclude_id']) : 0;
            
            $KmBildirim = new \App\Model\AracKmBildirimModel();
            $lastKm = $KmBildirim->getLastKm($arac_id, $tarih, $tur, $exclude_id);
            $alreadyExists = $KmBildirim->checkDuplicate($arac_id, $tarih, $tur, $exclude_id);
            
            response(true, [
                'last_km' => $lastKm,
                'exists' => $alreadyExists
            ]);
            break;

        // ===== İhbar İşlemleri =====
        case 'ihbarFoto':
            $fotoId = (int) ($_GET['foto_id'] ?? 0);
            $IhbarModel = new App\Model\IhbarModel();
            $stmt = $IhbarModel->getDb()->prepare(
                "SELECT f.dosya_yolu, f.kucuk_yol
                 FROM ihbar_fotograflari f
                 INNER JOIN ihbarlar i ON i.id = f.ihbar_id
                 LEFT JOIN ihbar_atamalar a ON a.ihbar_id = i.id AND a.personel_id = ? AND a.silinme_tarihi IS NULL
                 WHERE f.id = ?
                   AND i.silinme_tarihi IS NULL
                   AND (i.bildiren_personel_id = ? OR a.personel_id IS NOT NULL)
                 LIMIT 1"
            );
            $stmt->execute([(int) $personel_id, $fotoId, (int) $personel_id]);
            $satir = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $dosyaYolu = $satir['dosya_yolu'] ?? '';

            if ($dosyaYolu !== '' && ($_GET['boyut'] ?? '') === 'kucuk' && !empty($satir['kucuk_yol'])) {
                $kucukTam = realpath(dirname(dirname(__DIR__)) . '/' . ltrim($satir['kucuk_yol'], '/'));
                if ($kucukTam && is_file($kucukTam)) {
                    $dosyaYolu = $satir['kucuk_yol'];
                }
            }

            $uploadRoot = realpath(dirname(dirname(__DIR__)) . '/uploads/ihbar');
            $dosya = $dosyaYolu
                ? realpath(dirname(dirname(__DIR__)) . '/' . ltrim($dosyaYolu, '/'))
                : false;

            if (!$uploadRoot || !$dosya || strpos($dosya, $uploadRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($dosya)) {
                http_response_code(404);
                exit;
            }

            header_remove('Content-Type');
            App\Helper\MedyaServis::gonder($dosya, 86400);
            exit;

        case 'createIhbar':
            pwaIhbarLog('create_started', [
                'post_keys' => array_keys($_POST),
                'selected_file_count' => count($_FILES['fotograflar']['name'] ?? []),
            ]);
            $IhbarModel = new App\Model\IhbarModel();
            $ihbarTuru = trim($_POST['ihbar_turu'] ?? '');
            if (!in_array($ihbarTuru, App\Model\IhbarModel::IHBAR_TURLERI, true)) throw new Exception('Geçerli bir ihbar türü seçiniz.');

            $ilce = trim($_POST['ilce'] ?? '');
            if ($ilce === '') {
                throw new Exception('İlçe seçimi zorunludur.');
            }

            $mahalle = trim($_POST['mahalle'] ?? '');
            if ($mahalle === '') {
                throw new Exception('Mahalle alanı zorunludur.');
            }

            $aciklama = trim($_POST['aciklama'] ?? '');
            if ($aciklama === '') {
                throw new Exception('Açıklama zorunludur.');
            }

            if (!is_numeric($_POST['konum_lat'] ?? null) || !is_numeric($_POST['konum_lng'] ?? null)) {
                throw new Exception('Konum bilgisi zorunludur. Lütfen konumunuzu ekleyin.');
            }

            if (empty($_FILES['fotograflar']) || empty($_FILES['fotograflar']['name'][0])) {
                throw new Exception('En az 1 adet ihbar fotoğrafı yüklenmelidir.');
            }

            $ihbarDb = $IhbarModel->getDb();
            if (!isset($GLOBALS['pwaTransfer'])) $ihbarDb->beginTransaction();

            $ihbarId = $IhbarModel->create([
                'ihbar_turu' => $ihbarTuru,
                'ilce' => $ilce,
                'mahalle' => $mahalle,
                'telefon' => trim($_POST['telefon'] ?? '') ?: null,
                'komsu_abone_no' => trim($_POST['komsu_abone_no'] ?? '') ?: null,
                'aciklama' => $aciklama,
                'konum_lat' => (float) $_POST['konum_lat'],
                'konum_lng' => (float) $_POST['konum_lng'],
                'konum_dogruluk' => is_numeric($_POST['konum_dogruluk'] ?? null) ? (float) $_POST['konum_dogruluk'] : null,
                'bildiren_personel_id' => $personel_id,
            ]);

            // Sonraki yeniden hesaplama/operatör kontrolü için görevdeki Kaçak personellerinden güncel konum iste.
            (new PersonelHareketleriModel())->requestKacakPersonelKonumlari(
                (int) ($_SESSION['firma_id'] ?? $personel->firma_id ?? 0)
            );

            $atananPersonelId = null;
            if (is_numeric($_POST['konum_lat'] ?? null) && is_numeric($_POST['konum_lng'] ?? null)) {
                $atananPersonelId = $IhbarModel->autoAssignNearest(
                    $ihbarId,
                    (float) $_POST['konum_lat'],
                    (float) $_POST['konum_lng'],
                    (int) $personel_id
                );
            }

            // Fotoğraf yükleme
            $uploadedPhotoCount = 0;
            $selectedPhotoCount = count($_FILES['fotograflar']['name'] ?? []);
            $kaydedilenFotoDosyalari = [];
            $fotoVeritabaniHatasi = false;
            $projeKoku = dirname(dirname(__DIR__));
            if (!empty($_FILES['fotograflar']) && !empty($_FILES['fotograflar']['name'][0])) {
                $maxFiles = min(count($_FILES['fotograflar']['name']), App\Model\IhbarModel::MAX_FOTO);

                for ($i = 0; $i < $maxFiles; $i++) {
                    if (($_FILES['fotograflar']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }

                    $fotoSonuc = null;
                    try {
                        $fotoSonuc = App\Model\IhbarModel::storeUploadedFoto([
                            'name' => $_FILES['fotograflar']['name'][$i],
                            'tmp_name' => $_FILES['fotograflar']['tmp_name'][$i],
                            'error' => $_FILES['fotograflar']['error'][$i],
                            'size' => $_FILES['fotograflar']['size'][$i],
                        ], $ihbarId);
                        $kaydedilenFotoDosyalari[] = $fotoSonuc['yol'];
                        if (!empty($fotoSonuc['kucuk'])) {
                            $kaydedilenFotoDosyalari[] = $fotoSonuc['kucuk'];
                        }

                        $IhbarModel->addFotograf($ihbarId, $fotoSonuc['yol'], $fotoSonuc['kucuk']);
                        $uploadedPhotoCount++;
                    } catch (PDOException $e) {
                        error_log('PWA ihbar fotoğrafı veritabanına yazılamadı (ihbar ' . $ihbarId . '): ' . $e->getMessage());
                        $fotoVeritabaniHatasi = true;
                        break;
                    } catch (Throwable $e) {
                        error_log('PWA ihbar fotoğrafı yüklenemedi (ihbar ' . $ihbarId . '): ' . $e->getMessage());
                    }
                }
            }

            if ($fotoVeritabaniHatasi || ($selectedPhotoCount > 0 && $uploadedPhotoCount === 0)) {
                if ($ihbarDb->inTransaction()) {
                    $ihbarDb->rollBack();
                }
                foreach ($kaydedilenFotoDosyalari as $kaydedilenYol) {
                    $tamYol = $projeKoku . '/' . ltrim($kaydedilenYol, '/');
                    if (is_file($tamYol)) {
                        @unlink($tamYol);
                    }
                }
                if ($fotoVeritabaniHatasi) {
                    throw new RuntimeException('İhbar fotoğrafları sunucuya kaydedilemedi. Kayıt cihazınızda korunuyor, daha sonra tekrar denenecek.');
                }
                throw new Exception('Seçilen fotoğraflar yüklenemedi. Desteklenen formatlar: JPG, PNG ve WEBP.');
            }

            pwaIhbarVideoYukle($IhbarModel, $ihbarId);

            if (isset($GLOBALS['pwaTransfer'])) {
                $GLOBALS['pwaTransfer']->finish(['success' => true, 'data' => ['target_token' => Security::encrypt($ihbarId)], 'message' => 'İhbarınız kaydedildi.']);
            } else {
                $ihbarDb->commit();
            }

            if ($atananPersonelId) {
                try {
                    $pushService = new PushNotificationService();
                    $pushService->sendToPersonel($atananPersonelId, [
                        'title' => '📍 Yakınınızdaki İhbar',
                        'body' => 'Konumunuza en yakın yeni ihbar size otomatik yönlendirildi.',
                        'url' => '?page=ihbar&ihbar_id=' . (int) $ihbarId . '&tip=gelen'
                    ]);
                } catch (Exception $e) {
                    error_log('Otomatik ihbar yönlendirme push hatası: ' . $e->getMessage());
                }
            }

            // Bildirim: "İhbar Yönetimi" yetkisine sahip kullanıcılara (Kaçak Kontrol Sorumlusu vb.)
            try {
                $sorumlular = pwaGetUsersByPermissionName('ihbar/list');
                $personelAdi = $personel->adi_soyadi ?? 'Personel';

                foreach ($sorumlular as $sorumlu) {
                    $bildirimModel = new BildirimModel();
                    $bildirimModel->createNotification(
                        (int) $sorumlu->id,
                        '📣 Yeni İhbar',
                        $personelAdi . ' tarafından yeni bir ihbar bildirildi.',
                        'index.php?p=ihbar/list&ihbar_id=' . (int) $ihbarId,
                        'alert-triangle',
                        'danger',
                        \App\Model\UserNotificationPreferenceModel::TYPE_IHBAR_CREATED
                    );

                    try {
                        $pushService = new PushNotificationService();
                        $pushService->sendToUser((int) $sorumlu->id, [
                            'title' => '📣 Yeni İhbar',
                            'body' => $personelAdi . ' tarafından yeni bir ihbar bildirildi.',
                            'url' => 'index.php?p=ihbar/list&ihbar_id=' . (int) $ihbarId
                        ], true, \App\Model\UserNotificationPreferenceModel::TYPE_IHBAR_CREATED);
                    } catch (Exception $e) {
                        error_log('İhbar push bildirim hatası: ' . $e->getMessage());
                    }
                }
            } catch (Exception $e) {
                error_log('İhbar bildirim süreci hatası: ' . $e->getMessage());
            }

            pwaIhbarLog('create_completed', [
                'ihbar_id' => $ihbarId,
                'selected_photo_count' => $selectedPhotoCount,
                'uploaded_photo_count' => $uploadedPhotoCount,
            ]);
            response(true, ['id' => $ihbarId, 'request_id' => $pwaRequestId], 'İhbarınız başarıyla kaydedildi.');
            break;

        case 'listIhbarlarim':
            $IhbarModel = new App\Model\IhbarModel();
            $rows = $IhbarModel->getPersonelinIhbarlari($personel_id);

            $data = array_map(function ($item) {
                return [
                    'id' => (int) $item->id,
                    'ihbar_turu' => $item->ihbar_turu,
                    'ilce' => $item->ilce,
                    'mahalle' => $item->mahalle,
                    'telefon' => $item->telefon,
                    'komsu_abone_no' => $item->komsu_abone_no,
                    'aciklama' => $item->aciklama,
                    'konum_lat' => $item->konum_lat,
                    'konum_lng' => $item->konum_lng,
                    'konum_dogruluk' => $item->konum_dogruluk,
                    'durum' => $item->durum,
                    'duzenlenebilir' => !in_array($item->durum, ['olumlu', 'olumsuz'], true),
                    'edit_token' => !in_array($item->durum, ['olumlu', 'olumsuz'], true) ? Security::encrypt($item->id) : '',
                    'atanan_ekip_adi' => $item->atanan_ekip_adi,
                    'tarih' => date('d.m.Y H:i', strtotime($item->created_at)),
                ];
            }, $rows);

            response(true, $data);
            break;

        case 'updateIhbar':
            $IhbarModel = new App\Model\IhbarModel();
            $id = (int) Security::decrypt((string) ($_POST['edit_token'] ?? ''));

            $ihbarTuru = trim($_POST['ihbar_turu'] ?? '');
            if (!in_array($ihbarTuru, App\Model\IhbarModel::IHBAR_TURLERI, true)) throw new Exception('Geçerli bir ihbar türü seçiniz.');

            $ilce = trim($_POST['ilce'] ?? '');
            if ($ilce === '') {
                throw new Exception('İlçe seçimi zorunludur.');
            }

            $mahalle = trim($_POST['mahalle'] ?? '');
            if ($mahalle === '') {
                throw new Exception('Mahalle alanı zorunludur.');
            }

            $aciklama = trim($_POST['aciklama'] ?? '');
            if ($aciklama === '') {
                throw new Exception('Açıklama zorunludur.');
            }

            if (!is_numeric($_POST['konum_lat'] ?? null) || !is_numeric($_POST['konum_lng'] ?? null)) {
                throw new Exception('Konum bilgisi zorunludur.');
            }

            $IhbarModel->updateByBildiren($id, (int) $personel_id, [
                'ihbar_turu' => $ihbarTuru,
                'ilce' => $ilce,
                'mahalle' => $mahalle,
                'telefon' => trim($_POST['telefon'] ?? '') ?: null,
                'komsu_abone_no' => trim($_POST['komsu_abone_no'] ?? '') ?: null,
                'aciklama' => $aciklama,
                'konum_lat' => (float) $_POST['konum_lat'],
                'konum_lng' => (float) $_POST['konum_lng'],
                'konum_dogruluk' => is_numeric($_POST['konum_dogruluk'] ?? null) ? (float) $_POST['konum_dogruluk'] : null,
            ]);

            // Fotoğraf ekleme (toplam foto sınırını aşmayacak şekilde)
            if (!empty($_FILES['fotograflar']) && !empty($_FILES['fotograflar']['name'][0])) {
                $kalanKota = max(0, App\Model\IhbarModel::MAX_FOTO - $IhbarModel->countFotograflar($id));

                if ($kalanKota > 0) {
                    $maxFiles = min(count($_FILES['fotograflar']['name']), $kalanKota);

                    for ($i = 0; $i < $maxFiles; $i++) {
                        if (($_FILES['fotograflar']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                            continue;
                        }

                        try {
                            $fotoSonuc = App\Model\IhbarModel::storeUploadedFoto([
                                'name' => $_FILES['fotograflar']['name'][$i],
                                'tmp_name' => $_FILES['fotograflar']['tmp_name'][$i],
                                'error' => $_FILES['fotograflar']['error'][$i],
                                'size' => $_FILES['fotograflar']['size'][$i],
                            ], $id);

                            $IhbarModel->addFotograf($id, $fotoSonuc['yol'], $fotoSonuc['kucuk']);
                        } catch (Throwable $e) {
                            if (isset($GLOBALS['pwaTransfer'])) throw $e;
                            error_log('PWA ihbar fotoğrafı güncellemede yüklenemedi (ihbar ' . $id . '): ' . $e->getMessage());
                        }
                    }
                }
            }

            pwaIhbarVideoYukle($IhbarModel, $id);

            response(true, ['id' => $id], 'İhbarınız güncellendi.');
            break;

        case 'listGelenIhbarlar':
            $IhbarModel = new App\Model\IhbarModel();
            $rows = $IhbarModel->getPersoneleAtananIhbarlar($personel_id);

            $data = array_map(function ($item) {
                return [
                    'id' => (int) $item->id,
                    'ihbar_turu' => $item->ihbar_turu,
                    'ilce' => $item->ilce,
                    'mahalle' => $item->mahalle,
                    'aciklama' => $item->aciklama,
                    'durum' => $item->durum,
                    'atanan_ekip_adi' => null,
                    'tarih' => date('d.m.Y H:i', strtotime($item->created_at)),
                ];
            }, $rows);

            response(true, $data);
            break;

        case 'ihbarDetay':
            $IhbarModel = new App\Model\IhbarModel();
            $id = (int) ($_POST['id'] ?? 0);
            $ihbar = $IhbarModel->getById($id);

            if (!$ihbar) {
                throw new Exception('Kayıt bulunamadı.');
            }

            $fotograflar = array_map(function ($f) {
                return [
                    'id' => (int) $f->id,
                    'medya_tipi' => $f->medya_tipi ?? 'foto',
                    'kaynak' => $f->kaynak ?? 'bildirim',
                    'sure_saniye' => $f->sure_saniye !== null ? (int) $f->sure_saniye : null,
                    'kucuk_var' => (bool) ($f->kucuk_var ?? false),
                    'url' => 'api.php?action=ihbarFoto&foto_id=' . (int) $f->id,
                    'kucuk_url' => 'api.php?action=ihbarFoto&boyut=kucuk&foto_id=' . (int) $f->id,
                ];
            }, $ihbar->fotograflar);

            $tarihce = array_map(function ($t) {
                return [
                    'aciklama' => $t->aciklama,
                    'ekleyen_adi' => $t->ekleyen_adi,
                    'tarih' => date('d.m.Y H:i', strtotime($t->created_at)),
                ];
            }, $ihbar->tarihce);

            response(true, [
                'id' => (int) $ihbar->id,
                'ihbar_turu' => $ihbar->ihbar_turu,
                'ilce' => $ihbar->ilce,
                'mahalle' => $ihbar->mahalle,
                'telefon' => $ihbar->telefon,
                'komsu_abone_no' => $ihbar->komsu_abone_no,
                'aciklama' => $ihbar->aciklama,
                'konum_lat' => $ihbar->konum_lat,
                'konum_lng' => $ihbar->konum_lng,
                'konum_dogruluk' => $ihbar->konum_dogruluk,
                'durum' => $ihbar->durum,
                'tutanak_no' => $ihbar->tutanak_no,
                'olumsuz_sebep' => $ihbar->olumsuz_sebep,
                'fotograflar' => $fotograflar,
                'tarihce' => $tarihce,
            ]);
            break;

        case 'ihbarNotEkle':
            $IhbarModel = new App\Model\IhbarModel();
            $id = (int) ($_POST['id'] ?? 0);
            $aciklama = trim($_POST['aciklama'] ?? '');

            if ($aciklama === '') {
                throw new Exception('Not boş olamaz.');
            }

            $atananIds = $IhbarModel->getAtananPersonelIds($id);
            if (!in_array((int) $personel_id, $atananIds, true)) {
                throw new Exception('Bu ihbara not ekleme yetkiniz yok.');
            }

            $IhbarModel->addNote($id, $aciklama, 'personel', (int) $personel_id);
            response(true, null, 'Not eklendi.');
            break;

        case 'ihbarSonuclandir':
            $IhbarModel = new App\Model\IhbarModel();
            $id = (int) ($_POST['id'] ?? 0);
            $durum = $_POST['durum'] ?? '';
            $tutanakNo = trim($_POST['tutanak_no'] ?? '') ?: null;
            $sebep = trim($_POST['sebep'] ?? '') ?: null;

            $atananIds = $IhbarModel->getAtananPersonelIds($id);
            if (!in_array((int) $personel_id, $atananIds, true)) {
                throw new Exception('Bu ihbarı sonuçlandırma yetkiniz yok.');
            }

            $IhbarModel->closeSonuc($id, $durum, $tutanakNo, $sebep, 'personel', (int) $personel_id);

            $yuklenenFoto = 0;
            $yuklenenVideo = 0;
            $secilenMedya = 0;
            if (!empty($_FILES['fotograflar']) && !empty($_FILES['fotograflar']['name'][0])) {
                $kalanKota = max(0, App\Model\IhbarModel::MAX_FOTO - $IhbarModel->countFotograflar($id, 'sonuc'));
                $maxFiles = min(count($_FILES['fotograflar']['name']), $kalanKota);
                $secilenMedya += count($_FILES['fotograflar']['name']);

                for ($i = 0; $i < $maxFiles; $i++) {
                    if (($_FILES['fotograflar']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                        continue;
                    }

                    try {
                        $fotoSonuc = App\Model\IhbarModel::storeUploadedFoto([
                            'name' => $_FILES['fotograflar']['name'][$i],
                            'tmp_name' => $_FILES['fotograflar']['tmp_name'][$i],
                            'error' => $_FILES['fotograflar']['error'][$i],
                            'size' => $_FILES['fotograflar']['size'][$i],
                        ], $id);

                        $IhbarModel->addFotograf($id, $fotoSonuc['yol'], $fotoSonuc['kucuk'], 'sonuc', (int) $personel_id);
                        $yuklenenFoto++;
                    } catch (Throwable $e) {
                        error_log('PWA ihbar sonuç fotoğrafı yüklenemedi (ihbar ' . $id . '): ' . $e->getMessage());
                    }
                }
            }

            if (!empty($_FILES['videolar']['name'][0])) {
                $secilenMedya += count($_FILES['videolar']['name']);
            }
            $yuklenenVideo = pwaIhbarVideoYukle($IhbarModel, $id, 'sonuc', (int) $personel_id);

            if ($yuklenenFoto + $yuklenenVideo > 0) {
                $IhbarModel->addTarihce(
                    $id,
                    'not',
                    "Sonuç kanıtı eklendi: {$yuklenenFoto} fotoğraf, {$yuklenenVideo} video.",
                    'personel',
                    (int) $personel_id
                );
            }

            $mesaj = 'İhbar sonuçlandırıldı.';
            if ($secilenMedya > $yuklenenFoto + $yuklenenVideo) {
                $mesaj .= ' Bazı dosyalar yüklenemedi; ihbar detayından kontrol ediniz.';
            }
            response(true, null, $mesaj);
            break;

        // =====================================================
        // APARAT TAKİP (kesme-açma ekipleri)
        // =====================================================
        case 'getAparatBilgi':
            aparatYetkiKontrol($personel);

            $AparatStok = new \App\Model\AparatStokModel();
            $AparatTip = new \App\Model\AparatTipiModel();
            $AparatTransfer = new \App\Model\AparatTransferModel();

            $ekip = $AparatStok->aktifEkip((int) $personel_id);
            if (!$ekip) {
                response(false, null, 'Tanımlı bir ekibiniz bulunmuyor. Yöneticinizle görüşün.');
            }

            $ekipId = (int) $ekip['id'];
            $bakiyeler = $AparatStok->ekipBakiyeleri($ekipId);
            $kritikler = $AparatStok->ekipKritikleri($ekipId);
            $bekleyenGiden = $AparatTransfer->bekleyenGidenAdetleri($ekipId);
            $tipler = [];

            foreach ($AparatTip->listele(true) as $t) {
                $tipId = (int) $t['id'];
                $tipler[] = [
                    'id' => $tipId,
                    'ad' => $t['ad'],
                    'kod' => $t['kod'],
                    'renk' => $t['renk'],
                    'adet' => (int) ($bakiyeler[$tipId] ?? 0),
                    'kritik_esik' => (int) $t['ekip_kritik_stok'],
                    'kritik' => isset($kritikler[$tipId]),
                    'gonderilebilir' => max(0, (int) ($bakiyeler[$tipId] ?? 0) - (int) ($bekleyenGiden[$tipId] ?? 0)),
                ];
            }

            // Ekip kodu yerine sahada kimlerin çalıştığı gösterilir.
            $uyeHaritasi = $AparatStok->ekipUyeHaritasi();

            $ekipListesi = [];
            $aparatFirmaId = (int) ($_SESSION['firma_id'] ?? 0);
            $kendiSahip = $AparatStok->stokSahibiCoz($aparatFirmaId, $ekipId);
            $gorulenSahipler = [$kendiSahip['sahip_tipi'] . ':' . $kendiSahip['sahip_id'] => true];
            foreach ($AparatStok->ekipler() as $e) {
                if ((int) $e['id'] === $ekipId) {
                    continue;
                }
                $digerId = (int) $e['id'];
                $digerSahip = $AparatStok->stokSahibiCoz($aparatFirmaId, $digerId);
                $sahipAnahtari = $digerSahip['sahip_tipi'] . ':' . $digerSahip['sahip_id'];
                if (isset($gorulenSahipler[$sahipAnahtari])) {
                    continue;
                }
                $gorulenSahipler[$sahipAnahtari] = true;
                $ekipListesi[] = [
                    'id' => $digerId,
                    'ad' => ($uyeHaritasi[$digerId] ?? '') !== ''
                        ? $uyeHaritasi[$digerId] . ' (' . $e['tur_adi'] . ')'
                        : $e['tur_adi'],
                ];
            }

            $kendiUyeleri = [];
            foreach ($AparatStok->ekipUyeleri($ekipId) as $uye) {
                $kendiUyeleri[] = [
                    'id' => (int) $uye['id'],
                    'ad' => $uye['adi_soyadi'],
                    'sef' => (int) $uye['ekip_sefi_mi'] === 1,
                ];
            }

            response(true, [
                'ekip' => [
                    'id' => $ekipId,
                    'ad' => $ekip['tur_adi'],
                    'bolge' => $ekip['ekip_bolge'],
                    'uyeler' => $kendiUyeleri,
                    'uye_metni' => $uyeHaritasi[$ekipId] ?? '',
                ],
                'tipler' => $tipler,
                'ekipler' => $ekipListesi,
                'bekleyen_transfer' => $AparatTransfer->bekleyenSayisi($ekipId),
                'aparat_durumlari' => \App\Model\KesmeAcmaIslemModel::APARAT_DURUMLARI,
            ]);
            break;

        case 'saveAparatIslem':
            aparatYetkiKontrol($personel);

            if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
                error_log(sprintf(
                    'PWA aparat kaydı PHP sınırında düştü: content_length=%s upload_max_filesize=%s personel=%s',
                    $_SERVER['CONTENT_LENGTH'],
                    ini_get('upload_max_filesize'),
                    $personel_id
                ));
                response(false, null, 'Fotoğrafın boyutu sunucu yükleme sınırını aşıyor.');
            }

            $AparatIslem = new \App\Model\KesmeAcmaIslemModel();
            $AparatStok = new \App\Model\AparatStokModel();

            // Çevrimdışı kuyruk aynı kaydı yeniden gönderebilir; UUID mükerrer açılmayı engeller.
            $aparatUuid = trim((string) ($_POST['client_uuid'] ?? ''));
            if ($aparatUuid !== '') {
                if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $aparatUuid)) {
                    response(false, null, 'Geçersiz kayıt anahtarı.');
                }
                $mevcut = $AparatIslem->clientUuidIleBul($aparatUuid);
                if ($mevcut) {
                    response(true, ['id' => (int) $mevcut['id'], 'tekrar' => true], 'Bu kayıt daha önce iletilmişti.');
                }
            }

            $aparatsiz = (int) ($_POST['aparatsiz'] ?? 0) === 1;
            $cihazZamani = trim((string) ($_POST['offline_olusturma'] ?? ''));
            $islemTarihi = $cihazZamani !== '' ? substr($cihazZamani, 0, 10) : date('Y-m-d');

            // Ekip, kaydın gönderildiği gün değil işlemin yapıldığı gün üzerinden
            // çözülür; çevrimdışı bekleyen kayıt ekip değişikliğinden etkilenmez.
            $ekip = $AparatStok->aktifEkip((int) $personel_id, $islemTarihi);
            if (!$ekip) {
                $ekip = $AparatStok->aktifEkip((int) $personel_id);
            }
            if (!$ekip) {
                response(false, null, 'Tanımlı bir ekibiniz bulunmuyor.');
            }

            $Aparatservis = new \App\Service\AparatStokService();

            try {
                $aparatSonuc = $Aparatservis->islemKaydet([
                    'islem_tipi' => $_POST['islem_tipi'] ?? '',
                    'ekip_id' => (int) $ekip['id'],
                    'ekip_adi' => $ekip['tur_adi'],
                    'personel_id' => (int) $personel_id,
                    'aparat_tip_id' => (int) ($_POST['aparat_tip_id'] ?? 0),
                    'adet' => max(1, (int) ($_POST['adet'] ?? 1)),
                    'aparatsiz' => $aparatsiz ? 1 : 0,
                    'aparat_durumu' => $_POST['aparat_durumu'] ?? null,
                    'abone_no' => trim((string) ($_POST['abone_no'] ?? '')),
                    'sayac_no' => trim((string) ($_POST['sayac_no'] ?? '')),
                    'ilce' => trim((string) ($_POST['ilce'] ?? '')),
                    'mahalle' => trim((string) ($_POST['mahalle'] ?? '')),
                    'enlem' => $_POST['enlem'] ?? null,
                    'boylam' => $_POST['boylam'] ?? null,
                    'aciklama' => trim((string) ($_POST['aciklama'] ?? '')),
                    'kaynak' => 'pwa',
                    'cihaz_zamani' => $cihazZamani ?: date('Y-m-d H:i:s'),
                    'offline_olusturma' => $cihazZamani ?: null,
                    'tarih' => $islemTarihi,
                    'client_uuid' => $aparatUuid ?: null,
                    'kaydeden_id' => null,
                ]);
            } catch (Throwable $e) {
                if ($aparatUuid !== '') {
                    $mevcut = $AparatIslem->clientUuidIleBul($aparatUuid);
                    if ($mevcut) {
                        response(true, ['id' => (int) $mevcut['id'], 'tekrar' => true], 'Bu kayıt daha önce iletilmişti.');
                    }
                }
                error_log('PWA aparat kaydı başarısız: ' . $e->getMessage());
                response(false, null, aparatHataMesaji($e, 'Kayıt oluşturulamadı.'));
            }

            $aparatIslemId = (int) $aparatSonuc['id'];

            if (!empty($_FILES['sayac_foto']['name'])) {
                try {
                    $yol = $AparatIslem->fotografKaydet($_FILES['sayac_foto'], $aparatIslemId, 'sayac');
                    $AparatIslem->fotografEkle($aparatIslemId, 'sayac', $yol, $_FILES['sayac_foto']['name'], (int) $personel_id);
                } catch (Throwable $e) {
                    error_log('PWA aparat sayaç fotoğrafı yüklenemedi: ' . $e->getMessage());
                }
            }

            $aparatMesaj = 'İşlem kaydedildi.';
            if ($aparatSonuc['negatif']) {
                $aparatMesaj = 'Kayıt alındı. Dikkat: ekip stoğunuz eksiye düştü, şefinizle görüşün.';
            } elseif ($aparatSonuc['mukerrer']) {
                $aparatMesaj = 'Kayıt alındı. Bu abonede bugün aynı işlem daha önce de girilmiş.';
            }

            response(true, [
                'id' => $aparatIslemId,
                'bakiye' => $aparatSonuc['bakiye'],
                'negatif' => $aparatSonuc['negatif'],
                'mukerrer' => $aparatSonuc['mukerrer'],
            ], $aparatMesaj);
            break;

        case 'addAparatFoto':
            aparatYetkiKontrol($personel);

            if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
                response(false, null, 'Fotoğrafın boyutu sunucu yükleme sınırını aşıyor.');
            }

            $AparatIslem = new \App\Model\KesmeAcmaIslemModel();

            $aparatUuid = trim((string) ($_POST['client_uuid'] ?? ''));
            if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $aparatUuid)) {
                response(false, null, 'Geçersiz kayıt anahtarı.');
            }

            $aparatKayit = $AparatIslem->clientUuidIleBul($aparatUuid);
            if (!$aparatKayit) {
                response(false, null, 'Fotoğrafın ekleneceği kayıt bulunamadı.');
            }

            if ((int) $aparatKayit['personel_id'] !== (int) $personel_id) {
                error_log('PWA aparat fotoğrafı yetkisiz eklenmeye çalışıldı: islem_id=' . $aparatKayit['id'] . ' personel=' . $personel_id);
                response(false, null, 'Bu kayda fotoğraf ekleme yetkiniz yok.');
            }

            $aparatIslemId = (int) $aparatKayit['id'];

            if ($AparatIslem->fotografVarMi($aparatIslemId, 'aparat')) {
                response(true, ['id' => $aparatIslemId, 'tekrar' => true], 'Bu fotoğraf zaten yüklenmişti.');
            }

            if (empty($_FILES['foto']['name'])) {
                response(false, null, 'Fotoğraf alınamadı.');
            }

            try {
                $yol = $AparatIslem->fotografKaydet($_FILES['foto'], $aparatIslemId, 'aparat');
                $AparatIslem->fotografEkle($aparatIslemId, 'aparat', $yol, $_FILES['foto']['name'], (int) $personel_id);
            } catch (Throwable $e) {
                error_log('PWA aparat fotoğrafı yüklenemedi: ' . $e->getMessage());
                response(false, null, 'Fotoğraf kaydedilemedi.');
            }

            response(true, ['id' => $aparatIslemId], 'Fotoğraf yüklendi.');
            break;

        case 'getAparatSonIslemler':
            aparatYetkiKontrol($personel);

            $AparatIslem = new \App\Model\KesmeAcmaIslemModel();
            $gun = max(1, min(30, (int) ($_GET['gun'] ?? 7)));

            $kayitlar = $AparatIslem->listele([
                'personel_id' => (int) $personel_id,
                'baslangic' => date('Y-m-d', strtotime('-' . ($gun - 1) . ' days')),
                'bitis' => date('Y-m-d'),
            ], 100);

            $liste = [];
            foreach ($kayitlar as $k) {
                $liste[] = [
                    'id' => (int) $k['id'],
                    'islem_tipi' => $k['islem_tipi'],
                    'abone_no' => $k['abone_no'],
                    'sayac_no' => $k['sayac_no'],
                    'aparat_adi' => (int) $k['aparatsiz'] === 1 ? 'Aparatsız' : $k['aparat_adi'],
                    'adet' => (int) $k['adet'],
                    'durum' => $k['durum'],
                    'negatif_stok' => (int) $k['negatif_stok'],
                    'foto_sayisi' => (int) $k['foto_sayisi'],
                    'tarih' => $k['tarih'],
                    'saat' => $k['cihaz_zamani'] ? substr($k['cihaz_zamani'], 11, 5) : '',
                ];
            }

            response(true, ['islemler' => $liste]);
            break;

        case 'getAparatTransferler':
            aparatYetkiKontrol($personel);

            $AparatStok = new \App\Model\AparatStokModel();
            $AparatTransfer = new \App\Model\AparatTransferModel();

            $ekip = $AparatStok->aktifEkip((int) $personel_id);
            if (!$ekip) {
                response(false, null, 'Tanımlı bir ekibiniz bulunmuyor.');
            }

            $ekipId = (int) $ekip['id'];
            $kayitlar = $AparatTransfer->listele(['ekip_id' => $ekipId], 100);

            $liste = [];
            foreach ($kayitlar as $t) {
                $liste[] = [
                    'id' => (int) $t['id'],
                    'yon' => (int) $t['alan_ekip_id'] === $ekipId ? 'gelen' : 'giden',
                    'karsi_ekip' => (int) $t['alan_ekip_id'] === $ekipId ? $t['veren_ekip_adi'] : $t['alan_ekip_adi'],
                    'aparat_adi' => $t['aparat_adi'],
                    'adet' => (int) $t['adet'],
                    'onaylanan_adet' => $t['onaylanan_adet'] !== null ? (int) $t['onaylanan_adet'] : null,
                    'durum' => $t['durum'],
                    'red_nedeni' => $t['red_nedeni'],
                    'tarih' => $t['tarih'],
                    'onaylanabilir' => (int) $t['alan_ekip_id'] === $ekipId && $t['durum'] === 'beklemede',
                ];
            }

            response(true, ['transferler' => $liste, 'ekip_id' => $ekipId]);
            break;

        case 'saveAparatTransfer':
            aparatYetkiKontrol($personel);

            $AparatStok = new \App\Model\AparatStokModel();
            $AparatTransfer = new \App\Model\AparatTransferModel();

            $aparatUuid = trim((string) ($_POST['client_uuid'] ?? ''));
            if ($aparatUuid !== '') {
                $mevcut = $AparatTransfer->clientUuidIleBul($aparatUuid);
                if ($mevcut) {
                    response(true, ['id' => (int) $mevcut['id'], 'tekrar' => true], 'Bu transfer daha önce iletilmişti.');
                }
            }

            $ekip = $AparatStok->aktifEkip((int) $personel_id);
            if (!$ekip) {
                response(false, null, 'Tanımlı bir ekibiniz bulunmuyor.');
            }

            $Aparatservis = new \App\Service\AparatStokService();

            try {
                $transferId = $Aparatservis->transferOlustur([
                    'veren_ekip_id' => (int) $ekip['id'],
                    'alan_ekip_id' => (int) ($_POST['alan_ekip_id'] ?? 0),
                    'aparat_tip_id' => (int) ($_POST['aparat_tip_id'] ?? 0),
                    'adet' => (int) ($_POST['adet'] ?? 0),
                    'aciklama' => trim((string) ($_POST['aciklama'] ?? '')),
                    'olusturan_personel_id' => (int) $personel_id,
                    'olusturan_user_id' => null,
                    'client_uuid' => $aparatUuid ?: null,
                ]);
            } catch (Throwable $e) {
                error_log('PWA aparat transferi oluşturulamadı: ' . $e->getMessage());
                response(false, null, aparatHataMesaji($e, 'Transfer oluşturulamadı.'));
            }

            response(true, ['id' => $transferId], 'Transfer gönderildi, karşı ekibin onayı bekleniyor.');
            break;

        case 'cevaplaAparatTransfer':
            aparatYetkiKontrol($personel);

            $AparatStok = new \App\Model\AparatStokModel();
            $AparatTransfer = new \App\Model\AparatTransferModel();

            $ekip = $AparatStok->aktifEkip((int) $personel_id);
            if (!$ekip) {
                response(false, null, 'Tanımlı bir ekibiniz bulunmuyor.');
            }

            $transferId = (int) ($_POST['id'] ?? 0);
            $transfer = $AparatTransfer->getir($transferId);

            if (!$transfer) {
                response(false, null, 'Transfer bulunamadı.');
            }
            if ((int) $transfer['alan_ekip_id'] !== (int) $ekip['id']) {
                response(false, null, 'Bu transferi yalnızca alan ekip yanıtlayabilir.');
            }

            $Aparatservis = new \App\Service\AparatStokService();
            $karar = $_POST['karar'] ?? '';

            try {
                if ($karar === 'onayla') {
                    $onaylanan = isset($_POST['onaylanan_adet']) && $_POST['onaylanan_adet'] !== ''
                        ? (int) $_POST['onaylanan_adet']
                        : null;
                    $Aparatservis->transferOnayla($transferId, $onaylanan, (int) $personel_id, 0);
                    response(true, null, 'Transfer onaylandı, aparatlar ekibinize eklendi.');
                }

                if ($karar === 'reddet') {
                    $neden = trim((string) ($_POST['red_nedeni'] ?? ''));
                    if ($neden === '') {
                        response(false, null, 'Red gerekçesi girmelisiniz.');
                    }
                    $Aparatservis->transferReddet($transferId, $neden, (int) $personel_id, 0);
                    response(true, null, 'Transfer reddedildi.');
                }
            } catch (Throwable $e) {
                error_log('PWA aparat transferi yanıtlanamadı: ' . $e->getMessage());
                response(false, null, aparatHataMesaji($e, 'Transfer yanıtlanamadı.'));
            }

            response(false, null, 'Geçersiz karar.');
            break;

        default:
            $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            $postMaxBytes = pwaIniBytes((string) ini_get('post_max_size'));
            $postLimitExceeded = $contentLength > 0 && $postMaxBytes > 0 && $contentLength > $postMaxBytes;

            pwaIhbarLog('invalid_action', [
                'post_keys' => array_keys($_POST),
                'get_keys' => array_keys($_GET),
                'post_limit_exceeded' => $postLimitExceeded,
            ]);

            if ($postLimitExceeded) {
                response(
                    false,
                    ['request_id' => $pwaRequestId],
                    'Fotoğrafların toplam boyutu sunucu yükleme sınırını aşıyor. Daha küçük veya daha az fotoğraf seçiniz.'
                );
            }

            if ($postLimitExceeded || ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && $contentLength > 0)) {
                response(
                    false,
                    ['request_id' => $pwaRequestId],
                    'Yüklenen fotoğrafların toplam boyutu sunucu yükleme sınırını aşıyor. Lütfen daha az veya daha küçük fotoğraflar seçiniz.'
                );
            }

            error_log(sprintf(
                'PWA tanınmayan işlem: request_id=%s action=%s post_anahtarlari=%s files=%s content_length=%s personel=%s',
                $pwaRequestId,
                $action !== '' ? $action : '(bos)',
                implode(',', array_keys($_POST)) ?: '(bos)',
                implode(',', array_keys($_FILES)) ?: '(bos)',
                $_SERVER['CONTENT_LENGTH'] ?? '0',
                $personel_id
            ));

            response(false, ['request_id' => $pwaRequestId], 'Geçersiz veya tanınmayan işlem talebi. (Hata Kodu: ' . $pwaRequestId . ')');
    }
} catch (Throwable $e) {
    if (isset($GLOBALS['pwaTransfer']) || str_starts_with($action, 'pwaVideo') || $action === 'pwaTransferPhoto' || !empty($_POST['reliable_transfer'])) {
        error_log('PWA transfer action=' . $action . ' operation=' . preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($_POST['operation_key'] ?? $_POST['video_key'] ?? '')) . ' request=' . $pwaRequestId . ' exception=' . get_class($e) . ' message=' . $e->getMessage() . ' at=' . basename($e->getFile()) . ':' . $e->getLine());
        $temporary = $e instanceof PDOException || preg_match('/yazılam|kaydedilemedi|oluşturulamadı|kilidi|okunamadı|birleştirilemedi/u', $e->getMessage());
        if ($temporary) http_response_code(503);
        response(false, ['transfer_error' => $temporary ? 'temporary' : 'validation', 'request_id' => $pwaRequestId], $temporary ? 'Sunucu gönderimi tamamlayamadı; kayıt cihazda korunuyor.' : $e->getMessage());
    }
    if (isset($ihbarDb) && $ihbarDb instanceof PDO && $ihbarDb->inTransaction()) {
        $ihbarDb->rollBack();
    }
    if (in_array($action, ['createIhbar', 'updateIhbar'], true)) {
        pwaIhbarLog('request_exception', [
            'exception' => get_class($e),
            'message' => $e->getMessage(),
            'file' => basename($e->getFile()),
            'line' => $e->getLine(),
        ]);
    }
    error_log("PWA API Exception [Action: {$action}, ID: {$pwaRequestId}]: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    response(false, ['request_id' => $pwaRequestId], 'İşlem gerçekleştirilemedi: ' . $e->getMessage());
}
