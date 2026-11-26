// Copy this file to config.h (same folder) and fill in your values.
// config.h is ignored by git so your Wi-Fi password and device key are never pushed.
#pragma once

// Wi-Fi network the laptop running XAMPP is on (ESP32 only supports 2.4 GHz networks).
#define WIFI_SSID     "YourWiFiName"
#define WIFI_PASSWORD "YourWiFiPassword"

// From the website: Ring settings > Pair ring. Use the laptop's IPv4 address, not localhost.
#define SERVER_URL "http://192.168.1.10/formloop/ring/api/ingest.php"
#define DEVICE_KEY "paste-the-40-character-key-here"

// Force sensitive resistor calibration (raw 0-4095 ADC readings).
// Open the Serial Monitor at 115200 baud: it prints the raw value. Note it with the ring
// resting (FSR_RAW_REST) and squeezed as hard as you can (FSR_RAW_FULL).
#define FSR_RAW_REST 150
#define FSR_RAW_FULL 3300
