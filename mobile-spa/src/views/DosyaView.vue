<script setup>
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import {
  ArrowLeft,
  ChevronRight,
  CornerLeftUp,
  Download,
  EllipsisVertical,
  Eye,
  FileImage,
  FileSpreadsheet,
  FileText,
  Folder,
  FolderOpen,
  FolderInput,
  FolderPlus,
  LayoutGrid,
  List,
  Pencil,
  Search,
  Send,
  Share2,
  UserPlus,
  Trash2,
  Upload,
  X,
} from '@lucide/vue'
import Swal from 'sweetalert2'
import { auth } from '../services/auth.js'
import { dosyaApi } from '../services/dosya.js'

const router = useRouter()
const perms = computed(() => auth.state.permissions)

const loading = ref(false)
const error = ref('')
const yol = ref([])
const klasorler = ref([])
const dosyalar = ref([])
const aranan = ref(false)
const ozet = ref(null)
const arama = ref('')
const gorunum = ref(localStorage.getItem('dosya_gorunum_mobil') || 'liste')
const aktifKlasor = ref(null)
const bolum = ref('dosyalarim')
const bolumler = ref(['dosyalarim'])
const baglam = ref({ seviye: 0, alan: 'kisisel', klasor_acabilir: false })
const erisimSheet = ref(null)
const erisimKullanicilari = ref([])
const uzantiGoster = ref(localStorage.getItem('dosya_uzanti_goster_mobil') !== '0')
const uzantiDegistir = () => {
  uzantiGoster.value = !uzantiGoster.value
  try { localStorage.setItem('dosya_uzanti_goster_mobil', uzantiGoster.value ? '1' : '0') } catch { /* depolama kapalı */ }
}
const gorunenAd = (d) => {
  const son = `.${String(d.uzanti || '').toLowerCase()}`
  return !uzantiGoster.value && son.length > 1 && String(d.ad).toLowerCase().endsWith(son) ? String(d.ad).slice(0, -son.length) : d.ad
}
const satirDuzen = ref(null)
const duzenlenebilir = (nesne) => Boolean(perms.value.files_edit) && (nesne.seviye || 0) >= 2
const girdiOdakla = (el) => { if (el && document.activeElement !== el) { el.focus(); el.select() } }

function duzenlemeBaslat(tur, nesne) {
  sheet.value = null
  const ad = tur === 'dosya' ? gorunenAd(nesne) : nesne.ad
  satirDuzen.value = { tur, id: nesne.id, deger: ad, orijinal: ad }
}

async function duzenlemeKaydet() {
  const s = satirDuzen.value
  if (!s) return
  satirDuzen.value = null
  const ad = s.deger.trim()
  if (!ad || ad === s.orijinal) return
  await calistir(() => (s.tur === 'klasor' ? dosyaApi.klasorAdlandir(s.id, ad) : dosyaApi.dosyaAdlandir(s.id, ad)), 'Ad güncellendi')
}

const BOLUM_ADLARI = { dosyalarim: 'Dosyalarım', paylasilan: 'Paylaşılan', ortak: 'Ortak Alan' }
const fileInput = ref(null)
const yukleniyor = ref(false)

const sheet = ref(null)
const nameSheet = ref(null)
const shareSheet = ref(null)
const paylasimlar = ref([])
const bildirim = ref('')
let aramaZamani = null

const boyutYaz = (b) => {
  b = Number(b) || 0
  if (b >= 1048576) return `${(b / 1048576).toFixed(1).replace('.', ',')} MB`
  if (b >= 1024) return `${Math.round(b / 1024)} KB`
  return `${b} B`
}
const tarihYaz = (t) => {
  const d = new Date(String(t || '').replace(' ', 'T'))
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('tr-TR')
}
const ikon = (u) => (['xls', 'xlsx', 'csv'].includes(u) ? FileSpreadsheet : ['jpg', 'jpeg', 'png'].includes(u) ? FileImage : FileText)
const renk = (u) => ({ pdf: 'danger', doc: 'blue', docx: 'blue', xls: 'green', xlsx: 'green', csv: 'green' }[u] || 'slate')

const bildir = (m) => {
  bildirim.value = m
  setTimeout(() => { bildirim.value = '' }, 2600)
}

const AYLAR = ['ocak', 'subat', 'mart', 'nisan', 'mayis', 'haziran', 'temmuz', 'agustos', 'eylul', 'ekim', 'kasim', 'aralik']
const ayNo = (ad) => AYLAR.indexOf(String(ad).trim().toLocaleLowerCase('tr').replace(/ı/g, 'i').replace(/ş/g, 's').replace(/ğ/g, 'g').replace(/ü/g, 'u').replace(/ö/g, 'o').replace(/ç/g, 'c').replace(/i̇/g, 'i'))
const aySirala = (liste) => liste
  .map((k, i) => ({ k, i, a: ayNo(k.ad) }))
  .sort((x, y) => {
    if (x.a < 0 && y.a < 0) return x.i - y.i
    if (x.a < 0) return -1
    if (y.a < 0) return 1
    return x.a - y.a
  })
  .map((x) => x.k)

async function yukle() {
  loading.value = true
  error.value = ''
  try {
    const r = await dosyaApi.icerik(aktifKlasor.value, arama.value.trim(), bolum.value)
    baglam.value = { seviye: r.seviye, alan: r.alan, klasor_acabilir: r.klasor_acabilir }
    yol.value = r.yol || []
    klasorler.value = aySirala(r.klasorler || [])
    dosyalar.value = r.dosyalar || []
    aranan.value = Boolean(r.aranan)
  } catch (e) {
    error.value = e.message
  } finally {
    loading.value = false
  }
}

async function ozetYukle() {
  try { ozet.value = await dosyaApi.ozet() } catch { ozet.value = null }
  try { bolumler.value = (await dosyaApi.agac()).bolumler || ['dosyalarim'] } catch { bolumler.value = ['dosyalarim'] }
}

const bolumSec = (b) => { bolum.value = b; aktifKlasor.value = null; arama.value = ''; yukle() }
const yukleyebilir = computed(() => perms.value.files_upload && baglam.value.seviye >= 2)
const klasorAcabilir = computed(() => perms.value.files_folders && baglam.value.klasor_acabilir)
const menuVar = (nesne, tur) => {
  const sv = nesne.seviye || 0
  return tur === 'dosya' || (perms.value.files_edit && sv >= 2) || (perms.value.files_share && sv >= 2) || (perms.value.files_delete && sv >= 3)
}

const klasorAc = (id) => { aktifKlasor.value = id; arama.value = ''; yukle() }
const yoldanAc = (id) => klasorAc(id)
const ustKlasorAdi = computed(() => (yol.value.length > 1 ? yol.value[yol.value.length - 2].ad : BOLUM_ADLARI[bolum.value]))
const ustKlasoreCik = () => {
  if (!yol.value.length) return
  klasorAc(yol.value.length > 1 ? yol.value[yol.value.length - 2].id : null)
}
const geri = () => {
  if (yol.value.length > 1) klasorAc(yol.value[yol.value.length - 2].id)
  else if (yol.value.length === 1) klasorAc(null)
  else router.back()
}

const gorunumSec = (g) => {
  gorunum.value = g
  try { localStorage.setItem('dosya_gorunum_mobil', g) } catch { /* depolama kapalı */ }
}

const aramaDegisti = () => {
  clearTimeout(aramaZamani)
  aramaZamani = setTimeout(yukle, 350)
}

const onizleme = ref(null)
const onizlemeAlan = ref(null)

function metneCevir(buf) {
  try { return new TextDecoder('utf-8', { fatal: true }).decode(buf) } catch { return new TextDecoder('windows-1254').decode(buf) }
}

function temizle(kap) {
  kap.querySelectorAll('script, iframe, object, embed, link, meta, base, form').forEach((n) => n.remove())
  kap.querySelectorAll('*').forEach((n) => {
    Array.from(n.attributes).forEach((a) => { if (/^on/i.test(a.name)) n.removeAttribute(a.name) })
  })
  kap.querySelectorAll('a[href]').forEach((a) => {
    if (!/^(https?:|mailto:|#)/i.test(a.getAttribute('href') || '')) a.removeAttribute('href')
    else { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener noreferrer') }
  })
}

function tabloCiz(kap, kitap, XLSX) {
  const sekmeler = document.createElement('div')
  sekmeler.className = 'onizleme-sekmeler'
  const alan = document.createElement('div')
  alan.className = 'onizleme-tablo'
  const goster = (ad) => {
    const satirlar = XLSX.utils.sheet_to_json(kitap.Sheets[ad], { header: 1, raw: false, defval: '' }).slice(0, 1000)
    const tablo = document.createElement('table')
    const govde = document.createElement('tbody')
    satirlar.forEach((satir, i) => {
      const tr = document.createElement('tr')
      satir.slice(0, 40).forEach((h) => {
        const td = document.createElement(i === 0 ? 'th' : 'td')
        td.textContent = h == null ? '' : String(h)
        tr.appendChild(td)
      })
      govde.appendChild(tr)
    })
    tablo.appendChild(govde)
    alan.replaceChildren(tablo)
    sekmeler.querySelectorAll('button').forEach((b) => b.classList.toggle('active', b.dataset.sayfa === ad))
  }
  kitap.SheetNames.forEach((ad) => {
    const b = document.createElement('button')
    b.type = 'button'
    b.dataset.sayfa = ad
    b.textContent = ad
    b.addEventListener('click', () => goster(ad))
    sekmeler.appendChild(b)
  })
  kap.replaceChildren(sekmeler, alan)
  if (kitap.SheetNames.length) goster(kitap.SheetNames[0])
  else alan.textContent = 'Bu dosyada görüntülenecek sayfa yok.'
}

async function onizlemeAc(d) {
  onizleme.value = { dosya: d, durum: 'yukleniyor', mesaj: '' }
  await nextTick()
  const kap = onizlemeAlan.value
  try {
    const yanit = await fetch(dosyaApi.indirUrl(d.id, false, true), { credentials: 'same-origin' })
    if (!yanit.ok) throw new Error('Dosya okunamadı.')
    const buf = await yanit.arrayBuffer()
    if (!onizleme.value || onizleme.value.dosya !== d) return
    if (d.onizleme === 'docx') {
      const { renderAsync } = await import('docx-preview')
      const sayfa = document.createElement('div')
      sayfa.className = 'onizleme-docx'
      kap.replaceChildren(sayfa)
      await renderAsync(buf, sayfa, null, { className: 'docx', inWrapper: true, breakPages: true, ignoreLastRenderedPageBreak: true })
      temizle(sayfa)
    } else if (d.onizleme === 'tablo') {
      const XLSX = await import('xlsx')
      const sayfa = document.createElement('div')
      kap.replaceChildren(sayfa)
      if (/\.xlsx$/i.test(d.ad)) {
        const [excelModul, zipModul, { xlsxCiz }] = await Promise.all([import('exceljs/dist/exceljs.min.js'), import('jszip'), import('../services/xlsx-cizici.js')])
        await xlsxCiz(sayfa, buf, { XLSX, ExcelJS: excelModul.default || excelModul, JSZip: zipModul.default || zipModul, maksSatir: 1500 })
      } else {
        const csv = /\.csv$/i.test(d.ad)
        const kitap = csv ? XLSX.read(metneCevir(buf), { type: 'string', sheetRows: 1001 }) : XLSX.read(buf, { type: 'array', cellDates: true, sheetRows: 1001 })
        tabloCiz(sayfa, kitap, XLSX)
      }
    } else {
      const pre = document.createElement('pre')
      pre.className = 'onizleme-metin'
      pre.textContent = metneCevir(buf)
      kap.replaceChildren(pre)
    }
    onizleme.value.durum = 'hazir'
  } catch (e) {
    if (onizleme.value) onizleme.value = { dosya: d, durum: 'hata', mesaj: e.message || 'Önizleme açılamadı.' }
  }
}

function dosyaAc(d) {
  if (d.onizleme === 'pdf' || d.onizleme === 'goruntu') window.open(dosyaApi.indirUrl(d.id, true), '_blank', 'noopener')
  else if (d.onizleme) onizlemeAc(d)
  else window.location.href = dosyaApi.indirUrl(d.id)
}

const menuAc = (tur, nesne) => {
  sheet.value = { tur, nesne }
  if (tur === 'dosya' && perms.value.files_share && nesne.seviye >= 2) paylasimOnYukle(nesne)
}

async function calistir(is, basariMesaji) {
  try {
    await is()
    if (basariMesaji) bildir(basariMesaji)
    await Promise.all([yukle(), ozetYukle()])
  } catch (e) {
    bildir(e.message)
  }
}

function adSor(baslik, mevcut, kaydet) {
  sheet.value = null
  nameSheet.value = { baslik, deger: mevcut, kaydet }
}
async function adKaydet() {
  const { kaydet, deger } = nameSheet.value
  const ad = deger.trim()
  if (!ad) return
  nameSheet.value = null
  await calistir(() => kaydet(ad), 'Kaydedildi')
}

const klasorSheet = ref(null)
async function klasoreEkleAc() {
  const { nesne } = sheet.value
  sheet.value = null
  klasorSheet.value = { dosya: nesne, liste: [], yukleniyor: true }
  try {
    const r = await dosyaApi.agac()
    const hepsi = r.klasorler || []
    const harita = new Map(hepsi.map((k) => [k.id, k]))
    const yolAdi = (k) => {
      const parcalar = [k.ad]
      let ust = k.parent_id ? harita.get(k.parent_id) : null
      while (ust) { parcalar.unshift(ust.ad); ust = ust.parent_id ? harita.get(ust.parent_id) : null }
      return parcalar.join(' / ')
    }
    klasorSheet.value.liste = aySirala(hepsi.filter((k) => (k.seviye || 0) >= 2 && k.id !== nesne.klasor_id)).map((k) => ({ id: k.id, ad: yolAdi(k) }))
  } catch (e) {
    klasorSheet.value = null
    bildir(e.message)
    return
  }
  klasorSheet.value.yukleniyor = false
}
async function klasoreEkleKaydet(hedef) {
  const { dosya } = klasorSheet.value
  klasorSheet.value = null
  await calistir(() => dosyaApi.dosyaTasi(dosya.id, hedef.id), `"${hedef.ad}" klasörüne eklendi`)
}

const yeniKlasor = () => adSor(baglam.value.alan === 'ortak' ? 'Yeni Ortak Klasör' : 'Yeni Klasör', '', (ad) => dosyaApi.klasorOlustur(aktifKlasor.value, ad, baglam.value.alan))

function adlandir() {
  const { tur, nesne } = sheet.value
  duzenlemeBaslat(tur, nesne)
}

async function sil() {
  const { tur, nesne } = sheet.value
  sheet.value = null
  const sonuc = await Swal.fire({
    title: tur === 'klasor' ? 'Klasör silinsin mi?' : 'Dosya silinsin mi?',
    text: tur === 'klasor' ? `"${nesne.ad}" klasörü, alt klasörleri ve içindeki tüm dosyalarla birlikte sunucudan kalıcı olarak silinecek. Bu işlem geri alınamaz.` : `"${nesne.ad}" sunucudan kalıcı olarak silinecek. Bu işlem geri alınamaz.`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Evet, Sil',
    cancelButtonText: 'Vazgeç',
    reverseButtons: true,
  })
  if (!sonuc.isConfirmed) return
  await calistir(() => (tur === 'klasor' ? dosyaApi.klasorSil(nesne.id) : dosyaApi.dosyaSil(nesne.id)), 'Silindi')
}

const MIME_TIPLERI = {
  pdf: 'application/pdf',
  xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  xls: 'application/vnd.ms-excel',
  docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
  doc: 'application/msword',
  pptx: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
  ppt: 'application/vnd.ms-powerpoint',
  csv: 'text/csv',
  txt: 'text/plain',
  png: 'image/png',
  jpg: 'image/jpeg',
  jpeg: 'image/jpeg',
  gif: 'image/gif',
  zip: 'application/zip',
}

const hazirDosyalar = new Map()

async function paylasimDosyasiHazirla(nesne) {
  const yanit = await fetch(dosyaApi.indirUrl(nesne.id), { credentials: 'same-origin' })
  if (!yanit.ok) throw new Error('Dosya alınamadı')
  const blob = await yanit.blob()
  const ad = gorunenAd(nesne)
  const uzanti = (ad.split('.').pop() || '').toLowerCase()
  const tip = MIME_TIPLERI[uzanti] || (blob.type && blob.type !== 'application/octet-stream' ? blob.type : 'application/octet-stream')
  return new File([blob], ad, { type: tip })
}

function paylasimOnYukle(nesne) {
  if (!navigator.share || hazirDosyalar.has(nesne.id)) return
  const kayit = { dosya: null, hata: null }
  kayit.sonuc = paylasimDosyasiHazirla(nesne).then((f) => { kayit.dosya = f }).catch((e) => { kayit.hata = e; hazirDosyalar.delete(nesne.id) })
  hazirDosyalar.set(nesne.id, kayit)
}

async function gecicibaglantiyaGec(nesne) {
  const sonuc = await Swal.fire({
    title: 'Doğrudan paylaşılamıyor',
    text: 'Tarayıcı bu dosya türünü doğrudan göndermeye izin vermiyor. 1 gün geçerli bir indirme bağlantısı oluşturup paylaşalım mı?',
    icon: 'info',
    showCancelButton: true,
    confirmButtonColor: '#191d24',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Bağlantı ile paylaş',
    cancelButtonText: 'Vazgeç',
    reverseButtons: true,
  })
  if (!sonuc.isConfirmed) return
  try {
    const r = await dosyaApi.paylasimOlustur(nesne.id, 1, '', '')
    try {
      await navigator.share({ title: gorunenAd(nesne), url: r.url })
    } catch (e) {
      if (e && e.name === 'AbortError') return
      try { await navigator.clipboard.writeText(r.url); bildir('Bağlantı kopyalandı') } catch { bildir(r.url) }
    }
  } catch (e) {
    bildir(e.message)
  }
}

async function dosyaDogrudanPaylas() {
  const { nesne } = sheet.value
  sheet.value = null
  if (!navigator.share) { bildir('Bu cihaz doğrudan paylaşımı desteklemiyor'); return }
  const kayit = hazirDosyalar.get(nesne.id)
  if (!kayit || !kayit.dosya) {
    paylasimOnYukle(nesne)
    bildir('Dosya hazırlanıyor, birkaç saniye sonra tekrar dokunun')
    return
  }
  try {
    if (navigator.canShare && !navigator.canShare({ files: [kayit.dosya] })) { await gecicibaglantiyaGec(nesne); return }
    await navigator.share({ files: [kayit.dosya], title: kayit.dosya.name })
  } catch (e) {
    if (e && e.name === 'AbortError') return
    if (e && e.name === 'NotAllowedError') { await gecicibaglantiyaGec(nesne); return }
    bildir(`Paylaşılamadı (${e && e.name ? e.name : 'hata'}${e && e.message ? ': ' + e.message : ''})`)
  }
}
async function paylasAc() {
  const { nesne } = sheet.value
  sheet.value = null
  shareSheet.value = { dosya: nesne, gun: '7', sifre: '', limit: '', url: '' }
  try { paylasimlar.value = await dosyaApi.paylasimListele(nesne.id) } catch { paylasimlar.value = [] }
}
async function paylasOlustur() {
  const s = shareSheet.value
  try {
    const r = await dosyaApi.paylasimOlustur(s.dosya.id, Number(s.gun), s.sifre, s.limit)
    s.url = r.url
    paylasimlar.value = await dosyaApi.paylasimListele(s.dosya.id)
  } catch (e) {
    bildir(e.message)
  }
}
async function linkGonder() {
  const s = shareSheet.value
  if (navigator.share) {
    try { await navigator.share({ title: s.dosya.ad, url: s.url }); return } catch { /* iptal */ }
  }
  try { await navigator.clipboard.writeText(s.url); bildir('Bağlantı kopyalandı') } catch { bildir(s.url) }
}
async function paylasimIptal(p) {
  await dosyaApi.paylasimIptal(p.id).catch((e) => bildir(e.message))
  paylasimlar.value = await dosyaApi.paylasimListele(shareSheet.value.dosya.id).catch(() => [])
}

async function erisimAc() {
  const { tur, nesne } = sheet.value
  sheet.value = null
  erisimSheet.value = { tur, nesne, kullanici: '', seviye: 'goruntule', liste: [], tam: false }
  try {
    erisimKullanicilari.value = await dosyaApi.erisimKullanicilari()
    await erisimYukle()
  } catch (e) {
    erisimSheet.value = null
    bildir(e.message)
  }
}
async function erisimYukle() {
  const s = erisimSheet.value
  const r = await dosyaApi.erisimListele(s.tur, s.nesne.id)
  s.liste = r.erisimler
  s.tam = r.tam_yetki
  if (!r.tam_yetki) s.seviye = 'goruntule'
}
async function erisimEkle() {
  const s = erisimSheet.value
  if (!s.kullanici) return
  try {
    await dosyaApi.erisimVer(s.tur, s.nesne.id, Number(s.kullanici), s.seviye)
    s.kullanici = ''
    await erisimYukle()
  } catch (e) { bildir(e.message) }
}
async function erisimKaldir(e) {
  try { await dosyaApi.erisimKaldir(e.id); await erisimYukle() } catch (err) { bildir(err.message) }
}

async function dosyaSecildi(e) {
  const files = e.target.files
  if (!files || !files.length) return
  const izinli = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'jpg', 'jpeg', 'png']
  for (const f of Array.from(files)) {
    const uzanti = f.name.split('.').pop().toLowerCase()
    if (!izinli.includes(uzanti)) { bildir(`"${f.name}" desteklenmiyor. İzinli: ${izinli.join(', ')}`); e.target.value = ''; return }
    if (f.size > 25 * 1024 * 1024) { bildir(`"${f.name}" 25 MB sınırını aşıyor.`); e.target.value = ''; return }
  }
  yukleniyor.value = true
  try {
    const r = await dosyaApi.yukle(aktifKlasor.value, files)
    bildir(r.hatalar && r.hatalar.length ? `${r.yuklenen} yüklendi. ${r.hatalar[0]}` : `${r.yuklenen} dosya yüklendi`)
    await Promise.all([yukle(), ozetYukle()])
  } catch (err) {
    bildir(err.message)
  } finally {
    yukleniyor.value = false
    e.target.value = ''
  }
}

onMounted(() => { yukle(); ozetYukle() })
</script>

<template>
  <section class="ds-screen dosya-screen">
    <header class="dosya-topbar">
      <button type="button" class="clay-circle-btn" aria-label="Geri dön" @click="geri"><ArrowLeft :size="20" /></button>
      <div class="dosya-title">
        <span class="clay-page-eyebrow">ŞİRKET ARŞİVİ</span>
        <h1>Dosya Yönetimi</h1>
      </div>
      <button v-if="klasorAcabilir" type="button" class="clay-circle-btn" aria-label="Yeni klasör" @click="yeniKlasor"><FolderPlus :size="20" /></button>
    </header>

    <div class="bento-card bento-card--dark dosya-hero">
      <div class="dosya-hero-head">
        <span class="dosya-hero-icon"><FolderOpen :size="22" /></span>
        <div>
          <strong>{{ BOLUM_ADLARI[bolum] }}</strong>
          <span>{{ yol.length ? yol.map((p) => p.ad).join(' / ') : 'Ana dizin' }}</span>
        </div>
      </div>
      <div v-if="ozet" class="dosya-hero-grid">
        <div><strong>{{ ozet.toplam_dosya }}</strong><span>Dosya</span></div>
        <div><strong>{{ ozet.toplam_klasor }}</strong><span>Klasör</span></div>
        <div><strong>{{ boyutYaz(ozet.toplam_boyut) }}</strong><span>Boyut</span></div>
      </div>
    </div>

    <div v-if="bolumler.length > 1" class="clay-tabs-wrap dosya-bolumler" role="tablist">
      <button v-for="b in bolumler" :key="b" type="button" class="clay-filter-pill" :class="{ 'is-active': bolum === b }" role="tab" :aria-selected="bolum === b" @click="bolumSec(b)">{{ BOLUM_ADLARI[b] }}</button>
    </div>

    <div class="dosya-sticky">
      <div class="dosya-arama">
        <Search :size="18" />
        <input v-model="arama" type="search" placeholder="Dosya veya klasör ara" aria-label="Dosya ara" @input="aramaDegisti">
        <button v-if="arama" type="button" aria-label="Aramayı temizle" @click="arama = ''; yukle()"><X :size="16" /></button>
      </div>
      <button type="button" class="clay-filter-pill dosya-uzanti" :class="{ 'is-active': uzantiGoster }" :aria-pressed="uzantiGoster" aria-label="Dosya uzantılarını göster veya gizle" @click="uzantiDegistir">.ext</button>
      <div class="clay-tabs-wrap dosya-gorunum">
        <button type="button" class="clay-filter-pill" :class="{ 'is-active': gorunum === 'liste' }" aria-label="Liste" @click="gorunumSec('liste')"><List :size="16" /></button>
        <button type="button" class="clay-filter-pill" :class="{ 'is-active': gorunum === 'izgara' }" aria-label="Izgara" @click="gorunumSec('izgara')"><LayoutGrid :size="16" /></button>
      </div>
    </div>

    <button v-if="yol.length && !aranan" type="button" class="dosya-ust" @click="ustKlasoreCik">
      <span class="dosya-ust-ikon"><CornerLeftUp :size="18" /></span>
      <span class="dosya-ust-metin"><strong>Üst klasöre çık</strong><small>{{ ustKlasorAdi }}</small></span>
      <ChevronRight :size="16" />
    </button>

    <nav v-if="yol.length && !aranan" class="dosya-yol" aria-label="Konum">
      <button type="button" @click="yoldanAc(null)">{{ BOLUM_ADLARI[bolum] }}</button>
      <template v-for="p in yol" :key="p.id">
        <ChevronRight :size="14" />
        <button type="button" @click="yoldanAc(p.id)">{{ p.ad }}</button>
      </template>
    </nav>

    <p v-if="error" class="dosya-hata">{{ error }}</p>
    <div v-else-if="loading && !dosyalar.length && !klasorler.length" class="dosya-liste" aria-busy="true">
      <div v-for="n in 5" :key="n" class="dosya-iskelet" />
    </div>

    <template v-else>
      <h2 v-if="klasorler.length" class="dosya-baslik">Klasörler <small>{{ klasorler.length }}</small></h2>
      <div v-if="klasorler.length" :class="gorunum === 'izgara' ? 'dosya-izgara' : 'dosya-liste'">
        <div v-for="k in klasorler" :key="k.id" class="bento-card bento-card--white dosya-klasor" :class="{ 'dosya-oge--kare': gorunum === 'izgara' }" role="button" tabindex="0" @click="klasorAc(k.id)" @keydown.enter="klasorAc(k.id)">
          <span class="dosya-ikon dosya-ikon--amber"><Folder :size="22" /></span>
          <span class="dosya-ad">
            <input v-if="satirDuzen && satirDuzen.id === k.id" v-model="satirDuzen.deger" :ref="girdiOdakla" type="text" class="dosya-satir-girdi" maxlength="190" aria-label="Klasör adı" enterkeyhint="done" @click.stop @keydown.stop @keyup.enter="duzenlemeKaydet" @keyup.esc="satirDuzen = null" @blur="duzenlemeKaydet">
            <template v-else>{{ k.ad }}</template>
            <small>{{ k.dosya_sayisi }} dosya</small>
          </span>
          <button v-if="duzenlenebilir(k) && !(satirDuzen && satirDuzen.id === k.id)" type="button" class="dosya-kalem" aria-label="Klasör adını düzenle" @click.stop="duzenlemeBaslat('klasor', k)"><Pencil :size="16" /></button>
          <button v-if="menuVar(k, 'klasor')" type="button" class="dosya-menu" aria-label="Klasör işlemleri" @click.stop="menuAc('klasor', k)"><EllipsisVertical :size="18" /></button>
        </div>
      </div>

      <h2 v-if="dosyalar.length" class="dosya-baslik">Dosyalar <small>{{ dosyalar.length }}</small></h2>
      <div v-if="dosyalar.length" :class="gorunum === 'izgara' ? 'dosya-izgara' : 'dosya-liste'">
        <div v-for="d in dosyalar" :key="d.id" class="bento-card bento-card--white dosya-oge" :class="{ 'dosya-oge--kare': gorunum === 'izgara' }" role="button" tabindex="0" @click="dosyaAc(d)" @keydown.enter="dosyaAc(d)">
          <span class="dosya-ikon" :class="`dosya-ikon--${renk(d.uzanti)}`"><component :is="ikon(d.uzanti)" :size="22" /></span>
          <span class="dosya-ad">
            <input v-if="satirDuzen && satirDuzen.id === d.id" v-model="satirDuzen.deger" :ref="girdiOdakla" type="text" class="dosya-satir-girdi" maxlength="200" aria-label="Dosya adı" enterkeyhint="done" @click.stop @keydown.stop @keyup.enter="duzenlemeKaydet" @keyup.esc="satirDuzen = null" @blur="duzenlemeKaydet">
            <template v-else>{{ gorunenAd(d) }}</template>
            <small>
              <b v-if="uzantiGoster" class="dosya-tur">{{ d.uzanti.toUpperCase() }}</b>
              {{ boyutYaz(d.boyut) }} · {{ tarihYaz(d.tarih) }}<template v-if="bolum !== 'dosyalarim' && d.yukleyen"> · {{ d.yukleyen }}</template>
            </small>
          </span>
          <button v-if="duzenlenebilir(d) && !(satirDuzen && satirDuzen.id === d.id)" type="button" class="dosya-kalem" aria-label="Dosya adını düzenle" @click.stop="duzenlemeBaslat('dosya', d)"><Pencil :size="16" /></button>
          <button type="button" class="dosya-menu" aria-label="Dosya işlemleri" @click.stop="menuAc('dosya', d)"><EllipsisVertical :size="18" /></button>
        </div>
      </div>

      <div v-if="!klasorler.length && !dosyalar.length" class="dosya-bos">
        <span class="dosya-bos-ikon"><FolderOpen :size="34" /></span>
        <strong>{{ aranan ? 'Sonuç bulunamadı' : 'Burada henüz bir şey yok' }}</strong>
        <p>{{ aranan ? 'Farklı bir arama deneyin.' : (yukleyebilir ? 'Sağ alttaki + düğmesiyle dosya yükleyebilirsiniz.' : 'Bu bölümde görüntülenecek dosya yok.') }}</p>
      </div>
    </template>

    <button v-if="yukleyebilir" type="button" class="dosya-fab" aria-label="Dosya yükle" :disabled="yukleniyor" @click="fileInput.click()">
      <Upload v-if="!yukleniyor" :size="24" /><span v-else class="dosya-fab-yukleniyor" />
    </button>
    <input ref="fileInput" type="file" class="dosya-input" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.jpg,.jpeg,.png" @change="dosyaSecildi">

    <div v-if="onizleme" class="dosya-onizleme" role="dialog" aria-modal="true">
      <header class="dosya-onizleme-ust">
        <button type="button" class="clay-circle-btn" aria-label="Önizlemeyi kapat" @click="onizleme = null"><X :size="20" /></button>
        <strong>{{ onizleme.dosya.ad }}</strong>
        <a class="clay-circle-btn" :href="dosyaApi.indirUrl(onizleme.dosya.id)" aria-label="İndir"><Download :size="20" /></a>
      </header>
      <div class="dosya-onizleme-govde">
        <p v-if="onizleme.durum === 'yukleniyor'" class="dosya-onizleme-bilgi">Önizleme hazırlanıyor...</p>
        <p v-else-if="onizleme.durum === 'hata'" class="dosya-onizleme-bilgi">{{ onizleme.mesaj }} Dosyayı indirerek açabilirsiniz.</p>
        <div ref="onizlemeAlan" class="dosya-onizleme-alan" />
      </div>
    </div>

    <p v-if="bildirim" class="dosya-toast" role="status">{{ bildirim }}</p>

    <div v-if="sheet" class="dosya-backdrop" @click.self="sheet = null">
      <div class="dosya-sheet" role="dialog" aria-modal="true">
        <span class="dosya-tutamac" />
        <div class="dosya-sheet-head">
          <span class="dosya-ikon" :class="sheet.tur === 'klasor' ? 'dosya-ikon--amber' : `dosya-ikon--${renk(sheet.nesne.uzanti)}`">
            <Folder v-if="sheet.tur === 'klasor'" :size="22" /><component :is="ikon(sheet.nesne.uzanti)" v-else :size="22" />
          </span>
          <div><h3>{{ sheet.tur === 'dosya' ? gorunenAd(sheet.nesne) : sheet.nesne.ad }}</h3><small>{{ sheet.tur === 'klasor' ? `${sheet.nesne.dosya_sayisi} dosya` : `${boyutYaz(sheet.nesne.boyut)} · ${tarihYaz(sheet.nesne.tarih)}` }}</small></div>
        </div>
        <button v-if="sheet.tur === 'dosya' && sheet.nesne.onizleme" type="button" @click="dosyaAc(sheet.nesne); sheet = null"><Eye :size="18" /> Önizle</button>
        <a v-if="sheet.tur === 'dosya'" :href="dosyaApi.indirUrl(sheet.nesne.id)" @click="sheet = null"><Download :size="18" /> İndir</a>
        <button v-if="sheet.tur === 'dosya' && perms.files_share && sheet.nesne.seviye >= 2" type="button" @click="dosyaDogrudanPaylas"><Send :size="18" /> Dosyayı paylaş</button>
        <button v-if="sheet.tur === 'dosya' && perms.files_share && sheet.nesne.seviye >= 2" type="button" @click="paylasAc"><Share2 :size="18" /> Bağlantı ile paylaş</button>
        <button v-if="perms.files_share && sheet.nesne.seviye >= 2" type="button" @click="erisimAc"><UserPlus :size="18" /> Kullanıcılarla paylaş</button>
        <button v-if="sheet.tur === 'dosya' && perms.files_edit && sheet.nesne.seviye >= 2" type="button" @click="klasoreEkleAc"><FolderInput :size="18" /> Klasöre ekle</button>
        <button v-if="perms.files_edit && sheet.nesne.seviye >= 2" type="button" @click="adlandir"><Pencil :size="18" /> Yeniden adlandır</button>
        <button v-if="perms.files_delete && sheet.nesne.seviye >= 3" type="button" class="is-danger" @click="sil"><Trash2 :size="18" /> Sil</button>
        <button type="button" class="is-cancel" @click="sheet = null">Kapat</button>
      </div>
    </div>

    <div v-if="klasorSheet" class="dosya-backdrop" @click.self="klasorSheet = null">
      <div class="dosya-sheet" role="dialog" aria-modal="true">
        <span class="dosya-tutamac" />
        <h3>Klasöre ekle</h3>
        <small class="dosya-alt">{{ klasorSheet.dosya.ad }}</small>
        <p v-if="klasorSheet.yukleniyor" class="dosya-alt">Klasörler yükleniyor…</p>
        <p v-else-if="!klasorSheet.liste.length" class="dosya-alt">Eklenebilecek klasör bulunamadı.</p>
        <button v-for="k in klasorSheet.liste" :key="k.id" type="button" @click="klasoreEkleKaydet(k)"><Folder :size="18" /> {{ k.ad }}</button>
        <button type="button" class="is-cancel" @click="klasorSheet = null">Vazgeç</button>
      </div>
    </div>

    <div v-if="nameSheet" class="dosya-backdrop" @click.self="nameSheet = null">
      <form class="dosya-sheet" @submit.prevent="adKaydet">
        <span class="dosya-tutamac" />
        <h3>{{ nameSheet.baslik }}</h3>
        <input v-model="nameSheet.deger" type="text" maxlength="190" placeholder="Ad" aria-label="Ad" autofocus>
        <button type="submit" class="is-primary">Kaydet</button>
        <button type="button" class="is-cancel" @click="nameSheet = null">Vazgeç</button>
      </form>
    </div>

    <div v-if="erisimSheet" class="dosya-backdrop" @click.self="erisimSheet = null">
      <div class="dosya-sheet" role="dialog" aria-modal="true">
        <span class="dosya-tutamac" />
        <h3>Kullanıcılarla paylaş</h3>
        <small class="dosya-alt">{{ erisimSheet.nesne.ad }}</small>
        <label>Kullanıcı
          <select v-model="erisimSheet.kullanici">
            <option value="">Kullanıcı seçin</option>
            <option v-for="u in erisimKullanicilari" :key="u.id" :value="u.id">{{ u.ad }}</option>
          </select>
        </label>
        <label>Yetki
          <select v-model="erisimSheet.seviye">
            <option value="goruntule">Görüntüleyebilir</option>
            <option v-if="erisimSheet.tam" value="duzenle">Düzenleyebilir</option>
          </select>
        </label>
        <button type="button" class="is-primary" @click="erisimEkle">Ekle</button>
        <div v-for="e in erisimSheet.liste" :key="e.id" class="dosya-paylasim">
          <span><b>{{ e.kullanici }}</b><small>{{ e.seviye === 'duzenle' ? 'Düzenleyebilir' : 'Görüntüleyebilir' }}</small></span>
          <button type="button" class="is-danger" @click="erisimKaldir(e)">Kaldır</button>
        </div>
        <p v-if="!erisimSheet.liste.length" class="dosya-alt">Henüz kimseyle paylaşılmadı.</p>
        <button type="button" class="is-cancel" @click="erisimSheet = null">Kapat</button>
      </div>
    </div>

    <div v-if="shareSheet" class="dosya-backdrop" @click.self="shareSheet = null">
      <div class="dosya-sheet" role="dialog" aria-modal="true">
        <span class="dosya-tutamac" />
        <h3>Bağlantı ile paylaş</h3>
        <small class="dosya-alt">{{ shareSheet.dosya.ad }}</small>
        <label>Geçerlilik
          <select v-model="shareSheet.gun">
            <option value="1">1 gün</option><option value="3">3 gün</option><option value="7">7 gün</option>
            <option value="14">14 gün</option><option value="30">30 gün</option><option value="90">90 gün</option>
          </select>
        </label>
        <input v-model="shareSheet.sifre" type="text" placeholder="Şifre (isteğe bağlı)" autocomplete="off" aria-label="Şifre">
        <input v-model="shareSheet.limit" type="number" min="1" placeholder="İndirme limiti (isteğe bağlı)" aria-label="İndirme limiti">
        <button type="button" class="is-primary" @click="paylasOlustur">Bağlantı oluştur</button>
        <template v-if="shareSheet.url">
          <input type="text" :value="shareSheet.url" readonly aria-label="Paylaşım bağlantısı">
          <button type="button" @click="linkGonder"><Share2 :size="18" /> Gönder / Kopyala</button>
        </template>
        <div v-for="p in paylasimlar" :key="p.id" class="dosya-paylasim">
          <span><b>{{ p.aktif ? 'Aktif' : (p.iptal ? 'İptal' : 'Süresi doldu') }}</b><small>{{ tarihYaz(p.bitis) }} · {{ p.indirme }}{{ p.limit ? `/${p.limit}` : '' }} indirme</small></span>
          <button v-if="p.aktif" type="button" class="is-danger" @click="paylasimIptal(p)">İptal</button>
        </div>
        <button type="button" class="is-cancel" @click="shareSheet = null">Kapat</button>
      </div>
    </div>
  </section>
</template>

<style scoped>
.dosya-screen { padding-bottom: calc(150px + var(--ds-safe-bottom)); }
.dosya-topbar { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
.dosya-title { flex: 1; min-width: 0; }
.dosya-title h1 { margin: 2px 0 0; font-size: 24px; font-weight: 700; color: var(--ds-ink); letter-spacing: -0.03em; }
.dosya-input { display: none; }

.dosya-hero { display: grid; gap: 14px; margin-bottom: 14px; padding: 16px; }
.dosya-hero-head { display: flex; align-items: center; gap: 12px; min-width: 0; }
.dosya-hero-head > div { min-width: 0; }
.dosya-hero-head strong { display: block; font-size: 17px; color: var(--ds-ink-light); }
.dosya-hero-head span:last-child, .dosya-hero-head div span { display: block; font-size: 12px; color: var(--ds-muted-light); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dosya-hero-icon { width: 44px; height: 44px; flex-shrink: 0; display: grid; place-items: center; border-radius: 14px; background: rgba(255, 255, 255, .1); color: var(--ds-ink-light); }
.dosya-hero-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; }
.dosya-hero-grid > div { padding: 10px 8px; border-radius: 16px; background: rgba(255, 255, 255, .06); border: 1px solid rgba(255, 255, 255, .08); text-align: center; }
.dosya-hero-grid strong { display: block; font-size: 18px; color: var(--ds-ink-light); }
.dosya-hero-grid span { font-size: 11px; color: var(--ds-muted-light); text-transform: uppercase; letter-spacing: .05em; }

.dosya-uzanti { flex: 0 0 auto; min-width: 52px; justify-content: center; padding: 0 12px; }
.dosya-bolumler { overflow-x: auto; scrollbar-width: none; }
.dosya-bolumler::-webkit-scrollbar { display: none; }
.dosya-bolumler { padding: 4px; gap: 4px; }
.dosya-bolumler .clay-filter-pill { flex: 1 0 auto; justify-content: center; min-height: 40px; box-shadow: none; border-color: transparent; background: transparent; }
.dosya-bolumler .clay-filter-pill.is-active { background: var(--ds-primary); border-color: var(--ds-primary); }

.dosya-sticky { position: sticky; top: 0; z-index: 5; display: flex; align-items: center; gap: 8px; margin: 0 -2px; padding: 6px 2px 10px; background: var(--ds-canvas); }
.dosya-arama { flex: 1; min-width: 0; display: flex; align-items: center; gap: 8px; min-height: 48px; padding: 0 12px 0 16px; border-radius: var(--ds-radius-pill); background: var(--ds-surface); border: 1px solid var(--ds-border); color: var(--ds-muted); }
.dosya-arama:focus-within { border-color: var(--ds-primary); }
.dosya-arama input { flex: 1; width: 0; min-width: 0; border: 0; outline: 0; background: transparent; font: 500 16px var(--ds-font-main); color: var(--ds-ink); }
.dosya-arama button { min-width: 44px; min-height: 44px; border: 0; background: transparent; color: var(--ds-muted); }
.dosya-gorunum { flex: 0 0 auto; width: auto; margin: 0; padding: 3px; gap: 2px; }
.dosya-gorunum .clay-filter-pill { min-width: 42px; min-height: 42px; padding: 0; justify-content: center; box-shadow: none; border-color: transparent; background: transparent; }
.dosya-gorunum .clay-filter-pill.is-active { background: var(--ds-primary); }

.dosya-ust { width: 100%; display: flex; align-items: center; gap: 12px; min-height: 52px; margin-bottom: 6px; padding: 6px 14px 6px 8px; border: 1px solid var(--ds-border); border-radius: var(--ds-radius-pill); background: var(--ds-surface); box-shadow: var(--ds-shadow-pill); color: var(--ds-muted); text-align: left; font-family: var(--ds-font-main); }
.dosya-ust:active { transform: scale(.98); }
.dosya-ust-ikon { width: 38px; height: 38px; flex-shrink: 0; display: grid; place-items: center; border-radius: 50%; background: var(--ds-primary); color: #fff; }
.dosya-ust-metin { flex: 1; min-width: 0; display: grid; }
.dosya-ust-metin strong { font-size: 14px; color: var(--ds-ink); }
.dosya-ust-metin small { font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dosya-yol { display: flex; align-items: center; flex-wrap: wrap; gap: 2px; margin-bottom: 6px; color: var(--ds-muted); }
.dosya-yol button { min-height: 44px; padding: 0 6px; border: 0; background: transparent; font: 600 13px var(--ds-font-main); color: var(--ds-ink); }

.dosya-baslik { display: flex; align-items: center; gap: 8px; margin: 16px 4px 8px; font: 700 13px var(--ds-font-main); letter-spacing: .06em; text-transform: uppercase; color: var(--ds-muted); }
.dosya-baslik small { padding: 1px 8px; border-radius: 999px; background: var(--ds-surface); font-size: 11px; }
.dosya-liste { display: grid; gap: 10px; }
.dosya-izgara { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; grid-auto-rows: 1fr; align-items: stretch; }
.dosya-izgara > .dosya-oge--kare { margin-bottom: 0 !important; align-self: stretch; height: auto; box-sizing: border-box; }
.dosya-oge, .dosya-klasor { display: flex; align-items: center; gap: 12px; min-height: 68px; padding: 12px 6px 12px 14px; cursor: pointer; }
.dosya-oge--kare { flex-direction: column; align-items: flex-start; position: relative; padding: 16px 14px; min-height: 132px; }
.dosya-oge--kare .dosya-menu { position: absolute; top: 4px; right: 4px; }
.dosya-oge--kare .dosya-ad { flex: 0 0 auto; width: 100%; padding-right: 8px; }
.dosya-klasor { padding-right: 4px; }
.dosya-klasor.dosya-oge--kare { min-height: 132px; }
.dosya-klasor.dosya-oge--kare .dosya-ad { margin-top: 4px; }
.dosya-liste { gap: 8px; }
.dosya-liste > .dosya-oge, .dosya-liste > .dosya-klasor { margin-bottom: 0 !important; min-height: 64px; padding: 10px 4px 10px 12px; gap: 12px; border-radius: 22px; }
.dosya-liste .dosya-ikon { width: 42px; height: 42px; border-radius: 14px; }
.dosya-liste .dosya-ad { overflow-wrap: break-word; word-break: normal; line-height: 1.25; }
.dosya-liste .dosya-ad small { display: flex; align-items: center; flex-wrap: wrap; gap: 2px 6px; margin-top: 4px; line-height: 1.2; }
.dosya-liste .dosya-tur { margin-right: 0; }
.dosya-liste .dosya-kalem { width: 34px; height: 34px; }
.dosya-liste .dosya-menu { min-width: 40px; min-height: 40px; }
.dosya-ikon { width: 46px; height: 46px; flex-shrink: 0; display: grid; place-items: center; border-radius: 15px; background: var(--ds-surface-subtle); color: var(--ds-muted); }
.dosya-ikon--danger { background: #fee2e2; color: #dc2626; }
.dosya-ikon--blue { background: #dbeafe; color: #2563eb; }
.dosya-ikon--green { background: #dcfce7; color: #16a34a; }
.dosya-ikon--amber { background: #fef3c7; color: #d97706; }
.dosya-ad { flex: 1; min-width: 0; font: 600 14px var(--ds-font-main); color: var(--ds-ink); word-break: break-word; }
.dosya-ad small { display: block; margin-top: 3px; font-weight: 500; font-size: 12px; color: var(--ds-muted); }
.dosya-tur { display: inline-block; margin-right: 6px; padding: 0 6px; border-radius: 6px; background: var(--ds-surface-subtle); font-size: 10px; letter-spacing: .04em; color: var(--ds-ink); }
.dosya-menu { min-width: 44px; min-height: 44px; border: 0; background: transparent; color: var(--ds-muted); }
.dosya-kalem { flex: 0 0 auto; width: 40px; height: 40px; display: grid; place-items: center; border: 0; border-radius: 50%; background: var(--ds-surface-subtle); color: var(--ds-muted); }
.dosya-kalem:active { background: var(--ds-line); }
.dosya-oge--kare .dosya-kalem { position: absolute; top: 6px; right: 46px; width: 36px; height: 36px; }
.dosya-satir-girdi { width: 100%; min-height: 44px; padding: 0 12px; border: 1px solid var(--ds-primary); border-radius: 14px; background: var(--ds-surface-subtle); font: 600 16px var(--ds-font-main); color: var(--ds-ink); box-sizing: border-box; outline: 0; }

.dosya-iskelet { height: 68px; border-radius: 28px; background: linear-gradient(90deg, #f1f5f9, #fff, #f1f5f9); background-size: 200% 100%; animation: dosya-kay 1.2s linear infinite; }
@keyframes dosya-kay { to { background-position: -200% 0; } }
@media (prefers-reduced-motion: reduce) { .dosya-iskelet { animation: none; } }

.dosya-bos { display: grid; justify-items: center; gap: 6px; padding: 44px 24px; text-align: center; color: var(--ds-muted); }
.dosya-bos strong { color: var(--ds-ink); font-size: 16px; }
.dosya-bos p { margin: 0; font-size: 13px; }
.dosya-bos-ikon { width: 72px; height: 72px; display: grid; place-items: center; border-radius: 24px; background: var(--ds-surface); box-shadow: var(--ds-shadow-tile); color: var(--ds-primary); }
.dosya-hata { text-align: center; padding: 40px 16px; color: #dc2626; }

.dosya-fab { position: fixed; right: 18px; bottom: calc(104px + var(--ds-safe-bottom)); z-index: 20; display: grid; place-items: center; width: 56px; height: 56px; padding: 0; border: 0; border-radius: 50%; background: var(--ds-primary); color: #fff; font: 700 14px var(--ds-font-main); box-shadow: 0 10px 24px rgba(25, 29, 36, .3); }
.dosya-fab:active { transform: scale(.96); }
.dosya-fab:disabled { opacity: .7; }
.dosya-fab-yukleniyor { width: 18px; height: 18px; border: 2px solid rgba(255, 255, 255, .4); border-top-color: #fff; border-radius: 50%; animation: dosya-don .8s linear infinite; }
@keyframes dosya-don { to { transform: rotate(360deg); } }

.dosya-toast { position: fixed; top: calc(10px + var(--ds-safe-top)); left: 50%; transform: translateX(-50%); width: max-content; max-width: calc(100% - 32px); z-index: 90; margin: 0; padding: 12px 22px; border-radius: 999px; text-align: center; font: 600 13px var(--ds-font-main); background: #000; color: #fff; box-shadow: 0 10px 30px rgba(0, 0, 0, .35); animation: dosya-ada-in .38s cubic-bezier(.2, 1.2, .3, 1) both; pointer-events: none; }
@keyframes dosya-ada-in { from { opacity: 0; transform: translateX(-50%) translateY(-24px) scale(.6); } to { opacity: 1; transform: translateX(-50%) translateY(0) scale(1); } }
.dosya-backdrop { position: fixed; inset: 0; z-index: 70; display: flex; align-items: flex-end; background: rgba(25, 29, 36, .5); }
.dosya-sheet { width: 100%; max-height: 90dvh; overflow: auto; display: flex; flex-direction: column; gap: 8px; padding: 10px 16px calc(16px + var(--ds-safe-bottom)); border-radius: 28px 28px 0 0; background: var(--ds-surface); }
.dosya-tutamac { align-self: center; width: 40px; height: 4px; margin-bottom: 6px; border-radius: 4px; background: var(--ds-line); }
.dosya-sheet h3 { margin: 0; font-size: 16px; color: var(--ds-ink); word-break: break-word; }
.dosya-sheet-head { display: flex; align-items: center; gap: 12px; padding-bottom: 6px; }
.dosya-sheet-head small, .dosya-alt { color: var(--ds-muted); font-size: 12px; }
.dosya-sheet button, .dosya-sheet a { display: flex; align-items: center; justify-content: center; gap: 8px; min-height: 48px; padding: 0 16px; border: 1px solid var(--ds-border); border-radius: var(--ds-radius-pill); background: var(--ds-surface-subtle); color: var(--ds-ink); font: 600 14px var(--ds-font-main); text-decoration: none; }
.dosya-sheet .is-primary { background: var(--ds-primary); color: #fff; border-color: var(--ds-primary); }
.dosya-sheet .is-danger { color: #dc2626; }
.dosya-sheet .is-cancel { background: transparent; color: var(--ds-muted); }
.dosya-sheet input, .dosya-sheet select { min-height: 48px; padding: 0 14px; border-radius: 16px; border: 1px solid var(--ds-line); background: var(--ds-surface-subtle); font: 500 16px var(--ds-font-main); color: var(--ds-ink); width: 100%; box-sizing: border-box; }
.dosya-sheet label { display: grid; gap: 4px; font-size: 12px; color: var(--ds-muted); }
.dosya-paylasim { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 4px; border-top: 1px solid var(--ds-line); }
.dosya-paylasim span { display: grid; font-size: 13px; color: var(--ds-ink); }
.dosya-paylasim small { color: var(--ds-muted); font-size: 12px; }
.dosya-paylasim button { min-height: 44px; flex-shrink: 0; }
.dosya-onizleme { position: fixed; inset: 0; z-index: 80; display: flex; flex-direction: column; background: var(--ds-canvas); }
.dosya-onizleme-ust { display: flex; align-items: center; gap: 10px; padding: calc(10px + var(--ds-safe-top)) 14px 10px; background: var(--ds-surface); border-bottom: 1px solid var(--ds-line); }
.dosya-onizleme-ust strong { flex: 1; min-width: 0; font-size: 15px; color: var(--ds-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dosya-onizleme-govde { flex: 1; min-height: 0; overflow: auto; padding-bottom: var(--ds-safe-bottom); -webkit-overflow-scrolling: touch; }
.dosya-onizleme-bilgi { margin: 0; padding: 40px 20px; text-align: center; color: var(--ds-muted); }
.dosya-onizleme-alan :deep(.onizleme-docx) { padding: 8px; overflow: auto; }
.dosya-onizleme-alan :deep(.docx-wrapper) { background: transparent !important; padding: 0 !important; }
.dosya-onizleme-alan :deep(.docx-wrapper > section.docx) { box-shadow: 0 2px 10px rgba(0, 0, 0, .15); margin-bottom: 12px !important; }
.dosya-onizleme-alan :deep(.onizleme-sekmeler) { display: flex; gap: 6px; padding: 10px 12px; overflow-x: auto; background: var(--ds-surface); border-bottom: 1px solid var(--ds-line); position: sticky; top: 0; z-index: 2; }
.dosya-onizleme-alan :deep(.onizleme-sekmeler button) { flex: 0 0 auto; min-height: 40px; padding: 0 14px; border: 0; border-radius: 999px; background: var(--ds-surface-subtle); font: 600 13px var(--ds-font-main); color: var(--ds-muted); }
.dosya-onizleme-alan :deep(.onizleme-sekmeler button.active) { background: var(--ds-primary); color: #fff; }
.dosya-onizleme-alan :deep(.onizleme-tablo) { overflow: auto; }
.dosya-onizleme-alan :deep(.onizleme-xl) { background: #fff; }
.dosya-onizleme-alan :deep(.onizleme-xl table) { background: #fff; }
.dosya-onizleme-alan :deep(.onizleme-xl td) { border-color: inherit; }
.dosya-onizleme-alan :deep(.onizleme-not) { padding: 10px 14px; font-size: 12px; background: var(--ds-surface-subtle); color: var(--ds-muted); }
.dosya-onizleme-alan :deep(table) { border-collapse: collapse; font-size: 13px; background: var(--ds-surface); }
.dosya-onizleme-alan :deep(td), .dosya-onizleme-alan :deep(th) { padding: 6px 10px; border: 1px solid var(--ds-line); white-space: nowrap; color: var(--ds-ink); }
.dosya-onizleme-alan :deep(tr:first-child th) { background: var(--ds-surface-subtle); position: sticky; top: 0; }
.dosya-onizleme-alan :deep(.onizleme-metin) { margin: 0; padding: 14px; white-space: pre-wrap; word-break: break-word; font-size: 13px; color: var(--ds-ink); }
</style>
