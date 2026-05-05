<?php
$spec = [
  'openapi' => '3.0.3',
  'info' => [
    'title' => 'Tanahara API',
    'version' => '1.0.0',
    'description' => 'API sistem monitoring tanaman cerdas berbasis IoT (ESP32). Mendukung autentikasi vendor (session/cookie) dan perangkat (Bearer token).'
  ],
  'servers' => [['url' => '/api/v1', 'description' => 'Lokal']],
  'tags' => [
    ['name' => 'General', 'description' => 'Health check & info API'],
    ['name' => 'Auth Vendor', 'description' => 'Login/logout vendor via session'],
    ['name' => 'Auth Perangkat', 'description' => 'Registrasi & autentikasi perangkat IoT'],
    ['name' => 'Vendor Dashboard', 'description' => 'Overview & manajemen sistem vendor'],
    ['name' => 'Manajemen User', 'description' => 'CRUD user oleh vendor'],
    ['name' => 'Manajemen Perangkat', 'description' => 'Kelola perangkat IoT'],
    ['name' => 'Sensor', 'description' => 'Data sensor & pembacaan'],
    ['name' => 'Aktuator', 'description' => 'Kontrol relay & pompa'],
    ['name' => 'Pertumbuhan', 'description' => 'Log data pertumbuhan tanaman'],
    ['name' => 'Kalibrasi pH', 'description' => 'Proses kalibrasi sensor pH dua titik'],
    ['name' => 'Dashboard', 'description' => 'Ringkasan dashboard user/vendor'],
  ],
  'components' => [
    'securitySchemes' => [
      'BearerToken' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'Token perangkat IoT'],
      'SessionCookie' => ['type' => 'apiKey', 'in' => 'cookie', 'name' => 'PHPSESSID', 'description' => 'Session login vendor/user'],
    ],
    'schemas' => [
      'SuccessResponse' => ['type'=>'object','properties'=>['berhasil'=>['type'=>'boolean','example'=>true],'pesan'=>['type'=>'string'],'data'=>['type'=>'object']]],
      'ErrorResponse' => ['type'=>'object','properties'=>['berhasil'=>['type'=>'boolean','example'=>false],'pesan'=>['type'=>'string'],'error_kode'=>['type'=>'string']]],
      'PaginationMeta' => ['type'=>'object','properties'=>['page'=>['type'=>'integer'],'limit'=>['type'=>'integer'],'total'=>['type'=>'integer'],'total_page'=>['type'=>'integer']]],
    ],
  ],
];

function ok($desc, $props=[]) {
  $r = ['200'=>['description'=>$desc,'content'=>['application/json'=>['schema'=>['$ref'=>'#/components/schemas/SuccessResponse']]]]];
  return $r;
}
function created($desc) {
  return ['201'=>['description'=>$desc,'content'=>['application/json'=>['schema'=>['$ref'=>'#/components/schemas/SuccessResponse']]]]];
}
function errs(...$codes) {
  $r = [];
  $map = ['401'=>'Unauthorized','403'=>'Forbidden','404'=>'Not Found','409'=>'Conflict','422'=>'Validation Error','500'=>'Server Error'];
  foreach($codes as $c) $r[(string)$c] = ['description'=>$map[$c]??'Error','content'=>['application/json'=>['schema'=>['$ref'=>'#/components/schemas/ErrorResponse']]]];
  return $r;
}
function jp($props) { return ['content'=>['application/json'=>['schema'=>['type'=>'object','properties'=>$props]]]]; }

$paths = [];

// GET /
$paths['/'] = ['get'=>['tags'=>['General'],'summary'=>'Info API','description'=>'Menampilkan informasi dasar API v1 beserta daftar semua endpoint yang tersedia.','responses'=>ok('Info API')]];

// GET /health
$paths['/health'] = ['get'=>['tags'=>['General'],'summary'=>'Health Check','description'=>'Mengecek apakah layanan API berjalan normal. Berguna untuk monitoring uptime.','responses'=>ok('API sehat')]];

// GET /db/ping
$paths['/db/ping'] = ['get'=>['tags'=>['General'],'summary'=>'Database Ping','description'=>'Memverifikasi koneksi database MySQL aktif dan responsif.','responses'=>array_merge(ok('DB aktif'),errs(500))]];

// POST /vendor/login
$paths['/vendor/login'] = ['post'=>['tags'=>['Auth Vendor'],'summary'=>'Login Vendor','description'=>'Autentikasi vendor dengan username & password. Mengembalikan session cookie dan CSRF token untuk request selanjutnya.','requestBody'=>jp(['username'=>['type'=>'string','example'=>'admin'],'password'=>['type'=>'string','example'=>'secret123']]),'responses'=>array_merge(ok('Login berhasil'),errs(401,422))]];

// POST /vendor/logout
$paths['/vendor/logout'] = ['post'=>['tags'=>['Auth Vendor'],'summary'=>'Logout Vendor','description'=>'Menghancurkan session vendor aktif dan menghapus cookie.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'X-CSRF-TOKEN','in'=>'header','required'=>true,'schema'=>['type'=>'string']]],'responses'=>array_merge(ok('Logout berhasil'),errs(403))]];

// GET /vendor/me
$paths['/vendor/me'] = ['get'=>['tags'=>['Auth Vendor'],'summary'=>'Info Vendor Aktif','description'=>'Mengambil data profil vendor yang sedang login beserta CSRF token baru.','security'=>[['SessionCookie'=>[]]],'responses'=>array_merge(ok('Session aktif'),errs(401,403))]];

// GET /vendor/dashboard/overview
$paths['/vendor/dashboard/overview'] = ['get'=>['tags'=>['Vendor Dashboard'],'summary'=>'Overview Dashboard Vendor','description'=>'Ringkasan statistik: total perangkat (online/offline/maintenance), total user, jumlah pembacaan sensor 24 jam terakhir, dan kalibrasi 7 hari terakhir.','security'=>[['SessionCookie'=>[]]],'responses'=>array_merge(ok('Ringkasan dashboard'),errs(401,403))]];

// GET /vendor/system/users
$paths['/vendor/system/users'] = [
  'get'=>['tags'=>['Manajemen User'],'summary'=>'Daftar User','description'=>'Mengambil daftar semua user dengan pagination dan pencarian. Vendor dapat melihat semua user dalam sistem.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'page','in'=>'query','schema'=>['type'=>'integer','default'=>1]],['name'=>'limit','in'=>'query','schema'=>['type'=>'integer','default'=>20]],['name'=>'search','in'=>'query','schema'=>['type'=>'string'],'description'=>'Cari username/nama/email']],'responses'=>array_merge(ok('Data user'),errs(401,403,422))],
  'post'=>['tags'=>['Manajemen User'],'summary'=>'Tambah User Baru','description'=>'Membuat akun user baru. Mendukung upload foto profil via multipart/form-data.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['username'=>['type'=>'string'],'email'=>['type'=>'string','format'=>'email'],'password'=>['type'=>'string','minLength'=>6],'nama_lengkap'=>['type'=>'string'],'no_telepon'=>['type'=>'string'],'alamat'=>['type'=>'string'],'nama_role'=>['type'=>'string','enum'=>['user','vendor'],'default'=>'user'],'status_akun'=>['type'=>'string','enum'=>['aktif','nonaktif','ditangguhkan'],'default'=>'aktif']]),'responses'=>array_merge(created('User dibuat'),errs(401,403,409,422))]
];

// PATCH/DELETE /vendor/system/users/{id}
$paths['/vendor/system/users/{id_user}'] = [
  'patch'=>['tags'=>['Manajemen User'],'summary'=>'Update User','description'=>'Memperbarui data user. Hanya field yang dikirim yang akan diubah (partial update).','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'id_user','in'=>'path','required'=>true,'schema'=>['type'=>'integer']]],'requestBody'=>jp(['username'=>['type'=>'string'],'email'=>['type'=>'string'],'nama_lengkap'=>['type'=>'string'],'password'=>['type'=>'string'],'status_akun'=>['type'=>'string','enum'=>['aktif','nonaktif','ditangguhkan']],'nama_role'=>['type'=>'string','enum'=>['user','vendor']]]),'responses'=>array_merge(ok('User diperbarui'),errs(401,403,404,409,422))],
  'delete'=>['tags'=>['Manajemen User'],'summary'=>'Hapus User','description'=>'Menghapus user secara permanen. Vendor tidak bisa menghapus akun sendiri atau vendor utama (id=1).','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'id_user','in'=>'path','required'=>true,'schema'=>['type'=>'integer']],['name'=>'X-CSRF-TOKEN','in'=>'header','required'=>true,'schema'=>['type'=>'string']]],'responses'=>array_merge(ok('User dihapus'),errs(401,403,404,422))]
];

// GET /vendor/system/devices
$paths['/vendor/system/devices'] = ['get'=>['tags'=>['Manajemen Perangkat'],'summary'=>'Daftar Perangkat','description'=>'Mengambil semua perangkat IoT terdaftar dengan pagination, pencarian, dan filter status.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'page','in'=>'query','schema'=>['type'=>'integer','default'=>1]],['name'=>'limit','in'=>'query','schema'=>['type'=>'integer','default'=>20]],['name'=>'search','in'=>'query','schema'=>['type'=>'string']],['name'=>'status','in'=>'query','schema'=>['type'=>'string','enum'=>['online','offline','maintenance']]]],'responses'=>array_merge(ok('Data perangkat'),errs(401,403))]];

// PATCH /vendor/system/devices/{kode}/status
$paths['/vendor/system/devices/{kode_perangkat}/status'] = ['patch'=>['tags'=>['Manajemen Perangkat'],'summary'=>'Update Status Perangkat','description'=>'Mengubah status perangkat (online/offline/maintenance) secara manual oleh vendor.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'path','required'=>true,'schema'=>['type'=>'string'],'example'=>'DEV-TANA-001'],['name'=>'X-CSRF-TOKEN','in'=>'header','required'=>true,'schema'=>['type'=>'string']]],'requestBody'=>jp(['status_perangkat'=>['type'=>'string','enum'=>['online','offline','maintenance']]]),'responses'=>array_merge(ok('Status diperbarui'),errs(401,403,404,422))]];

// GET /vendor/reports/summary
$paths['/vendor/reports/summary'] = ['get'=>['tags'=>['Vendor Dashboard'],'summary'=>'Laporan Ringkasan','description'=>'Ringkasan statistik sensor (rata-rata, min, max) dan kalibrasi per perangkat. Bisa difilter berdasarkan kode perangkat dan rentang waktu.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'query','schema'=>['type'=>'string']],['name'=>'dari','in'=>'query','schema'=>['type'=>'string','format'=>'date-time'],'description'=>'Format: Y-m-d H:i:s'],['name'=>'sampai','in'=>'query','schema'=>['type'=>'string','format'=>'date-time']]],'responses'=>array_merge(ok('Laporan ringkasan'),errs(401,403,422))]];

// POST /devices/register
$paths['/devices/register'] = ['post'=>['tags'=>['Auth Perangkat'],'summary'=>'Registrasi Perangkat Baru','description'=>'Mendaftarkan perangkat IoT baru. Otomatis membuat API token dan memasang sensor default (YL69, DHT22, DHT22_HUM, PH4502C). Token hanya ditampilkan sekali.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['kode_perangkat'=>['type'=>'string','example'=>'DEV-TANA-001','description'=>'Format: ENV-OWNER-SEQ'],'nama_perangkat'=>['type'=>'string'],'id_user_pemilik'=>['type'=>'integer'],'lokasi_perangkat'=>['type'=>'string'],'esp_chip_id'=>['type'=>'string'],'firmware_versi'=>['type'=>'string']]),'responses'=>array_merge(created('Perangkat terdaftar'),errs(401,403,409,422))]];

// POST /devices/auth
$paths['/devices/auth'] = ['post'=>['tags'=>['Auth Perangkat'],'summary'=>'Autentikasi Perangkat','description'=>'Verifikasi token perangkat IoT. Digunakan ESP32 saat boot untuk memvalidasi kredensial sebelum mengirim data.','requestBody'=>jp(['kode_perangkat'=>['type'=>'string'],'token'=>['type'=>'string']]),'responses'=>array_merge(ok('Auth berhasil'),errs(401,422))]];

// POST /devices/telemetry
$paths['/devices/telemetry'] = ['post'=>['tags'=>['Auth Perangkat'],'summary'=>'Kirim Telemetry','description'=>'Mengirim data telemetry perangkat: status, firmware, baterai, tegangan, dan kualitas WiFi. Otomatis mengupdate terakhir_online.','security'=>[['BearerToken'=>[]]],'requestBody'=>jp(['status_perangkat'=>['type'=>'string','enum'=>['online','offline','maintenance'],'default'=>'online'],'firmware_versi'=>['type'=>'string'],'baterai_9v_persen'=>['type'=>'number','minimum'=>0,'maximum'=>100],'tegangan_baterai'=>['type'=>'number'],'kualitas_wifi_dbm'=>['type'=>'integer','minimum'=>-120,'maximum'=>0]]),'responses'=>array_merge(ok('Telemetry tersimpan'),errs(401,422))]];

// GET /devices/protected
$paths['/devices/protected'] = ['get'=>['tags'=>['Auth Perangkat'],'summary'=>'Test Endpoint Terlindungi','description'=>'Endpoint untuk menguji validitas token perangkat. Mengembalikan data perangkat yang terautentikasi.','security'=>[['BearerToken'=>[]]],'responses'=>array_merge(ok('Akses berhasil'),errs(401))]];

// GET /devices/{kode}/status
$paths['/devices/{kode_perangkat}/status'] = ['get'=>['tags'=>['Manajemen Perangkat'],'summary'=>'Status Detail Perangkat','description'=>'Mengambil status lengkap perangkat: info hardware, telemetry (baterai, WiFi), dan status aktuator (relay, pompa). Bisa diakses via token perangkat atau session.','security'=>[['BearerToken'=>[]],['SessionCookie'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'path','required'=>true,'schema'=>['type'=>'string']]],'responses'=>array_merge(ok('Status perangkat'),errs(401,403,404))]];

// GET /devices/{kode}/sensors
$paths['/devices/{kode_perangkat}/sensors'] = ['get'=>['tags'=>['Sensor'],'summary'=>'Daftar Sensor Terpasang','description'=>'Mengambil semua sensor yang terpasang pada perangkat, termasuk kalibrasi offset/skala dan status aktif.','security'=>[['BearerToken'=>[]],['SessionCookie'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'path','required'=>true,'schema'=>['type'=>'string']]],'responses'=>array_merge(ok('Sensor terpasang'),errs(401,403,404))]];

// POST /devices/{kode}/sensors/attach
$paths['/devices/{kode_perangkat}/sensors/attach'] = ['post'=>['tags'=>['Sensor'],'summary'=>'Pasang Sensor Baru','description'=>'Memasang jenis sensor baru ke perangkat. Satu jenis sensor hanya bisa dipasang sekali per perangkat.','security'=>[['BearerToken'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'path','required'=>true,'schema'=>['type'=>'string']]],'requestBody'=>jp(['kode_sensor'=>['type'=>'string','example'=>'YL69'],'label_sensor'=>['type'=>'string'],'pin_mcu'=>['type'=>'string','example'=>'GPIO34'],'aktif'=>['type'=>'integer','enum'=>[0,1],'default'=>1],'kalibrasi_offset'=>['type'=>'number','default'=>0],'kalibrasi_skala'=>['type'=>'number','default'=>1]]),'responses'=>array_merge(created('Sensor dipasang'),errs(401,403,404,409,422))]];

// PATCH /devices/{kode}/sensors/{id}
$paths['/devices/{kode_perangkat}/sensors/{id_sensor_terpasang}'] = ['patch'=>['tags'=>['Sensor'],'summary'=>'Update Sensor Terpasang','description'=>'Memperbarui konfigurasi sensor: label, pin MCU, kalibrasi offset/skala, atau status aktif.','security'=>[['BearerToken'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'path','required'=>true,'schema'=>['type'=>'string']],['name'=>'id_sensor_terpasang','in'=>'path','required'=>true,'schema'=>['type'=>'integer']]],'requestBody'=>jp(['label_sensor'=>['type'=>'string'],'pin_mcu'=>['type'=>'string'],'aktif'=>['type'=>'integer','enum'=>[0,1]],'kalibrasi_offset'=>['type'=>'number'],'kalibrasi_skala'=>['type'=>'number']]),'responses'=>array_merge(ok('Sensor diperbarui'),errs(401,403,404,422))]];

// POST /actuators/relay/state
$paths['/actuators/relay/state'] = ['post'=>['tags'=>['Aktuator'],'summary'=>'Set Status Relay','description'=>'Mengubah status relay perangkat (ON=1/OFF=0). Bisa diakses oleh perangkat (Bearer token) atau user/vendor (session).','security'=>[['BearerToken'=>[]],['SessionCookie'=>[]]],'requestBody'=>jp(['kode_perangkat'=>['type'=>'string','description'=>'Wajib jika pakai session'],'relay_1'=>['type'=>'integer','enum'=>[0,1]]]),'responses'=>array_merge(ok('Relay disimpan'),errs(401,403,404,422))]];

// POST /actuators/pump/state
$paths['/actuators/pump/state'] = ['post'=>['tags'=>['Aktuator'],'summary'=>'Set Status Pompa','description'=>'Mengubah status pompa air (ON/OFF) dengan durasi dalam detik (0-3600).','security'=>[['BearerToken'=>[]],['SessionCookie'=>[]]],'requestBody'=>jp(['kode_perangkat'=>['type'=>'string'],'pump_state'=>['type'=>'integer','enum'=>[0,1]],'durasi_detik'=>['type'=>'integer','minimum'=>0,'maximum'=>3600,'default'=>0]]),'responses'=>array_merge(ok('Pompa disimpan'),errs(401,403,404,422))]];

// POST /sensors/readings
$paths['/sensors/readings'] = [
  'post'=>['tags'=>['Sensor'],'summary'=>'Kirim Data Sensor (Batch)','description'=>'Mengirim satu atau lebih pembacaan sensor dari perangkat. Status nilai (normal/warning/kritis) dihitung otomatis berdasarkan threshold jika tidak dikirim.','security'=>[['BearerToken'=>[]]],'requestBody'=>jp(['kode_perangkat'=>['type'=>'string'],'sensors'=>['type'=>'array','items'=>['type'=>'object','properties'=>['kode_sensor'=>['type'=>'string','example'=>'YL69'],'nilai_olah'=>['type'=>'number','example'=>65.5],'nilai_raw'=>['type'=>'number'],'satuan'=>['type'=>'string'],'status_nilai'=>['type'=>'string','enum'=>['normal','warning','kritis']],'waktu_baca_perangkat'=>['type'=>'string','format'=>'date-time'],'sumber_data'=>['type'=>'string','enum'=>['api_perangkat','input_manual','simulasi'],'default'=>'api_perangkat'],'catatan'=>['type'=>'string','maxLength'=>200]]]]]),'responses'=>array_merge(created('Data tersimpan'),errs(401,422))],
  'get'=>['tags'=>['Sensor'],'summary'=>'Riwayat Data Sensor','description'=>'Mengambil riwayat pembacaan sensor dengan pagination dan filter (perangkat, jenis sensor, rentang waktu).','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'page','in'=>'query','schema'=>['type'=>'integer','default'=>1]],['name'=>'limit','in'=>'query','schema'=>['type'=>'integer','default'=>50]],['name'=>'kode_perangkat','in'=>'query','schema'=>['type'=>'string']],['name'=>'kode_sensor','in'=>'query','schema'=>['type'=>'string']],['name'=>'waktu_awal','in'=>'query','schema'=>['type'=>'string'],'description'=>'Y-m-d H:i:s'],['name'=>'waktu_akhir','in'=>'query','schema'=>['type'=>'string']]],'responses'=>array_merge(ok('Data sensor'),errs(401,403,422))]
];

// GET /sensors/latest
$paths['/sensors/latest'] = ['get'=>['tags'=>['Sensor'],'summary'=>'Data Sensor Terbaru','description'=>'Mengambil pembacaan terakhir setiap jenis sensor per perangkat. Berguna untuk menampilkan nilai real-time di dashboard.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'query','schema'=>['type'=>'string']],['name'=>'id_perangkat','in'=>'query','schema'=>['type'=>'integer']]],'responses'=>array_merge(ok('Data terbaru'),errs(401,403))]];

// POST /growth & GET /growth
$paths['/growth'] = [
  'post'=>['tags'=>['Pertumbuhan'],'summary'=>'Tambah Log Pertumbuhan','description'=>'Mencatat data pengamatan pertumbuhan tanaman: tinggi, jumlah daun, warna, fase, dan catatan.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['tanggal'=>['type'=>'string','format'=>'date','example'=>'2026-05-03'],'hari'=>['type'=>'integer','minimum'=>1,'maximum'=>10000],'tinggi'=>['type'=>'number','minimum'=>0,'maximum'=>1000,'description'=>'Tinggi tanaman (cm)'],'daun'=>['type'=>'integer','minimum'=>0,'description'=>'Jumlah daun'],'warna'=>['type'=>'string','enum'=>['hijau-segar','hijau-tua','hijau-muda','kuning','kecoklatan']],'fase'=>['type'=>'string','enum'=>['vegetatif-awal','vegetatif-aktif','generatif','dorman']],'catatan'=>['type'=>'string','maxLength'=>1000],'id_perangkat'=>['type'=>'integer'],'id_user'=>['type'=>'integer','description'=>'Hanya vendor bisa set user lain']]),'responses'=>array_merge(created('Data tersimpan'),errs(401,403,422))],
  'get'=>['tags'=>['Pertumbuhan'],'summary'=>'Riwayat Pertumbuhan','description'=>'Mengambil log pertumbuhan tanaman dengan pagination dan filter tanggal.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'page','in'=>'query','schema'=>['type'=>'integer','default'=>1]],['name'=>'limit','in'=>'query','schema'=>['type'=>'integer','default'=>50]],['name'=>'id_user','in'=>'query','schema'=>['type'=>'integer']],['name'=>'id_perangkat','in'=>'query','schema'=>['type'=>'integer']],['name'=>'dari','in'=>'query','schema'=>['type'=>'string','format'=>'date']],['name'=>'sampai','in'=>'query','schema'=>['type'=>'string','format'=>'date']]],'responses'=>array_merge(ok('Data pertumbuhan'),errs(401,403,422))]
];

// GET /dashboard/summary
$paths['/dashboard/summary'] = ['get'=>['tags'=>['Dashboard'],'summary'=>'Ringkasan Dashboard','description'=>'Data ringkasan untuk dashboard utama: info perangkat, telemetry, pembacaan sensor terakhir, dan status aktuator.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'kode_perangkat','in'=>'query','schema'=>['type'=>'string']]],'responses'=>array_merge(ok('Ringkasan dashboard'),errs(401,403,404))]];

// Kalibrasi pH
$paths['/calibrations/ph/start'] = ['post'=>['tags'=>['Kalibrasi pH'],'summary'=>'Mulai Sesi Kalibrasi','description'=>'Memulai sesi kalibrasi pH dua titik. Membuat ID sesi unik yang digunakan untuk langkah buffer-4, buffer-7, dan finish.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['kode_perangkat'=>['type'=>'string'],'id_sensor_terpasang'=>['type'=>'integer'],'metode'=>['type'=>'string','enum'=>['dua_titik'],'default'=>'dua_titik'],'catatan'=>['type'=>'string','maxLength'=>200]]),'responses'=>array_merge(created('Sesi dimulai'),errs(401,403,422))]];

$paths['/calibrations/ph/buffer-4'] = ['post'=>['tags'=>['Kalibrasi pH'],'summary'=>'Catat Buffer pH 4.0','description'=>'Mencatat pembacaan sensor pada larutan buffer pH 4.0. Menghitung error absolut dan persentase. Lulus jika error ≤5%.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['id_sesi'=>['type'=>'string'],'nilai_terbaca'=>['type'=>'number','description'=>'Nilai pH yang terbaca sensor'],'nilai_rujukan'=>['type'=>'number','default'=>4.0],'waktu_uji'=>['type'=>'string','format'=>'date-time'],'catatan'=>['type'=>'string']]),'responses'=>array_merge(created('Buffer 4 tersimpan'),errs(401,403,404,409,422))]];

$paths['/calibrations/ph/buffer-7'] = ['post'=>['tags'=>['Kalibrasi pH'],'summary'=>'Catat Buffer pH 7.0','description'=>'Mencatat pembacaan sensor pada larutan buffer pH 7.0. Sama seperti buffer-4, menghitung error dan status lulus.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['id_sesi'=>['type'=>'string'],'nilai_terbaca'=>['type'=>'number'],'nilai_rujukan'=>['type'=>'number','default'=>7.0],'waktu_uji'=>['type'=>'string','format'=>'date-time'],'catatan'=>['type'=>'string']]),'responses'=>array_merge(created('Buffer 7 tersimpan'),errs(401,403,404,409,422))]];

$paths['/calibrations/ph/finish'] = ['post'=>['tags'=>['Kalibrasi pH'],'summary'=>'Selesaikan Kalibrasi','description'=>'Menyelesaikan sesi kalibrasi. Menghitung kalibrasi_offset dan kalibrasi_skala dari dua titik buffer, lalu mengupdate sensor_terpasang.','security'=>[['SessionCookie'=>[]]],'requestBody'=>jp(['id_sesi'=>['type'=>'string'],'status_lulus'=>['type'=>'boolean','description'=>'Override status lulus (opsional)'],'catatan'=>['type'=>'string','maxLength'=>200]]),'responses'=>array_merge(ok('Kalibrasi selesai'),errs(401,403,404,409,422))]];

$paths['/calibrations/ph/history'] = ['get'=>['tags'=>['Kalibrasi pH'],'summary'=>'Riwayat Kalibrasi pH','description'=>'Mengambil riwayat uji kalibrasi sensor pH dengan pagination dan filter.','security'=>[['SessionCookie'=>[]]],'parameters'=>[['name'=>'page','in'=>'query','schema'=>['type'=>'integer','default'=>1]],['name'=>'limit','in'=>'query','schema'=>['type'=>'integer','default'=>50]],['name'=>'kode_perangkat','in'=>'query','schema'=>['type'=>'string']],['name'=>'id_sensor_terpasang','in'=>'query','schema'=>['type'=>'integer']],['name'=>'dari','in'=>'query','schema'=>['type'=>'string'],'description'=>'Y-m-d H:i:s'],['name'=>'sampai','in'=>'query','schema'=>['type'=>'string']]],'responses'=>array_merge(ok('Riwayat kalibrasi'),errs(401,403,422))]];

$spec['paths'] = $paths;
$json = json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
file_put_contents(__DIR__ . '/swagger.json', $json);
echo "swagger.json generated! (" . strlen($json) . " bytes)\n";
