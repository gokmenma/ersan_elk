<?php

use App\Model\PersonelModel;
use App\Model\TanimlamalarModel;
use App\Helper\Helper;
use App\Helper\Form;
use App\Helper\Security;
use App\Service\Gate;
use App\Model\FirmaModel;
use App\Helper\Alert;

$id = Security::decrypt($_GET['id'] ?? 0);

/**Yetki kontrolü */
$canEditPersonel = Gate::allows('personel_duzenle');
$canViewPersonel = $id > 0 ? ($canEditPersonel || Gate::allows('personel_detay')) : $canEditPersonel;
if ($canViewPersonel) {



$PersonelModel = new PersonelModel();
$personel = $id > 0 ? $PersonelModel->findByEkipNo($id) : null;
$TanimlamalarModel = new TanimlamalarModel();
$FirmaModel = new FirmaModel();

if ($personel) {
    $ekip_adi = $personel->ekip_no ? $TanimlamalarModel->getTurAdi($personel->ekip_no) : "Ekip Yok";
    $adi_soyadi_ekipno = $personel->adi_soyadi;
} else {
    $adi_soyadi_ekipno = "Yeni Personel";
}

$mevcutEkipNo = $personel->ekip_no ?? null;
$mevcutBolge = $personel->ekip_bolge ?? null;
if ($mevcutBolge) {
    $ekip_kodlari_raw = $TanimlamalarModel->getMusaitEkipKodlariByBolge($mevcutBolge, $mevcutEkipNo);
} else {
    $ekip_kodlari_raw = $TanimlamalarModel->getMusaitEkipKodlari($mevcutEkipNo);
}
$ekip_kodlari_options = ['' => 'Seçiniz'];
foreach ($ekip_kodlari_raw as $item) {
    $ekip_kodlari_options[$item->id] = $item->tur_adi;
}




$allPersonel = $PersonelModel->all(false, 'personel');
/**Personel id'sini şifrele */
$selectedOption = '';
$allPersonel = array_map(function ($item) use ($id, &$selectedOption) {
    $rawId = $item->id;
    $item->id = Security::encrypt($item->id);
    if ($rawId == $id) {
        $selectedOption = $item->id;
    }
    return $item;
}, $allPersonel);

$activeTab = $_GET['tab'] ?? 'home';

$tabCategories = [
    'ozluk' => [
        'title' => 'Özlük & Profil',
        'icon' => 'bx bx-user-pin',
        'tabs' => [
            'home' => ['label' => 'Genel Bilgiler', 'icon' => 'bx bx-id-card'],
            'calisma' => ['label' => 'Çalışma Bilgileri', 'icon' => 'bx bx-briefcase-alt-2'],
            'finansal' => ['label' => 'Maaş & Görev', 'icon' => 'bx bx-wallet-alt'],
            'diger' => ['label' => 'Diğer Bilgiler', 'icon' => 'bx bx-info-circle'],
        ]
    ]
];

if ($id > 0) {
    $tabCategories['finans'] = [
        'title' => 'Finans & Haklar',
        'icon' => 'bx bx-dollar-circle',
        'tabs' => [
            'kesintiler' => ['label' => 'Kesintiler', 'icon' => 'bx bx-minus-circle'],
            'ek_odemeler' => ['label' => 'Ek Ödemeler', 'icon' => 'bx bx-plus-circle'],
            'icralar' => ['label' => 'İcralar', 'icon' => 'mdi mdi-gavel'],
            'vergi_matrahlari' => ['label' => 'Vergi Matrahları', 'icon' => 'bx bx-trending-up'],
            'finansal_islemler' => ['label' => 'Hesap Hareketleri', 'icon' => 'bx bx-transfer-alt'],
        ]
    ];

    $tabCategories['operasyon'] = [
        'title' => 'Kayıt & Operasyon',
        'icon' => 'bx bx-folder',
        'tabs' => [
            'puantaj' => ['label' => 'İş Takip', 'icon' => 'bx bx-time-five'],
            'izinler' => ['label' => 'İzin / Rapor / Eksik Gün', 'icon' => 'bx bx-calendar-event'],
            'zimmetler' => ['label' => 'Zimmetler', 'icon' => 'bx bx-devices'],
            'evraklar' => ['label' => 'Özlük Belgeleri', 'icon' => 'bx bx-file'],
            'tutanaklar' => ['label' => 'Tutanaklar/Evraklar', 'icon' => 'bx bx-error-circle'],
            'giris_loglari' => ['label' => 'Giriş Logları', 'icon' => 'bx bx-history'],
        ]
    ];
}

if (isset($tabCategories['operasyon']['tabs']['tutanaklar']) && !Gate::allows('evrak-takip/tutanaklar')) {
    unset($tabCategories['operasyon']['tabs']['tutanaklar']);
}

$tabs = [];
$activeCategory = 'ozluk';
foreach ($tabCategories as $catKey => $cat) {
    foreach ($cat['tabs'] as $tabKey => $tabVal) {
        $tabs[$tabKey] = $tabVal;
        if ($tabKey === $activeTab) {
            $activeCategory = $catKey;
        }
    }
}
?>
<div class="container-fluid">

    <!-- start page title -->
    <?php
    $maintitle = "Personel";
    $title = "Personel Düzenle";
    ?>
    <?php include 'layouts/breadcrumb.php'; ?>
    <!-- end page title -->

    <div class="row">
        <div class="col-12">
            <div class="card" id="personelMainCard">
                <div class="card-header pb-3" id="personelTopHeader">
                    <div class="row align-items-center">
                        <div class="col-md-7">
                            <div class="d-flex align-items-center gap-3">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="d-flex flex-column align-items-center position-relative">
                                        <div class="position-relative" style="width: 68px; height: 68px;">
                                            <?php
                                            $rootRoot = dirname(__DIR__, 2) . '/';
                                            $resimYoluAdmin = 'assets/images/users/user-dummy-img.jpg';
                                            if (!empty($personel->resim_yolu) && file_exists($rootRoot . $personel->resim_yolu)) {
                                                $resimYoluAdmin = $personel->resim_yolu;
                                            }
                                            ?>
                                            <img id="personelImage"
                                                src="<?php echo $resimYoluAdmin; ?>"
                                                alt="" class="img-thumbnail rounded-3 shadow-sm"
                                                style="width: 68px; height: 68px; object-fit: cover; cursor: zoom-in;"
                                                onclick="window.open(this.src, '_blank')">
                                            <button type="button" class="btn btn-sm btn-primary position-absolute bottom-0 end-0 rounded-circle shadow-sm"
                                                id="changePhotoButton" style="width: 24px; height: 24px; padding: 0; display: flex; align-items: center; justify-content: center; transform: translate(15%, 15%);" title="Fotoğraf Değiştir">
                                                <i class="bx bx-camera font-size-13"></i>
                                            </button>
                                            <input type="file" id="avatarInput" name="resim_yolu" accept="image/*"
                                                style="display: none;">
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <h5 class="font-size-16 mb-1 text-truncate">
                                        <?php echo $adi_soyadi_ekipno; ?>
                                    </h5>
                                    <p class="text-muted mb-0 text-truncate">
                                        <?php echo $personel->gorev ?? 'Görev Tanımsız'; ?> -
                                        <?php echo $personel->departman ?? 'Departman Tanımsız'; ?>
                                    </p>
                                    <small class="text-muted">Ekip No:
                                        <b class="fw-bold">
                                            <?php echo $personel->ekip_adi ?? '---'; ?>
                                        </b>
                                    </small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="d-flex flex-wrap gap-2 float-end align-items-center">
                                <!-- /**Yeni personel ekleniyorsa gösterme */ -->
                                <?php if ($id > 0) { ?>
                                    <div class="personel-select-container" style="min-width: 250px;">
                                        <?php echo Form::FormSelect2('personel_select', $allPersonel, $selectedOption, 'Personel Değiştir', 'users', 'id', 'adi_soyadi', 'form-select select2'); ?>
                                    </div>
                                <?php } ?>

                                <div
                                    class="mobile-action-buttons d-flex align-items-center border rounded shadow-sm p-1 gap-1">
                                    <a href="index?p=personel/list"
                                        class="btn btn-link btn-sm text-decoration-none px-2 d-flex align-items-center"
                                        title="Listeye Dön">
                                        <i class="mdi mdi-arrow-left-circle fs-5 me-1"></i> <span
                                            class="d-none d-xl-inline">Listeye Dön</span>
                                    </a>

                                    <div class="vr mx-1 d-none d-xl-block" style="height: 25px; align-self: center;">
                                    </div>

                                    <?php if ($canEditPersonel): ?>
                                    <a href="index?p=personel/manage"
                                        class="btn btn-link btn-sm text-success text-decoration-none px-2 d-flex align-items-center"
                                        title="Yeni Personel">
                                        <i class="mdi mdi-plus-circle fs-5 me-1"></i> <span
                                            class="d-none d-xl-inline">Yeni Personel</span>
                                    </a>

                                    <div class="vr mx-1" style="height: 25px; align-self: center;"></div>

                                    <button type="button" id="saveButton"
                                        class="btn btn-primary px-3 fw-bold shadow-primary">
                                        <i class="mdi mdi-content-save-outline me-1"></i> Kaydet
                                    </button>
                                    <?php endif; ?>

                                    <!-- Mobile Tabs Menu -->
                                    <div class="dropup d-md-none">
                                        <button class="btn btn-light waves-effect" type="button" id="mobileTabsMenuBtn"
                                            data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="bx bx-dots-horizontal-rounded"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end mobile-tabs-dropdown shadow-lg"
                                            aria-labelledby="mobileTabsMenuBtn" style="max-height: 380px; overflow-y: auto;">
                                            <?php foreach ($tabCategories as $catKey => $cat): ?>
                                                <li class="dropdown-header text-uppercase font-size-11 fw-bold text-muted px-3 py-1 mt-1">
                                                    <i class="<?php echo $cat['icon']; ?> me-1"></i> <?php echo $cat['title']; ?>
                                                </li>
                                                <?php foreach ($cat['tabs'] as $key => $tab): ?>
                                                    <li><a class="dropdown-item mobile-tab-link <?php echo $activeTab === $key ? 'active' : ''; ?> px-3 py-2"
                                                            href="javascript:void(0);"
                                                            data-target="#<?php echo $key; ?>"
                                                            data-category="<?php echo $catKey; ?>"><i class="<?php echo $tab['icon']; ?> me-2"></i><?php echo $tab['label']; ?></a>
                                                    </li>
                                                <?php endforeach; ?>
                                                <li><hr class="dropdown-divider my-1"></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Modern Tabs Navigation (Desktop Only) -->
                <div class="card-body py-2 px-3 border-bottom bg-light-subtle d-none d-md-block" id="personelTabNavigationWrapper">
                    
                    <!-- 1. GRUPLU GÖRÜNÜM (Grouped Layout) -->
                    <div id="personelTabLayoutGrouped" class="personel-tab-layout-view">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <?php if (count($tabCategories) > 1): ?>
                                <!-- Kategori Başlıkları (Segmented Pills) -->
                                <div class="personel-category-pills d-flex align-items-center gap-2">
                                    <?php foreach ($tabCategories as $catKey => $cat): ?>
                                        <button type="button" 
                                                class="btn btn-category-pill <?php echo $activeCategory === $catKey ? 'active' : ''; ?> d-inline-flex align-items-center gap-2" 
                                                data-category-target="<?php echo $catKey; ?>">
                                            <i class="<?php echo $cat['icon']; ?> font-size-16"></i>
                                            <span class="fw-semibold font-size-13"><?php echo $cat['title']; ?></span>
                                            <span class="badge rounded-pill <?php echo $activeCategory === $catKey ? 'bg-white text-primary' : 'bg-primary-subtle text-primary'; ?> category-badge ms-1"><?php echo count($cat['tabs']); ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div></div>
                            <?php endif; ?>

                            <!-- Ayarlar Dropdown (Gruplu) -->
                            <div class="dropdown">
                                <button class="btn btn-sm btn-tab-settings d-inline-flex align-items-center justify-content-center shadow-sm" type="button" id="tabLayoutDropdownGrouped" data-bs-toggle="dropdown" aria-expanded="false" title="Sekme Düzeni Ayarları" style="height: 34px; width: 34px; border-radius: 8px; padding: 0;">
                                    <i class="bx bx-cog font-size-17"></i>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end tab-layout-dropdown-menu shadow-lg border-0 py-2" aria-labelledby="tabLayoutDropdownGrouped" style="min-width: 190px; border-radius: 10px; z-index: 1060;">
                                    <h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted px-3 py-1 mb-1">
                                        Sekme Düzeni
                                    </h6>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt is-selected" data-mode="grouped">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-layer font-size-16 text-primary"></i>
                                            <span>Gruplu</span>
                                        </span>
                                    </button>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt" data-mode="single">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-list-ul font-size-16 text-primary"></i>
                                            <span>Tek Sıra</span>
                                        </span>
                                    </button>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt" data-mode="sidebar">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-sidebar font-size-16 text-primary"></i>
                                            <span>Sol Menü</span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Alt Sekmeler Grubu (Subtabs) -->
                        <div class="personel-subtabs-container p-1 rounded-3 border shadow-sm" id="desktopTabs">
                            <?php foreach ($tabCategories as $catKey => $cat): ?>
                                <div class="subtab-group nav nav-pills gap-1 flex-wrap <?php echo $activeCategory === $catKey ? 'd-flex' : 'd-none'; ?>" 
                                     id="subtabs-<?php echo $catKey; ?>" 
                                     role="tablist">
                                    <?php foreach ($cat['tabs'] as $tabKey => $tab): 
                                        $isActive = ($activeTab === $tabKey);
                                    ?>
                                        <a class="nav-link subtab-nav-link <?php echo $isActive ? 'active' : ''; ?> d-inline-flex align-items-center gap-2 px-3 py-2" 
                                           data-bs-toggle="tab" 
                                           href="#<?php echo $tabKey; ?>" 
                                           role="tab" 
                                           data-category="<?php echo $catKey; ?>">
                                            <i class="<?php echo $tab['icon']; ?> font-size-15"></i>
                                            <span><?php echo $tab['label']; ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 2. TEK SIRA GÖRÜNÜM (Single Row Layout) -->
                    <div id="personelTabLayoutSingle" class="personel-tab-layout-view d-none">
                        <div class="d-flex align-items-center gap-2">
                            <div class="calendar-nav d-flex gap-1 flex-shrink-0">
                                <button type="button"
                                    class="btn btn-sm btn-tab-settings border shadow-sm d-flex align-items-center justify-content-center tab-scroll-btn"
                                    id="scrollTabsLeft" style="height: 38px; width: 38px; border-radius: 8px !important;">
                                    <i class="bx bx-chevron-left fs-4"></i>
                                </button>
                            </div>

                            <div class="flex-grow-1 border rounded-3 shadow-sm p-1 overflow-hidden tab-nav-container"
                                style="height: 48px;">
                                <div class="d-flex align-items-center gap-1 overflow-auto no-scrollbar" id="singleRowTabs"
                                    role="tablist" style="scroll-behavior: smooth; height: 100%;">
                                    <?php
                                    $count = count($tabs);
                                    $i = 0;
                                    foreach ($tabs as $key => $tab):
                                        $i++;
                                        $isActive = ($activeTab === $key);
                                        $parentCat = 'ozluk';
                                        foreach ($tabCategories as $cKey => $cVal) {
                                            if (isset($cVal['tabs'][$key])) {
                                                $parentCat = $cKey;
                                                break;
                                            }
                                        }
                                        ?>
                                        <a class="nav-link single-tab-link btn <?php echo $isActive ? 'active' : ''; ?> d-flex align-items-center gap-2 px-3"
                                            style="white-space: nowrap; border-radius: 8px !important; transition: all 0.2s ease; height: 38px; flex-shrink: 0;"
                                            data-bs-toggle="tab" href="#<?php echo $key; ?>" role="tab"
                                            data-category="<?php echo $parentCat; ?>">
                                            <i class="<?php echo $tab['icon']; ?> font-size-15"></i>
                                            <span><?php echo $tab['label']; ?></span>
                                        </a>
                                        <?php if ($i < $count): ?>
                                            <div class="vr mx-1"
                                                style="height: 25px; align-self: center; opacity: 0.15; flex-shrink: 0;">
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="calendar-nav d-flex gap-1 flex-shrink-0">
                                <button type="button"
                                    class="btn btn-sm btn-tab-settings border shadow-sm d-flex align-items-center justify-content-center tab-scroll-btn"
                                    id="scrollTabsRight" style="height: 38px; width: 38px; border-radius: 8px !important;">
                                    <i class="bx bx-chevron-right fs-4"></i>
                                </button>
                            </div>

                            <!-- Ayarlar Dropdown (Tek Sıra) -->
                            <div class="dropdown flex-shrink-0">
                                <button class="btn btn-sm btn-tab-settings d-inline-flex align-items-center justify-content-center shadow-sm" type="button" id="tabLayoutDropdownSingle" data-bs-toggle="dropdown" aria-expanded="false" title="Sekme Düzeni Ayarları" style="height: 38px; width: 38px; border-radius: 8px; padding: 0;">
                                    <i class="bx bx-cog font-size-18"></i>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end tab-layout-dropdown-menu shadow-lg border-0 py-2" aria-labelledby="tabLayoutDropdownSingle" style="min-width: 190px; border-radius: 10px; z-index: 1060;">
                                    <h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted px-3 py-1 mb-1">
                                        Sekme Düzeni
                                    </h6>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt is-selected" data-mode="grouped">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-layer font-size-16 text-primary"></i>
                                            <span>Gruplu</span>
                                        </span>
                                    </button>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt" data-mode="single">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-list-ul font-size-16 text-primary"></i>
                                            <span>Tek Sıra</span>
                                        </span>
                                    </button>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt" data-mode="sidebar">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-sidebar font-size-16 text-primary"></i>
                                            <span>Sol Menü</span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <script>
                    window.scrollSingleTabIntoView = function() {
                        var tabsContainer = document.getElementById('singleRowTabs');
                        if (tabsContainer) {
                            var activeTab = tabsContainer.querySelector('.single-tab-link.active');
                            if (activeTab) {
                                var containerRect = tabsContainer.getBoundingClientRect();
                                var tabRect = activeTab.getBoundingClientRect();
                                if (tabRect.left < containerRect.left || tabRect.right > containerRect.right) {
                                    activeTab.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                                }
                            }
                        }
                    };

                    window.applyTabLayout = function(mode, shouldScroll) {
                        mode = (mode === 'single' || mode === 'sidebar') ? mode : 'grouped';
                        var groupedEl = document.getElementById('personelTabLayoutGrouped');
                        var singleEl = document.getElementById('personelTabLayoutSingle');
                        var sidebarEl = document.getElementById('personelTabLayoutSidebar');
                        var navWrapper = document.getElementById('personelTabNavigationWrapper');
                        var workspaceShell = document.getElementById('personelWorkspaceShell');

                        document.querySelectorAll('.tab-layout-opt').forEach(function(el) {
                            el.classList.toggle('is-selected', el.getAttribute('data-mode') === mode);
                        });

                        var activeLink = document.querySelector('.subtab-nav-link.active, .single-tab-link.active, .sidebar-tab-link.active, #personelTabContent > .tab-pane.active, #personelTabContent > form > .tab-pane.active');
                        var targetId = activeLink ? (activeLink.getAttribute('href') || (activeLink.getAttribute('id') ? '#' + activeLink.getAttribute('id') : '')) : '';

                        if (mode === 'sidebar') {
                            document.documentElement.classList.add('personel-tabs-sidebar-mode');
                            if (workspaceShell) workspaceShell.classList.add('is-sidebar-mode');
                            if (sidebarEl) sidebarEl.classList.remove('d-none');
                            if (navWrapper) navWrapper.classList.add('personel-nav-hidden-desktop');

                            if (targetId && targetId !== '#') {
                                document.querySelectorAll('.sidebar-tab-link').forEach(function(l) {
                                    l.classList.toggle('active', l.getAttribute('href') === targetId);
                                });
                            }
                        } else {
                            document.documentElement.classList.remove('personel-tabs-sidebar-mode');
                            if (workspaceShell) workspaceShell.classList.remove('is-sidebar-mode');
                            if (sidebarEl) sidebarEl.classList.add('d-none');
                            if (navWrapper) navWrapper.classList.remove('personel-nav-hidden-desktop');

                            if (mode === 'single') {
                                if (groupedEl) groupedEl.classList.add('d-none');
                                if (singleEl) singleEl.classList.remove('d-none');

                                if (targetId && targetId !== '#') {
                                    document.querySelectorAll('#singleRowTabs .single-tab-link').forEach(function(l) { l.classList.remove('active'); });
                                    var matchLink = document.querySelector('#singleRowTabs .single-tab-link[href="' + targetId + '"]');
                                    if (matchLink) matchLink.classList.add('active');
                                }
                                if (shouldScroll) {
                                    setTimeout(window.scrollSingleTabIntoView, 60);
                                }
                            } else {
                                if (singleEl) singleEl.classList.add('d-none');
                                if (groupedEl) groupedEl.classList.remove('d-none');

                                if (targetId && targetId !== '#') {
                                    document.querySelectorAll('.subtab-nav-link').forEach(function(l) { l.classList.remove('active'); });
                                    var matchSubLink = document.querySelector('.subtab-nav-link[href="' + targetId + '"]');
                                    if (matchSubLink) {
                                        matchSubLink.classList.add('active');
                                        var catKey = matchSubLink.getAttribute('data-category');
                                        if (catKey) {
                                            document.querySelectorAll('.btn-category-pill').forEach(function(p) { p.classList.remove('active'); });
                                            var catBtn = document.querySelector('.btn-category-pill[data-category-target="' + catKey + '"]');
                                            if (catBtn) catBtn.classList.add('active');
                                            document.querySelectorAll('.subtab-group').forEach(function(g) { g.classList.add('d-none'); g.classList.remove('d-flex'); });
                                            var catGroup = document.getElementById('subtabs-' + catKey);
                                            if (catGroup) { catGroup.classList.remove('d-none'); catGroup.classList.add('d-flex'); }
                                        }
                                    }
                                }
                            }
                        }
                        try {
                            localStorage.setItem('personel_tab_layout_mode', mode);
                        } catch (e) {}
                        if (shouldScroll) {
                            setTimeout(function() { window.dispatchEvent(new Event('resize')); }, 80);
                        }
                    };

                    document.addEventListener('click', function(event) {
                        var toggleBtn = event.target.closest ? event.target.closest('#btnTogglePersonelSidebar') : null;
                        if (toggleBtn) {
                            event.preventDefault();
                            var collapsed = document.documentElement.classList.toggle('personel-sidebar-collapsed');
                            try {
                                localStorage.setItem('personel_sidebar_collapsed', collapsed ? '1' : '0');
                            } catch (e) {}
                            setTimeout(function() {
                                if (typeof adjustVisibleDataTables === 'function') adjustVisibleDataTables();
                                window.dispatchEvent(new Event('resize'));
                            }, 220);
                            return;
                        }

                        var option = event.target.closest ? event.target.closest('.tab-layout-switcher') : null;
                        if (!option) return;

                        event.preventDefault();
                        event.stopPropagation();

                        var dropdown = option.closest('.dropdown');
                        var dropdownButton = dropdown ? dropdown.querySelector('[data-bs-toggle="dropdown"]') : null;
                        window.applyTabLayout(option.getAttribute('data-mode'), true);

                        if (dropdownButton && window.bootstrap && bootstrap.Dropdown) {
                            var instance = bootstrap.Dropdown.getInstance(dropdownButton);
                            if (instance) instance.hide();
                        }
                    });

                    (function() {
                        try {
                            var savedMode = localStorage.getItem('personel_tab_layout_mode') || 'sidebar';
                            window.applyTabLayout(savedMode, false);
                            if (localStorage.getItem('personel_sidebar_collapsed') === '1') {
                                document.documentElement.classList.add('personel-sidebar-collapsed');
                            }
                        } catch(e) {}
                    })();
                </script>
                <style>
                    /* Dropdown, bir sonraki tab-content alanının üzerine taşar.
                       macOS temasında .card > * elemanlarının tamamı z-index: 1
                       aldığı için sonraki kardeş görünmez bir tıklama katmanı
                       oluşturuyordu. Navigasyonu ayrı ve üst bir katmana al. */
                    #personelTabNavigationWrapper {
                        position: relative !important;
                        z-index: 1080 !important;
                        overflow: visible !important;
                    }

                    #personelTabNavigationWrapper .personel-tab-layout-view,
                    #personelTabNavigationWrapper .dropdown,
                    #personelTabNavigationWrapper .tab-layout-dropdown-menu {
                        overflow: visible !important;
                    }

                    #personelTabNavigationWrapper .tab-layout-dropdown-menu.show,
                    #personelTabLayoutSidebar .tab-layout-dropdown-menu.show {
                        z-index: 1090 !important;
                        pointer-events: auto !important;
                    }

                    #personelTabContent {
                        position: relative;
                        z-index: 1;
                    }

                    #personelTabContent > .tab-pane,
                    #personelTabContent > form > .tab-pane {
                        display: none !important;
                    }

                    #personelTabContent > .tab-pane.active,
                    #personelTabContent > form > .tab-pane.active {
                        display: block !important;
                    }

                    #personelTabContent .dataTables_wrapper,
                    #personelTabContent table.dataTable {
                        width: 100% !important;
                    }

                    /* Modern Personel Category Pills */
                    .personel-category-pills .btn-category-pill {
                        background-color: #ffffff;
                        border: 1px solid #d9e3ef;
                        color: #495057;
                        border-radius: 30px;
                        padding: 5px 16px;
                        transition: all 0.2s ease;
                        cursor: pointer;
                        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.03);
                    }

                    .personel-category-pills .btn-category-pill:hover {
                        background-color: #f8f9fa;
                        border-color: #cbd5e1;
                        color: var(--bs-primary);
                    }

                    .personel-category-pills .btn-category-pill.active {
                        background-color: var(--bs-primary) !important;
                        border-color: var(--bs-primary) !important;
                        color: #ffffff !important;
                        box-shadow: 0 3px 10px rgba(var(--bs-primary-rgb), 0.28);
                    }

                    .personel-category-pills .btn-category-pill.active .category-badge {
                        background-color: #ffffff !important;
                        color: var(--bs-primary) !important;
                    }

                    .personel-subtabs-container {
                        background-color: #ffffff;
                        border: 1px solid #e2e8f0;
                    }

                    .subtab-nav-link {
                        color: #556070;
                        font-weight: 500;
                        font-size: 13px;
                        border-radius: 8px !important;
                        border: 1px solid transparent;
                        transition: all 0.15s ease;
                        white-space: nowrap;
                    }

                    .subtab-nav-link:hover {
                        color: var(--bs-primary);
                        background-color: #f1f5f9;
                    }

                    .subtab-nav-link.active {
                        color: var(--bs-primary) !important;
                        background-color: rgba(var(--bs-primary-rgb), 0.1) !important;
                        border-color: rgba(var(--bs-primary-rgb), 0.25) !important;
                        font-weight: 600 !important;
                    }

                    /* Button Tab Settings */
                    .btn-tab-settings {
                        background-color: #ffffff;
                        border: 1px solid #d9e3ef;
                        color: #495057;
                        transition: all 0.2s ease;
                        cursor: pointer;
                    }

                    .btn-tab-settings::after {
                        display: none !important;
                    }

                    .btn-tab-settings:hover,
                    .btn-tab-settings:focus,
                    .btn-tab-settings[aria-expanded="true"] {
                        background-color: #f8f9fa;
                        border-color: #cbd5e1;
                        color: var(--bs-primary);
                    }

                    /* Tab Layout Dropdown UX */
                    .tab-layout-dropdown-menu {
                        box-shadow: 0 10px 30px rgba(0,0,0,0.15) !important;
                    }

                    .tab-layout-opt {
                        cursor: pointer !important;
                        transition: all 0.15s ease !important;
                        border-radius: 6px !important;
                        margin: 2px 6px !important;
                        width: calc(100% - 12px) !important;
                    }

                    .tab-layout-opt:hover {
                        background-color: rgba(var(--bs-primary-rgb), 0.08) !important;
                        color: var(--bs-primary) !important;
                    }

                    .tab-layout-opt.is-selected {
                        background-color: rgba(var(--bs-primary-rgb), 0.12) !important;
                        color: var(--bs-primary) !important;
                        font-weight: 600 !important;
                    }

                    /* Tek onay işaretini doğrudan aktif seçenek üretir. Böylece
                       ikon kütüphanesinin display kuralları ikinci bir işareti
                       görünür hale getiremez. */
                    .tab-layout-opt.is-selected::after {
                        content: "\2713";
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        margin-left: auto;
                        color: var(--bs-primary);
                        font-size: 18px;
                        font-weight: 700;
                        line-height: 1;
                    }

                    html[data-bs-theme="dark"] .tab-layout-opt.is-selected {
                        background-color: rgba(var(--bs-primary-rgb), 0.25) !important;
                        color: #ffffff !important;
                    }

                    /* Scrollbar Gizleme */
                    #singleRowTabs,
                    .no-scrollbar {
                        -ms-overflow-style: none !important;
                        scrollbar-width: none !important;
                    }

                    #singleRowTabs::-webkit-scrollbar,
                    .no-scrollbar::-webkit-scrollbar {
                        display: none !important;
                        width: 0 !important;
                        height: 0 !important;
                        background: transparent !important;
                    }

                    /* Single Row Tabs */
                    .single-tab-link {
                        color: #556070;
                        font-weight: 500;
                        font-size: 13px;
                        border-radius: 8px !important;
                        border: 1px solid transparent;
                        transition: all 0.15s ease;
                        white-space: nowrap;
                    }

                    .single-tab-link:hover:not(.active) {
                        color: var(--bs-primary);
                        background-color: #f1f5f9;
                    }

                    .single-tab-link.active {
                        background-color: var(--bs-primary) !important;
                        color: #ffffff !important;
                        font-weight: 600 !important;
                        box-shadow: 0 3px 10px rgba(var(--bs-primary-rgb), 0.28);
                    }

                    .tab-nav-container {
                        background: #ffffff;
                    }

                    .tab-scroll-btn {
                        background: #ffffff;
                        color: #495057;
                    }

                    /* Dark Mode Overrides */
                    html[data-bs-theme="dark"] .personel-category-pills .btn-category-pill {
                        background-color: var(--dark-ui-surface, #25282d);
                        border-color: var(--dark-ui-border, rgba(255,255,255,.10));
                        color: #a6b0cf;
                    }

                    html[data-bs-theme="dark"] .personel-category-pills .btn-category-pill:hover {
                        background-color: var(--dark-ui-border, rgba(255,255,255,.10));
                        color: #ffffff;
                    }

                    html[data-bs-theme="dark"] .personel-category-pills .btn-category-pill.active {
                        background-color: var(--bs-primary) !important;
                        border-color: var(--bs-primary) !important;
                        color: #ffffff !important;
                    }

                    html[data-bs-theme="dark"] .personel-subtabs-container {
                        background-color: var(--dark-ui-surface, #25282d) !important;
                        border-color: var(--dark-ui-border, rgba(255,255,255,.10)) !important;
                    }

                    html[data-bs-theme="dark"] .subtab-nav-link {
                        color: #9299af;
                    }

                    html[data-bs-theme="dark"] .subtab-nav-link:hover {
                        background-color: rgba(255, 255, 255, 0.05);
                        color: #ffffff;
                    }

                    html[data-bs-theme="dark"] .subtab-nav-link.active {
                        background-color: rgba(var(--bs-primary-rgb), 0.2) !important;
                        border-color: rgba(var(--bs-primary-rgb), 0.4) !important;
                        color: #ffffff !important;
                    }

                    html[data-bs-theme="dark"] .btn-tab-settings {
                        background-color: var(--dark-ui-surface, #25282d);
                        border-color: var(--dark-ui-border, rgba(255,255,255,.10));
                        color: #a6b0cf;
                    }

                    html[data-bs-theme="dark"] .btn-tab-settings:hover,
                    html[data-bs-theme="dark"] .btn-tab-settings:focus,
                    html[data-bs-theme="dark"] .btn-tab-settings[aria-expanded="true"] {
                        background-color: var(--dark-ui-border, rgba(255,255,255,.10));
                        color: #ffffff;
                    }

                    html[data-bs-theme="dark"] .tab-nav-container {
                        background: var(--dark-ui-surface, #25282d) !important;
                        border-color: var(--dark-ui-border, rgba(255,255,255,.10)) !important;
                    }

                    html[data-bs-theme="dark"] .tab-scroll-btn {
                        background: var(--dark-ui-surface, #25282d) !important;
                        border-color: var(--dark-ui-border, rgba(255,255,255,.10)) !important;
                        color: #ffffff !important;
                    }

                    html[data-bs-theme="dark"] .single-tab-link {
                        color: #9299af;
                    }

                    html[data-bs-theme="dark"] .single-tab-link:hover:not(.active) {
                        background-color: rgba(255, 255, 255, 0.05);
                        color: #ffffff;
                    }

                    html[data-bs-theme="dark"] .single-tab-link.active {
                        background-color: var(--bs-primary) !important;
                        color: #ffffff !important;
                    }

                    /* macOS Dark Theme Special Overrides (data-theme-preset="macos-dark") */
                    html[data-theme-preset*="macos"] .tab-layout-dropdown-menu,
                    html[data-theme-preset="macos-dark"] .tab-layout-dropdown-menu,
                    html[data-theme-preset="macos-dark"] body .tab-layout-dropdown-menu {
                        background-color: #1e2029 !important;
                        background: #1e2029 !important;
                        opacity: 1 !important;
                        backdrop-filter: blur(25px) saturate(180%) !important;
                        -webkit-backdrop-filter: blur(25px) saturate(180%) !important;
                        border: 1px solid rgba(255, 255, 255, 0.15) !important;
                        box-shadow: 0 16px 45px rgba(0, 0, 0, 0.75) !important;
                        z-index: 99999 !important;
                    }

                    html[data-theme-preset*="macos"] .tab-layout-dropdown-menu .dropdown-header,
                    html[data-theme-preset="macos-dark"] .tab-layout-dropdown-menu .dropdown-header {
                        color: rgba(200, 205, 218, 0.6) !important;
                    }

                    html[data-theme-preset*="macos"] .tab-layout-opt,
                    html[data-theme-preset="macos-dark"] .tab-layout-opt {
                        color: rgba(235, 238, 245, 0.9) !important;
                        background: transparent !important;
                        border: 1px solid transparent !important;
                        position: relative !important;
                        z-index: 1 !important;
                        pointer-events: auto !important;
                        cursor: pointer !important;
                    }

                    html[data-theme-preset*="macos"] body .tab-layout-dropdown-menu .tab-layout-opt:hover,
                    html[data-theme-preset*="macos"] body .tab-layout-dropdown-menu .tab-layout-opt:focus-visible,
                    html[data-theme-preset="macos-dark"] body .tab-layout-dropdown-menu .tab-layout-opt:hover,
                    html[data-theme-preset="macos-dark"] body .tab-layout-dropdown-menu .tab-layout-opt:focus-visible {
                        background: rgba(255, 255, 255, 0.14) !important;
                        color: #ffffff !important;
                        border-color: rgba(255, 255, 255, 0.18) !important;
                        outline: none !important;
                    }

                    /* İkon/metin fare olayını üstlenmesin; tıklama doğrudan
                       düzen seçeneği butonuna ulaşsın. */
                    html[data-theme-preset*="macos"] .tab-layout-opt > *,
                    html[data-theme-preset="macos-dark"] .tab-layout-opt > * {
                        pointer-events: none !important;
                    }

                    html[data-theme-preset*="macos"] .tab-layout-opt.is-selected,
                    html[data-theme-preset="macos-dark"] .tab-layout-opt.is-selected {
                        background: rgba(10, 132, 255, 0.25) !important;
                        color: #60a5fa !important;
                        border-color: rgba(10, 132, 255, 0.45) !important;
                        font-weight: 600 !important;
                    }

                    html[data-theme-preset*="macos"] body .tab-layout-dropdown-menu .tab-layout-opt.is-selected:hover,
                    html[data-theme-preset="macos-dark"] body .tab-layout-dropdown-menu .tab-layout-opt.is-selected:hover {
                        background: rgba(10, 132, 255, 0.38) !important;
                        border-color: rgba(96, 165, 250, 0.7) !important;
                    }

                    html[data-theme-preset*="macos"] .personel-category-pills .btn-category-pill,
                    html[data-theme-preset="macos-dark"] .personel-category-pills .btn-category-pill {
                        background-color: var(--mac-surface, #212227) !important;
                        border-color: var(--mac-line, rgba(255, 255, 255, 0.12)) !important;
                        color: rgba(235, 238, 245, 0.85) !important;
                    }

                    html[data-theme-preset*="macos"] .personel-category-pills .btn-category-pill:hover,
                    html[data-theme-preset="macos-dark"] .personel-category-pills .btn-category-pill:hover {
                        background-color: rgba(48, 50, 60, 0.9) !important;
                        color: #ffffff !important;
                    }

                    html[data-theme-preset*="macos"] .personel-category-pills .btn-category-pill.active,
                    html[data-theme-preset="macos-dark"] .personel-category-pills .btn-category-pill.active {
                        background-color: var(--bs-primary, #0a84ff) !important;
                        border-color: var(--bs-primary, #0a84ff) !important;
                        color: #ffffff !important;
                    }

                    html[data-theme-preset*="macos"] .personel-subtabs-container,
                    html[data-theme-preset="macos-dark"] .personel-subtabs-container,
                    html[data-theme-preset*="macos"] .tab-nav-container,
                    html[data-theme-preset="macos-dark"] .tab-nav-container {
                        background-color: var(--mac-surface, #1e2029) !important;
                        border-color: var(--mac-line, rgba(255, 255, 255, 0.12)) !important;
                    }

                    html[data-theme-preset*="macos"] .btn-tab-settings,
                    html[data-theme-preset="macos-dark"] .btn-tab-settings,
                    html[data-theme-preset*="macos"] .tab-scroll-btn,
                    html[data-theme-preset="macos-dark"] .tab-scroll-btn {
                        background-color: var(--mac-surface, #252834) !important;
                        border-color: var(--mac-line, rgba(255, 255, 255, 0.15)) !important;
                        color: rgba(235, 238, 245, 0.9) !important;
                    }

                    html[data-theme-preset*="macos"] .subtab-nav-link,
                    html[data-theme-preset="macos-dark"] .subtab-nav-link,
                    html[data-theme-preset*="macos"] .single-tab-link,
                    html[data-theme-preset="macos-dark"] .single-tab-link {
                        color: rgba(235, 238, 245, 0.72) !important;
                    }

                    html[data-theme-preset*="macos"] .subtab-nav-link:hover,
                    html[data-theme-preset="macos-dark"] .subtab-nav-link:hover,
                    html[data-theme-preset*="macos"] .single-tab-link:hover:not(.active),
                    html[data-theme-preset="macos-dark"] .single-tab-link:hover:not(.active) {
                        background-color: rgba(255, 255, 255, 0.08) !important;
                        color: #ffffff !important;
                    }

                    html[data-theme-preset*="macos"] .subtab-nav-link.active,
                    html[data-theme-preset="macos-dark"] .subtab-nav-link.active {
                        background-color: rgba(10, 132, 255, 0.25) !important;
                        border-color: rgba(10, 132, 255, 0.45) !important;
                        color: #60a5fa !important;
                    }

                    html[data-theme-preset*="macos"] .single-tab-link.active,
                    html[data-theme-preset="macos-dark"] .single-tab-link.active {
                        background-color: var(--bs-primary, #0a84ff) !important;
                        color: #ffffff !important;
                    }

                    @media (max-width: 768px) {
                        .mobile-action-buttons {
                            position: fixed;
                            bottom: 20px;
                            left: 0;
                            right: 0;
                            z-index: 9999;
                            display: flex !important;
                            flex-direction: row !important;
                            justify-content: center !important;
                            align-items: center !important;
                            gap: 8px !important;
                            width: 100% !important;
                            padding: 0 15px;
                        }

                        .mobile-action-buttons .btn {
                            width: 40px !important;
                            height: 40px !important;
                            border-radius: 12px !important;
                            display: flex !important;
                            align-items: center;
                            justify-content: center;
                            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1) !important;
                            padding: 0 !important;
                        }

                        #saveButton {
                            width: auto !important;
                            min-width: 90px !important;
                            padding: 0 15px !important;
                        }

                        #saveButton span {
                            display: inline-block !important;
                            margin-left: 5px;
                            font-size: 13px;
                        }

                        .mobile-tabs-dropdown {
                            border-radius: 14px !important;
                            border: none !important;
                            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15) !important;
                            padding: 8px !important;
                            min-width: 220px !important;
                            margin-bottom: 10px !important;
                        }

                        .mobile-tabs-dropdown .dropdown-item {
                            display: flex !important;
                            align-items: center;
                            justify-content: flex-start;
                            padding: 8px 14px !important;
                            border-radius: 8px !important;
                            font-size: 13px;
                            font-weight: 500;
                            color: #495057;
                            transition: all 0.2s ease;
                        }

                        .mobile-tabs-dropdown .dropdown-item i {
                            font-size: 16px;
                            width: 20px;
                        }

                        .mobile-tabs-dropdown .dropdown-item.active {
                            background: var(--bs-primary) !important;
                            color: #ffffff !important;
                        }

                        .personel-select-container {
                            margin-bottom: 10px;
                            width: 100%;
                        }

                        .card-header .col-md-5 {
                            padding-top: 5px;
                        }
                    }

                    /* Global Feather Icon Fix */
                    #personelTabContent svg.feather,
                    #personelTabContent [data-feather] {
                        width: 18px !important;
                        height: 18px !important;
                        stroke: currentColor;
                        stroke-width: 2;
                        stroke-linecap: round;
                        stroke-linejoin: round;
                        fill: none;
                        display: inline-block;
                        vertical-align: middle;
                    }

                    .invalid-feedback {
                        display: block !important;
                        width: 100%;
                        margin-top: 0.25rem;
                        font-size: 80%;
                        color: #f46a6a;
                    }

                    /* Sol Menü (Sidebar) Sekme Görünümü */
                    @media (min-width: 768px) {
                        html.personel-tabs-sidebar-mode #personelTopHeader,
                        html.personel-tabs-sidebar-mode #personelTabNavigationWrapper,
                        #personelTabNavigationWrapper.personel-nav-hidden-desktop {
                            display: none !important;
                        }

                        html.personel-tabs-sidebar-mode #personelMainCard {
                            margin-bottom: 0 !important;
                            overflow: hidden;
                        }

                        html.personel-tabs-sidebar-mode #personelWorkspaceShell,
                        #personelWorkspaceShell.is-sidebar-mode {
                            display: flex;
                            align-items: stretch;
                            height: calc(100vh - 102px);
                            min-height: 540px;
                            overflow: hidden;
                        }

                        html.personel-tabs-sidebar-mode #personelTabLayoutSidebar,
                        #personelWorkspaceShell.is-sidebar-mode #personelTabLayoutSidebar {
                            display: flex !important;
                            flex-direction: column;
                            width: 280px;
                            height: 100%;
                            flex-shrink: 0;
                            background-color: #f8fafc;
                            border-right: 1px solid #e2e8f0;
                            padding: 0;
                            overflow: hidden;
                        }

                        html.personel-tabs-sidebar-mode #personelTabContent,
                        #personelWorkspaceShell.is-sidebar-mode #personelTabContent {
                            flex: 1 1 auto;
                            min-width: 0;
                            height: 100%;
                            overflow-y: auto;
                            padding: 16px 20px 20px 20px !important;
                        }
                    }

                    .personel-sidebar-name-btn {
                        background: transparent;
                        border: 1px solid transparent;
                        border-radius: 7px;
                        padding: 2px 6px;
                        margin: -2px -6px 2px -6px;
                        text-align: left;
                        width: calc(100% + 12px);
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 4px;
                        transition: background-color 0.15s ease, border-color 0.15s ease;
                    }

                    .personel-sidebar-name-btn:hover,
                    .personel-sidebar-name-btn[aria-expanded="true"] {
                        background-color: rgba(var(--bs-primary-rgb), 0.08);
                        border-color: rgba(var(--bs-primary-rgb), 0.2);
                    }

                    .personel-sidebar-picker-menu {
                        width: 246px;
                        max-height: 320px;
                        overflow: hidden;
                        border-radius: 10px;
                        z-index: 1095 !important;
                    }

                    .personel-sidebar-picker-menu.show {
                        display: flex !important;
                        flex-direction: column;
                    }

                    .personel-sidebar-picker-list {
                        overflow-y: auto;
                        max-height: 245px;
                    }

                    .personel-sidebar-picker-item.active {
                        background-color: rgba(var(--bs-primary-rgb), 0.12) !important;
                        color: var(--bs-primary) !important;
                        font-weight: 600;
                    }

                    .personel-sidebar-profile {
                        flex-shrink: 0;
                        padding: 14px 12px 12px 12px;
                        border-bottom: 1px solid #e2e8f0;
                    }

                    .personel-sidebar-actions {
                        display: flex;
                        align-items: center;
                        gap: 6px;
                        margin-top: 10px;
                    }

                    .personel-sidebar-actions .btn {
                        flex: 1 1 0;
                        font-size: 11.5px;
                        padding: 5px 8px;
                        border-radius: 7px;
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        gap: 4px;
                        white-space: nowrap;
                    }

                    .personel-sidebar-header {
                        flex-shrink: 0;
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        padding: 9px 12px;
                        margin-bottom: 0;
                        border-bottom: 1px solid #e2e8f0;
                    }

                    .personel-sidebar-title {
                        font-size: 11px;
                        font-weight: 700;
                        text-transform: uppercase;
                        letter-spacing: 0.06em;
                        color: #64748b;
                    }

                    .personel-sidebar-scroll {
                        flex: 1 1 auto;
                        min-height: 0;
                        display: flex;
                        flex-direction: column;
                        gap: 14px;
                        padding: 12px;
                        overflow-y: auto;
                    }

                    .personel-sidebar-cat-title {
                        font-size: 11px;
                        font-weight: 700;
                        text-transform: uppercase;
                        letter-spacing: 0.05em;
                        color: #94a3b8;
                        padding: 0 10px;
                        margin-bottom: 6px;
                        display: flex;
                        align-items: center;
                        gap: 6px;
                    }

                    .personel-sidebar-nav {
                        display: flex;
                        flex-direction: column;
                        gap: 3px;
                    }

                    .sidebar-tab-link {
                        display: flex;
                        align-items: center;
                        gap: 10px;
                        padding: 7px 11px 7px 22px;
                        border-radius: 8px;
                        font-size: 13px;
                        font-weight: 500;
                        color: #475569;
                        text-decoration: none;
                        border: 1px solid transparent;
                        transition: all 0.15s ease;
                        position: relative;
                    }

                    .sidebar-tab-link i {
                        font-size: 16px;
                        color: #64748b;
                        transition: color 0.15s ease;
                        flex-shrink: 0;
                    }

                    .sidebar-tab-link:hover {
                        background-color: #eef2f7;
                        color: var(--bs-primary);
                    }

                    .sidebar-tab-link:hover i {
                        color: var(--bs-primary);
                    }

                    #personelTabLayoutSidebar .sidebar-tab-link.active {
                        background-color: rgba(var(--bs-primary-rgb), 0.12) !important;
                        border-color: rgba(var(--bs-primary-rgb), 0.28) !important;
                        color: var(--bs-primary) !important;
                        font-weight: 600 !important;
                    }

                    #personelTabLayoutSidebar .sidebar-tab-link.active *,
                    #personelTabLayoutSidebar .sidebar-tab-link.active i,
                    #personelTabLayoutSidebar .sidebar-tab-link.active span {
                        color: var(--bs-primary) !important;
                    }

                    html[data-theme-preset="macos-light"] #personelTabLayoutSidebar .sidebar-tab-link.active {
                        background: rgba(var(--bs-primary-rgb), 0.12) !important;
                        color: var(--bs-primary) !important;
                    }

                    html[data-theme-preset="macos-light"] #personelTabLayoutSidebar .sidebar-tab-link.active *,
                    html[data-theme-preset="macos-light"] #personelTabLayoutSidebar .sidebar-tab-link.active i,
                    html[data-theme-preset="macos-light"] #personelTabLayoutSidebar .sidebar-tab-link.active span {
                        color: var(--bs-primary) !important;
                    }

                    .sidebar-tab-link.active::before {
                        content: "";
                        position: absolute;
                        left: -12px;
                        top: 7px;
                        bottom: 7px;
                        width: 3px;
                        border-radius: 0 3px 3px 0;
                        background-color: var(--bs-primary);
                    }

                    /* Dark & macOS Dark Mode Overrides for Sidebar Tabs */
                    html[data-bs-theme="dark"] #personelWorkspaceShell.is-sidebar-mode #personelTabLayoutSidebar,
                    html[data-bs-theme="dark"].personel-tabs-sidebar-mode #personelTabLayoutSidebar {
                        background-color: var(--dark-ui-surface, #25282d);
                        border-right-color: var(--dark-ui-border, rgba(255,255,255,.10));
                    }

                    html[data-bs-theme="dark"] .personel-sidebar-profile,
                    html[data-bs-theme="dark"] .personel-sidebar-header {
                        border-bottom-color: var(--dark-ui-border, rgba(255,255,255,.10));
                    }

                    html[data-bs-theme="dark"] .personel-sidebar-title,
                    html[data-bs-theme="dark"] .personel-sidebar-cat-title {
                        color: #8c96b2;
                    }

                    html[data-bs-theme="dark"] .sidebar-tab-link {
                        color: #a6b0cf;
                    }

                    html[data-bs-theme="dark"] .sidebar-tab-link i {
                        color: #8c96b2;
                    }

                    html[data-bs-theme="dark"] .sidebar-tab-link:hover {
                        background-color: rgba(255, 255, 255, 0.06);
                        color: #ffffff;
                    }

                    html[data-bs-theme="dark"] .sidebar-tab-link:hover i {
                        color: #ffffff;
                    }

                    html[data-bs-theme="dark"] #personelTabLayoutSidebar .sidebar-tab-link.active {
                        background-color: rgba(var(--bs-primary-rgb), 0.2) !important;
                        border-color: rgba(var(--bs-primary-rgb), 0.4) !important;
                        color: #ffffff !important;
                    }

                    html[data-bs-theme="dark"] #personelTabLayoutSidebar .sidebar-tab-link.active *,
                    html[data-bs-theme="dark"] #personelTabLayoutSidebar .sidebar-tab-link.active i,
                    html[data-bs-theme="dark"] #personelTabLayoutSidebar .sidebar-tab-link.active span {
                        color: #ffffff !important;
                    }

                    /* Sidebar Daraltılmış (Collapsed) Görünüm */
                    @media (min-width: 768px) {
                        #personelTabLayoutSidebar {
                            transition: width 0.2s ease, padding 0.2s ease;
                        }

                        html.personel-sidebar-collapsed.personel-tabs-sidebar-mode #personelTabLayoutSidebar,
                        html.personel-sidebar-collapsed #personelWorkspaceShell.is-sidebar-mode #personelTabLayoutSidebar {
                            width: 68px !important;
                            padding: 0 !important;
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-profile {
                            padding: 10px 8px !important;
                            display: flex;
                            justify-content: center;
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-profile-meta,
                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-select-wrap,
                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-actions,
                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-title,
                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-settings-wrap,
                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-cat-title,
                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .sidebar-tab-link span {
                            display: none !important;
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-scroll {
                            padding: 10px 8px !important;
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-header {
                            justify-content: center;
                            padding: 9px 0;
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-group + .personel-sidebar-group {
                            border-top: 1px solid #e2e8f0;
                            padding-top: 10px;
                        }

                        html[data-bs-theme="dark"].personel-sidebar-collapsed #personelTabLayoutSidebar .personel-sidebar-group + .personel-sidebar-group {
                            border-top-color: var(--dark-ui-border, rgba(255,255,255,.10));
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .sidebar-tab-link {
                            justify-content: center;
                            padding: 9px !important;
                        }

                        html.personel-sidebar-collapsed #personelTabLayoutSidebar .sidebar-tab-link.active::before {
                            left: -8px;
                        }

                        html.personel-sidebar-collapsed #btnTogglePersonelSidebar i {
                            transform: rotate(180deg);
                        }
                    }

                    #btnTogglePersonelSidebar i {
                        transition: transform 0.2s ease;
                    }
                </style>
                <div class="personel-workspace-shell" id="personelWorkspaceShell">
                    <!-- 3. SOL MENÜ GÖRÜNÜMÜ (Sidebar Layout - Desktop Only) -->
                    <aside id="personelTabLayoutSidebar" class="personel-tab-sidebar d-none" aria-label="Personel Bölümleri">
                        <div class="personel-sidebar-profile">
                            <div class="d-flex align-items-center gap-2">
                                <div class="position-relative flex-shrink-0" style="width: 48px; height: 48px;">
                                    <img id="personelImageSidebar"
                                        src="<?php echo $resimYoluAdmin; ?>"
                                        alt="" class="img-thumbnail rounded-3 shadow-sm"
                                        style="width: 48px; height: 48px; object-fit: cover; cursor: zoom-in;"
                                        onclick="window.open(this.src, '_blank')">
                                    <button type="button" class="btn btn-sm btn-primary position-absolute bottom-0 end-0 rounded-circle shadow-sm"
                                        id="changePhotoButtonSidebar" style="width: 20px; height: 20px; padding: 0; display: flex; align-items: center; justify-content: center; transform: translate(15%, 15%);" title="Fotoğraf Değiştir">
                                        <i class="bx bx-camera font-size-11"></i>
                                    </button>
                                </div>
                                <div class="personel-sidebar-profile-meta min-w-0 flex-grow-1">
                                    <?php if ($id > 0): ?>
                                        <div class="dropdown">
                                            <button type="button" class="personel-sidebar-name-btn" id="sidebarPersonelPickerBtn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="Personel Değiştir">
                                                <span class="font-size-13 fw-bold text-dark text-truncate"><?php echo htmlspecialchars($adi_soyadi_ekipno ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                                                <i class="bx bx-chevron-down font-size-16 text-muted flex-shrink-0"></i>
                                            </button>
                                            <div class="dropdown-menu personel-sidebar-picker-menu shadow-lg border-0 p-2" aria-labelledby="sidebarPersonelPickerBtn">
                                                <div class="mb-2">
                                                    <input type="text" class="form-control form-control-sm" id="sidebarPersonelSearch" placeholder="Personel ara..." autocomplete="off">
                                                </div>
                                                <div class="personel-sidebar-picker-list no-scrollbar">
                                                    <?php foreach ($allPersonel as $pItem): ?>
                                                        <a href="javascript:void(0);"
                                                           class="dropdown-item rounded-2 py-1 px-2 font-size-12 text-truncate personel-sidebar-picker-item <?php echo ($pItem->id === $selectedOption) ? 'active' : ''; ?>"
                                                           data-id="<?php echo htmlspecialchars($pItem->id, ENT_QUOTES, 'UTF-8'); ?>"
                                                           data-name="<?php echo htmlspecialchars(mb_strtolower($pItem->adi_soyadi ?? '', 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>">
                                                            <?php echo htmlspecialchars($pItem->adi_soyadi ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <h6 class="font-size-13 fw-bold mb-0 text-truncate">
                                            <?php echo htmlspecialchars($adi_soyadi_ekipno ?? '', ENT_QUOTES, 'UTF-8'); ?>
                                        </h6>
                                    <?php endif; ?>
                                    <div class="text-muted font-size-11 text-truncate">
                                        <?php echo $personel->gorev ?? 'Görev Tanımsız'; ?> - <?php echo $personel->departman ?? 'Departman Tanımsız'; ?>
                                    </div>
                                    <div class="text-muted font-size-11 text-truncate">
                                        Ekip: <span class="fw-semibold"><?php echo $personel->ekip_adi ?? '---'; ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="personel-sidebar-actions">
                                <a href="index?p=personel/list" class="btn btn-outline-secondary" title="Listeye Dön">
                                    <i class="mdi mdi-arrow-left-circle font-size-14"></i>
                                    <span>Liste</span>
                                </a>
                                <?php if ($canEditPersonel): ?>
                                    <a href="index?p=personel/manage" class="btn btn-soft-success" title="Yeni Personel">
                                        <i class="mdi mdi-plus-circle font-size-14"></i>
                                        <span>Yeni</span>
                                    </a>
                                    <button type="button" id="sidebarSaveButton" class="btn btn-primary fw-semibold" title="Kaydet">
                                        <i class="mdi mdi-content-save-outline font-size-14"></i>
                                        <span>Kaydet</span>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="personel-sidebar-header">
                            <span class="personel-sidebar-title">Bölümler</span>
                            <div class="d-flex align-items-center gap-1">
                                <button class="btn btn-sm btn-tab-settings d-inline-flex align-items-center justify-content-center shadow-sm" type="button" id="btnTogglePersonelSidebar" title="Menüyü Daralt / Genişlet" aria-label="Menüyü Daralt / Genişlet" style="height: 30px; width: 30px; border-radius: 7px; padding: 0;">
                                    <i class="bx bx-chevrons-left font-size-17"></i>
                                </button>
                                <div class="dropdown personel-sidebar-settings-wrap">
                                <button class="btn btn-sm btn-tab-settings d-inline-flex align-items-center justify-content-center shadow-sm" type="button" id="tabLayoutDropdownSidebar" data-bs-toggle="dropdown" aria-expanded="false" title="Sekme Düzeni Ayarları" style="height: 30px; width: 30px; border-radius: 7px; padding: 0;">
                                    <i class="bx bx-cog font-size-16"></i>
                                </button>
                                <div class="dropdown-menu dropdown-menu-end tab-layout-dropdown-menu shadow-lg border-0 py-2" aria-labelledby="tabLayoutDropdownSidebar" style="min-width: 190px; border-radius: 10px; z-index: 1060;">
                                    <h6 class="dropdown-header text-uppercase font-size-11 fw-bold text-muted px-3 py-1 mb-1">
                                        Sekme Düzeni
                                    </h6>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt" data-mode="grouped">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-layer font-size-16 text-primary"></i>
                                            <span>Gruplu</span>
                                        </span>
                                    </button>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt" data-mode="single">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-list-ul font-size-16 text-primary"></i>
                                            <span>Tek Sıra</span>
                                        </span>
                                    </button>
                                    <button type="button" class="dropdown-item d-flex align-items-center justify-content-between px-3 py-2 tab-layout-switcher tab-layout-opt is-selected" data-mode="sidebar">
                                        <span class="d-flex align-items-center gap-2 font-size-13">
                                            <i class="bx bx-sidebar font-size-16 text-primary"></i>
                                            <span>Sol Menü</span>
                                        </span>
                                    </button>
                                </div>
                            </div>
                            </div>
                        </div>
                        <div class="personel-sidebar-scroll no-scrollbar" id="sidebarTabsNav" role="tablist">
                            <?php foreach ($tabCategories as $catKey => $cat): ?>
                                <div class="personel-sidebar-group">
                                    <div class="personel-sidebar-cat-title">
                                        <i class="<?php echo $cat['icon']; ?> font-size-13"></i>
                                        <span><?php echo $cat['title']; ?></span>
                                    </div>
                                    <div class="personel-sidebar-nav">
                                        <?php foreach ($cat['tabs'] as $tabKey => $tab):
                                            $isActive = ($activeTab === $tabKey);
                                        ?>
                                            <a class="nav-link sidebar-tab-link <?php echo $isActive ? 'active' : ''; ?>"
                                               data-bs-toggle="tab"
                                               href="#<?php echo $tabKey; ?>"
                                               role="tab"
                                               title="<?php echo htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8'); ?>"
                                               data-category="<?php echo $catKey; ?>">
                                                <i class="<?php echo $tab['icon']; ?>"></i>
                                                <span class="text-truncate"><?php echo $tab['label']; ?></span>
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </aside>

                <div class="tab-content p-3 text-muted" id="personelTabContent">
                    <form id="personelForm" enctype="multipart/form-data">
                        <input type="hidden" name="personel_id" id="personel_id"
                            value="<?php echo $personel->id ?? ''; ?>">
                        <!-- Tab panes -->
                        <div class="tab-pane <?php echo $activeTab === 'home' ? 'active show' : ''; ?>" id="home"
                            role="tabpanel">
                            <?php include_once "icerik/genel_bilgiler.php"; ?>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'calisma' ? 'active show' : ''; ?>" id="calisma"
                            role="tabpanel">
                            <?php include_once "icerik/calisma_bilgileri.php"; ?>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'finansal' ? 'active show' : ''; ?>"
                            id="finansal" role="tabpanel">
                            <?php include_once "icerik/finansal_bilgiler.php"; ?>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'diger' ? 'active show' : ''; ?>" id="diger"
                            role="tabpanel">
                            <?php include_once "icerik/diger_bilgiler.php"; ?>
                        </div>
                    </form>
                    <?php include_once "icerik/modals/ekip_gecmisi.php"; ?>
                    <?php include_once "icerik/modals/gorev_gecmisi.php"; ?>
                    <?php include_once "icerik/modals/calisma_gecmisi.php"; ?>
                    <?php include_once "icerik/modals/calisma_bilgileri_bilgi.php"; ?>
                    <?php include_once "icerik/modals/ozel_is_turu_ucreti.php"; ?>
                    <?php include_once "icerik/modals/karsilama_mesaji.php"; ?>
                    <!-- Dinamik yüklenen tab'lar (izinler, zimmetler vb.) form dışında kalmalı, iç içe form sorunu yaşanmaması için -->
                    <?php if ($id > 0): ?>
                        <div class="tab-pane <?php echo $activeTab === 'izinler' ? 'active show' : ''; ?>" id="izinler"
                            role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=izinler&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'zimmetler' ? 'active show' : ''; ?>" id="zimmetler"
                            role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=zimmetler&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'kesintiler' ? 'active show' : ''; ?>"
                            id="kesintiler" role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=kesintiler&id=<?php echo $id; ?>&filter_mode=<?= $_SESSION['filter_kesinti_mode'] ?? 'donem' ?>&filter_kesinti_baslangic=<?= $_SESSION['filter_kesinti_baslangic'] ?? '' ?>&filter_kesinti_bitis=<?= $_SESSION['filter_kesinti_bitis'] ?? '' ?><?= !empty($_SESSION['filter_kesinti_donem']) ? '&filter_kesinti_donem=' . $_SESSION['filter_kesinti_donem'] : '' ?>&filter_kesinti_ay_yil=<?= $_SESSION['filter_kesinti_ay_yil'] ?? date('Y-m') ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'ek_odemeler' ? 'active show' : ''; ?>"
                            id="ek_odemeler" role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=ek_odemeler&id=<?php echo $id; ?>&filter_mode=<?= $_SESSION['filter_ek_mode'] ?? 'donem' ?>&filter_ek_baslangic=<?= $_SESSION['filter_ek_baslangic'] ?? '' ?>&filter_ek_bitis=<?= $_SESSION['filter_ek_bitis'] ?? '' ?><?= !empty($_SESSION['filter_ek_donem']) ? '&filter_ek_donem=' . $_SESSION['filter_ek_donem'] : '' ?>&filter_ek_ay_yil=<?= $_SESSION['filter_ek_ay_yil'] ?? date('Y-m') ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'icralar' ? 'active show' : ''; ?>" id="icralar"
                            role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=icralar&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'vergi_matrahlari' ? 'active show' : ''; ?>"
                            id="vergi_matrahlari" role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=vergi_matrahlari&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>

                        <div class="tab-pane <?php echo $activeTab === 'finansal_islemler' ? 'active show' : ''; ?>"
                            id="finansal_islemler" role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=finansal_islemler&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'evraklar' ? 'active show' : ''; ?>" id="evraklar"
                            role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=evraklar&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>

                        <div class="tab-pane <?php echo $activeTab === 'tutanaklar' ? 'active show' : ''; ?>" id="tutanaklar"
                            role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=tutanaklar&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>

                        <div class="tab-pane <?php echo $activeTab === 'puantaj' ? 'active show' : ''; ?>" id="puantaj"
                            role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=puantaj&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                        <div class="tab-pane <?php echo $activeTab === 'giris_loglari' ? 'active show' : ''; ?>"
                            id="giris_loglari" role="tabpanel" data-loaded="false"
                            data-url="views/personel/get-tab-content.php?tab=giris_loglari&id=<?php echo $id; ?>">
                            <div class="text-center p-5">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Yükleniyor...</span>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                </div><!-- /#personelWorkspaceShell -->

            </div><!-- end card-body -->

            <div class="card-footer">

            </div>
        </div>
    </div>
</div>

<script>
    function loadTabContent(targetPane, callback) {
        if (targetPane && targetPane.hasAttribute('data-url') && targetPane.getAttribute('data-loaded') === 'false') {
            var url = targetPane.getAttribute('data-url');
            $(targetPane).html('<div class="text-center p-5"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Yükleniyor...</span></div></div>');

            $.get(url, function (html) {
                $(targetPane).html(html);
                targetPane.setAttribute('data-loaded', 'true');
                initPlugins(targetPane);
                if (typeof callback === 'function') {
                    callback();
                }
            }).fail(function () {
                $(targetPane).html('<div class="alert alert-danger">İçerik yüklenirken bir hata oluştu.</div>');
            });
        }
    }

    window.loadTabContent = loadTabContent;
    window.initPlugins = initPlugins;

    window.reloadActiveTab = function (callback) {
        var activePane = document.querySelector('.tab-pane.active');
        if (activePane && activePane.hasAttribute('data-url')) {
            activePane.setAttribute('data-loaded', 'false');
            loadTabContent(activePane, callback);
        }
    };

    window.reloadTab = function (tabId, callback) {
        var pane = document.getElementById(tabId);
        if (pane && pane.hasAttribute('data-url')) {
            pane.setAttribute('data-loaded', 'false');
            loadTabContent(pane, callback);
        }
    };

    window.invalidateAllTabs = function () {
        var panes = document.querySelectorAll('.tab-pane[data-url]');
        panes.forEach(function (pane) {
            pane.setAttribute('data-loaded', 'false');
        });
    };

    function initPlugins(container) {
        try {
            if (typeof $.fn.select2 === 'function' && $(container).find(".select2:not(#topbar-personel-search)").length > 0) {
                $(container).find(".select2:not(#topbar-personel-search)").each(function () {
                    var tags = $(this).data('tags') || false;
                    $(this).select2({
                        tags: tags,
                        dropdownParent: $(this).closest('.modal').length ? $(this).closest('.modal') : $(document.body)
                    });
                });
            }
        } catch (e) {
            console.warn('Select2 init error:', e);
        }

        try {
            if (typeof $.fn.flatpickr === 'function' && $(container).find(".flatpickr:not(.flatpickr-input)").length > 0) {
                $(container).find(".flatpickr:not(.flatpickr-input)").each(function () {
                    if (!this._flatpickr) {
                        $(this).flatpickr({
                            dateFormat: "d.m.Y",
                            altInput: true,
                            altFormat: "d.m.Y",
                            locale: "tr",
                            onChange: function (selectedDates, dateStr, instance) {
                                var elem = null;
                                try {
                                    if (instance && instance.element) {
                                        elem = instance.element;
                                    } else if (this && this.element) {
                                        elem = this.element;
                                    }
                                    if (elem) $(elem).trigger('change');
                                } catch (e) {
                                    console.error('Flatpickr onChange error:', e);
                                }
                            }
                        });
                    }
                });
            }
        } catch (e) {
            console.warn('Flatpickr init error:', e);
        }

        try {
            if (typeof $.fn.flatpickr === 'function' && $(container).find(".flatpickr-date:not(.flatpickr-input)").length > 0) {
                $(container).find(".flatpickr-date:not(.flatpickr-input)").each(function () {
                    if (!this._flatpickr) {
                        $(this).flatpickr({
                            enableTime: true,
                            dateFormat: "d.m.Y H:i",
                            time_24hr: true,
                            locale: "tr",
                            onChange: function (selectedDates, dateStr, instance) {
                                var elem = null;
                                try {
                                    if (instance && instance.element) {
                                        elem = instance.element;
                                    } else if (this && this.element) {
                                        elem = this.element;
                                    }
                                    if (elem) $(elem).trigger('change');
                                } catch (e) {
                                    console.error('Flatpickr-date onChange error:', e);
                                }
                            }
                        });
                    }
                });
            }
        } catch (e) {
            console.warn('Flatpickr-date init error:', e);
        }

        try {
            if (typeof $.fn.DataTable === 'function' && $(container).find(".datatable").length > 0) {
                $(container).find(".datatable").each(function () {
                    if (!$.fn.DataTable.isDataTable(this)) {
                        var dtOpts = typeof getDatatableOptions === 'function' ? getDatatableOptions() : {};
                        $(this).DataTable(dtOpts);
                    }
                });
            }
        } catch (e) {
            console.warn('DataTable init error:', e);
        }

        // Segmented Control Aktiflik Durumunu Senkronize Et
        try {
            if ($(container).find(".segmented-control-container").length > 0) {
                $(container).find(".segmented-control-container").each(function () {
                    var c = $(this);
                    var checked = c.find('.segmented-control-input:checked');
                    c.find('.segmented-control-label').removeClass('active');
                    if (checked.length) {
                        var firstChecked = checked.first();
                        c.find('.segmented-control-input').not(firstChecked).prop('checked', false).removeAttr('checked');
                        firstChecked.prop('checked', true).attr('checked', 'checked');
                        var forId = firstChecked.attr('id');
                        if (forId) {
                            c.find('label[for="' + forId + '"]').addClass('active');
                        }
                    }
                });
            }
        } catch (e) {}

        if (typeof feather !== "undefined") {
            try { feather.replace(); } catch (e) {}
        }
    }

    // Global Segmented Control Delegasyonu
    $(document).off('change.segmented', '.segmented-control-input').on('change.segmented', '.segmented-control-input', function () {
        var c = $(this).closest('.segmented-control-container');
        if (c.length) {
            c.find('.segmented-control-input').not(this).prop('checked', false).removeAttr('checked');
            c.find('.segmented-control-label').removeClass('active');
            var forId = $(this).attr('id');
            if (forId) {
                c.find('label[for="' + forId + '"]').addClass('active');
            }
        }
    });

    $(document).off('click.segmented', '.segmented-control-label').on('click.segmented', '.segmented-control-label', function (e) {
        var c = $(this).closest('.segmented-control-container');
        var forId = $(this).attr('for');
        var input = c.length && forId ? c.find('#' + forId) : (forId ? $('#' + forId) : null);
        if (input && input.length) {
            e.preventDefault();
            if (c.length) {
                c.find('.segmented-control-input').prop('checked', false).removeAttr('checked');
                c.find('.segmented-control-label').removeClass('active');
            }
            input.prop('checked', true).attr('checked', 'checked');
            $(this).addClass('active');
            input.trigger('change');
        }
    });

    // Tab Düzeni (Layout Mode: 'grouped' veya 'single') Yönetimi
    const TAB_LAYOUT_STORAGE_KEY = 'personel_tab_layout_mode';

    function scrollSingleTabIntoView() {
        var tabsContainer = document.getElementById('singleRowTabs');
        if (tabsContainer) {
            var activeTab = tabsContainer.querySelector('.single-tab-link.active');
            if (activeTab) {
                var containerRect = tabsContainer.getBoundingClientRect();
                var tabRect = activeTab.getBoundingClientRect();
                if (tabRect.left < containerRect.left || tabRect.right > containerRect.right) {
                    activeTab.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
                }
            }
        }
    }
    window.scrollSingleTabIntoView = scrollSingleTabIntoView;

    function adjustVisibleDataTables() {
        setTimeout(function() {
            if (window.jQuery && $.fn && $.fn.dataTable && typeof $.fn.dataTable.tables === 'function') {
                try {
                    $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
                } catch (e) {}
            }
        }, 60);
    }

    function applyTabLayout(mode, shouldScroll) {
        mode = (mode === 'single' || mode === 'sidebar') ? mode : 'grouped';
        
        // Menü seçeneklerindeki seçili durumu ve check ikonlarını senkronize et
        $('.tab-layout-opt').removeClass('is-selected');
        $('.tab-layout-opt[data-mode="' + mode + '"]').addClass('is-selected');

        var activeLink = $('.subtab-nav-link.active, .single-tab-link.active, .sidebar-tab-link.active, #personelTabContent > .tab-pane.active, #personelTabContent > form > .tab-pane.active').first();
        var targetId = activeLink.attr('href') || (activeLink.attr('id') ? '#' + activeLink.attr('id') : '');

        if (mode === 'sidebar') {
            document.documentElement.classList.add('personel-tabs-sidebar-mode');
            $('#personelWorkspaceShell').addClass('is-sidebar-mode');
            $('#personelTabLayoutSidebar').removeClass('d-none');
            $('#personelTabNavigationWrapper').addClass('personel-nav-hidden-desktop');

            if (targetId) {
                $('.sidebar-tab-link').removeClass('active');
                $('.sidebar-tab-link[href="' + targetId + '"]').addClass('active');
            }
        } else {
            document.documentElement.classList.remove('personel-tabs-sidebar-mode');
            $('#personelWorkspaceShell').removeClass('is-sidebar-mode');
            $('#personelTabLayoutSidebar').addClass('d-none');
            $('#personelTabNavigationWrapper').removeClass('personel-nav-hidden-desktop');

            if (mode === 'single') {
                $('#personelTabLayoutGrouped').addClass('d-none');
                $('#personelTabLayoutSingle').removeClass('d-none');

                // Tek sıra görünümünde aktif sekmenin senkronizasyonu
                if (targetId) {
                    $('.single-tab-link').removeClass('active');
                    $('.single-tab-link[href="' + targetId + '"]').addClass('active');
                }
                if (shouldScroll) {
                    setTimeout(scrollSingleTabIntoView, 80);
                }
            } else {
                $('#personelTabLayoutSingle').addClass('d-none');
                $('#personelTabLayoutGrouped').removeClass('d-none');

                // Gruplu görünümde aktif sekmenin kategorisini ve alt sekmesini senkronize et
                if (targetId) {
                    $('.subtab-nav-link').removeClass('active');
                    var $targetSubLink = $('.subtab-nav-link[href="' + targetId + '"]');
                    $targetSubLink.addClass('active');

                    var catKey = $targetSubLink.data('category') || $targetSubLink.attr('data-category');
                    if (catKey) {
                        $('.btn-category-pill').removeClass('active');
                        $('.btn-category-pill[data-category-target="' + catKey + '"]').addClass('active');
                        $('.subtab-group').addClass('d-none').removeClass('d-flex');
                        $('#subtabs-' + catKey).removeClass('d-none').addClass('d-flex');
                    }
                }
            }
        }
        try {
            localStorage.setItem(TAB_LAYOUT_STORAGE_KEY, mode);
        } catch (e) {}
        if (shouldScroll) {
            adjustVisibleDataTables();
            setTimeout(function() { window.dispatchEvent(new Event('resize')); }, 80);
        }
    }
    window.applyTabLayout = applyTabLayout;

    // Tek sıra tab kaydırma butonları
    const scrollAmount = 250;
    $(document).off('click.scrollTabsLeft', '#scrollTabsLeft').on('click.scrollTabsLeft', '#scrollTabsLeft', function (e) {
        e.preventDefault();
        var container = document.getElementById('singleRowTabs');
        if (container) container.scrollBy({ left: -scrollAmount, behavior: 'smooth' });
    });

    $(document).off('click.scrollTabsRight', '#scrollTabsRight').on('click.scrollTabsRight', '#scrollTabsRight', function (e) {
        e.preventDefault();
        var container = document.getElementById('singleRowTabs');
        if (container) container.scrollBy({ left: scrollAmount, behavior: 'smooth' });
    });

    // Kategori butonlarına tıklandığında alt sekmeleri göster
    $(document).off('click.catPill', '.btn-category-pill').on('click.catPill', '.btn-category-pill', function(e) {
        e.preventDefault();
        var catKey = $(this).data('category-target') || $(this).attr('data-category-target');
        
        // Kategori butonlarını güncelle
        $('.btn-category-pill').removeClass('active');
        $(this).addClass('active');
        
        // Alt sekme gruplarını göster/gizle
        $('.subtab-group').addClass('d-none').removeClass('d-flex');
        var targetGroup = $('#subtabs-' + catKey);
        targetGroup.removeClass('d-none').addClass('d-flex');
        
        // Eğer bu kategorideki sekmelerden biri zaten aktif değilse ilk sekmeyi aktif yap
        var currentActiveInCat = targetGroup.find('.subtab-nav-link.active');
        if (currentActiveInCat.length === 0) {
            var firstTab = targetGroup.find('.subtab-nav-link').first();
            if (firstTab.length) {
                var tab = new bootstrap.Tab(firstTab[0]);
                tab.show();
            }
        }
    });

    // Tab değişikliklerini dinle (Gruplu, Tek Sıra ve Sol Menü Senkronizasyonu)
    $(document).off('click.tabSync', '.subtab-nav-link, .single-tab-link, .sidebar-tab-link').on('click.tabSync', '.subtab-nav-link, .single-tab-link, .sidebar-tab-link', function (e) {
        var targetId = $(this).attr('href');
        if (!targetId || targetId === '#') return;

        var catKey = $(this).attr('data-category') || $(this).data('category');

        // Form içi ve form dışı tüm üst düzey tab-pane elemanlarını gizle
        $('#personelTabContent > .tab-pane, #personelTabContent > form > .tab-pane').removeClass('active show');
        $(targetId).addClass('active show');

        // Tüm görünümlerdeki sekmelerde aktif sınıfını senkronize et
        $('.subtab-nav-link, .single-tab-link, .sidebar-tab-link').removeClass('active');
        $('.subtab-nav-link[href="' + targetId + '"], .single-tab-link[href="' + targetId + '"], .sidebar-tab-link[href="' + targetId + '"]').addClass('active');

        // Eğer kategori aktif değilse senkronize et
        if (catKey) {
            $('.btn-category-pill').removeClass('active');
            $('.btn-category-pill[data-category-target="' + catKey + '"]').addClass('active');
            
            $('.subtab-group').addClass('d-none').removeClass('d-flex');
            $('#subtabs-' + catKey).removeClass('d-none').addClass('d-flex');
        }

        var targetPane = document.querySelector(targetId);
        if (targetPane) {
            loadTabContent(targetPane);
        }

        // Sync mobile dropdown active state
        $('.mobile-tab-link').removeClass('active');
        $('.mobile-tab-link[data-target="' + targetId + '"]').addClass('active');

        // Tek sırada ise görünür alana kaydır
        scrollSingleTabIntoView();

        // Sekme görünür olduğunda içindeki DataTables genişliklerini yeniden hizala
        adjustVisibleDataTables();
    });

    // Mobile Tab Click Handler
    $(document).off('click.mobileTab', '.mobile-tab-link').on('click.mobileTab', '.mobile-tab-link', function (e) {
        e.preventDefault();
        var target = $(this).data('target') || $(this).attr('data-target');
        var tabEl = document.querySelector('.subtab-nav-link[href="' + target + '"]') || document.querySelector('.single-tab-link[href="' + target + '"]');
        if (tabEl) {
            var tab = new bootstrap.Tab(tabEl);
            tab.show();
        }
    });

    // Personel seçimi değiştiğinde yönlendir
    $(document).off('change.personelSelect', '#personel_select').on('change.personelSelect', '#personel_select', function () {
        var selectedId = $(this).val();
        var activeTab = $('.subtab-nav-link.active, .single-tab-link.active, .sidebar-tab-link.active').first().attr('href') || $('.nav-link.active').first().attr('href');
        if (activeTab) {
            activeTab = activeTab.replace('#', '');
        } else {
            activeTab = 'home';
        }
        if (selectedId) {
            window.location.href = 'index?p=personel/manage&id=' + selectedId + '&tab=' + activeTab;
        }
    });

    // Sidebar personel arama ve seçimi
    function normalizeTrSearch(str) {
        return String(str || '')
            .replace(/İ/g, 'i')
            .replace(/I/g, 'ı')
            .toLocaleLowerCase('tr-TR')
            .replace(/ı/g, 'i')
            .replace(/ğ/g, 'g')
            .replace(/ü/g, 'u')
            .replace(/ş/g, 's')
            .replace(/ö/g, 'o')
            .replace(/ç/g, 'c')
            .trim();
    }

    function filterSidebarPersonelList(query) {
        var q = normalizeTrSearch(query);
        document.querySelectorAll('.personel-sidebar-picker-item').forEach(function (el) {
            var rawName = el.getAttribute('data-name') || el.textContent || '';
            var match = (q === '' || normalizeTrSearch(rawName).indexOf(q) !== -1);
            if (match) {
                el.classList.remove('d-none');
                el.style.removeProperty('display');
            } else {
                el.classList.add('d-none');
                el.style.setProperty('display', 'none', 'important');
            }
        });
    }

    $(document).off('shown.bs.dropdown.sidebarPicker', '#sidebarPersonelPickerBtn').on('shown.bs.dropdown.sidebarPicker', '#sidebarPersonelPickerBtn', function () {
        var searchEl = document.getElementById('sidebarPersonelSearch');
        if (searchEl) {
            searchEl.value = '';
            filterSidebarPersonelList('');
            setTimeout(function () { searchEl.focus(); }, 40);
        }
    });

    document.addEventListener('input', function (e) {
        if (e.target && e.target.id === 'sidebarPersonelSearch') {
            filterSidebarPersonelList(e.target.value);
        }
    });

    $(document).off('click.sidebarPickerItem', '.personel-sidebar-picker-item').on('click.sidebarPickerItem', '.personel-sidebar-picker-item', function (e) {
        e.preventDefault();
        var selectedId = $(this).attr('data-id');
        var activeTab = $('.subtab-nav-link.active, .single-tab-link.active, .sidebar-tab-link.active').first().attr('href') || $('.nav-link.active').first().attr('href');
        activeTab = activeTab ? activeTab.replace('#', '') : 'home';
        if (selectedId) {
            window.location.href = 'index?p=personel/manage&id=' + encodeURIComponent(selectedId) + '&tab=' + encodeURIComponent(activeTab);
        }
    });

    // Sidebar fotoğraf değiştirme ve Kaydet senkronizasyonu
    $(document).off('click.sidebarPhoto', '#changePhotoButtonSidebar').on('click.sidebarPhoto', '#changePhotoButtonSidebar', function (e) {
        e.preventDefault();
        $('#avatarInput').trigger('click');
    });

    $(document).off('change.sidebarPhotoSync', '#avatarInput').on('change.sidebarPhotoSync', '#avatarInput', function () {
        var file = this.files && this.files[0];
        if (file) {
            var reader = new FileReader();
            reader.onload = function (ev) {
                $('#personelImageSidebar').attr('src', ev.target.result);
            };
            reader.readAsDataURL(file);
        }
    });

    $(document).off('click.sidebarSave', '#sidebarSaveButton').on('click.sidebarSave', '#sidebarSaveButton', function (e) {
        e.preventDefault();
        var $btn = $(this);
        if ($btn.prop('disabled')) return;
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span><span>Kaydediliyor</span>');
        $('#saveButton').trigger('click');
        setTimeout(function () {
            $btn.prop('disabled', false).html('<i class="mdi mdi-content-save-outline font-size-14"></i><span>Kaydet</span>');
        }, 1200);
    });

    // Başlangıç çalıştırmaları
    function initPersonelManagePage() {
        initPlugins(document);

        // Başlangıçta kayıtlı düzeni uygula (varsayılan: Sol Menü)
        var initialLayoutMode = 'sidebar';
        try {
            initialLayoutMode = localStorage.getItem(TAB_LAYOUT_STORAGE_KEY) || 'sidebar';
        } catch (e) {}
        applyTabLayout(initialLayoutMode, false);

        // Sayfa yüklendiğinde aktif tab eğer dinamik içerikliyse yükle
        var activeTabLink = document.querySelector('.subtab-nav-link.active') || document.querySelector('.single-tab-link.active') || document.querySelector('.nav-link.active');
        if (activeTabLink) {
            var targetId = activeTabLink.getAttribute('href');
            var targetPane = document.querySelector(targetId);
            if (targetPane) {
                loadTabContent(targetPane);
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener("DOMContentLoaded", initPersonelManagePage);
    } else {
        initPersonelManagePage();
    }
</script>
<script src="views/personel/js/zimmet.js?v=<?= filemtime(__DIR__ . '/js/zimmet.js') ?>"></script>
<script src="views/personel/js/kesinti.js?v=<?= filemtime(__DIR__ . '/js/kesinti.js') ?>"></script>
<script src="views/personel/js/ek_odeme.js?v=<?= filemtime(__DIR__ . '/js/ek_odeme.js') ?>"></script>
<script src="views/personel/js/icra.js?v=<?= filemtime(__DIR__ . '/js/icra.js') ?>"></script>
<script src="views/personel/js/evrak.js?v=<?= filemtime(__DIR__ . '/js/evrak.js') ?>"></script>
<?php if ($id > 0 && Gate::allows('evrak-takip/tutanaklar')): ?>
<script src="views/evrak-takip/js/tutanaklar.js?v=<?= (int) filemtime(dirname(__DIR__) . '/evrak-takip/js/tutanaklar.js') ?>"></script>
<?php endif; ?>
<script src="assets/libs/pdfjs/pdf.min.js"></script>
<script src="assets/libs/tesseract.js/tesseract.min.js"></script>
<script src="views/personel/js/belge-ocr-ayristirici.js?v=<?= filemtime(__DIR__ . '/js/belge-ocr-ayristirici.js') ?>"></script>
<script src="views/personel/js/belge-analiz.js?v=<?= filemtime(__DIR__ . '/js/belge-analiz.js') ?>"></script>
<script>
    window.personelData = {
        maas_tutari: <?= floatval($personel->maas_tutari ?? 0) ?>,
        maas_durumu: "<?= $personel->maas_durumu ?? '' ?>",
        tc_kimlik_no: "<?= $personel->tc_kimlik_no ?? '' ?>",
        adi_soyadi: "<?= $personel->adi_soyadi ?? '' ?>"
    };
</script>


    
<?php }else{
    Alert::danger('Bu sayfayı görüntüleme yetkiniz bulunmamaktadır.Lütfen yöneticiye başvurun.');
    
} ?>
