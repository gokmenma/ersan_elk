<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import {
  AlertCircle,
  AlertTriangle,
  ArrowDownLeft,
  ArrowUpRight,
  Banknote,
  Calendar,
  CalendarDays,
  CalendarRange,
  Calculator,
  Check,
  CheckCircle2,
  CheckSquare,
  ChevronDown,
  ChevronRight,
  CircleDollarSign,
  Clock,
  Coins,
  CreditCard,
  FileText,
  Info,
  Landmark,
  Trash2,
  Lock,
  LockOpen,
  MinusCircle,
  MoreHorizontal,
  PlusCircle,
  Receipt,
  RefreshCw,
  RotateCcw,
  Scale,
  Search,
  SlidersHorizontal,
  Square,
  TrendingDown,
  TrendingUp,
  User,
  Users,
  UtensilsCrossed,
  Wallet,
  X,
} from '@lucide/vue'
import TopBar from '../components/TopBar.vue'
import { bordroApi } from '../services/bordro.js'
import { auth } from '../services/auth.js'

const router = useRouter()

// Yükleme & Veri Durumları
const loading = ref(true)
const refreshing = ref(false)
const error = ref('')
const toast = ref({ show: false, message: '', type: 'success' })

// Dönem ve Liste Verileri
const donemler = ref([])
const selectedDonem = ref(null)
const selectedDonemId = ref('')
const isClosed = ref(false)
const summary = ref({
  personel: 0,
  alacak: 0,
  kesinti: 0,
  net: 0,
  banka: 0,
  sodexo: 0,
  elden: 0,
  diger: 0,
  hesaplanan: 0,
  hesaplanmayan: 0,
})
const items = ref([])

// Arama ve Filtre
const searchQuery = ref('')
const activeFilter = ref('all') // all, calculated, pending, bank, cash

// Modal ve Sheet Durumları
const isDetailOpen = ref(false)
const detailLoading = ref(false)
const detailData = ref(null)
const selectedPersonForDetail = ref(null)
const showBankTooltip = ref(false)
const activeDetailTab = ref('comparison') // 'comparison' | 'official'
const isSummaryExpanded = ref(false)
const detailCache = ref({
  comparison: null,
  official: null,
})

const isPaymentModalOpen = ref(false)
const paymentLoading = ref(false)
const paymentTarget = ref(null)
const paymentForm = ref({
  banka: '',
  sodexo: '',
  diger: '',
})

const isAdjustmentModalOpen = ref(false)
const adjustmentLoading = ref(false)
const adjustmentTarget = ref(null)
const adjustmentKind = ref('gelir') // 'gelir' | 'kesinti'
const adjustmentForm = ref({
  tur: 'prim',
  tutar: '',
  aciklama: '',
  tarih: '',
})

const isMoreActionsOpen = ref(false)
const permissions = ref({ puantaj: false, calculate: false, distribute: false, add_income: false, add_deduction: false, remove: false })

const personActionTarget = ref(null)
const puantajSheet = ref({ open: false, loading: false, error: '', data: null, person: null })

// Özel SPA Onay Modalı
const confirmModal = ref({
  open: false,
  title: '',
  message: '',
  warnings: [],
  confirmText: 'Onayla',
  danger: false,
  action: null,
})

// Toast Yardımcısı
let toastTimer = null
function showToast(message, type = 'success') {
  if (toastTimer) clearTimeout(toastTimer)
  toast.value = { show: true, message, type }
  toastTimer = setTimeout(() => {
    toast.value.show = false
  }, 3500)
}

// Para Formatlayıcı
function formatMoney(amount) {
  if (amount === undefined || amount === null || isNaN(Number(amount))) return '0,00 ₺'
  const val = Number(amount)
  const isNegative = val < 0
  const formatted = new Intl.NumberFormat('tr-TR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(Math.abs(val))
  return `${isNegative ? '-' : ''}${formatted} ₺`
}

// Filtrelenmiş Personel Listesi
const filteredItems = computed(() => {
  let list = items.value
  const query = searchQuery.value.toLocaleLowerCase('tr-TR').trim()

  if (query) {
    list = list.filter((p) => {
      const text = `${p.name} ${p.department} ${p.job}`.toLocaleLowerCase('tr-TR')
      return text.includes(query)
    })
  }

  if (activeFilter.value === 'calculated') {
    list = list.filter((p) => p.is_calculated)
  } else if (activeFilter.value === 'pending') {
    list = list.filter((p) => !p.is_calculated)
  } else if (activeFilter.value === 'bank') {
    list = list.filter((p) => p.banka > 0)
  } else if (activeFilter.value === 'cash') {
    list = list.filter((p) => p.elden > 0 || p.sodexo > 0)
  }

  return list
})

// Verileri Yükle
async function loadBordro(donemToken = null, showLoader = true) {
  if (showLoader) loading.value = true
  else refreshing.value = true
  error.value = ''

  try {
    const params = {}
    if (donemToken) {
      params.donem = donemToken
    } else if (selectedDonemId.value) {
      params.donem = selectedDonemId.value
    }

    const res = await bordroApi.init(params)
    donemler.value = res.donemler || []
    selectedDonem.value = res.selected_donem || null
    selectedDonemId.value = res.selected_donem?.id || (res.donemler?.[0]?.id || '')
    isClosed.value = Boolean(res.is_closed)
    summary.value = res.summary || {
      personel: 0,
      alacak: 0,
      kesinti: 0,
      net: 0,
      banka: 0,
      sodexo: 0,
      elden: 0,
      diger: 0,
      hesaplanan: 0,
      hesaplanmayan: 0,
    }
    items.value = res.items || []
    permissions.value = { ...permissions.value, ...(res.permissions || {}) }
  } catch (err) {
    error.value = err.message || 'Bordro verileri yüklenirken bir hata oluştu.'
    showToast(error.value, 'error')
  } finally {
    loading.value = false
    refreshing.value = false
  }
}

// Dönem Değişimi & Sheet Seçimi
const isPeriodSheetOpen = ref(false)

function openPeriodSheet() {
  isPeriodSheetOpen.value = true
}

function selectPeriodFromSheet(newDonemId) {
  isPeriodSheetOpen.value = false
  if (selectedDonemId.value !== newDonemId) {
    selectedDonemId.value = newDonemId
    selectedTokens.value = []
    loadBordro(newDonemId)
  }
}

function handlePeriodChange(event) {
  const newDonemId = event.target.value
  selectedDonemId.value = newDonemId
  selectedTokens.value = []
  loadBordro(newDonemId)
}

// Onay Modalı Çağırma
function triggerConfirm({ title, message, warnings = [], confirmText = 'Devam Et', danger = false, onConfirm }) {
  confirmModal.value = {
    open: true,
    title,
    message,
    warnings,
    confirmText,
    danger,
    action: onConfirm,
  }
}

async function handleConfirmSubmit() {
  const action = confirmModal.value.action
  confirmModal.value.open = false
  if (action) {
    await action()
  }
}

// Seçim Modu
const selectionMode = ref(false)
const selectedTokens = ref([])

const selectedCount = computed(() => selectedTokens.value.length)
const allVisibleSelected = computed(
  () => filteredItems.value.length > 0 && filteredItems.value.every((p) => selectedTokens.value.includes(p.token)),
)

function toggleSelectionMode() {
  selectionMode.value = !selectionMode.value
  selectedTokens.value = []
}

watch(isClosed, (closed) => {
  if (closed) {
    selectionMode.value = false
    selectedTokens.value = []
  }
})

function isSelected(token) {
  return selectedTokens.value.includes(token)
}

function togglePersonSelection(token) {
  selectedTokens.value = isSelected(token)
    ? selectedTokens.value.filter((t) => t !== token)
    : [...selectedTokens.value, token]
}

function toggleSelectAllVisible() {
  const visible = filteredItems.value.map((p) => p.token)
  if (allVisibleSelected.value) {
    selectedTokens.value = selectedTokens.value.filter((t) => !visible.includes(t))
  } else {
    selectedTokens.value = [...new Set([...selectedTokens.value, ...visible])]
  }
}

// Maaş Hesaplama Preloader Durumu
const calcOverlay = ref({ open: false, total: 0, label: '', step: 0 })
const calcSteps = [
  'Personel kayıtları hazırlanıyor',
  'Puantaj ve izinler okunuyor',
  'Hakediş ve kesintiler hesaplanıyor',
  'Ödeme dağılımı oluşturuluyor',
]
let calcStepTimer = null

function startCalcOverlay(total, label) {
  calcOverlay.value = { open: true, total, label, step: 0 }
  calcStepTimer = setInterval(() => {
    if (calcOverlay.value.step < calcSteps.length - 1) calcOverlay.value.step += 1
  }, 1800)
}

function stopCalcOverlay() {
  if (calcStepTimer) clearInterval(calcStepTimer)
  calcStepTimer = null
  calcOverlay.value.open = false
}

async function runCalculation(tokens, label) {
  if (!tokens.length || calcOverlay.value.open) return
  startCalcOverlay(tokens.length, label)
  try {
    const res = await bordroApi.calculate(selectedDonemId.value, tokens, auth.state.csrfToken)
    await loadBordro(selectedDonemId.value, false)
    showToast(res.message || 'Maaş hesaplaması başarıyla tamamlandı.')
    selectionMode.value = false
    selectedTokens.value = []
  } catch (err) {
    showToast(err.message || 'Maaş hesaplama hatası oluştu.', 'error')
  } finally {
    stopCalcOverlay()
  }
}

// Maaşları Hesapla (Tümü)
function handleCalculatePayroll() {
  if (isClosed.value) {
    showToast('Kapalı dönemde maaş hesaplaması yapılamaz.', 'error')
    return
  }

  triggerConfirm({
    title: 'Maaşlar Hesaplansın mı?',
    message: `${selectedDonem.value?.name || 'Seçili'} dönemindeki tüm personellerin maaş ve hakediş hesaplamaları güncellenecektir.`,
    confirmText: 'Maaşları Hesapla',
    danger: false,
    onConfirm: () => runCalculation(items.value.map((i) => i.token), 'Tüm personel'),
  })
}

// Seçili Personelleri Hesapla
function handleCalculateSelected() {
  if (isClosed.value) {
    showToast('Kapalı dönemde maaş hesaplaması yapılamaz.', 'error')
    return
  }
  if (!selectedTokens.value.length) {
    showToast('Lütfen hesaplanacak personelleri seçin.', 'error')
    return
  }

  const tokens = [...selectedTokens.value]
  triggerConfirm({
    title: 'Seçili Maaşlar Hesaplansın mı?',
    message: `${selectedDonem.value?.name || 'Seçili'} döneminde yalnızca seçtiğiniz ${tokens.length} personelin maaş ve hakediş hesaplaması güncellenecektir.`,
    confirmText: `${tokens.length} Kişiyi Hesapla`,
    danger: false,
    onConfirm: () => runCalculation(tokens, `${tokens.length} personel`),
  })
}

// Tek Personel Hesapla
function handleCalculateSingle(person) {
  if (isClosed.value) {
    showToast('Kapalı dönemde maaş hesaplaması yapılamaz.', 'error')
    return
  }

  triggerConfirm({
    title: 'Personel Maaşı Hesaplansın mı?',
    message: `${person.name} için ${selectedDonem.value?.name || 'seçili'} dönemi maaş ve hakediş hesaplaması güncellenecektir.`,
    confirmText: 'Hesapla',
    danger: false,
    onConfirm: () => runCalculation([person.token], person.name),
  })
}

// Kart Aksiyonları
function handleCardClick(person) {
  if (selectionMode.value) {
    togglePersonSelection(person.token)
    return
  }
  if (!person.is_calculated) {
    showToast('Bu personelin bordrosu henüz hesaplanmadı.', 'error')
    return
  }
  openDetail(person)
}

function openPersonActions(person) {
  personActionTarget.value = person
}

function closePersonActions() {
  personActionTarget.value = null
}

function runPersonAction(kind) {
  const person = personActionTarget.value
  closePersonActions()
  if (!person) return
  if (kind === 'payment') openPaymentModal(person)
  else if (kind === 'detail') openDetail(person)
  else if (kind === 'income') openAdjustmentModal(person, 'gelir')
  else if (kind === 'deduction') openAdjustmentModal(person, 'kesinti')
  else if (kind === 'remove') handleRemovePerson(person)
}

function handleRemovePerson(person) {
  if (isClosed.value) return
  triggerConfirm({
    title: 'Personel Dönemden Çıkarılsın mı?',
    message: `${person.name} ${selectedDonem.value?.name || 'seçili'} dönemi bordrosundan çıkarılacaktır.`,
    confirmText: 'Dönemden Çıkar',
    danger: true,
    onConfirm: async () => {
      try {
        const res = await bordroApi.removePerson(person.token, auth.state.csrfToken)
        showToast(res.message || 'Personel dönemden çıkarıldı.')
        selectedTokens.value = selectedTokens.value.filter((t) => t !== person.token)
        await loadBordro(selectedDonemId.value, false)
      } catch (err) {
        showToast(err.message || 'Personel dönemden çıkarılamadı.', 'error')
      }
    },
  })
}

async function openPuantajSheet(person) {
  puantajSheet.value = { open: true, loading: true, error: '', data: null, person }
  try {
    const res = await bordroApi.getPuantajDetail(person.token)
    puantajSheet.value.data = res
  } catch (err) {
    puantajSheet.value.error = err.message || 'Puantaj detayı yüklenemedi.'
  } finally {
    puantajSheet.value.loading = false
  }
}

const weekdayLabels = ['Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz']
const monthNamesTR = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık']

const dsc = (role, hex) => `var(--dsx-${role}-${hex.slice(1)}, ${hex})`
const calendarThemes = {
  X: ['#eff6ff', '#bfdbfe', '#1d4ed8', '#2563eb'],
  HT: ['#fff7ed', '#fed7aa', '#c2410c', '#ea580c'],
  'Yİ': ['#f0fdf4', '#bbf7d0', '#15803d', '#16a34a'],
  'Bİ': ['#fdf2f8', '#fbcfe8', '#be185d', '#db2777'],
  'Eİ': ['#eef2ff', '#c7d2fe', '#4338ca', '#4f46e5'],
  'Üİ': ['#ecfdf5', '#a7f3d0', '#047857', '#059669'],
  'RTÇ': ['#f0fdfa', '#99f6e4', '#0f766e', '#0d9488'],
  'HTÇ': ['#faf5ff', '#e9d5ff', '#7e22ce', '#9333ea'],
  SGK: ['#fef2f2', '#fecaca', '#b91c1c', '#dc2626'],
  RP: ['#fef2f2', '#fecaca', '#b91c1c', '#dc2626'],
  'Mİ': ['#f0f9ff', '#bae6fd', '#0369a1', '#0284c7'],
  D: ['#fef2f2', '#fecaca', '#991b1b', '#b91c1c'],
  UZ: ['#f8fafc', '#cbd5e1', '#475569', '#64748b'],
  'ÜZ': ['#fff1f2', '#fecdd3', '#be123c', '#e11d48'],
}

function calendarTheme(code) {
  const t = calendarThemes[String(code || '').toLocaleUpperCase('tr-TR')] || ['#f8fafc', '#e2e8f0', '#1e293b', '#2563eb']
  return { bg: dsc('bg', t[0]), border: dsc('bd', t[1]), text: dsc('fg', t[2]), badgeBg: t[3], badgeText: '#ffffff' }
}

const puantajCalendar = computed(() => {
  const data = puantajSheet.value.data
  if (!data?.start_date) return null

  const [year, month] = data.start_date.split('-').map(Number)
  const totalDays = new Date(year, month, 0).getDate()
  const firstWeekday = (new Date(year, month - 1, 1).getDay() + 6) % 7
  const days = data.days || {}

  const cells = Array.from({ length: firstWeekday }, (_, i) => ({ key: `e${i}`, empty: true }))
  const counts = {}
  let paid = 0
  let unpaid = 0

  for (let d = 1; d <= totalDays; d++) {
    const key = `${year}-${String(month).padStart(2, '0')}-${String(d).padStart(2, '0')}`
    const entry = key >= data.start_date && key <= data.end_date ? days[key] || null : null
    cells.push({
      key,
      empty: false,
      day: d,
      isSunday: (firstWeekday + d - 1) % 7 === 6,
      code: entry ? entry.kisa_kod : '',
      title: entry ? `${entry.kisa_kod} : ${entry.name}` : '',
      theme: entry ? calendarTheme(entry.kisa_kod) : { bg: dsc('bg', '#f8fafc'), border: dsc('bd', '#e2e8f0'), text: dsc('fg', '#94a3b8'), badgeBg: 'transparent', badgeText: 'transparent' },
    })
    if (entry) {
      const bucket = entry.paid ? 'paid' : 'unpaid'
      const ck = `${bucket}-${entry.kisa_kod}`
      counts[ck] = counts[ck] || { bucket, code: entry.kisa_kod, name: entry.name, theme: calendarTheme(entry.kisa_kod), count: 0 }
      counts[ck].count += 1
      if (entry.paid) paid += 1
      else unpaid += 1
    }
  }

  const list = Object.values(counts)
  return {
    cells,
    monthLabel: `${monthNamesTR[month - 1]} ${year}`,
    total: paid + unpaid,
    paid,
    unpaid,
    legend: list.sort((a, b) => b.count - a.count),
  }
})

// Dönemi Kapat / Aç
function handleTogglePeriod(forceClose = false) {
  const actionText = isClosed.value ? 'Dönemi Yeniden Aç' : 'Dönemi Kapat'
  triggerConfirm({
    title: `${actionText}?`,
    message: isClosed.value
      ? 'Dönem yeniden düzenleme ve hesaplamalara açılacaktır.'
      : 'Dönem kapatıldığında bordro kayıtları mühürlenir ve üzerinde değişiklik yapılamaz.',
    confirmText: actionText,
    danger: !isClosed.value,
    onConfirm: async () => {
      try {
        const res = await bordroApi.togglePeriod(selectedDonemId.value, isClosed.value, forceClose, auth.state.csrfToken)
        if (res.status === 'warning' && Array.isArray(res.warnings) && res.warnings.length > 0) {
          triggerConfirm({
            title: 'Tamamlanmamış İşlemler Var',
            message: 'Bu döneme ait tamamlanmamış kayıtlar tespit edildi:',
            warnings: res.warnings,
            confirmText: 'Yine de Kapat',
            danger: true,
            onConfirm: () => handleTogglePeriod(true),
          })
          return
        }
        showToast(res.message || 'Dönem durumu güncellendi.')
        await loadBordro(selectedDonemId.value, false)
      } catch (err) {
        showToast(err.message || 'Dönem işlemi başarısız oldu.', 'error')
      }
    },
  })
}

// Tüm Ödeme Dağılımlarını Sıfırla
function handleResetAllPayments() {
  if (isClosed.value) return
  triggerConfirm({
    title: 'Ödeme Dağılımları Sıfırlansın mı?',
    message: 'Tüm personellerin manuel ödeme dağılımları kaldırılacak ve kurallara göre varsayılan tutarlar yeniden hesaplanacaktır.',
    confirmText: 'Dağılımları Sıfırla',
    danger: true,
    onConfirm: async () => {
      try {
        const res = await bordroApi.resetAllPayments(selectedDonemId.value, auth.state.csrfToken)
        showToast(res.message || 'Ödeme dağılımları sıfırlandı.')
        await loadBordro(selectedDonemId.value, false)
      } catch (err) {
        showToast(err.message || 'Sıfırlama işlemi başarısız oldu.', 'error')
      }
    },
  })
}

// Detay HTML Temizleyici (Masaüstü gereksiz başlık ve alt banner'ları temizler, akordiyon başlangıç durumunu ayarlar)
function sanitizeDetailHtml(html, tabType) {
  if (!html) return ''
  const host = document.createElement('div')
  host.innerHTML = html

  if (tabType === 'comparison') {
    // get-detail-old temizliği: masaüstü header kartı, banner ve layout butonları
    host.querySelector('.header-glass')?.remove()
    host.querySelector('.net-bottom-banner')?.remove()
    host.querySelector('.btn-toggle-net-expand')?.remove()
    host.querySelector('.layout-switch')?.remove()

    // 1. Ana hesap panellerini mobilde varsayılan olarak açık (show) tut ve aria-expanded="true" yap
    host.querySelectorAll('.bordro-main-calculation-collapse').forEach(panel => {
      panel.classList.add('show')
    })
    host.querySelectorAll('.calculation-toggle').forEach(btn => {
      btn.setAttribute('aria-expanded', 'true')
    })

    // 2. Ödeme türleri alt kırılım (child-row) akordiyon satırlarını varsayılan olarak KAPALI yap
    host.querySelectorAll('.child-row.collapse').forEach(row => {
      row.classList.remove('show')
    })
    host.querySelectorAll('.parent-row[data-bs-target], .parent-row[data-target]').forEach(pRow => {
      pRow.setAttribute('aria-expanded', 'false')
    })
  } else {
    // get-detail (resmî döküm) temizliği
    host.querySelector('.person-header-card')?.remove()
    host.querySelector('.summary-badge')?.remove()
  }

  return host.innerHTML
}

// Bordro Detay Tablosunda Akordiyon ve Panel Aç/Kapa Tıklama Yöneticisi
function handleDetailTableClick(event) {
  const container = event.currentTarget
  if (!container) return

  // 1. Ödeme Türleri / Alt Kırılım Akordiyon Satırı (.parent-row)
  const parentRow = event.target.closest('.parent-row')
  if (parentRow && container.contains(parentRow)) {
    const targetSelector = (parentRow.getAttribute('data-bs-target') || parentRow.getAttribute('data-target') || '').trim()
    if (targetSelector) {
      event.preventDefault()
      event.stopPropagation()

      // Hedef alt satırları bul (.colPuantaj_xxx, .cBaseHakedis_xxx vb.)
      try {
        const targets = container.querySelectorAll(targetSelector)
        if (targets.length > 0) {
          const isExpanded = parentRow.getAttribute('aria-expanded') === 'true'
          const nextState = !isExpanded

          parentRow.setAttribute('aria-expanded', String(nextState))
          targets.forEach(el => {
            if (nextState) {
              el.classList.add('show')
            } else {
              el.classList.remove('show')
            }
          })
        }
      } catch (e) {
        console.warn('Accordion querySelector error:', e)
      }
      return
    }
  }

  // 2. Ana Hesap Kart Başlığı (.calculation-toggle)
  const calcToggle = event.target.closest('.calculation-toggle')
  if (calcToggle && container.contains(calcToggle)) {
    const targetSelector = (
      calcToggle.getAttribute('data-collapse-target') ||
      calcToggle.getAttribute('data-bs-target') ||
      calcToggle.getAttribute('data-target') ||
      ''
    ).trim()

    if (targetSelector) {
      event.preventDefault()
      event.stopPropagation()

      try {
        const target = container.querySelector(targetSelector)
        if (target) {
          const isExpanded = calcToggle.getAttribute('aria-expanded') === 'true'
          const nextState = !isExpanded

          calcToggle.setAttribute('aria-expanded', String(nextState))
          if (nextState) {
            target.classList.add('show')
          } else {
            target.classList.remove('show')
          }
        }
      } catch (e) {
        console.warn('Panel toggle querySelector error:', e)
      }
    }
  }
}

// Belirli bir detay sekmesini yükle (cache destekli)
async function loadDetailContent(person, tabType) {
  if (detailCache.value[tabType]) {
    detailData.value = detailCache.value[tabType]
    return
  }

  detailLoading.value = true
  try {
    const action = tabType === 'comparison' ? 'get-detail-old' : 'get-detail'
    const res = await bordroApi.getDetail(person.token, action)
    if (res && res.html) {
      res.html = sanitizeDetailHtml(res.html, tabType)
    }
    detailCache.value[tabType] = res
    detailData.value = res
  } catch (err) {
    showToast(err.message || 'Bordro detayı alınamadı.', 'error')
  } finally {
    detailLoading.value = false
  }
}

// Bordro Detayını Aç
async function openDetail(person) {
  selectedPersonForDetail.value = person
  isDetailOpen.value = true
  detailCache.value = { comparison: null, official: null }
  detailData.value = null
  showBankTooltip.value = false
  isSummaryExpanded.value = false
  // Masaüstündeki gibi varsayılan olarak Karşılaştırmalı Hesap ile başla
  activeDetailTab.value = 'comparison'
  await loadDetailContent(person, 'comparison')
}

// Sekme Değiştir (Karşılaştırmalı Hesap <-> Resmî Bordro Dökümü)
async function switchDetailTab(tabType) {
  if (activeDetailTab.value === tabType) return
  activeDetailTab.value = tabType
  if (selectedPersonForDetail.value) {
    await loadDetailContent(selectedPersonForDetail.value, tabType)
  }
}

// Ödeme Dağıtımı Modalı Aç
function openPaymentModal(person) {
  if (isClosed.value) return
  paymentTarget.value = person
  paymentForm.value = {
    banka: person.banka > 0 ? String(person.banka) : '',
    sodexo: person.sodexo > 0 ? String(person.sodexo) : '',
    diger: person.diger > 0 ? String(person.diger) : '',
  }
  isPaymentModalOpen.value = true
}

// Kalan Elden Hesaplama (Canlı gösterim)
const computedEldenPreview = computed(() => {
  if (!paymentTarget.value) return 0
  const net = Number(paymentTarget.value.net) || 0
  const banka = Number(String(paymentForm.value.banka).replace(',', '.')) || 0
  const sodexo = Number(String(paymentForm.value.sodexo).replace(',', '.')) || 0
  const diger = Number(String(paymentForm.value.diger).replace(',', '.')) || 0
  return Math.max(0, net - (banka + sodexo + diger))
})

async function submitPaymentDistribution() {
  if (!paymentTarget.value) return
  paymentLoading.value = true
  try {
    const res = await bordroApi.distribute(
      paymentTarget.value.token,
      {
        banka: paymentForm.value.banka,
        sodexo: paymentForm.value.sodexo,
        diger: paymentForm.value.diger,
      },
      auth.state.csrfToken
    )
    showToast(res.message || 'Ödeme dağılımı güncellendi.')
    isPaymentModalOpen.value = false
    await loadBordro(selectedDonemId.value, false)
  } catch (err) {
    showToast(err.message || 'Ödeme dağılımı kaydedilemedi.', 'error')
  } finally {
    paymentLoading.value = false
  }
}

// Gelir / Kesinti Modalı Aç
function openAdjustmentModal(person, kind) {
  if (isClosed.value) return
  adjustmentTarget.value = person
  adjustmentKind.value = kind
  adjustmentForm.value = {
    tur: kind === 'gelir' ? 'prim' : 'avans',
    tutar: '',
    aciklama: '',
    tarih: new Intl.DateTimeFormat('tr-TR').format(new Date()),
  }
  isAdjustmentModalOpen.value = true
}

async function submitAdjustment() {
  if (!adjustmentTarget.value) return
  if (!adjustmentForm.value.tutar || isNaN(Number(adjustmentForm.value.tutar.replace(',', '.')))) {
    showToast('Lütfen geçerli bir tutar girin.', 'error')
    return
  }
  if (!adjustmentForm.value.aciklama.trim()) {
    showToast('Lütfen bir açıklama girin.', 'error')
    return
  }

  adjustmentLoading.value = true
  try {
    const res = await bordroApi.addAdjustment(
      {
        kind: adjustmentKind.value,
        personelToken: adjustmentTarget.value.personel_token,
        donemToken: selectedDonemId.value,
        tur: adjustmentForm.value.tur,
        tutar: adjustmentForm.value.tutar,
        aciklama: adjustmentForm.value.aciklama,
        tarih: adjustmentForm.value.tarih,
      },
      auth.state.csrfToken
    )
    showToast(res.message || `${adjustmentKind.value === 'gelir' ? 'Gelir' : 'Kesinti'} başarıyla eklendi.`)
    isAdjustmentModalOpen.value = false
    await loadBordro(selectedDonemId.value, false)
  } catch (err) {
    showToast(err.message || 'İşlem gerçekleştirilemedi.', 'error')
  } finally {
    adjustmentLoading.value = false
  }
}

onMounted(() => {
  loadBordro()
})
</script>

<template>
  <section class="ds-screen ds-payroll" :aria-busy="loading">
    <!-- 1. Üst Bar -->
    <TopBar
      title="Bordro"
      eyebrow="MAAŞ & BORDRO YÖNETİMİ"
      :subtitle="selectedDonem?.name ? `${selectedDonem.name} dönemi hakediş ve dağılım özeti` : 'Dönemsel hakediş, kesinti ve ödeme dağılımı'"
      :back="true"
    >
      <template #actions>
        <button
          type="button"
          class="clay-circle-btn"
          :class="{ 'clay-circle-btn--active': selectionMode }"
          :title="selectionMode ? 'Seçimi Kapat' : 'Personel Seç'"
          :aria-label="selectionMode ? 'Personel Seçimini Kapat' : 'Personel Seç'"
          :aria-pressed="selectionMode"
          :disabled="isClosed || loading || !items.length"
          v-if="permissions.calculate"
          @click="toggleSelectionMode"
        >
          <component :is="selectionMode ? X : CheckSquare" :size="18" />
        </button>

        <button
          type="button"
          class="clay-circle-btn"
          title="Diğer İşlemler"
          aria-label="Diğer İşlemler Menüsü"
          @click="isMoreActionsOpen = true"
        >
          <MoreHorizontal :size="18" />
        </button>

        <button
          type="button"
          class="clay-circle-btn clay-circle-btn--primary"
          title="Maaşları Hesapla"
          aria-label="Tüm Maaşları Hesapla"
          :disabled="isClosed || loading || !items.length"
          v-if="permissions.calculate"
          @click="handleCalculatePayroll"
        >
          <Calculator :size="18" />
        </button>
      </template>
    </TopBar>

    <!-- Bildirim Balonu (Toast) -->
    <Transition name="fade">
      <div
        v-if="toast.show"
        class="payroll-toast"
        :class="toast.type === 'error' ? 'payroll-toast--error' : 'payroll-toast--success'"
        role="alert"
      >
        <component :is="toast.type === 'error' ? AlertCircle : CheckCircle2" :size="18" />
        <span>{{ toast.message }}</span>
      </div>
    </Transition>

    <!-- Yükleniyor İskeleti -->
    <div v-if="loading" class="clay-skeleton-grid" role="status" aria-label="Bordro verileri yükleniyor">
      <div class="clay-skeleton-card clay-skeleton-card--sm"></div>
      <div class="clay-skeleton-card clay-skeleton-card--md"></div>
      <div class="clay-skeleton-card clay-skeleton-card--lg"></div>
    </div>

    <!-- Hata Durumu -->
    <div v-else-if="error" class="clay-state-card" role="alert">
      <AlertTriangle :size="28" class="text-rose-500" />
      <strong>Bordro Verileri Alınamadı</strong>
      <p>{{ error }}</p>
      <button type="button" class="clay-retry-btn" @click="loadBordro(selectedDonemId)">
        <RefreshCw :size="16" /> Tekrar Dene
      </button>
    </div>

    <template v-else>
      <!-- 2. Dönem Seçimi Kartı (Raporlar sayfası standardı) -->
      <section class="date-filter-section">
        <!-- Gizli select (uyumluluk ve erişilebilirlik için) -->
        <select
          id="bordroPeriodSelect"
          v-model="selectedDonemId"
          class="sr-only"
          aria-label="Bordro dönemi seçin"
          tabindex="-1"
          @change="handlePeriodChange"
        >
          <option v-if="!donemler.length" value="">Dönem bulunamadı</option>
          <option
            v-for="d in donemler"
            :key="d.id"
            :value="d.id"
          >
            {{ d.name }} {{ d.closed ? '(Kapalı)' : '' }}
          </option>
        </select>

        <div
          class="date-range-badge bento-card bento-card--white cursor-pointer"
          role="button"
          tabindex="0"
          aria-label="Bordro dönemi değiştir"
          @click="openPeriodSheet"
        >
          <div class="date-range-badge__left">
            <span class="date-icon-box">
              <CalendarRange :size="17" class="text-primary" />
            </span>
            <div class="date-range-badge__meta">
              <small class="date-label-sub">
                Bordro Dönemi
                <span v-if="selectedDonem?.start_date && selectedDonem?.end_date" class="date-range-sub-dates">
                  ({{ selectedDonem.start_date }} — {{ selectedDonem.end_date }})
                </span>
              </small>
              <div class="date-range-value-row">
                <strong class="date-range-text">{{ selectedDonem?.name || 'Dönem seçin' }}</strong>
                <span
                  v-if="selectedDonem"
                  class="period-mini-status"
                  :class="isClosed ? 'period-mini-status--closed' : 'period-mini-status--open'"
                >
                  <component :is="isClosed ? Lock : LockOpen" :size="10" />
                  {{ isClosed ? 'Kapalı' : 'Açık' }}
                </span>
              </div>
            </div>
          </div>

          <button
            type="button"
            class="date-change-link"
            tabindex="-1"
          >
            <span>Değiştir</span>
            <ChevronDown :size="14" />
          </button>
        </div>
      </section>

      <!-- 3. Özet Metrikleri (Kompakt Bento Hero Kartı) -->
      <section class="bento-card bento-card--dark payroll-kpi-hero">
        <!-- Üst Satır: Başlık & Hakediş/Kesinti Özeti -->
        <div class="payroll-hero-top">
          <span class="dark-pill-tag">
            <span class="bento-status-dot"></span> TOPLAM HAKEDİŞ
          </span>
          <div class="payroll-hero-stats">
            <span class="hero-stat-item">
              Net Ödenecek: <strong>{{ formatMoney(summary.net) }}</strong>
            </span>
            <span class="hero-stat-item hero-stat-item--deduct">
              Kesinti: <strong>-{{ formatMoney(summary.kesinti) }}</strong>
            </span>
          </div>
        </div>

        <!-- Orta Satır: Büyük Net Tutar -->
        <div class="payroll-hero-mid">
          <div class="payroll-hero-amount-wrap">
            <strong class="payroll-hero-amount">{{ formatMoney(summary.alacak) }}</strong>
            <span class="payroll-hero-sublabel">toplam hakediş tutarı</span>
          </div>
          <span class="payroll-personnel-badge">
            <Users :size="12" />
            {{ summary.personel }} Personel
          </span>
        </div>

        <!-- Alt Bölüm: 3'lü Ödeme Dağıtım Kanalları (Banka, Elden, Sodexo) -->
        <div class="payroll-hero-channels">
          <div class="hero-channel-card">
            <div class="hero-channel-label">
              <Landmark :size="12" class="text-blue-400" />
              <span>BANKA</span>
            </div>
            <strong class="hero-channel-value text-blue-200">{{ formatMoney(summary.banka) }}</strong>
          </div>

          <div v-if="!summary.elden_gizli" class="hero-channel-card">
            <div class="hero-channel-label">
              <Wallet :size="12" class="text-amber-400" />
              <span>ELDEN</span>
            </div>
            <strong class="hero-channel-value text-amber-200">{{ formatMoney(summary.elden) }}</strong>
          </div>

          <div class="hero-channel-card">
            <div class="hero-channel-label">
              <UtensilsCrossed :size="12" class="text-cyan-400" />
              <span>SODEXO</span>
            </div>
            <strong class="hero-channel-value text-cyan-200">{{ formatMoney(summary.sodexo) }}</strong>
          </div>
        </div>
      </section>

      <!-- 4. Arama -->
      <section class="payroll-filter-section">
        <div class="payroll-search-box">
          <Search :size="18" class="payroll-search-icon" />
          <input
            v-model="searchQuery"
            type="search"
            placeholder="Personel, departman veya görev ara..."
            class="payroll-search-input"
            aria-label="Personel ara"
          />
          <button
            v-if="searchQuery"
            type="button"
            class="payroll-search-clear"
            aria-label="Aramayı temizle"
            @click="searchQuery = ''"
          >
            <X :size="16" />
          </button>
        </div>
      </section>

      <!-- 4.1 Seçim Araç Çubuğu -->
      <section v-if="selectionMode && !isClosed" class="payroll-select-bar">
        <button type="button" class="payroll-select-toggle" @click="toggleSelectAllVisible">
          <component :is="allVisibleSelected ? CheckSquare : Square" :size="15" />
          <span>{{ allVisibleSelected ? 'Seçimi Kaldır' : 'Görünenleri Seç' }}</span>
        </button>
      </section>

      <!-- 5. Personel Bordro Kartları Listesi -->
      <section class="payroll-cards-stack">
        <div v-if="!filteredItems.length" class="clay-state-card">
          <Users :size="24" class="text-slate-400" />
          <strong>Kayıt Bulunamadı</strong>
          <p v-if="searchQuery">"{{ searchQuery }}" aramasına uygun personel bulunamadı.</p>
          <p v-else>Bu dönem için kayıtlı bordro personeli bulunmuyor.</p>
        </div>

        <article
          v-for="person in filteredItems"
          :key="person.token"
          class="bento-card bento-card--white payroll-person-card"
          :class="{ 'payroll-person-card--selected': selectionMode && isSelected(person.token) }"
          role="button"
          tabindex="0"
          @click="handleCardClick(person)"
          @keydown.enter.self="handleCardClick(person)"
        >
          <!-- Üst Bilgi Satırı -->
          <div class="payroll-card-header">
            <button
              v-if="selectionMode"
              type="button"
              class="payroll-select-check"
              :class="{ 'payroll-select-check--on': isSelected(person.token) }"
              :aria-pressed="isSelected(person.token)"
              :aria-label="`${person.name} seç`"
              @click.stop="togglePersonSelection(person.token)"
            >
              <Check v-if="isSelected(person.token)" :size="16" />
            </button>
            <div class="payroll-avatar-box">
              <img
                v-if="person.avatar"
                :src="person.avatar"
                :alt="person.name"
                class="payroll-avatar-img"
                loading="lazy"
              />
              <div v-else class="payroll-avatar-initials">
                {{ person.initials }}
              </div>
            </div>

            <div class="payroll-person-meta">
              <div class="payroll-person-name-row">
                <h3 class="payroll-person-name">{{ person.name }}</h3>
                <span
                  class="payroll-status-pill"
                  :class="person.is_calculated ? 'payroll-status-pill--calc' : 'payroll-status-pill--pending'"
                >
                  {{ person.is_calculated ? 'Hesaplandı' : 'Bekliyor' }}
                </span>
              </div>
              <p class="payroll-person-sub">
                {{ person.department }} · {{ person.job }}
              </p>
            </div>

            <div class="payroll-net-col">
              <span class="payroll-net-label">NET TUTAR</span>
              <strong
                class="payroll-net-value"
                :class="person.net < 0 ? 'text-rose-600' : 'text-emerald-600'"
              >
                {{ formatMoney(person.net) }}
              </strong>
            </div>
          </div>

          <!-- Metrik Izgarası (2x3) -->
          <div class="payroll-breakdown-grid">
            <component
              :is="permissions.puantaj ? 'button' : 'div'"
              :type="permissions.puantaj ? 'button' : undefined"
              class="breakdown-item"
              :class="{ 'breakdown-item--button': permissions.puantaj }"
              :aria-label="permissions.puantaj ? 'Puantaj detayını aç' : undefined"
              @click.stop="permissions.puantaj && openPuantajSheet(person)"
            >
              <span class="breakdown-label"><CalendarDays :size="12" /> Gün</span>
              <strong class="breakdown-value">{{ person.work_days }} gün</strong>
            </component>

            <div class="breakdown-item">
              <span class="breakdown-label"><TrendingUp :size="12" /> Alacak</span>
              <strong class="breakdown-value">{{ formatMoney(person.alacak) }}</strong>
            </div>

            <div class="breakdown-item breakdown-item--danger">
              <span class="breakdown-label"><TrendingDown :size="12" /> Kesinti</span>
              <strong class="breakdown-value text-rose-600">{{ formatMoney(person.kesinti + person.icra) }}</strong>
            </div>

            <div class="breakdown-item breakdown-item--blue">
              <span class="breakdown-label"><Landmark :size="12" /> Banka</span>
              <strong class="breakdown-value text-blue-600">{{ formatMoney(person.banka) }}</strong>
            </div>

            <div class="breakdown-item breakdown-item--cyan">
              <span class="breakdown-label"><UtensilsCrossed :size="12" /> Sodexo</span>
              <strong class="breakdown-value text-cyan-600">{{ formatMoney(person.sodexo) }}</strong>
            </div>

            <div v-if="!summary.elden_gizli" class="breakdown-item breakdown-item--amber">
              <span class="breakdown-label"><Banknote :size="12" /> Elden</span>
              <strong class="breakdown-value text-amber-600">{{ formatMoney(person.elden) }}</strong>
            </div>
          </div>

          <!-- Aksiyon Butonları -->
          <footer v-if="!selectionMode" class="payroll-card-actions">
            <button
              v-if="permissions.calculate"
              type="button"
              class="payroll-action-btn payroll-action-btn--primary"
              :disabled="isClosed || calcOverlay.open"
              aria-label="Bu Personelin Maaşını Hesapla"
              @click.stop="handleCalculateSingle(person)"
            >
              <Calculator :size="16" />
              <span>Hesapla</span>
            </button>

            <button
              type="button"
              class="payroll-action-btn"
              aria-label="Personel İşlemleri"
              @click.stop="openPersonActions(person)"
            >
              <MoreHorizontal :size="16" />
              <span>İşlemler</span>
            </button>
          </footer>
        </article>
      </section>
    </template>

    <!-- ==================== MODALLAR & BOTTOM SHEETS ==================== -->

    <!-- 1. BORDRO DETAY BOTTOM SHEET -->
    <Transition name="fade">
      <div
        v-if="isDetailOpen"
        class="payroll-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Bordro Detay Penceresi"
        @click.self="isDetailOpen = false"
      >
        <div class="payroll-modal-sheet">
          <div class="sheet-drag-handle"></div>

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">BORDRO DÖKÜMÜ</span>
              <h2 class="payroll-sheet-title">
                {{ selectedPersonForDetail?.name || 'Personel Bordrosu' }}
              </h2>
              <p class="payroll-sheet-subtitle">
                {{ selectedPersonForDetail?.department }} · {{ selectedPersonForDetail?.job }}
              </p>
            </div>
            <button
              type="button"
              class="clay-circle-btn"
              aria-label="Kapat"
              @click="isDetailOpen = false"
            >
              <X :size="18" />
            </button>
          </header>

          <div class="payroll-sheet-body">
            <!-- İlk Açılış Yükleniyor Göstergesi -->
            <div v-if="detailLoading && !detailData" class="payroll-detail-loading">
              <div class="payroll-spinner"></div>
              <span>Bordro hesaplama kalemleri hazırlanıyor…</span>
            </div>

            <template v-else-if="detailData">
              <!-- Kompakt & Katlanabilir Bento Özet Bandı (Yer Tasarruflu) -->
              <section class="detail-summary-strip bento-card">
                <div class="summary-strip-main" @click="isSummaryExpanded = !isSummaryExpanded">
                  <div class="strip-net-badge">
                    <span class="strip-net-eyebrow">ELE GEÇEN NET</span>
                    <strong class="strip-net-val">{{ detailData.summary?.net_maas || formatMoney(selectedPersonForDetail?.net) }}</strong>
                  </div>

                  <div class="strip-chips-scroll">
                    <span v-if="detailData.summary?.banka" class="strip-pill strip-pill--bank">
                      <Landmark :size="12" />
                      <strong>Banka:</strong> {{ detailData.summary?.banka }}
                    </span>
                    <span v-if="detailData.summary?.elden" class="strip-pill strip-pill--cash">
                      <Banknote :size="12" />
                      <strong>Elden:</strong> {{ detailData.summary?.elden }}
                    </span>
                    <span v-if="detailData.summary?.sodexo" class="strip-pill strip-pill--sodexo">
                      <UtensilsCrossed :size="12" />
                      <strong>Sodexo:</strong> {{ detailData.summary?.sodexo }}
                    </span>
                    <span v-if="detailData.summary?.diger" class="strip-pill strip-pill--other">
                      <Wallet :size="12" />
                      <strong>Diğer:</strong> {{ detailData.summary?.diger }}
                    </span>
                  </div>

                  <button
                    type="button"
                    class="strip-toggle-btn"
                    :class="{ 'is-expanded': isSummaryExpanded }"
                    :title="isSummaryExpanded ? 'Özeti Daralt' : 'Hakediş & Kesinti Detayını Göster'"
                    aria-label="Detaylı Özeti Aç/Kapat"
                  >
                    <ChevronDown :size="16" />
                  </button>
                </div>

                <!-- İsteğe Bağlı Genişleyen Kırılım (Hakediş, Kesinti, Banka Detayı) -->
                <div v-if="isSummaryExpanded" class="summary-expanded-drawer">
                  <div class="drawer-stats-grid">
                    <div class="drawer-stat-item">
                      <span class="drawer-stat-label">TOPLAM HAKEDİŞ</span>
                      <strong class="drawer-stat-val text-emerald-600">{{ detailData.summary?.brut_toplam || '—' }}</strong>
                    </div>
                    <div class="drawer-stat-item">
                      <span class="drawer-stat-label">TOPLAM KESİNTİ</span>
                      <strong class="drawer-stat-val text-rose-500">{{ detailData.summary?.kesinti_toplam || '—' }}</strong>
                    </div>
                  </div>

                  <div
                    v-if="detailData.summary?.banka_detay"
                    class="banka-tooltip-box mt-2"
                    v-html="detailData.summary?.banka_detay"
                  ></div>
                </div>
              </section>

              <!-- İki Türlü Gösterim Sekmeleri (Masaüstündeki gibi) -->
              <div class="payroll-detail-tabs-bar clay-tabs-wrap">
                <button
                  type="button"
                  class="clay-filter-pill"
                  :class="{ active: activeDetailTab === 'comparison' }"
                  @click="switchDetailTab('comparison')"
                >
                  <Scale :size="14" />
                  <span>Karşılaştırmalı Hesap</span>
                </button>
                <button
                  type="button"
                  class="clay-filter-pill"
                  :class="{ active: activeDetailTab === 'official' }"
                  @click="switchDetailTab('official')"
                >
                  <FileText :size="14" />
                  <span>Resmî Bordro Dökümü</span>
                </button>
              </div>

              <!-- Sekme İçerik Yükleniyor -->
              <div v-if="detailLoading" class="payroll-detail-loading payroll-tab-loading">
                <div class="payroll-spinner"></div>
                <span>{{ activeDetailTab === 'comparison' ? 'Karşılaştırmalı hesap tablosu hazırlanıyor…' : 'Resmî bordro dökümü hazırlanıyor…' }}</span>
              </div>

              <!-- Sekme 1: Karşılaştırmalı Hesap Gösterimi (get-detail-old) -->
              <div
                v-else-if="activeDetailTab === 'comparison'"
                class="payroll-legacy-container payroll-comparison-container"
                @click="handleDetailTableClick"
                v-html="detailData.html || '<p class=\'p-3 text-slate-400\'>Hesap dökümü bulunamadı.</p>'"
              ></div>

              <!-- Sekme 2: Resmî Bordro Dökümü Gösterimi (get-detail) -->
              <div
                v-else-if="activeDetailTab === 'official'"
                class="payroll-legacy-container payroll-official-container"
                @click="handleDetailTableClick"
                v-html="detailData.html || '<p class=\'p-3 text-slate-400\'>Resmî bordro dökümü bulunamadı.</p>'"
              ></div>
            </template>
          </div>
        </div>
      </div>
    </Transition>

    <!-- 2. ÖDEME DAĞILIMI DÜZENLE MODALI -->
    <Transition name="fade">
      <div
        v-if="isPaymentModalOpen"
        class="payroll-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Ödeme Dağılımını Düzenle"
        @click.self="isPaymentModalOpen = false"
      >
        <div class="payroll-modal-sheet payroll-modal-sheet--form">
          <div class="sheet-drag-handle"></div>

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">ÖDEME DAĞILIMI</span>
              <h2 class="payroll-sheet-title">{{ paymentTarget?.name }}</h2>
              <p class="payroll-sheet-subtitle">
                Net Tutar: <b>{{ formatMoney(paymentTarget?.net) }}</b>
              </p>
            </div>
            <button
              type="button"
              class="clay-circle-btn"
              aria-label="Kapat"
              @click="isPaymentModalOpen = false"
            >
              <X :size="18" />
            </button>
          </header>

          <form class="payroll-modal-form" @submit.prevent="submitPaymentDistribution">
            <div class="form-group">
              <label for="inputBanka">Banka Ödemesi (₺)</label>
              <input
                id="inputBanka"
                v-model="paymentForm.banka"
                type="text"
                inputmode="decimal"
                placeholder="0,00"
                class="clay-form-input"
              />
            </div>

            <div class="form-group">
              <label for="inputSodexo">Sodexo Ödemesi (₺)</label>
              <input
                id="inputSodexo"
                v-model="paymentForm.sodexo"
                type="text"
                inputmode="decimal"
                placeholder="0,00"
                class="clay-form-input"
              />
            </div>

            <div class="form-group">
              <label for="inputDiger">Diğer Ödeme (₺)</label>
              <input
                id="inputDiger"
                v-model="paymentForm.diger"
                type="text"
                inputmode="decimal"
                placeholder="0,00"
                class="clay-form-input"
              />
            </div>

            <!-- Otomatik Kalan Elden Tutar -->
            <div v-if="!summary.elden_gizli" class="payment-preview-box">
              <span>Otomatik Elden Ödeme:</span>
              <strong>{{ formatMoney(computedEldenPreview) }}</strong>
            </div>

            <div class="modal-form-actions">
              <button
                type="button"
                class="clay-btn clay-btn--cancel"
                @click="isPaymentModalOpen = false"
              >
                Vazgeç
              </button>
              <button
                type="submit"
                class="clay-btn clay-btn--primary"
                :disabled="paymentLoading"
              >
                <component :is="paymentLoading ? RefreshCw : Check" :size="16" :class="{ 'animate-spin': paymentLoading }" />
                <span>{{ paymentLoading ? 'Kaydediliyor…' : 'Dağılımı Kaydet' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </Transition>

    <!-- 3. GELİR / KESİNTİ EKLE MODALI -->
    <Transition name="fade">
      <div
        v-if="isAdjustmentModalOpen"
        class="payroll-modal-backdrop"
        role="dialog"
        aria-modal="true"
        :aria-label="adjustmentKind === 'gelir' ? 'Gelir Ekle' : 'Kesinti Ekle'"
        @click.self="isAdjustmentModalOpen = false"
      >
        <div class="payroll-modal-sheet payroll-modal-sheet--form">
          <div class="sheet-drag-handle"></div>

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">
                {{ adjustmentKind === 'gelir' ? 'EK GELİR EKLE' : 'KESİNTİ EKLE' }}
              </span>
              <h2 class="payroll-sheet-title">{{ adjustmentTarget?.name }}</h2>
              <p class="payroll-sheet-subtitle">
                {{ adjustmentKind === 'gelir' ? 'Prim, mesai veya ikramiye' : 'Avans, icra veya izin kesintisi' }}
              </p>
            </div>
            <button
              type="button"
              class="clay-circle-btn"
              aria-label="Kapat"
              @click="isAdjustmentModalOpen = false"
            >
              <X :size="18" />
            </button>
          </header>

          <form class="payroll-modal-form" @submit.prevent="submitAdjustment">
            <div class="form-group">
              <label for="adjTur">İşlem Türü</label>
              <select id="adjTur" v-model="adjustmentForm.tur" class="clay-form-input">
                <template v-if="adjustmentKind === 'gelir'">
                  <option value="prim">Prim</option>
                  <option value="mesai">Fazla Mesai</option>
                  <option value="ikramiye">İkramiye</option>
                  <option value="yol">Yol Yardımı</option>
                  <option value="yemek">Yemek Yardımı</option>
                  <option value="diger">Diğer Ek Ödeme</option>
                </template>
                <template v-else>
                  <option value="avans">Avans</option>
                  <option value="icra">İcra</option>
                  <option value="nafaka">Nafaka</option>
                  <option value="izin_kesinti">Ücretsiz İzin</option>
                  <option value="diger">Diğer Kesinti</option>
                </template>
              </select>
            </div>

            <div class="form-group">
              <label for="adjTutar">Tutar (₺)</label>
              <input
                id="adjTutar"
                v-model="adjustmentForm.tutar"
                type="text"
                inputmode="decimal"
                required
                placeholder="Örn: 2500"
                class="clay-form-input"
              />
            </div>

            <div class="form-group">
              <label for="adjAciklama">Açıklama</label>
              <input
                id="adjAciklama"
                v-model="adjustmentForm.aciklama"
                type="text"
                required
                maxlength="250"
                placeholder="Açıklama yazın..."
                class="clay-form-input"
              />
            </div>

            <div class="form-group">
              <label for="adjTarih">Tarih</label>
              <input
                id="adjTarih"
                v-model="adjustmentForm.tarih"
                type="text"
                placeholder="GG.AA.YYYY"
                class="clay-form-input"
              />
            </div>

            <div class="modal-form-actions">
              <button
                type="button"
                class="clay-btn clay-btn--cancel"
                @click="isAdjustmentModalOpen = false"
              >
                Vazgeç
              </button>
              <button
                type="submit"
                class="clay-btn"
                :class="adjustmentKind === 'gelir' ? 'clay-btn--emerald' : 'clay-btn--rose'"
                :disabled="adjustmentLoading"
              >
                <component :is="adjustmentLoading ? RefreshCw : Check" :size="16" :class="{ 'animate-spin': adjustmentLoading }" />
                <span>{{ adjustmentLoading ? 'Kaydediliyor…' : 'Kaydet' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>
    </Transition>

    <!-- PERSONEL İŞLEMLERİ BOTTOM SHEET -->
    <Transition name="fade">
      <div
        v-if="personActionTarget"
        class="payroll-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Personel İşlemleri"
        @click.self="closePersonActions"
      >
        <div class="payroll-modal-sheet payroll-modal-sheet--actions">
          <div class="sheet-drag-handle"></div>

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">PERSONEL İŞLEMLERİ</span>
              <h2 class="payroll-sheet-title">{{ personActionTarget.name }}</h2>
            </div>
            <button type="button" class="clay-circle-btn" aria-label="Kapat" @click="closePersonActions">
              <X :size="18" />
            </button>
          </header>

          <div class="payroll-action-list">
            <button
              v-if="permissions.distribute"
              type="button"
              class="payroll-action-row"
              :disabled="isClosed || !personActionTarget.is_calculated"
              @click="runPersonAction('payment')"
            >
              <span class="action-row-icon action-row-icon--blue"><Wallet :size="20" /></span>
              <div class="action-row-meta">
                <strong>Ödeme Dağıt</strong>
                <span>{{ summary.elden_gizli ? 'Banka ve Sodexo dağılımını düzenler' : 'Banka, Sodexo ve elden dağılımını düzenler' }}</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>

            <button
              type="button"
              class="payroll-action-row"
              :disabled="!personActionTarget.is_calculated"
              @click="runPersonAction('detail')"
            >
              <span class="action-row-icon action-row-icon--cyan"><Info :size="20" /></span>
              <div class="action-row-meta">
                <strong>Detay</strong>
                <span>Bordro hesap detayını görüntüler</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>

            <button
              v-if="permissions.add_income"
              type="button"
              class="payroll-action-row"
              :disabled="isClosed"
              @click="runPersonAction('income')"
            >
              <span class="action-row-icon action-row-icon--green"><PlusCircle :size="20" /></span>
              <div class="action-row-meta">
                <strong>Gelir Ekle</strong>
                <span>Prim, mesai gibi ek ödeme tanımlar</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>

            <button
              v-if="permissions.add_deduction"
              type="button"
              class="payroll-action-row"
              :disabled="isClosed"
              @click="runPersonAction('deduction')"
            >
              <span class="action-row-icon action-row-icon--rose"><MinusCircle :size="20" /></span>
              <div class="action-row-meta">
                <strong>Kesinti Ekle</strong>
                <span>Avans, icra gibi kesinti tanımlar</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>

            <button
              v-if="permissions.remove"
              type="button"
              class="payroll-action-row payroll-action-row--close"
              :disabled="isClosed"
              @click="runPersonAction('remove')"
            >
              <span class="action-row-icon action-row-icon--rose"><Trash2 :size="20" /></span>
              <div class="action-row-meta">
                <strong>Dönemden Çıkar</strong>
                <span>Personeli bu dönem bordrosundan çıkarır</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>
          </div>
        </div>
      </div>
    </Transition>

    <!-- PUANTAJ DETAY MODALI -->
    <Transition name="fade">
      <div
        v-if="puantajSheet.open"
        class="payroll-modal-backdrop payroll-calc-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Puantaj Detayı"
        @click.self="puantajSheet.open = false"
      >
        <div class="payroll-puantaj-dialog">

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">PUANTAJ DETAYI</span>
              <h2 class="payroll-sheet-title">{{ puantajSheet.person?.name }}</h2>
              <p v-if="puantajSheet.data" class="puantaj-sheet-sub">
                {{ puantajSheet.data.period }} · {{ puantajSheet.data.start_date }} — {{ puantajSheet.data.end_date }}
              </p>
            </div>
            <button type="button" class="clay-circle-btn" aria-label="Kapat" @click="puantajSheet.open = false">
              <X :size="18" />
            </button>
          </header>

          <div v-if="puantajSheet.loading" class="puantaj-sheet-state">
            <RefreshCw :size="18" class="animate-spin" />
            <span>Puantaj bilgileri yükleniyor…</span>
          </div>
          <div v-else-if="puantajSheet.error" class="puantaj-sheet-state puantaj-sheet-state--error">
            <AlertCircle :size="18" />
            <span>{{ puantajSheet.error }}</span>
          </div>
          <template v-else-if="puantajCalendar">
            <div class="puantaj-summary">
              <div class="puantaj-summary-card">
                <span class="puantaj-summary-label">Toplam</span>
                <strong>{{ puantajCalendar.total }} <small>gün</small></strong>
              </div>
              <div class="puantaj-summary-card puantaj-summary-card--paid">
                <span class="puantaj-summary-label">Ücretli</span>
                <strong>{{ puantajCalendar.paid }} <small>gün</small></strong>
              </div>
              <div class="puantaj-summary-card puantaj-summary-card--unpaid">
                <span class="puantaj-summary-label">Ücretsiz</span>
                <strong>{{ puantajCalendar.unpaid }} <small>gün</small></strong>
              </div>
            </div>

            <section class="bento-card bento-card--white clean-calendar-box">
              <div class="clean-calendar-head">
                <div>
                  <h4 class="calendar-section-title">Ay İçi Günlük Takvim</h4>
                  <small class="calendar-section-hint">Personelin dönem içi puantaj durumu</small>
                </div>
                <div class="calendar-month-indicator">
                  <Calendar :size="12" />
                  <span>{{ puantajCalendar.monthLabel }}</span>
                </div>
              </div>

              <div class="clean-days-header">
                <span v-for="(dayName, dIdx) in weekdayLabels" :key="dayName" :class="{ 'is-sun': dIdx === 6 }">{{ dayName }}</span>
              </div>

              <div class="calendar-tiles-grid">
                <template v-for="cell in puantajCalendar.cells" :key="cell.key">
                  <div v-if="cell.empty" class="calendar-tile calendar-tile--empty"></div>
                  <div
                    v-else
                    class="calendar-tile"
                    :style="{ backgroundColor: cell.theme.bg, borderColor: cell.theme.border }"
                    :title="cell.title"
                  >
                    <span class="calendar-tile-day" :style="{ color: cell.isSunday && cell.code ? dsc('fg', '#dc2626') : cell.theme.text }">{{ cell.day }}</span>
                    <span v-if="cell.code" class="calendar-tile-badge" :style="{ backgroundColor: cell.theme.badgeBg, color: cell.theme.badgeText }">{{ cell.code }}</span>
                  </div>
                </template>
              </div>

              <ul class="calendar-legend">
                <li v-for="item in puantajCalendar.legend" :key="item.code" class="calendar-legend-item">
                  <span class="calendar-legend-badge" :style="{ backgroundColor: item.theme.badgeBg }">{{ item.code }}</span>
                  <span class="calendar-legend-name">{{ item.name }}</span>
                  <strong class="calendar-legend-count">{{ item.count }} gün</strong>
                </li>
              </ul>
            </section>
          </template>
        </div>
      </div>
    </Transition>

    <!-- 4. DİĞER İŞLEMLER BOTTOM SHEET -->
    <Transition name="fade">
      <div
        v-if="isMoreActionsOpen"
        class="payroll-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Diğer Bordro İşlemleri"
        @click.self="isMoreActionsOpen = false"
      >
        <div class="payroll-modal-sheet payroll-modal-sheet--actions">
          <div class="sheet-drag-handle"></div>

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">DÖNEM İŞLEMLERİ</span>
              <h2 class="payroll-sheet-title">Diğer Bordro İşlemleri</h2>
            </div>
            <button
              type="button"
              class="clay-circle-btn"
              aria-label="Kapat"
              @click="isMoreActionsOpen = false"
            >
              <X :size="18" />
            </button>
          </header>

          <div class="payroll-action-list">
            <button
              type="button"
              class="payroll-action-row"
              :class="isClosed ? 'payroll-action-row--open' : 'payroll-action-row--close'"
              @click="isMoreActionsOpen = false; handleTogglePeriod()"
            >
              <span class="action-row-icon">
                <component :is="isClosed ? LockOpen : Lock" :size="20" />
              </span>
              <div class="action-row-meta">
                <strong>{{ isClosed ? 'Dönemi Yeniden Aç' : 'Dönemi Kapat' }}</strong>
                <span>{{ isClosed ? 'Dönemi yeniden düzenlemeye açar' : 'Bordro verilerini kilitler ve mühürler' }}</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>

            <button
              type="button"
              class="payroll-action-row"
              :disabled="isClosed"
              @click="isMoreActionsOpen = false; handleResetAllPayments()"
            >
              <span class="action-row-icon action-row-icon--amber">
                <RotateCcw :size="20" />
              </span>
              <div class="action-row-meta">
                <strong>Ödeme Dağılımlarını Sıfırla</strong>
                <span>Tüm personellerin varsayılan dağılımını hesaplar</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>

            <button
              type="button"
              class="payroll-action-row"
              @click="isMoreActionsOpen = false; loadBordro(selectedDonemId, true)"
            >
              <span class="action-row-icon action-row-icon--blue">
                <RefreshCw :size="20" />
              </span>
              <div class="action-row-meta">
                <strong>Verileri Yenile</strong>
                <span>En güncel dönem ve personel listesini çeker</span>
              </div>
              <ChevronRight :size="18" class="action-row-chevron" />
            </button>
          </div>
        </div>
      </div>
    </Transition>

    <!-- SEÇİLİ PERSONELLERİ HESAPLA ÇUBUĞU -->
    <Transition name="fade">
      <div v-if="selectionMode && selectedCount > 0 && !calcOverlay.open" class="payroll-selection-dock" role="region" aria-label="Seçili personel işlemleri">
        <span class="selection-dock-count"><strong>{{ selectedCount }}</strong> personel seçili</span>
        <button type="button" class="clay-btn clay-btn--primary selection-dock-btn" @click="handleCalculateSelected">
          <Calculator :size="16" />
          <span>Seçilenleri Hesapla</span>
        </button>
      </div>
    </Transition>

    <!-- MAAŞ HESAPLAMA PRELOADER -->
    <Transition name="fade">
      <div v-if="calcOverlay.open" class="payroll-modal-backdrop payroll-calc-backdrop" role="alertdialog" aria-modal="true" aria-live="polite" aria-label="Maaşlar hesaplanıyor">
        <div class="payroll-calc-dialog">
          <div class="calc-loader" aria-hidden="true">
            <span class="calc-loader-ring"></span>
            <Calculator :size="26" class="calc-loader-icon" />
          </div>
          <h3 class="confirm-dialog-title">Maaşlar Hesaplanıyor</h3>
          <p class="confirm-dialog-message">
            {{ calcOverlay.label }} için {{ selectedDonem?.name || 'seçili' }} dönemi hesaplanıyor. Lütfen sayfayı kapatmayın.
          </p>
          <div class="calc-progress-track" aria-hidden="true"><span class="calc-progress-bar"></span></div>
          <ul class="calc-steps">
            <li
              v-for="(label, idx) in calcSteps"
              :key="label"
              :class="{ 'calc-step--done': idx < calcOverlay.step, 'calc-step--active': idx === calcOverlay.step }"
            >
              <CheckCircle2 v-if="idx < calcOverlay.step" :size="14" />
              <RefreshCw v-else-if="idx === calcOverlay.step" :size="14" class="animate-spin" />
              <Clock v-else :size="14" />
              <span>{{ label }}</span>
            </li>
          </ul>
        </div>
      </div>
    </Transition>

    <!-- 5. ÖZEL CLAYMORPHIC / BENTO ONAY MODALI -->
    <Transition name="fade">
      <div
        v-if="confirmModal.open"
        class="payroll-modal-backdrop"
        role="alertdialog"
        aria-modal="true"
        :aria-label="confirmModal.title"
        @click.self="confirmModal.open = false"
      >
        <div class="payroll-confirm-dialog">
          <div class="confirm-dialog-icon" :class="confirmModal.danger ? 'confirm-dialog-icon--danger' : 'confirm-dialog-icon--info'">
            <component :is="confirmModal.danger ? AlertTriangle : Info" :size="24" />
          </div>

          <h3 class="confirm-dialog-title">{{ confirmModal.title }}</h3>
          <p class="confirm-dialog-message">{{ confirmModal.message }}</p>

          <div v-if="confirmModal.warnings?.length" class="confirm-warnings-box">
            <ul>
              <li v-for="(warn, idx) in confirmModal.warnings" :key="idx">{{ warn }}</li>
            </ul>
          </div>

          <div class="confirm-dialog-actions">
            <button
              type="button"
              class="clay-btn clay-btn--cancel"
              @click="confirmModal.open = false"
            >
              Vazgeç
            </button>
            <button
              type="button"
              class="clay-btn"
              :class="confirmModal.danger ? 'clay-btn--rose' : 'clay-btn--primary'"
              @click="handleConfirmSubmit"
            >
              {{ confirmModal.confirmText }}
            </button>
          </div>
        </div>
      </div>
    </Transition>

    <!-- 6. DÖNEM SEÇİCİ BOTTOM SHEET -->
    <Transition name="fade">
      <div
        v-if="isPeriodSheetOpen"
        class="payroll-modal-backdrop"
        role="dialog"
        aria-modal="true"
        aria-label="Bordro Dönemi Seçin"
        @click.self="isPeriodSheetOpen = false"
      >
        <div class="payroll-modal-sheet payroll-modal-sheet--period">
          <div class="sheet-drag-handle"></div>

          <header class="payroll-sheet-header">
            <div>
              <span class="clay-page-eyebrow">BORDRO DÖNEMİ</span>
              <h2 class="payroll-sheet-title">Dönem Seçin</h2>
              <p class="payroll-sheet-subtitle">
                Görüntülemek istediğiniz bordro dönemini seçin
              </p>
            </div>
            <button
              type="button"
              class="clay-circle-btn"
              aria-label="Kapat"
              @click="isPeriodSheetOpen = false"
            >
              <X :size="18" />
            </button>
          </header>

          <div class="period-sheet-body hide-scrollbar">
            <div class="period-sheet-list">
              <button
                v-for="d in donemler"
                :key="d.id"
                type="button"
                class="period-sheet-item"
                :class="{ 'period-sheet-item--active': d.id === selectedDonemId }"
                @click="selectPeriodFromSheet(d.id)"
              >
                <div class="period-sheet-item__left">
                  <div
                    class="period-sheet-icon"
                    :class="{ 'period-sheet-icon--active': d.id === selectedDonemId }"
                  >
                    <CalendarDays :size="18" />
                  </div>
                  <div class="period-sheet-info">
                    <strong class="period-sheet-name">{{ d.name }}</strong>
                    <span v-if="d.start_date && d.end_date" class="period-sheet-dates">
                      {{ d.start_date }} — {{ d.end_date }}
                    </span>
                  </div>
                </div>

                <div class="period-sheet-item__right">
                  <span
                    class="clay-pill-tag"
                    :class="d.closed ? 'clay-pill-tag--coral' : 'clay-pill-tag--emerald'"
                  >
                    <component :is="d.closed ? Lock : LockOpen" :size="11" />
                    {{ d.closed ? 'Kapalı' : 'Açık' }}
                  </span>
                  <span v-if="d.id === selectedDonemId" class="period-sheet-check">
                    <Check :size="16" />
                  </span>
                </div>
              </button>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </section>
</template>

<style scoped>
/* ==================== BORDRO SAYFA YERLEŞİMİ ==================== */
.ds-payroll {
  padding-bottom: calc(var(--ds-bottom-dock-height, 72px) + env(safe-area-inset-bottom, 0px) + 32px);
  display: flex;
  flex-direction: column;
  gap: var(--ds-space-3, 12px);
}

/* ==================== 2. DÖNEM SEÇİM BÖLÜMÜ (RAPORLAR STANDARDI) ==================== */
.sr-only,
#bordroPeriodSelect {
  position: absolute !important;
  width: 1px !important;
  height: 1px !important;
  padding: 0 !important;
  margin: -1px !important;
  overflow: hidden !important;
  clip: rect(0, 0, 0, 0) !important;
  white-space: nowrap !important;
  border: 0 !important;
  opacity: 0 !important;
  pointer-events: none !important;
}

.date-filter-section {
  margin-bottom: 2px;
}

.date-range-badge {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 16px;
  border-radius: var(--ds-radius-card, 24px);
  margin-bottom: 0;
  transition: transform 0.12s ease;
  user-select: none;
}

.date-range-badge:active {
  transform: scale(0.985);
}

.date-range-badge__left {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.date-icon-box {
  display: grid;
  width: 38px;
  height: 38px;
  place-items: center;
  border-radius: 12px;
  background: var(--ds-surface-subtle, var(--dsx-bg-f1f5f9));
  flex-shrink: 0;
}

.date-range-badge__meta {
  display: flex;
  flex-direction: column;
  gap: 1px;
  min-width: 0;
}

.date-label-sub {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 10.5px;
  font-weight: 700;
  color: var(--ds-muted, var(--dsx-fg-64748b));
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.date-range-sub-dates {
  font-size: 10px;
  font-weight: 600;
  color: var(--dsx-fg-94a3b8);
  text-transform: none;
  letter-spacing: normal;
}

.date-range-value-row {
  display: flex;
  align-items: center;
  gap: 6px;
}

.period-mini-status {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 9px;
  font-weight: 800;
  padding: 1px 5px;
  border-radius: 9999px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.period-mini-status--closed {
  background: var(--dsx-bg-fee2e2);
  color: #dc2626;
}

.period-mini-status--open {
  background: var(--dsx-bg-dcfce7);
  color: var(--dsx-fg-16a34a);
}

.date-range-text {
  display: block;
  font-size: 13.5px;
  font-weight: 800;
  color: var(--ds-ink, var(--dsx-fg-0f172a));
  letter-spacing: -0.01em;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.date-change-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  background: var(--ds-surface-subtle, var(--dsx-bg-f1f5f9));
  border: 1px solid var(--ds-border-subtle, var(--dsx-bd-e2e8f0));
  padding: 6px 12px;
  border-radius: var(--ds-radius-pill, 9999px);
  color: var(--ds-blue-ink, #2563eb);
  font: 800 12px var(--ds-font-main, sans-serif);
  flex-shrink: 0;
  pointer-events: none;
}

/* ==================== 3. KOMPAKT BENTO HERO KART ==================== */
.payroll-kpi-hero {
  padding: 14px 16px;
  margin-bottom: 2px;
}

.payroll-hero-top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.payroll-hero-stats {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 11px;
  color: rgba(255, 255, 255, 0.65);
}

.hero-stat-item strong {
  color: #ffffff;
  font-weight: 700;
}

.hero-stat-item--deduct {
  color: #fca5a5;
}

.hero-stat-item--deduct strong {
  color: #fca5a5;
}

.payroll-hero-mid {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  margin: 6px 0 10px;
  gap: 8px;
}

.payroll-hero-amount-wrap {
  display: flex;
  align-items: baseline;
  gap: 8px;
  flex-wrap: wrap;
  min-width: 0;
}

.payroll-hero-amount {
  font-size: clamp(20px, 5.8vw, 26px);
  line-height: 1.1;
  font-weight: 800;
  letter-spacing: -0.02em;
  color: #ffffff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.payroll-hero-sublabel {
  font-size: 10.5px;
  font-weight: 600;
  color: rgba(255, 255, 255, 0.55);
}

.payroll-personnel-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 10.5px;
  font-weight: 700;
  color: rgba(255, 255, 255, 0.7);
  background: rgba(255, 255, 255, 0.08);
  padding: 3px 8px;
  border-radius: 9999px;
  flex-shrink: 0;
}

/* 3'lü Ödeme Dağıtım Çiğleri (Hero Kartı İçi) */
.payroll-hero-channels {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}

.hero-channel-card {
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 10px;
  padding: 6px 8px;
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  transition: background-color 0.15s ease;
}

.hero-channel-label {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.04em;
  color: rgba(255, 255, 255, 0.6);
}

.hero-channel-value {
  font-size: 11.5px;
  font-weight: 800;
  letter-spacing: -0.01em;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ==================== DÖNEM SEÇİCİ SHEET ==================== */
.payroll-modal-sheet--period {
  height: auto;
  max-height: 80vh;
}

.period-sheet-body {
  padding: 12px 16px 28px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.period-sheet-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.period-sheet-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 14px;
  border-radius: 16px;
  background: var(--dsx-bg-f8fafc);
  border: 1.5px solid var(--dsx-bd-e2e8f0);
  cursor: pointer;
  text-align: left;
  transition: all 0.15s ease;
  width: 100%;
}

.period-sheet-item:active {
  transform: scale(0.985);
}

.period-sheet-item--active {
  background: var(--dsx-bg-eff6ff);
  border-color: #3b82f6;
  box-shadow: 0 2px 8px rgba(59, 130, 246, 0.15);
}

.period-sheet-item__left {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.period-sheet-icon {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--dsx-bg-ffffff);
  border: 1px solid var(--dsx-bd-e2e8f0);
  color: var(--dsx-fg-64748b);
  flex-shrink: 0;
}

.period-sheet-icon--active {
  background: #3b82f6;
  border-color: #3b82f6;
  color: #ffffff;
}

.period-sheet-info {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.period-sheet-name {
  font-size: 13.5px;
  font-weight: 800;
  color: var(--dsx-fg-0f172a);
}

.period-sheet-dates {
  font-size: 11px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
}

.period-sheet-item__right {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.period-sheet-check {
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: #3b82f6;
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
}

/* ==================== ARAMA VE FİLTRE ==================== */
.payroll-filter-section {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.payroll-search-box {
  position: relative;
  width: 100%;
}

.payroll-search-icon {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  color: var(--dsx-fg-94a3b8);
  pointer-events: none;
}

.payroll-search-input {
  width: 100%;
  height: 44px;
  background: var(--dsx-bg-ffffff);
  border: 1px solid var(--dsx-bd-ffffff-a090);
  box-shadow: var(--ds-shadow-bento);
  border-radius: var(--ds-radius-pill, 9999px);
  padding: 0 40px 0 42px;
  font-size: 13px;
  font-weight: 600;
  color: var(--dsx-fg-1e293b);
  outline: none;
}

.payroll-search-input:focus {
  border-color: #3b82f6;
}

.payroll-search-clear {
  position: absolute;
  right: 12px;
  top: 50%;
  transform: translateY(-50%);
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: var(--dsx-bg-f1f5f9);
  color: var(--dsx-fg-64748b);
  border: none;
  display: flex;
  align-items: center;
  justify-content: center;
}

.payroll-tabs {
  padding-bottom: 2px;
  overflow-x: auto;
  scrollbar-width: none;
}

.payroll-tabs::-webkit-scrollbar {
  display: none;
}

/* ==================== PERSONEL KARTLARI ==================== */
.payroll-cards-stack {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.payroll-person-card {
  padding: 14px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.payroll-card-header {
  display: flex;
  align-items: center;
  gap: 12px;
}

.payroll-avatar-box {
  width: 44px;
  height: 44px;
  border-radius: 14px;
  overflow: hidden;
  flex-shrink: 0;
  background: var(--dsx-bg-f1f5f9);
}

.payroll-avatar-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.payroll-avatar-initials {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  font-weight: 800;
  color: var(--dsx-fg-475569);
  background: linear-gradient(135deg, var(--dsx-bg-e2e8f0) 0%, var(--dsx-bg-cbd5e1) 100%);
}

.payroll-person-meta {
  flex: 1;
  min-width: 0;
}

.payroll-person-name-row {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.payroll-person-name {
  font-size: 14px;
  font-weight: 800;
  color: var(--dsx-fg-0f172a);
  margin: 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.payroll-status-pill {
  font-size: 8px;
  font-weight: 800;
  padding: 2px 6px;
  border-radius: 6px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.payroll-status-pill--calc {
  background: var(--dsx-bg-dcfce7);
  color: var(--dsx-fg-15803d);
}

.payroll-status-pill--pending {
  background: var(--dsx-bg-fef3c7);
  color: var(--dsx-fg-b45309);
}

.payroll-person-sub {
  font-size: 11px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
  margin: 2px 0 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.payroll-net-col {
  text-align: right;
  flex-shrink: 0;
}

.payroll-net-label {
  display: block;
  font-size: 8px;
  font-weight: 800;
  color: var(--dsx-fg-94a3b8);
  letter-spacing: 0.05em;
}

.payroll-net-value {
  display: block;
  font-size: 15px;
  font-weight: 900;
  line-height: 1.2;
}

/* ==================== 2x3 KIRILIM IZGARASI ==================== */
.payroll-breakdown-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}

.breakdown-item {
  background: var(--dsx-bg-f8fafc);
  border-radius: 10px;
  padding: 6px 8px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.breakdown-item--danger {
  background: var(--dsx-bg-fff1f2);
}

.breakdown-item--blue {
  background: var(--dsx-bg-eff6ff);
}

.breakdown-item--cyan {
  background: var(--dsx-bg-ecfeff);
}

.breakdown-item--amber {
  background: var(--dsx-bg-fffbeb);
}

.breakdown-label {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 9px;
  font-weight: 700;
  color: var(--dsx-fg-64748b);
  text-transform: uppercase;
}

.breakdown-value {
  font-size: 11px;
  font-weight: 800;
  color: var(--dsx-fg-1e293b);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ==================== AKSİYON BUTONLARI ==================== */
.payroll-card-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  padding-top: 4px;
  border-top: 1px dashed var(--dsx-bd-f1f5f9);
}

.payroll-action-btn {
  height: 40px;
  border-radius: 12px;
  padding: 0 12px;
  font-size: 12px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  background: var(--dsx-bg-f1f5f9);
  color: var(--dsx-fg-334155);
  border: none;
  cursor: pointer;
  transition: all var(--ds-transition-fast);
}

.payroll-action-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.payroll-action-btn--primary {
  flex: 1;
  background: var(--dsx-bg-eff6ff);
  color: #2563eb;
}

.payroll-action-btn--primary:hover {
  background: var(--dsx-bg-dbeafe);
}

.payroll-quick-adj-group {
  display: flex;
  align-items: center;
  gap: 4px;
}

.payroll-icon-action {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  border: none;
  cursor: pointer;
  transition: transform var(--ds-transition-fast);
}

.payroll-icon-action:active {
  transform: scale(0.94);
}

.payroll-icon-action--income {
  background: var(--dsx-bg-dcfce7);
  color: var(--dsx-fg-16a34a);
}

.payroll-icon-action--deduct {
  background: var(--dsx-bg-fee2e2);
  color: #dc2626;
}

/* ==================== MODAL & BOTTOM SHEET STYLES ==================== */
.payroll-modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 200;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(4px);
  display: flex;
  align-items: flex-end;
  justify-content: center;
}

.payroll-modal-sheet {
  width: 100%;
  max-width: 540px;
  height: 94vh;
  max-height: 94vh;
  background: var(--dsx-bg-ffffff);
  border-top-left-radius: 28px;
  border-top-right-radius: 28px;
  box-shadow: 0 -8px 32px rgba(15, 23, 42, 0.2);
  display: flex;
  flex-direction: column;
  overflow: hidden;
  animation: slideUp 0.25s cubic-bezier(0.16, 1, 0.3, 1);
}

@keyframes slideUp {
  from {
    transform: translateY(100%);
  }
  to {
    transform: translateY(0);
  }
}

.sheet-drag-handle {
  width: 36px;
  height: 4px;
  background: var(--dsx-bg-cbd5e1);
  border-radius: 9999px;
  margin: 8px auto 2px;
}

.payroll-sheet-header {
  padding: 10px 16px;
  border-bottom: 1px solid var(--dsx-bd-f1f5f9);
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.payroll-sheet-title {
  font-size: 15px;
  font-weight: 800;
  color: var(--dsx-fg-0f172a);
  margin: 1px 0 0;
}

.payroll-sheet-subtitle {
  font-size: 11px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
  margin: 1px 0 0;
}

.payroll-sheet-body {
  padding: 10px 12px 24px;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 8px;
  flex: 1;
}

/* Detay Yükleniyor */
.payroll-detail-loading {
  padding: 36px 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  color: var(--dsx-fg-64748b);
  font-size: 12px;
  font-weight: 700;
}

.payroll-spinner {
  width: 32px;
  height: 32px;
  border: 3px solid var(--dsx-bd-e2e8f0);
  border-top-color: #3b82f6;
  border-radius: 50%;
  animation: spin 0.8s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

/* ==================== KOMPAKT BENTO ÖZET BANDI ==================== */
.detail-summary-strip {
  background: var(--dsx-bg-ffffff);
  border: 1px solid var(--dsx-bd-e2e8f0);
  border-radius: 16px;
  padding: 8px 10px;
  box-shadow: var(--ds-shadow-bento);
  display: flex;
  flex-direction: column;
  transition: all 0.2s ease;
}

.summary-strip-main {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  cursor: pointer;
  user-select: none;
}

.strip-net-badge {
  background: var(--dsx-bg-0f172a);
  color: #ffffff;
  padding: 5px 10px;
  border-radius: 10px;
  display: flex;
  flex-direction: column;
  flex-shrink: 0;
  min-width: 105px;
}

.strip-net-eyebrow {
  font-size: 8px;
  font-weight: 800;
  color: var(--dsx-fg-94a3b8);
  letter-spacing: 0.05em;
  text-transform: uppercase;
}

.strip-net-val {
  font-size: 14.5px;
  font-weight: 900;
  color: #34d399;
  line-height: 1.15;
}

.strip-chips-scroll {
  display: flex;
  align-items: center;
  gap: 5px;
  flex-wrap: wrap;
  flex: 1;
  min-width: 0;
}

.strip-pill {
  font-size: 10.5px;
  padding: 3px 7px;
  border-radius: 8px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  gap: 3px;
  border: 1px solid transparent;
  white-space: nowrap;
}

.strip-pill strong {
  font-weight: 800;
  opacity: 0.8;
}

.strip-pill--bank {
  background: var(--dsx-bg-eff6ff);
  color: var(--dsx-fg-1e40af);
  border-color: var(--dsx-bd-bfdbfe);
}

.strip-pill--cash {
  background: var(--dsx-bg-fffbeb);
  color: var(--dsx-fg-92400e);
  border-color: var(--dsx-bd-fde68a);
}

.strip-pill--sodexo {
  background: var(--dsx-bg-ecfeff);
  color: var(--dsx-fg-155e75);
  border-color: var(--dsx-bd-a5f3fc);
}

.strip-pill--other {
  background: var(--dsx-bg-f8fafc);
  color: var(--dsx-fg-334155);
  border-color: var(--dsx-bd-e2e8f0);
}

.strip-toggle-btn {
  width: 28px;
  height: 28px;
  border-radius: 8px;
  border: 1px solid var(--dsx-bd-e2e8f0);
  background: var(--dsx-bg-f8fafc);
  color: var(--dsx-fg-64748b);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  transition: transform 0.2s ease, background 0.2s ease;
}

.strip-toggle-btn.is-expanded {
  transform: rotate(180deg);
  background: var(--dsx-bg-e2e8f0);
  color: var(--dsx-fg-0f172a);
}

.summary-expanded-drawer {
  margin-top: 8px;
  padding-top: 8px;
  border-top: 1px dashed var(--dsx-bd-e2e8f0);
  display: flex;
  flex-direction: column;
  gap: 6px;
  animation: fadeIn 0.2s ease;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(-4px); }
  to { opacity: 1; transform: translateY(0); }
}

.drawer-stats-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
}

.drawer-stat-item {
  background: var(--dsx-bg-f8fafc);
  padding: 6px 10px;
  border-radius: 8px;
  border: 1px solid var(--dsx-bd-edf2f7);
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.drawer-stat-label {
  font-size: 8.5px;
  font-weight: 800;
  color: var(--dsx-fg-64748b);
  letter-spacing: 0.04em;
}

.drawer-stat-val {
  font-size: 13px;
  font-weight: 900;
}

.banka-tooltip-box {
  margin-top: 4px;
  padding: 8px 10px;
  background: var(--dsx-bg-1e293b);
  color: #f1f5f9;
  font-size: 10.5px;
  line-height: 1.4;
  border-radius: 8px;
  box-shadow: 0 4px 14px rgba(0, 0, 0, 0.2);
}

.banka-tooltip-box :deep(table) {
  width: 100%;
  font-size: 10px;
}

/* Detay Sekme Çubuğu (Apple iOS Segmented Control) */
.payroll-detail-tabs-bar {
  background: var(--dsx-bg-e2e8f0);
  border-radius: 14px;
  padding: 3px;
  display: flex;
  gap: 3px;
  margin-top: 4px;
  margin-bottom: 6px;
  width: 100%;
}

.payroll-detail-tabs-bar .clay-filter-pill {
  flex: 1;
  border: none !important;
  background: transparent !important;
  color: var(--dsx-fg-64748b) !important;
  border-radius: 11px !important;
  min-height: 38px !important;
  font-size: 12px !important;
  font-weight: 700 !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  gap: 6px !important;
  box-shadow: none !important;
  transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
  user-select: none !important;
}

.payroll-detail-tabs-bar .clay-filter-pill.active {
  background: var(--dsx-bg-ffffff) !important;
  color: var(--dsx-fg-0f172a) !important;
  font-weight: 800 !important;
  box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08) !important;
}

.payroll-tab-loading {
  min-height: 180px;
  margin: 16px 0;
}

.payroll-legacy-container {
  padding: 4px 0 12px 0;
  font-size: 11px;
  color: var(--dsx-fg-334155);
  line-height: 1.5;
  overflow-x: hidden;
}

/* ==================== KARŞILAŞTIRMALI HESAP (COMPACT VIEW) MOBİL STİLLERİ ==================== */
.payroll-comparison-container {
  padding: 0 !important;
}

.payroll-comparison-container :deep(.bordro-compact-view) {
  font-family: inherit !important;
  padding: 0 !important;
  margin: 0 !important;
  width: 100% !important;
}

/* Masaüstü gereksiz öğeleri mobilde gizle */
.payroll-comparison-container :deep(.header-glass),
.payroll-comparison-container :deep(.net-bottom-banner),
.payroll-comparison-container :deep(.layout-switch),
.payroll-comparison-container :deep(.btn-toggle-net-expand) {
  display: none !important;
}

/* Panel ve Akordiyon İkon Dönüşleri (Saf CSS Vektörel Chevron) */
.payroll-comparison-container :deep(.panel-chevron) {
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  width: 18px !important;
  height: 18px !important;
  color: inherit !important;
  opacity: 0.8 !important;
  flex-shrink: 0 !important;
}

.payroll-comparison-container :deep(.panel-chevron)::after {
  content: "" !important;
  display: inline-block !important;
  width: 7px !important;
  height: 7px !important;
  border-right: 2px solid currentColor !important;
  border-bottom: 2px solid currentColor !important;
  transform: rotate(45deg) translateY(-2px) !important;
  transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

.payroll-comparison-container :deep(.calculation-toggle[aria-expanded="true"] .panel-chevron)::after {
  transform: rotate(-135deg) translateY(-2px) !important;
}

.payroll-comparison-container :deep(.rotate-icon) {
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  width: 16px !important;
  height: 16px !important;
  margin-left: 6px !important;
  color: var(--dsx-fg-64748b) !important;
  vertical-align: middle !important;
  flex-shrink: 0 !important;
  transition: color 0.2s ease !important;
}

.payroll-comparison-container :deep(.rotate-icon)::after {
  content: "" !important;
  display: inline-block !important;
  width: 6.5px !important;
  height: 6.5px !important;
  border-right: 2px solid currentColor !important;
  border-bottom: 2px solid currentColor !important;
  transform: rotate(45deg) translateY(-2px) !important;
  transition: transform 0.25s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

.payroll-comparison-container :deep(.parent-row[aria-expanded="true"] .rotate-icon) {
  color: #2563eb !important;
}

.payroll-comparison-container :deep(.parent-row[aria-expanded="true"] .rotate-icon)::after {
  transform: rotate(-135deg) translateY(-2px) !important;
}

/* Grid kolonlarını mobilde tam genişlikte dikey yığına çevir */
.payroll-comparison-container :deep(.bordro-detail-card-grid),
.payroll-comparison-container :deep(.bordro-calculation-column),
.payroll-comparison-container :deep(.calculation-panels) {
  display: flex !important;
  flex-direction: column !important;
  gap: 12px !important;
  margin: 0 !important;
  padding: 0 !important;
  width: 100% !important;
}

.payroll-comparison-container :deep(.bordro-calculation-panel),
.payroll-comparison-container :deep(.bordro-deduction-column),
.payroll-comparison-container :deep(.col-12),
.payroll-comparison-container :deep(.col-lg-8) {
  width: 100% !important;
  max-width: 100% !important;
  padding: 0 !important;
  margin: 0 !important;
  flex: 1 1 100% !important;
}

/* Bento Kart Görünümü */
.payroll-comparison-container :deep(.main-card) {
  background: var(--dsx-bg-ffffff) !important;
  border-radius: 16px !important;
  border: 1px solid var(--dsx-bd-e2e8f0) !important;
  box-shadow: var(--ds-shadow-bento, 0 4px 14px rgba(0, 0, 0, 0.03)) !important;
  overflow: hidden !important;
  margin-bottom: 0 !important;
  width: 100% !important;
}

/* Kart Başlıkları (Renkli Tint Başlıklar) */
.payroll-comparison-container :deep(.card-header-tint) {
  padding: 11px 14px !important;
  font-size: 13px !important;
  font-weight: 800 !important;
  display: flex !important;
  justify-content: space-between !important;
  align-items: center !important;
  border-bottom: 1px solid var(--dsx-bd-eef2f6) !important;
  letter-spacing: 0.02em !important;
  gap: 10px !important;
  min-height: 48px !important;
}

.payroll-comparison-container :deep(.card-header-tint > span:first-child) {
  flex: 1 1 auto !important;
  min-width: 0 !important;
  line-height: 1.25 !important;
}

.payroll-comparison-container :deep(.card-header-tint > span:first-child small) {
  display: block !important;
  font-size: 10.5px !important;
  font-weight: 600 !important;
  opacity: 0.8 !important;
  margin-top: 2px !important;
  letter-spacing: normal !important;
  text-transform: none !important;
}

.payroll-comparison-container :deep(.card-header-tint > span:last-child) {
  flex-shrink: 0 !important;
  display: inline-flex !important;
  align-items: center !important;
  gap: 6px !important;
}

.payroll-comparison-container :deep(.card-header-tint .badge) {
  white-space: nowrap !important;
  font-size: 12.5px !important;
  font-weight: 800 !important;
  padding: 4px 10px !important;
  border-radius: 9999px !important;
  line-height: 1.15 !important;
  letter-spacing: -0.01em !important;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06) !important;
}

.payroll-comparison-container :deep(.tint-hakedis) {
  background: linear-gradient(135deg, var(--dsx-bg-f0fdf4) 0%, var(--dsx-bg-ecfdf5) 100%) !important;
  color: var(--dsx-fg-166534) !important;
  border-left: 4px solid #10b981 !important;
}

.payroll-comparison-container :deep(.tint-resmi) {
  background: linear-gradient(135deg, var(--dsx-bg-eff6ff) 0%, var(--dsx-bg-f0f9ff) 100%) !important;
  color: var(--dsx-fg-1e40af) !important;
  border-left: 4px solid #3b82f6 !important;
}

.payroll-comparison-container :deep(.card-header-tint:has(.text-danger)),
.payroll-comparison-container :deep(.card-header-tint.bg-danger-subtle) {
  background: linear-gradient(135deg, var(--dsx-bg-fff1f2) 0%, var(--dsx-bg-ffe4e6) 100%) !important;
  color: var(--dsx-fg-9f1239) !important;
  border-left: 4px solid #f43f5e !important;
}

/* Ana Hesap Panelleri Collapse Yönetimi */
.payroll-comparison-container :deep(.bordro-main-calculation-collapse.collapse:not(.show)) {
  display: none !important;
}

.payroll-comparison-container :deep(.bordro-main-calculation-collapse.collapse.show) {
  display: block !important;
  animation: panelSlideDown 0.22s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

/* Ödeme Türleri Alt Kırılım (Child Rows) Akordiyon Yönetimi */
.payroll-comparison-container :deep(.child-row.collapse:not(.show)) {
  display: none !important;
}

.payroll-comparison-container :deep(.child-row.collapse.show) {
  display: flex !important;
  animation: childRowExpand 0.2s cubic-bezier(0.16, 1, 0.3, 1) !important;
}

@keyframes childRowExpand {
  0% {
    opacity: 0;
    transform: translateY(-4px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes panelSlideDown {
  0% {
    opacity: 0;
    transform: translateY(-6px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

/* Unified Tablo Tasarımı -> Mobil Kart Listesi Dönüşümü */
.payroll-comparison-container :deep(.unified-table) {
  width: 100% !important;
  margin-bottom: 0 !important;
  border-collapse: collapse !important;
  display: flex !important;
  flex-direction: column !important;
}

.payroll-comparison-container :deep(.unified-table tbody) {
  display: flex !important;
  flex-direction: column !important;
  width: 100% !important;
}

.payroll-comparison-container :deep(.unified-table tr) {
  display: flex !important;
  justify-content: space-between !important;
  align-items: flex-start !important;
  width: 100% !important;
  padding: 10px 14px !important;
  box-sizing: border-box !important;
  border-bottom: 1px solid var(--dsx-bd-f1f5f9) !important;
  transition: background-color 0.15s ease !important;
}

.payroll-comparison-container :deep(.unified-table tr:last-child) {
  border-bottom: none !important;
}

.payroll-comparison-container :deep(.unified-table tr > td:first-child) {
  flex: 1 1 auto !important;
  min-width: 0 !important;
  padding: 0 !important;
  border: none !important;
  display: flex !important;
  flex-direction: column !important;
  justify-content: center !important;
}

.payroll-comparison-container :deep(.unified-table tr > td:last-child) {
  flex-shrink: 0 !important;
  padding: 0 !important;
  border: none !important;
  text-align: right !important;
  margin-left: 12px !important;
  font-variant-numeric: tabular-nums !important;
  white-space: nowrap !important;
  font-size: 13.5px !important;
  font-weight: 800 !important;
  color: var(--dsx-fg-0f172a) !important;
}

/* Parent Row (Ana Başlık / Akordiyon Satırı) */
.payroll-comparison-container :deep(.unified-table .parent-row) {
  background: var(--dsx-bg-ffffff) !important;
  transition: background-color 0.15s ease !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row[data-bs-target]),
.payroll-comparison-container :deep(.unified-table .parent-row[data-target]) {
  cursor: pointer !important;
  user-select: none !important;
  -webkit-tap-highlight-color: transparent !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row[data-bs-target]:active),
.payroll-comparison-container :deep(.unified-table .parent-row[data-target]:active) {
  background: var(--dsx-bg-f1f5f9) !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row[data-bs-target][aria-expanded="true"]),
.payroll-comparison-container :deep(.unified-table .parent-row[data-target][aria-expanded="true"]) {
  background: var(--dsx-bg-f8fafc) !important;
  border-bottom: 1px solid var(--dsx-bd-e2e8f0) !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row[data-bs-target][aria-expanded="true"] > td:first-child) {
  color: var(--dsx-fg-1e3a8a) !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row > td:first-child) {
  font-size: 13px !important;
  font-weight: 700 !important;
  color: var(--dsx-fg-0f172a) !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row .calculation-note) {
  display: block !important;
  font-size: 10.5px !important;
  color: var(--dsx-fg-64748b) !important;
  font-weight: 500 !important;
  margin-top: 3px !important;
  line-height: 1.35 !important;
}

.payroll-comparison-container :deep(.unified-table .parent-row .badge) {
  font-size: 10px !important;
  font-weight: 700 !important;
  padding: 2px 7px !important;
  border-radius: 6px !important;
  background: var(--dsx-bg-f1f5f9) !important;
  color: var(--dsx-fg-475569) !important;
  border: 1px solid var(--dsx-bd-e2e8f0) !important;
}

/* Child Row (Alt Kırılım / Puantaj Kalemleri) */
.payroll-comparison-container :deep(.unified-table .child-row) {
  background: var(--dsx-bg-f8fafc) !important;
  border-bottom: 1px solid var(--dsx-bd-edf2f7) !important;
  padding: 8px 14px 8px 20px !important;
  position: relative !important;
}

.payroll-comparison-container :deep(.unified-table .child-row::before) {
  content: "" !important;
  position: absolute !important;
  left: 10px !important;
  top: 10px !important;
  bottom: 10px !important;
  width: 3px !important;
  background: var(--dsx-bg-cbd5e1) !important;
  border-radius: 9999px !important;
}

.payroll-comparison-container :deep(.unified-table .child-row > td:first-child) {
  font-size: 11.5px !important;
  color: var(--dsx-fg-334155) !important;
  line-height: 1.35 !important;
  padding-left: 0 !important;
}

.payroll-comparison-container :deep(.unified-table .child-row small) {
  display: block !important;
  font-size: 10.5px !important;
  color: var(--dsx-fg-64748b) !important;
  font-weight: 500 !important;
  margin-top: 2px !important;
}

.payroll-comparison-container :deep(.unified-table .child-row > td:last-child) {
  font-size: 12.5px !important;
  font-weight: 700 !important;
  color: var(--dsx-fg-1e293b) !important;
  padding-right: 0 !important;
}

/* Footer Row (Toplam Satırı) */
.payroll-comparison-container :deep(.unified-table .footer-row) {
  background: var(--dsx-bg-f8fafc) !important;
  border-top: 1.5px solid var(--dsx-bd-e2e8f0) !important;
  border-bottom: none !important;
  padding: 12px 14px !important;
}

.payroll-comparison-container :deep(.unified-table .footer-row > td:first-child) {
  font-size: 11.5px !important;
  font-weight: 800 !important;
  letter-spacing: 0.04em !important;
  text-transform: uppercase !important;
}

.payroll-comparison-container :deep(.unified-table .footer-row > td:last-child) {
  font-size: 14.5px !important;
  font-weight: 900 !important;
}

/* Section Row (Eklenenler / Kesilenler Başlık Şeridi) */
.payroll-comparison-container :deep(.unified-table .section-row) {
  background: var(--dsx-bg-f1f5f9) !important;
  padding: 6px 14px !important;
  border-bottom: 1px solid var(--dsx-bd-e2e8f0) !important;
}

.payroll-comparison-container :deep(.unified-table .section-row > td) {
  font-size: 10px !important;
  font-weight: 800 !important;
  letter-spacing: 0.06em !important;
  text-transform: uppercase !important;
  color: var(--dsx-fg-475569) !important;
  width: 100% !important;
}

.payroll-comparison-container :deep(.text-end) {
  text-align: right !important;
  font-variant-numeric: tabular-nums;
}

.payroll-comparison-container :deep(.calculation-note) {
  font-size: 10.5px !important;
  color: var(--dsx-fg-64748b) !important;
  margin-top: 2px !important;
  font-weight: 500 !important;
  display: block !important;
}

.payroll-comparison-container :deep(.badge) {
  font-size: 11px !important;
  font-weight: 800 !important;
  padding: 4px 8px !important;
  border-radius: 8px !important;
}

.payroll-comparison-container :deep(.badge.bg-success) {
  background: #10b981 !important;
  color: #ffffff !important;
}

.payroll-comparison-container :deep(.badge.bg-primary) {
  background: #3b82f6 !important;
  color: #ffffff !important;
}

.payroll-comparison-container :deep(.badge.bg-danger) {
  background: #ef4444 !important;
  color: #ffffff !important;
}

.payroll-comparison-container :deep(.badge.bg-light) {
  background: var(--dsx-bg-f1f5f9) !important;
  color: var(--dsx-fg-334155) !important;
  border: 1px solid var(--dsx-bd-e2e8f0) !important;
}

/* ==================== BORDRO REFERANS GÖRÜNÜMÜ MOBİL HARMONİZASYONU ==================== */
.payroll-legacy-container :deep(.bordro-ref-view) {
  padding: 0 !important;
  font-family: inherit !important;
  background: transparent !important;
}

.payroll-legacy-container :deep(.row) {
  display: flex !important;
  flex-direction: column !important;
  gap: 12px !important;
  margin: 0 !important;
}

.payroll-legacy-container :deep(.col),
.payroll-legacy-container :deep(.col-md-3),
.payroll-legacy-container :deep(.col-md-4),
.payroll-legacy-container :deep(.col-md-6) {
  width: 100% !important;
  max-width: 100% !important;
  padding: 0 !important;
}

.payroll-legacy-container :deep(.section-title) {
  font-size: 11px !important;
  font-weight: 800 !important;
  letter-spacing: 0.05em !important;
  text-transform: uppercase !important;
  margin: 16px 0 10px !important;
  padding: 7px 12px !important;
  border-radius: 10px !important;
  display: flex !important;
  align-items: center !important;
  gap: 6px !important;
}

.payroll-legacy-container :deep(.section-title.gains) {
  color: var(--dsx-fg-15803d) !important;
  background: var(--dsx-bg-f0fdf4) !important;
  border-left: 3px solid #16a34a !important;
}

.payroll-legacy-container :deep(.section-title.deductions) {
  color: var(--dsx-fg-be123c) !important;
  background: var(--dsx-bg-fff1f2) !important;
  border-left: 3px solid #e11d48 !important;
}

.payroll-legacy-container :deep(.ref-card) {
  background: var(--dsx-bg-ffffff) !important;
  border: 1px solid var(--dsx-bd-e2e8f0) !important;
  border-radius: 16px !important;
  padding: 12px 14px !important;
  box-shadow: var(--ds-shadow-bento, 0 2px 8px rgba(0, 0, 0, 0.04)) !important;
  display: flex !important;
  flex-direction: column !important;
  gap: 8px !important;
}

.payroll-legacy-container :deep(.ref-card-title) {
  font-size: 11.5px !important;
  font-weight: 800 !important;
  color: var(--dsx-fg-334155) !important;
  letter-spacing: 0.04em !important;
  text-transform: uppercase !important;
  border-bottom: 1px solid var(--dsx-bd-f1f5f9) !important;
  padding-bottom: 8px !important;
  margin-bottom: 4px !important;
}

.payroll-legacy-container :deep(.ref-card-list) {
  display: flex !important;
  flex-direction: column !important;
  gap: 6px !important;
}

.payroll-legacy-container :deep(.ref-card-item) {
  display: flex !important;
  justify-content: space-between !important;
  align-items: center !important;
  font-size: 12px !important;
  color: var(--dsx-fg-1e293b) !important;
  padding: 5px 0 !important;
  border-bottom: 1px solid var(--dsx-bd-f8fafc) !important;
}

.payroll-legacy-container :deep(.ref-card-item:last-child) {
  border-bottom: none !important;
}

.payroll-legacy-container :deep(.ref-card-item .label) {
  color: var(--dsx-fg-475569) !important;
  font-weight: 600 !important;
}

.payroll-legacy-container :deep(.ref-card-item .value) {
  font-weight: 800 !important;
  color: var(--dsx-fg-0f172a) !important;
  text-align: right !important;
  font-variant-numeric: tabular-nums !important;
}

.payroll-legacy-container :deep(.ref-card-item .value .subval) {
  font-size: 10.5px !important;
  color: var(--dsx-fg-64748b) !important;
  font-weight: 600 !important;
  margin-right: 8px !important;
  background: var(--dsx-bg-f1f5f9);
  padding: 2px 6px;
  border-radius: 6px;
}

.payroll-legacy-container :deep(.ref-card-item.total-row) {
  border-top: 1.5px solid var(--dsx-bd-e2e8f0) !important;
  padding-top: 8px !important;
  margin-top: 6px !important;
  font-weight: 800 !important;
  font-size: 13px !important;
}

.payroll-legacy-container :deep(.ref-card-item.total-row .label) {
  color: var(--dsx-fg-0f172a) !important;
  font-weight: 800 !important;
}

.payroll-legacy-container :deep(.bottom-panels) {
  display: flex !important;
  flex-direction: column !important;
  gap: 12px !important;
  margin-top: 16px !important;
}

.payroll-legacy-container :deep(.panel-card) {
  background: var(--dsx-bg-f8fafc) !important;
  border: 1px solid var(--dsx-bd-e2e8f0) !important;
  border-radius: 14px !important;
  padding: 12px 14px !important;
}

.payroll-legacy-container :deep(.panel-card-title) {
  font-size: 11px !important;
  font-weight: 800 !important;
  color: var(--dsx-fg-475569) !important;
  border-bottom: 1px dashed var(--dsx-bd-e2e8f0) !important;
  padding-bottom: 6px !important;
  margin-bottom: 8px !important;
}

.payroll-legacy-container :deep(.green-text) {
  color: var(--dsx-fg-16a34a) !important;
  font-weight: 700 !important;
}

.payroll-legacy-container :deep(.red-text) {
  color: #dc2626 !important;
  font-weight: 700 !important;
}

.payroll-legacy-container :deep(.yuvarlama-box) {
  border-radius: 12px !important;
  padding: 10px 12px !important;
}

/* ==================== FORM VE GİRİŞ ALANLARI ==================== */
.payroll-modal-form {
  padding: 16px 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.form-group {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.form-group label {
  font-size: 11px;
  font-weight: 800;
  color: var(--dsx-fg-475569);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.clay-form-input {
  height: 44px;
  border-radius: 12px;
  border: 1px solid var(--dsx-bd-cbd5e1);
  background: var(--dsx-bg-f8fafc);
  padding: 0 14px;
  font-size: 14px;
  font-weight: 600;
  color: var(--dsx-fg-0f172a);
  outline: none;
}

.clay-form-input:focus {
  border-color: #3b82f6;
  background: var(--dsx-bg-ffffff);
}

.payment-preview-box {
  background: var(--dsx-bg-f0fdf4);
  border: 1px dashed #86efac;
  border-radius: 12px;
  padding: 10px 14px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 12px;
  font-weight: 700;
  color: var(--dsx-fg-15803d);
}

.modal-form-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: 8px;
}

.clay-btn {
  height: 44px;
  border-radius: 14px;
  padding: 0 18px;
  font-size: 13px;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  border: none;
  cursor: pointer;
  flex: 1;
}

.clay-btn--cancel {
  background: var(--dsx-bg-f1f5f9);
  color: var(--dsx-fg-64748b);
}

.clay-btn--primary {
  background: #2563eb;
  color: #ffffff;
}

.clay-btn--emerald {
  background: #16a34a;
  color: #ffffff;
}

.clay-btn--rose {
  background: #dc2626;
  color: #ffffff;
}

/* ==================== DİĞER İŞLEMLER LİSTESİ ==================== */
.payroll-action-list {
  padding: 16px 20px 24px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.payroll-action-row {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border-radius: 16px;
  background: var(--dsx-bg-f8fafc);
  border: 1px solid var(--dsx-bd-f1f5f9);
  text-align: left;
  cursor: pointer;
  transition: background-color var(--ds-transition-fast);
}

.payroll-action-row:hover {
  background: var(--dsx-bg-f1f5f9);
}

.payroll-action-row:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.payroll-action-row--open {
  background: var(--dsx-bg-ecfdf5);
  border-color: var(--dsx-bd-a7f3d0);
  color: var(--dsx-fg-065f46);
}

.payroll-action-row--close {
  background: var(--dsx-bg-fef2f2);
  border-color: var(--dsx-bd-fecaca);
  color: var(--dsx-fg-991b1b);
}

.action-row-icon {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: var(--dsx-bg-ffffff);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  box-shadow: 0 2px 6px rgba(0, 0, 0, 0.05);
}

.action-row-icon--amber {
  color: var(--dsx-fg-d97706);
}

.action-row-icon--blue {
  color: #2563eb;
}

.action-row-meta {
  flex: 1;
  min-width: 0;
}

.action-row-meta strong {
  display: block;
  font-size: 13px;
  font-weight: 800;
}

.action-row-meta span {
  display: block;
  font-size: 10px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
  margin-top: 1px;
}

.action-row-chevron {
  color: var(--dsx-fg-94a3b8);
}

/* ==================== ONAY MODALI ==================== */
.payroll-confirm-dialog {
  width: 90%;
  max-width: 360px;
  background: var(--dsx-bg-ffffff);
  border-radius: 24px;
  padding: 24px 20px;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 10px;
  animation: popIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
  margin-bottom: auto;
  margin-top: auto;
}

@keyframes popIn {
  from {
    transform: scale(0.92);
    opacity: 0;
  }
  to {
    transform: scale(1);
    opacity: 1;
  }
}

.confirm-dialog-icon {
  width: 52px;
  height: 52px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 4px;
}

.confirm-dialog-icon--info {
  background: var(--dsx-bg-eff6ff);
  color: #2563eb;
}

.confirm-dialog-icon--danger {
  background: var(--dsx-bg-fef2f2);
  color: #dc2626;
}

.confirm-dialog-title {
  font-size: 16px;
  font-weight: 800;
  color: var(--dsx-fg-0f172a);
  margin: 0;
}

.confirm-dialog-message {
  font-size: 12px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
  line-height: 1.45;
  margin: 0;
}

.confirm-warnings-box {
  width: 100%;
  max-height: 120px;
  overflow-y: auto;
  background: var(--dsx-bg-fff1f2);
  border-radius: 12px;
  padding: 8px 12px;
  text-align: left;
  font-size: 11px;
  color: var(--dsx-fg-be123c);
}

.confirm-warnings-box ul {
  padding-left: 18px;
  margin: 0;
}

.confirm-dialog-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  margin-top: 8px;
}

.payroll-card-actions .payroll-action-btn {
  flex: 1;
}

.payroll-person-card {
  cursor: pointer;
}

.breakdown-item--button {
  border: none;
  font: inherit;
  text-align: left;
  cursor: pointer;
  position: relative;
}

.breakdown-item--button::after {
  content: '';
  position: absolute;
  top: 8px;
  right: 8px;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #2563eb;
  opacity: 0.55;
}

.payroll-action-row:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.action-row-icon--cyan {
  color: #0891b2;
}

.action-row-icon--green {
  color: #059669;
}

.action-row-icon--rose {
  color: #e11d48;
}

.puantaj-sheet-sub {
  margin: 2px 0 0;
  font-size: 11px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
}

.puantaj-sheet-state {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 18px 4px;
  font-size: 12px;
  font-weight: 700;
  color: var(--dsx-fg-64748b);
}

.puantaj-sheet-state--error {
  color: #dc2626;
}

.payroll-puantaj-dialog {
  width: calc(100% - 32px);
  max-width: 400px;
  max-height: calc(100% - 48px);
  margin: auto;
  overflow-y: auto;
  background: var(--dsx-bg-ffffff);
  border-radius: 24px;
  padding: 18px 16px 16px;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
  animation: popIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}

.payroll-puantaj-dialog .payroll-sheet-header {
  padding: 0 0 12px;
}

.payroll-puantaj-dialog .calendar-tiles-grid {
  gap: 5px;
}

.payroll-puantaj-dialog .calendar-tile {
  aspect-ratio: 1 / 1.12;
  border-radius: 12px;
  border-width: 1.5px;
  justify-content: center;
  gap: 4px;
  padding: 4px 1px;
}

.payroll-puantaj-dialog .calendar-tile-day {
  font-size: 13px;
}

.payroll-puantaj-dialog .calendar-tile-badge {
  font-size: 10.5px;
  font-weight: 900;
  letter-spacing: 0.2px;
  min-width: 70%;
  padding: 2px 3px;
  border-radius: 6px;
}

.payroll-puantaj-dialog .clean-days-header {
  gap: 5px;
}

.calendar-legend {
  list-style: none;
  margin: 12px 0 0;
  padding: 10px 0 0;
  border-top: 1px solid var(--dsx-bd-f1f5f9);
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.calendar-legend-item {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 12px;
}

.calendar-legend-badge {
  min-width: 34px;
  text-align: center;
  font-size: 10.5px;
  font-weight: 900;
  color: #ffffff;
  padding: 3px 6px;
  border-radius: 7px;
}

.calendar-legend-name {
  flex: 1;
  min-width: 0;
  font-weight: 700;
  color: var(--dsx-fg-334155);
}

.calendar-legend-count {
  font-weight: 800;
  color: var(--dsx-fg-0f172a);
}

.puantaj-summary {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  margin-bottom: 12px;
}

.puantaj-summary-card {
  background: var(--dsx-bg-f1f5f9);
  border-radius: 14px;
  padding: 10px;
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.puantaj-summary-card strong {
  font-size: 18px;
  font-weight: 800;
  color: var(--dsx-fg-0f172a);
}

.puantaj-summary-card small {
  font-size: 10px;
  font-weight: 600;
  color: var(--dsx-fg-64748b);
}

.puantaj-summary-card--paid strong { color: #059669; }
.puantaj-summary-card--unpaid strong { color: #e11d48; }

.puantaj-summary-label {
  font-size: 9px;
  font-weight: 800;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--dsx-fg-64748b);
}

.puantaj-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 3px;
}

.puantaj-chips span {
  font-size: 9px;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 6px;
  background: var(--dsx-bg-ffffff);
  color: var(--dsx-fg-334155);
}

.clean-calendar-box {
  padding: 10px 8px 12px;
  width: 100%;
  box-sizing: border-box;
}

.clean-calendar-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 6px;
  gap: 8px;
}

.calendar-section-title {
  font-size: 13px;
  font-weight: 800;
  color: var(--dsx-fg-1e293b);
  margin: 0;
}

.calendar-section-hint {
  font-size: 10px;
  color: var(--dsx-fg-94a3b8);
  font-weight: 600;
  display: block;
  margin-top: 2px;
}

.calendar-month-indicator {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: var(--dsx-bg-f8fafc);
  border: 1px solid var(--dsx-bd-e2e8f0);
  padding: 3px 8px;
  border-radius: var(--ds-radius-pill);
  font-size: 10px;
  font-weight: 800;
  color: var(--dsx-fg-64748b);
  white-space: nowrap;
}

.clean-days-header {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 3px;
  text-align: center;
  font-size: 10px;
  font-weight: 800;
  color: var(--dsx-fg-94a3b8);
  padding: 2px 0 4px;
  border-bottom: 1px solid var(--dsx-bd-f1f5f9);
  margin-bottom: 4px;
}

.clean-days-header .is-sun {
  color: #ef4444;
}

.calendar-tiles-grid {
  display: grid;
  grid-template-columns: repeat(7, minmax(0, 1fr));
  gap: 3px;
}

.calendar-tile {
  min-width: 0;
  box-sizing: border-box;
  aspect-ratio: 1 / 0.95;
  border-radius: 9px;
  border: 1px solid var(--dsx-bd-e2e8f0);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  padding: 2.5px 1px 2px;
}

.calendar-tile--empty {
  background: transparent !important;
  border: 1px dashed rgba(203, 213, 225, 0.35) !important;
}

.calendar-tile-day {
  font-size: 10.5px;
  font-weight: 800;
  line-height: 1;
}

.calendar-tile-badge {
  font-size: 8px;
  font-weight: 900;
  padding: 1px 2.5px;
  border-radius: 4px;
  line-height: 1.1;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.1);
  max-width: 92%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* ==================== SEÇİM & HESAPLAMA PRELOADER ==================== */
.payroll-select-bar {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.payroll-select-toggle {
  min-height: 44px;
  padding: 0 14px;
  border-radius: 999px;
  border: 1px solid var(--dsx-bd-f1f5f9);
  background: var(--dsx-bg-ffffff);
  color: var(--dsx-fg-64748b);
  font-size: 12px;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  cursor: pointer;
}

.payroll-select-toggle--active {
  background: var(--dsx-bg-eff6ff);
  color: #2563eb;
  border-color: #bfdbfe;
}

.payroll-select-check {
  flex: 0 0 auto;
  width: 28px;
  height: 28px;
  border-radius: 8px;
  border: 2px solid #cbd5e1;
  background: var(--dsx-bg-ffffff);
  color: #ffffff;
  display: flex;
  align-items: center;
  justify-content: center;
  align-self: center;
  padding: 0;
  cursor: pointer;
}

.payroll-select-check--on {
  background: #2563eb;
  border-color: #2563eb;
}

.payroll-person-card--selected {
  outline: 2px solid #2563eb;
  outline-offset: -2px;
}

.payroll-icon-action--calc {
  color: #2563eb;
}

.payroll-selection-dock {
  position: fixed;
  left: 16px;
  right: 16px;
  bottom: calc(var(--ds-safe-bottom, 0px) + 96px);
  z-index: 150;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding: 10px 12px 10px 18px;
  border-radius: 999px;
  background: #191d24;
  color: #ffffff;
  box-shadow: 0 12px 28px rgba(0, 0, 0, 0.28);
}

.selection-dock-count {
  font-size: 12px;
  font-weight: 700;
}

.selection-dock-btn {
  width: auto;
  min-height: 44px;
  padding: 0 16px;
  gap: 6px;
}

.payroll-calc-backdrop {
  z-index: 400;
  align-items: center;
}

.payroll-calc-dialog {
  width: 90%;
  max-width: 340px;
  margin: auto;
  background: var(--dsx-bg-ffffff);
  border-radius: 24px;
  padding: 28px 20px 22px;
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.25);
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 10px;
  animation: popIn 0.2s cubic-bezier(0.16, 1, 0.3, 1);
}

.calc-loader {
  position: relative;
  width: 72px;
  height: 72px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #2563eb;
  margin-bottom: 4px;
}

.calc-loader-ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 4px solid var(--dsx-bg-eff6ff);
  border-top-color: #2563eb;
  animation: spin 0.9s linear infinite;
}

.calc-loader-icon {
  animation: calcPulse 1.4s ease-in-out infinite;
}

@keyframes calcPulse {
  0%, 100% { transform: scale(1); opacity: 1; }
  50% { transform: scale(0.85); opacity: 0.7; }
}

.calc-progress-track {
  width: 100%;
  height: 6px;
  border-radius: 999px;
  background: var(--dsx-bg-eff6ff);
  overflow: hidden;
  margin-top: 6px;
}

.calc-progress-bar {
  display: block;
  width: 40%;
  height: 100%;
  border-radius: 999px;
  background: #2563eb;
  animation: calcSlide 1.3s ease-in-out infinite;
}

@keyframes calcSlide {
  0% { transform: translateX(-100%); }
  100% { transform: translateX(250%); }
}

.calc-steps {
  list-style: none;
  margin: 6px 0 0;
  padding: 0;
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 6px;
  text-align: left;
}

.calc-steps li {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 11px;
  font-weight: 700;
  color: var(--dsx-fg-94a3b8);
}

.calc-steps li.calc-step--active {
  color: #2563eb;
}

.calc-steps li.calc-step--done {
  color: #059669;
}

@media (prefers-reduced-motion: reduce) {
  .calc-loader-ring,
  .calc-loader-icon,
  .calc-progress-bar {
    animation-duration: 3s;
  }
}

/* ==================== TOAST BİLDİRİMİ ==================== */
.payroll-toast {
  position: fixed;
  top: calc(env(safe-area-inset-top, 0px) + 64px);
  left: 16px;
  right: 16px;
  z-index: 300;
  padding: 12px 16px;
  border-radius: 16px;
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 12px;
  font-weight: 800;
  color: #ffffff;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
}

.payroll-toast--success {
  background: #059669;
}

.payroll-toast--error {
  background: #dc2626;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s ease, transform 0.2s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

@media (max-width: 359px) {
  .date-range-badge {
    padding: 10px 12px;
  }
  .date-range-text {
    font-size: 12px;
  }
  .date-range-dates {
    display: none;
  }
  .payroll-kpi-hero {
    padding: 12px;
  }
  .payroll-hero-amount {
    font-size: 18px;
  }
  .hero-channel-value {
    font-size: 10px;
  }
  .hero-channel-card {
    padding: 4px 6px;
  }
  .hero-stat-item {
    font-size: 10px;
  }
}
</style>
