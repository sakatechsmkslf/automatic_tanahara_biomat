#include <Arduino.h>

// =========================================================================
// TEST RELAY 1 CHANNEL + WATER PUMP
// File ini HANYA untuk testing hardware — bukan untuk production!
// =========================================================================

#define PIN_RELAY     26  // GPIO ESP32 terhubung ke IN relay
#define PIN_BUTTON    0   // Tombol BOOT ESP32 (built-in)

// State
bool relayOn = false;
unsigned long lastToggle = 0;
unsigned long cycleTime = 5000; // 5 detik ON, 5 detik OFF (auto mode)
bool autoMode = true;           // true = auto cycling, false = manual (tekan tombol)

void setup() {
  Serial.begin(115200);
  delay(2000);

  Serial.println("\n========================================");
  Serial.println("   ESP-32: Test Relay 1 Channel");
  Serial.println("   Tekan tombol BOOT untuk mode manual");
  Serial.println("========================================\n");

  pinMode(PIN_RELAY, OUTPUT);
  pinMode(PIN_BUTTON, INPUT_PULLUP); // Tombol BOOT = active LOW
  digitalWrite(PIN_RELAY, HIGH);     // Default: relay OFF (Active LOW)

  Serial.println("[RELAY] Pin 26 → HIGH (relay OFF)");
  Serial.println("[INFO] Auto mode: relay ON/OFF tiap 5 detik");
  Serial.println("[INFO] Tekan tombol BOOT untuk toggle manual\n");

  Serial.printf("Free heap: %d bytes\n", ESP.getFreeHeap());
}

void loop() {
  // Cek tombol BOOT
  if (digitalRead(PIN_BUTTON) == LOW) {
    autoMode = false;
    delay(300); // debounce
    toggleRelay();
    while (digitalRead(PIN_BUTTON) == LOW) { delay(50); } // tunggu lepas
  }

  // Auto mode: cycling setiap cycleTime
  if (autoMode && millis() - lastToggle >= cycleTime) {
    lastToggle = millis();
    toggleRelay();
  }

  delay(50);
}

void toggleRelay() {
  relayOn = !relayOn;

  if (relayOn) {
    Serial.printf("[RELAY] ON  (LOW)  | Waktu: %lu ms | Free heap: %d bytes\n", millis(), ESP.getFreeHeap());
    digitalWrite(PIN_RELAY, LOW);  // Relay ON (Active LOW)
  } else {
    Serial.printf("[RELAY] OFF (HIGH) | Waktu: %lu ms | Free heap: %d bytes\n", millis(), ESP.getFreeHeap());
    digitalWrite(PIN_RELAY, HIGH); // Relay OFF
  }

  // Verifikasi pin state
  delay(100);
  int pinState = digitalRead(PIN_RELAY);
  Serial.printf("[CHECK] Pin 26 state: %s (%s)\n",
    pinState == LOW ? "LOW" : "HIGH",
    pinState == LOW ? "ON" : "OFF"
  );
}
