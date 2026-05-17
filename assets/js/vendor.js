const API_BASE = "../api/v1";

let currentCalibrationSession = "";
let calibrationStep = "idle"; // idle | started | buffer4_done | buffer7_done | finished
let latestSensorReport = [];
let latestCalibrationReport = [];
let calHistoryDataTable = null;
let reportSensorDataTable = null;
let reportCalDataTable = null;
let usersDataTable = null;
let devicesDataTable = null;
let vendorUserModal = null;
let vendorDeviceModal = null;
let vendorDeviceDetailModal = null;
let vendorUserMode = "create";
let cachedUsersForOwner = [];

function showAlert(message, type = "success") {
    const box = document.getElementById("vendor-alert");
    if (!box) return;

    box.className = `alert alert-${type}`;
    box.textContent = message;
    box.classList.remove("d-none");

    window.clearTimeout(showAlert._timer);
    showAlert._timer = window.setTimeout(() => {
        box.classList.add("d-none");
    }, 3500);
}

async function apiFetch(path, options = {}) {
    const auth = window.TANAHARA_AUTH || {};
    const method = (options.method || "GET").toUpperCase();
    const config = {
        method,
        headers: {
            ...(options.headers || {}),
        },
        credentials: "include",
    };

    if (method !== "GET" && method !== "HEAD" && auth.csrf) {
        config.headers["X-CSRF-Token"] = auth.csrf;
    }

    if (options.body !== undefined) {
        if (options.body instanceof FormData) {
            config.body = options.body;
        } else {
            config.headers["Content-Type"] = "application/json";
            config.body = JSON.stringify(options.body);
        }
    }

    const response = await fetch(`${API_BASE}${path}`, config);
    const data = await response.json().catch(() => null);

    if (!response.ok || !data || data.berhasil === false) {
        const message = data && data.pesan ? data.pesan : "Permintaan API gagal.";
        throw new Error(message);
    }

    return data.data;
}

function checkVendorSession() {
    const auth = window.TANAHARA_AUTH;
    if (!auth || !auth.username) {
        window.location.href = "../login.php";
        return false;
    }

    if ((auth.role || "") !== "vendor") {
        window.location.href = "../dashboard.php";
        return false;
    }

    const identity = document.getElementById("vendor-identity");
    if (identity) {
        identity.innerHTML = `<i class="bi bi-person-badge"></i> ${auth.username}`;
    }
    return true;
}

async function logoutVendor() {
    try {
        await apiFetch("/vendor/logout", { method: "POST", body: {} });
    } catch (_err) {
        // Fallback to session logout endpoint if API fails.
    } finally {
        const auth = window.TANAHARA_AUTH;
        if (!auth || !auth.csrf) {
            window.location.href = "../login.php";
            return;
        }

        const formData = new URLSearchParams();
        formData.set("csrf_token", auth.csrf);
        fetch("../auth/logout.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: formData.toString(),
        }).finally(() => {
            window.location.href = "../login.php";
        });
    }
}

function switchMenu(sectionId, element) {
    document.querySelectorAll(".content-section").forEach((sec) => sec.classList.add("d-none"));
    const target = document.getElementById(`${sectionId}-section`);
    if (target) target.classList.remove("d-none");

    document.querySelectorAll(".sidebar-item").forEach((item) => item.classList.remove("active"));
    if (element) element.classList.add("active");

    const title = document.getElementById("top-title");
    if (title && element) {
        title.innerText = element.innerText.trim();
    }

    window.setTimeout(adjustVendorTableLayouts, 50);
}

function attachSidebarToggle() {
    const menuToggle = document.getElementById("menu-toggle");
    if (!menuToggle) return;

    menuToggle.addEventListener("click", (e) => {
        e.preventDefault();
        document.getElementById("wrapper").classList.toggle("toggled");
        window.setTimeout(adjustVendorTableLayouts, 50);
    });
}

function adjustDataTableLayout(api) {
    if (!api || typeof api.columns !== "function") return;

    api.columns.adjust();

    if (typeof api.draw === "function") {
        api.draw(false);
    }

    if (api.responsive && typeof api.responsive.recalc === "function") {
        api.responsive.recalc();
    }
}

function adjustVendorTableLayouts() {
    adjustDataTableLayout(usersDataTable);
    adjustDataTableLayout(devicesDataTable);
}

function updateToggleStatusText() {
    const relayToggle = document.getElementById("relayToggle");
    const relayText = document.getElementById("relay-status-text");
    if (relayToggle && relayText) {
        relayText.textContent = relayToggle.checked ? "Status: ON (Manual)" : "Status: OFF";
        relayText.style.color = relayToggle.checked ? "var(--green-light)" : "var(--amber-light)";
    }

    const pumpToggle = document.getElementById("pumpToggle");
    const pumpText = document.getElementById("pump-status-text");
    if (pumpToggle && pumpText) {
        pumpText.textContent = pumpToggle.checked ? "Status: ON (Manual)" : "Status: OFF";
        pumpText.style.color = pumpToggle.checked ? "var(--green-light)" : "var(--amber-light)";
    }
}

function renderDeviceSelect(selectElement, devices, includeAll = false) {
    if (!selectElement) return;
    const options = [];
    if (includeAll) {
        options.push('<option value="">Semua perangkat</option>');
    }

    devices.forEach((item) => {
        options.push(`<option value="${item.kode_perangkat}" data-id="${item.id_perangkat}">${item.kode_perangkat} - ${item.nama_perangkat}</option>`);
    });

    selectElement.innerHTML = options.join("");
}

function getSelectedEffectivenessDevice() {
    const select = document.getElementById("efektivitas-device-select");
    if (!select || select.selectedIndex < 0) {
        return { idPerangkat: 0, kodePerangkat: "" };
    }

    const option = select.options[select.selectedIndex];
    const kodePerangkat = String(select.value || "").trim();
    const idPerangkat = Number(option?.dataset?.id || 0);

    return {
        idPerangkat: Number.isFinite(idPerangkat) ? idPerangkat : 0,
        kodePerangkat,
    };
}

function renderDeviceStatusBadge(status) {
    const label = String(status || "-");
    const map = {
        online: "bg-success-tb",
        offline: "bg-secondary",
        maintenance: "bg-warning text-dark",
    };
    const cls = map[label] || "bg-success-tb";
    return `<span class="badge ${cls}">${label}</span>`;
}

function renderDeviceStatusSelect(device) {
    const current = String(device.status_perangkat || "offline");
    const statusOptions = ["online", "offline", "maintenance"]
        .map((status) => `<option value="${status}" ${status === current ? "selected" : ""}>${status}</option>`)
        .join("");

    return `
        <select class="form-select form-select-sm custom-input device-status-select" data-kode="${device.kode_perangkat}">
            ${statusOptions}
        </select>
    `;
}

function renderDeviceActionButtons(device) {
    return `
        <div class="device-action-group d-flex gap-2 flex-wrap justify-content-end">
            <button class="btn btn-outline-info btn-sm btn-device-detail" data-kode="${device.kode_perangkat}" data-name="${String(device.nama_perangkat || "").replace(/"/g, '&quot;')}">Detail</button>
            <button class="btn btn-outline-danger btn-sm btn-device-delete" data-kode="${device.kode_perangkat}" data-name="${String(device.nama_perangkat || "").replace(/"/g, '&quot;')}">Hapus</button>
        </div>
    `;
}

function ensureDevicesDataTable() {
    if (devicesDataTable) return devicesDataTable;
    if (typeof window.jQuery === "undefined" || typeof window.jQuery.fn.DataTable === "undefined") return null;

    const table = window.jQuery("#vendor-device-table");
    if (!table.length) return null;

    devicesDataTable = table.DataTable({
        data: [],
        autoWidth: false,
        ordering: true,
        order: [[0, "asc"]],
        pageLength: 5,
        lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Semua"]],
        scrollX: true,
        dom: '<"dt-header"lf><"dt-filter-row"<"dt-filter-col"><"dt-filter-col">>rt<"dt-footer"ip>',
        language: {
            search: "Cari:",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "Menampilkan _START_ - _END_ dari _TOTAL_ data",
            infoEmpty: "Menampilkan 0 data",
            infoFiltered: "(difilter dari _MAX_ total data)",
            zeroRecords: "Data tidak ditemukan",
            paginate: {
                first: "Awal",
                last: "Akhir",
                next: "Berikut",
                previous: "Sebelum",
            },
        },
        columns: [
            { data: "kode_perangkat" },
            { data: "nama_perangkat" },
            { data: "nama_pemilik" },
            { data: null, render: (_value, _type, row) => renderDeviceStatusSelect(row) },
            { data: "firmware_versi", render: (value) => value || "-" },
            { data: "terakhir_online", render: (value) => value || "-" },
            { data: null, orderable: false, searchable: false, render: (_value, _type, row) => renderDeviceActionButtons(row) },
        ],
        drawCallback: function () {
            bindDeviceStatusSelectHandlers();
        },
        rowCallback: function (row) {
            window.jQuery(row).addClass("device-row");
        },
    });

    return devicesDataTable;
}

function bindDeviceStatusSelectHandlers() {
    const table = document.getElementById("vendor-device-table");
    if (!table) return;

    table.querySelectorAll(".device-status-select").forEach((select) => {
        if (select.dataset.bound === "1") return;
        select.dataset.bound = "1";

        select.addEventListener("change", async (event) => {
            const target = event.currentTarget;
            const kode = target.getAttribute("data-kode");
            const status = target.value;

            try {
                await apiFetch(`/vendor/system/devices/${kode}/status`, {
                    method: "PATCH",
                    body: { status_perangkat: status },
                });
                showAlert(`Status ${kode} diperbarui ke ${status}.`, "success");
                await loadOverviewAndDevices();
                await loadDevicesTable();
            } catch (error) {
                showAlert(error.message, "danger");
            }
        });
    });
}

async function loadOverviewAndDevices() {
    const overview = await apiFetch("/vendor/dashboard/overview");
    const devices = await apiFetch("/vendor/system/devices?limit=200&page=1");

    const getById = (id) => document.getElementById(id);
    if (getById("stat-online")) getById("stat-online").textContent = String(overview.devices.online || 0);
    if (getById("stat-offline")) getById("stat-offline").textContent = String(overview.devices.offline || 0);
    if (getById("stat-readings")) getById("stat-readings").textContent = String(overview.sensors.readings_24h || 0);
    if (getById("stat-calibration")) getById("stat-calibration").textContent = String(overview.calibrations.count_7d || 0);

    const controlSelect = getById("control-device-select");
    const calSelect = getById("cal-device-select");
    const reportSelect = getById("report-device-select");
    const efektivitasSelect = getById("efektivitas-device-select");
    renderDeviceSelect(controlSelect, devices.items || []);
    renderDeviceSelect(calSelect, devices.items || []);
    renderDeviceSelect(reportSelect, devices.items || [], true);
    renderDeviceSelect(efektivitasSelect, devices.items || []);

    if (controlSelect && controlSelect.value === "" && controlSelect.options.length > 0) {
        controlSelect.selectedIndex = 0;
    }

    if (calSelect && calSelect.value === "" && calSelect.options.length > 0) {
        calSelect.selectedIndex = 0;
        await loadPhSensorsForSelectedDevice();
    }
}

async function applyManualControl() {
    const kodePerangkat = (document.getElementById("control-device-select") || {}).value || "";
    if (kodePerangkat === "") {
        showAlert("Pilih perangkat terlebih dahulu.", "warning");
        return;
    }

    const relay = document.getElementById("relayToggle")?.checked ? 1 : 0;
    const pump = document.getElementById("pumpToggle")?.checked ? 1 : 0;

    await apiFetch("/actuators/relay/state", {
        method: "POST",
        body: {
            kode_perangkat: kodePerangkat,
            relay_1: relay,
        },
    });

    await apiFetch("/actuators/pump/state", {
        method: "POST",
        body: {
            kode_perangkat: kodePerangkat,
            pump_state: pump,
            durasi_detik: 0,
        },
    });

    showAlert(`Kontrol perangkat ${kodePerangkat} berhasil diterapkan.`, "success");
}

function renderUsersTable(items) {
    const table = document.getElementById("vendor-user-table");
    if (!table) return;

    const hasDataTable = typeof window.jQuery !== "undefined" && typeof window.jQuery.fn.DataTable !== "undefined";

    if (hasDataTable) {
        const api = ensureUsersDataTable();
        if (api) {
            api.clear();
            api.rows.add(items || []);
            api.draw(false);
            bindUserActionButtons();
            adjustDataTableLayout(api);
            return;
        }
    }

    const body = table.querySelector("tbody");
    if (!body) return;

    if (!items || items.length === 0) {
        body.innerHTML = '<tr><td colspan="8" class="text-center text-muted">Tidak ada data user.</td></tr>';
        return;
    }

    body.innerHTML = items
        .map((u, index) => `
            <tr>
                <td>${index + 1}</td>
                <td>${u.username}</td>
                <td>${u.nama_lengkap}</td>
                <td>${u.email}</td>
                <td><span class="badge bg-success-tb">${u.nama_role}</span></td>
                <td>${renderStatusBadge(u.status_akun)}</td>
                <td>${u.dibuat_pada || "-"}</td>
                <td>${renderUserActionButtons(u)}</td>
            </tr>
        `)
        .join("");
    bindUserActionButtons();
}

function renderStatusBadge(status) {
    const label = String(status || "-");
    const map = {
        aktif: 'bg-success-tb',
        nonaktif: 'bg-secondary',
        ditangguhkan: 'bg-danger',
    };
    const cls = map[label] || 'bg-success-tb';
    return `<span class="badge ${cls}">${label}</span>`;
}

function renderUserActionButtons(user) {
    return `
        <div class="d-flex gap-2 justify-content-end flex-wrap">
            <button class="btn btn-outline-info btn-sm btn-user-edit" data-id="${user.id_user}">Edit</button>
            <button class="btn btn-outline-danger btn-sm btn-user-delete" data-id="${user.id_user}" data-name="${String(user.username).replace(/"/g, '&quot;')}">Hapus</button>
        </div>
    `;
}

function ensureUsersDataTable() {
    if (usersDataTable) return usersDataTable;
    if (typeof window.jQuery === "undefined" || typeof window.jQuery.fn.DataTable === "undefined") return null;

    const table = window.jQuery("#vendor-user-table");
    if (!table.length) return null;

    usersDataTable = table.DataTable({
        data: [],
        autoWidth: false,
        ordering: true,
        order: [[1, "asc"]],
        pageLength: 5,
        lengthMenu: [[5, 10, 25, 50, -1], [5, 10, 25, 50, "Semua"]],
        scrollX: true,
        dom: '<"dt-header"lf><"dt-filter-row"<"dt-filter-col"<"role-filter-wrap">><"dt-filter-col"<"status-filter-wrap">>>rt<"dt-footer"ip>',
        language: {
            search: "Cari:",
            lengthMenu: "Tampilkan _MENU_ data",
            info: "Menampilkan _START_ - _END_ dari _TOTAL_ data",
            infoEmpty: "Menampilkan 0 data",
            infoFiltered: "(difilter dari _MAX_ total data)",
            zeroRecords: "Data tidak ditemukan",
            paginate: {
                first: "Awal",
                last: "Akhir",
                next: "Berikut",
                previous: "Sebelum",
            },
        },
        columns: [
            { data: null, orderable: false, searchable: false, render: () => "" },
            { data: "username" },
            { data: "nama_lengkap" },
            { data: "email" },
            { data: "nama_role", render: (value) => `<span class="badge bg-success-tb">${value || "-"}</span>` },
            { data: "status_akun", render: (value) => renderStatusBadge(value) },
            { data: "dibuat_pada", render: (value) => value || "-" },
            { data: null, orderable: false, searchable: false, render: (_value, _type, row) => renderUserActionButtons(row) },
        ],
        rowCallback: function (row, _data, displayIndex) {
            const info = this.api().page.info();
            window.jQuery("td:eq(0)", row).html(info.start + displayIndex + 1);
        },
        initComplete: function () {
            const api = this.api();
            const createFilter = (selector, columnIndex, label) => {
                const wrap = window.jQuery(selector);
                if (!wrap.length) return;

                const select = window.jQuery(`<select class="dt-select-filter"><option value="">${label}</option></select>`);
                const values = new Set();

                api.column(columnIndex).data().each((value) => {
                    const text = window.jQuery("<div>").html(value).text().trim();
                    if (text) values.add(text);
                });

                Array.from(values).sort((a, b) => a.localeCompare(b, "id")).forEach((value) => {
                    select.append(`<option value="${value}">${value}</option>`);
                });

                select.on("change", function () {
                    const selected = window.jQuery.fn.dataTable.util.escapeRegex(window.jQuery(this).val());
                    api.column(columnIndex).search(selected ? `^${selected}$` : "", true, false).draw();
                });

                wrap.empty().append(select);
            };

            createFilter(".role-filter-wrap", 4, "Filter Role");
            createFilter(".status-filter-wrap", 5, "Filter Status");
        },
    });

    bindUserActionButtons();
    return usersDataTable;
}

function bindUserActionButtons() {
    const table = document.getElementById("vendor-user-table");
    if (!table || table.dataset.userBound === "1") return;

    table.dataset.userBound = "1";
    table.addEventListener("click", async (event) => {
        const editButton = event.target.closest(".btn-user-edit");
        if (editButton) {
            const userId = editButton.getAttribute("data-id");
            openUserModalById(Number(userId));
            return;
        }

        const deleteButton = event.target.closest(".btn-user-delete");
        if (deleteButton) {
            const userId = deleteButton.getAttribute("data-id");
            const username = deleteButton.getAttribute("data-name") || "user ini";
            await deleteUserById(Number(userId), username);
        }
    });
}

function getVendorUserModal() {
    if (!vendorUserModal) {
        const modalEl = document.getElementById("vendorUserModal");
        if (!modalEl) return null;
        vendorUserModal = new bootstrap.Modal(modalEl);
    }
    return vendorUserModal;
}

function getVendorDeviceModal() {
    if (!vendorDeviceModal) {
        const modalEl = document.getElementById("vendorDeviceModal");
        if (!modalEl) return null;
        vendorDeviceModal = new bootstrap.Modal(modalEl);
    }
    return vendorDeviceModal;
}

function clearUserForm() {
    const fields = ["user-id-user", "user-username", "user-email", "user-nama", "user-role", "user-password", "user-status", "user-telepon", "user-alamat"];
    fields.forEach((id) => {
        const element = document.getElementById(id);
        if (!element) return;
        if (element.tagName === "SELECT") {
            element.selectedIndex = 0;
            return;
        }
        element.value = "";
    });
    const foto = document.getElementById("user-foto");
    if (foto) foto.value = "";
    const status = document.getElementById("user-status");
    if (status) status.value = "aktif";
    const role = document.getElementById("user-role");
    if (role) role.value = "user";
}

function clearDeviceForm() {
    ["device-kode", "device-nama", "device-chip-id", "device-lokasi", "device-firmware"].forEach((id) => {
        const element = document.getElementById(id);
        if (!element) return;
        element.value = "";
    });
    const ownerSelect = document.getElementById("device-owner-id");
    if (ownerSelect) ownerSelect.selectedIndex = 0;
}

async function populateOwnerSelect() {
    const ownerSelect = document.getElementById("device-owner-id");
    if (!ownerSelect) return;

    if (cachedUsersForOwner.length === 0) {
        try {
            const allItems = [];
            let page = 1;
            const perPage = 200;
            let hasMore = true;
            while (hasMore) {
                const result = await apiFetch(`/vendor/system/users?limit=${perPage}&page=${page}`);
                const items = result.items || [];
                allItems.push(...items);
                const meta = result.meta || {};
                hasMore = page < (meta.total_page || 1);
                page++;
            }
            cachedUsersForOwner = allItems;
        } catch (_err) {
            cachedUsersForOwner = [];
        }
    }

    const options = ['<option value="">Pilih user pemilik...</option>'];
    cachedUsersForOwner.forEach((user) => {
        options.push(`<option value="${user.id_user}">${user.username} - ${user.nama_lengkap} (${user.nama_role})</option>`);
    });
    ownerSelect.innerHTML = options.join("");
}

function openDeviceModal() {
    clearDeviceForm();
    populateOwnerSelect().catch(() => {});
    const title = document.getElementById("vendorDeviceModalTitle");
    if (title) title.textContent = "Perangkat Baru";
    getVendorDeviceModal()?.show();
}

function collectDevicePayload() {
    return {
        kode_perangkat: document.getElementById("device-kode")?.value.trim() || "",
        nama_perangkat: document.getElementById("device-nama")?.value.trim() || "",
        id_user_pemilik: Number(document.getElementById("device-owner-id")?.value || 0),
        esp_chip_id: document.getElementById("device-chip-id")?.value.trim() || "",
        lokasi_perangkat: document.getElementById("device-lokasi")?.value.trim() || "",
        firmware_versi: document.getElementById("device-firmware")?.value.trim() || "",
    };
}

async function saveDeviceFromModal() {
    const payload = collectDevicePayload();

    if (!payload.kode_perangkat || !payload.nama_perangkat || !Number.isFinite(payload.id_user_pemilik) || payload.id_user_pemilik <= 0) {
        showAlert("Kode perangkat, nama perangkat, dan user pemilik wajib diisi.", "warning");
        return;
    }

    try {
        await apiFetch("/devices/register", {
            method: "POST",
            body: payload,
        });

        showAlert(`Perangkat ${payload.kode_perangkat} berhasil didaftarkan.`, "success");
        getVendorDeviceModal()?.hide();
        await loadOverviewAndDevices();
        await loadDevicesTable();
    } catch (error) {
        showAlert(error.message, "danger");
    }
}

function bindDeviceActionButtons() {
    const table = document.getElementById("vendor-device-table");
    if (!table || table.dataset.deviceBound === "1") return;

    table.dataset.deviceBound = "1";
    table.addEventListener("click", async (event) => {
        const detailBtn = event.target.closest(".btn-device-detail");
        if (detailBtn) {
            const kode = detailBtn.getAttribute("data-kode") || "";
            if (kode) {
                openDeviceDetailModal(kode);
            }
            return;
        }

        const deleteBtn = event.target.closest(".btn-device-delete");
        if (deleteBtn) {
            const kode = deleteBtn.getAttribute("data-kode") || "";
            const name = deleteBtn.getAttribute("data-name") || kode;
            if (!window.confirm(`Hapus perangkat "${name}" (${kode})? Tindakan ini tidak bisa dibatalkan.`)) return;

            try {
                await apiFetch(`/vendor/system/devices/${kode}/status`, {
                    method: "PATCH",
                    body: { status_perangkat: "maintenance" },
                });
                showAlert(`Perangkat ${kode} berhasil diset ke maintenance. Hubungi admin untuk penghapusan permanen.`, "success");
                await loadOverviewAndDevices();
                await loadDevicesTable();
            } catch (error) {
                showAlert(error.message, "danger");
            }
            return;
        }
    });
}

function getVendorDeviceDetailModal() {
    if (!vendorDeviceDetailModal) {
        const modalEl = document.getElementById("vendorDeviceDetailModal");
        if (!modalEl) return null;
        vendorDeviceDetailModal = new bootstrap.Modal(modalEl);
    }
    return vendorDeviceDetailModal;
}

function renderDetailSensorItem(sensor) {
    const sensorIconMap = {
        "YL69": { icon: "bi-droplet-fill", color: "var(--green-light)" },
        "DHT22": { icon: "bi-thermometer-half", color: "var(--amber-light)" },
        "PH4502C": { icon: "bi-water", color: "#60a5fa" },
        "BH1750": { icon: "bi-brightness-high-fill", color: "#fbbf24" },
    };
    const info = sensorIconMap[sensor.kode_sensor] || { icon: "bi-circle", color: "#9ca3af" };
    return `
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom-tb">
            <div class="d-flex align-items-center gap-2">
                <i class="bi ${info.icon}" style="color: ${info.color}; font-size: 1.1rem;"></i>
                <div>
                    <div class="fw-semibold small">${sensor.label_sensor || sensor.kode_sensor}</div>
                    <div class="text-muted" style="font-size: 0.7rem;">${sensor.kode_sensor} • Pin: ${sensor.pin_mcu || "-"}</div>
                </div>
            </div>
            <span class="badge ${sensor.status_nilai === "normal" ? "bg-success-tb" : "bg-secondary"} small">${sensor.status_nilai || "-"}</span>
        </div>
    `;
}

function renderDetailReadingItem(reading) {
    const sensorIconMap = {
        "YL69": { icon: "bi-droplet-fill", color: "var(--green-light)" },
        "DHT22": { icon: "bi-thermometer-half", color: "var(--amber-light)" },
        "PH4502C": { icon: "bi-water", color: "#60a5fa" },
        "BH1750": { icon: "bi-brightness-high-fill", color: "#fbbf24" },
    };
    const info = sensorIconMap[reading.kode_sensor] || { icon: "bi-circle", color: "#9ca3af" };
    const nilai = reading.nilai_olah != null ? Number(reading.nilai_olah).toFixed(2) : "-";
    return `
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom-tb">
            <div class="d-flex align-items-center gap-2">
                <i class="bi ${info.icon}" style="color: ${info.color}; font-size: 1rem;"></i>
                <div>
                    <div class="fw-semibold small">${reading.nama_sensor || reading.kode_sensor}</div>
                    <div class="text-muted" style="font-size: 0.7rem;">${reading.waktu_terima_server || "-"}</div>
                </div>
            </div>
            <div class="font-mono fw-semibold small" style="color: var(--green-light);">${nilai} ${reading.satuan || ""}</div>
        </div>
    `;
}

async function openDeviceDetailModal(kode) {
    const modal = getVendorDeviceDetailModal();
    if (!modal) return;

    const title = document.getElementById("deviceDetailModalTitle");
    const subtitle = document.getElementById("deviceDetailModalSubtitle");
    const loading = document.getElementById("deviceDetailLoading");
    const content = document.getElementById("deviceDetailContent");

    loading.classList.remove("d-none");
    content.classList.add("d-none");

    if (title) title.textContent = `Detail Perangkat: ${kode}`;
    if (subtitle) subtitle.textContent = "Informasi lengkap perangkat IoT";

    modal.show();

    try {
        const [deviceData, sensorsData, readingsData, summaryData] = await Promise.allSettled([
            apiFetch(`/vendor/system/devices?limit=100&page=1`),
            apiFetch(`/devices/${encodeURIComponent(kode)}/sensors`),
            apiFetch(`/sensors/latest?kode_perangkat=${encodeURIComponent(kode)}&limit=10`),
            apiFetch(`/devices/${encodeURIComponent(kode)}/status`),
        ]);

        const devices = deviceData.status === "fulfilled" ? deviceData.value.items || [] : [];
        const device = devices.find((d) => d.kode_perangkat === kode);

        if (!device) {
            loading.classList.add("d-none");
            content.classList.add("d-none");
            showAlert(`Perangkat ${kode} tidak ditemukan.`, "danger");
            return;
        }

        const set = (id, value) => { const el = document.getElementById(id); if (el) el.innerHTML = value; };

        set("detail-kode", `<span class="font-mono">${device.kode_perangkat}</span>`);
        set("detail-nama", device.nama_perangkat);
        set("detail-pemilik", device.nama_pemilik || "-");
        set("detail-lokasi", device.lokasi_perangkat || "-");

        const statusColors = { online: "bg-success-tb", offline: "bg-secondary", maintenance: "bg-warning text-dark" };
        const sColor = statusColors[device.status_perangkat] || "bg-secondary";
        set("detail-status", `<span class="badge ${sColor}">${device.status_perangkat}</span>`);

        set("detail-firmware", `<span class="font-mono">${device.firmware_versi || "-"}</span>`);
        set("detail-terakhir-online", device.terakhir_online || "-");

        const summary = summaryData.status === "fulfilled" ? summaryData.value : null;
        if (summary) {
            const act = summary.actuator || {};
            const dev = summary.device || {};
            const relayVal = act.relay_1;
            const pumpVal = act.pump_state;
            const battVal = dev.baterai_9v_persen;
            const wifiVal = dev.kualitas_wifi_dbm;

            set("detail-relay-1", relayVal === 1
                ? '<span class="badge bg-success-tb">ON</span>'
                : '<span class="badge bg-secondary">OFF</span>');
            set("detail-pump-state", pumpVal === 1
                ? '<span class="badge bg-success-tb">ON</span>'
                : '<span class="badge bg-secondary">OFF</span>');
            set("detail-baterai", battVal != null ? `${battVal}%` : "-");
            set("detail-wifi", wifiVal != null ? `${wifiVal} dBm` : "-");
        } else {
            set("detail-relay-1", "-");
            set("detail-pump-state", "-");
            set("detail-baterai", "-");
            set("detail-wifi", "-");
        }

        const sensors = sensorsData.status === "fulfilled" ? sensorsData.value.items || [] : [];
        const sensorsList = document.getElementById("detail-sensors-list");
        const sensorsLoading = document.getElementById("detail-sensors-loading");
        if (sensorsList) {
            sensorsLoading?.classList.add("d-none");
            if (sensors.length === 0) {
                sensorsList.innerHTML = '<p class="text-muted small text-center py-2">Tidak ada sensor terpasang.</p>';
            } else {
                sensorsList.innerHTML = sensors.map((s) => renderDetailSensorItem(s)).join("");
            }
        }

        const readings = readingsData.status === "fulfilled" ? readingsData.value.items || [] : [];
        const readingsList = document.getElementById("detail-readings-list");
        const readingsLoading = document.getElementById("detail-readings-loading");
        if (readingsList) {
            readingsLoading?.classList.add("d-none");
            if (readings.length === 0) {
                readingsList.innerHTML = '<p class="text-muted small text-center py-2">Belum ada bacaan sensor.</p>';
            } else {
                readingsList.innerHTML = readings.map((r) => renderDetailReadingItem(r)).join("");
            }
        }

        loading.classList.add("d-none");
        content.classList.remove("d-none");
    } catch (error) {
        loading.classList.add("d-none");
        content.classList.add("d-none");
        showAlert(error.message, "danger");
    }
}

function fillUserForm(user) {
    document.getElementById("user-id-user").value = user.id_user || "";
    document.getElementById("user-username").value = user.username || "";
    document.getElementById("user-email").value = user.email || "";
    document.getElementById("user-nama").value = user.nama_lengkap || "";
    document.getElementById("user-role").value = user.nama_role || "user";
    document.getElementById("user-status").value = user.status_akun || "aktif";
    document.getElementById("user-telepon").value = user.no_telepon || "";
    const foto = document.getElementById("user-foto");
    if (foto) {
        foto.value = "";
        foto.dataset.currentFoto = user.foto_url || "";
    }
    document.getElementById("user-alamat").value = user.alamat || "";
    document.getElementById("user-password").value = "";
}

function openUserModal(user = null) {
    const title = document.getElementById("vendorUserModalTitle");
    if (!title) return;

    vendorUserMode = user ? "edit" : "create";
    clearUserForm();

    if (user) {
        title.textContent = `Edit User: ${user.username}`;
        fillUserForm(user);
    } else {
        title.textContent = "User Baru";
    }

    const modal = getVendorUserModal();
    modal?.show();
}

async function openUserModalById(userId) {
    const users = usersDataTable ? usersDataTable.rows().data().toArray() : [];
    const user = users.find((item) => Number(item.id_user) === Number(userId));
    if (!user) {
        showAlert("Data user tidak ditemukan di tabel.", "warning");
        return;
    }
    openUserModal(user);
}

function collectUserPayload() {
    const payload = new FormData();
    payload.append("username", document.getElementById("user-username")?.value.trim() || "");
    payload.append("email", document.getElementById("user-email")?.value.trim() || "");
    payload.append("nama_lengkap", document.getElementById("user-nama")?.value.trim() || "");
    payload.append("nama_role", document.getElementById("user-role")?.value || "user");
    payload.append("status_akun", document.getElementById("user-status")?.value || "aktif");
    payload.append("no_telepon", document.getElementById("user-telepon")?.value.trim() || "");
    payload.append("alamat", document.getElementById("user-alamat")?.value.trim() || "");

    const password = document.getElementById("user-password")?.value || "";
    if (vendorUserMode === "create" || password !== "") {
        payload.append("password", password);
    }

    const fileInput = document.getElementById("user-foto");
    const file = fileInput?.files && fileInput.files.length > 0 ? fileInput.files[0] : null;
    if (file) {
        payload.append("foto_profile", file);
    }

    if (vendorUserMode === "edit") {
        payload.append("_method", "PATCH");
    }

    return payload;
}

async function saveUserFromModal() {
    const userId = Number(document.getElementById("user-id-user")?.value || 0);
    const payload = collectUserPayload();

    const uname = payload.get ? payload.get("username") : payload.username;
    const uemail = payload.get ? payload.get("email") : payload.email;
    const unama = payload.get ? payload.get("nama_lengkap") : payload.nama_lengkap;
    const upass = payload.get ? payload.get("password") : payload.password;

    if (!uname || !uemail || !unama) {
        showAlert("Username, email, dan nama lengkap wajib diisi.", "warning");
        return;
    }

    if (vendorUserMode === "create" && !upass) {
        showAlert("Password wajib diisi untuk user baru.", "warning");
        return;
    }

    const btnSimpan = document.getElementById("btn-user-simpan");
    if (btnSimpan) { btnSimpan.disabled = true; btnSimpan.textContent = "Menyimpan..."; }

    try {
        if (vendorUserMode === "create") {
            await apiFetch("/vendor/system/users", {
                method: "POST",
                body: payload,
            });
            showAlert("User berhasil dibuat.", "success");
        } else {
            await apiFetch(`/vendor/system/users/${userId}`, {
                method: "POST",
                body: payload,
            });
            showAlert("User berhasil diperbarui.", "success");
        }

        getVendorUserModal()?.hide();
        await loadUsers();
    } catch (error) {
        showAlert(error.message, "danger");
    } finally {
        if (btnSimpan) { btnSimpan.disabled = false; btnSimpan.textContent = "Simpan User"; }
    }
}

async function deleteUserById(userId, username) {
    if (!Number.isFinite(userId) || userId <= 0) {
        showAlert("ID user tidak valid.", "warning");
        return;
    }

    const ok = window.confirm(`Hapus user "${username}"? Tindakan ini tidak bisa dibatalkan.`);
    if (!ok) return;

    try {
        await apiFetch(`/vendor/system/users/${userId}`, { method: "DELETE", body: {} });
        showAlert(`User ${username} berhasil dihapus.`, "success");
        await loadUsers();
    } catch (error) {
        showAlert(error.message, "danger");
    }
}

function renderDevicesTable(items) {
    const table = document.getElementById("vendor-device-table");
    if (!table) return;

    const hasDataTable = typeof window.jQuery !== "undefined" && typeof window.jQuery.fn.DataTable !== "undefined";

    if (hasDataTable) {
        const api = ensureDevicesDataTable();
        if (api) {
            api.clear();
            api.rows.add(items || []);
            api.draw(false);
            bindDeviceActionButtons();
                adjustDataTableLayout(api);
            return;
        }
    }

    const body = table.querySelector("tbody");
    if (!body) return;

    if (!items || items.length === 0) {
        body.innerHTML = '<tr><td colspan="6" class="text-center text-muted">Tidak ada data perangkat.</td></tr>';
        return;
    }

    body.innerHTML = items
        .map((d) => {
            const statusOptions = ["online", "offline", "maintenance"]
                .map((s) => `<option value="${s}" ${s === d.status_perangkat ? "selected" : ""}>${s}</option>`)
                .join("");

            return `
                <tr>
                    <td>${d.kode_perangkat}</td>
                    <td>${d.nama_perangkat}</td>
                    <td>${d.nama_pemilik}</td>
                    <td>
                        <div class="device-status-cell">
                            <select class="form-select form-select-sm custom-input device-status-select" data-kode="${d.kode_perangkat}">
                                ${statusOptions}
                            </select>
                        </div>
                    </td>
                    <td>${d.firmware_versi || "-"}</td>
                    <td>${d.terakhir_online || "-"}</td>
                </tr>
            `;
        })
        .join("");

    body.querySelectorAll(".device-status-select").forEach((select) => {
        select.addEventListener("change", async (event) => {
            const target = event.currentTarget;
            const kode = target.getAttribute("data-kode");
            const status = target.value;

            try {
                await apiFetch(`/vendor/system/devices/${kode}/status`, {
                    method: "PATCH",
                    body: { status_perangkat: status },
                });
                showAlert(`Status ${kode} diperbarui ke ${status}.`, "success");
                await loadOverviewAndDevices();
            } catch (error) {
                showAlert(error.message, "danger");
            }
        });
    });

    bindDeviceActionButtons();
}

async function loadUsers() {
    const allItems = [];
    let page = 1;
    const perPage = 200;
    let hasMore = true;
    while (hasMore) {
        const result = await apiFetch(`/vendor/system/users?limit=${perPage}&page=${page}`);
        const items = result.items || [];
        allItems.push(...items);
        const meta = result.meta || {};
        hasMore = page < (meta.total_page || 1);
        page++;
    }

    const api = ensureUsersDataTable();
    if (api) {
        api.clear();
        api.rows.add(allItems);
        api.draw(false);
        bindUserActionButtons();
        return;
    }
    renderUsersTable(allItems);
}

async function loadDevicesTable() {
    const search = encodeURIComponent(document.getElementById("device-search")?.value || "");
    const status = encodeURIComponent(document.getElementById("device-status-filter")?.value || "");
    const result = await apiFetch(`/vendor/system/devices?limit=100&page=1&search=${search}&status=${status}`);
    renderDevicesTable(result.items || []);
        window.setTimeout(adjustVendorTableLayouts, 0);
}

function renderCalibrationHistory(items) {
    const body = document.getElementById("cal-history-body");
    if (!body) return;

    if (!items || items.length === 0) {
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted">Belum ada riwayat kalibrasi.</td></tr>';
        return;
    }

    body.innerHTML = items
        .map((it) => `
            <tr>
                <td>${it.waktu_uji}</td>
                <td>${it.kode_perangkat}</td>
                <td>${it.metode_uji}</td>
                <td>${it.nilai_rujukan}</td>
                <td>${it.nilai_terbaca}</td>
                <td>${it.error_persen}</td>
                <td>${it.status_lulus ? '<span class="badge bg-success-tb">Lulus</span>' : '<span class="badge text-bg-danger">Gagal</span>'}</td>
            </tr>
        `)
        .join("");
}


async function loadPhSensorsForSelectedDevice() {
    const kode = document.getElementById("cal-device-select")?.value || "";
    const sensorSelect = document.getElementById("cal-sensor-select");
    if (!sensorSelect) return;

    if (kode === "") {
        sensorSelect.innerHTML = '<option value="">Pilih perangkat</option>';
        return;
    }

    const data = await apiFetch(`/devices/${encodeURIComponent(kode)}/sensors`);
    const phSensors = (data.items || []).filter((item) => item.kode_sensor === "PH4502C");
    if (phSensors.length === 0) {
        sensorSelect.innerHTML = '<option value="">Sensor pH tidak ditemukan</option>';
        return;
    }

    sensorSelect.innerHTML = phSensors
        .map((item) => `<option value="${item.id_sensor_terpasang}">${item.label_sensor} (${item.pin_mcu || "-"})</option>`)
        .join("");

    await loadCalibrationHistory();
}

async function startCalibrationSession() {
    const kode = document.getElementById("cal-device-select")?.value || "";
    const idSensor = parseInt(document.getElementById("cal-sensor-select")?.value || "0", 10);

    if (kode === "") {
        showAlert("Pilih perangkat terlebih dahulu.", "warning");
        return;
    }

    if (Number.isNaN(idSensor) || idSensor <= 0) {
        showAlert("Pilih sensor pH terpasang terlebih dahulu.", "warning");
        return;
    }

    const data = await apiFetch("/calibrations/ph/start", {
        method: "POST",
        body: {
            kode_perangkat: kode,
            id_sensor_terpasang: idSensor,
            metode: "dua_titik",
            catatan: "Kalibrasi dari dashboard vendor",
        },
    });

    currentCalibrationSession = data.id_sesi;
    calibrationStep = "started";
    const label = document.getElementById("cal-session-id");
    if (label) label.textContent = currentCalibrationSession;
    updateCalibrationUI();
    showAlert("Sesi kalibrasi berhasil dimulai. Silakan simpan buffer pH 4.0.", "success");
}

async function saveCalibrationBuffer(endpoint, valueFieldId, rujukan) {
    if (!currentCalibrationSession || calibrationStep === "idle") {
        showAlert("Mulai sesi kalibrasi terlebih dahulu (klik Start Sesi).", "warning");
        return;
    }

    if (rujukan === 4.0 && calibrationStep !== "started") {
        if (calibrationStep === "buffer4_done" || calibrationStep === "buffer7_done") {
            showAlert("Buffer pH 4.0 sudah tersimpan di sesi ini.", "warning");
        } else {
            showAlert("Mulai sesi kalibrasi terlebih dahulu.", "warning");
        }
        return;
    }

    if (rujukan === 7.0 && calibrationStep !== "buffer4_done") {
        if (calibrationStep === "started") {
            showAlert("Simpan buffer pH 4.0 terlebih dahulu.", "warning");
        } else if (calibrationStep === "buffer7_done") {
            showAlert("Buffer pH 7.0 sudah tersimpan. Silakan Finish Kalibrasi.", "warning");
        } else {
            showAlert("Urutan tidak valid. Periksa langkah kalibrasi.", "warning");
        }
        return;
    }

    const nilaiTerbaca = parseFloat(document.getElementById(valueFieldId)?.value || "");
    if (Number.isNaN(nilaiTerbaca)) {
        showAlert("Nilai terbaca tidak valid.", "warning");
        return;
    }

    await apiFetch(endpoint, {
        method: "POST",
        body: {
            id_sesi: currentCalibrationSession,
            nilai_rujukan: rujukan,
            nilai_terbaca: nilaiTerbaca,
            waktu_uji: new Date().toISOString().slice(0, 19).replace("T", " "),
        },
    });

    if (rujukan === 4.0) calibrationStep = "buffer4_done";
    if (rujukan === 7.0) calibrationStep = "buffer7_done";
    updateCalibrationUI();
    showAlert(`Data buffer pH ${rujukan.toFixed(1)} tersimpan.`, "success");
    await loadCalibrationHistory();
}

async function finishCalibrationSession() {
    if (!currentCalibrationSession || calibrationStep === "idle") {
        showAlert("Mulai sesi kalibrasi terlebih dahulu (klik Start Sesi).", "warning");
        return;
    }

    if (calibrationStep === "started") {
        showAlert("Simpan buffer pH 4.0 dan pH 7.0 terlebih dahulu sebelum finish.", "warning");
        return;
    }

    if (calibrationStep === "buffer4_done") {
        showAlert("Simpan buffer pH 7.0 terlebih dahulu sebelum finish.", "warning");
        return;
    }

    if (calibrationStep !== "buffer7_done") {
        showAlert("Selesaikan semua langkah buffer terlebih dahulu.", "warning");
        return;
    }

    const note = document.getElementById("cal-finish-note")?.value || "";
    const data = await apiFetch("/calibrations/ph/finish", {
        method: "POST",
        body: {
            id_sesi: currentCalibrationSession,
            status_lulus: true,
            catatan: note,
        },
    });

    calibrationStep = "finished";
    showAlert(`Kalibrasi selesai! Offset=${data.kalibrasi_offset}, Skala=${data.kalibrasi_skala}`, "success");

    // Reset session
    currentCalibrationSession = "";
    calibrationStep = "idle";
    const label = document.getElementById("cal-session-id");
    if (label) label.textContent = "Belum ada sesi";
    updateCalibrationUI();

    await loadCalibrationHistory();
    await loadDevicesTable();
}

function calculateQuickError() {
    const standar = parseFloat(document.getElementById("uji-standar")?.value || "");
    const alat = parseFloat(document.getElementById("uji-alat")?.value || "");

    if (Number.isNaN(standar) || Number.isNaN(alat) || alat === 0) {
        showAlert("Nilai standar/terbaca belum valid.", "warning");
        return;
    }

    const selisih = standar - alat;
    const persen = Math.abs((selisih / alat) * 100);

    const panel = document.getElementById("hasil-kalkulasi");
    const selisihNode = document.getElementById("hasil-selisih");
    const persenNode = document.getElementById("hasil-persen");
    if (!panel || !selisihNode || !persenNode) return;

    panel.classList.remove("d-none");
    selisihNode.textContent = selisih.toFixed(2);
    persenNode.textContent = `${persen.toFixed(2)}%`;

    if (persen <= 5) {
        persenNode.style.color = "var(--green-light)";
    } else if (persen <= 10) {
        persenNode.style.color = "var(--amber-light)";
    } else {
        persenNode.style.color = "var(--danger-light)";
    }
}

function getReportFilterMetadata() {
    const kode = document.getElementById("report-device-select")?.value || "";
    const dariRaw = document.getElementById("report-from")?.value || "";
    const sampaiRaw = document.getElementById("report-to")?.value || "";

    let deviceName = "Semua Perangkat";
    let ownerName = "-";
    const reportSelect = document.getElementById("report-device-select");
    if (reportSelect && kode) {
        const selectedOption = reportSelect.options[reportSelect.selectedIndex];
        if (selectedOption) {
            deviceName = selectedOption.textContent.trim();
        }
        if (devicesDataTable) {
            const devices = devicesDataTable.rows().data().toArray();
            const device = devices.find((d) => d.kode_perangkat === kode);
            if (device) {
                ownerName = device.nama_pemilik || "-";
            }
        }
    }

    const dari = dariRaw ? dariRaw.replace("T", " ") : "-";
    const sampai = sampaiRaw ? sampaiRaw.replace("T", " ") : "-";

    return { deviceName, ownerName, dari, sampai };
}

function exportExcel(filename, rows, sheetTitle, metadata = null) {
    if (!rows || rows.length === 0) {
        showAlert("Tidak ada data untuk diexport.", "warning");
        return;
    }
    if (typeof XLSX === "undefined") {
        showAlert("Library XLSX belum dimuat.", "danger");
        return;
    }

    const headers = Object.keys(rows[0]);
    const headerLabels = headers.map((h) => h.replace(/_/g, " ").toUpperCase());

    const data = [];
    if (metadata) {
        data.push(["Perangkat", metadata.deviceName]);
        data.push(["Pemilik", metadata.ownerName]);
        data.push(["Dari", metadata.dari]);
        data.push(["Sampai", metadata.sampai]);
        data.push([]);
    }

    data.push(headerLabels);
    rows.forEach((row) => {
        data.push(headers.map((h) => row[h] ?? ""));
    });

    const wb = XLSX.utils.book_new();
    const ws = XLSX.utils.aoa_to_sheet(data);

    ws["!cols"] = headers.map((h) => {
        const maxLen = Math.max(h.length, ...rows.map((r) => String(r[h] ?? "").length));
        return { wch: Math.min(maxLen + 4, 40) };
    });

    XLSX.utils.book_append_sheet(wb, ws, sheetTitle || "Data");
    XLSX.writeFile(wb, filename);
    showAlert(`File ${filename} berhasil diexport.`, "success");
}

function exportPdf(filename, rows, title, columnHeaders, metadata = null) {
    if (!rows || rows.length === 0) {
        showAlert("Tidak ada data untuk diexport.", "warning");
        return;
    }
    if (typeof window.jspdf === "undefined") {
        showAlert("Library jsPDF belum dimuat.", "danger");
        return;
    }

    const { jsPDF } = window.jspdf;
    const doc = new jsPDF({ orientation: "landscape", unit: "mm", format: "a4" });

    doc.setFontSize(16);
    doc.setFont(undefined, "bold");
    doc.text(title || "Laporan", 14, 18);
    doc.setFontSize(9);
    doc.setFont(undefined, "normal");
    doc.text(`Diekspor: ${new Date().toLocaleString("id-ID")}`, 14, 24);
    doc.text("Automatic Tanahara Biomat System - Vendor Dashboard", 14, 29);

    let startY = 34;
    if (metadata) {
        doc.setFontSize(9);
        doc.text(`Perangkat: ${metadata.deviceName}`, 14, startY);
        doc.text(`Pemilik: ${metadata.ownerName}`, 14, startY + 5);
        doc.text(`Periode: ${metadata.dari} s/d ${metadata.sampai}`, 14, startY + 10);
        startY += 15;
    }

    const headers = columnHeaders || Object.keys(rows[0]);
    const headerLabels = headers.map((h) => h.replace(/_/g, " ").toUpperCase());
    const body = rows.map((row) => headers.map((h) => String(row[h] ?? "-")));

    doc.autoTable({
        startY,
        head: [headerLabels],
        body: body,
        theme: "grid",
        headStyles: {
            fillColor: [16, 36, 26],
            textColor: [74, 222, 128],
            fontStyle: "bold",
            fontSize: 8,
        },
        bodyStyles: { fontSize: 8, textColor: [30, 30, 30] },
        alternateRowStyles: { fillColor: [240, 255, 245] },
        margin: { left: 14, right: 14 },
        styles: { cellPadding: 2.5, lineWidth: 0.3, lineColor: [200, 200, 200] },
    });

    const pageCount = doc.internal.getNumberOfPages();
    for (let i = 1; i <= pageCount; i++) {
        doc.setPage(i);
        doc.setFontSize(8);
        doc.text(`Halaman ${i} dari ${pageCount}`, doc.internal.pageSize.getWidth() - 30, doc.internal.pageSize.getHeight() - 8);
    }

    doc.save(filename);
    showAlert(`File ${filename} berhasil diexport.`, "success");
}

function updateCalibrationUI() {
    const startBtn = document.getElementById("cal-start-btn");
    const b4Btn = document.getElementById("cal-buffer4-btn");
    const b7Btn = document.getElementById("cal-buffer7-btn");
    const finishBtn = document.getElementById("cal-finish-btn");
    const b4Input = document.getElementById("cal-buffer4-value");
    const b7Input = document.getElementById("cal-buffer7-value");
    const finishInput = document.getElementById("cal-finish-note");
    const deviceSel = document.getElementById("cal-device-select");
    const sensorSel = document.getElementById("cal-sensor-select");

    const step = calibrationStep;

    if (startBtn) startBtn.disabled = (step !== "idle");
    if (deviceSel) deviceSel.disabled = (step !== "idle");
    if (sensorSel) sensorSel.disabled = (step !== "idle");
    if (b4Btn) b4Btn.disabled = (step !== "started");
    if (b4Input) b4Input.disabled = (step !== "started");
    if (b7Btn) b7Btn.disabled = (step !== "buffer4_done");
    if (b7Input) b7Input.disabled = (step !== "buffer4_done");
    if (finishBtn) finishBtn.disabled = (step !== "buffer7_done");
    if (finishInput) finishInput.disabled = (step !== "buffer7_done");

    // Visual feedback on step indicators
    const stepColors = {
        idle: { start: "", b4: "", b7: "", finish: "" },
        started: { start: "btn-success", b4: "btn-outline-warning", b7: "", finish: "" },
        buffer4_done: { start: "btn-success", b4: "btn-success", b7: "btn-outline-info", finish: "" },
        buffer7_done: { start: "btn-success", b4: "btn-success", b7: "btn-success", finish: "btn-success" },
    };
    const colors = stepColors[step] || stepColors.idle;
    if (b4Btn && colors.b4 === "btn-success") { b4Btn.className = "btn btn-success"; b4Btn.textContent = "✓ Buffer 4.0 Tersimpan"; }
    if (b7Btn && colors.b7 === "btn-success") { b7Btn.className = "btn btn-success"; b7Btn.textContent = "✓ Buffer 7.0 Tersimpan"; }

    if (step === "idle") {
        if (b4Btn) { b4Btn.className = "btn btn-outline-warning"; b4Btn.textContent = "Simpan Buffer 4.0"; }
        if (b7Btn) { b7Btn.className = "btn btn-outline-info"; b7Btn.textContent = "Simpan Buffer 7.0"; }
        if (b4Input) b4Input.value = "";
        if (b7Input) b7Input.value = "";
        if (finishInput) finishInput.value = "";
    }
}

function ensureCalHistoryDataTable() {
    if (calHistoryDataTable) return calHistoryDataTable;
    if (typeof window.jQuery === "undefined" || typeof window.jQuery.fn.DataTable === "undefined") return null;
    const table = window.jQuery("#cal-history-table");
    if (!table.length) return null;

    calHistoryDataTable = table.DataTable({
        data: [],
        autoWidth: false,
        ordering: true,
        order: [[0, "desc"]],
        pageLength: 5,
        lengthMenu: [[5, 10, 25, -1], [5, 10, 25, "Semua"]],
        scrollX: true,
        language: { search: "Cari:", lengthMenu: "Tampilkan _MENU_", info: "_START_-_END_ dari _TOTAL_", infoEmpty: "0 data", zeroRecords: "Tidak ditemukan", paginate: { next: "»", previous: "«" } },
        columns: [
            { data: "waktu_uji" },
            { data: "kode_perangkat" },
            { data: "metode_uji" },
            { data: "nilai_rujukan" },
            { data: "nilai_terbaca" },
            { data: "error_persen", render: (v) => v != null ? Number(v).toFixed(4) : "-" },
            { data: "status_lulus", render: (v) => v ? '<span class="badge bg-success-tb">Lulus</span>' : '<span class="badge text-bg-danger">Gagal</span>' },
        ],
    });
    return calHistoryDataTable;
}

function ensureReportSensorDataTable() {
    if (reportSensorDataTable) return reportSensorDataTable;
    if (typeof window.jQuery === "undefined" || typeof window.jQuery.fn.DataTable === "undefined") return null;
    const table = window.jQuery("#report-sensor-table");
    if (!table.length) return null;

    reportSensorDataTable = table.DataTable({
        data: [],
        autoWidth: false,
        ordering: true,
        pageLength: 10,
        scrollX: true,
        language: { search: "Cari:", lengthMenu: "Tampilkan _MENU_", info: "_START_-_END_ dari _TOTAL_", infoEmpty: "0 data", zeroRecords: "Tidak ditemukan", paginate: { next: "»", previous: "«" } },
        columns: [
            { data: "kode_sensor" },
            { data: "nama_sensor" },
            { data: "total_data" },
            { data: "rata_nilai", render: (v) => v ?? "-" },
            { data: "min_nilai", render: (v) => v ?? "-" },
            { data: "max_nilai", render: (v) => v ?? "-" },
            { data: "terakhir_data", render: (v) => v || "-" },
        ],
    });
    return reportSensorDataTable;
}

function ensureReportCalDataTable() {
    if (reportCalDataTable) return reportCalDataTable;
    if (typeof window.jQuery === "undefined" || typeof window.jQuery.fn.DataTable === "undefined") return null;
    const table = window.jQuery("#report-cal-table");
    if (!table.length) return null;

    reportCalDataTable = table.DataTable({
        data: [],
        autoWidth: false,
        ordering: true,
        pageLength: 10,
        scrollX: true,
        language: { search: "Cari:", lengthMenu: "Tampilkan _MENU_", info: "_START_-_END_ dari _TOTAL_", infoEmpty: "0 data", zeroRecords: "Tidak ditemukan", paginate: { next: "»", previous: "«" } },
        columns: [
            { data: "kode_perangkat" },
            { data: "total_uji" },
            { data: "total_lulus" },
            { data: "rata_error_persen", render: (v) => v ?? "-" },
            { data: "terakhir_uji", render: (v) => v || "-" },
        ],
    });
    return reportCalDataTable;
}

function renderReportTablesAsDataTable(data) {
    latestSensorReport = data.sensor_summary || [];
    latestCalibrationReport = data.calibration_summary || [];

    const sensorApi = ensureReportSensorDataTable();
    if (sensorApi) {
        sensorApi.clear();
        sensorApi.rows.add(latestSensorReport);
        sensorApi.draw(false);
    }

    const calApi = ensureReportCalDataTable();
    if (calApi) {
        calApi.clear();
        calApi.rows.add(latestCalibrationReport);
        calApi.draw(false);
    }
}

function renderCalibrationHistoryAsDataTable(items) {
    const api = ensureCalHistoryDataTable();
    if (api) {
        api.clear();
        api.rows.add(items || []);
        api.draw(false);
        return;
    }
    // Fallback to manual render
    renderCalibrationHistory(items);
}

function bindEvents() {
    document.getElementById("refresh-overview-btn")?.addEventListener("click", () => {
        loadOverviewAndDevices().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("apply-actuator-btn")?.addEventListener("click", async () => {
        try {
            await applyManualControl();
            await loadOverviewAndDevices();
        } catch (error) {
            showAlert(error.message, "danger");
        }
    });

    document.getElementById("relayToggle")?.addEventListener("change", updateToggleStatusText);
    document.getElementById("pumpToggle")?.addEventListener("change", updateToggleStatusText);

    document.getElementById("btn-user-refresh")?.addEventListener("click", () => {
        loadUsers().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("btn-user-baru")?.addEventListener("click", () => {
        openUserModal();
    });

    document.getElementById("btn-user-simpan")?.addEventListener("click", () => {
        saveUserFromModal();
    });

    document.getElementById("btn-device-baru")?.addEventListener("click", () => {
        openDeviceModal();
    });

    document.getElementById("btn-device-simpan")?.addEventListener("click", () => {
        saveDeviceFromModal();
    });

    document.getElementById("vendor-device-form")?.addEventListener("submit", (event) => {
        event.preventDefault();
        saveDeviceFromModal();
    });

    document.getElementById("vendor-user-form")?.addEventListener("submit", (event) => {
        event.preventDefault();
        saveUserFromModal();
    });

    document.getElementById("device-search-btn")?.addEventListener("click", () => {
        loadDevicesTable().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("quick-error-btn")?.addEventListener("click", calculateQuickError);

    document.getElementById("cal-device-select")?.addEventListener("change", () => {
        loadPhSensorsForSelectedDevice().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("cal-start-btn")?.addEventListener("click", () => {
        startCalibrationSession().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("cal-buffer4-btn")?.addEventListener("click", () => {
        saveCalibrationBuffer("/calibrations/ph/buffer-4", "cal-buffer4-value", 4.0).catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("cal-buffer7-btn")?.addEventListener("click", () => {
        saveCalibrationBuffer("/calibrations/ph/buffer-7", "cal-buffer7-value", 7.0).catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("cal-finish-btn")?.addEventListener("click", () => {
        finishCalibrationSession().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("efektivitas-form")?.addEventListener("submit", (event) => {
        saveEffectivenessTest(event).catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("efektivitas-refresh-btn")?.addEventListener("click", () => {
        loadEffectivenessTests().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("efektivitas-device-select")?.addEventListener("change", () => {
        loadEffectivenessTests().catch((error) => showAlert(error.message, "danger"));
    });

    document.getElementById("load-report-btn")?.addEventListener("click", () => {
        loadReportSummary().catch((error) => showAlert(error.message, "danger"));
    });

    // PDF & Excel export buttons
    document.getElementById("export-sensor-pdf-btn")?.addEventListener("click", () => {
        exportPdf("laporan_sensor_vendor.pdf", latestSensorReport, "Laporan Ringkasan Sensor - Tanahara Biomat",
            ["kode_sensor", "nama_sensor", "total_data", "rata_nilai", "min_nilai", "max_nilai", "terakhir_data"],
            getReportFilterMetadata());
    });

    document.getElementById("export-sensor-excel-btn")?.addEventListener("click", () => {
        exportExcel("laporan_sensor_vendor.xlsx", latestSensorReport, "Ringkasan Sensor", getReportFilterMetadata());
    });

    document.getElementById("export-cal-pdf-btn")?.addEventListener("click", () => {
        exportPdf("laporan_kalibrasi_vendor.pdf", latestCalibrationReport, "Laporan Ringkasan Kalibrasi pH - Tanahara Biomat",
            ["kode_perangkat", "total_uji", "total_lulus", "rata_error_persen", "terakhir_uji"],
            getReportFilterMetadata());
    });

    document.getElementById("export-cal-excel-btn")?.addEventListener("click", () => {
        exportExcel("laporan_kalibrasi_vendor.xlsx", latestCalibrationReport, "Ringkasan Kalibrasi", getReportFilterMetadata());
    });
}

async function loadReportSummary() {
    const kode = document.getElementById("report-device-select")?.value || "";
    const dariRaw = document.getElementById("report-from")?.value || "";
    const sampaiRaw = document.getElementById("report-to")?.value || "";

    const query = new URLSearchParams();
    if (kode) query.set("kode_perangkat", kode);
    if (dariRaw) query.set("dari", `${dariRaw.replace("T", " ")}:00`);
    if (sampaiRaw) query.set("sampai", `${sampaiRaw.replace("T", " ")}:00`);

    const data = await apiFetch(`/vendor/reports/summary?${query.toString()}`);
    renderReportTablesAsDataTable(data);
}

async function loadCalibrationHistory() {
    const kode = document.getElementById("cal-device-select")?.value || "";
    const query = kode ? `?kode_perangkat=${encodeURIComponent(kode)}&limit=50&page=1` : "?limit=50&page=1";
    const result = await apiFetch(`/calibrations/ph/history${query}`);
    renderCalibrationHistoryAsDataTable(result.items || []);
}

async function loadEffectivenessTests() {
    const device = getSelectedEffectivenessDevice();
    const query = new URLSearchParams({ limit: "100", page: "1" });

    if (device.idPerangkat > 0) {
        query.set("id_perangkat", String(device.idPerangkat));
    }

    if (device.kodePerangkat) {
        query.set("kode_perangkat", device.kodePerangkat);
    }

    const result = await apiFetch(`/vendor/effectiveness-tests?${query.toString()}`);
    const items = result.items || [];
    const body = document.getElementById("efektivitas-body");
    if (!body) return;

    if (items.length === 0) {
        body.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4">Belum ada data uji efektivitas.</td></tr>';
        return;
    }

    body.innerHTML = items.map((t) => {
        const msError = Number(t.soil_moisture_error).toFixed(2);

        return `
            <tr>
                <td>${t.tanggal_uji}</td>
                <td><span class="font-mono small">${t.kode_perangkat}</span></td>
                <td>${Number(t.soil_moisture_standar).toFixed(2)}%</td>
                <td>${Number(t.soil_moisture_iot).toFixed(2)}%</td>
                <td class="font-mono">${msError}%</td>
                <td>${t.soil_moisture_status === 'success' ? '<span class="badge bg-success-tb">Berhasil</span>' : '<span class="badge text-bg-danger">Gagal</span>'}</td>
                <td>
                    <button class="btn btn-outline-danger btn-sm btn-efektivitas-delete" data-id="${t.id}" title="Hapus">
                        <i class="bi bi-trash"></i>
                    </button>
                </td>
            </tr>
        `;
    }).join("");

    bindEfektivitasDeleteHandlers();
}

function bindEfektivitasDeleteHandlers() {
    const body = document.getElementById("efektivitas-body");
    if (!body || body.dataset.efektivitasBound === "1") return;
    body.dataset.efektivitasBound = "1";

    body.addEventListener("click", async (event) => {
        const btn = event.target.closest(".btn-efektivitas-delete");
        if (!btn) return;

        const id = parseInt(btn.getAttribute("data-id") || "0", 10);
        if (!id) return;
        if (!window.confirm("Hapus data uji efektivitas ini?")) return;

        try {
            await apiFetch(`/vendor/effectiveness-tests/${id}`, { method: "DELETE", body: {} });
            showAlert("Data uji efektivitas berhasil dihapus.", "success");
            await loadEffectivenessTests();
        } catch (error) {
            showAlert(error.message, "danger");
        }
    });
}

async function saveEffectivenessTest(event) {
    event.preventDefault();

    const device = getSelectedEffectivenessDevice();
    const tanggalUji = document.getElementById("efektivitas-tanggal")?.value || "";
    const msStandar = document.getElementById("efektivitas-ms-standar")?.value || "";
    const msIot = document.getElementById("efektivitas-ms-iot")?.value || "";

    if ((!device.idPerangkat && !device.kodePerangkat) || !tanggalUji) {
        showAlert("Pilih perangkat dan tanggal uji.", "warning");
        return;
    }

    if (!msStandar) {
        showAlert("Isi nilai standar moisture.", "warning");
        return;
    }

    const btn = document.getElementById("efektivitas-simpan-btn");
    if (btn) { btn.disabled = true; btn.textContent = "Menyimpan..."; }

    try {
        const body = { tanggal_uji: tanggalUji };
        if (device.idPerangkat > 0) { body.id_perangkat = device.idPerangkat; }
        if (device.kodePerangkat) { body.kode_perangkat = device.kodePerangkat; }
        if (msStandar) { body.soil_moisture_standar = parseFloat(msStandar); body.soil_moisture_iot = parseFloat(msIot || 0); }

        await apiFetch("/vendor/effectiveness-tests", { method: "POST", body });
        showAlert("Data uji efektivitas berhasil disimpan.", "success");

        document.getElementById("efektivitas-form").reset();
        document.getElementById("efektivitas-tanggal").value = new Date().toISOString().slice(0, 10);
        await loadEffectivenessTests();
    } catch (error) {
        showAlert(error.message, "danger");
    } finally {
        if (btn) { btn.disabled = false; btn.textContent = "Simpan Hasil Uji"; }
    }
}

async function initializeDashboard() {
    if (!checkVendorSession()) return;
    attachSidebarToggle();
    bindEvents();
    updateToggleStatusText();
    updateCalibrationUI();

    ensureUsersDataTable();
    ensureDevicesDataTable();
    ensureCalHistoryDataTable();
    ensureReportSensorDataTable();
    ensureReportCalDataTable();

    await loadOverviewAndDevices();
    await loadUsers();
    await loadDevicesTable();

    // Fix: trigger sensor pH select load on init
    await loadPhSensorsForSelectedDevice().catch(() => {});
    await loadCalibrationHistory();
    const tanggalInput = document.getElementById("efektivitas-tanggal");
    if (tanggalInput && !tanggalInput.value) {
        tanggalInput.value = new Date().toISOString().slice(0, 10);
    }
    await loadEffectivenessTests();
    await loadReportSummary();

    window.setTimeout(adjustVendorTableLayouts, 100);
}

window.addEventListener("load", () => {
    initializeDashboard().catch((error) => {
        showAlert(error.message, "danger");
    });
});

window.addEventListener("resize", () => {
    window.clearTimeout(window.__vendorTableResizeTimer);
    window.__vendorTableResizeTimer = window.setTimeout(adjustVendorTableLayouts, 120);
});
