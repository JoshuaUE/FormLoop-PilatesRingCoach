WIFI_SSID = "DIRECT-xiao"
WIFI_PASSWORD = "joshua89"

# Optional fallback Wi-Fi networks, e.g. [("HomeWiFi", "password")]
WIFI_BACKUP_NETWORKS = [("esp32", "joshua89")]

# Laptop P2P-GO hotspot (p2p-wlan0-0) gateway IP -> Apache *:80
SERVER_URL = "http://192.168.50.1/formloop/auth-system/api/device.php"

DEVICE_UID = "esp32-cam-01"
DEVICE_TOKEN = "fl_6fea90b333eb7a094fa770440611c985"

# Hardware pins (AI-Thinker ESP32-CAM v03 - HC-SR04 + Dedicated IMU I2C, see docs/02-pin-map.md)
PIN_SDA = 14        # Dedicated I2C SDA (GY-521 MPU-6050)
PIN_SCL = 15        # Dedicated I2C SCL (GY-521 MPU-6050)
PIN_US_TRIG = 4     # HC-SR04 TRIG (onboard 47 kOhm pulldown keeps LOW at boot; 10 us pulse keeps flash LED off)
PIN_US_ECHO = 2     # HC-SR04 ECHO via 5V->3.3V resistor divider (idles LOW for safe flashing)
PIN_FSR = 12        # FSR402 (ADC2_CH5, 5.1 kOhm pulldown to GND keeps GPIO12 LOW at boot)
PIN_MOTOR = 13      # Coin vibration motor PWM (250 Hz, 50 Ohm + 100 uF cap)
# GPIO4 is now PIN_US_TRIG and initialized LOW (0) at boot so the flash LED stays dark
PIN_RED_LED = 33    # Onboard red LED (inverted logic; forced HIGH at boot to stay OFF)

# Bus, ultrasonic & power tuning for 103450 LiPo + 134N3P 5V Boost module
I2C_FREQ = 100000
US_TIMEOUT_US = 15000       # ~2.57 m max round-trip timeout inside 40 ms loop
US_MIN_PERIOD_MS = 60       # HC-SR04 datasheet minimum ping interval (~12.5-16.7 Hz updates)
US_MIN_MM = 20              # HC-SR04 minimum usable range (2 cm)
US_MAX_MM = 2500            # Maximum indoor ultrasonic range in mm
US_SPEED_MM_PER_US = 0.343  # Speed of sound at ~20 C (mm/us)
# All ESP32-CAM header analog pins belong to ADC2, which Wi-Fi locks 100% of the time.
# "digital" uses pure Pin.IN threshold detection (0 rest, 1400 / 65% squeezed) with zero ADC2 conflict;
# "rc_timing" or "adc2" remain available in sensors.py.
FSR_MODE = "digital"
FSR_DIGITAL_HIGH_RAW = 1400
FSR_DIGITAL_HIGH_PCT = 65.0
LOW_POWER_MODE = True
CPU_FREQ_HZ = 80000000      # 80 MHz minimum Wi-Fi clock reduces current spikes
WIFI_TX_POWER_DBM = 8.5     # Capped TX power prevents brownouts on 134N3P 5V boost
MOTOR_MAX_DUTY = 1023
MOTOR_SOFT_START_MS = 40
HEARTBEAT_ACTIVE_MS = 800
HEARTBEAT_IDLE_MS = 1500
