// ─── State Profil ─────────────────────────────────────────
let usernameSaatIni = '';
let dataProfil = {};
let sedangEdit = false;

function ambilAuth() {
  return window.TANAHARA_AUTH || null;
}

function tampilkanToast(pesan) {
  const toast = document.getElementById('toast');
  const teksToast = document.getElementById('toast-text');
  if (!toast || !teksToast) return;

  teksToast.textContent = pesan;
  toast.classList.add('show');
  setTimeout(() => toast.classList.remove('show'), 3000);
}

function cekSesi() {
  const auth = ambilAuth();
  if (!auth || !auth.username) {
    window.location.href = 'login.php';
    return false;
  }

  usernameSaatIni = auth.username;
  const elemenUsername = document.getElementById('display-user');
  if (elemenUsername) elemenUsername.textContent = usernameSaatIni;
  return true;
}

function keluar() {
  const auth = ambilAuth();
  if (!auth || !auth.csrf) {
    window.location.href = 'login.php';
    return;
  }

  const formData = new URLSearchParams();
  formData.set('csrf_token', auth.csrf);

  fetch('auth/logout.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    body: formData.toString(),
  }).finally(() => {
    window.location.href = 'login.php';
  });
}

function muatProfil() {
  if (!window.TANAHARA_PROFILE) {
    tampilkanToast('Data profil tidak ditemukan. Silakan muat ulang halaman.');
    return;
  }

  dataProfil = { ...window.TANAHARA_PROFILE };
  renderTampilanProfil();
}

function renderTampilanProfil() {
  const namaProfil = document.getElementById('profile-name');
  const avatarProfil = document.getElementById('avatar-display');
  if (namaProfil) namaProfil.textContent = dataProfil.nama || '-';
  if (avatarProfil) {
    if (dataProfil.fotoUrl) {
      avatarProfil.innerHTML = `<img src="${dataProfil.fotoUrl}" alt="Foto Profil" style="width:100%;height:100%;object-fit:cover;border-radius:50%">`;
    } else {
      avatarProfil.textContent = dataProfil.avatar || '👤';
    }
  }

  const adalahVendor = (dataProfil.role || '').toLowerCase() === 'vendor';
  const badgePeran = document.getElementById('profile-role-badge');
  if (badgePeran) {
    badgePeran.innerHTML = `<span class="role-badge ${adalahVendor ? 'role-admin' : 'role-operator'}"><i class="bi ${adalahVendor ? 'bi-shield-check' : 'bi-person-check'}"></i>${dataProfil.role || 'User'}</span>`;
  }

  const gabungSejak = document.getElementById('profile-joined');
  if (gabungSejak) {
    gabungSejak.innerHTML = `<i class="bi bi-calendar3 me-1"></i> Bergabung sejak ${dataProfil.joinDate || '-'}`;
  }

  const vNama = document.getElementById('v-nama');
  const vUsername = document.getElementById('v-username');
  const vRole = document.getElementById('v-role');
  const vEmail = document.getElementById('v-email');
  const vTelp = document.getElementById('v-telp');
  const vLokasi = document.getElementById('v-lokasi');
  const vLokasiAlat = document.getElementById('v-lokasi-alat');

  if (vNama) vNama.textContent = dataProfil.nama || '-';
  if (vUsername) vUsername.textContent = dataProfil.username || usernameSaatIni || '-';
  if (vRole) vRole.textContent = dataProfil.role || '-';
  if (vEmail) vEmail.textContent = dataProfil.email || '-';
  if (vTelp) vTelp.textContent = dataProfil.telp || '-';
  if (vLokasi) vLokasi.textContent = dataProfil.lokasi || '-';
  if (vLokasiAlat) vLokasiAlat.textContent = dataProfil.lokasi || '-';

  const elemenUsername = document.getElementById('display-user');
  const usernameAktif = dataProfil.username || usernameSaatIni || '-';
  if (elemenUsername) elemenUsername.textContent = usernameAktif;
}

function ubahModeEdit() {
  sedangEdit = !sedangEdit;

  const viewEl = document.getElementById('view-section');
  const editEl = document.getElementById('edit-section');
  const tombolEdit = document.getElementById('btn-edit');

  if (!viewEl || !editEl || !tombolEdit) return;

  if (sedangEdit) {
    viewEl.classList.add('hide');
    editEl.classList.add('show');
    tombolEdit.innerHTML = '<i class="bi bi-eye"></i> Lihat Profil';

    document.getElementById('e-nama').value = dataProfil.nama || '';
    document.getElementById('e-username').value = dataProfil.username || usernameSaatIni || '';
    document.getElementById('e-email').value = dataProfil.email || '';
    document.getElementById('e-telp').value = dataProfil.telp || '';
    document.getElementById('e-lokasi').value = dataProfil.lokasi || '';
    const inputFoto = document.getElementById('e-foto');
    if (inputFoto) inputFoto.value = '';
    document.getElementById('e-pw-new').value = '';
    document.getElementById('e-pw-confirm').value = '';
  } else {
    viewEl.classList.remove('hide');
    editEl.classList.remove('show');
    tombolEdit.innerHTML = '<i class="bi bi-pencil-square"></i> Edit Profil';
  }
}

async function simpanProfil() {
  const auth = ambilAuth();
  if (!auth || !auth.csrf) {
    alert('Sesi tidak valid. Silakan login ulang.');
    window.location.href = 'login.php';
    return;
  }

  const nama = document.getElementById('e-nama').value.trim();
  const usernameBaru = document.getElementById('e-username').value.trim();
  const email = document.getElementById('e-email').value.trim();
  const telp = document.getElementById('e-telp').value.trim();
  const lokasi = document.getElementById('e-lokasi').value.trim();
  const inputFoto = document.getElementById('e-foto');
  const fileFoto = inputFoto && inputFoto.files ? inputFoto.files[0] : null;
  const passwordBaru = document.getElementById('e-pw-new').value;
  const konfirmasiPasswordBaru = document.getElementById('e-pw-confirm').value;

  if (!nama) {
    alert('Nama lengkap wajib diisi.');
    return;
  }

  if (!usernameBaru) {
    alert('Username wajib diisi.');
    return;
  }

  if (!email) {
    alert('Email wajib diisi.');
    return;
  }

  const formData = new FormData();
  formData.set('csrf_token', auth.csrf);
  formData.set('username', usernameBaru);
  formData.set('nama', nama);
  formData.set('email', email);
  formData.set('telp', telp);
  formData.set('lokasi', lokasi);
  formData.set('password_baru', passwordBaru);
  formData.set('konfirmasi_password_baru', konfirmasiPasswordBaru);
  if (fileFoto) {
    formData.set('foto_profile', fileFoto);
  }

  try {
    const respons = await fetch('auth/profile_update.php', {
      method: 'POST',
      body: formData,
    });

    const hasil = await respons.json();
    if (!respons.ok || !hasil.berhasil) {
      alert(hasil.pesan || 'Gagal menyimpan profil.');
      return;
    }

    dataProfil = {
      ...hasil.profil,
    };

    usernameSaatIni = dataProfil.username || usernameSaatIni;
    if (window.TANAHARA_AUTH) {
      window.TANAHARA_AUTH.username = usernameSaatIni;
    }

    window.TANAHARA_PROFILE = { ...dataProfil };
    renderTampilanProfil();
    if (sedangEdit) ubahModeEdit();
    tampilkanToast(hasil.pesan || 'Profil berhasil diperbarui.');
  } catch (error) {
    alert('Terjadi gangguan koneksi saat menyimpan profil.');
  }
}

window.addEventListener('load', () => {
  if (!cekSesi()) return;
  muatProfil();
});
    
