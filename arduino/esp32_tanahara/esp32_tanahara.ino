#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <DHT.h>
#include "soc/soc.h"
#include "soc/rtc_cntl_reg.h"
#include "esp_task_wdt.h"

// =========================================================================
// KONFIGURASI
// =========================================================================
const char* WIFI_SSID     = "Lab Komputer 2";
const char* WIFI_PASS     = "@labkomputer2";
const char* API_BASE      = "https://tanahara.my.id/api/v1";
const char* KODE_PERANGKAT = "DEV-ATIN-001";
const char* DEVICE_TOKEN  = "1a2e8085fa02c823916f7caf6aaff82d44332badede274dfedacfade1db14851";
const char* FIRMWARE_VERSI = "v1.4.1";

// =========================================================================
// PIN
// =========================================================================
#define PIN_PH    34
#define PIN_YL69  35
#define PIN_DHT   27
#define PIN_RELAY 26
#define DHTTYPE   DHT22

DHT dht(PIN_DHT, DHTTYPE);

// =========================================================================
// KALIBRASI pH
// =========================================================================
const float volt_ph7 = 2.59;
const float volt_ph4 = 3.30;
float phSlope = 0;
float phIntercept = 0;

// YL-69 — Kalibrasi 5 titik (piecewise linear, lebih akurat dari 2 titik)
const int CAL_POINTS = 5;
const int calADC[CAL_POINTS] = {4095, 3400, 2500, 1700, 1000};
const int calPCT[CAL_POINTS] = {0,    25,   50,   75,   100};

// Auto pump control — histeresis biar relay gak cepet rusak
const int DRY_PCT = 40;
const int WET_PCT = 50;
const int DRY_COUNT_MAX = 3;

// pH safety gate — jangan siram kalau pH tidak aman
const float PH_MIN_AMAN = 6.0;
const float PH_MAX_AMAN = 7.5;

// =========================================================================
// STATE
// =========================================================================
unsigned long lastCycleTime = 0;
const unsigned long CYCLE_INTERVAL = 5000;

unsigned long lastServerOK = 0;
const unsigned long SAFETY_TIMEOUT = 60000;

bool pumpIsOn = false;
unsigned long pumpOnSince = 0;
unsigned long pumpDurasiMs = 0;
unsigned long pumpAutoOffAt = 0;
bool pumpJustStarted = false;

const unsigned long PUMP_STABILIZE_MS = 3000;
unsigned long pumpStabilizeUntil = 0;

int cycle = 0;
int dhtFails = 0;
float lastGoodPh = 7.0;
int dryCount = 0;
bool pumpAuto = false;

// =========================================================================
// SETUP
// =========================================================================
void setup() {
  WRITE_PERI_REG(RTC_CNTL_BROWN_OUT_REG, 0);

  // Watchdog: reset otomatis jika loop hang >10 detik
  esp_task_wdt_config_t wdt_config = {
    .timeout_ms = 10000,
    .idle_core_mask = 0,
    .trigger_panic = true
  };
  esp_task_wdt_init(&wdt_config);
  esp_task_wdt_add(NULL);

  Serial.begin(115200);
  delay(500);

  Serial.println("\n========================================");
  Serial.println("  Tanahara ESP-32  v" + String(FIRMWARE_VERSI));
  Serial.println("========================================");

  pinMode(PIN_PH, INPUT);
  pinMode(PIN_YL69, INPUT);
  pinMode(PIN_RELAY, OUTPUT);
  digitalWrite(PIN_RELAY, HIGH);
  pumpIsOn = false;

  dht.begin();

  phSlope = (7.0 - 4.0) / (volt_ph7 - volt_ph4);
  phIntercept = 7.0 - (phSlope * volt_ph7);
  Serial.printf("[pH] V7=%.3f V4=%.3f slope=%.4f intercept=%.4f\n",
                volt_ph7, volt_ph4, phSlope, phIntercept);

  WiFi.begin(WIFI_SSID, WIFI_PASS);
  Serial.print("[WiFi] Connecting");
  for (int i = 0; i < 20 && WiFi.status() != WL_CONNECTED; i++) {
    delay(500);
    Serial.print(".");
  }
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println(" GAGAL! Restart...");
    ESP.restart();
  }
  Serial.printf("\n[WiFi] OK IP=%s RSSI=%d\n",
                WiFi.localIP().toString().c_str(), WiFi.RSSI());

  lastServerOK = millis();
  lastCycleTime = millis();
}

// =========================================================================
// BACA pH — skip total saat pompa ON (noise pompa + daya drop)
// =========================================================================
float bacaPH() {
  if (pumpIsOn) {
    return lastGoodPh;
  }

  const int N = 20, TRIM = 4;
  int buf[N];
  for (int i = 0; i < N; i++) {
    buf[i] = analogRead(PIN_PH);
    delay(10);
  }

  for (int i = 0; i < N - 1; i++)
    for (int j = i + 1; j < N; j++)
      if (buf[i] > buf[j]) { int t = buf[i]; buf[i] = buf[j]; buf[j] = t; }

  long sum = 0;
  for (int i = TRIM; i < N - TRIM; i++) sum += buf[i];
  float avg = sum / (float)(N - 2 * TRIM);
  float volt = avg * (3.3 / 4095.0);
  float ph = (phSlope * volt) + phIntercept;
  ph = constrain(ph, 0.0, 14.0);

  lastGoodPh = ph;

  Serial.printf("[pH] ADC=%.0f Volt=%.4f pH=%.2f\n", avg, volt, ph);
  return ph;
}

// =========================================================================
// BACA YL-69 — trimmed mean + multi-point calibration
// =========================================================================
float bacaYL69(int &rawOut) {
  const int N = 20, TRIM = 4;
  int buf[N];
  for (int i = 0; i < N; i++) {
    buf[i] = analogRead(PIN_YL69);
    delay(10);
  }

  // Sort ascending
  for (int i = 0; i < N - 1; i++)
    for (int j = i + 1; j < N; j++)
      if (buf[i] > buf[j]) { int t = buf[i]; buf[i] = buf[j]; buf[j] = t; }

  // Trimmed mean — buang 4 terkecil & 4 terbesar, rata-ratakan 12 sisanya
  long sum = 0;
  for (int i = TRIM; i < N - TRIM; i++) sum += buf[i];
  int avgRaw = sum / (N - 2 * TRIM);
  rawOut = avgRaw;

  // Multi-point calibration (piecewise linear)
  // calADC descending: 4095→1200, calPCT ascending: 0→100
  if (avgRaw >= calADC[0]) return 0.0;
  if (avgRaw <= calADC[CAL_POINTS - 1]) return 100.0;

  for (int i = 0; i < CAL_POINTS - 1; i++) {
    if (avgRaw <= calADC[i] && avgRaw >= calADC[i + 1]) {
      float pct = calPCT[i] + (float)(calADC[i] - avgRaw)
                  / (float)(calADC[i] - calADC[i + 1])
                  * (calPCT[i + 1] - calPCT[i]);
      return constrain(pct, 0.0, 100.0);
    }
  }

  return 0.0; // fallback — seharusnya tidak pernah sampai sini
}

// =========================================================================
// KONTROL POMPA — dengan stabilisasi daya
// =========================================================================
void setPompa(bool nyala) {
  if (nyala && cycle < 1) {
    Serial.printf("[POMPA] Boot wait — cycle %d/1\n", cycle);
    return;
  }

  if (nyala && !pumpIsOn) {
    Serial.printf("[POMPA] >>> ON (durasi=%lums)\n", pumpDurasiMs);
    digitalWrite(PIN_RELAY, LOW);
    pumpOnSince = millis();

    Serial.println("[POMPA] Stabilisasi daya 3 detik...");
    pumpStabilizeUntil = millis() + PUMP_STABILIZE_MS;
    pumpJustStarted = true;
    pumpIsOn = true;

    if (pumpDurasiMs > 0) {
      pumpAutoOffAt = millis() + pumpDurasiMs;
      Serial.printf("[POMPA] Auto-off dalam %lums\n", pumpDurasiMs);
    } else {
      pumpAutoOffAt = 0;
      Serial.println("[POMPA] Mode kontinyu (durasi=0)");
    }

    Serial.println("[POMPA] Stabilisasi async 3 detik — loop skip sampai stabil");

  } else if (!nyala && pumpIsOn) {
    Serial.println("[POMPA] >>> OFF");
    digitalWrite(PIN_RELAY, HIGH);
    pumpIsOn = false;
    pumpAutoOffAt = 0;
    pumpJustStarted = false;
  }
}

// =========================================================================
// PERIKSA AUTO-OFF TIMER
// =========================================================================
void cekAutoOff() {
  if (!pumpIsOn) return;
  if (pumpAutoOffAt == 0) return;

  if (millis() >= pumpAutoOffAt) {
    Serial.println("[POMPA] >>> OFF (timer durasi habis)");
    digitalWrite(PIN_RELAY, HIGH);
    pumpIsOn = false;
    pumpAutoOffAt = 0;
    pumpJustStarted = false;
  }
}

// =========================================================================
// AUTO POMPA — 3x kering berturut → ON, basah/pH tidak aman → OFF
// =========================================================================
void autoPompa(float moist, float ph) {
  if (pumpJustStarted) return;

  // ── OFF: matikan jika pH tidak aman ──
  if (pumpIsOn && (ph < PH_MIN_AMAN || ph > PH_MAX_AMAN)) {
    Serial.printf("[AUTO] >>> POMPA OFF (pH tidak aman: %.2f)\n", ph);
    pumpAuto = false;
    dryCount = 0;
    setPompa(false);
    return;
  }

  // ── OFF: matikan jika basah (selalu, override server + auto) ──
  if (pumpIsOn && moist >= WET_PCT) {
    Serial.printf("[AUTO] >>> POMPA OFF (basah >=%d%%) (moist=%.0f%%)\n", WET_PCT, moist);
    pumpAuto = false;
    dryCount = 0;
    setPompa(false);
    return;
  }

  // ── ON: 3x kering berturut (hanya jika pH aman) ──
  if (!pumpIsOn && moist < DRY_PCT) {
    if (ph < PH_MIN_AMAN || ph > PH_MAX_AMAN) {
      dryCount = 0;
      Serial.printf("[AUTO] Tunda penyiraman (pH tidak aman: %.2f)\n", ph);
      return;
    }
    dryCount++;
    Serial.printf("[AUTO] Kering #%d/%d (moist=%.0f%%, pH=%.2f)\n", dryCount, DRY_COUNT_MAX, moist, ph);
    if (dryCount >= DRY_COUNT_MAX) {
      Serial.println("[AUTO] >>> POMPA ON (3x kering berturut, pH aman)");
      pumpAuto = true;
      setPompa(true);
    }
    return;
  }

  // Reset counter jika basah
  if (!pumpIsOn && dryCount > 0 && moist >= DRY_PCT) {
    dryCount = 0;
    Serial.println("[AUTO] Basah, reset counter kering");
  }
}

// =========================================================================
// KIRIM DATA SENSOR
// =========================================================================
void kirimSensor(float moist, int rawMoist, float temp, float hum, float ph) {
  WiFiClientSecure client;
  client.setInsecure();
  HTTPClient http;

  http.begin(client, String(API_BASE) + "/sensors/readings");
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.addHeader("User-Agent", "ESP32-Tanahara/1.0");
  http.setTimeout(8000);

  StaticJsonDocument<512> doc;
  doc["kode_perangkat"] = KODE_PERANGKAT;
  JsonArray arr = doc.createNestedArray("sensors");

  JsonObject s1 = arr.createNestedObject();
  s1["kode_sensor"] = "YL69";
  s1["nilai_olah"] = moist;
  s1["nilai_raw"] = rawMoist;

  if (temp > 0) {
    JsonObject s2 = arr.createNestedObject();
    s2["kode_sensor"] = "DHT22";
    s2["nilai_olah"] = temp;
  }
  if (hum > 0) {
    JsonObject s3 = arr.createNestedObject();
    s3["kode_sensor"] = "DHT22_HUM";
    s3["nilai_olah"] = hum;
  }

  JsonObject s4 = arr.createNestedObject();
  s4["kode_sensor"] = "PH4502C";
  s4["nilai_olah"] = ph;

  String body;
  serializeJson(doc, body);

  int code = http.POST(body);
  if (code == 200 || code == 201) {
    lastServerOK = millis();
    Serial.printf("[POST] OK %d\n", code);
  } else if (code > 0) {
    Serial.printf("[POST] Err %d\n", code);
  } else {
    Serial.printf("[POST] Fail: %s\n", http.errorToString(code).c_str());
  }
  http.end();
}

// =========================================================================
// CEK STATUS POMPA DARI SERVER
// =========================================================================
void cekPompa() {
  WiFiClientSecure client;
  client.setInsecure();
  HTTPClient http;

  http.begin(client, String(API_BASE) + "/devices/" + KODE_PERANGKAT + "/status");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.addHeader("User-Agent", "ESP32-Tanahara/1.0");
  http.setTimeout(8000);

  int code = http.GET();
  if (code == 200) {
    lastServerOK = millis();
    StaticJsonDocument<1536> doc;
    if (!deserializeJson(doc, http.getString())) {
      if (doc["berhasil"]) {
        int pump = doc["data"]["actuator"]["pump_state"];
        int relay = doc["data"]["actuator"]["relay_1"];
        int durasi = doc["data"]["actuator"]["pump_durasi_detik"];

        Serial.printf("[SERVER] pump=%d relay=%d durasi=%d\n", pump, relay, durasi);

        if (durasi > 0) {
          pumpDurasiMs = (unsigned long)durasi * 1000UL;
        } else {
          pumpDurasiMs = 0;
        }

        bool perintahNyalakan = (pump == 1 || relay == 1);
        if (perintahNyalakan) {
          Serial.println("[SERVER] >>> EKSEKUSI POMPA ON");
          setPompa(true);
        } else {
          Serial.println("[SERVER] >>> EKSEKUSI POMPA OFF");
          setPompa(false);
        }
      }
    }
  } else {
    Serial.printf("[GET] %s\n", code > 0 ?
      String(code).c_str() : http.errorToString(code).c_str());
  }
  http.end();
}

// =========================================================================
// LOOP UTAMA
// =========================================================================
void loop() {
  esp_task_wdt_reset();

  unsigned long now = millis();

  cekAutoOff();

  if (now - lastCycleTime < CYCLE_INTERVAL) return;
  lastCycleTime = now;
  cycle++;

  if (cycle % 5 == 0) {
    Serial.printf("\n--- CYCLE %d --- (heap:%d)\n", cycle, ESP.getFreeHeap());
  }

  if (pumpJustStarted) {
    if (millis() < pumpStabilizeUntil) {
      return;
    }
    pumpJustStarted = false;
  }

  bool wifiOk = (WiFi.status() == WL_CONNECTED);
  if (!wifiOk) {
    Serial.println("[WiFi] Reconnecting...");
    WiFi.reconnect();
    delay(3000);
    wifiOk = (WiFi.status() == WL_CONNECTED);
    if (!wifiOk) Serial.println("[WiFi] Masih terputus, auto pump tetap jalan");
  }

  int rawMoist = 0;
  float moist = bacaYL69(rawMoist);
  Serial.printf("[YL69] Raw=%d Moist=%.1f%%\n", rawMoist, moist);

  float temp = dht.readTemperature();
  float hum = dht.readHumidity();
  if (isnan(temp) || isnan(hum)) {
    dhtFails++;
    Serial.printf("[DHT] Fail #%d\n", dhtFails);
    temp = 0; hum = 0;
    if (dhtFails >= 10) { dht.begin(); dhtFails = 0; delay(2000); }
  } else {
    dhtFails = 0;
    Serial.printf("[DHT] T=%.1f H=%.1f\n", temp, hum);
  }

  float ph = bacaPH();

  if (wifiOk) {
    esp_task_wdt_reset();
    kirimSensor(moist, rawMoist, temp, hum, ph);
    esp_task_wdt_reset();
    cekPompa();
  }

  autoPompa(moist, ph);

  if (millis() - lastServerOK > SAFETY_TIMEOUT && pumpIsOn) {
    Serial.println("[SAFETY] Server timeout — pompa OFF");
    pumpAuto = false;
    dryCount = 0;
    setPompa(false);
  }
}
