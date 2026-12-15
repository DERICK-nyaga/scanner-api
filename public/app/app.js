const { createApp, ref, computed, watch, nextTick, onMounted, onUnmounted } = Vue
const pad = (n) => String(n).padStart(2, '0')
const now = () => { const d = new Date(); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}` }
const uid = () => (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random())

// Web Audio Beep Synthesizer
let audioCtx = null
function playAudioSignal(type) {
  try {
    if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)()
    if (audioCtx.state === 'suspended') audioCtx.resume()
    if (type === 'success') {
      const osc = audioCtx.createOscillator()
      const gain = audioCtx.createGain()
      osc.type = 'sine'
      osc.frequency.setValueAtTime(880, audioCtx.currentTime)
      gain.gain.setValueAtTime(0.15, audioCtx.currentTime)
      gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + 0.15)
      osc.connect(gain)
      gain.connect(audioCtx.destination)
      osc.start()
      osc.stop(audioCtx.currentTime + 0.15)
    } else if (type === 'error') {
      [0, 0.12].forEach((delay) => {
        const osc = audioCtx.createOscillator()
        const gain = audioCtx.createGain()
        osc.type = 'sawtooth'
        osc.frequency.setValueAtTime(220, audioCtx.currentTime + delay)
        gain.gain.setValueAtTime(0.2, audioCtx.currentTime + delay)
        gain.gain.exponentialRampToValueAtTime(0.01, audioCtx.currentTime + delay + 0.1)
        osc.connect(gain)
        gain.connect(audioCtx.destination)
        osc.start(audioCtx.currentTime + delay)
        osc.stop(audioCtx.currentTime + delay + 0.1)
      })
    }
  } catch (e) {}
}

const OUTBOX_KEY = 'scanner-offline-outbox-v1'
const MASTER_KEY = 'scanner-master-list-v4'
const SETTINGS_KEY = 'scanner-settings'
const SYNC_CHANNEL_NAME = 'pickup-hub-live-sync-v1'
const SYNC_STORAGE_KEY = 'pickup-hub-sync-pulse'

let savedMaster = []
try { savedMaster = JSON.parse(localStorage.getItem(MASTER_KEY)) || [] } catch {}

let savedSettings = { disableManual: false }
try { savedSettings = JSON.parse(localStorage.getItem(SETTINGS_KEY)) || { disableManual: false } } catch {}

function getCsrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.content || ''
}

function isStandaloneDisplayMode() {
  return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true
}

function getTelemetryHeaders(extra = {}) {
  const csrf = getCsrfToken()
  return {
    'Accept': 'application/json',
    'X-App-Display-Mode': isStandaloneDisplayMode() ? 'standalone' : 'browser',
    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
    ...extra,
  }
}

/**
 * Ask for camera permission and immediately release the stream.
 * NOTE: some browsers (iOS Safari) need ~300 ms to release the device
 * before a second getUserMedia call succeeds. We add that delay.
 */
async function requestInitialCameraAccess() {
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    throw new Error('Camera API is not supported in this browser or context.')
  }

  let probeStream = null
  try {
    probeStream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: 'environment' },
      audio: false
    })
  } catch (err) {
    if (err && err.name === 'OverconstrainedError') {
      probeStream = await navigator.mediaDevices.getUserMedia({
        video: true,
        audio: false
      })
    } else {
      throw err
    }
  } finally {
    if (probeStream) {
      probeStream.getTracks().forEach(track => track.stop())
    }
    await new Promise((r) => setTimeout(r, 350))
  }
}

async function listVideoDevices() {
  try {
    if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices) return []
    const devices = await navigator.mediaDevices.enumerateDevices()
    return devices
      .filter(d => d.kind === 'videoinput')
      .map((d, idx) => ({
        deviceId: d.deviceId,
        label: d.label || `Camera ${idx + 1}`,
      }))
  } catch (_) {
    return []
  }
}

async function getRearCameraConfig(preferredDeviceId = '') {
  if (preferredDeviceId) {
    return { deviceId: { exact: preferredDeviceId } }
  }

  const videoDevices = await listVideoDevices()
  const rearCamera = videoDevices.find(d =>
    /back|rear|environment|traseira|arrière|rück/i.test(d.label || '')
  )
  if (rearCamera && rearCamera.deviceId) {
    return { deviceId: { exact: rearCamera.deviceId } }
  }

  return { facingMode: 'environment' }
}

function getAdaptiveQrbox(viewfinderWidth, viewfinderHeight, isExpanded = false) {
  const isPortrait = viewfinderHeight > viewfinderWidth
  const widthRatio = isExpanded ? (isPortrait ? 0.92 : 0.9) : (isPortrait ? 0.9 : 0.88)
  const heightRatio = isExpanded ? (isPortrait ? 0.6 : 0.75) : (isPortrait ? 0.55 : 0.72)
  const maxWidth = isExpanded ? 960 : (isPortrait ? 520 : 820)
  const maxHeight = isExpanded ? 520 : (isPortrait ? 340 : 380)

  const width = Math.min(Math.floor(viewfinderWidth * widthRatio), maxWidth)
  const height = Math.min(Math.floor(viewfinderHeight * heightRatio), maxHeight)

  return {
    width: Math.max(width, 240),
    height: Math.max(height, 160),
  }
}

createApp({
  setup() {
    const rows = ref([])
    const masterList = ref(savedMaster)
    const settings = ref(savedSettings)
    const canSelectStation = ref(['admin', 'superadmin'].includes(String(window.LaravelUser?.role || '').toLowerCase()))
    window.userAssignedStationId = canSelectStation.value ? null : window.LaravelUser?.station_id || null
    const initialStationId = window.LaravelUser?.station_id || localStorage.getItem('active_station_id') || ''
    const currentStationId = ref(String(initialStationId || ''))
    const stationsList = ref([])
    const selectedStationName = computed(() => {
      const selected = stationsList.value.find(station => String(station.id) === String(currentStationId.value))
      return selected?.name || selected?.unique_identifier || ''
    })
    const mode = ref(null)
    const isFullscreenScan = ref(false)
    const scannerSectionRef = ref(null)
    const supportsTorch = ref(false)
    const isTorchOn = ref(false)
    const availableCameras = ref([])
    const selectedCameraId = ref('')
    const scanFlashType = ref('')
    const typed = ref('')
    const lastScan = ref('')
    const sessionCount = ref(0)
    const statusMsg = ref({ text: '', type: '' })
    const masterInputText = ref('')
    const isOnline = ref(navigator.onLine)
    const isSyncing = ref(false)
    const dashboardUrl = window.dashboardUrl || '/dashboard'
    let scanner = null
    let activeVideoTrack = null
    let flashTimeout = null
    let lastCode = '', lastTime = 0
    let pollInterval = null
    let startingCamera = false
    let isSyncingDetails = false
    let syncChannel = null

    let barcodeBuffer = ''
    let barcodeTimeout = null

    function triggerScanFlash(type) {
      scanFlashType.value = type
      if (flashTimeout) clearTimeout(flashTimeout)
      flashTimeout = setTimeout(() => {
        scanFlashType.value = ''
      }, 450)
    }

    function broadcastSyncEvent(type, payload = {}) {
      try {
        const message = { type, payload, ts: Date.now() }
        if (syncChannel) {
          syncChannel.postMessage(message)
        }
        localStorage.setItem(SYNC_STORAGE_KEY, JSON.stringify(message))
      } catch (_) {}
    }

    async function notifyPwaInstall(extra = {}) {
      const standalone = isStandaloneDisplayMode()
      try {
        await fetch('/api/telemetry/pwa-installed', {
          method: 'POST',
          headers: getTelemetryHeaders({
            'Content-Type': 'application/json',
            'X-App-Display-Mode': 'standalone',
          }),
          body: JSON.stringify({
            platform: navigator.platform || '',
            display_mode: standalone ? 'standalone' : 'browser',
            ...extra,
          }),
        })
      } catch (_) {}
    }

    async function recordStationSwitchTelemetry(stationId) {
      if (!navigator.onLine || !stationId) return
      const assignedId = window.userAssignedStationId || null
      const isDifferent = assignedId && String(stationId) !== String(assignedId)

      try {
        await fetch('/api/station/switch', {
          method: 'POST',
          headers: getTelemetryHeaders({ 'Content-Type': 'application/json' }),
          body: JSON.stringify({
            station_id: Number(stationId) || stationId,
            event_type: isDifferent ? 'different_station_selected' : 'station_switched',
            action_summary: isDifferent
              ? 'Selected station different from assigned station'
              : 'Switched active station',
          }),
        })
      } catch (_) {}
    }

    function resetTorchState() {
      supportsTorch.value = false
      isTorchOn.value = false
      activeVideoTrack = null
    }

    function detectTorchSupport() {
      resetTorchState()

      try {
        const readerEl = document.getElementById('reader')
        const videoEl = readerEl?.querySelector('video')
        const stream = videoEl?.srcObject
        const track = stream && typeof stream.getVideoTracks === 'function'
          ? stream.getVideoTracks()[0] || null
          : null

        if (!track || typeof track.getCapabilities !== 'function') return

        const caps = track.getCapabilities()
        if (caps && caps.torch) {
          activeVideoTrack = track
          supportsTorch.value = true
        }
      } catch (_) {}
    }

    async function setTorchState(enabled) {
      const targetState = Boolean(enabled)
      if (!activeVideoTrack || !supportsTorch.value || typeof activeVideoTrack.applyConstraints !== 'function') {
        return false
      }
      try {
        await activeVideoTrack.applyConstraints({
          advanced: [{ torch: targetState }]
        })
        isTorchOn.value = targetState
        return true
      } catch (e) {
        if (!targetState) {
          isTorchOn.value = false
        }
        setStatus('Unable to toggle camera flashlight on this device.', 'error')
        return false
      }
    }

    async function toggleTorch() {
      if (!supportsTorch.value || !activeVideoTrack) return
      await setTorchState(!isTorchOn.value)
    }

    async function refreshCameraDevices() {
      const devices = await listVideoDevices()
      availableCameras.value = devices
      if (devices.length > 0) {
        const currentExists = devices.some(d => d.deviceId === selectedCameraId.value)
        if (!currentExists) {
          const rear = devices.find(d => /back|rear|environment|traseira|arrière|rück/i.test(d.label || ''))
          selectedCameraId.value = (rear || devices[0]).deviceId
        }
      }
    }

    async function switchCameraSource(newDeviceId) {
      selectedCameraId.value = newDeviceId
      if (mode.value === 'camera') {
        await restartCameraForViewport()
      }
    }

    async function restartCameraForViewport() {
      if (mode.value !== 'camera') return
      await stopCamera()
      await nextTick()
      await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 120)))
      await startCamera()
    }

    function handleFullscreenChange() {
      const fsEl = document.fullscreenElement || document.webkitFullscreenElement
      if (!fsEl && isFullscreenScan.value) {
        isFullscreenScan.value = false
        restartCameraForViewport()
      }
    }

    function handleKeyDown(e) {
      if (e.key === 'Escape' && isFullscreenScan.value) {
        exitFullscreenScan()
      }
    }

    async function enterFullscreenScan() {
      isFullscreenScan.value = true
      const el = scannerSectionRef.value
      try {
        if (el && el.requestFullscreen) {
          await el.requestFullscreen()
        } else if (el && el.webkitRequestFullscreen) {
          el.webkitRequestFullscreen()
        }
      } catch (_) {}
      await restartCameraForViewport()
    }

    async function exitFullscreenScan() {
      isFullscreenScan.value = false
      try {
        if (document.fullscreenElement && document.exitFullscreen) {
          await document.exitFullscreen()
        } else if (document.webkitFullscreenElement && document.webkitExitFullscreen) {
          document.webkitExitFullscreen()
        }
      } catch (_) {}
      await restartCameraForViewport()
    }

    async function toggleFullscreenScan() {
      if (isFullscreenScan.value) {
        await exitFullscreenScan()
      } else {
        await enterFullscreenScan()
      }
    }

    window.addEventListener('appinstalled', () => {
      notifyPwaInstall({ event: 'appinstalled' })
    })

    window.addEventListener('online', () => {
      isOnline.value = true
      setStatus('Connection re-established. Syncing station manifest and offline queue...', 'success')
      syncStationState({ forceDetails: true })
      if (isStandaloneDisplayMode()) {
        notifyPwaInstall({ event: 'online_standalone' })
      }
    })
    window.addEventListener('offline', () => {
      isOnline.value = false
      setStatus('Network offline. Scans will be saved locally and synced when online.', 'error')
    })

    function handleGlobalBarcodeScan(e) {
      if (mode.value === 'camera' || ['INPUT', 'TEXTAREA'].includes(document.activeElement.tagName)) {
        return
      }
      if (e.key === 'Enter') {
        const codeToProcess = barcodeBuffer.trim()
        if (codeToProcess) {
          const success = addRow(codeToProcess, 'scanned')
          if (success) {
            sessionCount.value++
            lastScan.value = codeToProcess
            navigator.vibrate && navigator.vibrate(60)
          }
        }
        barcodeBuffer = ''
        clearTimeout(barcodeTimeout)
        return
      }
      if (e.key.length === 1) {
        barcodeBuffer += e.key
        clearTimeout(barcodeTimeout)
        barcodeTimeout = setTimeout(() => { barcodeBuffer = '' }, 120)
      }
    }

    async function fetchStations() {
      try {
        const contextResponse = await fetch('/api/user-context', { headers: getTelemetryHeaders() })
        if (contextResponse.ok) {
          const context = await contextResponse.json()
          const role = String(context.role || '').toLowerCase()
          canSelectStation.value = ['admin', 'superadmin'].includes(role)
          window.userAssignedStationId = canSelectStation.value ? null : (context.station_id || null)
          if (window.userAssignedStationId) {
            currentStationId.value = String(window.userAssignedStationId)
            localStorage.setItem('active_station_id', currentStationId.value)
          } else if (!currentStationId.value && context.station_id) {
            currentStationId.value = String(context.station_id)
            localStorage.setItem('active_station_id', currentStationId.value)
          }
        }
        const res = await fetch('/api/admin/stations', { headers: getTelemetryHeaders() })
        if (res.ok) {
          const data = await res.json()
          stationsList.value = data
          window.activeStationId = currentStationId.value || window.userAssignedStationId || null
          if (currentStationId.value) {
            const exists = data.some(s => String(s.id) === String(currentStationId.value))
            if (exists) {
              await loadStationDetails(currentStationId.value)
              await fetchServerScans()
              await flushOutbox()
            } else {
              currentStationId.value = ''
            }
          }
        }
      } catch (e) {
        console.error('Could not load stations from API', e)
      }
    }

    function clearStationOutbox() {
      try {
        const outbox = getOutbox()
        const filtered = outbox.filter(item => String(item.station_id) !== String(currentStationId.value))
        saveOutbox(filtered)
      } catch {}
    }

    async function fetchServerScans() {
      if (!currentStationId.value) return
      try {
        const res = await fetch(`/api/scans?station_id=${currentStationId.value}`, { headers: getTelemetryHeaders() })
        if (res.ok) {
          const data = await res.json()
          const scanItems = Array.isArray(data) ? data : (data.data || [])
          if (scanItems.length === 0) {
            rows.value = []
            clearStationOutbox()
          } else {
            const serverRowsMap = new Map()
            scanItems.forEach(item => {
              const code = String(item.code || item.tracking_number || '').trim().toUpperCase()
              if (code) {
                serverRowsMap.set(code, {
                  id: item.client_id || item.id || uid(),
                  code: code,
                  hub: item.hub || 'KE-3PL-Flexcom',
                  aging: item.aging || 0,
                  arrival_date: item.arrival_date,
                  ts: item.scanned_at || item.created_at || now(),
                  method: item.method || 'scanned',
                  matchStatus: item.match_status || 'matched',
                  note: item.note || ''
                })
              }
            })
            rows.value = Array.from(serverRowsMap.values())
          }
        }
      } catch (e) {
        console.error('Failed to sync station scans from server', e)
      }
    }

    function getOutbox() {
      try { return JSON.parse(localStorage.getItem(OUTBOX_KEY)) || [] } catch { return [] }
    }
    function saveOutbox(queue) {
      try { localStorage.setItem(OUTBOX_KEY, JSON.stringify(queue)) } catch {}
    }

    async function syncToServer(payloadRows) {
      if (!currentStationId.value) return
      const outbox = getOutbox()
      payloadRows.forEach(r => {
        if (!outbox.some(item => item.id === r.id)) {
          outbox.push({ station_id: currentStationId.value, ...r, synced: false })
        }
      })
      saveOutbox(outbox)
      broadcastSyncEvent('scans_updated', { stationId: currentStationId.value })
      if (!navigator.onLine) return
      await flushOutbox()
    }

    async function flushOutbox() {
      if (!navigator.onLine || isSyncing.value) return
      const outbox = getOutbox()
      const pending = outbox.filter(item => !item.synced && String(item.station_id) === String(currentStationId.value))
      if (pending.length === 0) return
      isSyncing.value = true
      try {
        const res = await fetch('/api/scans/bulk', {
          method: 'POST',
          headers: getTelemetryHeaders({ 'Content-Type': 'application/json' }),
          body: JSON.stringify({
            station_id: currentStationId.value,
            scans: pending.map(r => ({
              client_id: r.id,
              code: r.code,
              scanned_at: r.ts,
              method: r.method,
              note: r.note
            }))
          })
        })
        if (res.ok) {
          const remaining = getOutbox().map(item => {
            if (pending.some(p => p.id === item.id)) {
              return { ...item, synced: true }
            }
            return item
          }).filter(item => !item.synced)
          saveOutbox(remaining)
          await fetchServerScans()
          broadcastSyncEvent('scans_updated', { stationId: currentStationId.value })
        }
      } catch (e) {
        console.error('Outbox flush failed', e)
      } finally {
        isSyncing.value = false
      }
    }

    async function syncStationState({ forceDetails = false } = {}) {
      if (!currentStationId.value || !navigator.onLine) return

      if (!isSyncingDetails && (forceDetails || !document.hidden)) {
        isSyncingDetails = true
        try {
          await loadStationDetails(currentStationId.value)
        } finally {
          isSyncingDetails = false
        }
      }

      await fetchServerScans()
      await flushOutbox()
    }

    function handleVisibilityOrFocusSync() {
      if (document.visibilityState === 'visible' && currentStationId.value) {
        syncStationState({ forceDetails: true })
      }
    }

    function handleCrossTabMessage(event) {
      const msg = event?.data
      if (!msg || !msg.type) return

      const targetStationId = msg.payload?.stationId
      const matchesCurrent =
        !targetStationId ||
        targetStationId === 'all' ||
        String(targetStationId) === String(currentStationId.value)

      if (!matchesCurrent) return

      if (
        msg.type === 'master_list_updated' ||
        msg.type === 'master_list_cleared' ||
        msg.type === 'station_settings_updated'
      ) {
        syncStationState({ forceDetails: true })
      } else if (msg.type === 'scans_updated') {
        fetchServerScans()
      }
    }

    function handleStorageSync(event) {
      if (event.key !== SYNC_STORAGE_KEY || !event.newValue) return
      try {
        const parsed = JSON.parse(event.newValue)
        handleCrossTabMessage({ data: parsed })
      } catch (_) {}
    }

    onMounted(() => {
      if (isStandaloneDisplayMode()) {
        notifyPwaInstall({ event: 'standalone_launch' })
      }
      if (typeof BroadcastChannel !== 'undefined') {
        syncChannel = new BroadcastChannel(SYNC_CHANNEL_NAME)
        syncChannel.addEventListener('message', handleCrossTabMessage)
      }
      window.addEventListener('storage', handleStorageSync)
      document.addEventListener('visibilitychange', handleVisibilityOrFocusSync)
      window.addEventListener('focus', handleVisibilityOrFocusSync)

      fetchStations()
      window.addEventListener('keydown', handleGlobalBarcodeScan)
      window.addEventListener('keydown', handleKeyDown)
      document.addEventListener('fullscreenchange', handleFullscreenChange)
      document.addEventListener('webkitfullscreenchange', handleFullscreenChange)
      pollInterval = setInterval(() => {
        if (!document.hidden && currentStationId.value) {
          syncStationState({ forceDetails: true })
        }
      }, 5000)
    })

    onUnmounted(() => {
      if (pollInterval) clearInterval(pollInterval)
      if (flashTimeout) clearTimeout(flashTimeout)
      if (syncChannel) {
        syncChannel.removeEventListener('message', handleCrossTabMessage)
        syncChannel.close()
        syncChannel = null
      }
      window.removeEventListener('storage', handleStorageSync)
      document.removeEventListener('visibilitychange', handleVisibilityOrFocusSync)
      window.removeEventListener('focus', handleVisibilityOrFocusSync)
      window.removeEventListener('keydown', handleGlobalBarcodeScan)
      window.removeEventListener('keydown', handleKeyDown)
      document.removeEventListener('fullscreenchange', handleFullscreenChange)
      document.removeEventListener('webkitfullscreenchange', handleFullscreenChange)
      stopCamera()
    })

    async function loadStationDetails(id) {
      try {
        const res = await fetch(`/api/admin/stations/${id}/details`, { headers: getTelemetryHeaders() })
        if (res.ok) {
          const data = await res.json()
          const freshMaster = (data.master_list || []).map(m => {
            const initialAging = Number(m.aging || 0)
            return { ...m, arrival_date: m.arrival_date || new Date(Date.now() - initialAging * 86400000).toISOString() }
          })
          masterList.value = freshMaster
          try { localStorage.setItem(MASTER_KEY, JSON.stringify(freshMaster)) } catch {}
          if (data.station && typeof data.station.disable_manual !== 'undefined') {
            settings.value.disableManual = Boolean(data.station.disable_manual)
          }
        }
      } catch (e) {
        console.error('Failed to load station details', e)
      }
    }

    async function switchStation(id) {
      if (!id) return
      if (window.userAssignedStationId && String(id) !== String(window.userAssignedStationId)) {
        currentStationId.value = String(window.userAssignedStationId)
        localStorage.setItem('active_station_id', currentStationId.value)
        setStatus('Your account is assigned to one station only.', 'error')
        return
      }
      currentStationId.value = id
      localStorage.setItem('active_station_id', id)
      window.activeStationId = String(id)
      rows.value = []
      masterList.value = []
      try { localStorage.removeItem(MASTER_KEY) } catch {}

      await recordStationSwitchTelemetry(id)
      await loadStationDetails(id)
      await fetchServerScans()
      await flushOutbox()
      setStatus('Switched to station context successfully.', 'success')
    }

    watch(masterList, () => {
      try { localStorage.setItem(MASTER_KEY, JSON.stringify(masterList.value)) } catch {}
    }, { deep: true })

    watch(settings, () => {
      try { localStorage.setItem(SETTINGS_KEY, JSON.stringify(settings.value)) } catch {}
    }, { deep: true })

    function setStatus(text, type = 'error') {
      statusMsg.value = { text, type }
    }

    const scannedCodesMap = computed(() => {
      const map = {}
      rows.value.forEach(r => {
        const c = String(r.code || '').trim().toUpperCase()
        if (c) map[c] = (map[c] || 0) + 1
      })
      getOutbox().forEach(r => {
        if (String(r.station_id) === String(currentStationId.value)) {
          const c = String(r.code || '').trim().toUpperCase()
          if (c) map[c] = (map[c] || 0) + 1
        }
      })
      return map
    })

    const missingItems = computed(() => {
      const scanned = scannedCodesMap.value
      return masterList.value.filter(item => {
        const code = String(item.tracking_number || item).trim().toUpperCase()
        return !scanned[code]
      })
    })

    function computeLiveAging(arrivalDateStr, baseAging = 0) {
      if (!arrivalDateStr) return Number(baseAging)
      const start = new Date(arrivalDateStr)
      const nowTime = new Date()
      const diffDays = Math.floor((nowTime - start) / (1000 * 60 * 60 * 24))
      return Math.max(0, Number(baseAging) + Math.max(0, diffDays))
    }

    const unifiedRows = computed(() => {
      const localPending = getOutbox().filter(item => String(item.station_id) === String(currentStationId.value))
      const combinedMap = new Map()
      rows.value.forEach(r => combinedMap.set(r.code, r))
      localPending.forEach(r => combinedMap.set(r.code, { ...r, matchStatus: 'untracked' }))

      const list = Array.from(combinedMap.values()).map(r => {
        const cleanCode = String(r.code || '').trim().toUpperCase()
        let matchStatus = r.matchStatus || 'untracked'
        let matchedMasterItem = null
        if (masterList.value.length > 0) {
          matchedMasterItem = masterList.value.find(m => {
            const mCode = String(m.tracking_number || m).trim().toUpperCase()
            return mCode === cleanCode
          })
          if (matchedMasterItem && matchStatus === 'untracked') {
            matchStatus = 'matched'
          } else if (!matchedMasterItem && matchStatus === 'untracked') {
            matchStatus = 'unexpected'
          }
        }
        const arrivalAnchor = matchedMasterItem?.arrival_date || r.arrival_date || new Date().toISOString()
        const baseCsvAging = matchedMasterItem?.aging ?? r.aging ?? 0
        const liveAging = computeLiveAging(arrivalAnchor, baseCsvAging)
        const hubValue = matchedMasterItem?.hub || r.hub || 'KE-3PL-Flexcom'
        let expiryStatus = 'normal'
        if (liveAging >= 8 && liveAging <= 9) expiryStatus = 'urgent-red'
        else if (liveAging >= 10) expiryStatus = 'expired-return'
        return { ...r, hub: hubValue, aging: liveAging, source: 'physical', matchStatus, expiryStatus }
      })

      if (masterList.value.length > 0) {
        missingItems.value.forEach(m => {
          const mCode = m.tracking_number || m
          const mHub = m.hub || 'KE-3PL-Flexcom'
          const liveAging = computeLiveAging(m.arrival_date, m.aging || 0)
          let expiryStatus = 'normal'
          if (liveAging >= 8 && liveAging <= 9) expiryStatus = 'urgent-red'
          else if (liveAging >= 10) expiryStatus = 'expired-return'
          list.push({
            id: 'sys-' + mCode,
            code: mCode,
            hub: mHub,
            aging: liveAging,
            ts: '-',
            method: 'system',
            note: 'Awaiting physical scan',
            source: 'system-only',
            matchStatus: 'missing',
            expiryStatus
          })
        })
      }
      return list
    })

    function addRow(code, method) {
      if (!currentStationId.value) {
        setStatus('Please select a station from the top dropdown first!', 'error')
        playAudioSignal('error')
        triggerScanFlash('error')
        return false
      }
      const trimmed = code.trim()
      if (!trimmed) {
        setStatus('Please enter a valid tracking code.', 'error')
        playAudioSignal('error')
        triggerScanFlash('error')
        return false
      }
      if (scannedCodesMap.value[trimmed.toUpperCase()]) {
        setStatus(`Error: Item "${trimmed}" has already been scanned!`, 'error')
        playAudioSignal('error')
        triggerScanFlash('error')
        return false
      }
      const matchedMaster = masterList.value.find(m => String(m.tracking_number || m).trim().toUpperCase() === trimmed.toUpperCase())
      const csvAging = matchedMaster?.aging ?? 0
      const arrivalAnchor = matchedMaster?.arrival_date || new Date(Date.now() - csvAging * 86400000).toISOString()
      const newRow = {
        id: uid(),
        code: trimmed,
        hub: matchedMaster?.hub || 'KE-3PL-Flexcom',
        aging: csvAging,
        arrival_date: arrivalAnchor,
        ts: now(),
        method,
        matchStatus: matchedMaster ? 'matched' : 'unexpected',
        note: ''
      }
      syncToServer([newRow])
      setStatus(`Saved & Verified: ${trimmed}`, 'success')
      playAudioSignal('success')
      triggerScanFlash('success')
      return true
    }

    async function openMode(m) {
      if (!currentStationId.value) {
        setStatus('Please select a station before scanning.', 'error')
        playAudioSignal('error')
        return
      }
      if (m === 'keyboard' && settings.value.disableManual) {
        setStatus('Manual typing has been disabled by administrator.', 'error')
        playAudioSignal('error')
        return
      }
      if (mode.value === m) return closeMode()
      await stopCamera()
      statusMsg.value = { text: '', type: '' }
      mode.value = m
      if (m === 'camera') {
        await nextTick()
        await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 80)))
        await startCamera()
      }
    }

    async function closeMode() {
      if (isFullscreenScan.value) {
        await exitFullscreenScan()
      }
      await stopCamera()
      mode.value = null
      statusMsg.value = { text: '', type: '' }
    }

    function saveTyped() {
      if (settings.value.disableManual) {
        setStatus('Manual typing is currently disabled.', 'error')
        playAudioSignal('error')
        return
      }
      const rawInput = typed.value.trim()
      if (!rawInput) { playAudioSignal('error'); return }
      const codes = rawInput.split(/[\n,\s]+/).map(c => c.trim()).filter(c => c.length > 0)
      if (codes.length === 0) {
        setStatus('Please enter valid tracking codes.', 'error')
        playAudioSignal('error')
        return
      }
      if (!currentStationId.value) {
        setStatus('Please select a station from the top dropdown first!', 'error')
        playAudioSignal('error')
        return
      }
      let addedCount = 0
      let duplicateCount = 0
      const newRowsBatch = []
      codes.forEach(code => {
        const trimmed = code.toUpperCase()
        if (scannedCodesMap.value[trimmed] || newRowsBatch.some(r => r.code === trimmed)) {
          duplicateCount++
          return
        }
        const matchedMaster = masterList.value.find(m => String(m.tracking_number || m).trim().toUpperCase() === trimmed)
        const csvAging = matchedMaster?.aging ?? 0
        const arrivalAnchor = matchedMaster?.arrival_date || new Date(Date.now() - csvAging * 86400000).toISOString()
        newRowsBatch.push({
          id: uid(),
          code: trimmed,
          hub: matchedMaster?.hub || 'KE-3PL-Flexcom',
          aging: csvAging,
          arrival_date: arrivalAnchor,
          ts: now(),
          method: 'typed',
          matchStatus: matchedMaster ? 'matched' : 'unexpected',
          note: ''
        })
        addedCount++
      })
      if (addedCount > 0) {
        syncToServer(newRowsBatch)
        setStatus(`Successfully logged ${addedCount} item(s)${duplicateCount > 0 ? ` (${duplicateCount} duplicate(s) skipped)` : ''}.`, 'success')
        playAudioSignal('success')
        typed.value = ''
      } else {
        setStatus('All entered items were already scanned or duplicated.', 'error')
        playAudioSignal('error')
      }
    }

    function loadMasterListFromText() {
      if (!currentStationId.value) {
        setStatus('Please select a station first.', 'error')
        return
      }
      const lines = masterInputText.value.split('\n').map(l => l.trim()).filter(l => l.length > 0)
      masterList.value = lines.map(line => {
        const parts = line.split(',')
        const trNum = parts[0]?.trim() || line
        const hubVal = parts[1]?.trim() || 'KE-3PL-Flexcom'
        const agingVal = Number(parts[2]?.trim() || 0)
        const arrivalIso = new Date(Date.now() - agingVal * 86400000).toISOString()
        return { tracking_number: trNum, hub: hubVal, aging: agingVal, arrival_date: arrivalIso }
      })
      masterInputText.value = ''
      broadcastSyncEvent('master_list_updated', { stationId: currentStationId.value })
      setStatus(`Master list loaded with ${masterList.value.length} items.`, 'success')
      playAudioSignal('success')
    }

    function clearMasterList() {
      if (confirm('Are you sure you want to clear the system master list?')) {
        masterList.value = []
        broadcastSyncEvent('master_list_cleared', { stationId: currentStationId.value })
        setStatus('Master list cleared.', 'success')
      }
    }

    async function startCamera() {
      if (!window.Html5Qrcode) {
        setStatus('Scanner library missing or blocked. Check CSP / network access to unpkg.com.', 'error')
        return
      }
      if (startingCamera) return
      startingCamera = true
      sessionCount.value = 0
      resetTorchState()

      const readerEl = document.getElementById('reader')
      if (!readerEl) {
        startingCamera = false
        setStatus('Camera viewport element (#reader) not found in DOM. Try again.', 'error')
        return
      }

      try {
        const instance = new Html5Qrcode('reader')
        scanner = instance
        const qrConfig = {
          fps: 12,
          qrbox: (viewfinderWidth, viewfinderHeight) => getAdaptiveQrbox(viewfinderWidth, viewfinderHeight, isFullscreenScan.value),
          useBarCodeDetectorIfSupported: true,
        }

        await requestInitialCameraAccess()
        await refreshCameraDevices()

        const attempts = [
          await getRearCameraConfig(selectedCameraId.value),
          { facingMode: 'environment' },
          { facingMode: 'user' },
          {},
        ]

        let lastErr = null
        let started = false
        for (const constraint of attempts) {
          try {
            await instance.start(constraint, qrConfig, onDecoded, () => {})
            started = true
            break
          } catch (err) {
            lastErr = err
            console.warn('Camera start attempt failed for', constraint, err)
            try { await instance.stop(); instance.clear() } catch (_) {}
          }
        }

        if (!started) {
          scanner = null
          resetTorchState()
          const msg = lastErr?.message || String(lastErr || 'Unknown camera error')
          if (/NotAllowedError|Permission/i.test(msg)) {
            setStatus('Camera permission denied (NotAllowedError). Allow camera access in your browser/OS settings and retry.', 'error')
          } else if (/NotFoundError|DevicesNotFound/i.test(msg)) {
            setStatus('No camera device found on this machine.', 'error')
          } else if (/NotReadableError|TrackStartError/i.test(msg)) {
            setStatus('Camera is busy (another app or tab is using it). Close other camera apps and retry.', 'error')
          } else {
            setStatus('Camera error: ' + msg, 'error')
          }
        } else {
          await refreshCameraDevices()
          await nextTick()
          setTimeout(detectTorchSupport, 150)
        }
      } catch (e) {
        scanner = null
        resetTorchState()
        setStatus('Camera error: ' + (e.message || e), 'error')
      } finally {
        startingCamera = false
      }
    }

    function onDecoded(text) {
      const t = Date.now()
      if (text === lastCode && t - lastTime < 2500) return
      lastCode = text
      lastTime = t
      const success = addRow(text, 'scanned')
      if (success) {
        lastScan.value = text
        sessionCount.value++
        navigator.vibrate && navigator.vibrate(60)
      }
    }

    async function stopCamera() {
      if (activeVideoTrack && isTorchOn.value) {
        try {
          await activeVideoTrack.applyConstraints({ advanced: [{ torch: false }] })
        } catch (_) {}
      }
      resetTorchState()

      if (!scanner) return
      const instance = scanner
      scanner = null
      try {
        await instance.stop()
      } catch (_) {}
      try {
        instance.clear()
      } catch (_) {}
      await new Promise((r) => setTimeout(r, 150))
    }

    return {
      currentStationId, stationsList, switchStation, canSelectStation, selectedStationName,
      rows, masterList, settings, unifiedRows, missingItems,
      mode, openMode, closeMode, isFullscreenScan, scannerSectionRef, toggleFullscreenScan,
      supportsTorch, isTorchOn, setTorchState, toggleTorch,
      availableCameras, selectedCameraId, switchCameraSource, scanFlashType,
      typed, saveTyped,
      lastScan, sessionCount, statusMsg,
      masterInputText, loadMasterListFromText, clearMasterList,
      isOnline, isSyncing, dashboardUrl
    }
  },
  template: `
    <div class="min-h-screen bg-slate-100/80 text-slate-900 font-sans antialiased pb-16 selection:bg-teal-500 selection:text-white">
      <header class="sticky top-0 z-30 bg-gradient-to-r from-slate-900 via-teal-900 to-teal-800 text-white shadow-lg border-b border-white/10 backdrop-blur-md">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 py-3.5 flex flex-col md:flex-row justify-between items-center gap-3">
          <div class="flex items-center gap-3 w-full md:w-auto justify-between md:justify-start">
            <div class="flex items-center gap-2.5">
              <a :href="dashboardUrl" class="group flex items-center gap-2.5 focus:outline-none" title="Return to Dashboard">
                <div class="w-9 h-9 rounded-xl bg-teal-500/20 border border-teal-400/30 flex items-center justify-center shadow-inner group-hover:bg-teal-500/30 transition">
                  <svg class="w-5 h-5 text-teal-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                  </svg>
                </div>
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-lg bg-hub-600 flex items-center justify-center text-white font-bold text-lg shadow-sm">
                        <i class="fa-solid fa-boxes-packing"></i>
                    </div>
                    <div>
                        <a :href="dashboardUrl" class="group block focus:outline-none" title="Return to Dashboard">
                            <h1 class="text-base sm:text-lg font-bold tracking-tight leading-none group-hover:text-hub-300 transition">Station Portal</h1>
                            <span class="text-[11px] text-slate-400">Dispatch & Master Manifest Engine</span>
                        </a>
                    </div>
                </div>
              </a>
            </div>

            <div class="flex items-center gap-2 px-2.5 py-1 rounded-full bg-white/10 border border-white/10 text-xs font-medium">
              <span class="relative flex h-2 w-2">
                <span v-if="isOnline" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span :class="isOnline ? 'bg-emerald-400' : 'bg-amber-400'" class="relative inline-flex rounded-full h-2 w-2"></span>
              </span>
              <span class="text-slate-100">{{ isOnline ? (isSyncing ? 'Syncing...' : 'Online') : 'Offline' }}</span>
            </div>
          </div>

          <div class="flex items-center gap-2.5 w-full md:w-auto">
            <a :href="dashboardUrl" class="inline-flex items-center gap-1.5 bg-white/10 hover:bg-white/20 text-white border border-white/10 px-3.5 py-2 rounded-xl text-xs font-semibold transition">
              <svg class="w-4 h-4 text-teal-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
              </svg>
              Dashboard
            </a>

            <div v-if="!canSelectStation" class="flex-1 md:flex-none min-w-48 rounded-xl border border-teal-400/30 bg-slate-950/50 px-3.5 py-2 text-sm font-semibold text-white" aria-label="Assigned station">
              {{ selectedStationName || 'Loading assigned station...' }}
            </div>
            <div v-else class="relative flex-1 md:flex-none">
              <select v-model="currentStationId" @change="switchStation(currentStationId)" class="w-full md:w-72 appearance-none bg-slate-950/50 hover:bg-slate-950/70 text-white border border-teal-400/30 rounded-xl pl-3.5 pr-9 py-2 text-sm font-medium focus:outline-none focus:ring-2 focus:ring-teal-400 transition cursor-pointer shadow-inner">
                <option value="" disabled class="bg-slate-900 text-slate-400">Select Active Station...</option>
                <option v-for="s in stationsList" :value="s.id" :key="s.id" class="bg-slate-900 text-white">
                  {{ s.unique_identifier }}
                </option>
              </select>
              <svg class="w-4 h-4 text-teal-300 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
              </svg>
            </div>
          </div>

          <div class="flex items-center gap-2.5 w-full md:w-auto justify-end flex-wrap">
            <div class="flex items-center gap-1.5 bg-white/10 border border-white/10 px-3 py-1.5 rounded-xl text-xs font-semibold">
              <span class="text-teal-200">Scanned</span>
              <span class="bg-teal-500 text-slate-950 font-extrabold px-2 py-0.5 rounded-md">{{ unifiedRows.filter(r => r.source === 'physical').length }}</span>
            </div>
            <div v-if="masterList.length" class="flex items-center gap-1.5 bg-white/10 border border-white/10 px-3 py-1.5 rounded-xl text-xs font-semibold">
              <span class="text-slate-300">Expected</span>
              <span class="bg-white/20 text-white font-bold px-2 py-0.5 rounded-md">{{ masterList.length }}</span>
            </div>
          </div>
        </div>
      </header>

      <main class="max-w-6xl mx-auto px-4 sm:px-6 mt-6 space-y-6">
        <div class="grid grid-cols-2 gap-4">
          <button @click="openMode('camera')" :class="mode === 'camera'
            ? 'border-teal-500 bg-gradient-to-br from-teal-50 to-white ring-4 ring-teal-500/15 shadow-md'
            : 'border-slate-200/90 bg-white hover:border-teal-400 hover:shadow-md'"
            class="group relative flex items-center justify-center gap-3.5 p-4 sm:p-5 border rounded-2xl shadow-sm transition-all duration-200 cursor-pointer">
            <div :class="mode === 'camera' ? 'bg-teal-600 text-white shadow-teal-600/30 shadow-md' : 'bg-teal-50 text-teal-700 group-hover:bg-teal-600 group-hover:text-white'" class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
              </svg>
            </div>
            <div class="text-left">
              <span class="block text-sm font-bold text-slate-800">Barcode Scanner</span>
              <span class="block text-xs text-slate-500">{{ mode === 'camera' ? 'Active & Scanning' : 'Launch wide camera' }}</span>
            </div>
          </button>

          <button @click="openMode('keyboard')" :class="[
            mode === 'keyboard'
              ? 'border-teal-500 bg-gradient-to-br from-teal-50 to-white ring-4 ring-teal-500/15 shadow-md'
              : 'border-slate-200/90 bg-white hover:border-teal-400 hover:shadow-md',
            settings.disableManual ? 'opacity-45 cursor-not-allowed bg-slate-100 hover:border-slate-200 hover:shadow-sm' : ''
          ]" class="group relative flex items-center justify-center gap-3.5 p-4 sm:p-5 border rounded-2xl shadow-sm transition-all duration-200 cursor-pointer">
            <div :class="mode === 'keyboard' ? 'bg-teal-600 text-white shadow-teal-600/30 shadow-md' : 'bg-slate-100 text-slate-700 group-hover:bg-teal-600 group-hover:text-white'" class="w-11 h-11 rounded-xl flex items-center justify-center transition-colors">
              <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
              </svg>
            </div>
            <div class="text-left">
              <span class="block text-sm font-bold text-slate-800">Manual Entry</span>
              <span class="block text-xs text-slate-500">{{ settings.disableManual ? 'Locked by admin' : 'Batch type or paste IDs' }}</span>
            </div>
          </button>
        </div>

        <div v-if="statusMsg.text" :class="statusMsg.type === 'error'
          ? 'bg-rose-50 text-rose-900 border-rose-200/80 shadow-rose-500/5'
          : 'bg-emerald-50 text-emerald-900 border-emerald-200/80 shadow-emerald-500/5'"
          class="flex items-center gap-3 px-4 py-3 border rounded-xl text-sm font-semibold shadow-sm transition-all">
          <span :class="statusMsg.type === 'error' ? 'bg-rose-500' : 'bg-emerald-500'" class="w-2 h-2 rounded-full shrink-0"></span>
          <span>{{ statusMsg.text }}</span>
        </div>

        <section v-if="mode === 'camera'" ref="scannerSectionRef" :class="isFullscreenScan
          ? 'fixed inset-0 z-50 w-screen h-screen rounded-none bg-slate-950 p-4 sm:p-6 flex flex-col justify-between overflow-y-auto'
          : 'bg-slate-900 p-4 sm:p-6 rounded-2xl shadow-xl border border-slate-800 text-white transition-all'">
          <div :class="isFullscreenScan ? 'w-full max-w-6xl mx-auto flex-1 flex flex-col justify-between gap-4' : 'max-w-4xl mx-auto'">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3 px-1">
              <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse"></span>
                <span class="text-xs font-bold uppercase tracking-wider text-slate-300">Live Optical Viewfinder</span>
              </div>
              <div class="flex items-center gap-2 flex-wrap justify-end">
                <select v-if="availableCameras.length > 1" :value="selectedCameraId" @change="switchCameraSource($event.target.value)" aria-label="Camera source" class="bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-semibold rounded-xl px-2.5 py-1.5 max-w-44 truncate focus:outline-none focus:ring-2 focus:ring-teal-400 cursor-pointer">
                  <option v-for="cam in availableCameras" :key="cam.deviceId" :value="cam.deviceId" class="bg-slate-900 text-white">
                    {{ cam.label }}
                  </option>
                </select>
                <button v-if="supportsTorch" type="button" @click="toggleTorch" :aria-pressed="isTorchOn" :class="isTorchOn
                  ? 'bg-amber-400/20 text-amber-300 border-amber-400/50 hover:bg-amber-400/30'
                  : 'bg-slate-800 text-slate-200 border-slate-700 hover:bg-slate-700'"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 border text-xs font-semibold rounded-xl transition cursor-pointer">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                  </svg>
                  <span>{{ isTorchOn ? 'Torch On' : 'Torch Off' }}</span>
                </button>
                <button type="button" @click="toggleFullscreenScan" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-teal-300 border border-slate-700 text-xs font-semibold rounded-xl transition cursor-pointer">
                  <svg v-if="!isFullscreenScan" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/>
                  </svg>
                  <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 4v5H4m16 0h-5V4M4 15h5v5m11-5h-5v5"/>
                  </svg>
                  <span>{{ isFullscreenScan ? 'Exit Full Screen' : 'Full Screen' }}</span>
                </button>
              </div>
            </div>

            <div v-if="isFullscreenScan && statusMsg.text" :class="statusMsg.type === 'error'
              ? 'bg-rose-950/90 text-rose-200 border-rose-500/40'
              : 'bg-emerald-950/90 text-emerald-200 border-emerald-500/40'"
              class="flex items-center gap-3 px-4 py-2.5 border rounded-xl text-xs sm:text-sm font-semibold shadow-lg">
              <span :class="statusMsg.type === 'error' ? 'bg-rose-400' : 'bg-emerald-400'" class="w-2.5 h-2.5 rounded-full shrink-0"></span>
              <span>{{ statusMsg.text }}</span>
            </div>

            <div :style="isFullscreenScan ? { height: 'clamp(340px, 65vh, 720px)' } : { height: 'clamp(290px, 52vh, 520px)' }" :class="scanFlashType === 'success'
              ? 'ring-4 ring-emerald-400 shadow-emerald-500/30 shadow-lg'
              : scanFlashType === 'error'
                ? 'ring-4 ring-rose-500 shadow-rose-500/30 shadow-lg'
                : 'ring-1 ring-white/15 shadow-inner'"
              class="relative w-full bg-slate-950 rounded-xl overflow-hidden transition-all duration-150">
              <div id="reader" class="w-full h-full"></div>
              <div :class="scanFlashType === 'success'
                ? 'border-2 border-emerald-400 bg-emerald-400/10'
                : scanFlashType === 'error'
                  ? 'border-2 border-rose-500 bg-rose-500/10'
                  : 'border border-teal-400/25'"
                class="pointer-events-none absolute inset-3 sm:inset-5 rounded-lg transition-all duration-150"></div>
            </div>

            <div class="flex flex-col sm:flex-row justify-between items-center gap-3 mt-4 pt-3 border-t border-slate-800">
              <div class="flex flex-wrap items-center gap-3 text-xs text-slate-300">
                <span class="bg-slate-800 px-3 py-1.5 rounded-lg border border-slate-700">
                  Session Scans: <strong class="text-teal-400 font-bold ml-1">{{ sessionCount }}</strong>
                </span>
                <span v-if="lastScan" class="bg-slate-800 px-3 py-1.5 rounded-lg border border-slate-700 flex items-center gap-1.5">
                  <span class="text-slate-400">Last:</span>
                  <code class="font-mono text-emerald-400 font-bold">{{ lastScan }}</code>
                </span>
              </div>
              <button @click="closeMode" class="w-full sm:w-auto px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700 text-xs font-bold uppercase tracking-wider rounded-xl transition cursor-pointer">
                Close Scanner
              </button>
            </div>
          </div>
        </section>

        <section v-if="mode === 'keyboard'" class="bg-white p-4 sm:p-5 rounded-2xl shadow-md border border-slate-200/90">
          <div class="flex flex-col gap-3">
            <div class="relative">
              <textarea v-model="typed" rows="3" placeholder="Paste or type multiple tracking numbers separated by commas, spaces, or new lines..." class="w-full p-3.5 bg-slate-50 border border-slate-300 rounded-xl text-sm font-mono font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500 focus:border-teal-500 transition resize-y"></textarea>
            </div>
            <div class="flex justify-end gap-2">
              <button @click="closeMode" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold rounded-xl transition cursor-pointer">
                Close
              </button>
              <button @click="saveTyped" :disabled="!typed.trim()" class="px-6 py-2.5 bg-teal-600 hover:bg-teal-700 disabled:opacity-40 text-white text-sm font-bold rounded-xl shadow-sm transition cursor-pointer">
                Batch Verify & Save
              </button>
            </div>
          </div>
        </section>

        <div class="bg-white rounded-2xl shadow-sm border border-slate-200/90 overflow-hidden">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                  <th class="py-3.5 px-4 text-center w-12">#</th>
                  <th class="py-3.5 px-4">Tracking Number</th>
                  <th class="py-3.5 px-4">Hub</th>
                  <th class="py-3.5 px-4">Aging</th>
                  <th class="py-3.5 px-4">Verification Status</th>
                  <th class="py-3.5 px-4">Timestamp</th>
                  <th class="py-3.5 px-4">Method</th>
                  <th class="py-3.5 px-4">Notes</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 text-sm">
                <tr v-for="(r, i) in unifiedRows" :key="r.id" :class="{
                  'bg-rose-50/90 border-l-4 border-rose-600 text-rose-950 font-semibold': r.aging >= 8 && r.aging <= 9,
                  'bg-red-100/80 border-l-4 border-red-700 text-red-950 font-bold': r.aging >= 10,
                  'bg-emerald-50/30': r.matchStatus === 'matched' && r.aging < 8,
                  'bg-amber-50/30': r.matchStatus === 'unexpected' && r.aging < 8,
                  'bg-rose-50/30': r.matchStatus === 'missing' && r.aging < 8
                }" class="transition-colors hover:bg-slate-50">
                  <td class="py-3.5 px-4 text-center text-xs font-bold text-slate-400">{{ unifiedRows.length - i }}</td>
                  <td class="py-3.5 px-4 font-mono">
                    <span class="text-slate-900 font-bold tracking-tight">{{ r.code }}</span>
                  </td>
                  <td class="py-3.5 px-4 text-xs font-semibold text-slate-600">{{ r.hub }}</td>
                  <td class="py-3.5 px-4">
                    <span class="px-2.5 py-1 rounded-lg text-xs font-bold inline-flex items-center gap-1" :class="{
                      'bg-rose-200/80 text-rose-900 animate-pulse': r.aging >= 8 && r.aging <= 9,
                      'bg-red-600 text-white shadow-sm': r.aging >= 10,
                      'bg-slate-100 text-slate-700 border border-slate-200/80': r.aging < 8
                    }">{{ r.aging }}d</span>
                  </td>
                  <td class="py-3.5 px-4">
                    <span :class="{
                      'bg-emerald-100/80 text-emerald-800 border-emerald-200': r.matchStatus === 'matched',
                      'bg-amber-100/80 text-amber-800 border-amber-200': r.matchStatus === 'unexpected',
                      'bg-rose-100/80 text-rose-800 border-rose-200': r.matchStatus === 'missing',
                      'bg-slate-100 text-slate-600 border-slate-200': r.matchStatus === 'untracked'
                    }" class="px-2.5 py-1 rounded-full border text-xs font-bold inline-flex items-center gap-1">
                      {{ r.matchStatus === 'matched' ? '✓ Matched' : r.matchStatus === 'missing' ? '✕ Missing' : r.matchStatus === 'unexpected' ? '⚠ Unexpected' : 'Unchecked' }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-xs font-mono text-slate-500">{{ r.ts }}</td>
                  <td class="py-3.5 px-4">
                    <span :class="r.method === 'scanned'
                      ? 'bg-sky-100/80 text-sky-800 border-sky-200'
                      : r.method === 'typed'
                        ? 'bg-amber-100/80 text-amber-800 border-amber-200'
                        : 'bg-slate-100 text-slate-600 border-slate-200'"
                      class="px-2.5 py-0.5 rounded-md border text-[11px] font-bold capitalize">
                      {{ r.method }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4">
                    <span class="text-xs text-slate-500">{{ r.note || '—' }}</span>
                  </td>
                </tr>

                <tr v-if="!currentStationId">
                  <td colspan="8" class="p-12 text-center">
                    <div class="inline-flex flex-col items-center max-w-sm">
                      <span class="text-2xl mb-2">📍</span>
                      <p class="text-sm font-bold text-slate-800">No Station Selected</p>
                      <p class="text-xs text-slate-500 mt-1">Choose a station from the top navigation bar to load the manifest and start scanning.</p>
                    </div>
                  </td>
                </tr>
                <tr v-else-if="!unifiedRows.length">
                  <td colspan="8" class="p-12 text-center">
                    <div class="inline-flex flex-col items-center max-w-sm">
                      <span class="text-2xl mb-2">📦</span>
                      <p class="text-sm font-bold text-slate-800">Ready to Scan</p>
                      <p class="text-xs text-slate-500 mt-1">No packages recorded yet for this station. Open the Barcode Scanner or Manual Entry above.</p>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </main>
    </div>
  `
}).mount('#app')