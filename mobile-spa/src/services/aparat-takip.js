import { reactive } from 'vue'

export const aparatState = reactive({
  activeTab: 'stok',
  drawerOpen: true,
  tabs: ['stok'],
})

export function setAparatTab(tab) {
  aparatState.activeTab = tab
}

export function closeAparatDrawer() {
  aparatState.drawerOpen = false
}

export function toggleAparatDrawer() {
  aparatState.drawerOpen = !aparatState.drawerOpen
}

async function request(action, options = {}) {
  const method = options.method || 'GET'
  const query = new URLSearchParams({ action })
  for (const [key, value] of Object.entries(options.params || {})) {
    if (value !== undefined && value !== null && value !== '') query.set(key, value)
  }
  const config = {
    method,
    credentials: 'same-origin',
    headers: { Accept: 'application/json' },
  }
  if (method === 'POST') {
    config.headers['X-CSRF-Token'] = options.csrfToken || ''
    config.headers['Content-Type'] = 'application/json'
    config.body = JSON.stringify(options.body || {})
  }
  const response = await fetch(`/api/aparat-takip.php?${query.toString()}`, config)
  const payload = await response.json().catch(() => ({ success: false, message: 'Sunucudan geçersiz yanıt alındı.' }))
  if (!response.ok || !payload.success) throw new Error(payload.message || 'Aparat işlemi gerçekleştirilemedi.')
  return payload
}

export const aparatApi = {
  overview() { return request('overview') },
  move(body, csrfToken) { return request('move', { method: 'POST', body, csrfToken }) },
  section(action, params) { return request(action, { params }) },
}
