# FormLoop ring firmware

Runs on a Seeed Studio XIAO ESP32 (C3, S3 or C6). It reads the force sensitive resistor and the GY-521 MPU-6050, counts reps, buzzes the coin vibration motor, and sends everything to the website over Wi-Fi.

## Wiring

| Part | Connect to |
|---|---|
| Force sensitive resistor | One leg to **3V3**, the other leg to **D0 (A0)**. Also connect a **10 kΩ resistor from D0 to GND** (a voltage divider; without it the reading floats). |
| GY-521 MPU-6050 | **VCC → 3V3**, **GND → GND**, **SDA → D4**, **SCL → D5**. Leave AD0 unconnected (address 0x68). |
| Coin vibration motor | Don't power it straight from a pin. **D2 → 1 kΩ resistor → base of an NPN transistor** (2N2222 / S8050), emitter → GND, collector → motor (–), motor (+) → 3V3. Put a **diode (1N4148) across the motor**, stripe toward 3V3, to absorb the voltage spike when it switches off. |

The GY-521 board comes unsoldered: solder the header pins first, or the readings drop out.

## Setup

1. Install the **Arduino IDE**, then in **Boards Manager** install **esp32 by Espressif Systems**.
2. Select your board: **Tools → Board → esp32 → XIAO_ESP32C3** (or XIAO_ESP32S3 / XIAO_ESP32C6).
3. On the website, log in and open **Ring settings → Pair ring**. Copy the device key it shows.
4. In this folder, copy `config.example.h` to `config.h` and fill in:
   - `WIFI_SSID` and `WIFI_PASSWORD`: the same Wi-Fi as the laptop. The ESP32 only supports **2.4 GHz** networks.
   - `SERVER_URL`: replace `192.168.1.10` with the laptop's IPv4 address (run `ipconfig` in PowerShell).
   - `DEVICE_KEY`: the key from step 3.
5. Open `formloop_ring.ino`, then click **Upload**. Keep the ring still for the first second while the gyro calibrates. A short buzz means it started.

`config.h` is listed in `.gitignore`, so your Wi-Fi password and key are not pushed to GitHub.

## Calibrate the squeeze

Open **Tools → Serial Monitor** at **115200 baud**. Every second it prints the raw FSR value.

1. Note the value with the ring resting: put it in `FSR_RAW_REST`.
2. Squeeze as hard as you can and note the value: put it in `FSR_RAW_FULL`.
3. Upload again. Squeeze percentages on the dashboard now run from 0% (resting) to 100% (hardest squeeze).

## How it behaves

- Sensors are read 50 times a second; 10 readings a second are sent to the dashboard in batches every half second.
- A rep starts when the squeeze passes 15% and ends when it drops below 8%. Squeezes shorter than 0.25 s are ignored.
- When a squeeze reaches the **target** (set on the Ring settings page), the motor gives a short buzz.
- **Tilt** is the larger of pitch and roll. If a rep tilts past the **tilt limit**, the dashboard flags it.
- **Buzz ring** on the dashboard makes the motor give a longer buzz within about a second.
- If Wi-Fi drops, live readings are skipped, but reps are kept (up to 30) and sent once the connection is back.

## Troubleshooting

| Serial Monitor says | Fix |
|---|---|
| `Wi-Fi failed` | Check the name and password, and use a 2.4 GHz network. |
| `Send failed (-1)` | The ESP32 can't reach the laptop. Check `SERVER_URL` uses the laptop's IP, both are on the same Wi-Fi, and Windows Firewall allows **Apache HTTP Server** on private networks. |
| `Server rejected DEVICE_KEY` | Pair again on the Ring settings page and paste the new key. |
| `MPU-6050 not found` | Check SDA = D4, SCL = D5, 3V3 and GND, and that the header pins are soldered. |
