#include <Arduino.h>

// =========================================================================
// TEST: Penyiraman Otomatis + Sensor pH
// ESP-32 + YL-69 + Relay 1 Channel + pH-4502C
// =========================================================================

#define PIN_RELAY     26  // GPIO ke IN relay
#define PIN_YL69_AO   35  // Analog Input YL-69
#define PIN_PH_PO     34  // Analog Input pH-4502C

// ─── Threshold & Konfigurasi ───────────────────────────────
const float MOISTURE_ON  = 40.0;   // Pompa ON saat < 40%
const float MOISTURE_OFF = 70.0;   // Pompa OFF saat >= 70%
const int   STABIL_COUNT = 3;      // Stabilisasi 3x cycle
const int   HISTORY_MAX  = 3;

// ─── Kalibrasi YL-69 ──────────────────────────────────────
const int YL69_DRY = 4095; 
const int YL69_WET = 1200; 

// ─── Kalibrasi pH (Default Standar, Sesuaikan dengan Serial Monitor) ──
// pH = (Voltage - Offset) / Slope
// Rumus: pH 7.0 ≈ 2.5V, pH 4.0 ≈ 3.2V (untuk modul ini)
const float PH_OFFSET = 2.56;  // Voltase saat pH 7.0 (Netral) - Ganti ini setelah kalibrasi
const float PH_SLOPE  = -0.18; // Slope negatif (karena voltase turun saat pH naik/asam)

// ─── State ─────────────────────────────────────────────────
float moistureHistory[HISTORY_MAX];
int   historyIndex = 0;
int   historyCount = 0;
int   dryStreak    = 0;
bool  pumpOn       = false;

unsigned long lastReadTime = 0;
const unsigned long readInterval = 3000; 

void setup() {
  Serial.begin(115200);
  delay(2000);

  Serial.println("\n========================================");
  Serial.println("  TEST: Penyiraman + Sensor pH");
  Serial.println("  ESP-32 + YL-69 + pH-4502C + Relay");
  Serial.println("========================================");
  
  pinMode(PIN_RELAY, OUTPUT);
  digitalWrite(PIN_RELAY, HIGH); // Relay OFF

  for (int i = 0; i < HISTORY_MAX; i++) moistureHistory[i] = 0;
}

void loop() {
  if (millis() - lastReadTime >= readInterval) {
    lastReadTime = millis();

    // 1. Baca YL-69
    int rawMoist = analogRead(PIN_YL69_AO);
    float moisture = map(rawMoist, YL69_DRY, YL69_WET, 0, 100);
    if (moisture < 0) moisture = 0;
    if (moisture > 100) moisture = 100;

    // 2. Baca pH-4502C (Averaging 10 sampel)
    float phValue = readPH();

    // Simpan history moisture
    moistureHistory[historyIndex] = moisture;
    historyIndex = (historyIndex + 1) % HISTORY_MAX;
    if (historyCount < HISTORY_MAX) historyCount++;

    // Hitung rata-rata moisture
    float avg = 0;
    for (int i = 0; i < historyCount; i++) avg += moistureHistory[i];
    avg /= historyCount;

    // ── Logika Pompa ──
    if (!pumpOn) {
      if (avg < MOISTURE_ON) {
        dryStreak++;
        if (dryStreak >= STABIL_COUNT) setPump(true);
      } else {
        dryStreak = 0;
      }
    } else {
      dryStreak = 0;
      if (avg >= MOISTURE_OFF) setPump(false);
    }

    // ── Tampilkan Data ke Serial ──
    Serial.printf("[DATA] Moisture: %.1f%% (Avg: %.1f%%) | pH: %.2f | Volt pH: %.3fV\n", 
                  moisture, avg, phValue, getPHVoltage());
    Serial.printf("       Raw YL69=%d | Heap: %d bytes\n\n", rawMoist, ESP.getFreeHeap());
  }
}

float readPH() {
  const int samples = 20;
  long sum = 0;
  int val;

  for (int i = 0; i < samples; i++) {
    sum += analogRead(PIN_PH_PO);
    delay(2); 
  }

  // Konversi ke Voltase (ESP32 12-bit, 3.3V)
  float voltage = (sum / (float)samples) * (3.3 / 4095.0);

  // Hitung pH
  // Rumus dasar: pH = (V - Offset) / Slope + 7.0
  // Karena slope biasanya negatif untuk modul ini, kita gunakan rumus linier sederhana:
  float ph = 7.0 + ((voltage - PH_OFFSET) / PH_SLOPE);

  if (ph < 0) ph = 0;
  if (ph > 14) ph = 14;

  return ph;
}

float getPHVoltage() {
  int raw = analogRead(PIN_PH_PO);
  return raw * (3.3 / 4095.0);
}

void setPump(bool state) {
  pumpOn = state;
  if (state) {
    Serial.println("💧 POMPA ON");
    delay(500); // Stabilisasi
    digitalWrite(PIN_RELAY, LOW);
  } else {
    Serial.println("🛑 POMPA OFF");
    digitalWrite(PIN_RELAY, HIGH);
  }
  
  delay(100);
  Serial.printf("       [RELAY] Pin: %s\n", digitalRead(PIN_RELAY) == LOW ? "LOW (ON)" : "HIGH (OFF)");
}
