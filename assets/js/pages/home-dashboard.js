            window.__homePrefetch = (function () {
                const store = {};
                const keyOf = function (data) { return JSON.stringify(data); };
                const visibleLazyWidgetIds = function () {
                    let visibility = {};
                    try { visibility = JSON.parse(localStorage.getItem('dashboard_widget_visibility') || '{}') || {}; } catch (e) { visibility = {}; }
                    return Array.prototype.filter.call(document.querySelectorAll('[data-lazy-load="true"]'), function (widget) {
                        return visibility[widget.id] !== false;
                    }).map(function (widget) { return widget.id; });
                };
                const start = function (key, data) {
                    if (!window.jQuery) return;
                    store[keyOf(key)] = window.jQuery.ajax({ url: 'views/home/api.php', type: 'POST', data: data });
                };
                const take = function (key) {
                    const k = keyOf(key);
                    const xhr = store[k] || null;
                    delete store[k];
                    return xhr ? xhr.then(function (response) { return response; }) : null;
                };
                try {
                    if (document.getElementById('widget-is-operasyonlari')) {
                        start({ action: 'batch-load-all', stats: 'only' }, { action: 'batch-load-all', stats: 'only', force: false });
                    }
                    if (document.getElementById('widget-endeks-karsilastirma')) {
                        start({ action: 'get-endeks-comparison' }, { action: 'get-endeks-comparison' });
                    }
                    if (document.getElementById('widget-kesme-karsilastirma')) {
                        start({ action: 'get-kesme-comparison', type: 'olumlu' }, { action: 'get-kesme-comparison', type: 'olumlu' });
                    }
                    const ids = visibleLazyWidgetIds();
                    if (ids.length) {
                        start({ action: 'batch-load-all', widgets: ids }, { action: 'batch-load-all', stats: '0', widgets: ids, widths: ids.map(function () { return 'col-md-6'; }), force: false });
                    }
                } catch (e) {}
                return { take: take };
            })();
            // Number Cou            nt                                 er F           unction
            function animateValue(obj, start, end, duration) {
                let startTimestamp = null;
                const step = (timestamp) => {
                    if (!startTimestamp) startTimestamp = timestamp;
                    const progress = Math.min((timestamp - startTimestamp) / duration, 1);
                    obj.innerHTML = Math.floor(progress * (end - start) + start);
                    if (progress < 1) {
                        window.requestAnimationFrame(step);
                    }
                };
                window.requestAnimationFrame(step);
            }

            var months = window.HOME_DASH_CFG.months;
            var totals = window.HOME_DASH_CFG.totals;

            var options = {
                chart: { type: 'line', height: 350 },
                series: [{ name: 'Üye Sayısı', data: totals }],
                xaxis: { categories: months },
                colors: ['#556ee6']
            }
            // new ApexCharts(document.querySelector("#chart"), options).render();

            var options2 = {
                series: [{ name: 'Gelir', data: [44, 55, 57, 56, 61, 58, 63, 60, 66, 85, 96, 85] },
                { name: 'Gider', data: [76, 85, 101, 98, 87, 105, 91, 114, 94, 78, 77, 25] }],
                chart: { type: 'bar', height: 350 },
                plotOptions: { bar: { horizontal: false, columnWidth: '55%', borderRadius: 4 } },
                xaxis: { categories: ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'] },
                colors: ['#34c38f', '#f46a6a']
            };
            // new ApexCharts(document.querySelector("#chart2"), options2).render();

            // var options3 = {
            //     series: [toplam_gelir, toplam_gider, toplam_bakiye],
            //     chart: { type: 'polarArea', height: 350 },
            //     labels: ['Gelir', 'Gider', 'Kasa'],
            //     colors: ['#34c38f', '#f46a6a', '#556ee6']
            // };
            // new ApexCharts(document.querySelector("#chart3"), options3).render();

            let workTypeChart;
            function showChartSkeleton(chartElement, mode = 'bar') {
                if (!chartElement) return;

                const skeletonHtml = mode === 'line'
                    ? `<div class="dashboard-chart-skeleton"><div class="skeleton-line w-50 mb-3"></div><div class="skeleton-chart-lines"><span class="w-100"></span><span class="w-85"></span><span class="w-70"></span><span class="w-92"></span><span class="w-60"></span></div></div>`
                    : `<div class="dashboard-chart-skeleton"><div class="skeleton-line w-40 mb-3"></div><div class="skeleton-chart-bars"><span style="height: 32%;"></span><span style="height: 46%;"></span><span style="height: 64%;"></span><span style="height: 52%;"></span><span style="height: 75%;"></span><span style="height: 58%;"></span><span style="height: 80%;"></span><span style="height: 43%;"></span></div></div>`;

                chartElement.innerHTML = skeletonHtml;
            }

            function loadWorkTypeStats(year) {
                if (typeof ApexCharts === 'undefined') {
                    console.log('ApexCharts henüz yüklenmedi, 500ms sonra tekrar denenecek...');
                    setTimeout(() => loadWorkTypeStats(year), 500);
                    return;
                }

                const chartElement = document.querySelector("#work-type-stats-chart");
                if (!chartElement) return;
                showChartSkeleton(chartElement, 'bar');

                const formData = new FormData();
                formData.append('action', 'get-work-type-stats');
                formData.append('year', year);
                // İş türü her zaman tüm yılı gösterecek

                fetch('views/home/api.php', {
                    method: 'POST',
                    body: formData
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            if (!data.data.series || data.data.series.length === 0) {
                                chartElement.innerHTML = '<div class="alert alert-info text-center mt-5">Seçilen yıla ait istatistik verisi bulunamadı.</div>';
                                workTypeChart = null;
                                return;
                            }

                            const options = {
                                series: data.data.series,
                                chart: {
                                    type: 'bar',
                                    height: '100%',
                                    stacked: false,
                                    toolbar: { show: true },
                                    animations: { enabled: true }
                                },
                                plotOptions: {
                                    bar: {
                                        horizontal: false,
                                        columnWidth: '55%',
                                        borderRadius: 5
                                    },
                                },
                                dataLabels: { enabled: false },
                                stroke: {
                                    show: true,
                                    width: 2,
                                    colors: ['transparent']
                                },
                                xaxis: {
                                    categories: data.data.categories,
                                },
                                yaxis: {
                                    title: { text: 'İş Adeti' }
                                },
                                fill: { opacity: 1 },
                                colors: ['#556ee6', '#34c38f', '#f46a6a', '#f1b44c', '#50a5f1'],
                                tooltip: {
                                    y: {
                                        formatter: function (val) {
                                            return val + " adet"
                                        }
                                    }
                                }
                            };

                            chartElement.innerHTML = '';
                            if (workTypeChart) {
                                workTypeChart.destroy();
                            }

                            workTypeChart = new ApexCharts(chartElement, options);
                            workTypeChart.render();
                        }
                    })
                    .catch(err => {
                        console.error('İstatistik yükleme hatası:', err);
                        chartElement.innerHTML = '<div class="alert alert-danger text-center mt-5">Veriler yüklenirken bir hata oluştu.</div>';
                    });
            }

            let workResultChart;
            function loadWorkResultStats(year, month = "") {
                if (typeof ApexCharts === 'undefined') {
                    setTimeout(() => loadWorkResultStats(year, month), 500);
                    return;
                }

                const chartElement = document.querySelector("#work-result-stats-chart");
                if (!chartElement) return;
                showChartSkeleton(chartElement, 'line');

                const formData = new FormData();
                formData.append('action', 'get-work-result-stats');
                formData.append('year', year);
                formData.append('month', month);

                fetch('views/home/api.php', {
                    method: 'POST',
                    body: formData
                })
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            if (!data.data.series || data.data.series.length === 0) {
                                chartElement.innerHTML = '<div class="alert alert-info text-center mt-5">Seçilen yıla ait sonuç verisi bulunamadı.</div>';
                                return;
                            }

                            const options = {
                                series: data.data.series,
                                chart: {
                                    type: 'bar',
                                    height: '100%',
                                    stacked: false,
                                    toolbar: { show: true }
                                },
                                plotOptions: {
                                    bar: {
                                        horizontal: true,
                                        columnWidth: '55%',
                                        borderRadius: 5,
                                        dataLabels: { position: 'top' }
                                    },
                                },
                                dataLabels: {
                                    enabled: true,
                                    offsetX: -6,
                                    style: { fontSize: '12px', colors: ['#fff'] }
                                },
                                xaxis: {
                                    categories: data.data.categories,
                                },
                                title: {
                                    text: data.data.selected_month + ' Ayı Sonuç Dağılımı',
                                    align: 'center'
                                },
                                yaxis: {
                                    labels: {
                                        maxWidth: 300,
                                        style: { fontSize: '11px' }
                                    }
                                },
                                fill: { opacity: 1 },
                                tooltip: {
                                    y: {
                                        formatter: function (val) {
                                            return val + " adet"
                                        }
                                    }
                                }
                            };

                            chartElement.innerHTML = '';
                            if (workResultChart) {
                                workResultChart.destroy();
                            }

                            workResultChart = new ApexCharts(chartElement, options);
                            workResultChart.render();
                        }
                    });
            }


            document.addEventListener('DOMContentLoaded', function () {
                const pageSkeleton = document.getElementById('dashboard-page-skeleton');
                const pageContent = document.getElementById('dashboard-page-content');
                const criticalSkeletonStyle = document.getElementById('dashboard-skeleton-critical');
                const criticalWidgetIds = new Set([
                    'widget-ana-slider',
                    'widget-personel-arac-ozet',
                    'widget-talep-nobet-ozet'
                ]);
                let dashboardRevealed = false;

                const prepareStagedWidgets = () => {
                    document.querySelectorAll('#dashboard-widgets .widget-item').forEach((widget) => {
                        if (!criticalWidgetIds.has(widget.id)) {
                            widget.classList.add('dashboard-phase2-hidden');
                        }
                    });
                };

                const revealPhase2Widgets = () => {
                    document.querySelectorAll('#dashboard-widgets .dashboard-phase2-hidden').forEach((widget) => {
                        widget.classList.remove('dashboard-phase2-hidden');
                    });
                    if (window.DashGrid && window.DashGrid.active) window.DashGrid.refit(50);
                };

                const revealDashboardPage = () => {
                    if (dashboardRevealed) return;
                    dashboardRevealed = true;
                    runDashboardGridLayout(true);
                    if (pageContent) {
                        pageContent.classList.remove('dashboard-content-pending');
                        pageContent.style.display = '';
                    }
                    if (pageSkeleton) pageSkeleton.style.display = 'none';
                    if (criticalSkeletonStyle) criticalSkeletonStyle.remove();
                    if (typeof initResizableWidgets === 'function') {
                        setTimeout(initResizableWidgets, 80);
                    }

                    if ('requestIdleCallback' in window) {
                        requestIdleCallback(() => revealPhase2Widgets(), { timeout: 500 });
                    } else {
                        setTimeout(revealPhase2Widgets, 350);
                    }
                };

                window.__revealDashboard = revealDashboardPage;
                prepareStagedWidgets();

                const scheduleDashboardReveal = () => {
                    window.requestAnimationFrame(() => {
                        setTimeout(revealDashboardPage, 60);
                    });
                };

                setTimeout(() => {
                    if (!dashboardRevealed) {
                        revealDashboardPage();
                    }
                }, 3000);

                const API_URL = 'views/talepler/api.php';

                // Load widget visibility from localStorage
                function setWidgetVisibility(widgetId, isVisible, options = {}) {
                    const widget = $(`#${widgetId}`);
                    if (!widget.length) return;

                    const animate = options.animate === true;
                    const syncCheckbox = options.syncCheckbox !== false;

                    widget.toggleClass('widget-hidden', !isVisible);

                    if (animate) {
                        if (isVisible) {
                            widget.stop(true, true).fadeIn(200);
                        } else {
                            widget.stop(true, true).fadeOut(200);
                        }
                    } else {
                        const el = widget[0];
                        if (isVisible) {
                            if (el.style.display === 'none') el.style.display = '';
                        } else if (el.style.display !== 'none') {
                            el.style.display = 'none';
                        }
                    }

                    if (window.DashGrid && window.DashGrid.active) {
                        window.DashGrid.setVisible(widget[0], isVisible);
                    }

                    if (syncCheckbox) {
                        $(`input[data-widget="${widgetId}"]`).prop('checked', isVisible);
                    }
                }

                function loadWidgetVisibility() {
                    const visibility = localStorage.getItem('dashboard_widget_visibility');
                    if (visibility) {
                        const visibleWidgets = JSON.parse(visibility);
                        $('#dashboard-widgets .widget-item').each(function () {
                            const id = $(this).attr('id');
                            // Eğer localStorage'da yoksa varsayılan olarak göster (true)
                            const isVisible = visibleWidgets[id] !== false;
                            setWidgetVisibility(id, isVisible, { syncCheckbox: true });
                        });
                    }
                }

                // Save widget visibility to localStorage
                function saveWidgetVisibility() {
                    const visibility = {};
                    $('input.widget-toggle').each(function () {
                        const widgetId = $(this).data('widget');
                        visibility[widgetId] = $(this).is(':checked');
                    });
                    localStorage.setItem('dashboard_widget_visibility', JSON.stringify(visibility));
                }

                // Toggle widget visibility
                $(document).on('change', '.widget-toggle', function () {
                    const widgetId = $(this).data('widget');
                    const isChecked = $(this).is(':checked');
                    setWidgetVisibility(widgetId, isChecked, { animate: true, syncCheckbox: false });
                    saveWidgetVisibility();
                    saveDashboardConfig();
                });

                // Load visibility on page load
                loadWidgetVisibility();

                // Theme change listener for checkbox colors and button colors
                function updateThemeColors() {
                    const html = document.documentElement;
                    const isDarkMode = html.getAttribute('data-bs-theme') === 'dark';
                    const themeMode = html.getAttribute('data-theme-mode') || 'default';

                    // Color Palette Map
                    const colors = {
                        'red': '#f46a6a',
                        'orange': '#f1b44c',
                        'emerald': '#34c38f',
                        'purple': '#6f42c1',
                        'slate': '#475569',
                        'default': '#5156be'
                    };

                    // Get color based on theme
                    const color = colors[themeMode] || colors['default'];

                    // Set CSS custom property for checkboxes
                    document.documentElement.style.setProperty('--dashboard-theme-color', color);

                    // Update checkboxes
                    const checkboxes = document.querySelectorAll('.widget-toggle');
                    checkboxes.forEach(checkbox => {
                        checkbox.style.accentColor = color;
                    });

                    // Update dashboard control buttons
                    const dashboardBtns = document.querySelectorAll('#btn-reset-dashboard, .d-flex.gap-2 .dropdown > .btn');
                    dashboardBtns.forEach(btn => {
                        if (isDarkMode) {
                            btn.style.borderColor = '#334155';
                            btn.style.backgroundColor = '#1e293b';
                        } else {
                            btn.style.borderColor = '#e5e7eb';
                            btn.style.backgroundColor = '#fff';
                        }
                        btn.style.color = color;
                    });

                    // Update soft-primary buttons (like Detay)
                    const softPrimaryBtns = document.querySelectorAll('.btn-soft-primary');
                    softPrimaryBtns.forEach(btn => {
                        btn.style.backgroundColor = hexToRgba(color, 0.1);
                        btn.style.borderColor = hexToRgba(color, 0.2);
                        btn.style.color = color;
                    });
                }

                // Helper: Hex to RGBA
                function hexToRgba(hex, alpha) {
                    const r = parseInt(hex.slice(1, 3), 16);
                    const g = parseInt(hex.slice(3, 5), 16);
                    const b = parseInt(hex.slice(5, 7), 16);
                    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
                }

                // Initial call
                updateThemeColors();

                // Watch for theme changes
                const observer = new MutationObserver(() => {
                    updateThemeColors();
                });

                observer.observe(document.documentElement, {
                    attributes: true,
                    attributeFilter: ['data-bs-theme', 'data-theme-mode']
                });

                // Start counters
                document.querySelectorAll('.main-value').forEach(el => {
                    const finalValue = parseInt(el.innerText);
                    el.innerText = '0';
                    setTimeout(() => {
                        animateValue(el, 0, finalValue, 1500);
                    }, 300);
                });

                // Log Detay Modal (Delegated handler for dynamic widgets)
                $(document).on('click', '.btn-log-detay', function () {
                    var title = this.dataset.title;
                    var user = this.dataset.user;
                    var date = this.dataset.date;
                    var content = this.dataset.content;
                    document.getElementById('logDetayTitle').textContent = title;
                    document.getElementById('logDetayUser').textContent = user;
                    document.getElementById('logDetayDate').textContent = date;

                    if (title.includes('Yapay Zeka')) {
                        // AI Sorgusu Gösterimi
                        let mainPrompt = content;
                        let jsonPart = null;
                        let responseText = this.dataset.response || '';

                        let match = content.match(/^(.*?)(?:\s*(?:Bordro Bağlamı|Bağlam|Context|Veri Seti|Veri|JSON|Payload)\s*:\s*|\s+)(\{.*)$/s);
                        if (match) {
                            mainPrompt = match[1].trim();
                            jsonPart = match[2].trim();
                        } else {
                            let match2 = content.match(/^(.*?)(?:\n\s*|\s+)(\{.*)$/s);
                            if (match2) {
                                mainPrompt = match2[1].trim();
                                jsonPart = match2[2].trim();
                            }
                        }

                        let aiHtml = `<div class="ai-prompt-box p-3 rounded-3 mb-3" style="background:#f8fafc;border:1px solid #e2e8f0;">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2.5 py-1 font-size-11">
                                    <i class="bx bx-bot me-1"></i>Sorgu Metni (Prompt)
                                </span>
                            </div>
                            <div class="font-size-13 text-dark fw-medium" style="line-height:1.6;white-space:pre-wrap;">${mainPrompt}</div>
                        </div>`;

                        if (jsonPart) {
                            let formattedJson = jsonPart;
                            try {
                                formattedJson = JSON.stringify(JSON.parse(jsonPart), null, 2);
                            } catch (e) {}

                            aiHtml += `<div class="ai-payload-box rounded-3 overflow-hidden mb-3" style="border:1px solid #e2e8f0;">
                                <div class="d-flex align-items-center justify-content-between px-3 py-2 bg-light border-bottom">
                                    <span class="font-size-12 fw-semibold text-secondary">
                                        <i class="bx bx-data me-1 text-primary"></i>Bağlam Veri Seti (JSON Payload)
                                    </span>
                                    <span class="badge bg-light text-muted border font-size-10">JSON</span>
                                </div>
                                <pre class="m-0 p-3 bg-dark text-light font-monospace font-size-11" style="max-height:260px;overflow:auto;border-radius:0 0 6px 6px;"><code>${formattedJson}</code></pre>
                            </div>`;
                        }

                        if (responseText && responseText.trim() !== '') {
                            aiHtml += `<div class="ai-response-box p-3 rounded-3" style="background:#f0fdf4;border:1px solid #bbf7d0;">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2.5 py-1 font-size-11">
                                        <i class="bx bx-check-circle me-1"></i>Model Yanıtı
                                    </span>
                                </div>
                                <div class="font-size-13 text-dark" style="line-height:1.6;white-space:pre-wrap;">${responseText}</div>
                            </div>`;
                        }

                        document.getElementById('logDetayContent').innerHTML = aiHtml;
                        document.getElementById('logDetayContent').style.whiteSpace = 'normal';
                    } else if (content.includes('(Güncellenen veriler: {')) {
                        try {
                            let parts = content.split(' (Güncellenen veriler: { ');
                            let mainText = parts[0];
                            let changesPart = parts[1].replace(/ ?\}\)?$/, '');
                            let changes = changesPart.split(', ');

                            let formattedContent = `<div class="d-flex align-items-start gap-2 mb-3">
                            <i class='bx bx-edit-alt text-primary mt-1' style='font-size:1.1rem;flex-shrink:0;'></i>
                            <span style='font-size:0.875rem;color:#374151;line-height:1.55;'>${mainText}</span>
                        </div>`;

                            if (changes.some(c => c.includes(': '))) {
                                formattedContent += `<div class="change-table">
                                <table class="table table-sm mb-0">
                                    <thead><tr><th>Alan</th><th>Değişim</th></tr></thead>
                                    <tbody>`;
                                changes.forEach(change => {
                                    if (change.includes(': ')) {
                                        let sepIdx = change.indexOf(': ');
                                        let key = change.substring(0, sepIdx).trim();
                                        let val = change.substring(sepIdx + 2).trim();
                                        let displayVal = val;
                                        if (val.includes(' -> ')) {
                                            let [from, to] = val.split(' -> ');
                                            displayVal = `<span class="change-arrow">
                                            <span class="from-val">${from || 'Boş'}</span>
                                            <i class='bx bx-right-arrow-alt arrow-icon'></i>
                                            <span class="to-val">${to || 'Boş'}</span>
                                        </span>`;
                                        } else if (val.includes(' → ')) {
                                            let [from, to] = val.split(' → ');
                                            displayVal = `<span class="change-arrow">
                                            <span class="from-val">${from || 'Boş'}</span>
                                            <i class='bx bx-right-arrow-alt arrow-icon'></i>
                                            <span class="to-val">${to || 'Boş'}</span>
                                        </span>`;
                                        }
                                        formattedContent += `<tr>
                                        <td class="field-cell">${key}</td>
                                        <td>${displayVal}</td>
                                    </tr>`;
                                    }
                                });
                                formattedContent += `</tbody></table></div>`;
                            }
                            document.getElementById('logDetayContent').innerHTML = formattedContent;
                            document.getElementById('logDetayContent').style.whiteSpace = 'normal';
                        } catch (e) {
                            document.getElementById('logDetayContent').textContent = content;
                        }
                    } else {
                        // Düz metin — satır sonlarını <br> ile göster
                        document.getElementById('logDetayContent').innerHTML =
                            '<i class="bx bx-info-circle text-primary me-2" style="font-size:1rem;vertical-align:middle;"></i>' +
                            content.replace(/\n/g, '<br>');
                        document.getElementById('logDetayContent').style.whiteSpace = 'normal';
                    }
                    new bootstrap.Modal(document.getElementById('modalLogDetay')).show();
                });

                // Detay Modal - API'den detay çekiyor
                document.querySelectorAll('.btn-home-detay').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var id = this.dataset.id;
                        var tip = this.dataset.tip;
                        var headerClass = tip === 'Avans' ? 'tip-avans' : (tip === 'İzin' ? 'tip-izin' : 'tip-talep');
                        var headerIcon = tip === 'Avans' ? 'bx-money' : (tip === 'İzin' ? 'bx-calendar-check' : 'bx-message-square-detail');

                        // Header'ı ayarla
                        document.getElementById('modalHeader').className = 'modal-detay-header ' + headerClass;
                        document.getElementById('modalTalepTipi').textContent = tip;
                        document.getElementById('modalHeaderIcon').className = 'bx ' + headerIcon;

                        // Tab parametresini ayarla
                        var tabParam = tip === 'Avans' ? 'avans' : (tip === 'İzin' ? 'izin' : 'talep');
                        document.getElementById('modalGitBtn').href = 'index.php?p=talepler/list&tab=' + tabParam;

                        // Loading göster, content gizle
                        document.getElementById('modalLoading').style.display = 'block';
                        document.getElementById('modalContent').style.display = 'none';

                        // Modalı aç
                        new bootstrap.Modal(document.getElementById('modalHomeDetay')).show();

                        // API'den detay çek
                        var actionName = tip === 'Avans' ? 'get-avans-detay' : (tip === 'İzin' ? 'get-izin-detay' : 'get-talep-detay');
                        var formData = new FormData();
                        formData.append('action', actionName);
                        formData.append('id', id);

                        fetch(API_URL, { method: 'POST', body: formData })
                            .then(response => response.json())
                            .then(data => {
                                document.getElementById('modalLoading').style.display = 'none';
                                document.getElementById('modalContent').style.display = 'flex';

                                if (data.status === 'success') {
                                    var d = data.data;

                                    // Resim
                                    var resimEl = document.getElementById('modalResim');
                                    resimEl.src = d.resim_yolu || 'assets/images/users/user-dummy-img.jpg';
                                    resimEl.onerror = function () { this.src = 'assets/images/users/user-dummy-img.jpg'; };

                                    // Personel bilgileri
                                    document.getElementById('modalPersonelAdi').textContent = d.adi_soyadi || '-';
                                    document.getElementById('modalDepartman').textContent = d.departman || '';
                                    document.getElementById('modalGorev').textContent = d.gorev || '';

                                    // Başlık satırını kontrol et (Sadece Talep tipinde gösterilir)
                                    var rowBaslik = document.getElementById('rowBaslik');
                                    if (tip === 'Talep') {
                                        rowBaslik.style.display = 'table-row';
                                        document.getElementById('modalBaslik').textContent = d.baslik || '-';
                                    } else {
                                        rowBaslik.style.display = 'none';
                                    }

                                    // Fotoğraf satırını kontrol et
                                    var rowFotograf = document.getElementById('rowFotograf');
                                    if (d.foto || d.dosya_yolu || d.fotograf_yolu) {
                                        var fotoPath = d.foto || d.dosya_yolu || d.fotograf_yolu;
                                        rowFotograf.style.display = 'table-row';
                                        document.getElementById('modalFoto').src = fotoPath;
                                        document.getElementById('modalFotoLink').href = fotoPath;
                                    } else {
                                        rowFotograf.style.display = 'none';
                                    }

                                    // Tip'e göre detay ve tarih bilgisi
                                    if (tip === 'Avans') {
                                        var tutar = parseFloat(d.tutar || 0).toLocaleString('tr-TR', { minimumFractionDigits: 2 }) + ' ₺';
                                        document.getElementById('modalDetay').textContent = tutar;
                                        document.getElementById('modalTarih').textContent = formatTarih(d.talep_tarihi);
                                        document.getElementById('modalDurum').innerHTML = '<span class="badge bg-warning text-dark px-2 py-1"><i class="bx bx-time me-1"></i>' + ucFirst(d.durum) + '</span>';
                                    } else if (tip === 'İzin') {
                                        var izinDetay = (d.izin_tipi_adi || d.izin_tipi || 'İzin');
                                        if (d.gun_sayisi) izinDetay += ' (' + d.gun_sayisi + ' gün)';
                                        document.getElementById('modalDetay').textContent = izinDetay;
                                        document.getElementById('modalTarih').textContent = formatTarih(d.baslangic_tarihi) + ' - ' + formatTarih(d.bitis_tarihi);
                                        document.getElementById('modalDurum').innerHTML = '<span class="badge bg-warning text-dark px-2 py-1"><i class="bx bx-time me-1"></i>' + ucFirst(d.onay_durumu) + '</span>';
                                    } else {
                                        document.getElementById('modalDetay').textContent = d.aciklama || '-';
                                        document.getElementById('modalTarih').textContent = formatTarih(d.olusturma_tarihi);
                                        document.getElementById('modalDurum').innerHTML = '<span class="badge bg-warning text-dark px-2 py-1"><i class="bx bx-time me-1"></i>' + ucFirst(d.durum) + '</span>';
                                    }
                                } else {
                                    document.getElementById('modalContent').innerHTML = '<div class="col-12 text-center py-4"><div class="alert alert-danger">' + (data.message || 'Bir hata oluştu') + '</div></div>';
                                }
                            })
                            .catch(error => {
                                document.getElementById('modalLoading').style.display = 'none';
                                document.getElementById('modalContent').style.display = 'flex';
                                document.getElementById('modalContent').innerHTML = '<div class="col-12 text-center"><div class="alert alert-danger">Detaylar yüklenirken hata oluştu.</div></div>';
                            });
                    });
                });

                // Yardımcı fonksiyonlar
                function formatTarih(dateStr) {
                    if (!dateStr) return '-';
                    var date = new Date(dateStr);
                    return date.toLocaleDateString('tr-TR');
                }

                function ucFirst(str) {
                    if (!str) return '';
                    return str.charAt(0).toUpperCase() + str.slice(1);
                }

                // Avans Onayla/Reddet, İzin Onayla/Reddet, Talep Çözüldü
                document.querySelectorAll('.btn-avans-onayla').forEach(btn => {
                    btn.addEventListener('click', function () {
                        document.getElementById('avans_onay_id').value = this.dataset.id;
                        document.getElementById('avans_onay_personel').textContent = this.dataset.personel;
                        document.getElementById('avans_onay_tutar').textContent = parseFloat(this.dataset.tutar).toLocaleString('tr-TR', { minimumFractionDigits: 2 }) + ' ₺';
                        new bootstrap.Modal(document.getElementById('modalAvansOnay')).show();
                    });
                });
                document.querySelectorAll('.btn-avans-reddet').forEach(btn => {
                    btn.addEventListener('click', function () {
                        document.getElementById('avans_red_id').value = this.dataset.id;
                        document.getElementById('avans_red_personel').textContent = this.dataset.personel;
                        new bootstrap.Modal(document.getElementById('modalAvansRed')).show();
                    });
                });
                document.querySelectorAll('.btn-izin-onayla').forEach(btn => {
                    btn.addEventListener('click', function () {
                        document.getElementById('izin_onay_id').value = this.dataset.id;
                        document.getElementById('izin_onay_personel').textContent = this.dataset.personel;
                        document.getElementById('izin_onay_tur').textContent = this.dataset.tur;
                        document.getElementById('izin_onay_gun').textContent = this.dataset.gun;
                        new bootstrap.Modal(document.getElementById('modalIzinOnay')).show();
                    });
                });
                document.querySelectorAll('.btn-izin-reddet').forEach(btn => {
                    btn.addEventListener('click', function () {
                        document.getElementById('izin_red_id').value = this.dataset.id;
                        document.getElementById('izin_red_personel').textContent = this.dataset.personel;
                        new bootstrap.Modal(document.getElementById('modalIzinRed')).show();
                    });
                });
                document.querySelectorAll('.btn-talep-cozuldu').forEach(btn => {
                    btn.addEventListener('click', function () {
                        document.getElementById('talep_cozuldu_id').value = this.dataset.id;
                        document.getElementById('talep_cozuldu_baslik').textContent = this.dataset.baslik;
                        new bootstrap.Modal(document.getElementById('modalTalepCozuldu')).show();
                    });
                });

                const handleFormSubmit = (formId) => {
                    const form = document.getElementById(formId);
                    if (!form) return;
                    form.addEventListener('submit', function (e) {
                        e.preventDefault();
                        const formData = new FormData(this);
                        const submitBtn = this.querySelector('button[type="submit"]');
                        const originalText = submitBtn.innerHTML;
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> İşleniyor...';
                        fetch(API_URL, { method: 'POST', body: formData })
                            .then(response => response.json())
                            .then(data => {
                                if (data.status === 'success') {
                                    Swal.fire({ icon: 'success', title: 'Başarılı', text: data.message, timer: 1500, showConfirmButton: false })
                                        .then(() => location.reload());
                                } else {
                                    Swal.fire({ icon: 'error', title: 'Hata', text: data.message });
                                    submitBtn.disabled = false;
                }

                                    submitBtn.innerHTML = originalText;
                            })
                            .catch(error => {
                                Swal.fire({ icon: 'error', title: 'Hata', text: 'Bir sorun oluştu.' });
                                submitBtn.disabled = false;
                                submitBtn.innerHTML = originalText;
                            });
                    });
                };

                handleFormSubmit('formAvansOnay');
                handleFormSubmit('formAvansRed');
                handleFormSubmit('formIzinOnay');
                handleFormSubmit('formIzinRed');
                handleFormSubmit('formTalepCozuldu');

                // İş Türü İstatistikleri (Yıllık)
                const yearFilter = document.getElementById('stats-year-filter');
                if (yearFilter) {
                    yearFilter.addEventListener('change', function () {
                        loadWorkTypeStats(this.value);
                    });
                    loadWorkTypeStats(yearFilter.value);
                }

                // İş Emri Sonuçları (Aylık)
                const resultMonthFilter = document.getElementById('stats-result-month-filter');
                const resultYearFilter = document.getElementById('stats-result-year-filter');

                if (resultMonthFilter && resultYearFilter) {
                    const refreshResultStats = () => {
                        loadWorkResultStats(resultYearFilter.value, resultMonthFilter.value);
                    };
                    resultMonthFilter.addEventListener('change', refreshResultStats);
                    resultYearFilter.addEventListener('change', refreshResultStats);
                    refreshResultStats();
                }

                let saveConfigTimeout = null;
                function gridColumnSpan(el) {
                    const cs = getComputedStyle(el);
                    const m = /span\s+(\d+)/.exec(cs.gridColumnEnd) || /span\s+(\d+)/.exec(cs.gridColumnStart);
                    return m ? Math.min(12, parseInt(m[1], 10)) : 12;
                }

                function unpinGridWidget(el) {
                    el.removeAttribute('data-grid-x');
                    el.removeAttribute('data-grid-y');
                    el.style.removeProperty('--gx');
                    el.style.removeProperty('--gy');
                }

                let gridLayoutRaf = null;
                let gridForceNext = false;
                let gridLastSignature = '';
                let gridLastHeight = 0;
                function layoutDashboardGrid(force) {
                    if (force) gridForceNext = true;
                    if (gridLayoutRaf) cancelAnimationFrame(gridLayoutRaf);
                    gridLayoutRaf = requestAnimationFrame(function () { runDashboardGridLayout(false); });
                }

                function dashboardGridSignature(container) {
                    let sig = window.innerWidth + '|' + container.getElementsByTagName('*').length;
                    for (let i = 0; i < container.children.length; i++) {
                        const el = container.children[i];
                        sig += '|' + el.id + el.className + (el.getAttribute('style') || '');
                    }
                    return sig;
                }

                function runDashboardGridLayout(force) {
                    gridLayoutRaf = null;
                    force = force === true || gridForceNext;
                    gridForceNext = false;
                    const container = document.getElementById('dashboard-widgets');
                    if (!container || container.classList.contains('free-layout-active')) return;
                    if (window.DashGrid && window.DashGrid.active) {
                        window.DashGrid.refit(80);
                        return;
                    }
                    const pendingContent = document.getElementById('dashboard-page-content');
                    if (!force && pendingContent && pendingContent.classList.contains('dashboard-content-pending')) return;
                    if (!force && dashboardGridSignature(container) === gridLastSignature) return;
                    const rowUnit = 8;
                    const prevMinHeight = container.style.minHeight;
                    const prevScrollY = window.scrollY;
                    container.style.minHeight = Math.max(gridLastHeight || 0, container.offsetHeight) + 'px';
                    const items = Array.from(container.children).filter(function (el) {
                        return el.classList.contains('widget-item') && getComputedStyle(el).display !== 'none';
                    });

                    items.forEach(function (el) {
                        if (el.hasAttribute('data-grid-x')) {
                            const span = gridColumnSpan(el);
                            const x = parseInt(el.getAttribute('data-grid-x'), 10);
                            if (x + span - 1 > 12) {
                                const fixedX = Math.max(1, 13 - span);
                                el.setAttribute('data-grid-x', fixedX);
                                el.style.setProperty('--gx', fixedX);
                            }
                        }
                        if (el.hasAttribute('data-grid-y')) el.style.setProperty('--gy', el.getAttribute('data-grid-y'));
                        el.style.alignSelf = 'start';
                        el.style.gridRowEnd = 'auto';
                    });
                    const info = items.map(function (el) {
                        const cs = getComputedStyle(el);
                        const h = el.getBoundingClientRect().height + (parseFloat(cs.marginTop) || 0) + (parseFloat(cs.marginBottom) || 0);
                        return {
                            el: el,
                            span: Math.max(1, Math.ceil(h / rowUnit)),
                            fixed: el.hasAttribute('data-grid-height') || el.hasAttribute('data-grid-x') || el.classList.contains('widget-collapsed')
                        };
                    });
                    gridLastHeight = Math.round(container.getBoundingClientRect().height);
                    info.forEach(function (i) {
                        i.el.style.gridRowEnd = 'span ' + i.span;
                        i.el.style.alignSelf = '';
                    });

                    const groups = {};
                    info.forEach(function (i) {
                        if (i.fixed) return;
                        const key = Math.round(i.el.getBoundingClientRect().top / rowUnit);
                        (groups[key] = groups[key] || []).push(i);
                    });
                    Object.keys(groups).forEach(function (key) {
                        const list = groups[key];
                        const max = Math.max.apply(null, list.map(function (i) { return i.span; }));
                        list.forEach(function (i) {
                            if (i.span !== max) i.el.style.gridRowEnd = 'span ' + max;
                        });
                    });

                    for (let pass = 0; pass < 6; pass++) {
                        let moved = false;
                        const rects = items.map(function (el) { return { el: el, r: el.getBoundingClientRect() }; });
                        rects.forEach(function (cur) {
                            if (!cur.el.hasAttribute('data-grid-y')) return;
                            let need = 0;
                            rects.forEach(function (other) {
                                if (other === cur) return;
                                const horizontal = Math.min(cur.r.right, other.r.right) - Math.max(cur.r.left, other.r.left);
                                const vertical = Math.min(cur.r.bottom, other.r.bottom) - Math.max(cur.r.top, other.r.top);
                                const otherGap = parseFloat(getComputedStyle(other.el).marginBottom) || 0;
                                if (horizontal > 4 && vertical > -otherGap + 4 && other.r.top < cur.r.top) {
                                    need = Math.max(need, other.r.bottom + otherGap - cur.r.top);
                                }
                            });
                            if (need > 0) {
                                const curY = parseInt(getComputedStyle(cur.el).getPropertyValue('--gy'), 10) || parseInt(cur.el.getAttribute('data-grid-y'), 10) || 1;
                                cur.el.style.setProperty('--gy', curY + Math.ceil(need / rowUnit));
                                moved = true;
                            }
                        });
                        if (!moved) break;
                    }
                    container.style.minHeight = prevMinHeight;
                    if (Math.abs(window.scrollY - prevScrollY) > 1) window.scrollTo({ left: window.scrollX, top: prevScrollY, behavior: 'instant' });
                    gridLastSignature = dashboardGridSignature(container);
                }

                window.addEventListener('resize', function () {
                    if (window.DashGrid && window.DashGrid.active) return;
                    layoutDashboardGrid(true);
                });
                window.addEventListener('load', function () {
                    if (window.DashGrid && window.DashGrid.active) return;
                    layoutDashboardGrid(true);
                    [800, 2000, 4500].forEach(function (delay) { setTimeout(function () { layoutDashboardGrid(true); }, delay); });
                });

                (function () {
                    const gridContainer = document.getElementById('dashboard-widgets');
                    if (!gridContainer || !window.MutationObserver) return;
                    let settleTimer = null;
                    new MutationObserver(function (mutations) {
                        if (gridContainer.classList.contains('free-layout-active')) return;
                        if (window.DashGrid && window.DashGrid.active) return;
                        if (mutations.some(function (m) { return m.target === gridContainer; })) {
                            runDashboardGridLayout(false);
                            return;
                        }
                        if (settleTimer) clearTimeout(settleTimer);
                        settleTimer = setTimeout(function () { settleTimer = null; runDashboardGridLayout(false); }, 500);
                    }).observe(gridContainer, { childList: true, subtree: true });
                })();

                const gridLegacyDefaultIds = ['widget-ana-slider', 'widget-personel-arac-ozet'];
                const gridMinHeight = 120;
                const gridRowStep = 20;
                const gridMinCols = 2;
                const defaultWidgetWidthClasses = {
                    'widget-ana-slider': 'col-md-4 col-xl-4',
                    'widget-personel-arac-ozet': 'col-12',
                    'widget-personel-ozet': 'col-md-4 col-xl-4',
                    'widget-personel-ozeti': 'col-md-4 col-xl-4',
                    'widget-dogum-gunleri': 'col-md-4 col-xl-4',
                    'widget-arac-ozet': 'col-md-4 col-xl-4',
                    'widget-arac-ozeti': 'col-md-4 col-xl-4',
                    'widget-talep-nobet-ozet': 'col-12 col-md-6',
                    'widget-is-operasyonlari': 'col-12'
                };

                function saveDashboardConfig(immediate = true) {
                    const order = [];
                    const settings = {};
                    let visibility = {};
                    try {
                        visibility = JSON.parse(localStorage.getItem('dashboard_widget_visibility') || '{}') || {};
                    } catch (e) {
                        visibility = {};
                    }
                    $('#dashboard-widgets .widget-item').each(function () {
                        const id = $(this).attr('id');
                        if (!id || id === 'widget-row-break') return;
                        order.push(id);

                        const s = {};
                        const isHidden = $(this).hasClass('widget-hidden');
                        visibility[id] = !isHidden;
                        if (isHidden) {
                            s.hidden = 'true';
                        }

                        const isFree = $('#switch-free-layout').is(':checked');

                        if (isFree) {
                            s.width = $(this).outerWidth() + 'px';
                            s.height = $(this).outerHeight() + 'px';
                        } else {
                            const widthClasses = ($(this).attr('class') || '')
                                .split(' ')
                                .filter(cls => /^col(-[a-z]+)?-\d+$/.test(cls));
                            if (widthClasses.length) {
                                s.width = widthClasses.join(' ');
                            }

                            const cardBody = $(this).find('.card-body').first();
                            const bodyHeight = cardBody.length ? cardBody[0].style.height : '';
                            if (bodyHeight && bodyHeight !== '0px') {
                                s.height = bodyHeight;
                            }
                        }

                        {
                            const gCols = parseInt($(this).attr('data-grid-cols'), 10);
                            const gHeight = parseInt($(this).attr('data-grid-height'), 10);
                            if (gCols >= 2 && gCols <= 12) s.gridCols = gCols;
                            if (gHeight >= gridMinHeight) s.gridHeight = gHeight;
                            const gX = parseInt($(this).attr('data-grid-x'), 10);
                            const gY = parseInt($(this).attr('data-grid-y'), 10);
                            if (gX >= 1 && gX <= 12 && gY >= 1) {
                                s.gridX = gX;
                                s.gridY = gY;
                            }
                        }

                        if (window.DashGrid && window.DashGrid.active) {
                            const gsSnapshot = window.DashGrid.snapshot(this);
                            if (gsSnapshot) s.gs = gsSnapshot;
                        }

                        // Only save absolute position data when truly in free-layout mode
                        const positionVal = $(this).css('position');
                        if (isFree && positionVal === 'absolute') {
                            const offset = $(this).position();
                            s.left = $(this).css('left') !== 'auto' ? $(this).css('left') : offset.left + 'px';
                            s.top = $(this).css('top') !== 'auto' ? $(this).css('top') : offset.top + 'px';
                            let zVal = parseInt($(this).css('z-index'), 10);
                            if (Number.isFinite(zVal)) {
                                s.zIndex = zVal;
                            }
                        }
                        
                        if (isFree || $(this).attr('data-resized') === 'true') {
                            s.width = $(this).css('width');
                            s.height = $(this).css('height');
                        }

                        if (id && Object.keys(s).length > 0) {
                            settings[id] = s;
                        }
                    });

                    const settingsStr = JSON.stringify(settings);
                    const orderStr = JSON.stringify(window.DashGrid && window.DashGrid.active ? window.DashGrid.sortIds(order) : order);
                    const visibilityStr = JSON.stringify(visibility);
                    localStorage.setItem('dashboard_widget_settings', settingsStr);
                    localStorage.setItem('dashboard_order', orderStr);
                    localStorage.setItem('dashboard_widget_visibility', visibilityStr);

                    const cookieOptions = "; path=/; max-age=" + (60 * 60 * 24 * 30);
                    document.cookie = "dashboard_settings=" + encodeURIComponent(settingsStr) + cookieOptions;
                    document.cookie = "dashboard_order=" + encodeURIComponent(orderStr) + cookieOptions;

                    // Background sync to server if it's a real change (immediate=true)
                    if (immediate) {
                        $.ajax({
                            url: 'views/home/api.php',
                            type: 'POST',
                            data: {
                                action: 'save-dashboard-settings',
                                settings: settingsStr,
                                order: orderStr,
                                is_free: $('#switch-free-layout').is(':checked') ? 'true' : 'false'
                            }
                        });
                    }
                }

                let dashboardMutationGuard = false;

                function applySavedWidgetOrder() {
                    if (dashboardMutationGuard) return;
                    let savedOrder = [];
                    try {
                        const rawOrder = localStorage.getItem('dashboard_order') || '[]';
                        savedOrder = JSON.parse(rawOrder);
                        if (!Array.isArray(savedOrder)) {
                            savedOrder = [];
                        }
                    } catch (e) {
                        savedOrder = [];
                    }

                    if (!savedOrder.length) return;

                    const container = document.getElementById('dashboard-widgets');
                    if (!container) return;

                    dashboardMutationGuard = true;
                    savedOrder.forEach(function(widgetId) {
                        const widget = document.getElementById(widgetId);
                        if (widget && widget.parentNode === container) {
                            container.appendChild(widget);
                        }
                    });
                    dashboardMutationGuard = false;
                }

                function getSavedDashboardSettings() {
                    try {
                        let settings = JSON.parse(localStorage.getItem('dashboard_widget_settings') || '{}');
                        if (typeof settings === 'string') {
                            settings = JSON.parse(settings);
                        }
                        return settings && typeof settings === 'object' ? settings : {};
                    } catch (e) {
                        return {};
                    }
                }

                function cleanDashboardCssValue(value, allowZero = false) {
                    if (typeof value !== 'string') return '';
                    const cleaned = value.replace(/!important/g, '').trim();
                    if (!cleaned || cleaned === 'auto') return '';
                    if (!allowZero && cleaned === '0px') return '';
                    return cleaned;
                }

                function restoreFreeLayoutSettings() {
                    if (!$('#switch-free-layout').is(':checked')) return;

                    const settings = getSavedDashboardSettings();
                    const container = $('#dashboard-widgets');
                    let maxBottom = 1000;

                    dashboardMutationGuard = true;
                    try {
                        Object.keys(settings).forEach(function(id) {
                            const widget = $('#' + id);
                            const s = settings[id] || {};
                            if (!widget.length || widget.hasClass('widget-hidden')) return;
                            const savedLeft = cleanDashboardCssValue(s.left, true);
                            const savedTop = cleanDashboardCssValue(s.top, true);
                            if (!savedLeft || !savedTop) return;

                            const savedWidth = (s.width && s.width.indexOf('col-') === -1) ? cleanDashboardCssValue(s.width) : '';
                            const savedHeight = cleanDashboardCssValue(s.height);
                            const css = {
                                position: 'absolute',
                                left: savedLeft,
                                top: savedTop,
                                flex: 'none',
                                maxWidth: 'none',
                                overflow: 'visible'
                            };

                            if (savedWidth) {
                                css.width = savedWidth;
                            }
                            if (savedHeight) {
                                css.height = savedHeight;
                            }
                            if (s.zIndex) {
                                css.zIndex = s.zIndex;
                            }

                            widget.addClass('resizable-widget').css(css);
                            widget.find('.card, .carousel, .carousel-inner, .card-body, .tab-content').css({
                                height: savedHeight ? '100%' : '',
                                minHeight: '0',
                                maxHeight: 'none'
                            });

                            const bottom = parseFloat(savedTop) + parseFloat(savedHeight || widget.outerHeight());
                            if (Number.isFinite(bottom)) {
                                maxBottom = Math.max(maxBottom, bottom);
                            }
                        });

                        container.css('min-height', (maxBottom + 100) + 'px');
                    } finally {
                        dashboardMutationGuard = false;
                    }
                }

                function applyWidgetSettings() {
                    let settings = {};
                    try {
                        settings = getSavedDashboardSettings();
                    } catch(e) {
                        console.warn("Dashboard settings corrupted, resetting:", e.message);
                        settings = {};
                        // Clear corrupted data to prevent infinite error loops
                        localStorage.removeItem('dashboard_widget_settings');
                        localStorage.removeItem('dashboard_order');
                        document.cookie = "dashboard_settings=; path=/; max-age=0";
                        document.cookie = "dashboard_order=; path=/; max-age=0";
                        // Also clear dashboard cache to force fresh load
                        Object.keys(localStorage).forEach(function(key) {
                            if (key.startsWith('dashboard_cache_')) localStorage.removeItem(key);
                        });
                    }
                    const isFreeLayout = $('#switch-free-layout').is(':checked');
                    const gridActive = !!(window.DashGrid && window.DashGrid.active);

                    if (!isFreeLayout && !gridActive) {
                        $('#dashboard-widgets > .widget-item').each(function () {
                            if (this.hasAttribute('data-default-width')) return;
                            const own = (this.className || '').split(' ').filter(cls => /^col(-[a-z]+)?-\d+$/.test(cls));
                            this.setAttribute('data-default-width', own.join(' '));
                        });
                    }

                    let maxBottom = 1000;

                    Object.keys(settings).forEach(id => {
                        const widget = $('#' + id);
                        if (widget.length && settings[id]) {
                            const s = settings[id];
                            setWidgetVisibility(id, s.hidden !== 'true', { syncCheckbox: true });

                            if (!gridActive && s.width && s.width.indexOf('col-') === 0) {
                                const classes = (widget.attr('class') || '').split(' ').filter(Boolean);
                                const newClasses = classes.filter(cls => !/^col(-[a-z]+)?-\d+$/.test(cls));
                                const savedWidthClasses = s.width.split(' ').filter(cls => /^col(-[a-z]+)?-\d+$/.test(cls));
                                const fallbackWidth = defaultWidgetWidthClasses[id] ? defaultWidgetWidthClasses[id].split(' ') : [];
                                const resolvedWidthClasses = (
                                    savedWidthClasses.length === 1 &&
                                    fallbackWidth.length > 1 &&
                                    fallbackWidth.includes(savedWidthClasses[0])
                                ) ? fallbackWidth : savedWidthClasses;
                                newClasses.push(...resolvedWidthClasses);
                                widget.attr('class', newClasses.join(' '));
                            }

                            if (!gridActive && s.height && s.height !== 'auto' && s.height.indexOf('col-') === -1) {
                                widget.find('.card-body').first().css('height', s.height);
                            }
                        }
                    });

                    if (isFreeLayout) {
                        Object.keys(settings).forEach(id => {
                            const widget = $('#' + id);
                            if (widget.length && settings[id]) {
                                const s = settings[id];
                                const css = {};
                                const savedWidth = (s.width && s.width.indexOf('col-') === -1) ? cleanDashboardCssValue(s.width) : '';
                                const savedHeight = cleanDashboardCssValue(s.height);
                                const savedLeft = cleanDashboardCssValue(s.left, true);
                                const savedTop = cleanDashboardCssValue(s.top, true);

                                if (savedWidth) {
                                    css.width = savedWidth;
                                    css.flex = 'none';
                                    css.maxWidth = 'none';
                                }
                                if (savedHeight) {
                                    css.height = savedHeight;
                                    widget.find('.card, .carousel').css({
                                        'height': '100%',
                                        'min-height': '0',
                                        'max-height': 'none'
                                    });
                                }
                                if (savedLeft && savedTop) {
                                    css.position = 'absolute';
                                    css.left = savedLeft;
                                    css.top = savedTop;
                                    css.zIndex = s.zIndex || 100;
                                    
                                    // Calculate max height for scroll
                                    const topVal = parseFloat(savedTop);
                                    const hVal = parseFloat(savedHeight || widget.outerHeight());
                                    if (!isNaN(topVal) && !isNaN(hVal)) {
                                        const bottom = topVal + hVal;
                                        if (bottom > maxBottom) maxBottom = bottom;
                                    }
                                }
                                widget.css(css);
                            }
                        });
                        
                        // Set container height based on maxBottom
                        $('#dashboard-widgets').css('min-height', (maxBottom + 100) + 'px');
                    } else if (!gridActive) {
                        // Clear manual styles if free layout is not active
                        $('#dashboard-widgets').css('min-height', '');
                        $('#dashboard-widgets .widget-item').each(function() {
                            $(this).removeAttr('style').css({
                                position: '',
                                left: '',
                                top: '',
                                width: '',
                                height: '',
                                flex: '',
                                maxWidth: '',
                                zIndex: '',
                                overflow: ''
                            });
                        });
                        $('.card, .carousel', '#dashboard-widgets').css({
                            height: '',
                            minHeight: '',
                            maxHeight: ''
                        });
                    }
                    
                    if (!isFreeLayout && !gridActive) {
                        $('#dashboard-widgets > .widget-item').each(function () {
                            const widget = $(this);
                            const id = widget.attr('id');
                            if (!id || id === 'widget-row-break') return;
                            const s = settings[id] || {};
                            const cols = parseInt(s.gridCols, 10);
                            const height = parseInt(s.gridHeight, 10);
                            const hasCols = cols >= gridMinCols && cols <= 12;
                            const fallbackWidth = gridLegacyDefaultIds.indexOf(id) !== -1 ? defaultWidgetWidthClasses[id] : '';
                            const widthClasses = hasCols ? ['col-md-' + cols, 'col-xl-' + cols] : (fallbackWidth ? fallbackWidth.split(' ') : []);

                            if (widthClasses.length) {
                                const classes = (widget.attr('class') || '').split(' ').filter(Boolean);
                                const newClasses = classes.filter(cls => !/^col(-[a-z]+)?-\d+$/.test(cls));
                                newClasses.push(...widthClasses);
                                widget.attr('class', newClasses.join(' '));
                            }
                            if (hasCols) widget.attr('data-grid-cols', cols); else widget.removeAttr('data-grid-cols');

                            if (height >= gridMinHeight) {
                                widget.attr('data-grid-height', height).addClass('grid-sized').css('height', height + 'px');
                            } else {
                                widget.removeAttr('data-grid-height').removeClass('grid-sized').css('height', '');
                            }

                            const pinX = parseInt(s.gridX, 10);
                            const pinY = parseInt(s.gridY, 10);
                            const node = widget[0];
                            if (pinX >= 1 && pinX <= 12 && pinY >= 1) {
                                widget.attr('data-grid-x', pinX).attr('data-grid-y', pinY);
                                node.style.setProperty('--gx', pinX);
                                node.style.setProperty('--gy', pinY);
                            } else {
                                widget.removeAttr('data-grid-x').removeAttr('data-grid-y');
                                node.style.removeProperty('--gx');
                                node.style.removeProperty('--gy');
                            }

                            if (!widget.find('.grid-resize-grip').length) {
                                (widget.children('.card, .carousel').first().length ? widget.children('.card, .carousel').first() : widget).append('<div class="grid-resize-grip" title="Grid\'e göre boyutlandır"></div>');
                            }
                        });
                    }

                    if (!isFreeLayout && !gridActive) layoutDashboardGrid();

                    // Always initialize Mac controls after applying settings
                    if (typeof initMacControls === 'function') {
                        initMacControls();
                    }

                    if (isFreeLayout) {
                        restoreFreeLayoutSettings();
                    }
                }

                // Auto-apply settings when DOM changes (Lazy Loading Robustness)
                const dashboardObserver = new MutationObserver(function(mutations) {
                    if (dashboardMutationGuard) return;
                    let shouldReapply = false;
                    mutations.forEach(function(mutation) {
                        if (mutation.addedNodes.length) {
                            $(mutation.addedNodes).each(function() {
                                if (
                                    $(this).hasClass('widget-item') ||
                                    $(this).find('.widget-item').length ||
                                    $(this).hasClass('lazy-widget') ||
                                    $(this).find('.lazy-widget').length ||
                                    (this.nodeType === 1 && this.hasAttribute && this.hasAttribute('data-lazy-load'))
                                ) {
                                    shouldReapply = true;
                                }
                            });
                        }
                    });
                    if (shouldReapply) {
                        dashboardMutationGuard = true;
                        try {
                            applyWidgetSettings();
                            if (typeof initResizableWidgets === 'function') initResizableWidgets();
                        } finally {
                            dashboardMutationGuard = false;
                        }
                    }
                });

                $(document).ready(function() {
                    const dashboardNode = document.getElementById('dashboard-widgets');
                    if (dashboardNode) {
                        dashboardObserver.observe(dashboardNode, { childList: true, subtree: false });
                        let gridContentTimer = null;
                        new MutationObserver(function () {
                            clearTimeout(gridContentTimer);
                            gridContentTimer = setTimeout(layoutDashboardGrid, 200);
                        }).observe(dashboardNode, { childList: true, subtree: true, characterData: true });
                    }
                });

                let gridSortable = null;
                let gridCustomDragBound = false;
                const gridDragIgnore = '.mac-control, .mac-controls, .btn, a, input, select, textarea, button, label, .custom-resize-handle, .dashboard-resize-grip, .grid-resize-grip, .dropdown-menu, [data-bs-toggle]';
                const gridDragHandle = '.mac-title-bar, .drag-handle, .card-header, .stat-card, .card, .carousel';

                function gridFindTarget(item, container, dx, dy, startRect, crPage) {
                    const colWidth = container.getBoundingClientRect().width / 12;
                    const span = gridColumnSpan(item);
                    let col = Math.min(13 - span, Math.max(1, Math.round((startRect.left + dx - crPage.left) / colWidth) + 1));
                    let row = Math.max(1, Math.round((startRect.top + dy - crPage.top) / 8) + 1);
                    const height = startRect.height;
                    const cr = container.getBoundingClientRect();
                    const others = Array.from(container.children).filter(function (w) {
                        return w !== item && w.classList.contains('widget-item') && w.hasAttribute('data-grid-x') && w.getBoundingClientRect().width > 0;
                    }).map(function (w) {
                        const r = w.getBoundingClientRect();
                        return { left: r.left - cr.left, right: r.right - cr.left, top: r.top - cr.top, bottom: r.bottom - cr.top };
                    });
                    const collides = function (c, r) {
                        const left = (c - 1) * colWidth;
                        const right = left + span * colWidth;
                        const top = (r - 1) * 8;
                        const bottom = top + height;
                        return others.some(function (o) {
                            return left < o.right - 1 && right > o.left + 1 && top < o.bottom - 1 && bottom > o.top + 1;
                        });
                    };
                    if (others.length && collides(col, row)) {
                        let best = null;
                        for (let dc = -(col - 1); dc <= 13 - span - col; dc++) {
                            for (let dr = -160; dr <= 160; dr++) {
                                const r = row + dr;
                                if (r < 1) continue;
                                const cost = Math.abs(dc) * colWidth + Math.abs(dr) * 8;
                                if (best && cost >= best.cost) continue;
                                if (!collides(col + dc, r)) best = { c: col + dc, r: r, cost: cost };
                            }
                        }
                        if (best) {
                            col = best.c;
                            row = best.r;
                        }
                    }
                    return { col: col, row: row, span: span, colWidth: colWidth, height: height };
                }

                function gridPointerDown(e) {
                    if (e.pointerType === 'mouse' && e.button !== 0) return;
                    if (window.innerWidth < 768) return;
                    const container = document.getElementById('dashboard-widgets');
                    if (!container || container.classList.contains('free-layout-active')) return;
                    if (!e.target.closest || e.target.closest(gridDragIgnore)) return;
                    const item = e.target.closest('.widget-item');
                    if (!item || item.parentNode !== container) return;
                    const hasCardShell = item.querySelector(':scope > .card, :scope > .carousel');
                    if (hasCardShell && !e.target.closest(gridDragHandle)) return;

                    const rect0 = item.getBoundingClientRect();
                    const startRect = {
                        left: rect0.left + window.scrollX,
                        top: rect0.top + window.scrollY,
                        width: rect0.width,
                        height: rect0.height
                    };
                    const startX = e.clientX + window.scrollX;
                    const startY = e.clientY + window.scrollY;
                    let lastX = e.clientX;
                    let lastY = e.clientY;
                    let dragging = false;
                    let preview = null;
                    let rafId = null;
                    let crPage = null;

                    const update = function () {
                        const dx = lastX + window.scrollX - startX;
                        const dy = lastY + window.scrollY - startY;
                        item.style.transform = 'translate(' + dx + 'px,' + dy + 'px)';
                        const target = gridFindTarget(item, container, dx, dy, startRect, crPage);
                        preview.style.left = ((target.col - 1) * target.colWidth) + 'px';
                        preview.style.top = ((target.row - 1) * 8) + 'px';
                        preview.style.width = (target.span * target.colWidth) + 'px';
                        preview.style.height = target.height + 'px';
                        preview.dataset.col = target.col;
                        preview.dataset.row = target.row;
                    };

                    const loop = function () {
                        if (!dragging) return;
                        if (lastY < 90) window.scrollBy(0, -18);
                        else if (lastY > window.innerHeight - 90) window.scrollBy(0, 18);
                        update();
                        rafId = requestAnimationFrame(loop);
                    };

                    const blockNativeDrag = function (ev) { ev.preventDefault(); };
                    document.addEventListener('dragstart', blockNativeDrag, true);

                    const begin = function () {
                        dragging = true;
                        const cr = container.getBoundingClientRect();
                        crPage = { left: cr.left + window.scrollX, top: cr.top + window.scrollY };
                        preview = document.createElement('div');
                        preview.className = 'grid-drop-preview';
                        container.appendChild(preview);
                        item.classList.add('grid-dragging');
                        document.body.classList.add('grid-dragging-active');
                        rafId = requestAnimationFrame(loop);
                    };

                    const onMove = function (ev) {
                        lastX = ev.clientX;
                        lastY = ev.clientY;
                        if (!dragging) {
                            const moved = Math.abs(ev.clientX + window.scrollX - startX) + Math.abs(ev.clientY + window.scrollY - startY);
                            if (moved < 6) return;
                            begin();
                        }
                        ev.preventDefault();
                    };

                    const finish = function (ev) {
                        document.removeEventListener('pointermove', onMove, true);
                        document.removeEventListener('pointerup', finish, true);
                        document.removeEventListener('pointercancel', finish, true);
                        document.removeEventListener('dragstart', blockNativeDrag, true);
                        if (!dragging) return;
                        dragging = false;
                        if (rafId) cancelAnimationFrame(rafId);
                        const col = parseInt(preview.dataset.col, 10);
                        const row = parseInt(preview.dataset.row, 10);
                        preview.remove();
                        item.classList.remove('grid-dragging');
                        item.style.transform = '';
                        document.body.classList.remove('grid-dragging-active');
                        if (ev.type === 'pointerup' && col >= 1 && row >= 1) {
                            item.setAttribute('data-grid-x', col);
                            item.setAttribute('data-grid-y', row);
                            item.style.setProperty('--gx', col);
                            item.style.setProperty('--gy', row);
                            layoutDashboardGrid(true);
                            saveDashboardConfig();
                        }
                        const swallow = function (clickEv) {
                            clickEv.stopPropagation();
                            clickEv.preventDefault();
                        };
                        document.addEventListener('click', swallow, { capture: true, once: true });
                        setTimeout(function () { document.removeEventListener('click', swallow, true); }, 50);
                    };

                    document.addEventListener('pointermove', onMove, true);
                    document.addEventListener('pointerup', finish, true);
                    document.addEventListener('pointercancel', finish, true);
                }

                window.addEventListener('resize', function () {
                    if (gridSortable) gridSortable.option('disabled', window.innerWidth >= 768);
                });

                function initGridSortable() {
                    const container = document.getElementById('dashboard-widgets');
                    if (!container) return;
                    if (!gridCustomDragBound) {
                        container.addEventListener('pointerdown', gridPointerDown);
                        gridCustomDragBound = true;
                    }
                    if (typeof Sortable !== 'undefined' && !gridSortable) {
                        gridSortable = new Sortable(container, {
                            animation: 150,
                            disabled: window.innerWidth >= 768,
                            handle: '.mac-title-bar, .drag-handle, .card-header, .stat-card, .card',
                            filter: '.mac-control, .btn, a, input, select, textarea, .custom-resize-handle, .dashboard-resize-grip, .grid-resize-grip, .mac-controls',
                            preventOnFilter: true,
                            ghostClass: 'bg-light',
                            onEnd: function (evt) {
                                unpinGridWidget(evt.item);
                                layoutDashboardGrid(true);
                                saveDashboardConfig();
                            }
                        });
                    }
                }

                function destroyGridSortable() {
                    if (gridSortable) {
                        gridSortable.destroy();
                        gridSortable = null;
                    }
                    const container = document.getElementById('dashboard-widgets');
                    if (container && gridCustomDragBound) {
                        container.removeEventListener('pointerdown', gridPointerDown);
                        gridCustomDragBound = false;
                    }
                }

                applyWidgetSettings();
                applySavedWidgetOrder();

                const dashGridStarted = !!(window.DashGrid && window.DashGrid.init({
                    saved: window.__DASH_SAVED_SETTINGS || {},
                    onSave: function () { saveDashboardConfig(); }
                }));

                if (dashGridStarted) {
                    window.DashGrid.refit(300);
                } else if (typeof Sortable === 'undefined') {
                    const s = document.createElement('script');
                    s.src = 'https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js';
                    s.onload = function() {
                        if (!$('#switch-free-layout').is(':checked')) {
                            initGridSortable();
                        }
                    };
                    document.head.appendChild(s);
                } else {
                    if (!$('#switch-free-layout').is(':checked')) {
                        initGridSortable();
                    }
                }

                // Raise z-index on clicking/focusing any part of a card
                $(document).on('mousedown', '#dashboard-widgets .widget-item', function () {
                    if ($('#switch-free-layout').is(':checked')) {
                        maxZIndex++;
                        $(this).css('z-index', maxZIndex);
                    }
                });

                // Switch change listener
                $(document).on('change', '#switch-free-layout', function() {
                    const active = this.checked;
                    localStorage.setItem('switch_free_layout', active ? 'true' : 'false');
                    document.cookie = "switch_free_layout=" + (active ? 'true' : 'false') + "; path=/; max-age=" + (60 * 60 * 24 * 30);
                    updateRandomLayoutButtonVisibility();
                    if (active) {
                        destroyGridSortable();
                        $('#dashboard-widgets').removeClass('row').addClass('d-block free-layout-active');
                        applyWidgetSettings();
                        if (typeof initResizableWidgets === 'function') initResizableWidgets();
                        $('#dashboard-widgets .widget-item').each(function () {
                            const widget = $(this);
                            if (!widget.hasClass('widget-hidden') && widget.is(':visible')) {
                                widget.css({
                                    width: widget.outerWidth() + 'px',
                                    height: widget.outerHeight() + 'px'
                                });
                            }
                        });
                        saveDashboardConfig(true);
                    } else {
                        initGridSortable();
                        $('#dashboard-widgets').removeClass('d-block free-layout-active').addClass('row');
                        $('#dashboard-widgets .widget-item').removeClass('resizable-widget').css({
                            position: '',
                            left: '',
                            top: '',
                            width: '',
                            height: '',
                            flex: '',
                            maxWidth: '',
                            zIndex: '',
                            overflow: ''
                        }).find('.card, .carousel, .carousel-inner, .card-body, .tab-content').css({
                            height: '',
                            minHeight: '',
                            maxHeight: ''
                        });
                        $('.dashboard-resize-edge-e, .dashboard-resize-edge-s, .dashboard-resize-grip').remove();
                        applyWidgetSettings();
                        // Redraw standard layout
                        initMacControls();
                        saveDashboardConfig(true);
                        setTimeout(() => { window.dispatchEvent(new Event('resize')); }, 100);
                    }
                });

                $(document).on('pointerdown.gridResize', '#dashboard-widgets .grid-resize-grip', function (e) {
                    if ($('#switch-free-layout').is(':checked')) return;
                    e.preventDefault();
                    e.stopPropagation();

                    const widget = $(this).closest('.widget-item');
                    const container = $('#dashboard-widgets');
                    const startX = e.clientX + window.scrollX;
                    const startY = e.clientY + window.scrollY;
                    const startWidth = widget.outerWidth();
                    const startHeight = widget.outerHeight();
                    const colWidth = container.width() / 12;
                    let lastX = e.clientX;
                    let lastY = e.clientY;
                    let resizing = true;
                    widget.addClass('grid-resizing');

                    const applySize = function () {
                        const cols = Math.min(12, Math.max(gridMinCols, Math.round((startWidth + (lastX + window.scrollX - startX)) / colWidth)));
                        const height = Math.max(gridMinHeight, Math.round((startHeight + (lastY + window.scrollY - startY)) / gridRowStep) * gridRowStep);
                        if (String(cols) === widget.attr('data-grid-cols') && String(height) === widget.attr('data-grid-height')) return;

                            const classes = (widget.attr('class') || '').split(' ').filter(cls => cls && !/^col(-[a-z]+)?-\d+$/.test(cls));
                            classes.push('col-md-' + cols, 'col-xl-' + cols);
                            widget.attr('class', classes.join(' '))
                                .attr('data-grid-cols', cols)
                                .attr('data-grid-height', height)
                                .attr('data-grid-label', cols + '/12 × ' + height + 'px')
                                .addClass('grid-sized')
                                .css('height', height + 'px');
                            layoutDashboardGrid(true);
                    };

                    const edgeScroll = function () {
                        if (!resizing) return;
                        if (lastY > window.innerHeight - 70) window.scrollBy(0, 16);
                        else if (lastY < 70) window.scrollBy(0, -16);
                        applySize();
                        requestAnimationFrame(edgeScroll);
                    };
                    requestAnimationFrame(edgeScroll);

                    $(document)
                        .off('pointermove.gridResize')
                        .on('pointermove.gridResize', function (p) {
                            lastX = p.clientX;
                            lastY = p.clientY;
                            applySize();
                        })
                        .off('pointerup.gridResize pointercancel.gridResize')
                        .on('pointerup.gridResize pointercancel.gridResize', function () {
                            resizing = false;
                            $(document).off('pointermove.gridResize pointerup.gridResize pointercancel.gridResize');
                            widget.removeClass('grid-resizing').removeAttr('data-grid-label');
                            saveDashboardConfig();
                            setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 100);
                        });
                });

                const dashWidthOptions = [['', 'Varsayılan'], [3, '¼ · 3/12'], [4, '⅓ · 4/12'], [6, '½ · 6/12'], [8, '⅔ · 8/12'], [9, '¾ · 9/12'], [12, 'Tam · 12/12']];
                const dashHeightOptions = [['', 'Otomatik'], [120, '120 px'], [160, '160 px'], [200, '200 px'], [240, '240 px'], [280, '280 px'], [320, '320 px'], [360, '360 px'], [400, '400 px'], [480, '480 px'], [560, '560 px'], [640, '640 px']];

                function dashSizeSelect(kind, options) {
                    const $sel = $('<select class="dash-size-select" aria-label="' + (kind === 'cols' ? 'Kart genişliği' : 'Kart yüksekliği') + '"></select>').attr('data-kind', kind);
                    options.forEach(function (o) { $sel.append($('<option></option>').attr('value', o[0]).text(o[1])); });
                    return $sel;
                }

                function buildDashSizeControls() {
                    $('#dash-card-settings-list tr[data-widget]').each(function () {
                        const $tr = $(this);
                        $tr.find('.dash-size-cell').each(function () {
                            const $td = $(this);
                            if ($td.find('select').length) return;
                            const kind = $td.attr('data-kind');
                            $td.append(dashSizeSelect(kind, kind === 'cols' ? dashWidthOptions : dashHeightOptions));
                            $td.append('<span class="dash-size-fixed text-muted" style="display:none;font-size:12px;">Sabit alan</span>');
                        });
                    });
                }

                function setDashSizeValue(sel, value, suffix) {
                    if (value !== '' && !Array.prototype.some.call(sel.options, function (op) { return op.value === String(value); })) {
                        const opt = document.createElement('option');
                        opt.value = String(value);
                        opt.textContent = value + suffix;
                        sel.appendChild(opt);
                    }
                    sel.value = String(value);
                }

                function syncDashSizeControls() {
                    if (!$('#dash-card-settings-list select').length) return;
                    $('#dash-card-settings-list tr[data-widget]').each(function () {
                        const $row = $(this);
                        const widget = $('#' + $row.attr('data-widget'));
                        const sizable = widget.length > 0 && widget.closest('#dashboard-widgets').length > 0;
                        $row.find('select').toggle(sizable);
                        $row.find('.dash-size-fixed').toggle(!sizable);
                        setDashSizeValue($row.find('select.dash-size-select[data-kind="cols"]')[0], widget.attr('data-grid-cols') || '', '/12');
                        setDashSizeValue($row.find('select.dash-size-select[data-kind="height"]')[0], widget.attr('data-grid-height') || '', ' px');
                    });
                }

                function applyDashSize(widget, cols, height) {
                    if (window.DashGrid && window.DashGrid.active) {
                        window.DashGrid.setSize(widget[0], cols, height);
                        return;
                    }
                    const classes = (widget.attr('class') || '').split(' ').filter(cls => cls && !/^col(-[a-z]+)?-\d+$/.test(cls));
                    if (cols) {
                        classes.push('col-md-' + cols, 'col-xl-' + cols);
                        widget.attr('data-grid-cols', cols);
                    } else {
                        const defaults = widget.attr('data-default-width') || defaultWidgetWidthClasses[widget.attr('id')] || '';
                        if (defaults) classes.push(...defaults.split(' '));
                        widget.removeAttr('data-grid-cols');
                    }
                    widget.attr('class', classes.join(' '));
                    if (height) {
                        widget.attr('data-grid-height', height).addClass('grid-sized').css('height', height + 'px');
                    } else {
                        widget.removeAttr('data-grid-height').removeClass('grid-sized').css('height', '');
                    }
                    layoutDashboardGrid(true);
                    saveDashboardConfig();
                    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 100);
                }

                buildDashSizeControls();
                $(document).on('shown.bs.dropdown', '#dashboard-settings-toolbar .dropdown', function () {
                    if (window.DashGrid && window.DashGrid.active) window.DashGrid.renderMini(document.getElementById('dash-mini-map'));
                });
                $(document).on('show.bs.dropdown', '#dashboard-settings-toolbar .dropdown', function () {
                    buildDashSizeControls();
                    syncDashSizeControls();
                });
                $(document).on('change', '#dash-card-settings-list .dash-size-select', function () {
                    const $row = $(this).closest('tr');
                    const widget = $('#' + $row.attr('data-widget'));
                    if (!widget.length) return;
                    const cols = parseInt($row.find('select.dash-size-select[data-kind="cols"]').val(), 10) || 0;
                    const height = parseInt($row.find('select.dash-size-select[data-kind="height"]').val(), 10) || 0;
                    applyDashSize(widget, cols, height);
                });

                $(document).on('dblclick', '#dashboard-widgets .grid-resize-grip', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    const widget = $(this).closest('.widget-item');
                    widget.removeAttr('data-grid-cols data-grid-height').removeClass('grid-sized').css('height', '');
                    unpinGridWidget(widget[0]);
                    const defaults = widget.attr('data-default-width') || defaultWidgetWidthClasses[widget.attr('id')];
                    if (defaults) {
                        const classes = (widget.attr('class') || '').split(' ').filter(cls => cls && !/^col(-[a-z]+)?-\d+$/.test(cls));
                        classes.push(...defaults.split(' '));
                        widget.attr('class', classes.join(' '));
                    }
                    saveDashboardConfig();
                    layoutDashboardGrid(true);
                    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 100);
                });

                $(document).on('click', '#btn-random-layout', function () {
                    arrangeWidgetsRandomly();
                });

                let maxZIndex = 1100;

                // Card Movement Logic (Move like a Windows Desktop Window)
                $(document).on('mousedown touchstart', '#dashboard-widgets .widget-item .mac-title-bar, #dashboard-widgets .widget-item .card-header', function (e) {
                    if (!$('#switch-free-layout').is(':checked')) return;
                    if ($(e.target).closest('.mac-control, .btn, a, input, select, textarea, .custom-resize-handle, .dashboard-resize-grip').length) return;

                    let clientX = e.type.startsWith('touch') ? e.originalEvent.touches[0].clientX : e.clientX;
                    let clientY = e.type.startsWith('touch') ? e.originalEvent.touches[0].clientY : e.clientY;

                    const widget = $(this).closest('.widget-item');
                    maxZIndex++;

                    if (widget.css('position') !== 'absolute') {
                        const offset = widget.position();
                        widget.css({
                            'position': 'absolute',
                            'left': offset.left + 'px',
                            'top': offset.top + 'px',
                            'z-index': maxZIndex,
                            'flex': 'none',
                            'max-width': 'none'
                        });
                    } else {
                        widget.css('z-index', maxZIndex);
                    }

                    let startX = clientX;
                    let startY = clientY;
                    let initialLeft = parseFloat(widget.css('left')) || 0;
                    let initialTop = parseFloat(widget.css('top')) || 0;
                    let isMoving = true;

                    $(document).on('mousemove.widgetMove touchmove.widgetMove', function (e) {
                        if (!isMoving) return;
                        let moveX = e.type.startsWith('touch') ? e.originalEvent.touches[0].clientX : e.clientX;
                        let moveY = e.type.startsWith('touch') ? e.originalEvent.touches[0].clientY : e.clientY;
                        const newLeft = initialLeft + (moveX - startX);
                        const newTop = initialTop + (moveY - startY);

                        widget.css({
                            'left': newLeft + 'px',
                            'top': newTop + 'px'
                        });

                        // Dynamically increase container height as cards go down
                        const cardBottom = newTop + widget.outerHeight();
                        const container = $('#dashboard-widgets');
                        if (cardBottom > container.height()) {
                            container.css('min-height', (cardBottom + 100) + 'px');
                            localStorage.setItem('dashboard_container_height', (cardBottom + 100) + 'px');
                        }
                    });

                    $(document).on('mouseup.widgetMove touchend.widgetMove', function () {
                        if (isMoving) {
                            isMoving = false;
                            $(document).off('.widgetMove');
                            saveDashboardConfig();
                        }
                    });
                });

                // Apple/Mac Style Controls Logic — Premium iOS/macOS Design
                function initMacControls() {
                    $('#dashboard-widgets .widget-item').each(function() {
                        const widgetItem = $(this);
                        if (widgetItem.hasClass('widget-hidden') || widgetItem.attr('id') === 'widget-row-break') return;

                        // Target the first card or carousel inside the widget
                        let card = widgetItem.children('.card').first();
                        if (!card.length) card = widgetItem.find('.card').first();
                        if (!card.length) card = widgetItem.find('.carousel').first();
                        if (!card.length) return;

                        // Remove any existing mac-title-bar first (for idempotent re-init)
                        card.find('.mac-title-bar').remove();

                        // ── Title resolution ──────────────────────────────────────
                        const titleMap = {
                            'widget-ana-slider'              : 'Haberler & Duyurular',
                            'widget-personel-arac-ozet'      : 'Personel ve Araç Durumu',
                            'widget-personel-ozeti'          : 'Personel Durumu',
                            'widget-personel-ozet'           : 'Personel Durumu',
                            'widget-dogum-gunleri'           : 'Doğum Günleri',
                            'widget-arac-ozeti'              : 'Araç Durumu',
                            'widget-arac-ozet'               : 'Araç Durumu',
                            'widget-takvim-alarmlar'         : 'Görev & Evrak Takvimi',
                            'widget-gorev-evrak-takvimi'     : 'Görev & Evrak Takvimi',
                            'widget-bekleyen-talepler'       : 'Bekleyen Talepler',
                            'widget-gec-kalanlar'            : 'Geç Kalanlar',
                            'widget-nobetciler'              : 'Bugünkü Nöbetçiler',
                            'widget-talep-nobet-ozet'        : 'Nöbetçi ve Talep Özeti',
                            'widget-gunluk-muhurleme'        : 'Günlük Mühürleme',
                            'widget-gunluk-kesme-acma'       : 'Günlük Kesme/Açma',
                            'widget-gunluk-endeks-okuma'     : 'Endeks Okuma',
                            'widget-gunluk-sayac-degisimi'   : 'Sayaç Değişimi',
                            'widget-gunluk-kacak'            : 'Kaçak Kontrolü',
                            'widget-kacak-sayisi'            : 'Kaçak Sayısı',
                            'widget-ihbar-sayisi'            : 'İhbar Sayısı',
                            'widget-is-operasyonlari'        : 'İş Operasyonları',
                            'widget-izinliler'               : 'İzinli Personeller',
                            'widget-izindekiler'             : 'İzinde Olanlar',
                            'widget-aparat-kritik'           : 'Aparat Kritik Stok',
                            'widget-bildirimler'             : 'Görev & Bildirimler',
                            'widget-talepler'                : 'Talep Yönetimi',
                            'widget-yaklasan-gorevler'       : 'Yaklaşan Görevler',
                            'widget-endeks-karsilastirma'    : 'Endeks Karşılaştırma',
                            'widget-kesme-karsilastirma'     : 'Kesme/Açma Karşılaştırma',
                            'widget-is-turu-istatistikleri'  : 'İş Türü İstatistikleri',
                            'widget-is-emri-sonucu-istatistikleri': 'İş Emri Sonuçları'
                        };

                        const wId = widgetItem.attr('id') || '';
                        const existingHeader = card.children('.card-header').first();
                        const existingFinderShell = card.find('> .mac-title-bar .finder-tabs-shell').first();
                        if (existingFinderShell.length && wId !== 'widget-bildirimler') {
                            card.children('.card-body').first().prepend(existingFinderShell.removeClass('finder-tabs-shell-inbar'));
                        }
                        let titleText = titleMap[wId];

                        if (!titleText) {
                            // Try to pull from card header or first heading
                            if (existingHeader.length) {
                                titleText = existingHeader.find('h1,h2,h3,h4,h5,h6,strong,.card-title').first().text();
                            }
                            if (!titleText || titleText.trim() === '') {
                                titleText = card.find('h1,h2,h3,h4,h5,h6,strong,.stat-label,.card-title').first().text();
                            }
                        }

                        // Sanitise
                        titleText = (titleText || 'Bilgi Kartı')
                            .replace(/drag_handle/gi, '')
                            .replace(/^bx-[a-z0-9-]+/i, '')
                            .trim();
                        if (!titleText) titleText = 'Bilgi Kartı';

                        // ── Build the Mac title bar ───────────────────────────────
                        const $bar = $(`
                            <div class="mac-title-bar">
                                <div class="mac-controls">
                                    <div class="mac-control mac-close"    title="Kapat"></div>
                                    <div class="mac-control mac-minimize" title="Küçült"></div>
                                    <div class="mac-control mac-maximize" title="Tam Ekran"></div>
                                </div>
                                <span class="mac-title-text" data-fallback="${titleText}">${titleText}</span>
                                <div class="drag-handle-indicator">
                                    <i class="bx bx-move"></i>
                                </div>
                            </div>
                        `);

                        // ── Button handlers ───────────────────────────────────────
                        // Close (hide widget)
                        $bar.find('.mac-close').on('click', function(e) {
                            e.preventDefault(); e.stopPropagation();
                            if (typeof setWidgetVisibility === 'function') {
                                setWidgetVisibility(wId, false, { syncCheckbox: true });
                            }
                            if (typeof saveWidgetVisibility === 'function') {
                                saveWidgetVisibility();
                            }
                            if (typeof saveDashboardConfig === 'function') saveDashboardConfig();
                        });

                        // Minimize (collapse card body)
                        $bar.find('.mac-minimize').on('click', function(e) {
                            e.preventDefault(); e.stopPropagation();
                            if (window.DashGrid && window.DashGrid.active) {
                                window.DashGrid.toggleCollapse(widgetItem[0]);
                                return;
                            }
                            const collapsed = widgetItem.toggleClass('widget-collapsed').hasClass('widget-collapsed');
                            if (collapsed) {
                                widgetItem.data('restore-h', widgetItem.css('height'));
                                widgetItem.css({ height: '40px', minHeight: '40px', overflow: 'hidden' });
                            } else {
                                const rh = widgetItem.data('restore-h');
                                widgetItem.css({ height: (rh && rh !== '40px') ? rh : '', minHeight: '', overflow: '' });
                            }
                        });

                        // Maximize (fullscreen overlay)
                        $bar.find('.mac-maximize').on('click', function(e) {
                            e.preventDefault(); e.stopPropagation();
                            if (window.DashGrid && window.DashGrid.active) {
                                const nowMax = widgetItem.toggleClass('widget-maximized').hasClass('widget-maximized');
                                widgetItem.data('is-maximized', nowMax);
                                setTimeout(() => window.dispatchEvent(new Event('resize')), 100);
                                return;
                            }
                            const isMax = widgetItem.data('is-maximized');
                            if (isMax) {
                                widgetItem.css({
                                    position : widgetItem.data('mx-pos')    || '',
                                    left     : widgetItem.data('mx-left')   || '',
                                    top      : widgetItem.data('mx-top')    || '',
                                    width    : widgetItem.data('mx-width')  || '',
                                    height   : widgetItem.data('mx-height') || '',
                                    zIndex   : widgetItem.data('mx-z')      || ''
                                });
                                widgetItem.data('is-maximized', false);
                                widgetItem.removeClass('widget-maximized');
                            } else {
                                widgetItem.data('mx-pos',    widgetItem.css('position'));
                                widgetItem.data('mx-left',   widgetItem.css('left'));
                                widgetItem.data('mx-top',    widgetItem.css('top'));
                                widgetItem.data('mx-width',  widgetItem.css('width'));
                                widgetItem.data('mx-height', widgetItem.css('height'));
                                widgetItem.data('mx-z',      widgetItem.css('z-index'));
                                widgetItem.css({
                                    position: 'fixed',
                                    left: '0', top: '0',
                                    width: '100vw', height: '100vh',
                                    zIndex: 99999
                                });
                                widgetItem.data('is-maximized', true);
                                widgetItem.addClass('widget-maximized');
                                setTimeout(() => window.dispatchEvent(new Event('resize')), 100);
                            }
                        });

                        // ── Inject & clean up ─────────────────────────────────────
                        // Prepend bar to card
                        card.prepend($bar);

                        if (wId === 'widget-bildirimler') {
                            const toolbarShell = card.find('.finder-tabs-shell').first();
                            if (toolbarShell.length) {
                                const toolbarSlot = $('<div class="mac-toolbar-slot"></div>');
                                const toolbarClone = toolbarShell.clone(true, true);
                                toolbarClone.removeAttr('style').addClass('finder-tabs-shell-inbar');
                                toolbarSlot.append(toolbarClone);
                                $bar.find('.mac-controls').after(toolbarSlot);
                            }
                        }

                        // Hide original card-header only.
                        // Widget data values also use h4/h6 tags, so hiding all headings
                        // makes numeric content disappear after lazy rendering.
                        if (existingHeader.length) existingHeader.hide();

                        // Hide drag indicators/header elements that are not inside the new bar.
                        card.find(
                            '.card-title, .drag-handle, ' +
                            '.card-header, [class*="drag_handle"]'
                        ).filter(function() {
                            return $(this).closest('.mac-title-bar').length === 0;
                        }).hide();
                    });
                }

                // Card Resize Logic (Width)
                $(document).on('click', '.btn-resize-width', function (e) {
                    e.preventDefault();
                    const newWidth = $(this).data('width');
                    const widget = $(this).closest('.widget-item');

                    if (window.DashGrid && window.DashGrid.active) {
                        const gridCols = parseInt(String(newWidth).replace(/\D+/g, ''), 10) || 0;
                        const gridHeight = parseInt(widget.attr('data-grid-height'), 10) || 0;
                        window.DashGrid.setSize(widget[0], gridCols, gridHeight);
                        return;
                    }

                    widget.removeAttr('data-resized');
                    widget.css('width', '');

                    // Remove existing col- classes
                    const classes = widget.attr('class').split(' ');
                    const newClasses = classes.filter(c => !c.startsWith('col-'));
                    newClasses.push(newWidth);

                    widget.attr('class', newClasses.join(' '));
                    saveDashboardConfig();

                    // Trigger window resize to let charts adjust
                    setTimeout(() => {
                        window.dispatchEvent(new Event('resize'));
                    }, 100);
                });

                // Card Resize Logic (Height)
                $(document).on('click', '.btn-resize-height', function (e) {
                    e.preventDefault();
                    const newHeight = $(this).data('height');
                    const widget = $(this).closest('.widget-item');

                    if (window.DashGrid && window.DashGrid.active) {
                        const gridCols = parseInt(widget.attr('data-grid-cols'), 10) || 0;
                        window.DashGrid.setSize(widget[0], gridCols, parseInt(newHeight, 10) || 0);
                        return;
                    }

                    widget.removeAttr('data-resized');
                    widget.css('height', '');

                    const cardBody = widget.find('.card-body');
                    cardBody.css('height', newHeight);
                    saveDashboardConfig();

                    // Trigger window resize to let charts adjust
                    setTimeout(() => {
                        window.dispatchEvent(new Event('resize'));
                    }, 100);
                });

                $(document).on('mousedown', '.mac-control', function(e) {
                    e.stopPropagation();
                });

                function ensureAbsoluteWidgetPosition(widget) {
                    if (widget.css('position') !== 'absolute') {
                        const offset = widget.position();
                        widget.css({
                            position: 'absolute',
                            left: offset.left + 'px',
                            top: offset.top + 'px',
                            flex: 'none',
                            maxWidth: 'none'
                        });
                    }
                }

                function updateRandomLayoutButtonVisibility() {
                    $('#random-layout-row').toggle($('#switch-free-layout').is(':checked'));
                }

                function arrangeWidgetsRandomly() {
                    if (!$('#switch-free-layout').is(':checked')) return;

                    const container = $('#dashboard-widgets');
                    const visibleWidgets = container.find('.widget-item:visible').not('.widget-hidden, #widget-row-break').toArray();
                    if (!visibleWidgets.length) return;

                    const shuffled = visibleWidgets
                        .map(widget => ({ widget, sort: Math.random() }))
                        .sort((a, b) => a.sort - b.sort)
                        .map(item => item.widget);

                    const gap = 24;
                    const containerWidth = Math.max(container.innerWidth() || 0, 960);
                    let x = 0;
                    let y = 0;
                    let rowHeight = 0;
                    let localMaxZ = maxZIndex;

                    shuffled.forEach(function(element) {
                        const widget = $(element);
                        if (!widget.length) return;

                        ensureAbsoluteWidgetPosition(widget);

                        const width = Math.ceil(widget.outerWidth());
                        const height = Math.ceil(widget.outerHeight());

                        if (x > 0 && (x + width) > containerWidth) {
                            x = 0;
                            y += rowHeight + gap;
                            rowHeight = 0;
                        }

                        localMaxZ += 1;
                        widget.css({
                            position: 'absolute',
                            left: x + 'px',
                            top: y + 'px',
                            zIndex: localMaxZ,
                            flex: 'none',
                            maxWidth: 'none'
                        });

                        x += width + gap;
                        rowHeight = Math.max(rowHeight, height);
                    });

                    maxZIndex = localMaxZ;
                    container.css('min-height', (y + rowHeight + 120) + 'px');
                    localStorage.setItem('dashboard_container_height', (y + rowHeight + 120) + 'px');
                    saveDashboardConfig(true);
                    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 100);
                }

                // Rebuilt resize layer with pure JavaScript to ensure it always works without any UI plugin dependencies
                function initResizableWidgets() {
                    if (!$('#switch-free-layout').is(':checked')) return;
                    
                    const pageContent = $('#dashboard-page-content');
                    const savedSettings = getSavedDashboardSettings();

                    if (pageContent.length && pageContent.hasClass('dashboard-content-pending') && typeof window.__revealDashboard === 'function') {
                        window.__revealDashboard();
                    }

                    $('#dashboard-widgets .widget-item').each(function () {
                        const widget = $(this);
                        const id = widget.attr('id');
                        if (!id || id === 'widget-row-break' || widget.hasClass('widget-hidden')) return;
                        if (!widget.is(':visible') || widget.outerWidth() <= 0 || widget.outerHeight() <= 0) return;

                        const saved = savedSettings[id] || {};
                        const position = widget.position();
                        const currentLeft = parseFloat(widget.css('left'));
                        const currentTop = parseFloat(widget.css('top'));
                        const currentWidth = widget[0].style.width;
                        const currentHeight = widget[0].style.height;
                        const savedLeft = cleanDashboardCssValue(saved.left, true);
                        const savedTop = cleanDashboardCssValue(saved.top, true);
                        const savedWidth = (saved.width && saved.width.indexOf('col-') === -1) ? cleanDashboardCssValue(saved.width) : '';
                        const savedHeight = cleanDashboardCssValue(saved.height);

                        widget.addClass('resizable-widget').css({
                            position: 'absolute',
                            left: savedLeft || (Number.isFinite(currentLeft) ? currentLeft + 'px' : position.left + 'px'),
                            top: savedTop || (Number.isFinite(currentTop) ? currentTop + 'px' : position.top + 'px'),
                            width: savedWidth || (currentWidth && currentWidth !== '0px' ? currentWidth : widget.outerWidth() + 'px'),
                            height: savedHeight || (currentHeight && currentHeight !== '0px' && currentHeight !== 'auto' ? currentHeight : 'auto'),
                            zIndex: saved.zIndex || widget.css('z-index') || 100,
                            flex: 'none',
                            maxWidth: 'none',
                            overflow: 'visible'
                        });

                        widget.find('.card, .carousel, .carousel-inner, .card-body, .tab-content').css({
                            height: '100%',
                            minHeight: '0',
                            maxHeight: 'none'
                        });

                        if (widget.find('.dashboard-resize-edge-e').length === 0) {
                            widget.append('<div class="dashboard-resize-edge-e" style="position: absolute; width: 6px; top: 0; right: -3px; bottom: 0; cursor: e-resize; z-index: 1051; pointer-events: auto !important;" title="Sağa Boyutlandır"></div>');
                        }
                        if (widget.find('.dashboard-resize-edge-s').length === 0) {
                            widget.append('<div class="dashboard-resize-edge-s" style="position: absolute; height: 6px; left: 0; right: 0; bottom: -3px; cursor: s-resize; z-index: 1051; pointer-events: auto !important;" title="Aşağı Boyutlandır"></div>');
                        }
                        if (widget.find('.dashboard-resize-grip').length === 0) {
                            widget.append('<div class="dashboard-resize-grip" style="position: absolute; width: 14px; height: 14px; bottom: -3px; right: -3px; cursor: se-resize; z-index: 1051; background: transparent; pointer-events: auto !important;" title="Çapraz Boyutlandır"></div>');
                        }
                    });

                    restoreFreeLayoutSettings();

                    $(document)
                        .off('mousedown.widgetResize touchstart.widgetResize', '.dashboard-resize-grip, .dashboard-resize-edge-e, .dashboard-resize-edge-s')
                        .on('mousedown.widgetResize touchstart.widgetResize', '.dashboard-resize-grip, .dashboard-resize-edge-e, .dashboard-resize-edge-s', function (e) {
                            e.preventDefault();
                            e.stopPropagation();

                            const handle = $(this);
                            const widget = handle.closest('.widget-item');
                            const isTouch = e.type.startsWith('touch');
                            const startX = isTouch ? e.originalEvent.touches[0].clientX : e.clientX;
                            const startY = isTouch ? e.originalEvent.touches[0].clientY : e.clientY;
                            const startWidth = widget.outerWidth();
                            const startHeight = widget.outerHeight();
                            const minWidth = 180;
                            const minHeight = 120;

                            const isE = handle.hasClass('dashboard-resize-edge-e');
                            const isS = handle.hasClass('dashboard-resize-edge-s');
                            const isSE = handle.hasClass('dashboard-resize-grip');

                            widget.addClass('dashboard-resizing');

                            $(document)
                                .off('mousemove.widgetResize touchmove.widgetResize')
                                .on('mousemove.widgetResize touchmove.widgetResize', function (moveEvent) {
                                    const moveIsTouch = moveEvent.type.startsWith('touch');
                                    const movePoint = moveIsTouch ? moveEvent.originalEvent.touches[0] : moveEvent;
                                    if (!movePoint) return;

                                    let newWidth = startWidth;
                                    let newHeight = startHeight;

                                    if (isE || isSE) {
                                        newWidth = Math.max(minWidth, startWidth + (movePoint.clientX - startX));
                                    }
                                    if (isS || isSE) {
                                        newHeight = Math.max(minHeight, startHeight + (movePoint.clientY - startY));
                                    }

                                    widget.css({
                                        width: newWidth + 'px',
                                        height: newHeight + 'px'
                                    });

                                    widget.find('.card, .carousel, .carousel-inner, .card-body, .tab-content').css({
                                        height: '100%',
                                        minHeight: '0',
                                        maxHeight: 'none'
                                    });
                                })
                                .off('mouseup.widgetResize touchend.widgetResize')
                                .on('mouseup.widgetResize touchend.widgetResize', function () {
                                    $(document).off('mousemove.widgetResize touchmove.widgetResize mouseup.widgetResize touchend.widgetResize');
                                    widget.removeClass('dashboard-resizing');
                                    widget.attr('data-resized', 'true');
                                    saveDashboardConfig();
                                    setTimeout(function () { window.dispatchEvent(new Event('resize')); }, 100);
                                });
                        });
                    if (typeof initMacControls === 'function') initMacControls();
                }

                let savedFreeLayout = localStorage.getItem('switch_free_layout');
                if (savedFreeLayout === null) {
                    savedFreeLayout = 'false';
                    localStorage.setItem('switch_free_layout', 'false');
                }
                document.cookie = "switch_free_layout=" + savedFreeLayout + "; path=/; max-age=" + (60 * 60 * 24 * 30);
                const isFreeLayoutActive = false;
                localStorage.setItem('switch_free_layout', 'false');
                $('#switch-free-layout').prop('checked', isFreeLayoutActive);
                updateRandomLayoutButtonVisibility();
                if (isFreeLayoutActive) {
                    destroyGridSortable();
                    $('#dashboard-widgets').addClass('free-layout-active').removeClass('row').addClass('d-block');
                    applyWidgetSettings();
                    applySavedWidgetOrder();
                    initResizableWidgets();
                    setTimeout(initResizableWidgets, 300);
                } else {
                    const dashGridOn = !!(window.DashGrid && window.DashGrid.active);
                    if (!dashGridOn) initGridSortable();
                    $('#dashboard-widgets').removeClass('free-layout-active').toggleClass('row', !dashGridOn).removeClass('d-block');
                    applyWidgetSettings();
                    applySavedWidgetOrder();
                    // Mac controls are called inside applyWidgetSettings
                }


                // Reset Dashboard Logic
                $('#btn-reset-dashboard').on('click', function () {
                    Swal.fire({
                        title: 'Emin misiniz?',
                        text: "Tüm kart yerleşimleri ve genişlikleri varsayılan ayarlara dönecektir.",
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#3085d6',
                        cancelButtonColor: '#d33',
                        confirmButtonText: 'Evet, Sıfırla',
                        cancelButtonText: 'İptal'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            // Clear cookies
                            const cookieOptions = "; path=/; max-age=0; expires=Thu, 01 Jan 1970 00:00:00 UTC;";
                            document.cookie = "dashboard_order=" + cookieOptions;
                            document.cookie = "dashboard_settings=" + cookieOptions;
                            document.cookie = "switch_free_layout=" + cookieOptions;
                            
                            // Clear localStorage
                            localStorage.removeItem('dashboard_widget_settings');
                            localStorage.removeItem('dashboard_order');
                            localStorage.removeItem('dashboard_container_height');
                            localStorage.removeItem('switch_free_layout');
                            localStorage.removeItem('dashboard_widget_visibility');
                            
                            // Notify server to reset database settings
                            $.ajax({
                                url: 'views/home/api.php',
                                type: 'POST',
                                data: {
                                    action: 'save-dashboard-settings',
                                    settings: '{}',
                                    order: '[]',
                                    is_free: 'false'
                                },
                                complete: function() {
                                    location.reload();
                                }
                            });
                        }
                    });
                });
                // Operasyonel İstatistikler Local Toggle Logic
                $(document).on('click', '.stats-local-btn', function () {
                    const mode = $(this).data('mode');
                    const cardBody = $(this).closest('.card-body');
                    const statValue = cardBody.find('.stat-value');

                    // Update local buttons state
                    cardBody.find('.stats-local-btn').removeClass('active');
                    $(this).addClass('active');

                    // Update data
                    const newValue = parseInt(statValue.data(mode)) || 0;
                    const label = statValue.data('label-' + mode);
                    const subtext = statValue.data('sub-' + mode);

                    cardBody.find('.stat-label').text(label);
                    if (statValue.length) {
                        const oldValue = parseInt(statValue.text().replace(/[^0-9]/g, '')) || 0;
                        animateValue(statValue[0], oldValue, newValue, 800);
                    }

                    cardBody.find('.stat-local-value').each(function () {
                        const valEl = $(this);
                        const valNew = parseInt(valEl.data(mode)) || 0;
                        const valOld = parseInt(valEl.text().replace(/[^0-9]/g, '')) || 0;
                        animateValue(valEl[0], valOld, valNew, 800);
                    });
                });

                function formatDashboardTimestamp(timestamp) {
                    if (!timestamp) return '-';
                    const normalized = String(timestamp).replace(' ', 'T');
                    const dt = new Date(normalized);
                    if (Number.isNaN(dt.getTime())) return '-';
                    return dt.toLocaleString('tr-TR', {
                        day: '2-digit',
                        month: '2-digit',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit'
                    });
                }

                function updateOperationalWidget(widgetId, dailyValue, monthlyValue, lastUpdate, updatedByUser) {
                    const cardBody = document.querySelector(`#${widgetId} .card-body`);
                    if (!cardBody) return;

                    const statValueEl = cardBody.querySelector('.stat-value');
                    if (!statValueEl) return;

                    const safeDaily = Number.isFinite(Number(dailyValue)) ? Number(dailyValue) : 0;
                    const safeMonthly = Number.isFinite(Number(monthlyValue)) ? Number(monthlyValue) : 0;

                    statValueEl.dataset.daily = safeDaily;
                    statValueEl.dataset.monthly = safeMonthly;

                    const activeMode = cardBody.querySelector('.stats-local-btn.active')?.dataset.mode === 'monthly' ? 'monthly' : 'daily';
                    const nextValue = activeMode === 'monthly' ? safeMonthly : safeDaily;
                    const currentValue = parseInt((statValueEl.textContent || '0').replace(/[^0-9]/g, ''), 10) || 0;

                    const labelEl = cardBody.querySelector('.stat-label');
                    const subtextEl = cardBody.querySelector('.stat-subtext');
                    if (labelEl) {
                        labelEl.textContent = activeMode === 'monthly'
                            ? (statValueEl.dataset.labelMonthly || labelEl.textContent)
                            : (statValueEl.dataset.labelDaily || labelEl.textContent);
                    }
                    if (subtextEl) {
                        subtextEl.textContent = activeMode === 'monthly'
                            ? (statValueEl.dataset.subMonthly || subtextEl.textContent)
                            : (statValueEl.dataset.subDaily || subtextEl.textContent);
                    }

                    animateValue(statValueEl, currentValue, nextValue, 700);

                    const updateEl = cardBody.querySelector('.last-update-value');
                    if (updateEl) {
                        updateEl.textContent = formatDashboardTimestamp(lastUpdate);
                    }

                    const userEl = cardBody.querySelector('.last-update-user-value');
                    if (userEl) {
                        userEl.textContent = updatedByUser || '-';
                    }
                }

                function opsReadStore(name) {
                    try {
                        const stored = JSON.parse(localStorage.getItem(OPS_STORE_PREFIX + name) || 'null');
                        return stored && stored.day === window.HOME_DASH_CFG.today ? stored.data : null;
                    } catch (e) { return null; }
                }

                function opsWriteStore(name, data) {
                    try {
                        localStorage.setItem(OPS_STORE_PREFIX + name, JSON.stringify({ day: window.HOME_DASH_CFG.today, data: data }));
                    } catch (e) {}
                }

                function loadOperationalStats(force = false) {
                    const $card = $('#widget-is-operasyonlari .stat-card');
                    if (!$card.length) return $.Deferred().resolve().promise();

                    let ready = force || window.HOME_DASH_CFG.opsHazir === true;
                    if (!ready) {
                        const stored = opsReadStore('stats');
                        if (stored) {
                            try { renderOperationalStats(stored); ready = true; } catch (e) { console.error('Operasyon istatistikleri çizilemedi', e); }
                        }
                    }
                    if (!ready) {
                        $card.addClass('is-loading');
                        if (!$card.find('.card-loading-overlay').length) {
                            $card.append('<div class="card-loading-overlay"><div class="spinner-border text-primary" role="status"></div></div>');
                        }
                    }

                    const prefetched = !force && window.__homePrefetch ? window.__homePrefetch.take({ action: 'batch-load-all', stats: 'only' }) : null;
                    return (prefetched || $.ajax({
                        url: 'views/home/api.php',
                        type: 'POST',
                        data: { action: 'batch-load-all', stats: 'only', force: force }
                    })).done(function (response) {
                        try {
                            const res = typeof response === 'object' ? response : JSON.parse(response);
                            if (res.status !== 'success' || !res.stats) return;
                            renderOperationalStats(res.stats);
                            opsWriteStore('stats', res.stats);
                        } catch (e) { console.error('Operasyon istatistikleri çizilemedi', e); }
                    }).always(function () {
                        if (!ready) $card.removeClass('is-loading');
                    });
                }

                function initDashboard() {
                    const lazyWidgets = document.querySelectorAll('[data-lazy-load="true"]');
                    
                    const showContent = function() {
                        if (typeof window.__revealDashboard === 'function') window.__revealDashboard();
                    };

                    // 1. Client-Side Cache (Instant Feel)
                    const isFreeLayout = $('#switch-free-layout').is(':checked');
                    const cacheKey = 'dashboard_cache_v13_' + window.HOME_DASH_CFG.userId + (isFreeLayout ? '_free' : '_grid');
                    const cachedData = localStorage.getItem(cacheKey);
                    const renderedFromCache = {};
                    
                    if (cachedData) {
                        try {
                            const data = JSON.parse(cachedData);
                            if (data.results) {
                                Object.keys(data.results).forEach(id => {
                                    const $el = $('#' + id);
                                    if ($el.length && $el.hasClass('lazy-widget')) {
                                        $el.replaceWith(data.results[id]);
                                        renderedFromCache[id] = data.results[id];
                                    }
                                });
                                if (typeof applyWidgetSettings === 'function') applyWidgetSettings();
                                if (typeof initResizableWidgets === 'function') initResizableWidgets();
                                // MUST call initMacControls after widgets are in DOM
                                if (typeof initMacControls === 'function') initMacControls();
                            }
                            // Cache exists, show content IMMEDIATELY
                            showContent();
                            // Final pass after paint
                            setTimeout(function() {
                                if (typeof initMacControls === 'function') initMacControls();
                                if (typeof restoreFreeLayoutSettings === 'function') restoreFreeLayoutSettings();
                            }, 250);
                        } catch(e) { console.error("Cache render error", e); }
                    }

                    const widgetIds = [];
                    const widths = [];
                    const widgetVisibility = JSON.parse(localStorage.getItem('dashboard_widget_visibility') || '{}');

                    lazyWidgets.forEach(widget => {
                        const isVisible = widgetVisibility[widget.id] !== false;
                        if (!isVisible) {
                            setWidgetVisibility(widget.id, false, { syncCheckbox: true });
                            return;
                        }

                        const widthStr = $(widget).attr('class') || '';
                        const width = widthStr.split(' ').filter(c => /^col(-[a-z]+)?-\d+$/.test(c)).join(' ') || 'col-md-6';
                        widgetIds.push(widget.id);
                        widths.push(width);
                    });

                    if (!widgetIds.length) {
                        showContent();
                        return $.Deferred().resolve().promise();
                    }

                    const prefetchedBatch = window.__homePrefetch ? window.__homePrefetch.take({ action: 'batch-load-all', widgets: widgetIds }) : null;
                    return (prefetchedBatch || $.ajax({
                        url: 'views/home/api.php',
                        type: 'POST',
                        data: { 
                            action: 'batch-load-all',
                            stats: '0',
                            widgets: widgetIds,
                            widths: widths,
                            force: false
                        }
                    })).done(function (response) {
                        try {
                            const res = typeof response === 'object' ? response : JSON.parse(response);
                            if (res.status === 'success') {
                                try {
                                    Object.keys(localStorage).forEach(function (k) {
                                        if (k.indexOf('dashboard_cache_') === 0 && k.indexOf('dashboard_cache_v13_') !== 0) localStorage.removeItem(k);
                                    });
                                    localStorage.setItem(cacheKey, JSON.stringify({
                                        results: res.results,
                                        time: Date.now()
                                    }));
                                } catch (storageErr) {
                                    try { localStorage.removeItem(cacheKey); } catch (e) {}
                                }

                                // Render Widgets
                                let replacedCount = 0;
                                if (res.results) {
                                    Object.keys(res.results).forEach(widgetId => {
                                        const $el = $('#' + widgetId);
                                        if (!$el.length) return;
                                        if (renderedFromCache[widgetId] === res.results[widgetId] && !$el.hasClass('lazy-widget')) return;
                                        $el.replaceWith(res.results[widgetId]);
                                        replacedCount++;
                                    });
                                }
                                widgetIds.forEach(widgetId => {
                                    const $pending = $('#' + widgetId + '.lazy-widget');
                                    if ($pending.length) {
                                        $pending.remove();
                                        replacedCount++;
                                    }
                                });

                                if (replacedCount === 0) {
                                    showContent();
                                    return;
                                }

                                setTimeout(() => {
                                    window.dispatchEvent(new Event('resize'));
                                    if (window.feather) feather.replace();
                                    if (typeof applyWidgetSettings === 'function') applyWidgetSettings();
                                    if (typeof initResizableWidgets === 'function') initResizableWidgets();
                                    if (typeof initMacControls === 'function') initMacControls();
                                    // Data loaded, ensure content is shown
                                    showContent();
                                    // Extra delayed pass in case of slow render
                                    setTimeout(function() {
                                        if (typeof initMacControls === 'function') initMacControls();
                                        if (typeof restoreFreeLayoutSettings === 'function') restoreFreeLayoutSettings();
                                    }, 400);
                                }, 150);
                            }
                        } catch (err) { console.error('Dashboard init error:', err); }
                    });
                }

                function renderOperationalStats(stats) {
                    const daily = stats.daily || {};
                    const monthly = stats.monthly || {};
                    const lastUpdate = stats.last_update || {};

                    opsUpdateStats(daily, monthly, lastUpdate);
                }

                function refreshOperationalStats() { return loadOperationalStats(true); }

                const OPS_STORE_PREFIX = 'dashboard_ops_v1_' + window.HOME_DASH_CFG.userIdInt + '_' + window.HOME_DASH_CFG.firmaKoduInt + '_';
                const OPS_MODE_KEY = 'dashboard_ops_mode_' + window.HOME_DASH_CFG.userIdInt;
                const opsNumberFmt = new Intl.NumberFormat('tr-TR');
                let opsContractData = opsReadStore('contract');
                let opsContractFresh = false;
                let opsContractLoading = null;

                function opsSetNumber(el, value) {
                    if (!el) return;
                    const end = Number(value) || 0;
                    const start = parseInt(String(el.textContent || '0').replace(/[^0-9]/g, ''), 10) || 0;
                    if (start === end) { el.textContent = opsNumberFmt.format(end); return; }
                    let t0 = null;
                    const step = (ts) => {
                        if (!t0) t0 = ts;
                        const p = Math.min((ts - t0) / 600, 1);
                        el.textContent = opsNumberFmt.format(Math.round(start + (end - start) * p));
                        if (p < 1) window.requestAnimationFrame(step);
                    };
                    window.requestAnimationFrame(step);
                }

                function opsCurrentMode() {
                    const active = document.querySelector('#widget-is-operasyonlari .ops-mode-btn.is-active');
                    return active ? active.dataset.mode : 'daily';
                }

                function opsRenderPeriod(mode) {
                    const root = document.getElementById('widget-is-operasyonlari');
                    if (!root) return;
                    const isContract = mode === 'contract';
                    const items = Array.from(root.querySelectorAll('.ops-item'));
                    const totals = { value: 0, rateSum: 0, rateCount: 0 };
                    const values = {};

                    items.forEach((item) => {
                        const num = item.querySelector('.ops-num');
                        const sub = item.querySelector('.ops-sub');
                        const last = item.querySelector('.ops-last');
                        const contractBox = item.querySelector('.ops-contract');
                        const rate = item.querySelector('.ops-rate');
                        const split = item.querySelector('.ops-contract-split');
                        if (!isContract) {
                            const v = Number(num.dataset[mode]) || 0;
                            values[item.dataset.key] = v;
                            totals.value += v;
                            opsSetNumber(num, v);
                            if (sub) {
                                sub.classList.remove('d-none');
                                const subNum = sub.querySelector('.ops-sub-num');
                                opsSetNumber(subNum, subNum.dataset[mode]);
                            }
                            if (last) last.classList.remove('d-none');
                            contractBox.classList.add('d-none');
                            item.querySelector('.ops-contract-text').classList.add('d-none');
                            rate.classList.add('d-none');
                            return;
                        }
                        if (sub) sub.classList.add('d-none');
                        if (last) last.classList.add('d-none');
                        const data = opsContractData && opsContractData.items ? opsContractData.items[item.dataset.key] : null;
                        rate.classList.remove('d-none');
                        if (!data) {
                            num.textContent = '-';
                            rate.textContent = '';
                            contractBox.classList.remove('d-none');
                            contractBox.querySelector('.ops-mini-fill').style.width = '0%';
                            split.classList.add('d-none');
                            item.querySelector('.ops-contract-text').classList.remove('d-none');
                            item.querySelector('.ops-contract-text').textContent = opsContractLoading ? 'Yükleniyor…' : 'Sözleşme hedefi yok';
                            return;
                        }
                        const oran = Number(data.oran) || 0;
                        totals.value += Number(data.yapilan) || 0;
                        totals.rateSum += Math.min(Math.max(oran, 0), 100);
                        totals.rateCount++;
                        opsSetNumber(num, data.yapilan);
                        rate.textContent = '%' + oran.toLocaleString('tr-TR', { maximumFractionDigits: 1 });
                        contractBox.classList.remove('d-none');
                        contractBox.querySelector('.ops-mini-fill').style.width = Math.min(Math.max(oran, 0), 100) + '%';
                        const text = item.querySelector('.ops-contract-text');
                        text.classList.remove('d-none');
                        text.textContent = 'Kalan ' + opsNumberFmt.format(data.kalan || 0);
                        text.title = 'Hedef ' + opsNumberFmt.format(data.hedef || 0);
                        split.classList.remove('d-none');
                        split.textContent = 'Hakediş ' + opsNumberFmt.format(data.hakedis || 0) + ' + Güncel ' + opsNumberFmt.format(data.guncel || 0);
                    });

                    opsSetNumber(root.querySelector('.ops-total-num'), totals.value);
                    const periodLabel = root.querySelector('.ops-total-period');
                    if (periodLabel) periodLabel.textContent = isContract ? 'Sözleşme Dönemi' : (mode === 'monthly' ? 'Bu Ay' : 'Bugün');
                    root.classList.toggle('is-contract', isContract);

                    const contractBar = root.querySelector('.ops-bar-contract');
                    const contractTrack = root.querySelector('.ops-bar-track');
                    if (contractTrack) contractTrack.classList.toggle('d-none', !isContract);
                    root.querySelectorAll('.ops-bar-seg').forEach((seg) => {
                        seg.classList.toggle('d-none', isContract);
                        if (!isContract) {
                            const v = values[seg.dataset.key] || 0;
                            seg.style.width = (totals.value > 0 ? (v / totals.value * 100) : 0) + '%';
                            seg.title = seg.getAttribute('title').split(':')[0] + ': ' + opsNumberFmt.format(v);
                        }
                    });
                    if (contractBar) {
                        const pct = totals.rateCount > 0 ? totals.rateSum / totals.rateCount : 0;
                        contractBar.style.width = pct + '%';
                        contractBar.title = 'Kalemlerin ortalama gerçekleşmesi: %' + pct.toLocaleString('tr-TR', { maximumFractionDigits: 1 });
                    }

                    window.requestAnimationFrame(function () { window.dispatchEvent(new Event('resize')); });

                    const note = root.querySelector('.ops-contract-note');
                    if (!note) return;
                    if (!isContract) { note.textContent = mode === 'monthly' ? 'Bu ay yapılan işlerin dağılımı' : 'Bugün yapılan işlerin dağılımı'; return; }
                    const period = opsContractData ? opsContractData.period : null;
                    if (opsContractLoading && !opsContractData) {
                        note.textContent = 'Sözleşme verileri yükleniyor…';
                    } else if (!period) {
                        note.textContent = opsContractData ? 'Aktif sözleşme veya hedef miktar bulunamadı.' : 'Sözleşme verileri alınamadı.';
                    } else {
                        note.textContent = '';
                        const label = document.createElement('span');
                        label.textContent = 'Sözleşme dönemi: ';
                        const range = document.createElement('b');
                        range.textContent = (period.start || '-') + ' – ' + (period.end || '-');
                        note.append(label, range);
                        if (period.last_hakedis) {
                            const lh = document.createElement('span');
                            lh.textContent = ' · Son hakediş: ';
                            const lhb = document.createElement('b');
                            lhb.textContent = period.last_hakedis;
                            note.append(lh, lhb);
                        }
                    }
                }

                function opsLoadContract(force = false) {
                    if (opsContractLoading) return opsContractLoading;
                    if (opsContractFresh && !force) return $.Deferred().resolve().promise();
                    opsContractLoading = $.ajax({
                        url: 'views/home/api.php',
                        type: 'POST',
                        dataType: 'json',
                        data: { action: 'get-operasyon-donem' }
                    }).done(function (res) {
                        if (res && res.status === 'success') {
                            opsContractData = res.data || { period: null, items: {} };
                            opsContractFresh = true;
                            opsWriteStore('contract', opsContractData);
                        }
                    }).always(function () {
                        opsContractLoading = null;
                        if (opsCurrentMode() === 'contract') opsRenderPeriod('contract');
                    });
                    return opsContractLoading;
                }

                function opsSetMode(mode) {
                    const root = document.getElementById('widget-is-operasyonlari');
                    if (!root) return;
                    const btn = root.querySelector('.ops-mode-btn[data-mode="' + mode + '"]');
                    if (!btn) mode = 'daily';
                    root.querySelectorAll('.ops-mode-btn').forEach((b) => {
                        const on = b.dataset.mode === mode;
                        b.classList.toggle('is-active', on);
                        b.setAttribute('aria-pressed', on ? 'true' : 'false');
                    });
                    try { localStorage.setItem(OPS_MODE_KEY, mode); } catch (e) {}
                    opsRenderPeriod(mode);
                    if (mode === 'contract') opsLoadContract();
                }

                function opsUpdateStats(daily, monthly, lastUpdate) {
                    const root = document.getElementById('widget-is-operasyonlari');
                    if (!root) return;
                    root.querySelectorAll('.ops-item').forEach((tile) => {
                        const stat = tile.dataset.stat;
                        const num = tile.querySelector('.ops-num');
                        if (stat in daily) num.dataset.daily = Number(daily[stat]) || 0;
                        if (stat in monthly) num.dataset.monthly = Number(monthly[stat]) || 0;
                        const sub = tile.querySelector('.ops-sub');
                        if (sub) {
                            const subStat = sub.dataset.subStat;
                            const subNum = sub.querySelector('.ops-sub-num');
                            if (subStat in daily) subNum.dataset.daily = Number(daily[subStat]) || 0;
                            if (subStat in monthly) subNum.dataset.monthly = Number(monthly[subStat]) || 0;
                        }
                        const last = tile.querySelector('.ops-last[data-update-key]');
                        if (last) {
                            const key = last.dataset.updateKey;
                            if (key in lastUpdate) last.querySelector('.last-update-value').textContent = formatDashboardTimestamp(lastUpdate[key]);
                            if ((key + '_user') in lastUpdate) last.querySelector('.last-update-user-value').textContent = lastUpdate[key + '_user'] || '-';
                        }
                    });
                    opsRenderPeriod(opsCurrentMode());
                }

                $(document).on('click', '#widget-is-operasyonlari .ops-mode-btn', function () {
                    opsSetMode(this.dataset.mode);
                });

                $(document).on('click', '#widget-is-operasyonlari .ops-sync-all', async function () {
                    const $btn = $(this);
                    if ($btn.hasClass('syncing')) return;
                    const $card = $btn.closest('.card');
                    const today = window.HOME_DASH_CFG.today;
                    const firmaKodu = window.HOME_DASH_CFG.firmaKoduInt;
                    const steps = [
                        { action: 'online-icmal-sorgula', active_tab: '', label: 'Endeks Okuma' },
                        { action: 'online-puantaj-sorgula', active_tab: 'kesme', label: 'Kesme / Açma' },
                        { action: 'online-puantaj-sorgula', active_tab: 'muhurleme', label: 'Mühürleme' },
                        { action: 'online-sayac-degisim-sorgula', active_tab: 'sokme_takma', label: 'Sayaç Değişimi' }
                    ];
                    $btn.addClass('syncing').prop('disabled', true).find('i').addClass('bx-spin');
                    $card.addClass('is-loading');
                    if (!$card.find('.card-loading-overlay').length) {
                        $card.append('<div class="card-loading-overlay"><div class="spinner-border text-primary" role="status"></div></div>');
                    }
                    const lines = [];
                    let errors = 0;
                    for (const step of steps) {
                        try {
                            const raw = await $.ajax({
                                url: 'views/puantaj/api.php',
                                type: 'POST',
                                dataType: 'text',
                                data: { action: step.action, active_tab: step.active_tab, baslangic_tarihi: today, bitis_tarihi: today, ilk_firma: firmaKodu, son_firma: firmaKodu }
                            });
                            let res = null;
                            try { res = JSON.parse(raw); } catch (parseErr) { res = null; }
                            if (res && res.status === 'success') {
                                lines.push('<b>' + step.label + ':</b> ' + (Number(res.yeni_kayit) || 0) + ' yeni kayıt');
                            } else {
                                errors++;
                                lines.push('<b>' + step.label + ':</b> <span class="text-danger">sorgulanamadı</span>');
                            }
                        } catch (err) {
                            errors++;
                            lines.push('<b>' + step.label + ':</b> <span class="text-danger">bağlantı hatası</span>');
                        }
                    }
                    opsContractFresh = false;
                    const done = function () {
                        $btn.removeClass('syncing').prop('disabled', false).find('i').removeClass('bx-spin');
                        $card.removeClass('is-loading');
                        if (opsCurrentMode() === 'contract') opsLoadContract(true);
                        Swal.fire({
                            icon: errors === steps.length ? 'error' : (errors ? 'warning' : 'success'),
                            title: errors ? 'Sorgulama kısmen tamamlandı' : 'Sorgulama Başarılı',
                            html: lines.join('<br>'),
                            timer: errors ? undefined : 2500,
                            showConfirmButton: !!errors
                        });
                    };
                    refreshOperationalStats().always(done);
                });

                (function () {
                    let savedMode = 'daily';
                    try { savedMode = localStorage.getItem(OPS_MODE_KEY) || 'daily'; } catch (e) {}
                    if (savedMode !== 'daily') opsSetMode(savedMode);
                })();

                loadOperationalStats();
                initDashboard();

                // Online API Sync Logic
                $(document).on('click', '.btn-api-sync', function (e) {
                    e.preventDefault();
                    const $btn = $(this);
                    const $card = $btn.closest('.card');
                    const $icon = $btn.find('i');
                    const action = $btn.data('action');
                    const today = window.HOME_DASH_CFG.today;
                    const firmaKodu = window.HOME_DASH_CFG.firmaKoduRaw;

                    if ($btn.hasClass('syncing')) return;

                    $btn.addClass('syncing');
                    $icon.addClass('bx-spin text-primary');

                    // Kartı loading moduna al
                    if ($card.length) {
                        $card.addClass('is-loading');
                        if (!$card.find('.card-loading-overlay').length) {
                            $card.append('<div class="card-loading-overlay"><div class="spinner-border text-primary" role="status"></div></div>');
                        }
                    }

                    $.ajax({
                        url: 'views/puantaj/api.php',
                        type: 'POST',
                        data: {
                            action: action,
                            active_tab: $(this).data(
                                'active-tab') || '',
                            baslangic_tarihi: today,
                            bitis_tarihi: today,
                            ilk_firma: firmaKodu,
                            son_firma: firmaKodu
                        },
                        success: function (response) {
                            $btn.removeClass('syncing');
                            $icon.removeClass('bx-spin text-primary');

                            try {
                                const res = typeof response === 'object' ? response : JSON.parse(response);
                                if (res.status === 'success') {
                                    let msg = res.message || (res.yeni_kayit || 0) + ' adet yeni kayıt eklendi.';
                                    if (res.eksik_zimmetler && Object.keys(res.eksik_zimmetler).length > 0) {
                                        msg += '<br><br><span class="text-danger fw-bold">⚠️ Aparat Zimmeti Eksik Personeller (' + Object.keys(res.eksik_zimmetler).length + '):</span><br><small>Şu personellerin zimmetinde aparat olmadığı için tüketim düşülemedi.</small>';
                                    }
                                    refreshOperationalStats().always(function () {
                                        $card.removeClass('is-loading');
                                        Swal.fire({
                                            icon: 'success',
                                            title: 'Sorgulama Başarılı',
                                            html: msg,
                                            timer: res.eksik_zimmetler && Object.keys(res.eksik_zimmetler).length > 0 ? 5000 : 2000,
                                            showConfirmButton: res.eksik_zimmetler && Object.keys(res.eksik_zimmetler).length > 0
                                        });
                                    });
                                } else {
                                    $card.removeClass('is-loading');
                                    Swal.fire('Hata', res.message || 'Sorgulama sırasında bir hata oluştu.', 'error');
                                }
                            } catch (err) {
                                $card.removeClass('is-loading');
                                console.error("API Response Error:", err);
                                console.log("Raw Response:", response);
                                Swal.fire('Hata', 'Sunucudan geçersiz yanıt alındı.', 'error');
                            }
                        },
                        error: function () {
                            $btn.removeClass('syncing');
                            $icon.removeClass('bx-spin text-primary');
                            $card.removeClass('is-loading');
                            Swal.fire('Hata', 'Bağlantı hatası oluştu.', 'error');
                        }
                    });
                });

                // Tekil Nöbet Hatırlatma Bildirimi
                $(document).on('click', '.btn-send-nobet-reminder', function (e) {
                    e.preventDefault();
                    const $btn = $(this);
                    const $icon = $btn.find('i');
                    const pId = $btn.data('id');
                    const pName = $btn.data('name');

                    Swal.fire({
                        title: 'Bildirim Gönderilsin mi?',
                        text: pName + ' isimli personele bugün nöbetçi olduğuna dair hatırlatma bildirimi gönderilecek.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Evet, Gönder',
                        cancelButtonText: 'İptal',
                        confirmButtonColor: '#556ee6',
                        cancelButtonColor: '#f46a6a',
                    }).then((result) => {
                        if (result.isConfirmed) {
                            $icon.removeClass('bx-bell').addClass('bx-loader-alt bx-spin');
                            $btn.addClass('disabled');

                            $.ajax({
                                url: 'views/nobet/api.php',
                                type: 'POST',
                                data: {
                                    action: 'send-today-nobet-reminder',
                                    personel_id: pId
                                },
                                success: function (response) {
                                    $icon.removeClass('bx-loader-alt bx-spin').addClass('bx-bell');
                                    $btn.removeClass('disabled');

                                    try {
                                        const res = typeof response === 'string' ? JSON.parse(response) : response;
                                        if (res.status === 'success' || res.success) {
                                            Swal.fire({
                                                icon: 'success',
                                                title: 'Başarılı',
                                                text: res.message,
                                                timer: 1500,
                                                showConfirmButton: false
                                            });
                                        } else {
                                            Swal.fire('Hata', res.message || 'Bildirim gönderilemedi.', 'error');
                                        }
                                    } catch (err) {
                                        Swal.fire('Hata', 'Sunucudan geçersiz yanıt alındı.', 'error');
                                    }
                                },
                                error: function () {
                                    $icon.removeClass('bx-loader-alt bx-spin').addClass('bx-bell');
                                    $btn.removeClass('disabled');
                                    Swal.fire('Hata', 'Bağlantı hatası oluştu.', 'error');
                                }
                            });
                        }
                    });
                });

                // ========== ENDEKS KARŞILAŞTIRMA KART LOGIC ==========
                (function () {
                    let endeksCompData = null;
                    let currentView = 'bolge';

                    function loadEndeksComparison() {
                        const prefetched = window.__homePrefetch ? window.__homePrefetch.take({ action: 'get-endeks-comparison' }) : null;
                        if (prefetched) {
                            prefetched.then(function (response) { handleEndeksResponse(response); }, function () { showEndeksEmpty(); });
                            return;
                        }
                        $.ajax({
                            url: 'views/home/api.php',
                            type: 'POST',
                            data: { action: 'get-endeks-comparison' },
                            success: function (response) { handleEndeksResponse(response); },
                            error: function () {
                                showEndeksEmpty();
                            }
                        });
                    }

                    function handleEndeksResponse(response) {
                        try {
                            const res = typeof response === 'object' ? response : JSON.parse(response);
                            if (res.status === 'success' && res.data) {
                                endeksCompData = res.data;
                                $('#endeksCompGunNo').text(res.data.gun);
                                $('#endeksCompGunBadge').removeClass('d-none');
                                renderEndeksComparison();
                            } else {
                                showEndeksEmpty();
                            }
                        } catch (e) {
                            showEndeksEmpty();
                        }
                    }

                    function showEndeksEmpty() {
                        $('#endeksCompLoading').hide();
                        $('#endeksCompContent').hide();
                        $('#endeksCompEmpty').show();
                    }

                    function renderEndeksComparison() {
                        if (!endeksCompData) return;
                        $('#endeksCompLoading').hide();

                        const bolgeData = endeksCompData.bolge || {};
                        const personelData = endeksCompData.personel || {};
                        const periods = endeksCompData.periods || [];

                        if (Object.keys(bolgeData).length === 0) {
                            showEndeksEmpty();
                            return;
                        }

                        renderBolgeView(bolgeData, periods);
                        renderPersonelView(personelData, periods);

                        $('#endeksCompContent').show();
                        if (currentView === 'bolge') {
                            $('#endeksCompBolge').show();
                            $('#endeksCompPersonel').hide();
                        } else {
                            $('#endeksCompBolge').hide();
                            $('#endeksCompPersonel').show();
                        }
                    }

                    function getTrendInfo(current, previous) {
                        if ((!previous || previous === 0) && current > 0) return { text: 'Yeni', class: 'text-primary', icon: 'bx-plus', pct: 100, isNew: true };
                        if (!previous || previous === 0) return { text: '-', class: 'text-muted', icon: '', pct: 0 };
                        const diff = current - previous;
                        const pct = ((diff / previous) * 100).toFixed(1);
                        if (diff > 0) return { text: '+' + pct + '%', class: 'text-success', icon: 'bx-trending-up', pct: parseFloat(pct) };
                        if (diff < 0) return { text: pct + '%', class: 'text-danger', icon: 'bx-trending-down', pct: parseFloat(pct) };
                        return { text: '0%', class: 'text-muted', icon: 'bx-minus', pct: 0 };
                    }

                    function formatNumber(n) {
                        return new Intl.NumberFormat('tr-TR').format(n || 0);
                    }

                    function escapeEndeksHtml(value) {
                        return String(value ?? '').replace(/[&<>'"]/g, function (char) {
                            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[char];
                        });
                    }

                    function getAbsoluteDiff(current, previous) {
                        const diff = (current || 0) - (previous || 0);
                        if (diff === 0) return 'Fark yok';
                        return (diff > 0 ? '+' : '') + formatNumber(diff) + ' okuma';
                    }

                    function buildSplit(total, kiyas, diger) {
                        const digerHtml = diger ? ` + Diğer ${formatNumber(diger)}` : '';
                        return `<div class="endeks-split">Normal ${formatNumber((total || 0) - (kiyas || 0) - (diger || 0))} + Kıyas <b>${formatNumber(kiyas)}</b>${digerHtml}</div>`;
                    }

                    function buildOverview(items, periods, type) {
                        if (!items.length || !periods.length) return '';
                        const currentTotal = items.reduce((sum, item) => sum + (item.lastVal || 0), 0);
                        const previousTotal = items.reduce((sum, item) => sum + (item.periodValues ? item.periodValues[item.periodValues.length - 2] : item.pPeriods[item.pPeriods.length - 2]) || 0, 0);
                        const trend = getTrendInfo(currentTotal, previousTotal);
                        const diff = currentTotal - previousTotal;
                        const dayCount = Math.max(1, parseInt(endeksCompData.gun, 10) || 1);
                        const dailyAverage = Math.round(currentTotal / dayCount);
                        const increasing = items.filter(item => item.trendPct > 0).length;
                        const decreasing = items.filter(item => item.trendPct < 0).length;
                        const scopeLabel = type === 'bolge' ? 'Aktif bölge' : 'Aktif personel';
                        const trendColor = diff >= 0 ? '#10b981' : '#ef4444';
                        const trendIcon = diff >= 0 ? 'bx-trending-up' : 'bx-trending-down';
                        const turOf = (offset, tur) => items.reduce((sum, item) => sum + Number((item.bData || item.p).periods[periods[periods.length - offset]?.label]?.[tur] || 0), 0);
                        const currentKiyas = turOf(1, 'kiyas');
                        const previousKiyas = periods.length > 1 ? turOf(2, 'kiyas') : 0;
                        const currentDiger = turOf(1, 'diger');
                        const previousDiger = periods.length > 1 ? turOf(2, 'diger') : 0;
                        const currentNormal = currentTotal - currentKiyas - currentDiger;
                        const normalTrend = getTrendInfo(currentNormal, previousTotal - previousKiyas - previousDiger);
                        const digerTrend = getTrendInfo(currentDiger, previousDiger);
                        const kiyasTrend = getTrendInfo(currentKiyas, previousKiyas);
                        const share = value => currentTotal > 0 ? '%' + (value / currentTotal * 100).toLocaleString('tr-TR', { maximumFractionDigits: 1 }) : '-';

                        return `<div class="endeks-overview">
                            <div class="endeks-equation">
                            <div class="endeks-kpi" style="--kpi-accent:#0891b2"><div class="endeks-kpi-label">Normal okuma</div><div class="endeks-kpi-value">${formatNumber(currentNormal)}</div><div class="endeks-kpi-note">Toplamın ${share(currentNormal)}'i · önceki aya göre ${normalTrend.text}</div></div>
                            <span class="endeks-equation-op" aria-hidden="true">+</span>
                            <div class="endeks-kpi" style="--kpi-accent:#4f46e5"><div class="endeks-kpi-label">Kıyas okuma</div><div class="endeks-kpi-value" style="color:#4f46e5">${formatNumber(currentKiyas)}</div><div class="endeks-kpi-note">Toplamın ${share(currentKiyas)}'i · önceki aya göre ${kiyasTrend.text}</div></div>
                            <span class="endeks-equation-op" aria-hidden="true">+</span>
                            <div class="endeks-kpi" style="--kpi-accent:#94a3b8" title="Abone bulunamıyor, depremde yıkılmış, iptal, hesap kesim vb."><div class="endeks-kpi-label">Diğer</div><div class="endeks-kpi-value">${formatNumber(currentDiger)}</div><div class="endeks-kpi-note">Toplamın ${share(currentDiger)}'i · önceki aya göre ${digerTrend.text}</div></div>
                            <span class="endeks-equation-op" aria-hidden="true">=</span>
                            <div class="endeks-kpi is-actionable endeks-total-trigger" role="button" tabindex="0" aria-label="Bu dönemin detaylı dağılımını göster" title="Dağılımı incelemek için tıklayın" style="--kpi-accent:#6366f1"><div class="endeks-kpi-label">Toplam okuma <i class="bx bx-expand-alt ms-1 text-primary"></i></div><div class="endeks-kpi-value">${formatNumber(currentTotal)}</div><div class="endeks-kpi-note">${escapeEndeksHtml(periods[periods.length - 1].label)} · ilk ${dayCount} gün</div></div>
                            </div>
                            <div class="endeks-kpi" style="--kpi-accent:${trendColor}"><div class="endeks-kpi-label">Önceki aya göre</div><div class="endeks-kpi-value" style="color:${trendColor}"><i class="bx ${trendIcon}" style="font-size:18px"></i> ${trend.text}</div><div class="endeks-kpi-note">${diff >= 0 ? '+' : ''}${formatNumber(diff)} net okuma</div></div>
                            <div class="endeks-kpi" style="--kpi-accent:#0ea5e9"><div class="endeks-kpi-label">Günlük ortalama</div><div class="endeks-kpi-value">${formatNumber(dailyAverage)}</div><div class="endeks-kpi-note">Takvim günü başına okuma</div></div>
                            <div class="endeks-kpi" style="--kpi-accent:#8b5cf6"><div class="endeks-kpi-label">${scopeLabel}</div><div class="endeks-kpi-value">${formatNumber(items.length)}</div><div class="endeks-kpi-note"><span style="color:#059669">${increasing} yükselişte</span> · <span style="color:#dc2626">${decreasing} düşüşte</span></div></div>
                        </div>`;
                    }

                    function buildComparisonDetailToggle(target, viewLabel) {
                        return `<button type="button" class="comparison-detail-toggle" data-detail-target="${target}" aria-expanded="false"><i class="bx bx-chevron-down"></i><span>${viewLabel} detaylarını göster</span></button>`;
                    }

                    function renderEndeksDistributionModal() {
                        if (!endeksCompData) return;
                        const statuses = endeksCompData.status_distribution || [];
                        const regions = endeksCompData.region_distribution || [];
                        const periods = endeksCompData.periods || [];
                        const currentPeriod = periods[periods.length - 1] || {};
                        const total = statuses.reduce((sum, item) => sum + Number(item.toplam || 0), 0);
                        const records = statuses.reduce((sum, item) => sum + Number(item.kayit_sayisi || 0), 0);
                        const turToplam = tur => statuses.filter(item => item.tur === tur).reduce((sum, item) => sum + Number(item.toplam || 0), 0);
                        $('#endeksDistributionPeriod').text((currentPeriod.label || '') + ' · ' + (currentPeriod.start || '') + ' / ' + (currentPeriod.end || ''));
                        $('#endeksDistributionHeroStats').html([
                            ['Normal okuma', formatNumber(turToplam('normal')), 'bx-check-circle'],
                            ['Kıyas okuma', formatNumber(turToplam('kiyas')), 'bx-home-circle'],
                            ['Diğer', formatNumber(turToplam('diger')), 'bx-dots-horizontal-rounded'],
                            ['Toplam okuma', formatNumber(total), 'bx-group'],
                            ['Toplam kayıt', formatNumber(records), 'bx-receipt']
                        ].map(item => `<div class="col-6 col-lg"><div class="endeks-modal-stat"><div style="font-size:10px;opacity:.72;">${item[0]}</div><div class="fs-5 fw-bold mt-1"><i class="bx ${item[2]} me-1" style="font-size:16px"></i>${item[1]}</div></div></div>`).join(''));

                        $('#endeksStatusCount').text(statuses.length + ' durum');
                        const palette = ['#34c38f','#f1b44c','#f46a6a','#50a5f1','#74788d','#556ee6','#22c3dd','#fb8c00'];
                        const statusHtml = statuses.map((item, index) => {
                            const value = Number(item.toplam || 0);
                            const rate = total > 0 ? value / total * 100 : 0;
                            const color = item.durum === 'SAYAÇ NORMAL' ? '#34c38f' : palette[index % palette.length];
                            return `<article class="endeks-status-item" style="animation-delay:${Math.min(index * 35, 280)}ms">
                                <div class="d-flex align-items-start gap-2"><span class="mt-1 rounded-circle flex-shrink-0" style="width:9px;height:9px;background:${color};box-shadow:0 0 0 4px ${color}1c"></span><div class="min-w-0 flex-grow-1"><div class="d-flex gap-2 justify-content-between"><span class="fw-bold text-truncate" title="${escapeEndeksHtml(item.durum)}" style="font-size:11px;">${escapeEndeksHtml(item.durum)}</span><span class="fw-bold" style="font-size:11px;color:${color}">%${rate.toFixed(1)}</span></div><div class="d-flex align-items-end justify-content-between mt-2"><span class="fw-bold fs-5">${formatNumber(value)}</span><span class="text-muted" style="font-size:10px;">${formatNumber(item.kayit_sayisi)} kayıt</span></div><div class="progress mt-2" style="height:4px;background:#e9edf4"><div class="progress-bar" style="width:${rate}%;background:${color}"></div></div></div></div>
                            </article>`;
                        }).join('');
                        $('#endeksStatusDistribution').html(statusHtml || '<div class="text-muted py-4 text-center">Durum dağılımı bulunamadı.</div>');

                        const maxRegion = Math.max(...regions.map(item => Number(item.toplam || 0)), 1);
                        const regionHtml = regions.map((item, index) => {
                            const value = Number(item.toplam || 0);
                            const width = value / maxRegion * 100;
                            const share = total > 0 ? value / total * 100 : 0;
                            return `<div class="endeks-region-row"><div class="d-flex align-items-center justify-content-between mb-1"><span class="fw-semibold text-truncate pe-2" style="font-size:11px;">${index + 1}. ${escapeEndeksHtml(item.bolge)}</span><span class="fw-bold" style="font-size:12px;">${formatNumber(value)}</span></div><div class="endeks-region-track"><div class="endeks-region-fill" style="width:${width}%;animation-delay:${Math.min(index * 45, 300)}ms"></div></div><div class="d-flex justify-content-between text-muted mt-1" style="font-size:9px;"><span>${formatNumber(item.kayit_sayisi)} kayıt</span><span>Toplamın %${share.toFixed(1)}'i</span></div></div>`;
                        }).join('');
                        $('#endeksRegionDistribution').html(regionHtml || '<div class="text-muted py-4 text-center">Bölge dağılımı bulunamadı.</div>');

                        bootstrap.Modal.getOrCreateInstance(document.getElementById('endeksDistributionModal')).show();
                    }

                    // Satır arka plan rengini trend yüzdesine göre belirle
                    function getRowBgByTrend(pct) {
                        if (pct <= -20) return 'rgba(239, 68, 68, 0.08)';
                        if (pct <= -10) return 'rgba(245, 158, 11, 0.07)';
                        if (pct < 0) return 'rgba(251, 191, 36, 0.05)';
                        if (pct > 10) return 'rgba(16, 185, 129, 0.06)';
                        return 'transparent';
                    }

                    function getLeftBorderByTrend(pct) {
                        if (pct <= -20) return '3px solid #ef4444';
                        if (pct <= -10) return '3px solid #f59e0b';
                        if (pct < 0) return '3px solid #fbbf24';
                        if (pct > 10) return '3px solid #10b981';
                        return '3px solid transparent';
                    }

                    function getTrendBadge(trend) {
                        if (!trend.icon) return '<span class="text-muted" style="font-size: 12px;">-</span>';
                        const pct = trend.pct;
                        let bgColor, textColor, borderColor;
                        if (pct <= -20) {
                            bgColor = 'rgba(239, 68, 68, 0.12)'; textColor = '#dc2626'; borderColor = 'rgba(239, 68, 68, 0.3)';
                        } else if (pct <= -10) {
                            bgColor = 'rgba(245, 158, 11, 0.12)'; textColor = '#d97706'; borderColor = 'rgba(245, 158, 11, 0.3)';
                        } else if (pct < 0) {
                            bgColor = 'rgba(251, 191, 36, 0.1)'; textColor = '#b45309'; borderColor = 'rgba(251, 191, 36, 0.3)';
                        } else if (pct > 0) {
                            bgColor = 'rgba(16, 185, 129, 0.1)'; textColor = '#059669'; borderColor = 'rgba(16, 185, 129, 0.3)';
                        } else {
                            bgColor = 'rgba(148, 163, 184, 0.1)'; textColor = '#64748b'; borderColor = 'rgba(148, 163, 184, 0.3)';
                        }
                        return `<span style="display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; background: ${bgColor}; color: ${textColor}; border: 1px solid ${borderColor}; white-space: nowrap;"><i class="bx ${trend.icon}" style="font-size: 14px;"></i>${trend.text}</span>`;
                    }

                    function getPerfDot(pct) {
                        if (pct <= -20) return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#ef4444;margin-right:6px;box-shadow:0 0 4px rgba(239,68,68,0.4);animation:pulse-dot 2s infinite;" title="Kritik Düşüş"></span>';
                        if (pct <= -10) return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#f59e0b;margin-right:6px;" title="Düşüş"></span>';
                        if (pct < 0) return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#fbbf24;margin-right:6px;" title="Hafif Düşüş"></span>';
                        if (pct > 10) return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#10b981;margin-right:6px;" title="İyi Performans"></span>';
                        if (pct > 0) return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#6ee7b7;margin-right:6px;" title="Hafif Artış"></span>';
                        return '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#cbd5e1;margin-right:6px;" title="Değişim Yok"></span>';
                    }

                    function getMiniBar(value, maxValue, color) {
                        const pctWidth = maxValue > 0 ? Math.max(2, (value / maxValue) * 100) : 0;
                        return `<div style="width: 60px; height: 4px; background: #e2e8f0; border-radius: 2px; margin-top: 4px; overflow: hidden;">
                        <div style="height: 100%; width: ${pctWidth}%; background: ${color}; border-radius: 2px; transition: width 0.6s ease;"></div>
                    </div>`;
                    }

                    function buildSummaryCards(items, type) {
                        if (items.length === 0) return '';
                        const sorted = [...items].sort((a, b) => a.trendPct - b.trendPct);
                        const worst = sorted.filter(item => item.trendPct < 0).slice(0, 3);
                        const best = sorted.filter(item => item.trendPct > 0).slice(-3).reverse();

                        if (worst.length === 0 && best.length === 0) return '';

                        let html = '<div class="endeks-summary-strip d-flex flex-wrap gap-2 px-3 py-3">';

                        if (worst.length > 0) {
                            html += '<div class="d-flex align-items-center gap-2 flex-wrap flex-grow-1">';
                            html += '<div class="d-flex align-items-center gap-1 me-2" style="white-space: nowrap;"><i class="bx bx-down-arrow-circle" style="color: #ef4444; font-size: 16px;"></i><span style="font-size: 11px; font-weight: 700; color: #991b1b; text-transform: uppercase; letter-spacing: 0.05em;">Düşük Performans</span></div>';
                            worst.forEach(w => {
                                html += `<div style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 8px; background: rgba(239,68,68,0.06); border: 1px solid rgba(239,68,68,0.15); font-size: 12px;">`;
                                html += `<span style="font-weight: 600; color: #334155;">${escapeEndeksHtml(w.name)}</span>`;
                                html += `<span style="font-weight: 800; color: #dc2626; font-size: 13px;">${w.trendText}</span>`;
                                html += `</div>`;
                            });
                            html += '</div>';
                        }

                        if (best.length > 0) {
                            html += '<div class="d-flex align-items-center gap-2 flex-wrap ms-auto">';
                            html += '<div class="d-flex align-items-center gap-1 me-2" style="white-space: nowrap;"><i class="bx bx-up-arrow-circle" style="color: #10b981; font-size: 16px;"></i><span style="font-size: 11px; font-weight: 700; color: #065f46; text-transform: uppercase; letter-spacing: 0.05em;">Yüksek Performans</span></div>';
                            best.forEach(b => {
                                html += `<div style="display: inline-flex; align-items: center; gap: 6px; padding: 5px 12px; border-radius: 8px; background: rgba(16,185,129,0.06); border: 1px solid rgba(16,185,129,0.15); font-size: 12px;">`;
                                html += `<span style="font-weight: 600; color: #334155;">${escapeEndeksHtml(b.name)}</span>`;
                                html += `<span style="font-weight: 800; color: #059669; font-size: 13px;">${b.trendText}</span>`;
                                html += `</div>`;
                            });
                            html += '</div>';
                        }

                        html += '</div>';
                        return html;
                    }

                    function renderBolgeView(bolgeData, periods) {
                        const periodLabels = periods.map(p => p.label);

                        let bolgeEntries = [];
                        let firmaToplam = {};
                        let maxLastVal = 0;
                        periodLabels.forEach(label => { firmaToplam[label] = 0; });

                        Object.keys(bolgeData).forEach(bolge => {
                            const bData = bolgeData[bolge];
                            const periodValues = [];
                            periodLabels.forEach(label => {
                                const val = bData.periods[label]?.toplam || 0;
                                periodValues.push(val);
                                firmaToplam[label] += val;
                            });

                            const lastVal = periodValues[periodValues.length - 1];
                            const prevVal = periodValues.length > 1 ? periodValues[periodValues.length - 2] : 0;
                            const trend = getTrendInfo(lastVal, prevVal);
                            if (lastVal > maxLastVal) maxLastVal = lastVal;

                            bolgeEntries.push({
                                bolge, bData, periodValues, lastVal, trend,
                                trendPct: trend.pct, trendText: trend.text, name: bolge
                            });
                        });

                        // En düşük performans üstte
                        bolgeEntries.sort((a, b) => a.trendPct - b.trendPct);

                        let html = '';
                        html += '<style>@keyframes pulse-dot{0%,100%{opacity:1;transform:scale(1);}50%{opacity:0.5;transform:scale(1.3);}}</style>';

                        html += buildOverview(bolgeEntries, periods, 'bolge');
                        html += buildComparisonDetailToggle('endeks-bolge-detail', 'Bölge');
                        html += '<div id="endeks-bolge-detail" class="comparison-collapsible-detail">';
                        // Özet kartlar
                        html += buildSummaryCards(bolgeEntries, 'bolge');

                        html += '<div class="table-responsive endeks-table-wrap" style="max-height: 520px; overflow-y: auto;">';
                        html += '<table class="table table-nowrap align-middle mb-0" style="font-size: 13px;">';

                        // Dark header
                        html += '<thead class="endeks-table-head" style="position: sticky; top: 0; z-index: 5;">';
                        html += '<tr style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%);">';
                        html += '<th style="padding: 12px 16px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #ffffff !important; font-weight: 800; min-width: 180px; border-bottom: none;">BÖLGE</th>';
                        periodLabels.forEach((label, idx) => {
                            const isCurrent = periods[idx].is_current;
                            html += `<th class="text-center ${isCurrent ? 'is-current-period' : ''}" style="padding: 12px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 800; min-width: 130px; border-bottom: none;">${escapeEndeksHtml(label)}</th>`;
                        });
                        html += '<th class="text-center" style="padding: 12px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #ffffff !important; font-weight: 800; min-width: 120px; border-bottom: none;">DEĞİŞİM</th>';
                        html += '<th style="width: 40px; border-bottom: none;"></th>';
                        html += '</tr></thead>';

                        html += '<tbody>';

                        bolgeEntries.forEach((entry, bIdx) => {
                            const { bolge, bData, periodValues, trend } = entry;
                            const hasPersonel = bData.personeller && Object.keys(bData.personeller).length > 0;
                            const rowBg = getRowBgByTrend(trend.pct);
                            const leftBorder = getLeftBorderByTrend(trend.pct);
                            const pSayisi = bData.periods[periodLabels[periodLabels.length - 1]]?.personel_sayisi || 0;

                            html += `<tr class="bolge-row cursor-pointer" data-bolge="${bIdx}" style="border-bottom: 1px solid #f1f5f9; transition: all 0.25s; background: ${rowBg}; border-left: ${leftBorder};" ${hasPersonel ? `onclick="toggleBolgeDetail(${bIdx})"` : ''} onmouseover="this.style.filter='brightness(0.97)'" onmouseout="this.style.filter='none'">`;
                            html += `<td style="padding: 12px 16px;"><div class="d-flex align-items-center gap-2">`;
                            if (hasPersonel) {
                                html += `<i class="bx bx-chevron-right bolge-chevron-${bIdx} text-muted" style="font-size: 16px; transition: transform 0.2s;"></i>`;
                            } else {
                                html += `<span style="width: 16px;"></span>`;
                            }
                            html += getPerfDot(trend.pct);
                            html += `<div><span class="fw-bold" style="color: #1e293b; font-size: 13px;">${escapeEndeksHtml(bolge)}</span>`;
                            if (pSayisi > 0) html += `<br><span class="text-muted" style="font-size: 10px;">${pSayisi} personel</span>`;
                            html += `</div></div></td>`;

                            periodValues.forEach((val, pIdx) => {
                                const isCurrent = periods[pIdx].is_current;
                                const cellBg = isCurrent ? 'rgba(99,102,241,0.04)' : 'transparent';
                                const barColor = isCurrent ? '#6366f1' : '#94a3b8';
                                html += `<td class="text-center" style="padding: 10px 12px; background: ${cellBg};">`;
                                html += `<span class="fw-bold" style="color: #1e293b; font-size: 15px;">${formatNumber(val)}</span>`;
                                html += buildSplit(val, bData.periods[periodLabels[pIdx]]?.kiyas, bData.periods[periodLabels[pIdx]]?.diger);
                                html += `<div class="d-flex justify-content-center">${getMiniBar(val, maxLastVal, barColor)}</div></td>`;
                            });

                            html += `<td class="text-center" style="padding: 10px 12px;">${getTrendBadge(trend)}<span class="endeks-absolute-diff">${getAbsoluteDiff(periodValues[periodValues.length - 1], periodValues[periodValues.length - 2])}</span></td>`;
                            html += `<td style="padding: 10px 8px;">`;
                            if (hasPersonel) html += `<i class="bx bx-expand-vertical text-muted" style="font-size: 12px; opacity: 0.5;"></i>`;
                            html += `</td></tr>`;

                            // Personel detay satırları
                            if (hasPersonel) {
                                const personeller = bData.personeller;
                                const pEntries = Object.keys(personeller).map(pKey => {
                                    const p = personeller[pKey];
                                    const pPeriods = [];
                                    periodLabels.forEach(l => pPeriods.push(p.periods[l]?.toplam || 0));
                                    const pLastVal = pPeriods[pPeriods.length - 1];
                                    const pPrevVal = pPeriods.length > 1 ? pPeriods[pPeriods.length - 2] : 0;
                                    return { p, pPeriods, pTrend: getTrendInfo(pLastVal, pPrevVal) };
                                });
                                pEntries.sort((a, b) => a.pTrend.pct - b.pTrend.pct);

                                pEntries.forEach(({ p, pPeriods, pTrend }) => {
                                    const detailBg = getRowBgByTrend(pTrend.pct);
                                    html += `<tr class="bolge-detail-${bIdx}" style="display: none; background: ${detailBg || '#fafbfc'}; border-bottom: 1px solid #f1f5f9; border-left: 3px solid #e2e8f0; animation: fadeInDown 0.2s;">`;
                                    html += `<td style="padding: 8px 16px 8px 56px;"><div class="d-flex align-items-center">${getPerfDot(pTrend.pct)}<div>`;
                                    html += `<span style="color: #475569; font-size: 12px; font-weight: 600;">${escapeEndeksHtml(p.personel_adi)}</span>`;
                                    html += `<br><span class="text-muted" style="font-size: 10px;">${escapeEndeksHtml(p.ekip_adi)}</span>`;
                                    html += `</div></div></td>`;

                                    pPeriods.forEach((val, ppIdx) => {
                                        const isCurrent = periods[ppIdx].is_current;
                                        const bgColor = isCurrent ? 'rgba(99,102,241,0.04)' : 'transparent';
                                        html += `<td class="text-center" style="padding: 8px 12px; background: ${bgColor}; font-size: 12px;"><span class="fw-semibold" style="color: #475569;">${formatNumber(val)}</span>${buildSplit(val, p.periods[periodLabels[ppIdx]]?.kiyas, p.periods[periodLabels[ppIdx]]?.diger)}</td>`;
                                    });

                                    html += `<td class="text-center" style="padding: 8px 12px;">${getTrendBadge(pTrend)}</td><td></td></tr>`;
                                });
                            }
                        });

                        // Firma toplam footer
                        html += '<tr style="background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%); border-top: 2px solid #a5b4fc; font-weight: 700;">';
                        html += '<td style="padding: 14px 16px; color: #3730a3; font-size: 13px; border-left: 3px solid #6366f1;"><i class="bx bx-buildings me-2"></i>GENEL TOPLAM</td>';
                        periodLabels.forEach((label, idx) => {
                            const isCurrent = periods[idx].is_current;
                            const bgColor = isCurrent ? 'rgba(99,102,241,0.12)' : 'transparent';
                            html += `<td class="text-center" style="padding: 14px 12px; color: #312e81; font-size: 16px; font-weight: 800; background: ${bgColor};">${formatNumber(firmaToplam[label])}${buildSplit(firmaToplam[label], Object.values(bolgeData).reduce((sum, item) => sum + Number(item.periods[label]?.kiyas || 0), 0), Object.values(bolgeData).reduce((sum, item) => sum + Number(item.periods[label]?.diger || 0), 0))}</td>`;
                        });
                        const fLastVal = firmaToplam[periodLabels[periodLabels.length - 1]];
                        const fPrevVal = periodLabels.length > 1 ? firmaToplam[periodLabels[periodLabels.length - 2]] : 0;
                        const fTrend = getTrendInfo(fLastVal, fPrevVal);
                        html += `<td class="text-center" style="padding: 14px 12px;">${getTrendBadge(fTrend)}</td><td></td></tr>`;

                        html += '</tbody></table></div>';

                        // Alt açıklama + lejand
                        html += '<div class="px-3 py-2 d-flex align-items-center gap-3" style="border-top: 1px solid #e2e8f0; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);">';
                        html += '<span style="font-size: 10px; color: #94a3b8;"><i class="bx bx-info-circle me-1"></i>Her ayın 1\'i ile ' + endeksCompData.gun + '\'ı arası abone okuma sayıları karşılaştırılmaktadır.</span>';
                        html += '<div class="ms-auto d-flex align-items-center gap-3">';
                        html += '<div class="d-flex align-items-center gap-2" style="font-size: 10px; color: #64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#ef4444;"></span>≤-20%</div>';
                        html += '<div class="d-flex align-items-center gap-2" style="font-size: 10px; color: #64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#f59e0b;"></span>-10~20%</div>';
                        html += '<div class="d-flex align-items-center gap-2" style="font-size: 10px; color: #64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#10b981;"></span>>+10%</div>';
                        html += '<a href="index.php?p=puantaj/raporlar&tab=karsilastirma" class="btn btn-sm btn-primary" style="font-size: 11px; border-radius: 6px; padding: 4px 14px; font-weight: 600;"><i class="bx bx-right-arrow-alt me-1"></i>Detaylı Rapor</a>';
                        html += '</div></div>';

                        html += '</div>';

                        $('#endeksCompBolge').html(html);
                    }

                    function renderPersonelView(personelData, periods) {
                        const periodLabels = periods.map(p => p.label);

                        let personelEntries = [];
                        let maxPersonelVal = 0;

                        Object.keys(personelData).forEach(pKey => {
                            const p = personelData[pKey];
                            const pPeriods = [];
                            periodLabels.forEach(l => pPeriods.push(p.periods[l]?.toplam || 0));
                            const pLastVal = pPeriods[pPeriods.length - 1];
                            const pPrevVal = pPeriods.length > 1 ? pPeriods[pPeriods.length - 2] : 0;
                            const pTrend = getTrendInfo(pLastVal, pPrevVal);
                            if (pLastVal > maxPersonelVal) maxPersonelVal = pLastVal;

                            personelEntries.push({
                                p, pPeriods, pLastVal, trend: pTrend,
                                trendPct: pTrend.pct, trendText: pTrend.text, name: p.personel_adi
                            });
                        });

                        // En düşük performanslılar üstte
                        personelEntries.sort((a, b) => a.trendPct - b.trendPct);

                        let html = '';
                        html += buildOverview(personelEntries, periods, 'personel');
                        html += buildComparisonDetailToggle('endeks-personel-detail', 'Personel');
                        html += '<div id="endeks-personel-detail" class="comparison-collapsible-detail">';
                        html += buildSummaryCards(personelEntries, 'personel');

                        html += '<div class="table-responsive endeks-table-wrap" style="max-height: 520px; overflow-y: auto;">';
                        html += '<table class="table table-nowrap align-middle mb-0" style="font-size: 13px;">';

                        // Dark header
                        html += '<thead class="endeks-table-head" style="position: sticky; top: 0; z-index: 5;">';
                        html += '<tr style="background: linear-gradient(135deg, #1e293b 0%, #334155 100%);">';
                        html += '<th style="padding: 12px 16px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #ffffff !important; font-weight: 800; min-width: 180px; border-bottom: none;">PERSONEL</th>';
                        html += '<th style="padding: 12px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #ffffff !important; font-weight: 800; min-width: 100px; border-bottom: none;">BÖLGE</th>';
                        periodLabels.forEach((label, idx) => {
                            const isCurrent = periods[idx].is_current;
                            html += `<th class="text-center ${isCurrent ? 'is-current-period' : ''}" style="padding: 12px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; font-weight: 800; min-width: 130px; border-bottom: none;">${escapeEndeksHtml(label)}</th>`;
                        });
                        html += '<th class="text-center" style="padding: 12px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: 0.08em; color: #ffffff !important; font-weight: 800; min-width: 120px; border-bottom: none;">DEĞİŞİM</th>';
                        html += '</tr></thead>';

                        html += '<tbody>';

                        personelEntries.forEach(entry => {
                            const { p, pPeriods, trend } = entry;
                            const rowBg = getRowBgByTrend(trend.pct);
                            const leftBorder = getLeftBorderByTrend(trend.pct);

                            html += `<tr style="border-bottom: 1px solid #f1f5f9; transition: all 0.25s; background: ${rowBg}; border-left: ${leftBorder};" onmouseover="this.style.filter='brightness(0.97)'" onmouseout="this.style.filter='none'">`;
                            html += `<td style="padding: 12px 16px;"><div class="d-flex align-items-center">${getPerfDot(trend.pct)}<div>`;
                            html += `<span class="fw-bold" style="color: #1e293b; font-size: 12px;">${escapeEndeksHtml(p.personel_adi)}</span>`;
                            html += `<br><span class="text-muted" style="font-size: 10px;">${escapeEndeksHtml(p.ekip_adi)}</span>`;
                            html += `</div></div></td>`;
                            html += `<td style="padding: 12px 12px;"><span class="badge" style="font-size: 10px; font-weight: 600; background: rgba(99,102,241,0.08); color: #4338ca; border: 1px solid rgba(99,102,241,0.15); padding: 4px 8px; border-radius: 6px;">${escapeEndeksHtml(p.bolge)}</span></td>`;

                            pPeriods.forEach((val, ppIdx) => {
                                const isCurrent = periods[ppIdx].is_current;
                                const bgColor = isCurrent ? 'rgba(99,102,241,0.04)' : 'transparent';
                                const barColor = isCurrent ? '#6366f1' : '#94a3b8';
                                html += `<td class="text-center" style="padding: 10px 12px; background: ${bgColor};">`;
                                html += `<span class="fw-bold" style="color: #1e293b; font-size: 14px;">${formatNumber(val)}</span>`;
                                html += buildSplit(val, p.periods[periodLabels[ppIdx]]?.kiyas, p.periods[periodLabels[ppIdx]]?.diger);
                                const activeDays = p.periods[periodLabels[ppIdx]]?.gun_sayisi || 0;
                                const perDay = activeDays > 0 ? Math.round(val / activeDays) : 0;
                                html += `<div class="d-flex justify-content-center">${getMiniBar(val, maxPersonelVal, barColor)}</div>`;
                                html += `<div class="endeks-cell-meta">${activeDays} gün · ${formatNumber(perDay)}/gün</div></td>`;
                            });

                            html += `<td class="text-center" style="padding: 10px 12px;">${getTrendBadge(trend)}<span class="endeks-absolute-diff">${getAbsoluteDiff(pPeriods[pPeriods.length - 1], pPeriods[pPeriods.length - 2])}</span></td></tr>`;
                        });

                        html += '</tbody></table></div>';

                        html += '<div class="px-3 py-2 d-flex align-items-center" style="border-top: 1px solid #e2e8f0; background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);">';
                        html += '<span style="font-size: 10px; color: #94a3b8;"><i class="bx bx-info-circle me-1"></i>Personeller performans değişimine göre sıralanmıştır (en düşük performans üstte).</span>';
                        html += '<div class="ms-auto d-flex align-items-center gap-3">';
                        html += '<div class="d-flex align-items-center gap-2" style="font-size: 10px; color: #64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#ef4444;"></span>≤-20%</div>';
                        html += '<div class="d-flex align-items-center gap-2" style="font-size: 10px; color: #64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#f59e0b;"></span>-10~20%</div>';
                        html += '<div class="d-flex align-items-center gap-2" style="font-size: 10px; color: #64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#10b981;"></span>>+10%</div>';
                        html += '</div></div>';

                        html += '</div>';

                        $('#endeksCompPersonel').html(html);
                    }

                    // Bölge detay toggle
                    window.toggleBolgeDetail = function (bIdx) {
                        const rows = $(`.bolge-detail-${bIdx}`);
                        const chevron = $(`.bolge-chevron-${bIdx}`);
                        if (rows.first().is(':visible')) {
                            rows.slideUp(200);
                            chevron.css('transform', 'rotate(0deg)');
                        } else {
                            rows.slideDown(200);
                            chevron.css('transform', 'rotate(90deg)');
                        }
                    };

                    // View toggle
                    $('#endeksCompViewToggle button').on('click', function () {
                        $('#endeksCompViewToggle button').removeClass('active');
                        $(this).addClass('active');
                        currentView = $(this).data('view');
                        if (currentView === 'bolge') {
                            $('#endeksCompBolge').fadeIn(200);
                            $('#endeksCompPersonel').hide();
                        } else {
                            $('#endeksCompBolge').hide();
                            $('#endeksCompPersonel').fadeIn(200);
                        }
                    });

                    $(document).on('click', '#widget-endeks-karsilastirma .endeks-total-trigger', renderEndeksDistributionModal);
                    $(document).on('keydown', '#widget-endeks-karsilastirma .endeks-total-trigger', function (event) {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            renderEndeksDistributionModal();
                        }
                    });

                    // Sayfa yüklendiğinde veri çek
                    if (document.getElementById('widget-endeks-karsilastirma')) loadEndeksComparison();
                })();
                // ========== /ENDEKS KARŞILAŞTIRMA KART LOGIC ==========

                // ========== KESME/AÇMA KARŞILAŞTIRMA ==========
                (function () {
                    let rootComparisonData = null;
                    let currentType = 'olumlu'; // 'olumlu' (varsayılan), 'all', 'olumsuz'
                    let currentView = 'bolge';
                    const numberFormat = new Intl.NumberFormat('tr-TR');
                    const format = value => numberFormat.format(Number(value || 0));
                    const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[char]));
                    const trend = (current, previous) => {
                        if (!previous) return current > 0 ? { text:'Yeni', pct:100, color:'#059669', icon:'bx-plus' } : { text:'-', pct:0, color:'#64748b', icon:'bx-minus' };
                        const pct = Number((((current - previous) / previous) * 100).toFixed(1));
                        return { text:(pct > 0 ? '+' : '') + pct + '%', pct, color:pct > 0 ? '#059669' : (pct < 0 ? '#dc2626' : '#64748b'), icon:pct > 0 ? 'bx-trending-up' : (pct < 0 ? 'bx-trending-down' : 'bx-minus') };
                    };

                    function getActiveTypeData(type) {
                        type = type || currentType;
                        if (!rootComparisonData) return { bolge:{}, personel:{}, firma:{}, result_distribution:[] };
                        if (rootComparisonData.types && rootComparisonData.types[type]) {
                            return rootComparisonData.types[type];
                        }
                        return rootComparisonData;
                    }

                    function entriesFor(view, type) {
                        const activeData = getActiveTypeData(type);
                        const source = activeData[view] || {};
                        const labels = (rootComparisonData?.periods || []).map(period => period.label);
                        return Object.keys(source).map(key => {
                            const item = source[key];
                            const values = labels.map(label => Number(item.periods?.[label]?.toplam || 0));
                            const last = values[values.length - 1] || 0;
                            const previous = values[values.length - 2] || 0;
                            return { key, item, values, last, previous, trend:trend(last, previous) };
                        }).sort((a,b) => b.last - a.last);
                    }

                    function overview(entries) {
                        const periods = rootComparisonData.periods || [];
                        const current = entries.reduce((sum,item) => sum + item.last, 0);
                        const previous = entries.reduce((sum,item) => sum + item.previous, 0);
                        const change = trend(current, previous);
                        const days = Math.max(1, Number(rootComparisonData.gun || 1));
                        const rising = entries.filter(item => item.trend.pct > 0).length;

                        let typeBadge = '';
                        if (currentType === 'olumlu') {
                            typeBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-10 px-2 py-0.5 ms-1"><i class="bx bx-check-circle me-1"></i>Olumlu</span>';
                        } else if (currentType === 'olumsuz') {
                            typeBadge = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill font-size-10 px-2 py-0.5 ms-1"><i class="bx bx-x-circle me-1"></i>Olumsuz</span>';
                        }

                        return `<div class="kesme-overview"><div class="kesme-kpi is-actionable kesme-total-trigger" role="button" tabindex="0" title="İş dağılımını inceleyin"><div class="kesme-kpi-label">Bu dönem toplam iş ${typeBadge} <i class="bx bx-expand-alt text-danger ms-1"></i></div><div class="kesme-kpi-value">${format(current)}</div><div class="kesme-kpi-note">${escapeHtml(periods.at(-1)?.label || '')} · ilk ${days} gün</div></div><div class="kesme-kpi"><div class="kesme-kpi-label">Önceki aya göre</div><div class="kesme-kpi-value" style="color:${change.color}"><i class="bx ${change.icon}"></i> ${change.text}</div><div class="kesme-kpi-note">${current-previous >= 0 ? '+' : ''}${format(current-previous)} net iş</div></div><div class="kesme-kpi"><div class="kesme-kpi-label">Günlük ortalama</div><div class="kesme-kpi-value">${format(Math.round(current/days))}</div><div class="kesme-kpi-note">Takvim günü başına sonuçlanan</div></div><div class="kesme-kpi"><div class="kesme-kpi-label">Aktif ${currentView === 'bolge' ? 'bölge' : 'personel'}</div><div class="kesme-kpi-value">${format(entries.length)}</div><div class="kesme-kpi-note"><span class="text-success">${rising} yükselişte</span> · ${entries.length-rising} diğer</div></div></div>`;
                    }

                    function renderTable(view) {
                        const entries = entriesFor(view, currentType);
                        const periods = rootComparisonData.periods || [];
                        const max = Math.max(...entries.map(item => item.last), 1);
                        const periodTotals = periods.map((period, index) => entries.reduce((sum, entry) => sum + Number(entry.values[index] || 0), 0));
                        const totalCurrent = periodTotals[periodTotals.length - 1] || 0;
                        const totalPrevious = periodTotals[periodTotals.length - 2] || 0;
                        const totalTrend = trend(totalCurrent, totalPrevious);
                        const detailId = 'kesme-' + view + '-detail';
                        const detailLabel = view === 'bolge' ? 'Bölge' : 'Personel';
                        let html = overview(entries) + `<button type="button" class="comparison-detail-toggle" data-detail-target="${detailId}" aria-expanded="false"><i class="bx bx-chevron-down"></i><span>${detailLabel} detaylarını göster</span></button><div id="${detailId}" class="comparison-collapsible-detail"><div class="table-responsive" style="max-height:520px;overflow:auto"><table class="table table-nowrap align-middle mb-0"><thead class="kesme-table-head"><tr><th style="padding:12px 16px">` + (view === 'bolge' ? 'BÖLGE' : 'PERSONEL / EKİP') + '</th>';
                        periods.forEach(period => html += `<th class="text-center ${period.is_current ? 'is-current-period' : ''}" style="padding:12px;min-width:135px">${escapeHtml(period.label)}</th>`);
                        html += '<th class="text-center" style="min-width:130px">DEĞİŞİM</th></tr></thead><tbody>';
                        if (entries.length === 0) {
                            html += `<tr><td colspan="${periods.length + 2}" class="text-center py-4 text-muted"><i class="bx bx-info-circle font-size-18 d-block mb-1"></i>Bu filtreye ait sonuçlanan iş bulunamadı.</td></tr>`;
                        } else {
                            entries.forEach(entry => {
                                const label = view === 'bolge' ? entry.key : entry.item.personel_adi;
                                const sub = view === 'bolge' ? ((entry.item.periods?.[periods.at(-1)?.label]?.personel_sayisi || 0) + ' personel') : ((entry.item.ekip_adi || '-') + ' · ' + (entry.item.bolge || '-'));
                                html += `<tr style="border-bottom:1px solid #eef1f5"><td style="padding:11px 16px"><div class="fw-bold" style="font-size:12px">${escapeHtml(label)}</div><div class="text-muted" style="font-size:9px">${escapeHtml(sub)}</div></td>`;
                                entry.values.forEach((value,index) => html += `<td class="text-center" style="padding:10px;background:${periods[index].is_current?'rgba(225,29,72,.045)':'transparent'}"><span class="fw-bold">${format(value)}</span><div class="kesme-bar"><span style="width:${value/max*100}%"></span></div></td>`);
                                html += `<td class="text-center"><span class="badge rounded-pill" style="padding:5px 10px;background:${entry.trend.color}16;color:${entry.trend.color};border:1px solid ${entry.trend.color}35"><i class="bx ${entry.trend.icon} me-1"></i>${entry.trend.text}</span><div class="text-muted mt-1" style="font-size:9px">${entry.last-entry.previous >= 0 ? '+' : ''}${format(entry.last-entry.previous)} iş</div></td></tr>`;
                            });

                            html += '<tr class="kesme-total-row" style="background:rgba(15,23,42,.045);border-top:2px solid rgba(225,29,72,.25)"><td style="padding:12px 16px"><div class="fw-bold text-uppercase" style="font-size:11px;letter-spacing:.04em">TOPLAM</div><div class="text-muted" style="font-size:9px">Gösterilen ' + (view === 'bolge' ? 'bölgeler' : 'personeller') + '</div></td>';
                            periodTotals.forEach((value, index) => html += `<td class="text-center" style="padding:12px;background:${periods[index].is_current?'rgba(225,29,72,.09)':'transparent'}"><span class="fw-bold" style="font-size:13px">${format(value)}</span></td>`);
                            html += `<td class="text-center"><span class="badge rounded-pill" style="padding:5px 10px;background:${totalTrend.color}16;color:${totalTrend.color};border:1px solid ${totalTrend.color}35"><i class="bx ${totalTrend.icon} me-1"></i>${totalTrend.text}</span><div class="text-muted mt-1" style="font-size:9px">${totalCurrent-totalPrevious >= 0 ? '+' : ''}${format(totalCurrent-totalPrevious)} iş</div></td></tr>`;
                        }
                        html += '</tbody></table></div><div class="d-flex align-items-center px-3 py-2 border-top bg-light-subtle"><span class="text-muted" style="font-size:10px"><i class="bx bx-info-circle me-1"></i>Ayların aynı gün aralıkları karşılaştırılır.</span><a href="index.php?p=puantaj/raporlar&tab=karsilastirma" class="btn btn-sm btn-danger ms-auto rounded-pill px-3">Detaylı Rapor</a></div></div>';
                        $('#kesmeComp' + (view === 'bolge' ? 'Bolge' : 'Personel')).html(html);
                    }

                    function openDistribution(type) {
                        type = type || currentType;
                        const activeData = getActiveTypeData(type);
                        const distribution = activeData.result_distribution || [];
                        const regions = entriesFor('bolge', type);
                        const total = distribution.reduce((sum,item) => sum + Number(item.toplam || 0), 0);
                        const records = distribution.reduce((sum,item) => sum + Number(item.kayit_sayisi || 0), 0);
                        const period = rootComparisonData.periods?.at(-1) || {};

                        // Modal başlığı filtre haplarını senkronize et
                        $('#kesmeModalTypeToggle .kesme-pill-btn').removeClass('active');
                        $('#kesmeModalTypeToggle .kesme-pill-btn[data-type="' + type + '"]').addClass('active');

                        const typeLabel = type === 'olumlu' ? ' (Olumlu)' : (type === 'olumsuz' ? ' (Olumsuz)' : '');
                        $('#kesmeDistributionPeriod').text(`${period.label || ''} · ${period.start || ''} / ${period.end || ''}${typeLabel}`);
                        $('#kesmeDistributionStats').html([['Toplam iş',total,'bx-check-double'],['İşlem türü',distribution.length,'bx-category'],['Toplam kayıt',records,'bx-receipt'],['Aktif bölge',regions.length,'bx-map']].map(item => `<div class="col-6 col-lg-3"><div class="p-3 rounded-3" style="background:rgba(255,255,255,.13);border:1px solid rgba(255,255,255,.18)"><div style="font-size:10px;opacity:.75">${item[0]}</div><div class="fs-5 fw-bold mt-1"><i class="bx ${item[2]} me-1"></i>${format(item[1])}</div></div></div>`).join(''));

                        $('#kesmeResultDistribution').html(distribution.map((item,index) => {
                            const pct = total ? Number(item.toplam)/total*100 : 0;
                            const isOlumsuz = item.sonuc_tipi === 'olumsuz';
                            const badge = isOlumsuz
                                ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill font-size-10 px-2 py-0.5"><i class="bx bx-x-circle me-1"></i>Olumsuz</span>'
                                : '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill font-size-10 px-2 py-0.5"><i class="bx bx-check-circle me-1"></i>Olumlu</span>';
                            const barColor = isOlumsuz ? 'bg-danger' : 'bg-success';
                            const textColor = isOlumsuz ? 'text-danger' : 'text-success';

                            return `<div class="col-md-6"><div class="p-3 border rounded-3 h-100 ${isOlumsuz ? 'bg-danger-subtle bg-opacity-10 border-danger-subtle' : ''}"><div class="d-flex justify-content-between align-items-center gap-2"><span class="fw-bold text-truncate" title="${escapeHtml(item.sonuc)}" style="font-size:11px">${escapeHtml(item.sonuc)}</span><div class="d-flex align-items-center gap-1">${badge}<span class="${textColor} fw-bold ms-1">%${pct.toFixed(1)}</span></div></div><div class="d-flex justify-content-between align-items-end mt-2"><strong class="fs-5">${format(item.toplam)}</strong><small class="text-muted">${format(item.kayit_sayisi)} kayıt</small></div><div class="progress mt-2" style="height:5px"><div class="progress-bar ${barColor}" style="width:${pct}%"></div></div></div></div>`;
                        }).join('') || '<div class="col-12 text-muted py-3 text-center"><i class="bx bx-info-circle me-1"></i>Bu filtreye ait işlem sonucu dağılımı bulunamadı.</div>');

                        const maxRegion = Math.max(...regions.map(item => item.last), 1);
                        $('#kesmeRegionDistribution').html(regions.map((item,index) => `<div class="mb-3"><div class="d-flex justify-content-between mb-1"><span class="fw-semibold" style="font-size:11px">${index+1}. ${escapeHtml(item.key)}</span><strong>${format(item.last)}</strong></div><div class="progress" style="height:7px"><div class="progress-bar" style="width:${item.last/maxRegion*100}%;background:linear-gradient(90deg,#e11d48,#fb923c)"></div></div><div class="text-muted mt-1 text-end" style="font-size:9px">Toplamın %${total ? (item.last/total*100).toFixed(1) : '0.0'}'i</div></div>`).join('') || '<div class="text-muted py-3 text-center"><i class="bx bx-info-circle me-1"></i>Bölge verisi bulunamadı.</div>');

                        bootstrap.Modal.getOrCreateInstance(document.getElementById('kesmeDistributionModal')).show();
                    }

                    function switchType(newType) {
                        currentType = newType;
                        $('#kesmeCompTypeToggle button').removeClass('active');
                        $('#kesmeCompTypeToggle button[data-type="' + currentType + '"]').addClass('active');

                        $('#kesmeModalTypeToggle .kesme-pill-btn').removeClass('active');
                        $('#kesmeModalTypeToggle .kesme-pill-btn[data-type="' + currentType + '"]').addClass('active');

                        renderTable('bolge');
                        renderTable('personel');

                        // Modal açıksa onu da güncelle
                        const modalEl = document.getElementById('kesmeDistributionModal');
                        if (modalEl && modalEl.classList.contains('show')) {
                            openDistribution(currentType);
                        }
                    }

                    if (!document.getElementById('widget-kesme-karsilastirma')) return;

                    const kesmeInitialRequest = (currentType === 'olumlu' && window.__homePrefetch ? window.__homePrefetch.take({ action: 'get-kesme-comparison', type: 'olumlu' }) : null)
                        || $.post('views/home/api.php', {action:'get-kesme-comparison', type: currentType});
                    kesmeInitialRequest.done(response => {
                        const result = typeof response === 'object' ? response : JSON.parse(response);
                        $('#kesmeCompLoading').hide();
                        if (result.status !== 'success' || !result.data || (!Object.keys(result.data.bolge || {}).length && !Object.keys(result.data.types || {}).length)) {
                            $('#kesmeCompEmpty').show();
                            return;
                        }
                        rootComparisonData = result.data;
                        $('#kesmeCompGunNo').text(rootComparisonData.gun);
                        $('#kesmeCompGunBadge').removeClass('d-none');
                        renderTable('bolge');
                        renderTable('personel');
                        $('#kesmeCompContent').show();
                    }).fail(() => {
                        $('#kesmeCompLoading').hide();
                        $('#kesmeCompEmpty').show();
                    });

                    // Kart Üstü Görünüm Toggle (Bölge / Personel)
                    $('#kesmeCompViewToggle button').on('click', function(){
                        $('#kesmeCompViewToggle button').removeClass('active');
                        $(this).addClass('active');
                        currentView = $(this).data('view');
                        $('#kesmeCompBolge').toggle(currentView === 'bolge');
                        $('#kesmeCompPersonel').toggle(currentView === 'personel');
                        renderTable(currentView);
                    });

                    // Kart Üstü Tür Toggle (Tümü / Olumlu / Olumsuz)
                    $('#kesmeCompTypeToggle button').on('click', function(){
                        switchType($(this).data('type'));
                    });

                    // Modal İçi Tür Toggle (Tümü / Olumlu / Olumsuz)
                    $(document).on('click', '#kesmeModalTypeToggle .kesme-pill-btn', function(){
                        switchType($(this).data('type'));
                    });

                    $(document).on('click', '.kesme-total-trigger', function() {
                        openDistribution(currentType);
                    }).on('keydown', '.kesme-total-trigger', event => {
                        if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            openDistribution(currentType);
                        }
                    });
                })();
                // ========== /KESME/AÇMA KARŞILAŞTIRMA ==========

                $(document).on('click', '.comparison-detail-toggle', function () {
                    const button = $(this);
                    const target = $('#' + button.data('detail-target'));
                    const isOpen = button.attr('aria-expanded') === 'true';
                    const label = button.find('span').text();
                    const subject = label.replace(/ detaylarını (göster|gizle)$/i, '');
                    button.attr('aria-expanded', isOpen ? 'false' : 'true');
                    button.find('span').text(subject + ' detaylarını ' + (isOpen ? 'göster' : 'gizle'));
                    const widget = button.closest('.widget-item');
                    const fixedHeight = parseInt(widget.attr('data-grid-height'), 10);
                    if (fixedHeight && !isOpen) widget.css('height', 'auto');
                    const relayout = function () { if (typeof runDashboardGridLayout === 'function') runDashboardGridLayout(true); };
                    target.stop(true, true);
                    if (isOpen) {
                        target.slideUp(320, function () {
                            if (fixedHeight) widget.css('height', fixedHeight + 'px');
                            relayout();
                        });
                    } else {
                        const startHeight = widget.outerHeight();
                        target.show();
                        const extraHeight = target.outerHeight(true);
                        target.hide();
                        widget.css('min-height', (startHeight + extraHeight) + 'px');
                        relayout();
                        target.slideDown(320, function () {
                            widget.css('min-height', '');
                            relayout();
                        });
                    }
                });

                // DB'den gelen ayarları localStorage'a işle (Sayfa yüklendiğinde bir kez)
                (function() {
                    const dashCfg = window.HOME_DASH_CFG;
                    if (dashCfg.dbSettingsJson !== null) {
                        if (!localStorage.getItem('dashboard_widget_settings')) {
                            localStorage.setItem('dashboard_widget_settings', dashCfg.dbSettingsJson);
                        }
                    }
                    if (dashCfg.dbOrderJson !== null) {
                        if (!localStorage.getItem('dashboard_order')) {
                            localStorage.setItem('dashboard_order', dashCfg.dbOrderJson);
                        }
                    }
                    if (dashCfg.dbFreeLayout !== null) {
                        if (localStorage.getItem('switch_free_layout') === null) {
                            localStorage.setItem('switch_free_layout', dashCfg.dbFreeLayout);
                        }
                    }
                })();

                // Takvim & Alarmlar Widget Etkileşim Fonksiyonları
                window.selectHomeCalendarDay = function(day) {
                    const $card = $('#widget-takvim-alarmlar');
                    if (!$card.length) return;
                    
                    const $clickedCell = $card.find('.cal-day-cell[data-day="' + day + '"]');
                    if ($clickedCell.hasClass('is-selected')) {
                        resetHomeCalendarDayFilter();
                        return;
                    }

                    $card.find('.cal-day-cell').removeClass('is-selected');
                    $clickedCell.addClass('is-selected');

                    const $items = $card.find('.cal-alarm-item');
                    let visibleCount = 0;
                    $items.each(function() {
                        const itemDay = parseInt($(this).data('day'), 10);
                        if (itemDay === day) {
                            $(this).removeClass('d-none');
                            visibleCount++;
                        } else {
                            $(this).addClass('d-none');
                        }
                    });

                    $card.find('#calAlarmCountTitle').text(visibleCount + ' ALARM');
                    $card.find('#btnCalResetFilter').removeClass('d-none');
                };

                window.resetHomeCalendarDayFilter = function() {
                    const $card = $('#widget-takvim-alarmlar');
                    if (!$card.length) return;

                    $card.find('.cal-day-cell').removeClass('is-selected');
                    const $items = $card.find('.cal-alarm-item');
                    $items.removeClass('d-none');
                    $card.find('#calAlarmCountTitle').text($items.length + ' ALARM');
                    $card.find('#btnCalResetFilter').addClass('d-none');
                };

                const dogumAylar = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

                window.renderDogumTakvimi = function($card, secilenGun) {
                    const yil = parseInt($card.attr('data-yil'), 10);
                    const ay = parseInt($card.attr('data-ay'), 10);
                    let veri = [];
                    try { veri = JSON.parse($card.attr('data-dogum') || '[]'); } catch (e) { veri = []; }

                    const gunSayisi = new Date(yil, ay, 0).getDate();
                    const ilkGun = (new Date(yil, ay - 1, 1).getDay() + 6) % 7;
                    const bugun = new Date();
                    const buAy = bugun.getFullYear() === yil && (bugun.getMonth() + 1) === ay;

                    const gunler = {};
                    veri.forEach(function (k) {
                        if (k.ay !== ay) return;
                        const g = Math.min(k.gun, gunSayisi);
                        (gunler[g] = gunler[g] || []).push(k);
                    });

                    let grid = '';
                    for (let i = 0; i < ilkGun; i++) grid += '<div class="cal-day-cell cal-empty"></div>';
                    for (let d = 1; d <= gunSayisi; d++) {
                        let cls = 'cal-day-cell';
                        if (gunler[d]) cls += ' has-alarm';
                        if (buAy && d === bugun.getDate()) cls += ' is-today';
                        else if (yil * 100 + ay < bugun.getFullYear() * 100 + bugun.getMonth() + 1 || (buAy && d < bugun.getDate())) cls += ' dg-past';
                        if (d === secilenGun) cls += ' is-selected';
                        grid += '<div class="' + cls + '" data-day="' + d + '" onclick="selectDogumGunu(this, ' + d + ')"><span class="cal-day-num">' + d + '</span></div>';
                    }
                    $card.find('.dg-days-grid').html(grid);
                    $card.find('.dg-month-title').text(dogumAylar[ay] + ' ' + yil);

                    const gosterilenGun = secilenGun || (buAy ? bugun.getDate() : 0);
                    const gunNoListe = Object.keys(gunler).map(Number).sort(function (a, b) { return a - b; })
                        .filter(function (g) { return g === gosterilenGun; });
                    let html = '';
                    let adet = 0;
                    gunNoListe.forEach(function (g) {
                        gunler[g].forEach(function (k) {
                            adet++;
                            html += $('<div class="cal-alarm-item d-block mb-1"></div>').append(
                                $('<div class="d-flex align-items-center justify-content-between"></div>').append(
                                    $('<span class="cal-alarm-date fw-bold"></span>').text(g + ' ' + dogumAylar[ay].substring(0, 3)),
                                    $('<span class="badge dg-pill cal-mini-pill"></span>').text((yil - k.yil) + '. yaş')
                                ),
                                $('<div class="cal-alarm-text text-truncate fw-semibold text-dark"></div>').text(k.ad).attr('title', k.ad + (k.bilgi ? ' · ' + k.bilgi : ''))
                            )[0].outerHTML;
                        });
                    });
                    if (!html) {
                        html = '<div class="text-center py-3 text-muted" style="font-size: 0.72rem;"><i class="bx bx-cake text-muted opacity-50 fs-3 d-block mb-1"></i><span>' + (secilenGun ? 'Bu gün doğum günü yok' : (buAy ? 'Bugün doğum günü yok' : 'Günü seçerek görün')) + '</span></div>';
                    }
                    $card.find('.dg-list').html(html);
                    $card.find('.dg-count').text(secilenGun || !buAy ? adet + ' DOĞUM GÜNÜ' : 'BUGÜN · ' + adet + ' KİŞİ');
                    $card.find('.dg-reset').toggleClass('d-none', !secilenGun);
                    $card.data('secili', secilenGun || 0);
                };

                window.navigateDogumTakvimi = function(btn, yon) {
                    const $card = $(btn).closest('.dg-card');
                    let yil = parseInt($card.attr('data-yil'), 10);
                    let ay = parseInt($card.attr('data-ay'), 10) + yon;
                    if (ay < 1) { ay = 12; yil--; } else if (ay > 12) { ay = 1; yil++; }
                    $card.attr('data-yil', yil).attr('data-ay', ay);
                    renderDogumTakvimi($card, 0);
                };

                window.selectDogumGunu = function(cell, gun) {
                    const $card = $(cell).closest('.dg-card');
                    renderDogumTakvimi($card, $card.data('secili') === gun ? 0 : gun);
                };

                window.resetDogumGunu = function(btn) {
                    renderDogumTakvimi($(btn).closest('.dg-card'), 0);
                };

                window.loadHeroCalendar = function(year, month) {
                    const $host = $('#heroCalendarHost');
                    if (!$host.length) return;
                    $host.css('opacity', '0.6');
                    $.ajax({
                        url: 'views/home/api.php',
                        type: 'POST',
                        data: { action: 'get-calendar-alarms', layout: 'hero', year: year, month: month },
                        dataType: 'json'
                    }).done(function(res) {
                        if (res.status === 'success' && typeof res.html === 'string') {
                            if (res.html.trim() === '') { $host.remove(); return; }
                            $host.html(res.html);
                            const bugun = parseInt($('#heroCalendar').attr('data-bugun'), 10) || 0;
                            if (window.heroCalState) { window.heroCalState.day = 0; window.applyHeroCalendar(window.heroCalState); }
                            else if (bugun) window.applyHeroCalendar({ open: true, type: 'all', day: bugun });
                        } else {
                            $host.html('<div class="hcal-loading">Takvim yüklenemedi.</div>');
                        }
                    }).fail(function() {
                        $host.html('<div class="hcal-loading">Takvim yüklenemedi.</div>');
                    }).always(function() {
                        $host.css('opacity', '1');
                    });
                };

                window.heroCalState = null;

                window.applyHeroCalendar = function(st) {
                    const $cal = $('#heroCalendar');
                    if (!$cal.length) return;
                    let visible = 0;
                    $cal.find('.hcal-item').each(function() {
                        const $it = $(this);
                        const match = (st.type === 'all' || $it.attr('data-type') === st.type)
                            && (!st.day || parseInt($it.attr('data-day'), 10) === st.day);
                        $it.toggleClass('d-none', !match);
                        if (match) visible++;
                    });
                    $cal.toggleClass('is-collapsed', !st.open);
                    $cal.find('.hcal-day').removeClass('is-selected');
                    if (st.day) $cal.find('.hcal-day[data-day="' + st.day + '"]').addClass('is-selected');
                    $cal.find('.hcal-chip').each(function() {
                        const on = st.open && $(this).attr('data-type') === st.type;
                        $(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
                    });
                    $cal.find('#heroCalNoMatch').toggleClass('d-none', !(st.open && visible === 0 && $cal.find('.hcal-item').length > 0));
                    window.heroCalState = st;
                };

                window.currentHeroCalendarState = function() {
                    if (window.heroCalState) return $.extend({}, window.heroCalState);
                    const $cal = $('#heroCalendar');
                    return { open: !$cal.hasClass('is-collapsed'), type: 'all', day: 0 };
                };

                window.filterHeroCalendar = function(type) {
                    const st = window.currentHeroCalendarState();
                    if (st.open && st.type === type && !st.day) { st.open = false; }
                    else { st.open = true; st.type = type; }
                    st.day = 0;
                    window.applyHeroCalendar(st);
                };

                window.navigateHeroCalendar = function(year, month) {
                    if (month < 1) { month = 12; year--; } else if (month > 12) { month = 1; year++; }
                    window.loadHeroCalendar(year, month);
                };

                window.selectHeroCalendarDay = function(day) {
                    const st = window.currentHeroCalendarState();
                    st.open = true;
                    st.day = st.day === day ? 0 : day;
                    window.applyHeroCalendar(st);
                };

                window.navigateHomeCalendar = function(year, month) {
                    if (month < 1) {
                        month = 12;
                        year--;
                    } else if (month > 12) {
                        month = 1;
                        year++;
                    }

                    const $widget = $('#widget-takvim-alarmlar');
                    $widget.css('opacity', '0.6');

                    $.ajax({
                        url: 'views/home/api.php',
                        type: 'POST',
                        data: {
                            action: 'get-calendar-alarms',
                            year: year,
                            month: month
                        },
                        dataType: 'json'
                    }).done(function(res) {
                        if (res.status === 'success' && res.html) {
                            const $newEl = $(res.html);
                            $widget.replaceWith($newEl);
                            if (typeof initMacControls === 'function') {
                                initMacControls();
                            }
                        }
                    }).always(function() {
                        $('#widget-takvim-alarmlar').css('opacity', '1');
                    });
                };

                // Initialize everything on load
                $(document).ready(function() {
                    (function () {
                        const bugun = parseInt($('#heroCalendar').attr('data-bugun'), 10) || 0;
                        if (bugun && !$('#heroCalendar').hasClass('is-collapsed')) window.heroCalState = { open: true, type: 'all', day: bugun };
                    })();
                    applyWidgetSettings();
                    applySavedWidgetOrder();
                    if (typeof initMacControls === 'function') initMacControls();
                    window.requestAnimationFrame(() => window.requestAnimationFrame(scheduleDashboardReveal));
                    
                    // If free layout is active but no settings exist in localStorage, 
                    // capture current positions and save them so refresh doesn't break layout.
                    if ($('#switch-free-layout').is(':checked')) {
                        const existingSettings = localStorage.getItem('dashboard_widget_settings');
                        if (!existingSettings || existingSettings === '{}') {
                            setTimeout(() => { saveDashboardConfig(true); }, 500);
                        }
                    }
                });
            });
