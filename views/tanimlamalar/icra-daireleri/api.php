<?php
session_start();
require_once dirname(__DIR__, 3) . '/Autoloader.php';

use App\Helper\Security;
use App\Model\IcraDaireleriModel;
use App\Model\PermissionPolicyModel;
use App\Service\Gate;

header('Content-Type: application/json; charset=utf-8');

$Model = new IcraDaireleriModel();

if (!isset($_POST['action'])) {
    echo json_encode(['status' => 'error', 'message' => 'Geçersiz istek.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = (string) $_POST['action'];
$permissionPolicy = new PermissionPolicyModel();
if ($permissionPolicy->isReady()) {
    Gate::authorizeApiPolicy('tanimlamalar/icra-daireleri/api', $action);
} elseif (!Gate::allows('tanimlamalar/icra-daireleri/list')) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'İcra dairesi tanımları için yetkiniz bulunmamaktadır.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$firma_id = (int) ($_SESSION['firma_id'] ?? 0);

try {
    switch ($action) {
        case 'liste':
            echo json_encode($Model->ajaxList($_POST, $firma_id), JSON_UNESCAPED_UNICODE);
            break;

        case 'ozet':
            echo json_encode([
                'status' => 'success',
                'summary' => $Model->summary($firma_id),
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'getir':
            $id = (int) Security::decrypt($_POST['id'] ?? '');
            $data = $id > 0 ? $Model->find($id) : null;
            if ($data) {
                echo json_encode(['status' => 'success', 'data' => $data], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Kayıt bulunamadı.'], JSON_UNESCAPED_UNICODE);
            }
            break;

        case 'kaydet':
            $rawId = (string) ($_POST['id'] ?? '0');
            $id = ($rawId !== '' && $rawId !== '0') ? (int) Security::decrypt($rawId) : 0;
            $data = [
                'daire_adi' => trim((string) ($_POST['daire_adi'] ?? '')),
                'daire_kodu' => trim((string) ($_POST['daire_kodu'] ?? '')),
                'il' => trim((string) ($_POST['il'] ?? '')),
                'ilce' => trim((string) ($_POST['ilce'] ?? '')),
                'adres' => trim((string) ($_POST['adres'] ?? '')),
                'telefon' => trim((string) ($_POST['telefon'] ?? '')),
                'faks' => trim((string) ($_POST['faks'] ?? '')),
                'email' => trim((string) ($_POST['email'] ?? '')),
                'iban' => trim((string) ($_POST['iban'] ?? '')),
                'vergi_dairesi' => trim((string) ($_POST['vergi_dairesi'] ?? '')),
                'vergi_no' => trim((string) ($_POST['vergi_no'] ?? '')),
                'aktif' => isset($_POST['aktif']) ? 1 : 0,
            ];

            if ($data['daire_adi'] === '') {
                echo json_encode(['status' => 'error', 'message' => 'İcra Dairesi Adı zorunludur.'], JSON_UNESCAPED_UNICODE);
                break;
            }

            if ($id > 0) {
                $data['id'] = $id;
                $Model->saveWithAttr($data);
                $message = 'Kayıt başarıyla güncellendi.';
                $is_update = true;
            } else {
                $res = $Model->saveWithAttr($data);
                $id = (int) Security::decrypt($res);
                $message = 'Yeni kayıt başarıyla oluşturuldu.';
                $is_update = false;
            }

            echo json_encode([
                'status' => 'success',
                'message' => $message,
                'id' => $id,
                'is_update' => $is_update,
            ], JSON_UNESCAPED_UNICODE);
            break;

        case 'sil':
            $rawId = (string) ($_POST['id'] ?? '');
            $id = (int) Security::decrypt($rawId);
            if ($id <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz kayıt kimliği.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $res = $Model->delete($rawId, true);
            if ($res === true) {
                echo json_encode(['status' => 'success', 'message' => 'Kayıt silindi.', 'deleted_id' => $id], JSON_UNESCAPED_UNICODE);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Silme işlemi başarısız.'], JSON_UNESCAPED_UNICODE);
            }
            break;

        default:
            echo json_encode(['status' => 'error', 'message' => 'Tanımsız işlem.'], JSON_UNESCAPED_UNICODE);
            break;
    }
} catch (Throwable $e) {
    error_log('icra-daireleri/api.php error: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'message' => 'İşlem sırasında bir hata oluştu.'], JSON_UNESCAPED_UNICODE);
}
