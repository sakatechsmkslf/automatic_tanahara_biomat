#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <DHT.h>

// =========================================================================
// KONFIGURASI WIFI & API
// =========================================================================
const char* WIFI_SSID = "Lab Komputer 2";
const char* WIFI_PASS = "@labkomputer2";
const char* API_BASE = "https://tanahara.my.id/api/v1";

const char* KODE_PERANGKAT = "DEV-ATIN-001";
const char* DEVICE_TOKEN = "1a2e8085fa02c823916f7caf6aaff82d44332badede274dfedacfade1db14851";
const char* FIRMWARE_VERSI = "v1.0.2";

// =========================================================================
// KONFIGURASI PIN & SENSOR
// =========================================================================
#define PIN_PH_PO     34  // Analog Input untuk pH-4502C
#define PIN_YL69_AO   35  // Analog Input untuk YL-69
#define PIN_DHT       27  // Digital Input untuk DHT-22
#define DHTTYPE       DHT22
#define PIN_RELAY     26  // Digital Output untuk Relay 5V (Pompa Air)

DHT dht(PIN_DHT, DHTTYPE);

// =========================================================================
// KALIBRASI pH-4502C
// =========================================================================
const bool PH_CALIBRATION_MODE = false;  // FALSE untuk operasional normal

// Nilai voltase buffer (sesuaikan jika pH tidak akurat)
const float volt_ph7 = 2.56;  // Voltase saat pH 7.0
const float volt_ph4 = 3.30;  // Voltase saat pH 4.0

float phSlope = 0;
float phIntercept = 0;

// Konstanta YL-69 (Kelembaban Tanah)
const int YL69_DRY = 4095; 
const int YL69_WET = 1200; 

unsigned long lastSendTime = 0;
const unsigned long sendInterval = 5000; 

// ─── Safety Timeout ─────────────────────────────────────────
unsigned long lastServerContact = 0;       
const unsigned long SAFETY_TIMEOUT_MS = 30000; 
bool safetyKillActive = false;             
int cycleCount = 0;                        
int dhtFailCount = 0;                      

void setup() {
  Serial.begin(115200);
  delay(1000);

  Serial.println("\n========================================");
  Serial.println("   Automatic Tanahara Biomat ESP-32");
  Serial.println("   Firmware: " + String(FIRMWARE_VERSI));
  Serial.println("========================================");
  Serial.printf("Free heap: %d bytes\n", ESP.getFreeHeap());

  // Cek reset reason
  esp_reset_reason_t reason = esp_reset_reason();
  if (reason != ESP_RST_POWERON && reason != ESP_RST_SW) {
    Serial.println("⚠️ ESP32 RESTART TIDAK NORMAL (Kemungkinan Power Drop)");
  }

  // Inisialisasi Pin
  pinMode(PIN_PH_PO, INPUT);
  pinMode(PIN_YL69_AO, INPUT);
  pinMode(PIN_RELAY, OUTPUT);
  digitalWrite(PIN_RELAY, HIGH); // Default pompa mati (Active LOW)

  Serial.println("[RELAY] Pin 26 diset HIGH (pompa MATI)");

  dht.begin();

  // Hitung rumus pH
  phSlope = (7.0 - 4.0) / (volt_ph7 - volt_ph4);
  phIntercept = 7.0 - (phSlope * volt_ph7);
  Serial.printf("[pH] Slope=%.4f, Intercept=%.4f\n", phSlope, phIntercept);

  // Koneksi WiFi
  WiFi.begin(WIFI_SSID, WIFI_PASS);
  Serial.print("[WiFi] Menghubungkan ke ");
  Serial.println(WIFI_SSID);

  int wifiTimeout = 0;
  while (WiFi.status() != WL_CONNECTED && wifiTimeout < 20) {
    delay(500);
    Serial.print(".");
    wifiTimeout++;
  }

  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("\n[WiFi] Gagal terhubung! Restarting...");
    ESP.restart();
  }

  Serial.println("\n[WiFi] Terhubung!");
  Serial.printf("[WiFi] IP: %s | RSSI: %d dBm\n", WiFi.localIP().toString().c_str(), WiFi.RSSI());

  lastServerContact = millis();
}

void loop() {
  if (millis() - lastSendTime >= sendInterval) {
    lastSendTime = millis();
    cycleCount++;

    Serial.printf("\n========== CYCLE #%d ========== (Free heap: %d bytes)\n", cycleCount, ESP.getFreeHeap());

    // Pastikan WiFi terhubung
    if (WiFi.status() != WL_CONNECTED) {
      Serial.println("[WiFi] Terputus! Reconnecting...");
      WiFi.reconnect();
      delay(3000);
      if (WiFi.status() != WL_CONNECTED) {
        Serial.println("[WiFi] Masih terputus, lanjut ke cycle berikutnya");
        return;
      }
      lastServerContact = millis();
    }

    // 1. Baca Kelembaban Tanah (YL-69)
    int rawMoisture = analogRead(PIN_YL69_AO);
    float moisturePercent = map(rawMoisture, YL69_DRY, YL69_WET, 0, 100);
    if (moisturePercent < 0) moisturePercent = 0;
    if (moisturePercent > 100) moisturePercent = 100;
    Serial.printf("[YL-69] Raw=%d | Moisture=%.1f%%\n", rawMoisture, moisturePercent);

    // 2. Baca Suhu & Kelembaban Udara (DHT-22)
    float temp = dht.readTemperature();
    float hum = dht.readHumidity();
    
    if (isnan(temp) || isnan(hum)) {
      dhtFailCount++;
      Serial.printf("[DHT22] Gagal baca! (fail streak: %d)\n", dhtFailCount);
      temp = 0; hum = 0;
      // Auto-recovery jika gagal terlalu sering
      if (dhtFailCount >= 10) {
        Serial.println("[DHT22] 10x gagal, re-init sensor...");
        dhtFailCount = 0;
        dht.begin();
        delay(2000);
      }
    } else {
      dhtFailCount = 0;
      Serial.printf("[DHT22] Suhu=%.1f°C | Hum=%.1f%%\n", temp, hum);
    }

    // 3. Baca pH Air (pH-4502C)
    const int PH_SAMPLES = 20;
    const int PH_TRIM = 4;
    int buf[PH_SAMPLES], tempPh;
    for(int i=0; i<PH_SAMPLES; i++) {
      buf[i] = analogRead(PIN_PH_PO);
      delay(10);
    }
    // Sorting
    for(int i=0; i<PH_SAMPLES-1; i++) {
      for(int j=i+1; j<PH_SAMPLES; j++) {
        if(buf[i] > buf[j]) {
          tempPh = buf[i];
          buf[i] = buf[j];
          buf[j] = tempPh;
        }
      }
    }
    long avgPh = 0;
    for(int i=PH_TRIM; i<PH_SAMPLES-PH_TRIM; i++) {
      avgPh += buf[i];
    }
    float rawPh = avgPh / (float)(PH_SAMPLES - 2 * PH_TRIM);
    float voltagePh = rawPh * (3.3 / 4095.0);
    float phValue = (phSlope * voltagePh) + phIntercept;
    if (phValue < 0) phValue = 0;
    if (phValue > 14) phValue = 14;

    if (PH_CALIBRATION_MODE) {
      Serial.printf("[pH] CALIBRATION MODE | RawAvg=%.1f | Volt=%.4fV | pH=%.2f\n", rawPh, voltagePh, phValue);
    } else {
      Serial.printf("[pH] RawAvg=%.1f | Volt=%.4fV | pH=%.2f\n", rawPh, voltagePh, phValue);
    }

    // 4. Kirim Data Sensor ke Server
    sendSensorData(moisturePercent, rawMoisture, temp, hum, phValue, voltagePh);

    // 5. Cek Perintah Pompa & Relay dari Web Dashboard
    fetchActuatorStatus();

    // 6. Safety Timeout
    unsigned long elapsed = millis() - lastServerContact;
    if (elapsed > SAFETY_TIMEOUT_MS) {
      if (!safetyKillActive) {
        Serial.printf("[SAFETY] TIMEOUT! %lums tanpa kontak server → pompa MATI\n", elapsed);
        digitalWrite(PIN_RELAY, HIGH); // Matikan pompa
        safetyKillActive = true;
      }
    }
  }
}

// =========================================================================
// FUNGSI KOMUNIKASI HTTP
// =========================================================================

void sendSensorData(float moist, int rawMoist, float temp, float hum, float ph, float rawPhVolt) {
  HTTPClient http;
  String url = String(API_BASE) + "/sensors/readings";
  http.begin(url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.setTimeout(5000);

  StaticJsonDocument<512> doc;
  doc["kode_perangkat"] = KODE_PERANGKAT;
  JsonArray sensors = doc.createNestedArray("sensors");

  JsonObject s1 = sensors.createNestedObject();
  s1["kode_sensor"] = "YL69";
  s1["nilai_olah"] = moist;
  s1["nilai_raw"] = rawMoist;

  if (temp > 0) {
    JsonObject s2 = sensors.createNestedObject();
    s2["kode_sensor"] = "DHT22";
    s2["nilai_olah"] = temp;
  }

  if (hum > 0) {
    JsonObject s3 = sensors.createNestedObject();
    s3["kode_sensor"] = "DHT22_HUM";
    s3["nilai_olah"] = hum;
  }

  JsonObject s4 = sensors.createNestedObject();
  s4["kode_sensor"] = "PH4502C";
  s4["nilai_olah"] = ph;
  s4["nilai_raw"] = rawPhVolt;

  String requestBody;
  serializeJson(doc, requestBody);

  Serial.println("[HTTP] POST /sensors/readings...");
  int httpResponseCode = http.POST(requestBody);

  if (httpResponseCode == 200 || httpResponseCode == 201) {
    lastServerContact = millis();
    String response = http.getString();
    // Potong response jika terlalu panjang agar serial tidak lag
    Serial.printf("[HTTP] POST OK (%d): %s\n", httpResponseCode, response.length() > 100 ? response.substring(0, 100).c_str() : response.c_str());
  } else if (httpResponseCode > 0) {
    Serial.printf("[HTTP] POST Error (%d): %s\n", httpResponseCode, http.getString().c_str());
  } else {
    Serial.printf("[HTTP] POST Failed: %s\n", http.errorToString(httpResponseCode).c_str());
  }
  http.end();
}

void fetchActuatorStatus() {
  HTTPClient http;
  String url = String(API_BASE) + "/devices/" + KODE_PERANGKAT + "/status";
  http.begin(url);
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.setTimeout(5000);

  Serial.println("[HTTP] GET /devices/status...");
  int httpResponseCode = http.GET();

  if (httpResponseCode == 200) {
    lastServerContact = millis();
    String payload = http.getString();
    StaticJsonDocument<1024> doc;
    DeserializationError error = deserializeJson(doc, payload);

    if (!error) {
      bool isSuccess = doc["berhasil"];
      if (isSuccess) {
        int pumpState = doc["data"]["actuator"]["pump_state"];
        int relayState = doc["data"]["actuator"]["relay_1"];

        Serial.printf("[ACTUATOR] pump_state=%d | relay_1=%d\n", pumpState, relayState);

        // Relay menyala jika pump_state ATAU relay_1 = 1
        bool shouldActivate = (pumpState == 1 || relayState == 1);

        if (shouldActivate) {
          if (safetyKillActive) {
            Serial.println("[ACTUATOR] Safety timeout di-reset, pompa dikontrol ulang oleh server");
            safetyKillActive = false;
          }
          Serial.println("[RELAY] MENYALA (LOW) — pompa ON");
          digitalWrite(PIN_RELAY, LOW);
          delay(200); // Delay stabilisasi
          Serial.printf("[RELAY] Pin 26 state: %s\n", digitalRead(PIN_RELAY) == LOW ? "LOW (ON)" : "HIGH (OFF)");
        } else {
          Serial.println("[RELAY] MATI (HIGH) — pompa OFF");
          digitalWrite(PIN_RELAY, HIGH);
        }
      } else {
        Serial.println("[ACTUATOR] Server response: berhasil=false");
      }
    } else {
      Serial.printf("[ACTUATOR] JSON parse error: %s\n", error.c_str());
    }
  } else if (httpResponseCode > 0) {
    Serial.printf("[HTTP] GET Error (%d): %s\n", httpResponseCode, http.getString().c_str());
  } else {
    Serial.printf("[HTTP] GET Failed: %s\n", http.errorToString(httpResponseCode).c_str());
  }
  http.end();
}
