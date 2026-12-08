<?php
require_once dirname(__DIR__) . '/bootstrap.php';

use App\Service\EInvoiceService;
use App\Model\EInvoiceModel;
use App\Model\EInvoiceSettingsModel;
use App\Helper\Security;
use App\Helper\EInvoiceSecurity;
use App\Service\Gate;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

// Oturum ve Yetki Kontrolü
$firmId = (int)($_SESSION['firm_id'] ?? $_SESSION['firma_id'] ?? 0);
$userId = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);

if ($userId <= 0 || $firmId <= 0) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Oturum süreniz dolmuş veya yetkiniz bulunmamaktadır.']);
    exit;
}

$action = is_string($_REQUEST['action'] ?? null) ? $_REQUEST['action'] : '';
if (!EInvoiceSecurity::checkPermission($action)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Bu işlem için yetkiniz bulunmuyor.']);
    exit;
}
if (!EInvoiceSecurity::readOnly($action)) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405); header('Allow: POST');
        echo json_encode(['status' => 'error', 'message' => 'Bu işlem POST isteği gerektirir.']); exit;
    }
    if (!EInvoiceSecurity::validCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyin.']); exit;
    }
}

$invoiceService = new EInvoiceService();
$invoiceModel = new EInvoiceModel();
$settingsModel = new EInvoiceSettingsModel();

try {
    switch ($action) {
        case 'calculate_invoice':
            $payload = json_decode(file_get_contents('php://input'), true);
            $lines = is_array($payload) && is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
            echo json_encode(['status' => 'success', 'data' => (new \App\Service\InvoiceCalculationService())->calculate($lines)]);
            break;
        case 'connection_info':
            $overrideSettings = null;
            if (!empty($_POST['api_username']) || !empty($_POST['environment'])) {
                $existing = $settingsModel->getSettings($firmId) ?: [];
                $pwd = !empty($_POST['api_password']) ? trim((string)$_POST['api_password']) : ($existing['api_password_decrypted'] ?? '');
                $env = in_array($_POST['environment'] ?? '', ['TEST', 'LIVE'], true) ? (string)$_POST['environment'] : ($existing['environment'] ?? 'TEST');
                $overrideSettings = [
                    'environment'            => $env,
                    'api_username'           => trim((string)($_POST['api_username'] ?? ($existing['api_username'] ?? ''))),
                    'api_password_decrypted' => $pwd,
                    'live_wsdl_url'          => \App\Config\EdmConfig::LIVE_WSDL_URL,
                    'test_wsdl_url'          => \App\Config\EdmConfig::TEST_WSDL_URL,
                ];
            }
            echo json_encode(['status' => 'success', 'data' => $invoiceService->connectionInfo($firmId, $overrideSettings)]);
            break;
        case 'get_serials':
            $refresh = !empty($_GET['refresh']) || !empty($_POST['refresh']);
            $serials = $invoiceService->getSerialsFast($firmId, $refresh);
            echo json_encode(['status' => 'success', 'data' => $serials]);
            break;
        case 'counter_info':
            echo json_encode(['status' => 'success', 'data' => $invoiceService->counterInfo($firmId)]);
            break;
        case 'invoice_history':
        case 'refresh_history':
            $invoiceId = EInvoiceSecurity::invoiceId($_GET['invoice_id'] ?? $_POST['invoice_id'] ?? '');
            echo json_encode(['status' => 'success', 'data' => $invoiceService->history($invoiceId, $firmId, $action === 'refresh_history')]);
            break;
        case 'download_pdf':
            $invoiceId = EInvoiceSecurity::invoiceId($_GET['invoice_id'] ?? ($_GET['id'] ?? ($_POST['invoice_id'] ?? ($_POST['id'] ?? ''))));
            $pdf = $invoiceService->downloadPdf($invoiceId, $firmId);
            $invoice = $invoiceModel->getInvoiceById($invoiceId, $firmId);
            $filename = preg_replace('/[^A-Za-z0-9_-]/', '', $invoice['fatura_no'] ?: $invoice['ettn']) . '.pdf';
            header('Content-Type: application/pdf');
            header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($pdf));
            header('Cache-Control: private, no-store');
            echo $pdf;
            exit;
        // 1. Mükellef Kontrolü (CheckUser)
        case 'check_taxpayer':
            $vkn = trim($_POST['vkn_tckn'] ?? '');
            if (empty($vkn)) {
                echo json_encode(['status' => 'error', 'message' => 'Lütfen geçerli bir VKN veya TCKN girin.']);
                exit;
            }
            $result = $invoiceService->checkTaxpayer($firmId, $vkn);
            echo json_encode(['status' => 'success', 'data' => $result]);
            break;

        // 2. Taslak Fatura Kaydet / Güncelle
        case 'save_draft':
            $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $header = $payload['header'] ?? [];
            if (!is_array($header) || !is_array($payload['lines'] ?? null)) throw new \InvalidArgumentException('Geçersiz fatura verisi.');
            if (!empty($header['cari_id'])) $header['cari_id'] = EInvoiceSecurity::invoiceId($header['cari_id']);
            $lines = $payload['lines'] ?? [];
            $rawId = $payload['invoice_id'] ?? $header['invoice_id'] ?? null;
            $invoiceId = null;
            if (!empty($rawId)) {
                $invoiceId = EInvoiceSecurity::invoiceId($rawId);
            }

            if (isset($header['notlar'])) {
                $rawNotes = html_entity_decode((string)$header['notlar'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $stripped = trim(strip_tags(str_replace(['&nbsp;', '<br>', '<br/>', '<br />'], ' ', $rawNotes)));
                if ($stripped === '') {
                    $header['notlar'] = null;
                }
            }

            if (empty($header['alici_vkn_tckn']) || empty($header['alici_unvan'])) {
                echo json_encode(['status' => 'error', 'message' => 'Alıcı VKN/TCKN ve Unvan alanları zorunludur.']);
                exit;
            }

            if (empty($lines)) {
                echo json_encode(['status' => 'error', 'message' => 'Faturaya en az bir kalem eklenmelidir.']);
                exit;
            }

            if ($invoiceId && $invoiceId > 0) {
                $res = $invoiceService->updateDraft($invoiceId, $firmId, $header, $lines, $userId);
            } else {
                $res = $invoiceService->createDraft($firmId, $header, $lines, $userId);
            }

            if ($res['success']) {
                $finalId = $res['invoice_id'] ?? $invoiceId;
                echo json_encode([
                    'status'       => 'success',
                    'message'      => $res['message'],
                    'invoice_id'   => Security::encrypt((string)$finalId),
                    'encrypted_id' => Security::encrypt((string)$finalId)
                ]);
            } else {
                echo json_encode(['status' => 'error', 'message' => $res['message']]);
            }
            break;

        // 3. Faturayı EDM / GİB Sistemine Gönder
        case 'send_invoice':
            $encryptedId = $_POST['invoice_id'] ?? '';
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);

            if (!$invoiceId) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura kimliği.']);
                exit;
            }

            $sendRes = $invoiceService->sendInvoice($invoiceId, $firmId);
            if ($sendRes['success']) {
                echo json_encode(['status' => 'success', 'message' => $sendRes['message'], 'fatura_no' => $sendRes['fatura_no']]);
            } else {
                echo json_encode(['status' => 'error', 'message' => $sendRes['message']]);
            }
            break;

        // 4. GİB Durum Senkronizasyonu
        case 'sync_status':
            $encryptedId = $_POST['invoice_id'] ?? '';
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);

            if (!$invoiceId) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura kimliği.']);
                exit;
            }

            $syncRes = $invoiceService->syncStatus($invoiceId, $firmId);
            if ($syncRes['success']) {
                echo json_encode(['status' => 'success', 'data' => $syncRes]);
            } else {
                echo json_encode(['status' => 'error', 'message' => $syncRes['message']]);
            }
            break;

        // 5. HTML Önizleme Render
        case 'preview_html':
            $encryptedId = $_GET['invoice_id'] ?? ($_GET['id'] ?? ($_POST['invoice_id'] ?? ($_POST['id'] ?? '')));
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);

            if (!$invoiceId) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura kimliği.']);
                exit;
            }

            $html = $invoiceService->renderHtmlPreview($invoiceId, $firmId);
            echo json_encode(['status' => 'success', 'html' => $html]);
            break;

        // 5.1 Doğrudan Fatura HTML Görünümü
        case 'show_invoice':
        case 'view_invoice':
            $encryptedId = $_GET['invoice_id'] ?? ($_GET['id'] ?? ($_POST['invoice_id'] ?? ($_POST['id'] ?? '')));
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);

            if (!$invoiceId) {
                http_response_code(400);
                exit('Geçersiz fatura kimliği.');
            }

            $html = $invoiceService->renderHtmlPreview($invoiceId, $firmId);
            header('Content-Type: text/html; charset=utf-8');
            echo $html;
            exit;

        // 6. DataTables Sunucu Taraflı Faturalar Listesi (Taslak, Giden, Gelen)
        case 'list_giden':
        case 'list_invoices':
            // Eğer istek get-unique-values parametresi içeriyorsa benzersiz değerleri dön
            if (isset($_REQUEST['action_type']) && in_array($_REQUEST['action_type'], ['get-unique-values', 'get_unique_values'], true)) {
                $col = (string)($_REQUEST['column'] ?? $_REQUEST['col'] ?? '');
                $listType = (string)($_REQUEST['list_type'] ?? 'giden');
                $yon = ($listType === 'gelen') ? 'GELEN' : 'GIDEN';
                $uniqueValues = $invoiceModel->getUniqueValues($col, $firmId, $yon, $listType);
                echo json_encode(['status' => 'success', 'data' => $uniqueValues]);
                break;
            }

            $params = $_GET;
            $listType = $params['list_type'] ?? ($action === 'list_giden' ? 'giden' : 'giden');
            $yon = ($listType === 'gelen') ? 'GELEN' : 'GIDEN';
            try {
                $list = $invoiceModel->ajaxList($params, $firmId, $yon, $listType);
                echo json_encode($list);
            } catch (\Throwable $e) {
                error_log("EInvoiceModel::ajaxList Error: " . $e->getMessage());
                echo json_encode([
                    'draw'            => (int)($params['draw'] ?? 1),
                    'recordsTotal'    => 0,
                    'recordsFiltered' => 0,
                    'data'            => []
                ]);
            }
            break;

        case 'get-unique-values':
        case 'get_unique_values':
            $col = (string)($_REQUEST['column'] ?? $_REQUEST['col'] ?? '');
            $listType = (string)($_REQUEST['list_type'] ?? 'giden');
            $yon = ($listType === 'gelen') ? 'GELEN' : 'GIDEN';
            $uniqueValues = $invoiceModel->getUniqueValues($col, $firmId, $yon, $listType);
            echo json_encode(['status' => 'success', 'data' => $uniqueValues]);
            break;

        // 7. Özet Kart Sayıları ve Tutarları
        case 'summary_stats':
            $listType = $_GET['list_type'] ?? 'giden';
            $yon = ($listType === 'gelen') ? 'GELEN' : 'GIDEN';
            $startDate = !empty($_GET['baslangic_tarihi']) ? trim($_GET['baslangic_tarihi']) : null;
            $endDate = !empty($_GET['bitis_tarihi']) ? trim($_GET['bitis_tarihi']) : null;
            $stats = $invoiceModel->getSummaryStats($firmId, $yon, $listType, $startDate, $endDate);
            echo json_encode(['status' => 'success', 'data' => $stats]);
            break;

        // 7.1 Dashboard Kapsamlı Finansal İstatistikler
        case 'dashboard_stats':
            $startDate = !empty($_GET['baslangic_tarihi']) ? trim($_GET['baslangic_tarihi']) : null;
            $endDate = !empty($_GET['bitis_tarihi']) ? trim($_GET['bitis_tarihi']) : null;
            $dashboardData = $invoiceModel->getDashboardData($firmId, $startDate, $endDate);
            echo json_encode(['status' => 'success', 'data' => $dashboardData]);
            break;

        // 8. Toplu Taslak Fatura Gönderimi
        case 'bulk_send_invoices':
            $ids = $_POST['invoice_ids'] ?? [];
            if (empty($ids) || !is_array($ids)) {
                echo json_encode(['status' => 'error', 'message' => 'Lütfen gönderilecek en az bir fatura seçin.']);
                exit;
            }

            $successCount = 0;
            $failCount = 0;
            $errors = [];

            foreach ($ids as $rawId) {
                $invoiceId = EInvoiceSecurity::invoiceId($rawId);
                if ($invoiceId > 0) {
                    $sendRes = $invoiceService->sendInvoice($invoiceId, $firmId);
                    if ($sendRes['success']) {
                        $successCount++;
                    } else {
                        $failCount++;
                        $errors[] = 'Fatura gönderilemedi: ' . $sendRes['message'];
                    }
                }
            }

            echo json_encode([
                'status'        => $successCount > 0 ? 'success' : 'error',
                'message'       => "Toplam {$successCount} fatura başarıyla EDM sistemine iletildi. " . ($failCount > 0 ? "({$failCount} adet başarısız)" : ""),
                'success_count' => $successCount,
                'fail_count'    => $failCount,
                'errors'        => $errors
            ]);
            break;

        // 9. Faturayı İptal Et
        case 'cancel_invoice':
            $encryptedId = $_POST['invoice_id'] ?? '';
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);
            $reason = trim($_POST['reason'] ?? 'Kullanıcı talebi');

            if (!$invoiceId) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura kimliği.']);
                exit;
            }

            $cancelResult = $invoiceService->cancelInvoice($invoiceId, $firmId, $reason);
            $success = $cancelResult['success'];
            if ($success) {
                echo json_encode(['status' => 'success', 'message' => 'Fatura başarıyla iptal edildi.']);
            } else {
                echo json_encode(['status' => 'error', 'message' => $cancelResult['message']]);
            }
            break;

        // 9. Taslak Faturayı Sil (Soft Delete)
        case 'delete_draft':
            $encryptedId = $_POST['invoice_id'] ?? '';
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);

            if (!$invoiceId) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura kimliği.']);
                exit;
            }

            $success = $invoiceModel->deleteDraftInvoice($invoiceId, $firmId);
            if ($success) {
                echo json_encode(['status' => 'success', 'message' => 'Taslak fatura başarıyla silindi.']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Taslak fatura silinemedi. Sadece taslak durumundaki faturalar silinebilir.']);
            }
            break;

        case 'sync_job_start':
        case 'sync_job_status':
        case 'sync_job_resume':
        case 'sync_job_cancel':
        case 'sync_job_pause':
        case 'sync_job_errors':
        case 'sync_job_retry':
            session_write_close();
            $jobs = new \App\Service\EInvoiceSyncJobService();
            $token = is_string($_POST['job_token'] ?? null) ? $_POST['job_token'] : '';
            if ($token !== '') {
                $jobId = \App\Helper\Security::decrypt($token);
                if (!is_string($jobId) || !preg_match('/^[a-f0-9]{32}$/D', $jobId)) throw new \InvalidArgumentException('Geçersiz aktarım kimliği.');
                $job = (new \App\Model\EInvoiceSyncJobModel())->findJob($jobId);
                if (!$job || ($job['state']['list_type'] ?? 'giden') !== (string)($_POST['list_type'] ?? 'giden')) throw new \InvalidArgumentException('Aktarım türü uyuşmuyor.');
            }
            $data = match ($action) {
                'sync_job_start' => $jobs->start($firmId, $userId, trim((string)($_POST['start_date'] ?? '')), trim((string)($_POST['end_date'] ?? '')), (string)($_POST['list_type'] ?? 'giden'), (string)($_POST['date_type'] ?? 'ISSUE')),
                'sync_job_resume' => $jobs->resume($firmId, $userId, $token),
                'sync_job_pause' => $jobs->pause($firmId, $userId, $token),
                'sync_job_errors' => $jobs->errors($firmId, $userId, $token),
                'sync_job_retry' => $jobs->retryFailed($firmId, $userId, $token),
                'sync_job_cancel' => $jobs->cancel($firmId, $userId, $token),
                default => $jobs->status($firmId, $userId, $token ?: null, (string)($_POST['list_type'] ?? 'giden')),
            };
            echo json_encode(['status' => 'success', 'data' => $data]);
            break;

        // 10. EDM Gelen Faturaları Senkronize Et
        case 'sync_incoming_invoices':
            $start = !empty($_POST['start_date']) ? trim($_POST['start_date']) : (!empty($_GET['start_date']) ? trim($_GET['start_date']) : null);
            $end = !empty($_POST['end_date']) ? trim($_POST['end_date']) : (!empty($_GET['end_date']) ? trim($_GET['end_date']) : null);
            $dateType = !empty($_POST['date_type']) ? trim($_POST['date_type']) : 'ISSUE';
            $res = $invoiceService->syncIncomingInvoices($firmId, $start, $end, $dateType);
            $res['status'] = (!empty($res['success'])) ? 'success' : 'error';
            echo json_encode($res + ['status' => $res['success'] ? 'success' : 'error']);
            break;

        // 10.1. EDM Giden ve Taslak Faturaları Senkronize Et
        case 'sync_outgoing_invoices':
            $start = !empty($_POST['start_date']) ? trim($_POST['start_date']) : (!empty($_GET['start_date']) ? trim($_GET['start_date']) : null);
            $end = !empty($_POST['end_date']) ? trim($_POST['end_date']) : (!empty($_GET['end_date']) ? trim($_GET['end_date']) : null);
            $res = $invoiceService->syncOutgoingInvoices($firmId, $start, $end);
            $res['status'] = (!empty($res['success'])) ? 'success' : 'error';
            echo json_encode($res + ['status' => $res['success'] ? 'success' : 'error']);
            break;

        // 10.2. XML'lerden Satır Açıklamalarını ve Plakaları Güncelle
        case 'sync_line_descriptions':
            session_write_close();
            @set_time_limit(300);
            $res = $invoiceModel->syncAllLineDescriptionsFromXml($firmId);
            echo json_encode([
                'status'  => 'success',
                'message' => "Toplam {$res['total_invoices']} faturadan {$res['updated_lines']} adet satır açıklaması XML'lerden başarıyla güncellendi.",
                'data'    => $res
            ]);
            break;

        // 11. Ticari Faturaya Kabul / Red Yanıtı
        case 'respond_commercial':
            $encryptedId = $_POST['invoice_id'] ?? '';
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);
            $responseType = strtoupper(trim($_POST['response_type'] ?? ''));
            $reason = trim($_POST['reason'] ?? '');

            if (!$invoiceId || !in_array($responseType, ['KABUL', 'RED'])) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura veya yanıt türü.']);
                exit;
            }

            $res = $invoiceService->respondToIncomingInvoice($invoiceId, $firmId, $responseType, $reason);
            echo json_encode($res + ['status' => $res['success'] ? 'success' : 'error']);
            break;

        // 12. UBL-TR XML İndir
        case 'download_xml':
            $encryptedId = $_GET['invoice_id'] ?? '';
            $invoiceId = EInvoiceSecurity::invoiceId($encryptedId);
            if (!$invoiceId) {
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz fatura kimliği.']);
                exit;
            }
            $inv = $invoiceModel->getInvoiceById($invoiceId, $firmId);
            if (!$inv) {
                echo json_encode(['status' => 'error', 'message' => 'Fatura bulunamadı.']);
                exit;
            }
            $xmlContent = '';
            if (!empty($inv['ubl_xml_path']) && file_exists($inv['ubl_xml_path'])) {
                $xmlContent = file_get_contents($inv['ubl_xml_path']);
            } else {
                $supplier = $invoiceService->supplier($firmId);
                $ublService = new \App\Service\UblGeneratorService();
                $xmlContent = $ublService->generateInvoiceXml($inv, $supplier, $inv['satirlar'] ?? [], \App\Service\EInvoiceService::loadDesignXslt($firmId, (string)($inv['belge_turu'] ?? '')));
            }
            header('Content-Type: application/xml; charset=utf-8');
            $fileName = preg_replace('/[^A-Za-z0-9_-]/', '', $inv['fatura_no'] ?: $inv['ettn']) . '.xml';
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            echo $xmlContent;
            exit;

        // 11. Excel'e Aktar
        case 'export_excel':
            $params = $_GET;
            $params['start'] = 0;
            $params['length'] = 10000;
            $listType = is_string($params['list_type'] ?? null) ? $params['list_type'] : 'giden';
            if (!in_array($listType, ['taslak', 'giden', 'gelen'], true)) throw new \InvalidArgumentException('Geçersiz liste türü.');
            $list = $invoiceModel->ajaxList($params, $firmId, $listType === 'gelen' ? 'GELEN' : 'GIDEN', $listType);
            $fileName = $listType . '_faturalar_' . date('Y-m-d_H-i') . '.csv';
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($out, ['Fatura No', 'ETTN', 'Tarih', 'Alıcı / Tedarikçi Unvan', 'VKN/TCKN', 'Belge Türü', 'Senaryo', 'Fatura İçeriği / Kalemler', 'Ödenecek Tutar', 'Durum', 'GİB Durum Açıklaması'], ';');
            foreach ($list['data'] as $r) {
                fputcsv($out, [
                    strip_tags($r['fatura_no']),
                    $r['ettn'],
                    $r['fatura_tarihi'],
                    $r['alici_unvan'],
                    $r['alici_vkn_tckn'],
                    $r['belge_turu'],
                    $r['fatura_profili'],
                    $r['kalemler_ozet'] ?? '',
                    $r['odenecek_tutar'],
                    $r['entegrator_durum_kodu'],
                    $r['gib_durum_aciklamasi']
                ], ';');
            }
            fclose($out);
            exit;

        // 12. Firma EDM Ayarlarını Kaydet
        case 'save_settings':
            $data = [
                'entegrator'                 => 'EDM',
                'api_username'               => trim($_POST['api_username'] ?? ''),
                'api_password'               => trim($_POST['api_password'] ?? ''),
                'environment'                => trim($_POST['environment'] ?? 'TEST'),
                'varsayilan_gonderici_alias' => trim($_POST['varsayilan_gonderici_alias'] ?? ''),
                'otomatik_gonder'            => !empty($_POST['otomatik_gonder']) ? 1 : 0,
                'kontor_esik' => max(0, (int)($_POST['kontor_esik'] ?? 100))
            ];
            if (!empty($_POST['efatura_seri'])) $data['efatura_seri'] = trim($_POST['efatura_seri']);
            if (!empty($_POST['earsiv_seri'])) $data['earsiv_seri'] = trim($_POST['earsiv_seri']);

            $saved = $settingsModel->saveSettings($firmId, $data);
            if ($saved) {
                echo json_encode(['status' => 'success', 'message' => 'EDM E-Fatura ayarları başarıyla kaydedildi.']);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Ayarlar kaydedilirken bir hata oluştu.']);
            }
            break;

        // 13. Kayıtlı Numaratör Sayaçlarını Getir
        case 'list_numarators':
            $list = $settingsModel->getNumarators($firmId);
            echo json_encode(['status' => 'success', 'data' => $list]);
            break;

        // 14. Numaratör Sayacı Ekle / Güncelle
        case 'save_numarator':
            $type = trim($_POST['belge_turu'] ?? 'EFATURA');
            $series = trim($_POST['seri'] ?? '');
            $year = (int)($_POST['yil'] ?? date('Y'));
            $lastNo = (int)($_POST['son_numara'] ?? 0);

            $ok = $settingsModel->saveNumarator($firmId, $type, $series, $year, $lastNo);
            if ($ok) {
                echo json_encode(['status' => 'success', 'message' => 'Seri sayacı başarıyla kaydedildi.', 'data' => $settingsModel->getNumarators($firmId)]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Sayaç kaydedilemedi.']);
            }
            break;

        // 15. EDM Serilerini Numaratöre Senkronize Et
        case 'sync_serials':
            $info = $invoiceService->connectionInfo($firmId);
            $syncedCount = 0;
            if (!empty($info['SERIALS']) && is_array($info['SERIALS'])) {
                foreach ($info['SERIALS'] as $s) {
                    $sYear = (int)($s['year'] ?? date('Y'));
                    $sType = ((int)($s['earchive'] ?? 0) === 1) ? 'EARSIV' : 'EFATURA';
                    $sSeries = strtoupper(trim($s['series'] ?? ''));
                    $sLast = (int)($s['last'] ?? 0);
                    if (!empty($sSeries)) {
                        $settingsModel->reconcileSerial($firmId, $sType, $sSeries, $sYear, $sLast);
                        $syncedCount++;
                    }
                }
            }
            echo json_encode([
                'status' => 'success',
                'message' => "EDM üzerinden {$syncedCount} adet seri bilgisi ve sayacı senkronize edildi.",
                'data' => [
                    'edm_serials' => $info['SERIALS'] ?? [],
                    'numarators' => $settingsModel->getNumarators($firmId)
                ]
            ]);
            break;

        // 16. Fatura Tahsilat / Ödeme Bilgisi Getir
        case 'get_invoice_payment_info':
            $invoiceId = EInvoiceSecurity::invoiceId($_GET['invoice_id'] ?? $_POST['invoice_id'] ?? '');
            $tahsilatModel = new \App\Model\FaturaTahsilatModel();
            $paymentInfo = $tahsilatModel->getInvoicePaymentInfo($invoiceId, $firmId);
            if (!$paymentInfo) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Fatura veya tahsilat bilgisi bulunamadı.']);
                exit;
            }
            echo json_encode(['status' => 'success', 'data' => $paymentInfo]);
            break;

        // 17. Faturaya Tahsilat Ekle
        case 'save_invoice_payment':
            $invoiceId = EInvoiceSecurity::invoiceId($_POST['invoice_id'] ?? '');
            $tutarRaw = $_POST['tutar'] ?? '0';
            $tutar = is_numeric($tutarRaw) ? (float)$tutarRaw : \App\Helper\Helper::formattedMoneyToNumber($tutarRaw);
            $kasaId = (int)($_POST['kasa_id'] ?? 0);
            $tahsilatTipi = trim($_POST['tahsilat_tipi'] ?? 'nakit');
            $islemTarihi = trim($_POST['islem_tarihi'] ?? date('Y-m-d'));
            $aciklama = trim($_POST['aciklama'] ?? '');
            $paraBirimi = trim($_POST['para_birimi'] ?? 'TRY');

            if ($kasaId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Lütfen geçerli bir Kasa/Banka hesabı seçin.']);
                exit;
            }
            if ($tutar <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Tahsilat tutarı 0\'dan büyük olmalıdır.']);
                exit;
            }

            $tahsilatModel = new \App\Model\FaturaTahsilatModel();
            $res = $tahsilatModel->addPayment($firmId, $invoiceId, [
                'kasa_id'       => $kasaId,
                'tutar'         => $tutar,
                'islem_tarihi'  => $islemTarihi,
                'tahsilat_tipi' => $tahsilatTipi,
                'aciklama'      => $aciklama,
                'para_birimi'   => $paraBirimi
            ], $userId);

            if ($res['status'] === 'success') {
                $res['data'] = $tahsilatModel->getInvoicePaymentInfo($invoiceId, $firmId);
            }
            echo json_encode($res);
            break;

        // 18. Fatura Tahsilatını Sil
        case 'delete_invoice_payment':
            $rawPaymentId = $_POST['payment_id'] ?? '';
            $paymentId = (int)Security::decrypt($rawPaymentId);
            if ($paymentId <= 0) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz tahsilat ID.']);
                exit;
            }
            $rawInvoiceId = $_POST['invoice_id'] ?? '';
            $invoiceId = !empty($rawInvoiceId) ? EInvoiceSecurity::invoiceId($rawInvoiceId) : 0;

            $tahsilatModel = new \App\Model\FaturaTahsilatModel();
            $ok = $tahsilatModel->deletePayment($paymentId, $firmId, $userId);
            if ($ok) {
                $updatedInfo = ($invoiceId > 0) ? $tahsilatModel->getInvoicePaymentInfo($invoiceId, $firmId) : null;
                echo json_encode(['status' => 'success', 'message' => 'Tahsilat kaydı başarıyla silindi.', 'data' => $updatedInfo]);
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Tahsilat silinemedi.']);
            }
            break;

        // 19. Alt Bilgi / Not Şablonlarını Listele
        case 'list_note_templates':
            $sablonModel = new \App\Model\EFaturaNotSablonModel();
            $list = $sablonModel->getAll($firmId);
            echo json_encode(['status' => 'success', 'data' => $list]);
            break;

        // 20. Tekil Şablon Getir
        case 'get_note_template':
            $templateId = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
            $sablonModel = new \App\Model\EFaturaNotSablonModel();
            $template = $sablonModel->getById($templateId, $firmId);
            if (!$template) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Şablon bulunamadı.']);
                exit;
            }
            echo json_encode(['status' => 'success', 'data' => $template]);
            break;

        // 21. Şablon Kaydet / Güncelle
        case 'save_note_template':
            $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;
            $templateId = !empty($payload['id']) ? (int)$payload['id'] : null;
            $baslik = trim((string)($payload['baslik'] ?? ''));
            $icerik = (string)($payload['icerik'] ?? '');
            $varsayilanMi = !empty($payload['varsayilan_mi']) ? 1 : 0;

            if ($baslik === '') {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'Lütfen şablon için bir başlık girin.']);
                exit;
            }

            $sablonModel = new \App\Model\EFaturaNotSablonModel();
            $res = $sablonModel->saveTemplate($firmId, $templateId, $baslik, $icerik, $varsayilanMi, $userId);
            $res['status'] = $res['success'] ? 'success' : 'error';
            if (!$res['success']) {
                http_response_code(422);
            }
            echo json_encode($res);
            break;

        // 22. Şablon Sil
        case 'delete_note_template':
            $rawInput = file_get_contents('php://input');
            $jsonInput = json_decode($rawInput, true) ?? [];
            $templateId = (int)($_POST['id'] ?? $jsonInput['id'] ?? 0);
            if ($templateId <= 0) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'success' => false, 'message' => 'Geçersiz şablon ID.']);
                exit;
            }
            $sablonModel = new \App\Model\EFaturaNotSablonModel();
            $ok = $sablonModel->deleteTemplate($templateId, $firmId, $userId);
            if ($ok) {
                echo json_encode(['status' => 'success', 'success' => true, 'message' => 'Şablon başarıyla silindi.']);
            } else {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'success' => false, 'message' => 'Şablon silinemedi.']);
            }
            break;

        // 23. Varsayılan Şablon Olarak Belirle
        case 'set_default_note_template':
            $templateId = (int)($_POST['id'] ?? 0);
            if ($templateId <= 0) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'Geçersiz şablon ID.']);
                exit;
            }
            $sablonModel = new \App\Model\EFaturaNotSablonModel();
            $ok = $sablonModel->setDefault($templateId, $firmId);
            if ($ok) {
                echo json_encode(['status' => 'success', 'message' => 'Varsayılan şablon güncellendi.']);
            } else {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'Güncelleme başarısız.']);
            }
            break;

        // 24. Faturayı Cariye İşle (Sync to Cari Movements)
        case 'sync_to_cari':
            $rawId = $_POST['invoice_id'] ?? ($_POST['id'] ?? '');
            $invoiceId = EInvoiceSecurity::invoiceId($rawId);
            $force = !empty($_POST['force']) && ($_POST['force'] == 1 || $_POST['force'] === 'true' || $_POST['force'] === true || $_POST['force'] === '1');

            $cariHareketModel = new \App\Model\CariHareketleriModel();

            $engel = $cariHareketModel->cariyeIslemeEngeli($invoiceId);
            if ($engel !== null) {
                echo json_encode(['status' => 'error', 'message' => $engel]);
                exit;
            }

            // Eğer zorlama (force) onayı gelmediyse aynı tarihte aynı tutarda mevcut hareket var mı kontrol et
            if (!$force) {
                $duplicateCheck = $cariHareketModel->checkSameDateAmount($invoiceId);
                if ($duplicateCheck) {
                    echo json_encode([
                        'status' => 'warning_duplicate',
                        'message' => "Bu cariye ait {$duplicateCheck['fatura_tarihi']} tarihinde {$duplicateCheck['tutar']} tutarında {$duplicateCheck['count']} adet mevcut hareket kaydı bulunmaktadır. Yine de bu faturayı cariye işlemek istiyor musunuz?",
                        'data' => $duplicateCheck
                    ]);
                    exit;
                }
            }

            $movementId = $cariHareketModel->syncFaturaHareketi($invoiceId, $userId, true);

            if ($movementId) {
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Fatura cari hareketlerine başarıyla işlendi.',
                    'data' => [
                        'movement_id' => $movementId,
                        'invoice_id' => $invoiceId
                    ]
                ]);
            } else {
                $stmt = (new \App\Model\CariHareketleriModel())->db->prepare("SELECT cari_id, alici_unvan, alici_vkn_tckn, yon FROM faturalar WHERE id = :id AND firm_id = :firm_id");
                $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
                $fat = $stmt->fetch(PDO::FETCH_OBJ);

                $msg = 'Fatura cariye işlenemedi.';
                if ($fat) {
                    $unvanVkn = trim(($fat->alici_unvan ?? '') . ' ' . ($fat->alici_vkn_tckn ?? ''));
                    $msg = "Fatura ile eşleşen bir cari kart bulunamadı ({$unvanVkn}). Lütfen önce cari kartı oluşturun veya VKN/TCKN bilgisini kontrol edin.";
                }
                echo json_encode([
                    'status' => 'error',
                    'message' => $msg
                ]);
            }
            break;

        case 'bulk_sync_to_cari':
            $rawIds = $_POST['invoice_ids'] ?? [];
            if (!is_array($rawIds) || count($rawIds) === 0) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'İşlenecek fatura seçilmedi.']);
                exit;
            }
            if (count($rawIds) > 200) {
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => 'Tek seferde en fazla 200 fatura işlenebilir.']);
                exit;
            }

            $cariHareketModel = new \App\Model\CariHareketleriModel();
            $logModel = new \App\Model\SystemLogModel();
            $basarili = 0;
            $atlanan = [];
            $islenenIds = [];

            foreach (array_unique($rawIds) as $rawId) {
                $faturaNo = '-';
                try {
                    $invoiceId = EInvoiceSecurity::invoiceId($rawId);
                    $stmt = $cariHareketModel->db->prepare("SELECT fatura_no, yon FROM faturalar WHERE id = :id AND firm_id = :firm_id AND deleted_at IS NULL LIMIT 1");
                    $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
                    $fat = $stmt->fetch(PDO::FETCH_OBJ);
                    if (!$fat) {
                        $atlanan[] = ['fatura_no' => $faturaNo, 'neden' => 'Fatura bulunamadı.'];
                        continue;
                    }
                    $faturaNo = (string)($fat->fatura_no ?: '-');

                    $engel = $cariHareketModel->cariyeIslemeEngeli($invoiceId);
                    if ($engel !== null) {
                        $atlanan[] = ['fatura_no' => $faturaNo, 'neden' => $engel];
                        continue;
                    }

                    $movementId = $cariHareketModel->syncFaturaHareketi($invoiceId, $userId, true);
                    if ($movementId) {
                        $basarili++;
                        $islenenIds[] = $invoiceId;
                    } else {
                        $atlanan[] = ['fatura_no' => $faturaNo, 'neden' => 'Eşleşen cari bulunamadı veya oluşturulamadı.'];
                    }
                } catch (\Throwable $e) {
                    error_log('bulk_sync_to_cari: ' . $e->getMessage());
                    $atlanan[] = ['fatura_no' => $faturaNo, 'neden' => 'Beklenmeyen hata.'];
                }
            }

            $logModel->logAction($userId, 'Toplu Cariye İşle', 'Seçilen: ' . count($rawIds) . ', İşlenen: ' . $basarili . ', Atlanan: ' . count($atlanan) . ', Fatura ID: ' . implode(',', $islenenIds), \App\Model\SystemLogModel::LEVEL_INFO);

            echo json_encode([
                'status' => $basarili > 0 ? 'success' : 'error',
                'message' => $basarili . ' fatura cariye işlendi' . (count($atlanan) ? ', ' . count($atlanan) . ' fatura atlandı.' : '.'),
                'data' => ['islenen' => $basarili, 'atlanan' => $atlanan]
            ], JSON_UNESCAPED_UNICODE);
            break;

        // 25. Fatura Cari Durum Kontrolü (Cariye işle öncesi bilgi getirme)
        case 'check_invoice_cari':
            $rawId = $_GET['invoice_id'] ?? ($_GET['id'] ?? ($_POST['invoice_id'] ?? ($_POST['id'] ?? '')));
            $invoiceId = EInvoiceSecurity::invoiceId($rawId);

            $stmt = (new \App\Model\CariHareketleriModel())->db->prepare("
                SELECT f.*
                FROM faturalar f
                WHERE f.id = :id AND f.firm_id = :firm_id
                LIMIT 1
            ");
            $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
            $fatura = $stmt->fetch(PDO::FETCH_OBJ);

            if (!$fatura) {
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Fatura bulunamadı.']);
                exit;
            }

            $cariModel = new \App\Model\CariModel();
            $cariName = null;
            $cariFirma = '';
            $cariExists = false;

            $matchedCari = $cariModel->findMatchingCari($fatura->alici_vkn_tckn, $fatura->alici_unvan);
            if ($matchedCari) {
                $cariName = !empty($matchedCari->CariAdi) ? $matchedCari->CariAdi : $matchedCari->firma;
                $cariFirma = trim((string)($matchedCari->firma ?? ''));
                $cariExists = true;
            }

            $unvan = trim((string)($fatura->alici_unvan ?: ($fatura->alici_vkn_tckn ?: 'İsimsiz Müşteri/Tedarikçi')));
            $yon = strtoupper(trim((string)($fatura->yon ?? 'GIDEN')));
            $directionText = ($yon === 'GELEN') ? 'Alacak' : 'Borç';
            $odenecekTutar = (float)($fatura->odenecek_tutar ?? 0);

            echo json_encode([
                'status'            => 'success',
                'cari_exists'       => $cariExists,
                'cari_name'         => $cariName ?: $unvan,
                'cari_firma'        => $cariFirma,
                'counterparty_name' => $unvan,
                'invoice_no'        => trim((string)($fatura->fatura_no ?: ($fatura->ettn ?: 'Fatura'))),
                'fatura_tarihi'     => date('d.m.Y', strtotime($fatura->fatura_tarihi ?: date('Y-m-d'))),
                'direction'         => $yon,
                'direction_text'    => $directionText,
                'odenecek_tutar'    => \App\Helper\Helper::formattedMoney($odenecekTutar) . ' ₺'
            ]);
            break;

        case 'manuel_fatura_analiz':
        case 'manuel_fatura_kaydet':
        case 'manuel_fatura_getir':
        case 'manuel_fatura_sil':
            $manuelServis = new \App\Service\ManuelFaturaService();
            $logModel = new \App\Model\SystemLogModel();
            try {
                if ($action === 'manuel_fatura_analiz') {
                    $sonuc = (new \App\Service\ManuelFaturaAiService())->analiz($_FILES['belge'] ?? [], $firmId);
                    $logModel->logAction($userId, 'Manuel Fatura Yapay Zekâ Analizi', 'Belge: ' . ($sonuc['header']['fatura_no'] ?: '-') . ', Satıcı: ' . ($sonuc['header']['alici_unvan'] ?: '-'), \App\Model\SystemLogModel::LEVEL_INFO);
                    echo json_encode(['status' => 'success', 'data' => $sonuc], JSON_UNESCAPED_UNICODE);
                    break;
                }

                if ($action === 'manuel_fatura_getir') {
                    $invoiceId = EInvoiceSecurity::invoiceId($_GET['invoice_id'] ?? '');
                    $fatura = $invoiceModel->getManualIncoming($invoiceId, $firmId);
                    if (!$fatura) {
                        http_response_code(404);
                        echo json_encode(['status' => 'error', 'message' => 'Manuel belge bulunamadı.']);
                        break;
                    }
                    $header = [];
                    foreach (['belge_turu', 'fatura_profili', 'fatura_no', 'ettn', 'siparis_no', 'alici_unvan', 'alici_vkn_tckn', 'alici_vergi_dairesi', 'alici_adres', 'alici_il', 'alici_ilce', 'notlar', 'stopaj_orani'] as $alan) {
                        $header[$alan] = $fatura[$alan] ?? '';
                    }
                    $header['fatura_tarihi'] = date('d.m.Y', strtotime($fatura['fatura_tarihi']));
                    $lines = array_map(static fn(array $s): array => [
                        'urun_hizmet_adi' => $s['urun_hizmet_adi'],
                        'miktar' => (float)$s['miktar'],
                        'birim' => $s['birim'],
                        'birim_fiyat' => (float)$s['birim_fiyat'],
                        'iskonto_orani' => (float)$s['iskonto_orani'],
                        'kdv_orani' => (float)$s['kdv_orani'],
                    ], $fatura['satirlar']);
                    echo json_encode(['status' => 'success', 'data' => ['header' => $header, 'lines' => $lines, 'eslesen_cari' => $manuelServis->cariOnizleme($header)]], JSON_UNESCAPED_UNICODE);
                    break;
                }

                if ($action === 'manuel_fatura_sil') {
                    $invoiceId = EInvoiceSecurity::invoiceId($_POST['invoice_id'] ?? '');
                    $invoiceModel->softDeleteManualIncoming($invoiceId, $firmId, $userId);
                    $logModel->logAction($userId, 'Manuel Fatura Silme', 'Fatura ID: ' . $invoiceId, \App\Model\SystemLogModel::LEVEL_IMPORTANT);
                    echo json_encode(['status' => 'success', 'message' => 'Manuel belge silindi.']);
                    break;
                }

                $girdi = json_decode((string)($_POST['payload'] ?? ''), true);
                if (!is_array($girdi)) {
                    throw new \InvalidArgumentException('Gönderilen belge bilgileri okunamadı.');
                }
                $invoiceId = !empty($_POST['invoice_id']) ? EInvoiceSecurity::invoiceId($_POST['invoice_id']) : null;
                $force = ($_POST['force'] ?? '') === '1';
                $normal = $manuelServis->normalize($girdi);
                $manuelServis->dogrula($normal['header'], $normal['lines']);
                $hesap = $manuelServis->hesapla($normal['header'], $normal['lines']);

                if (!$force) {
                    $mukerrer = $manuelServis->mukerrer($firmId, $normal['header'], $hesap['totals']['odenecek_tutar'], $invoiceId);
                    if ($mukerrer) {
                        echo json_encode([
                            'status' => 'warning_duplicate',
                            'message' => sprintf('%s tarihli, %s numaralı, %s ₺ tutarında benzer bir gelen belge zaten kayıtlı (%s). Yine de kaydetmek istiyor musunuz?', $mukerrer['fatura_tarihi'], $mukerrer['fatura_no'] ?: '-', $mukerrer['tutar'], $mukerrer['unvan']),
                        ], JSON_UNESCAPED_UNICODE);
                        break;
                    }
                }

                $id = $invoiceModel->saveManualIncoming($firmId, $normal['header'], $hesap['lines'], $hesap['totals'], $userId, $invoiceId);
                $logModel->logAction(
                    $userId,
                    $invoiceId ? 'Manuel Fatura Güncelleme' : 'Manuel Fatura Ekleme',
                    sprintf('Fatura ID: %d, Tür: %s, No: %s, Satıcı: %s, Tutar: %s', $id, $normal['header']['belge_turu'], $normal['header']['fatura_no'] ?: '-', $normal['header']['alici_unvan'], number_format($hesap['totals']['odenecek_tutar'], 2, ',', '.')),
                    \App\Model\SystemLogModel::LEVEL_IMPORTANT
                );
                $cariyeIslendi = $invoiceModel->hasActiveCariMovement($id);
                echo json_encode([
                    'status' => 'success',
                    'message' => ($invoiceId ? 'Manuel belge güncellendi.' : 'Manuel belge Gelen Faturalara eklendi.') . ($cariyeIslendi ? ' Cari hareketine işlendi.' : ' Eşleşen cari bulunamadığı için cariye işlenmedi.'),
                    'data' => ['invoice_id' => Security::encrypt((string)$id), 'cariye_islendi' => $cariyeIslendi, 'totals' => $hesap['totals']],
                ], JSON_UNESCAPED_UNICODE);
            } catch (\PDOException $e) {
                error_log('efatura-api manuel fatura PDO hatası: ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['status' => 'error', 'message' => 'Kayıt sırasında bir veritabanı hatası oluştu.']);
            } catch (\Exception $e) {
                error_log('efatura-api manuel fatura hatası: ' . $e->getMessage());
                http_response_code(422);
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Bilinmeyen veya desteklenmeyen işlem.']);
            break;
    }
} catch (\Throwable $e) {
    error_log("efatura-api.php Exception: " . $e->getMessage());
    http_response_code($e instanceof \InvalidArgumentException ? 422 : 500);
    echo json_encode(['status' => 'error', 'message' => ($e instanceof \InvalidArgumentException || $e instanceof \App\Service\EdmOperationException) ? $e->getMessage() : 'İşlem tamamlanamadı. Sistem kayıtlarını kontrol edin.']);
}
