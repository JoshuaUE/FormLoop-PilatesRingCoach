/*
 * FormLoop Pilates ring firmware for the Seeed Studio XIAO ESP32 (C3, S3 or C6).
 *
 * Reads the force sensitive resistor (squeeze) and the GY-521 MPU-6050 (tilt), counts reps,
 * buzzes the coin vibration motor when a squeeze reaches the target, and sends everything
 * to the FormLoop website over Wi-Fi.
 *
 * Wiring (see firmware/README.md for details):
 *   FSR      -> D0/A0 through a 10 kΩ voltage divider
 *   MPU-6050 -> SDA = D4, SCL = D5, VCC = 3V3, GND = GND
 *   Motor    -> D2 through an NPN transistor / MOSFET with a flyback diode
 *
 * Board package: "esp32" by Espressif (Arduino Boards Manager). No extra libraries needed.
 */
#include <Arduino.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <Wire.h>
#include <math.h>

#include "config.h"

// ---------- pins ----------
const int PIN_FSR = A0;
const int PIN_MOTOR = D2;

// ---------- timing ----------
const uint32_t SAMPLE_INTERVAL_MS = 20;    // read sensors at 50 Hz
const uint32_t REPORT_SAMPLE_EVERY_MS = 100; // keep one reading every 100 ms (10 Hz) for the dashboard
const uint32_t SEND_INTERVAL_MS = 500;     // post a batch twice a second
const uint32_t HTTP_TIMEOUT_MS = 2000;

// ---------- rep detection ----------
const int REP_START_PCT = 15;          // squeeze above this starts a rep
const int REP_END_PCT = 8;             // and dropping below this ends it
const uint32_t REP_MIN_MS = 250;       // ignore twitches shorter than this
const uint32_t BUZZ_TARGET_MS = 180;   // short buzz when the target is reached
const uint32_t BUZZ_REMOTE_MS = 400;   // longer buzz for the dashboard's "Buzz ring" button

// ---------- MPU-6050 ----------
const uint8_t MPU_ADDR = 0x68;         // AD0 pin low or unconnected
const float ACCEL_LSB_PER_G = 16384.0f; // ±2 g range
const float GYRO_LSB_PER_DPS = 131.0f;  // ±250 °/s range
const float FILTER_ALPHA = 0.96f;       // complementary filter: trust the gyro short-term, the accelerometer long-term

// ---------- shared between the sensor loop and the network task ----------
struct Sample {
  uint32_t t;
  uint16_t raw;
  uint8_t force;
  float pitch;
  float roll;
  bool imuValid;
};

struct Rep {
  uint32_t id;
  uint32_t t;
  uint32_t duration;
  uint8_t peak;
  uint8_t tilt;
  bool imuValid;
};

const int MAX_SAMPLES = 60;   // 6 s of readings if the network stalls; older ones are dropped
const int MAX_REPS = 30;      // reps are kept until the server confirms them

Sample sampleBuffer[MAX_SAMPLES];
int sampleCount = 0;
Rep repQueue[MAX_REPS];
int repCount = 0;
SemaphoreHandle_t bufferLock;

volatile int targetForce = 60;   // updated from the server's reply
volatile int tiltLimit = 15;
volatile bool remoteBuzz = false;

char bootId[9];                  // random per power-on, so rep ids never repeat across restarts

// ---------- sensor state ----------
float gyroBiasX = 0, gyroBiasY = 0;
float pitch = 0, roll = 0;
float smoothedRaw = 0;
bool imuOk = false;
bool imuValid = false;
bool repImuValid = false;

uint32_t lastImuRetry = 0;
const uint32_t IMU_RETRY_MS = 5000;

bool inRep = false;
uint32_t repStart = 0, repCounter = 0;
uint8_t repPeak = 0, repTilt = 0;
bool repBuzzed = false;
uint32_t buzzUntil = 0;

// ================= MPU-6050 =================

void mpuWrite(uint8_t reg, uint8_t value) {
  Wire.beginTransmission(MPU_ADDR);
  Wire.write(reg);
  Wire.write(value);
  Wire.endTransmission();
}

bool mpuRead(int16_t &ax, int16_t &ay, int16_t &az, int16_t &gx, int16_t &gy) {
  Wire.beginTransmission(MPU_ADDR);
  Wire.write(0x3B);  // ACCEL_XOUT_H
  if (Wire.endTransmission(false) != 0) return false;
  if (Wire.requestFrom((int)MPU_ADDR, 14) != 14) return false;
  ax = (Wire.read() << 8) | Wire.read();
  ay = (Wire.read() << 8) | Wire.read();
  az = (Wire.read() << 8) | Wire.read();
  Wire.read(); Wire.read();  // temperature, unused
  gx = (Wire.read() << 8) | Wire.read();
  gy = (Wire.read() << 8) | Wire.read();
  Wire.read(); Wire.read();  // gyro z, unused
  return true;
}

bool setupImu() {
  Wire.begin();  // XIAO default pins: SDA = D4, SCL = D5
  Wire.setClock(400000);
  Wire.beginTransmission(MPU_ADDR);
  if (Wire.endTransmission() != 0) return false;

  mpuWrite(0x6B, 0x00);  // wake up
  mpuWrite(0x1A, 0x03);  // 44 Hz low-pass filter
  mpuWrite(0x1B, 0x00);  // gyro ±250 °/s
  mpuWrite(0x1C, 0x00);  // accel ±2 g
  delay(100);

  // Gyro bias: keep the ring still for the first second after power-on.
  long sumX = 0, sumY = 0;
  int good = 0;
  for (int i = 0; i < 200; i++) {
    int16_t ax, ay, az, gx, gy;
    if (mpuRead(ax, ay, az, gx, gy)) {
      sumX += gx;
      sumY += gy;
      good++;
    }
    delay(5);
  }
  if (good > 0) {
    gyroBiasX = (float)sumX / good;
    gyroBiasY = (float)sumY / good;
  }

  // Start the filter from the accelerometer so the first readings are already level.
  int16_t ax, ay, az, gx, gy;
  if (mpuRead(ax, ay, az, gx, gy)) {
    pitch = atan2f(-ax, sqrtf((float)ay * ay + (float)az * az)) * RAD_TO_DEG;
    roll = atan2f(ay, az) * RAD_TO_DEG;
  }
  return true;
}

void updateOrientation(float dt) {
  int16_t ax, ay, az, gx, gy;

  if (!imuOk || !mpuRead(ax, ay, az, gx, gy)) {
    imuValid = false;
    imuOk = false;

    if (!inRep &&
        millis() - lastImuRetry >= IMU_RETRY_MS) {

      lastImuRetry = millis();
      imuOk = setupImu();

      if (imuOk) {
        Serial.println("MPU-6050 reconnected.");
      } else {
        Serial.println("MPU-6050 unavailable.");
      }
    }

    return;
  }

  imuValid = true;

  dt = constrain(dt, 0.0f, 0.05f);

  float accelPitch =
      atan2f(-ax, sqrtf((float)ay * ay +
                       (float)az * az)) * RAD_TO_DEG;

  float accelRoll =
      atan2f(ay, az) * RAD_TO_DEG;

  float rateX =
      (gx - gyroBiasX) / GYRO_LSB_PER_DPS;

  float rateY =
      (gy - gyroBiasY) / GYRO_LSB_PER_DPS;

  roll = FILTER_ALPHA * (roll + rateX * dt)
       + (1 - FILTER_ALPHA) * accelRoll;

  pitch = FILTER_ALPHA * (pitch + rateY * dt)
        + (1 - FILTER_ALPHA) * accelPitch;
}

// ================= force sensor =================

uint8_t forcePercent(float raw) {
  float pct = (raw - FSR_RAW_REST) * 100.0f / (FSR_RAW_FULL - FSR_RAW_REST);
  if (pct < 0) pct = 0;
  if (pct > 100) pct = 100;
  return (uint8_t)lroundf(pct);
}

// ================= motor =================

void buzz(uint32_t durationMs) {
  buzzUntil = millis() + durationMs;
  digitalWrite(PIN_MOTOR, HIGH);
}

void updateMotor() {
  if (buzzUntil != 0 && (int32_t)(millis() - buzzUntil) >= 0) {
    digitalWrite(PIN_MOTOR, LOW);
    buzzUntil = 0;
  }
}

// ================= reps =================

void updateRep(uint32_t now, uint8_t force,
               uint8_t tilt) {

  if (!inRep && force >= REP_START_PCT) {
    inRep = true;
    repStart = now;
    repPeak = force;
    repTilt = imuValid ? tilt : 0;
    repBuzzed = false;
    repImuValid = imuValid;
  }

  if (!inRep) return;

  if (force > repPeak) {
    repPeak = force;
  }

  if (imuValid) {
    if (tilt > repTilt) {
      repTilt = tilt;
    }
  } else {
    repImuValid = false;
  }

  if (!repBuzzed && force >= targetForce) {
    buzz(BUZZ_TARGET_MS);
    repBuzzed = true;
  }

  if (force < REP_END_PCT) {
    inRep = false;

    uint32_t duration = now - repStart;

    if (duration < REP_MIN_MS) return;

    xSemaphoreTake(bufferLock, portMAX_DELAY);

    if (repCount < MAX_REPS) {
      repQueue[repCount++] = {
        ++repCounter,
        repStart,
        duration,
        repPeak,
        repTilt,
        repImuValid
      };
    } else {
      Serial.println("Warning: Rep queue is full.");
    }

    xSemaphoreGive(bufferLock);

    Serial.printf(
      "Rep %lu: peak %u%%, duration %lu ms, IMU %s\n",
      (unsigned long)repCounter,
      repPeak,
      (unsigned long)duration,
      repImuValid ? "VALID" : "INVALID"
    );
  }
}

// ================= network task =================

int jsonInt(const String &body, const char *key, int fallback) {
  int at = body.indexOf(key);
  if (at < 0) return fallback;
  at = body.indexOf(':', at);
  return at < 0 ? fallback : body.substring(at + 1).toInt();
}

void connectWifi() {
  if (WiFi.status() == WL_CONNECTED) return;
  Serial.printf("Connecting to Wi-Fi \"%s\"...\n", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  uint32_t started = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - started < 10000) {
    vTaskDelay(pdMS_TO_TICKS(250));
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.print("Wi-Fi connected, IP ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println("Wi-Fi failed; retrying in 5 s. Check the name and password, and that it is 2.4 GHz.");
  }
}

void networkTask(void *) {
  Sample samples[MAX_SAMPLES];
  Rep reps[MAX_REPS];
  String body;
  body.reserve(8192);

  for (;;) {
    vTaskDelay(pdMS_TO_TICKS(SEND_INTERVAL_MS));
    connectWifi();
    if (WiFi.status() != WL_CONNECTED) {
      vTaskDelay(pdMS_TO_TICKS(5000));
      continue;
    }

    // Copy the buffers so the sensor loop is never blocked by the network.
    xSemaphoreTake(bufferLock, portMAX_DELAY);
    int nSamples = sampleCount;
    int nReps = repCount;
    memcpy(samples, sampleBuffer, sizeof(Sample) * nSamples);
    memcpy(reps, repQueue, sizeof(Rep) * nReps);
    sampleCount = 0;  // readings are live data: if a send fails they are simply skipped
    xSemaphoreGive(bufferLock);

    body = "{\"now\":";
    body += millis();
    body += ",\"samples\":[";
    for (int i = 0; i < nSamples; i++) {
      char item[96];
      snprintf(item, sizeof(item), "%s{\"t\":%lu,\"raw\":%u,\"f\":%u,\"p\":%.1f,\"r\":%.1f}",
               i ? "," : "", (unsigned long)samples[i].t, samples[i].raw, samples[i].force, samples[i].pitch, samples[i].roll);
      body += item;
    }
    body += "],\"reps\":[";
    for (int i = 0; i < nReps; i++) {
      char item[160];

snprintf(
  item, sizeof(item),
  "%s{\"id\":\"%s-%lu\",\"t\":%lu,"
  "\"dur\":%lu,\"peak\":%u,\"tilt\":%u,"
  "\"imu_valid\":%s}",
  i ? "," : "",
  bootId,
  (unsigned long)reps[i].id,
  (unsigned long)reps[i].t,
  (unsigned long)reps[i].duration,
  reps[i].peak,
  reps[i].tilt,
  reps[i].imuValid ? "true" : "false"
);

body += item;
    }
    body += "]}";

    HTTPClient http;
    http.setTimeout(HTTP_TIMEOUT_MS);
    if (!http.begin(SERVER_URL)) {
      Serial.println("Bad SERVER_URL in config.h");
      continue;
    }
    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-Device-Key", DEVICE_KEY);
    int status = http.POST(body);
    String reply = status > 0 ? http.getString() : "";
    http.end();

    if (status == 200) {
      // Drop only the reps that were sent; new ones may have arrived meanwhile.
      xSemaphoreTake(bufferLock, portMAX_DELAY);
      int remaining = repCount - nReps;
      if (remaining > 0) memmove(repQueue, repQueue + nReps, sizeof(Rep) * remaining);
      repCount = remaining > 0 ? remaining : 0;
      xSemaphoreGive(bufferLock);

      targetForce = constrain(jsonInt(reply, "\"target\"", targetForce), 10, 100);
      tiltLimit = constrain(jsonInt(reply, "\"tilt_limit\"", tiltLimit), 5, 45);
      if (reply.indexOf("\"buzz\":true") >= 0) remoteBuzz = true;
    } else if (status == 401) {
      Serial.println("Server rejected DEVICE_KEY. Pair the ring again on the Ring settings page.");
    } else {
      Serial.printf("Send failed (%d). Is XAMPP running and SERVER_URL using the laptop's IP?\n", status);
    }
  }
}

// ================= setup / loop =================

void setup() {
  Serial.begin(115200);
  delay(300);

  pinMode(PIN_MOTOR, OUTPUT);
  digitalWrite(PIN_MOTOR, LOW);
  analogReadResolution(12);

  snprintf(bootId, sizeof(bootId), "%08lx", (unsigned long)esp_random());
  bufferLock = xSemaphoreCreateMutex();

  Serial.println("FormLoop ring starting. Keep the ring still while the gyro calibrates...");
  imuOk = setupImu();
  Serial.println(imuOk ? "MPU-6050 ready." : "MPU-6050 not found: check SDA=D4, SCL=D5, 3V3 and GND.");

  smoothedRaw = analogRead(PIN_FSR);
  buzz(120);  // short hello buzz: the motor works

  xTaskCreate(networkTask, "network", 8192, nullptr, 1, nullptr);
}

void loop() {
  static uint32_t lastSample = 0, lastReport = 0, lastPrint = 0;
  uint32_t now = millis();
  updateMotor();

  if (remoteBuzz) {
    remoteBuzz = false;
    buzz(BUZZ_REMOTE_MS);
  }

  if (now - lastSample < SAMPLE_INTERVAL_MS) {
    delay(1);
    return;
  }
  float dt = (now - lastSample) / 1000.0f;
  lastSample = now;

  updateOrientation(dt);
  smoothedRaw = 0.7f * smoothedRaw + 0.3f * analogRead(PIN_FSR);
  uint16_t raw = (uint16_t)lroundf(smoothedRaw);
  uint8_t force = forcePercent(smoothedRaw);
  uint8_t tilt = (uint8_t)min(180.0f, max(fabsf(pitch), fabsf(roll)));

  updateRep(now, force, tilt);

  if (now - lastReport >= REPORT_SAMPLE_EVERY_MS) {
    lastReport = now;
    xSemaphoreTake(bufferLock, portMAX_DELAY);
    if (sampleCount == MAX_SAMPLES) {  // network stalled: drop the oldest reading
      memmove(sampleBuffer, sampleBuffer + 1, sizeof(Sample) * (MAX_SAMPLES - 1));
      sampleCount--;
    }
    sampleBuffer[sampleCount++] = {
  now,
  raw,
  force,
  imuValid ? pitch : 0.0f,
  imuValid ? roll : 0.0f,
  imuValid
};
    xSemaphoreGive(bufferLock);
  }

  // Once a second, print values for calibration (Serial Monitor, 115200 baud).
  if (now - lastPrint >= 1000) {
    lastPrint = now;
    Serial.printf("FSR raw %u -> %u%% | pitch %.1f roll %.1f | target %d%% tilt limit %d\n",
                  raw, force, pitch, roll, (int)targetForce, (int)tiltLimit);
  }
}
