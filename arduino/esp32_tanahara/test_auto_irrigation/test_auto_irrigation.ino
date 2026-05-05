#include <Arduino.h>

// =========================================================================
// TEST: Penyiraman Otomatis - ESP32 + YL-69 + Relay 1 Channel
// TANPA WiFi/API — logika lokal langsung di ESP32
// =========================================================================

#define PIN_RELAY     26  // GPIO ke IN relay 1 channel
#define PIN_YL69_AO   35  // Analog Input YL-69

// ─── Threshold ──────────────────────────────────────────────
const float MOISTURE_ON   = 40.0;   // Pompa ON saat rata-rata < 40%
const float MOISTURE_OFF  = 70.0;   // Pompa OFF saat rata-rata >= 70% (hysteresis)
const int   STABIL_COUNT  = 3;      // 3x bacaan berturut-turun < 40%
const int   HISTORY_MAX   = 3;      // Rata-rata 3 bacaan terakhir

// ─── Kalibrasi YL-69 ───────────────────────────────────────
const int YL69_DRY = 4095; // Sensor di udara (100% kering)
const int YL69_WET = 1200; // Sensor direndam (100% basah)

// ─── State ──────────────────────────────────────────────────
float moistureHistory[HISTORY_MAX];
int   historyIndex = 0;
int   historyCount = 0;
int   dryStreak    = 0;
bool  pumpOn       = false;

unsigned long lastReadTime = 0;
const unsigned long readInterval = 3000; // Baca sensor tiap 3 detik

void setup() {
  Serial.begin(115200);
  delay(2000);

  Serial.println("\n========================================");
  Serial.println("  TEST: Penyiraman Otomatis");
  Serial.println("  ESP-32 + YL-69 + Relay 1 Channel");
  Serial.println("========================================");
  Serial.printf("Threshold ON : < %.0f%% (rata-rata %d cycle)\n", MOISTURE_ON, STABIL_COUNT);
  Serial.printf("Threshold OFF: >= %.0f%% (hysteresis)\n", MOISTURE_OFF);
  Serial.printf("Baca sensor  : tiap %lu detik\n\n", readInterval / 1000);

  pinMode(PIN_RELAY, OUTPUT);
  digitalWrite(PIN_RELAY, HIGH); // Relay OFF (Active LOW)

  // Init history
  for (int i = 0; i < HISTORY_MAX; i++) moistureHistory[i] = 0;
}

void loop() {
  if (millis() - lastReadTime >= readInterval) {
    lastReadTime = millis();

    // Baca YL-69
    int raw = analogRead(PIN_YL69_AO);
    float moisture = map(raw, YL69_DRY, YL69_WET, 0, 100);
    if (moisture < 0) moisture = 0;
    if (moisture > 100) moisture = 100;

    // Simpan ke history
    moistureHistory[historyIndex] = moisture;
    historyIndex = (historyIndex + 1) % HISTORY_MAX;
    if (historyCount < HISTORY_MAX) historyCount++;

    // Hitung rata-rata
    float avg = 0;
    for (int i = 0; i < historyCount; i++) avg += moistureHistory[i];
    avg /= historyCount;

    // ── Logika Pompa ──
    if (!pumpOn) {
      // ── Coba MENYALAKAN pompa ──
      if (avg < MOISTURE_ON) {
        dryStreak++;
        Serial.printf("[MOISTURE] %.1f%% (avg: %.1f%%) | Dry streak: %d/%d\n", moisture, avg, dryStreak, STABIL_COUNT);
        if (dryStreak >= STABIL_COUNT) {
          setPump(true);
        }
      } else {
        if (dryStreak > 0) {
          Serial.printf("[MOISTURE] %.1f%% (avg: %.1f%%) | Dry streak RESET\n", moisture, avg);
        }
        dryStreak = 0;
      }
    } else {
      // ── Coba MEMATIKAN pompa ──
      dryStreak = 0;
      if (avg >= MOISTURE_OFF) {
        setPump(false);
        Serial.printf("[MOISTURE] %.1f%% (avg: %.1f%%) | >= %.0f%%, pompa OFF\n", moisture, avg, MOISTURE_OFF);
      } else {
        Serial.printf("[MOISTURE] %.1f%% (avg: %.1f%%) | Pompa tetap ON (belum >= %.0f%%)\n", moisture, avg, MOISTURE_OFF);
      }
    }

    Serial.printf("         Raw=%d | Free heap: %d bytes\n\n", raw, ESP.getFreeHeap());
  }
}

void setPump(bool state) {
  pumpOn = state;

  if (state) {
    Serial.println("╔══════════════════════════════════════╗");
    Serial.println("║   💧 POMPA ON — Penyiraman Aktif!  ║");
    Serial.println("╚══════════════════════════════════════╝");
    
    // Delay kecil untuk mengurangi inrush current spike
    delay(500);
    digitalWrite(PIN_RELAY, LOW); // Active LOW
  } else {
    Serial.println("╔══════════════════════════════════════╗");
    Serial.println("║   🛑 POMPA OFF — Tanah Cukup Lembab ║");
    Serial.println("╚══════════════════════════════════════╝");
    digitalWrite(PIN_RELAY, HIGH);
  }

  delay(100);
  Serial.printf("         Pin 26: %s (%s) | Free heap: %d bytes\n", 
    digitalRead(PIN_RELAY) == LOW ? "LOW" : "HIGH", pumpOn ? "ON" : "OFF", ESP.getFreeHeap());
  
  // Heartbeat monitoring 10 detik pertama setelah relay ON
  if (state) {
    for (int i = 0; i < 5; i++) {
      delay(2000);
      Serial.printf("         [HEARTBEAT] %ds | Heap: %d | Pin: %s\n", 
        (i+1)*2, ESP.getFreeHeap(), digitalRead(PIN_RELAY) == LOW ? "LOW (ON)" : "HIGH (OFF)");
    }
  }
}
