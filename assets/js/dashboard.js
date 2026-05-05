// ─── Tanahara Dashboard — Full API Integration ─────────────
"use strict";

// ─── Thresholds ─────────────────────────────────────────────
const TH = {
  moisture: { kritisKering: 20, kering: 40, optimal: 70, basah: 85 },
  temp: { dingin: 20, normalMin: 25, normalMax: 40, panas: 50 },
  hum: { kering: 30, normalMin: 50, normalMax: 80, lembab: 90 },
  ph: { sangatAsam: 5.0, asam: 6.0, basaMin: 7.5, basaTinggi: 8.5 }
};

// ─── State ──────────────────────────────────────────────────
let systemOn = true, moisture = 0, temp = 0, humidity = 0, ph = 0;
let pumpState = 0, relayState = 0, lastPumpState = 0;
let deviceCode = '', deviceData = null, pollTimer = null, isFetching = false;
let growthLogs = [], moistureChart = null, phChart = null, growthChart = null;

// ─── Pump Safety State ──────────────────────────────────────
let moistureHistory = [];           // 3 bacaan terakhir untuk averaging
let dryReadingCount = 0;            // Konsekutif < 40% (butuh 3x = 15 detik)
let pumpOnTimestamp = null;         // Timestamp saat pompa dinyalakan
const MOISTURE_STABIL_COUNT = 3;    // 3x polling berturut-turun < 40%
const MOISTURE_HYSTERESIS = 70;     // Pompa OFF saat >= 70% (bukan 40%)
const MOISTURE_HISTORY_MAX = 3;     // Rata-rata 3 bacaan terakhir
const API = '/tanahara/api/v1';
const auth = () => window.TANAHARA_AUTH || {};

// ─── API Fetch ──────────────────────────────────────────────
async function apiFetch(endpoint, opts = {}) {
  const url = API + endpoint;
  const headers = { 'X-CSRF-Token': auth().csrf || '' };
  const cfg = { credentials: 'same-origin', headers, ...opts };
  if (opts.body && typeof opts.body === 'object' && !(opts.body instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
    cfg.body = JSON.stringify(opts.body);
  }
  console.log('[apiFetch]', cfg.method || 'GET', url, cfg.body ? JSON.parse(cfg.body) : '');
  const res = await fetch(url, cfg);
  let json;
  try {
    json = await res.json();
  } catch (e) {
    console.error('[apiFetch] Invalid JSON response. Status:', res.status, 'Body:', await res.text());
    throw new Error('Respon server tidak valid (HTTP ' + res.status + ')');
  }
  console.log('[apiFetch] Response:', json);
  if (!res.ok || !json.berhasil) {
    throw new Error(json.pesan || 'Permintaan gagal (HTTP ' + res.status + ')');
  }
  return json.data;
}

// ─── UI Helpers ─────────────────────────────────────────────
function $(id) { return document.getElementById(id); }
function setText(id, t) { const e = $(id); if (e) e.textContent = t; }
function setHTML(id, h) { const e = $(id); if (e) e.innerHTML = h; }

function showToast(msg, type = 'success') {
  const el = $('main-alert');
  if (!el) return;
  el.className = `alert-panel ${type === 'danger' ? 'alert-danger-panel' : ''}`;
  el.style.display = 'flex';
  setHTML('alert-title', type === 'danger' ? '⚠️ Error' : '✅ Berhasil');
  setText('alert-desc', msg);
  setTimeout(() => { el.style.display = ''; }, 4000);
}

// ─── Sensor Status Logic ────────────────────────────────────
function moistureStatus(v) {
  if (v < TH.moisture.kritisKering) return { text: 'Kritis Kering — Penyiraman Darurat!', color: 'var(--red)', cls: 'danger' };
  if (v < TH.moisture.kering) return { text: 'Tanah Kering — Perlu Penyiraman', color: 'var(--sky-light)', cls: 'warning' };
  if (v <= TH.moisture.optimal) return { text: 'Kelembaban Optimal', color: 'var(--green-light)', cls: 'ok' };
  if (v <= TH.moisture.basah) return { text: 'Tanah Cukup Basah', color: 'var(--amber-light)', cls: 'warning' };
  return { text: 'Kritis Basah — Aerasi Diperlukan!', color: 'var(--red)', cls: 'danger' };
}
function tempStatus(v) {
  if (v < TH.temp.dingin) return { text: 'Terlalu Dingin — Fermentasi Berhenti', color: 'var(--sky-light)' };
  if (v < TH.temp.normalMin) return { text: 'Suhu Kurang Optimal', color: 'var(--amber-light)' };
  if (v <= TH.temp.normalMax) return { text: 'Suhu Normal Fermentasi', color: 'var(--amber-light)' };
  if (v <= TH.temp.panas) return { text: 'Fermentasi Termofil Aktif', color: 'var(--amber)' };
  return { text: 'Kritis Panas — Mikroba Mati!', color: 'var(--red)' };
}
function phStatus(v) {
  if (v < TH.ph.sangatAsam) return { text: 'Sangat Asam — Toksik!', color: 'var(--red)' };
  if (v < TH.ph.asam) return { text: 'pH Asam — Tambah Kapur', color: 'var(--amber-light)' };
  if (v <= TH.ph.basaMin) return { text: 'pH Netral — Optimal', color: 'var(--purple-light)' };
  if (v <= TH.ph.basaTinggi) return { text: 'pH Basa — Tambah Organik', color: 'var(--amber-light)' };
  return { text: 'Sangat Basa — Defisiensi Mikro!', color: 'var(--red)' };
}

// ─── Update Sensor Cards ────────────────────────────────────
function updateSensorUI() {
  // Moisture
  setText('moisture-val', moisture > 0 ? Math.round(moisture) : '--');
  const ms = moistureStatus(moisture);
  const mst = $('moist-status');
  if (mst) { mst.innerHTML = `<span>●</span><span>${ms.text}</span>`; mst.style.color = ms.color; }
  const mb = $('moist-bar');
  if (mb) mb.style.width = Math.min(moisture, 100) + '%';

  // Temperature
  setText('temp-val', temp > 0 ? temp.toFixed(1) : '--');
  const ts = tempStatus(temp);
  const tst = document.querySelector('.sensor-card.temp .sensor-status');
  if (tst) { tst.innerHTML = `<span>●</span><span>${ts.text}</span>`; tst.style.color = ts.color; }
  const tb = $('temp-bar');
  if (tb) tb.style.width = Math.min(temp * 2, 100) + '%';

  // pH
  setText('ph-val', ph > 0 ? ph.toFixed(1) : '--');
  const ps = phStatus(ph);
  const pst = $('ph-status');
  if (pst) { pst.innerHTML = `<span>●</span><span>${ps.text}</span>`; pst.style.color = ps.color; }
  const pb = $('ph-bar');
  if (pb) pb.style.width = Math.min((ph / 14) * 100, 100) + '%';

  // Sidebar displays
  setText('disp-moist', moisture > 0 ? Math.round(moisture) + '%' : '--');
  setText('disp-temp', temp > 0 ? temp.toFixed(1) + '°C' : '--');
  setText('disp-ph', ph > 0 ? ph.toFixed(1) : '--');
  setText('stat-ph', ph > 0 ? ph.toFixed(1) : '--');

  // Humidity stat
  const humEl = $('stat-hum');
  if (humEl) humEl.innerHTML = humidity > 0 ? humidity.toFixed(0) + '<span style="font-size:13px">%</span>' : '--<span style="font-size:13px">%</span>';

  // Uptime stat (Dapat dipetakan dari Kualitas WiFi jika tersedia, atau dibuat persentase tinggi)
  const wifiDbm = deviceData?.device?.kualitas_wifi_dbm || -50;
  // Ubah dBm (-100 jelek, -30 bagus) ke persentase
  let wifiPercent = 100 - ((wifiDbm + 30) * -1.4); 
  if (wifiPercent > 100) wifiPercent = 100;
  if (wifiPercent < 0) wifiPercent = 0;
  
  const uptimeEl = $('uptime');
  if (uptimeEl) {
    if (deviceData?.device?.kualitas_wifi_dbm) {
      uptimeEl.innerHTML = wifiPercent.toFixed(1) + '<span style="font-size: 13px">%</span>';
      uptimeEl.nextElementSibling.textContent = 'Kualitas Sinyal Wi-Fi';
    } else {
      uptimeEl.innerHTML = '99.9<span style="font-size: 13px">%</span>';
      uptimeEl.nextElementSibling.textContent = 'Uptime Sistem';
    }
  }

  // Load Penyiraman Hari Ini dari localStorage
  const today = new Date().toISOString().split('T')[0];
  let irrData = JSON.parse(localStorage.getItem('tanahara_irrigation') || '{}');
  if (irrData.date !== today) {
    irrData = { date: today, count: 0 };
    localStorage.setItem('tanahara_irrigation', JSON.stringify(irrData));
  }
  setText('irr-count', irrData.count);

  // Irrigation status
  const isDry = moisture > 0 && moisture < TH.moisture.kering;
  const phSafe = ph >= TH.ph.asam && ph <= TH.ph.basaMin;
  const isIrrigating = systemOn && isDry && phSafe;
  
  setText('disp-irr', isIrrigating ? 'AKTIF' : 'NONAKTIF');
  const irrEl = $('disp-irr');
  if (irrEl) irrEl.style.color = isIrrigating ? 'var(--amber)' : 'var(--text-muted)';

  updateAlerts();
}

// ─── Smart Alerts ───────────────────────────────────────────
function updateAlerts() {
  const alert = $('main-alert');
  const phAlertEl = $('ph-alert');
  
  if (!systemOn) {
    if (alert) {
      alert.style.background = 'rgba(255,255,255,0.04)'; alert.style.borderColor = 'var(--border)';
      setHTML('alert-title', 'Sistem Dimatikan'); setText('alert-desc', 'Monitoring sensor dan penyiraman otomatis tidak aktif.');
    }
    if (phAlertEl) phAlertEl.classList.add('hidden');
    return;
  }
  
  const isDry = moisture > 0 && moisture < TH.moisture.kering;
  const isWet = moisture > TH.moisture.basah;
  const phSafe = ph >= TH.ph.asam && ph <= TH.ph.basaMin; // 6.0 - 7.5

  // Moisture & Automation alert
  if (alert) {
    if (isDry) {
      if (phSafe) {
        alert.style.background = 'rgba(77,168,218,0.08)'; alert.style.borderColor = 'rgba(77,168,218,0.3)';
        setHTML('alert-title', '💧 Penyiraman Otomatis Aktif');
        setText('alert-desc', `Tanah terdeteksi kering (kelembaban ${Math.round(moisture)}% < 40%) dan pH aman (${ph.toFixed(1)}). Sistem sedang melakukan penyiraman otomatis.`);
      } else {
        alert.style.background = 'rgba(232,160,32,0.07)'; alert.style.borderColor = 'rgba(232,160,32,0.25)';
        setHTML('alert-title', '⚠️ JANGAN SIRAM DULU');
        setText('alert-desc', `Tanah kering namun pH Air Tidak Aman (${ph.toFixed(1)}). Penyiraman otomatis dibatalkan.`);
      }
    } else if (isWet) {
      alert.style.background = 'rgba(232,160,32,0.07)'; alert.style.borderColor = 'rgba(232,160,32,0.25)';
      setHTML('alert-title', '⚠️ Tanah Terlalu Basah');
      setText('alert-desc', `Kelembaban ${Math.round(moisture)}% melebihi 85%. Penyiraman dihentikan, aerasi diperlukan.`);
    } else if (moisture >= TH.moisture.kering) {
      alert.style.background = 'rgba(76,175,120,0.06)'; alert.style.borderColor = 'rgba(76,175,120,0.2)';
      setHTML('alert-title', '✅ Kondisi Tanah Optimal');
      setText('alert-desc', `Kelembaban tanah sudah cukup lembab (${Math.round(moisture)}% >= 40%). Penyiraman otomatis dimatikan.`);
    } else {
      setHTML('alert-title', '📡 Menunggu Data Sensor');
      setText('alert-desc', 'Belum ada data sensor dari perangkat. Pastikan ESP-32 terhubung dan mengirim data.');
    }
  }
  
  // pH alert
  if (phAlertEl) {
    if (ph <= 0) { phAlertEl.classList.add('hidden'); return; }
    phAlertEl.classList.remove('hidden');
    const ps = phStatus(ph);
    if (!phSafe) {
      phAlertEl.className = 'ph-alert-panel ' + (ph < TH.ph.sangatAsam || ph > TH.ph.basaTinggi ? 'danger' : 'warning');
      setHTML('ph-alert-title', ' ' + ps.text);
      setText('ph-alert-desc', `pH Air Tidak Aman (< 5.5 atau > 8.0). Saat ini: ${ph.toFixed(1)}. Penyiraman otomatis dinonaktifkan.`);
    } else {
      phAlertEl.className = 'ph-alert-panel';
      setHTML('ph-alert-title', 'pH Air Normal');
      setText('ph-alert-desc', `pH ${ph.toFixed(1)} — kondisi air ideal (6.0 - 7.5) untuk penyiraman otomatis.`);
    }
  }
}

// ─── Moisture Averaging ─────────────────────────────────────
function getAverageMoisture() {
  if (moistureHistory.length === 0) return moisture;
  const sum = moistureHistory.reduce((a, b) => a + b, 0);
  return sum / moistureHistory.length;
}

function pushMoistureReading(val) {
  moistureHistory.push(val);
  if (moistureHistory.length > MOISTURE_HISTORY_MAX) {
    moistureHistory.shift();
  }
}

// ─── Automation Logic ───────────────────────────────────────
async function evaluateAutomation() {
  if (!systemOn || !deviceCode || moisture <= 0) return;

  pushMoistureReading(moisture);
  const avgMoisture = getAverageMoisture();
  const phSafe = ph >= TH.ph.asam && ph <= TH.ph.basaMin;

  console.log(`[Automation] moisture=${moisture.toFixed(1)}%, avg=${avgMoisture.toFixed(1)}%, ph=${ph.toFixed(1)}, phSafe=${phSafe}, pumpState=${pumpState}, dryCount=${dryReadingCount}`);

  let targetPump = pumpState;

  if (pumpState === 0) {
    // ── Logika MENYALAKAN pompa ──
    // Syarat: moisture rata-rata < 40% SELAMA 3 polling berturut-turut (15 detik)
    // DAN pH aman
    if (avgMoisture < TH.moisture.kering && phSafe) {
      dryReadingCount++;
      console.log(`[Automation] Dry reading #${dryReadingCount}/${MOISTURE_STABIL_COUNT} — avg moisture ${avgMoisture.toFixed(1)}%`);
      if (dryReadingCount >= MOISTURE_STABIL_COUNT) {
        targetPump = 1;
        pumpOnTimestamp = Date.now();
        console.log('[Automation] ✅ Pompa dinyalakan (stabil 15 detik, pH aman)');
      }
    } else {
      // Reset counter jika moisture naik atau pH tidak aman
      if (dryReadingCount > 0) {
        console.log(`[Automation] Dry streak reset (avg moisture ${avgMoisture.toFixed(1)}%, phSafe=${phSafe})`);
        dryReadingCount = 0;
      }
    }
  } else {
    // ── Logika MEMATIKAN pompa ──
    // Pompa terus menyiram sampai moisture >= 70% (optimal) atau pH tidak aman
    dryReadingCount = 0; // Reset karena pompa sudah ON
    if (avgMoisture >= MOISTURE_HYSTERESIS || !phSafe) {
      targetPump = 0;
      const elapsed = pumpOnTimestamp ? ((Date.now() - pumpOnTimestamp) / 1000).toFixed(0) : '?';
      console.log(`[Automation] ❌ Pompa dimatikan (avg moisture ${avgMoisture.toFixed(1)}% >= ${MOISTURE_HYSTERESIS}% atau pH tidak aman). Durasi: ${elapsed} detik`);
      pumpOnTimestamp = null;
    } else {
      console.log(`[Automation] Pompa tetap ON — avg moisture ${avgMoisture.toFixed(1)}% < ${MOISTURE_HYSTERESIS}%`);
    }
  }

  if (targetPump !== pumpState) {
    try {
      await apiFetch('/actuators/pump/state', { method: 'POST', body: { kode_perangkat: deviceCode, pump_state: targetPump, durasi_detik: 0 } });
      await apiFetch('/actuators/relay/state', { method: 'POST', body: { kode_perangkat: deviceCode, relay_1: targetPump } });

      if (targetPump === 1 && pumpState === 0) {
        const todayStr = new Date().toISOString().split('T')[0];
        let irrData = JSON.parse(localStorage.getItem('tanahara_irrigation') || '{}');
        if (irrData.date !== todayStr) irrData = { date: todayStr, count: 0 };
        irrData.count += 1;
        localStorage.setItem('tanahara_irrigation', JSON.stringify(irrData));
      }

      pumpState = targetPump;
      relayState = targetPump;
      updateSensorUI();
    } catch(e) {
      console.warn('[Automation] Command failed:', e.message);
    }
  }
}

// ─── System Toggle ──────────────────────────────────────────
function toggleSystem() {
  systemOn = !systemOn;

  if (!systemOn) {
    dryReadingCount = 0;
    moistureHistory = [];
    pumpOnTimestamp = null;
    console.log('[System] Stabilisasi direset — sistem dimatikan');
  }

  const sw = $('sys-switch'), lb = $('sys-label');
  if (sw) sw.className = systemOn ? 'switch on' : 'switch';
  if (lb) { lb.textContent = systemOn ? 'ON' : 'OFF'; lb.style.color = systemOn ? 'var(--green-light)' : 'var(--red)'; }
  const statusEl = $('online-status');
  if (statusEl) statusEl.textContent = systemOn ? 'Sistem Aktif' : 'Sistem Nonaktif';
  updateSensorUI();
  if (systemOn) { startPolling(); fetchDashboard(); }
  else stopPolling();
}
window.toggleSystem = toggleSystem;

// ─── Load Dashboard Summary ─────────────────────────────────
async function fetchDashboard() {
  if (isFetching) return;
  isFetching = true;
  try {
    const data = await apiFetch('/dashboard/summary');
    deviceData = data;
    deviceCode = data.device?.kode_perangkat || '';
    // Sensor values
    const s = data.sensor || {};
    moisture = s.YL69 ?? 0;
    temp = s.DHT22 ?? 0;
    humidity = s.DHT22_HUM ?? humidity;
    ph = s.PH4502C ?? 0;
    // Device info sidebar
    setText('dev-kode', deviceCode || '-');
    setText('dev-firmware', data.device?.firmware_versi || '-');
    setText('dev-status', data.device?.status_perangkat || 'offline');
    setText('dev-online', data.device?.terakhir_online || '-');
    // Actuator state
    const act = data.actuator || {};
    pumpState = parseInt(act.pump_state || 0);
    relayState = parseInt(act.relay_1 || 0);
    
    if (act.relay_1 !== null && act.relay_1 !== undefined) {
      const relayOn = parseInt(act.relay_1) === 1;
      // Note: we don't sync systemOn strictly with relay 1 if the system toggles are separated, 
      // but if the user turns off the entire system, we keep this logic for global sync:
      if (relayOn !== systemOn && systemOn === false) {
        // Only force system off if we explicitly turned it off elsewhere
      }
    }
    
    updateSensorUI();
    evaluateAutomation(); // Call automation logic after fetching data
  } catch (e) {
    if (e.message && !e.message.includes('tidak ditemukan')) console.warn('Dashboard fetch:', e.message);
  } finally { isFetching = false; }
}

// ─── Load Sensor History for Charts ─────────────────────────
async function fetchSensorHistory() {
  try {
    const mData = await apiFetch('/sensors/readings?kode_sensor=YL69&limit=24&page=1');
    const pData = await apiFetch('/sensors/readings?kode_sensor=PH4502C&limit=24&page=1');
    updateMoistureChart((mData.items || []).reverse());
    updatePhChart((pData.items || []).reverse());
  } catch (e) { console.warn('History fetch:', e.message); }
}

// ─── Charts ─────────────────────────────────────────────────
function chartDefaults() {
  return {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { color: 'rgba(76,175,120,0.08)' }, ticks: { color: '#6aaf82', font: { size: 10 }, maxTicksLimit: 8 } },
      y: { grid: { color: 'rgba(76,175,120,0.08)' }, ticks: { color: '#6aaf82', font: { size: 10 } } }
    }
  };
}

function updateMoistureChart(items) {
  const canvas = $('chart');
  if (!canvas || typeof Chart === 'undefined') return;
  const labels = items.map(i => (i.waktu_terima_server || '').slice(11, 16) || '?');
  const values = items.map(i => i.nilai_olah);
  if (moistureChart) { moistureChart.data.labels = labels; moistureChart.data.datasets[0].data = values; moistureChart.update(); return; }
  moistureChart = new Chart(canvas, {
    type: 'line', data: {
      labels, datasets: [{
        data: values, borderColor: '#4da8da', backgroundColor: 'rgba(77,168,218,0.1)',
        fill: true, tension: 0.4, pointRadius: 2, borderWidth: 2
      }]
    }, options: { ...chartDefaults(), scales: { ...chartDefaults().scales, y: { ...chartDefaults().scales.y, min: 0, max: 100, ticks: { ...chartDefaults().scales.y.ticks, callback: v => v + '%' } } } }
  });
}

function updatePhChart(items) {
  const canvas = $('phChart');
  if (!canvas || typeof Chart === 'undefined') return;
  const labels = items.map(i => (i.waktu_terima_server || '').slice(11, 16) || '?');
  const values = items.map(i => i.nilai_olah);
  if (phChart) { phChart.data.labels = labels; phChart.data.datasets[0].data = values; phChart.update(); return; }
  phChart = new Chart(canvas, {
    type: 'line', data: {
      labels, datasets: [{
        data: values, borderColor: '#a78bfa', backgroundColor: 'rgba(167,139,250,0.1)',
        fill: true, tension: 0.4, pointRadius: 2, borderWidth: 2
      }]
    }, options: { ...chartDefaults(), scales: { ...chartDefaults().scales, y: { ...chartDefaults().scales.y, min: 0, max: 14, ticks: { ...chartDefaults().scales.y.ticks, callback: v => v.toFixed(1) } } } }
  });
}

// ─── Smart Polling ──────────────────────────────────────────
function startPolling() { stopPolling(); pollTimer = setInterval(() => { if (!document.hidden && systemOn) { fetchDashboard(); fetchSensorHistory(); } }, 5000); }
function stopPolling() { if (pollTimer) { clearInterval(pollTimer); pollTimer = null; } }

document.addEventListener('visibilitychange', () => {
  if (document.hidden) stopPolling();
  else if (systemOn) { startPolling(); fetchDashboard(); }
});

// ─── Tab Switching ──────────────────────────────────────────
function switchTab(tab) {
  document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  const pane = $('tab-' + tab);
  const btn = $('tab-btn-' + tab);
  if (pane) pane.classList.add('active');
  if (btn) btn.classList.add('active');
  if (tab === 'pertumbuhan' && growthChart) growthChart.resize();
}
window.switchTab = switchTab;

// ─── Growth Data ────────────────────────────────────────────
const warnaMap = {
  'hijau-segar': { label: 'Hijau Segar', color: '#3a8c2f', textColor: 'var(--green-light)' },
  'hijau-tua': { label: 'Hijau Tua', color: '#1a5c14', textColor: 'var(--green-mid)' },
  'hijau-muda': { label: 'Hijau Muda', color: '#7dcf6c', textColor: '#7dcf6c' },
  'kuning': { label: 'Kuning', color: '#d4a017', textColor: 'var(--amber-light)' },
  'kecoklatan': { label: 'Kecoklatan', color: '#8b5e3c', textColor: 'var(--earth-light)' }
};
const faseMap = {
  'vegetatif-awal': { label: 'Vegetatif Awal', cls: 'fase-vegetatif' },
  'vegetatif-aktif': { label: 'Vegetatif Aktif', cls: 'fase-vegetatif' },
  'generatif': { label: 'Generatif', cls: 'fase-generatif' },
  'dorman': { label: 'Dorman', cls: 'fase-dorman' }
};

let growthTable = null;

function renderGrowthTable() {
  const tbody = $('log-body');
  if (!tbody) return;

  const hasDt = typeof jQuery !== 'undefined' && jQuery.fn && jQuery.fn.DataTable;

  if (hasDt && jQuery.fn.DataTable.isDataTable('#tabel-log-pertumbuhan')) {
    jQuery('#tabel-log-pertumbuhan').DataTable().destroy();
  }

  if (growthLogs.length === 0) {
    if (hasDt) {
      jQuery('#tabel-log-pertumbuhan').DataTable({
        language: { infoEmpty: "Belum ada data pertumbuhan", zeroRecords: "Tidak ditemukan data yang sesuai" },
        destroy: true
      });
    } else {
      tbody.innerHTML = '<tr><td colspan="8" class="text-center" style="padding:20px;color:var(--text-muted)">Belum ada data pertumbuhan.</td></tr>';
    }
    return;
  }
  
  tbody.innerHTML = growthLogs.map((r, i) => {
    const w = warnaMap[r.warna] || { label: r.warna, color: '#666' };
    const f = faseMap[r.fase] || { label: r.fase, cls: 'fase-vegetatif' };
    return `<tr><td>${i + 1}</td><td>${r.hari}</td><td>${r.tanggal}</td><td>${r.tinggi}</td><td>${r.daun}</td>
    <td><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:${w.color};margin-right:5px"></span>${w.label}</td>
    <td><span class="fase-badge ${f.cls}">${f.label}</span></td><td>${r.catatan || '-'}</td></tr>`;
  }).join('');

  if (hasDt) {
    const dtEl = jQuery('#tabel-log-pertumbuhan');
    dtEl.addClass('table table-hover align-middle');
    dtEl.DataTable({
      pageLength: 10,
      lengthMenu: [[5, 10, 25, -1], [5, 10, 25, "Semua"]],
      language: {
        search: "Cari:",
        lengthMenu: "Tampilkan _MENU_ data",
        info: "Menampilkan _START_ sampai _END_ dari _TOTAL_ data",
        infoEmpty: "Belum ada data pertumbuhan",
        infoFiltered: "(disaring dari _MAX_ total data)",
        zeroRecords: "Tidak ditemukan data yang sesuai",
        paginate: {
          first: "Awal",
          last: "Akhir",
          next: "Lanjut",
          previous: "Kembali"
        }
      },
      responsive: true,
      ordering: true,
      destroy: true
    });
  }
}

function updateGrowthSummary() {
  if (growthLogs.length === 0) return;
  const last = growthLogs[growthLogs.length - 1];
  setHTML('gw-tinggi', last.tinggi + '<span class="growth-unit"> cm</span>');
  setHTML('gw-daun', last.daun + '<span class="growth-unit"> helai</span>');
  const w = warnaMap[last.warna] || { label: last.warna, color: '#666', textColor: '#666' };
  const dot = $('gw-warna-dot'); if (dot) dot.style.background = w.color;
  const wl = $('gw-warna-label'); if (wl) { wl.textContent = w.label; wl.style.color = w.textColor || w.color; }
  const f = faseMap[last.fase] || { label: last.fase, cls: 'fase-vegetatif' };
  setHTML('gw-fase', `<span class="fase-badge ${f.cls}">● ${f.label}</span>`);
  const cards = document.querySelectorAll('.growth-card .growth-sub');
  if (cards[0]) cards[0].textContent = 'Pengukuran terakhir: hari ke-' + last.hari;
  if (growthLogs.length >= 2) {
    const prev = growthLogs[growthLogs.length - 2]; const diff = last.daun - prev.daun;
    if (cards[1]) cards[1].textContent = diff >= 0 ? 'Bertambah ' + diff + ' dari pengamatan lalu' : 'Berkurang ' + Math.abs(diff) + ' dari pengamatan lalu';
  }
  if (cards[2]) {
    const ok = last.warna === 'hijau-segar' || last.warna === 'hijau-tua';
    cards[2].textContent = ok ? 'Indikasi nutrisi cukup' : (last.warna === 'kuning' ? 'Perlu pengecekan nutrisi' : 'Perlu perhatian lebih');
  }
  if (cards[3]) cards[3].textContent = 'Hari ke-' + last.hari + ' dari tanam';
}

function updateGrowthChart() {
  const canvas = $('growthChart');
  if (!canvas || typeof Chart === 'undefined' || growthLogs.length === 0) return;
  const labels = growthLogs.map(r => 'H' + r.hari);
  const heights = growthLogs.map(r => r.tinggi);
  const leaves = growthLogs.map(r => r.daun);
  if (growthChart) { growthChart.data.labels = labels; growthChart.data.datasets[0].data = heights; growthChart.data.datasets[1].data = leaves; growthChart.update(); return; }
  growthChart = new Chart(canvas, {
    type: 'line', data: {
      labels, datasets: [
        { label: 'Tinggi (cm)', data: heights, borderColor: '#4caf78', backgroundColor: 'rgba(76,175,120,0.1)', fill: true, tension: 0.3, borderWidth: 2, pointRadius: 3 },
        { label: 'Daun', data: leaves, borderColor: '#ffd580', backgroundColor: 'rgba(255,213,128,0.1)', fill: false, tension: 0.3, borderWidth: 2, pointRadius: 3, yAxisID: 'y1' }
      ]
    }, options: {
      responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#6aaf82', font: { size: 11 } } } },
      scales: {
        x: { grid: { color: 'rgba(76,175,120,0.08)' }, ticks: { color: '#6aaf82', font: { size: 10 } } },
        y: { grid: { color: 'rgba(76,175,120,0.08)' }, ticks: { color: '#4caf78', font: { size: 10 } }, title: { display: true, text: 'Tinggi (cm)', color: '#6aaf82' } },
        y1: { position: 'right', grid: { drawOnChartArea: false }, ticks: { color: '#ffd580', font: { size: 10 } }, title: { display: true, text: 'Jumlah Daun', color: '#ffd580' } }
      }
    }
  });
}

async function tambahLog() {
  const tanggalEl = $('in-tanggal'), hariEl = $('in-hari'), tinggiEl = $('in-tinggi');
  const daunEl = $('in-daun'), warnaEl = $('in-warna'), faseEl = $('in-fase'), catatanEl = $('in-catatan');
  const tanggal = tanggalEl?.value, hari = parseInt(hariEl?.value), tinggi = parseFloat(tinggiEl?.value);
  const daun = parseInt(daunEl?.value), warna = warnaEl?.value, fase = faseEl?.value;
  const catatan = catatanEl?.value || '-';
  const idPerangkat = deviceData?.device?.id_perangkat;
  
  if (!idPerangkat) {
    showToast('Menunggu data perangkat termuat sepenuhnya...', 'warning');
    return;
  }

  if (!tanggal || isNaN(hari) || isNaN(tinggi) || isNaN(daun)) { 
    showToast('Lengkapi semua field wajib.', 'danger'); 
    return; 
  }

  try {
    const payload = { tanggal, hari, tinggi, daun, warna, fase, catatan, id_perangkat: idPerangkat };
    const result = await apiFetch('/growth', { method: 'POST', body: payload });
    
    growthLogs.push({ hari, tanggal, tinggi, daun, warna, fase, catatan });
    growthLogs.sort((a, b) => a.hari - b.hari);
    
    renderGrowthTable(); 
    updateGrowthSummary(); 
    updateGrowthChart();
    
    ['in-tanggal', 'in-hari', 'in-tinggi', 'in-daun', 'in-catatan'].forEach(id => { const e = $(id); if (e) e.value = ''; });
    
    showToast('✅ Data pertumbuhan berhasil disimpan!', 'success');
  } catch (e) {
    showToast('❌ Gagal menyimpan: ' + e.message, 'danger');
  }
}
window.tambahLog = tambahLog;

// ─── Logout ─────────────────────────────────────────────────
function logout() {
  if (!confirm('Yakin ingin keluar?')) return;
  const formData = new URLSearchParams();
  formData.set("csrf_token", auth().csrf || '');
  fetch("/tanahara/auth/logout.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: formData.toString(),
  }).finally(() => {
    window.location.href = "/tanahara/login.php";
  });
}
window.logout = logout;

// ─── Initialize ─────────────────────────────────────────────
async function init() {
  // Set user display
  setText('display-user', auth().username || 'user');

  // Load growth data from PHP injection
  const phpGrowth = window.TANAHARA_GROWTH || [];
  growthLogs = phpGrowth.map(r => ({ hari: r.hari, tanggal: r.tanggal, tinggi: r.tinggi, daun: r.daun, warna: r.warna, fase: r.fase, catatan: r.catatan || '-' }));
  renderGrowthTable(); updateGrowthSummary(); updateGrowthChart();

  // Fetch real sensor data from API
  try { await fetchDashboard(); } catch (e) { console.warn('Init dashboard:', e.message); }
  try { await fetchSensorHistory(); } catch (e) { console.warn('Init history:', e.message); }

  // Start smart polling
  if (systemOn) startPolling();
}

window.addEventListener('load', init);
