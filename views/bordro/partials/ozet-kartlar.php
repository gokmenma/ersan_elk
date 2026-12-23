                        <!-- Üst Bilgi Çubuğu (Dashboard Stili) -->
                        <div class="px-3 pt-3"><div class="card mb-3 bordro-info-bar">
                            <div class="card-body p-3 d-flex align-items-center justify-content-between">
                                <div class="d-flex align-items-center">
                                    <div class="bg-white rounded-3 shadow-sm p-2 me-3 d-flex align-items-center justify-content-center bordro-info-icon-box">
                                        <i class="bx bx-calendar-event fs-3"></i>
                                    </div>
                                    <div>
                                        <div class="d-flex align-items-center">
                                            <h5 class="mb-0 fw-bold bordro-text-heading" id="displayDonemAdi">
                                                <?= htmlspecialchars($selectedDonem->donem_adi) ?>
                                            </h5>
                                            <?php if (!$donemKapali): ?>
                                                <button type="button" class="btn btn-sm btn-link p-0 ms-2 text-muted"
                                                    id="btnEditDonemAdi" title="Dönem Adını Güncelle">
                                                    <i class="bx bx-edit-alt fs-6"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                        <small class="text-muted fw-medium">
                                            <i class="bx bx-time-five me-1"></i>
                                            <?= date('d.m.Y', strtotime($selectedDonem->baslangic_tarihi)) ?> -
                                            <?= date('d.m.Y', strtotime($selectedDonem->bitis_tarihi)) ?>
                                        </small>
                                    </div>
                                </div>
                                <div class="d-none d-md-flex align-items-center gap-3">
                                    <div class="text-end me-2">
                                        <p class="text-muted mb-0 small fw-bold">TOPLAM PERSONEL</p>
                                        <h5 class="mb-0 fw-bold bordro-text-heading"><span id="bordroOzetPersonelSayisi"><?= count($personeller) ?></span> <span
                                                class="small text-muted fw-normal">Kişi</span></h5>
                                    </div>
                                    <div class="vr text-muted opacity-25" style="height: 35px;"></div>
                                    <div class="d-flex align-items-start gap-2">
                                        <span
                                            class="badge shadow-sm border rounded-pill px-3 py-2 fw-bold d-flex align-items-center"
                                            style="background: var(--bs-card-bg); color: var(--bs-body-color) !important;">
                                            <span class="rounded-circle me-2"
                                                style="width: 8px; height: 8px; background: <?= $donemKapali ? '#f43f5e' : '#10b981' ?>;"></span>
                                            <?= $donemKapali ? 'KAPALI' : 'AÇIK' ?>
                                        </span>
                                        <?php if ($latestCalculation): ?>
                                            <div class="d-flex flex-column align-items-center">
                                                <span
                                                    class="badge shadow-sm border rounded-pill px-3 py-2 fw-bold d-flex align-items-center"
                                                    style="background: var(--bs-card-bg); color: var(--bs-body-color) !important;">
                                                    <span class="rounded-circle me-2"
                                                        style="width: 8px; height: 8px; background: #10b981;"></span>
                                                    HESAPLANDI
                                                </span>
                                                <div class="text-muted mt-1"
                                                    style="font-size: 9px; font-weight: 600; opacity: 0.8;">
                                                    <i
                                                        class="bx bx-check-double me-1"></i><?= date('d.m.Y H:i', strtotime($latestCalculation)) ?><?= !empty($latestCalculator) ? ' | ' . htmlspecialchars($latestCalculator, ENT_QUOTES, 'UTF-8') : '' ?>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($gorevGecmisiEksikPersoneller)): ?>
                                            <span
                                                class="badge shadow-sm border rounded-pill px-3 py-2 fw-bold d-flex align-items-center"
                                                style="background: rgba(245, 158, 11, 0.1); color: #f59e0b !important; cursor: help;"
                                                data-bs-toggle="tooltip" data-bs-html="true"
                                                title="<?= htmlspecialchars(implode(', ', $gorevGecmisiEksikPersoneller)) ?>">
                                                <i class="bx bx-error-circle me-1"></i>
                                                <?= count($gorevGecmisiEksikPersoneller) ?> Görev Geçmişi Eksik
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div></div>

                        <?php
                        $_bordroKesintiToplam = $toplamAlacagi - $toplamNetAlacagi;
                        $_bordroOran = static function ($pay, $payda) {
                            return $payda > 0 ? '%' . number_format(($pay / $payda) * 100, 1, ',', '.') : '%0';
                        };
                        $_bordroKpiKartlari = [
                            ['kod' => 'alacak', 'label' => 'TOPLAM ALACAĞI', 'deger' => $toplamAlacagi, 'icon' => 'bx-receipt', 'renk' => 'primary', 'rozet' => 'HAKEDİŞ', 'alt' => 'Brüt hakediş toplamı', 'id' => null],
                            ['kod' => 'kesinti', 'label' => 'KESİNTİ TUTARI', 'deger' => $_bordroKesintiToplam, 'icon' => 'bx-minus-circle', 'renk' => 'danger', 'rozet' => 'KESİNTİ', 'alt' => 'Hakedişin ' . $_bordroOran($_bordroKesintiToplam, $toplamAlacagi), 'id' => null],
                            ['kod' => 'net', 'label' => 'NET MAAŞ', 'deger' => $toplamNetAlacagi, 'icon' => 'bx-wallet', 'renk' => 'success', 'rozet' => 'NET', 'alt' => 'Kesintiler sonrası net alacak', 'id' => null],
                            ['kod' => 'icra', 'label' => 'İCRA KESİNTİSİ', 'deger' => $toplamIcra, 'icon' => 'bx-shield-x', 'renk' => 'danger', 'rozet' => 'İCRA', 'alt' => 'Kesintinin ' . $_bordroOran($toplamIcra, $_bordroKesintiToplam), 'id' => null],
                            ['kod' => 'banka', 'label' => 'BANKA ÖDEMESİ', 'deger' => $toplamBanka, 'icon' => 'bxs-bank', 'renk' => 'info', 'rozet' => 'RESMİ', 'alt' => 'Netin ' . $_bordroOran($toplamBanka, $toplamNetAlacagi), 'id' => null],
                            ['kod' => 'sodexo', 'label' => 'SODEXO', 'deger' => $toplamSodexo, 'icon' => 'bx-food-menu', 'renk' => 'secondary', 'rozet' => 'YEMEK', 'alt' => 'Yemek kartı yüklemesi', 'id' => 'total-sodexo'],
                            ['kod' => 'elden', 'label' => 'ELDEN ÖDEME', 'deger' => $toplamElden, 'icon' => 'bx-wallet-alt', 'renk' => 'warning', 'rozet' => 'NAKİT', 'alt' => 'Netin ' . $_bordroOran($toplamElden, $toplamNetAlacagi), 'id' => 'total-elden'],
                        ];
                        if (\App\Helper\BordroGorunum::eldenGizli()) {
                            $_bordroKpiKartlari = array_values(array_filter($_bordroKpiKartlari, static fn (array $kart): bool => $kart['id'] !== 'total-elden'));
                        }
                        ?>
                        <div class="px-3"><div class="row g-3 mb-3 summary-cards-group bordro-kpi-group">
                            <?php foreach ($_bordroKpiKartlari as $_kpi): ?>
                                <div class="col-12 col-sm-6 col-lg-4 col-xxl">
                                    <div class="card summary-kpi-card h-100 mb-0">
                                        <div class="card-body p-2 px-3 d-flex flex-column justify-content-between">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <span class="summary-kpi-label"><?= htmlspecialchars($_kpi['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                                    <h3 class="summary-kpi-value my-1"><span<?= $_kpi['id'] ? ' id="' . htmlspecialchars($_kpi['id'], ENT_QUOTES, 'UTF-8') . '"' : '' ?> data-kpi="<?= htmlspecialchars($_kpi['kod'], ENT_QUOTES, 'UTF-8') ?>"><?= number_format($_kpi['deger'], 2, ',', '.') ?></span> ₺</h3>
                                                </div>
                                                <div class="summary-kpi-icon bg-<?= $_kpi['renk'] ?>-subtle text-<?= $_kpi['renk'] ?> border border-<?= $_kpi['renk'] ?>-subtle">
                                                    <i class="bx <?= $_kpi['icon'] ?>"></i>
                                                </div>
                                            </div>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <span class="summary-kpi-subtext" data-kpi-alt="<?= htmlspecialchars($_kpi['kod'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($_kpi['alt'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <span class="badge bg-<?= $_kpi['renk'] ?>-subtle text-<?= $_kpi['renk'] ?> border border-<?= $_kpi['renk'] ?>-subtle"><?= htmlspecialchars($_kpi['rozet'], ENT_QUOTES, 'UTF-8') ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div></div>
