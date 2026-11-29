<script setup>
import { computed, onMounted, ref } from 'vue'
import { ChevronDown, LoaderCircle, Package } from '@lucide/vue'
import { aparatApi } from '../services/aparat-takip.js'

const props = defineProps({ tab: { type: String, required: true } })

const META = {
  islemler: { title: 'Saha İşlemleri', hint: 'Kesme ve açma kayıtları', action: 'islemler', dated: true },
  hareketler: { title: 'Hareket Dökümü', hint: 'Depo, ekip ve saha stok hareketleri', action: 'hareketler', dated: true },
  transferler: { title: 'Transferler', hint: 'Ekipler arası aparat devirleri', action: 'transferler' },
  sayim: { title: 'Sayım', hint: 'Sayım listesi ve fark durumu', action: 'sayimlar' },
  raporlar: { title: 'Raporlar', hint: 'Sahada takılı aparatlar ve dönemsel özet', action: 'raporlar', dated: true },
  tanimlar: { title: 'Tanımlar', hint: 'Aparat tipleri ve kritik stok limitleri', action: 'tanimlar' },
}

const meta = computed(() => META[props.tab] || META.islemler)
const loading = ref(true)
const error = ref('')
const payload = ref(null)
const search = ref('')
const status = ref('')
const today = new Date().toISOString().slice(0, 10)
const start = ref(`${today.slice(0, 8)}01`)
const end = ref(today)
const openSayim = ref('')
const sayimRows = ref({})
const sayimLoading = ref('')

const STATUS_FILTERS = {
  islemler: [{ value: '', label: 'Aktif' }, { value: 'tum', label: 'İptaller Dahil' }],
  transferler: [{ value: '', label: 'Tümü' }, { value: 'beklemede', label: 'Beklemede' }, { value: 'onaylandi', label: 'Onaylandı' }, { value: 'reddedildi', label: 'Reddedildi' }],
}
const statusFilters = computed(() => STATUS_FILTERS[props.tab] || [])

const STATUS_TEXT = { beklemede: 'Beklemede', onaylandi: 'Onaylandı', reddedildi: 'Reddedildi', iptal: 'İptal', aktif: 'Aktif', acik: 'Açık', tamamlandi: 'Tamamlandı' }
const TYPE_TEXT = { kesme: 'Kesme', acma: 'Açma' }

function dateLabel(value) {
  if (!value) return ''
  const date = new Date(String(value).replace(' ', 'T'))
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleString('tr-TR', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' })
}

function tone(value) {
  if (['onaylandi', 'tamamlandi', 'aktif', 'acma'].includes(value)) return 'is-ok'
  if (['reddedildi', 'iptal'].includes(value)) return 'is-bad'
  return 'is-warn'
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    payload.value = await aparatApi.section(meta.value.action, {
      start: meta.value.dated ? start.value : '',
      end: meta.value.dated ? end.value : '',
      durum: props.tab === 'transferler' || props.tab === 'islemler' ? status.value : '',
    })
  } catch (err) {
    error.value = err.message
  } finally {
    loading.value = false
  }
}

function setStatus(value) {
  status.value = value
  load()
}

async function toggleSayim(item) {
  if (openSayim.value === item.id) { openSayim.value = ''; return }
  openSayim.value = item.id
  if (sayimRows.value[item.id]) return
  sayimLoading.value = item.id
  try {
    const res = await aparatApi.section('sayim_detay', { id: item.id })
    sayimRows.value = { ...sayimRows.value, [item.id]: res.items }
  } catch (err) {
    error.value = err.message
  } finally {
    sayimLoading.value = ''
  }
}

function matches(item) {
  const term = search.value.trim().toLocaleLowerCase('tr-TR')
  return !term || Object.values(item).join(' ').toLocaleLowerCase('tr-TR').includes(term)
}

const items = computed(() => (payload.value?.items || []).filter(matches))
const fieldRows = computed(() => (payload.value?.field || []).filter(matches))
const periodRows = computed(() => payload.value?.period || [])

onMounted(load)
</script>

<template>
  <section class="as-wrap">
    <header class="as-head">
      <h2>{{ meta.title }}</h2>
      <p>{{ meta.hint }}</p>
    </header>

    <div v-if="meta.dated" class="as-range">
      <label><span>Başlangıç</span><input v-model="start" type="date" :max="end" @change="load"></label>
      <label><span>Bitiş</span><input v-model="end" type="date" :min="start" @change="load"></label>
    </div>

    <div v-if="statusFilters.length" class="as-filters">
      <button v-for="filter in statusFilters" :key="filter.value" type="button" :class="{ active: status === filter.value }" @click="setStatus(filter.value)">{{ filter.label }}</button>
    </div>

    <input v-if="tab !== 'sayim'" v-model="search" class="as-search" type="search" placeholder="Bu listede ara" aria-label="Listede ara">

    <div v-if="loading" class="as-state"><LoaderCircle class="spin" :size="26" /><span>Yükleniyor…</span></div>
    <div v-else-if="error" class="as-state"><p>{{ error }}</p><button type="button" class="as-retry" @click="load">Tekrar dene</button></div>

    <template v-else-if="tab === 'islemler'">
      <article v-for="item in items" :key="item.id" class="as-card">
        <div class="as-row">
          <strong>{{ TYPE_TEXT[item.type] || item.type }} · {{ item.quantity }} × {{ item.apparatus || 'Aparatsız' }}</strong>
          <em :class="tone(item.status)">{{ STATUS_TEXT[item.status] || item.status }}</em>
        </div>
        <small>{{ item.team }}<template v-if="item.person"> · {{ item.person }}</template></small>
        <small>Abone {{ item.subscriber || '-' }}<template v-if="item.meter"> · Sayaç {{ item.meter }}</template> · {{ dateLabel(item.date) }}<template v-if="item.photos"> · {{ item.photos }} foto</template></small>
      </article>
      <p v-if="payload.total > items.length && !search" class="as-note">İlk {{ items.length }} kayıt gösteriliyor (toplam {{ payload.total }}). Tarih aralığını daraltın.</p>
    </template>

    <template v-else-if="tab === 'hareketler'">
      <article v-for="item in items" :key="item.id" class="as-card" :class="{ 'is-cancelled': item.cancelled }">
        <div class="as-row">
          <strong>{{ item.quantity }} × {{ item.apparatus }}</strong>
          <em class="is-info">{{ item.label }}</em>
        </div>
        <small>{{ item.from }} → {{ item.to }}</small>
        <small>{{ item.user || 'Sistem' }} · {{ dateLabel(item.date) }}<template v-if="item.cancelled"> · İptal edildi</template></small>
        <small v-if="item.note">{{ item.note }}</small>
      </article>
    </template>

    <template v-else-if="tab === 'transferler'">
      <article v-for="item in items" :key="item.id" class="as-card">
        <div class="as-row">
          <strong>{{ item.quantity }} × {{ item.apparatus }}</strong>
          <em :class="tone(item.status)">{{ STATUS_TEXT[item.status] || item.status }}</em>
        </div>
        <small>{{ item.from }} → {{ item.to }}</small>
        <small>{{ item.creator || '-' }}<template v-if="item.approver"> · Onay: {{ item.approver }}</template> · {{ dateLabel(item.date) }}</small>
      </article>
    </template>

    <template v-else-if="tab === 'sayim'">
      <article v-for="item in items" :key="item.id" class="as-card">
        <button type="button" class="as-card__toggle" @click="toggleSayim(item)">
          <span class="as-row">
            <strong>{{ item.title }}</strong>
            <em :class="tone(item.status)">{{ STATUS_TEXT[item.status] || item.status }}</em>
          </span>
          <small>{{ item.starter || '-' }} · {{ dateLabel(item.date) }} · {{ item.teams }} ekip · {{ item.entered }}/{{ item.rows }} satır girildi</small>
          <ChevronDown :size="16" class="as-chev" :class="{ open: openSayim === item.id }" />
        </button>
        <div v-if="openSayim === item.id" class="as-sub">
          <div v-if="sayimLoading === item.id" class="as-state as-state--small"><LoaderCircle class="spin" :size="20" /></div>
          <div v-for="(row, index) in sayimRows[item.id] || []" :key="index" class="as-sub__row">
            <span>{{ row.team }} · {{ row.apparatus }}</span>
            <b :class="{ 'is-bad': row.counted !== null && row.counted !== row.system }">{{ row.counted === null ? '—' : row.counted }} / {{ row.system }}</b>
          </div>
        </div>
      </article>
    </template>

    <template v-else-if="tab === 'raporlar'">
      <h3 class="as-sub-title">Sahada takılı aparatlar ({{ fieldRows.length }})</h3>
      <article v-for="(item, index) in fieldRows" :key="`f${index}`" class="as-card">
        <div class="as-row">
          <strong>{{ item.quantity }} × {{ item.apparatus }}</strong>
          <em :class="item.days >= 30 ? 'is-bad' : 'is-warn'">{{ item.days }} gün</em>
        </div>
        <small>Abone {{ item.subscriber || '-' }}<template v-if="item.meter"> · Sayaç {{ item.meter }}</template></small>
        <small>{{ item.place || '-' }} · {{ item.team }} · {{ dateLabel(item.date) }}</small>
      </article>
      <h3 class="as-sub-title">Dönemsel özet</h3>
      <article v-for="(item, index) in periodRows" :key="`p${index}`" class="as-card">
        <div class="as-row">
          <strong>{{ TYPE_TEXT[item.type] || item.type }} · {{ item.apparatus }}</strong>
          <em class="is-info">{{ item.quantity }} adet</em>
        </div>
        <small>{{ item.records }} kayıt · Hasarlı {{ item.damaged }} · Kayıp {{ item.lost }}</small>
      </article>
      <p v-if="!periodRows.length" class="as-note">Bu aralıkta işlem yok.</p>
    </template>

    <template v-else-if="tab === 'tanimlar'">
      <article v-for="item in items" :key="item.id" class="as-card" :class="{ 'is-cancelled': !item.active }">
        <div class="as-row">
          <strong>{{ item.name }}</strong>
          <em :class="item.active ? 'is-ok' : 'is-bad'">{{ item.active ? 'Aktif' : 'Pasif' }}</em>
        </div>
        <small>Kod {{ item.code }} · Depo limiti {{ item.depot_limit }} · Ekip limiti {{ item.team_limit }}</small>
      </article>
    </template>

    <div v-if="!loading && !error && tab !== 'raporlar' && !items.length" class="as-state as-state--small"><Package :size="24" /><span>Kayıt bulunamadı.</span></div>
    <p v-if="!loading && !error" class="as-note">Düzenleme ve onay işlemleri için web arayüzünü kullanın.</p>
  </section>
</template>

<style scoped>
.as-wrap { display: flex; flex-direction: column; gap: 10px; padding-bottom: 8px; }
.as-head h2 { margin: 4px 0 0; font-size: 18px; color: var(--ds-ink); }
.as-head p { margin: 2px 0 0; font-size: 12px; color: var(--ds-muted); }
.as-range { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.as-range label { display: flex; flex-direction: column; gap: 3px; padding: 8px 12px; border: 1px solid var(--ds-border); border-radius: 16px; background: var(--ds-surface); }
.as-range span { font-size: 10px; font-weight: 700; color: var(--ds-muted); text-transform: uppercase; }
.as-range input { border: 0; outline: 0; background: transparent; font: 600 13px var(--ds-font-main); color: var(--ds-ink); min-height: 24px; }
.as-filters { display: flex; gap: 6px; overflow: auto; padding: 4px; }
.as-filters button { white-space: nowrap; min-height: 44px; border: 0; border-radius: 999px; padding: 9px 14px; background: var(--ds-surface); color: var(--ds-muted); font: 700 12px var(--ds-font-main); }
.as-filters button.active { background: var(--ds-primary); color: #fff; }
.as-search { height: 48px; border: 1px solid var(--ds-border); border-radius: 16px; padding: 0 14px; background: var(--ds-surface); font: 500 14px var(--ds-font-main); color: var(--ds-ink); box-shadow: var(--ds-shadow-tile); outline: 0; }
.as-state { min-height: 160px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 9px; color: var(--ds-muted); text-align: center; }
.as-state--small { min-height: 90px; }
.as-retry { min-height: 44px; padding: 0 18px; border: 0; border-radius: 999px; background: var(--ds-primary); color: #fff; font: 700 13px var(--ds-font-main); }
.as-card { position: relative; display: flex; flex-direction: column; gap: 3px; padding: 14px; border: 1px solid var(--ds-border); border-radius: 20px; background: var(--ds-surface); box-shadow: var(--ds-shadow-bento); color: var(--ds-ink); }
.as-card.is-cancelled { opacity: .55; }
.as-card small { font-size: 11px; color: var(--ds-muted); }
.as-card__toggle { display: flex; flex-direction: column; gap: 3px; width: 100%; padding: 0; border: 0; background: transparent; text-align: left; font-family: var(--ds-font-main); color: inherit; min-height: 44px; }
.as-chev { position: absolute; right: 14px; bottom: 14px; color: var(--ds-muted); transition: transform .2s; }
.as-chev.open { transform: rotate(180deg); }
.as-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.as-row strong { font-size: 13px; min-width: 0; }
.as-row em, .as-sub em { flex: 0 0 auto; font-style: normal; font-size: 10px; font-weight: 800; padding: 4px 8px; border-radius: 999px; background: var(--ds-surface-subtle); color: var(--ds-muted); }
.as-row em.is-ok { background: var(--ds-emerald-soft); color: var(--ds-emerald-ink); }
.as-row em.is-bad { background: var(--ds-danger-soft); color: var(--ds-danger-ink); }
.as-row em.is-warn { background: var(--ds-amber-soft); color: var(--ds-amber-ink); }
.as-row em.is-info { background: var(--ds-blue-soft); color: var(--ds-blue-ink); }
.as-sub { margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--ds-line); display: flex; flex-direction: column; }
.as-sub__row { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; font-size: 12px; }
.as-sub__row b.is-bad { color: var(--ds-danger-ink); }
.as-sub-title { margin: 8px 0 0; font-size: 13px; color: var(--ds-ink); }
.as-note { margin: 4px 0 0; text-align: center; font-size: 11px; color: var(--ds-muted); }
</style>
