<?php
namespace App\Model;

use App\Helper\Security;
use App\Model\Model;
use PDO;

class IcraDaireleriModel extends Model
{
    protected $table = 'icra_daireleri';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    /**
     * İcra daireleri özet KPI istatistiklerini döndürür.
     */
    public function summary(int $firma_id = 0): object
    {
        $sql = "SELECT
                    COUNT(*) AS toplam,
                    SUM(CASE WHEN aktif = 1 THEN 1 ELSE 0 END) AS aktif,
                    SUM(CASE WHEN aktif IS NULL OR aktif = 0 THEN 1 ELSE 0 END) AS pasif,
                    COUNT(DISTINCT NULLIF(TRIM(il), '')) AS il_sayisi,
                    SUM(CASE WHEN iban IS NOT NULL AND TRIM(iban) <> '' AND UPPER(TRIM(iban)) <> 'TR' THEN 1 ELSE 0 END) AS iban_tanimli
                FROM {$this->table}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_OBJ);

        return (object) [
            'toplam' => (int) ($row->toplam ?? 0),
            'aktif' => (int) ($row->aktif ?? 0),
            'pasif' => (int) ($row->pasif ?? 0),
            'il_sayisi' => (int) ($row->il_sayisi ?? 0),
            'iban_tanimli' => (int) ($row->iban_tanimli ?? 0),
        ];
    }

    /**
     * DataTables server-side liste verisini hazırlar.
     */
    public function ajaxList(array $params, int $firma_id = 0): array
    {
        $draw = (int) ($params['draw'] ?? 0);
        $start = max(0, (int) ($params['start'] ?? 0));
        $length = (int) ($params['length'] ?? 25);
        $length = $length < 1 ? 25 : min($length, 500);
        $search = trim((string) ($params['search']['value'] ?? ''));
        $statusFilter = (string) ($params['status_filter'] ?? 'all');
        $columns = $params['columns'] ?? [];
        $orders = $params['order'] ?? [];

        $where = '1=1';
        $bind = [];

        $statusMap = [
            'aktif' => 'aktif = 1',
            'pasif' => '(aktif IS NULL OR aktif = 0)',
            'iban_var' => "(iban IS NOT NULL AND TRIM(iban) <> '' AND UPPER(TRIM(iban)) <> 'TR')",
        ];
        if (isset($statusMap[$statusFilter])) {
            $where .= ' AND ' . $statusMap[$statusFilter];
        }

        if ($search !== '') {
            $where .= ' AND (daire_adi LIKE :search OR daire_kodu LIKE :search OR il LIKE :search OR ilce LIKE :search OR telefon LIKE :search OR email LIKE :search OR vergi_dairesi LIKE :search OR vergi_no LIKE :search OR iban LIKE :search)';
            $bind[':search'] = '%' . $search . '%';
        }

        $compositeCols = [
            1 => ['daire_adi', 'daire_kodu'],
            2 => ['il', 'ilce'],
            3 => ['telefon', 'email', 'faks'],
            4 => ['vergi_dairesi', 'vergi_no', 'iban'],
        ];

        foreach ($columns as $i => $column) {
            $raw = trim((string) ($column['search']['value'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $i = (int) $i;
            $mode = 'contains';
            $val = $raw;
            if (strpos($raw, ':') !== false) {
                [$mode, $val] = explode(':', $raw, 2);
            }

            if ($i === 5) {
                $items = $mode === 'multi'
                    ? array_values(array_filter(explode('|', $val), fn($v) => $v !== ''))
                    : [$val];
                $hasAktif = in_array('Aktif', $items, true) || in_array('1', $items, true);
                $hasPasif = in_array('Pasif', $items, true) || in_array('0', $items, true);
                if ($hasAktif && !$hasPasif) {
                    $where .= ' AND aktif = 1';
                } elseif ($hasPasif && !$hasAktif) {
                    $where .= ' AND (aktif IS NULL OR aktif = 0)';
                }
                continue;
            }

            if (isset($compositeCols[$i]) && $val !== '') {
                $fields = $compositeCols[$i];
                $p = ':col_' . $i;
                $likeVal = match ($mode) {
                    'equals' => $val,
                    'startswith' => $val . '%',
                    'endswith' => '%' . $val,
                    default => '%' . $val . '%',
                };
                $op = $mode === 'equals' ? '=' : 'LIKE';
                $orParts = array_map(fn($f) => "{$f} {$op} {$p}", $fields);
                $where .= ' AND (' . implode(' OR ', $orParts) . ')';
                $bind[$p] = $likeVal;
            }
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table}");
        $stmt->execute();
        $recordsTotal = (int) $stmt->fetchColumn();

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE {$where}");
        $stmt->execute($bind);
        $recordsFiltered = (int) $stmt->fetchColumn();

        $orderMap = [
            1 => 'daire_adi',
            2 => 'il',
            3 => 'telefon',
            4 => 'vergi_dairesi',
            5 => 'aktif',
        ];
        $orderBy = 'daire_adi ASC, id DESC';
        if (!empty($orders)) {
            $idx = (int) ($orders[0]['column'] ?? -1);
            $dir = strtoupper((string) ($orders[0]['dir'] ?? '')) === 'DESC' ? 'DESC' : 'ASC';
            if (isset($orderMap[$idx])) {
                $orderBy = "{$orderMap[$idx]} {$dir}, id DESC";
            }
        }

        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE {$where} ORDER BY {$orderBy} LIMIT {$start}, {$length}");
        $stmt->execute($bind);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $data = [];
        $sira = $start + 1;
        foreach ($rows as $row) {
            $encId = Security::encrypt($row->id);
            $isAktif = (int) ($row->aktif ?? 0) === 1;
            $daireAdi = trim((string) ($row->daire_adi ?? ''));
            $daireKodu = trim((string) ($row->daire_kodu ?? ''));
            $il = trim((string) ($row->il ?? ''));
            $ilce = trim((string) ($row->ilce ?? ''));
            $telefon = trim((string) ($row->telefon ?? ''));
            $email = trim((string) ($row->email ?? ''));
            $vergiDairesi = trim((string) ($row->vergi_dairesi ?? ''));
            $vergiNo = trim((string) ($row->vergi_no ?? ''));
            $iban = trim((string) ($row->iban ?? ''));
            $hasIban = $iban !== '' && strtoupper($iban) !== 'TR';

            $daireHtml = '<div class="d-flex flex-column">'
                . '<span class="fw-semibold text-dark font-size-13">' . $esc($daireAdi) . '</span>'
                . ($daireKodu !== '' ? '<span class="text-muted font-size-11">Kod: ' . $esc($daireKodu) . '</span>' : '<span class="text-muted font-size-11">—</span>')
                . '</div>';

            $konumHtml = '<div class="d-flex flex-column">'
                . '<span class="fw-medium text-dark font-size-13">' . ($il !== '' ? $esc($il) : '—') . '</span>'
                . ($ilce !== '' ? '<span class="text-muted font-size-11">' . $esc($ilce) . '</span>' : '')
                . '</div>';

            $iletisimParts = [];
            if ($telefon !== '') {
                $iletisimParts[] = '<span class="font-size-12 text-dark"><i class="bx bx-phone text-primary me-1"></i>' . $esc($telefon) . '</span>';
            }
            if ($email !== '') {
                $iletisimParts[] = '<span class="font-size-11 text-muted"><i class="bx bx-envelope me-1"></i>' . $esc($email) . '</span>';
            }
            $iletisimHtml = $iletisimParts
                ? '<div class="d-flex flex-column gap-1">' . implode('', $iletisimParts) . '</div>'
                : '<span class="text-muted font-size-12">—</span>';

            $vergiParts = [];
            if ($vergiDairesi !== '' || $vergiNo !== '') {
                $vText = $vergiDairesi !== '' ? $esc($vergiDairesi) : 'Vergi Dairesi Yok';
                if ($vergiNo !== '') {
                    $vText .= ' · <span class="text-muted">No: ' . $esc($vergiNo) . '</span>';
                }
                $vergiParts[] = '<span class="font-size-12 text-dark">' . $vText . '</span>';
            }
            if ($hasIban) {
                $vergiParts[] = '<span class="font-size-11 text-muted font-monospace">' . $esc($iban) . '</span>';
            }
            $vergiHtml = $vergiParts
                ? '<div class="d-flex flex-column gap-1">' . implode('', $vergiParts) . '</div>'
                : '<span class="text-muted font-size-12">—</span>';

            $durumHtml = '<div class="text-center">'
                . ($isAktif
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Aktif</span>'
                    : '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Pasif</span>')
                . '</div>';

            $actions = '<div class="d-flex align-items-center justify-content-center gap-1 action-btn-group">'
                . '<button type="button" class="btn btn-sm btn-subtle-warning table-action-btn duzenle" data-id="' . $encId . '" title="Düzenle"><i class="bx bx-pencil"></i></button>'
                . '<button type="button" class="btn btn-sm btn-subtle-danger table-action-btn sil" data-id="' . $encId . '" data-name="' . $esc($daireAdi) . '" title="Sil"><i class="bx bx-trash"></i></button>'
                . '</div>';

            $data[] = [
                'sira' => '<div class="text-center"><span class="row-index-badge">' . $sira++ . '</span></div>',
                'daire_bilgisi' => $daireHtml,
                'konum' => $konumHtml,
                'iletisim' => $iletisimHtml,
                'vergi_iban' => $vergiHtml,
                'durum' => $durumHtml,
                'actions' => $actions,
                'enc_id' => $encId,
            ];
        }

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ];
    }
}
