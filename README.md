# FormLoop ESP32-CAM Firmware

MicroPython firmware for the AI-Thinker ESP32-CAM Pilates ring. The board reads the FSR402, HC-SR04 and MPU-6050, sends telemetry to the FormLoop website, and provides vibration cues.

## Files

- `boot_main.py` — `/main.py` failsafe launcher. If the application fails at boot, it attempts to reconnect to Wi-Fi and accept a repair OTA or reboot command.
- `formloop_main.py` — workout state machine, command handling, and website heartbeat client.
- `sensors.py` — sensor and motor drivers.
- `wifi_client.py` — device API client and verified OTA receiver.
- `config.example.py` — safe configuration template. The private `config.py` is created locally and must never be committed.
- `host/wifi_flash.py` — stages and queues OTA updates from the computer hosting the website/database.
- `host/mpr_cam.py` — USB helper for ESP32-CAM adapters that assert serial reset lines.
- `deploy.sh` — USB installation and Wi-Fi update commands.

The code is designed for the AI-Thinker ESP32-CAM with standard non-SPIRAM `ESP32_GENERIC` MicroPython. Check the wiring and power requirements before connecting the sensor board; in particular, keep GPIO12 low at boot and level-shift the HC-SR04's 5 V ECHO output before connecting it to GPIO2.

## Pair the ring with the website

1. Run the FormLoop website and database, then sign in to an account.
2. Open **Your ring → Pair Ring**. Use device ID `esp32-cam-01` for this board. Pairing generates a device token; copy the generated settings immediately because the token is shown only once.
3. Keep the token and Wi-Fi password private. Copy `config.example.py` to a local root-level `config.py` and fill in the generated device settings and a 2.4 GHz Wi-Fi network. `config.py` is gitignored.
4. Set `SERVER_URL` to the reachable website endpoint, for example `http://192.168.1.20/formloop/auth-system/api/device.php`. Use the host computer's LAN address, not `localhost` or `127.0.0.1`, which would refer to the ESP32 itself.
5. Once the ring sends its first heartbeat, it appears online in **Your ring**. This ring record is shared as the default ring for future website accounts; each account's participants, exercises, calibrations, and workout history remain separate.

## Initial USB installation

Wi-Fi updates require a working FormLoop firmware already running on the board. If MicroPython is not installed yet, use an ESP32-CAM USB flashboard/USB-UART adapter for this one-time setup:

1. Install `esptool` and download the standard non-SPIRAM `ESP32_GENERIC` MicroPython image from [micropython.org/download/ESP32_GENERIC](https://micropython.org/download/ESP32_GENERIC/).
2. Connect the board over USB. If using a manual USB-UART adapter, connect IO0 to GND while entering the bootloader; an ESP32-CAM-MB adapter normally handles reset/boot automatically.
3. Erase and flash MicroPython (replace the image filename with the one you downloaded):

   ```bash
   python3 -m pip install esptool mpremote
   python3 -m esptool --chip esp32 --port /dev/ttyUSB0 erase_flash
   python3 -m esptool --chip esp32 --port /dev/ttyUSB0 --baud 460800 \
     write_flash -z 0x1000 ESP32_GENERIC-<version>.bin
   ```

4. Complete website pairing and create the private `config.py` as described above.
5. Install the FormLoop application over USB:

   ```bash
   ESP_PORT=/dev/ttyUSB0 ./deploy.sh formloop
   ```

The `formloop` command copies the application modules and `boot_main.py` to the board. It does not erase or re-flash MicroPython. The ESP32 must be connected to the website's network and able to reach `SERVER_URL`.

## Wi-Fi firmware updates

After the board is running the FormLoop firmware, subsequent updates can be sent over Wi-Fi without removing the ESP32-CAM from its mount. The computer running the updater needs Python 3, PHP CLI, access to the FormLoop MariaDB database config, and a web server that serves the temporary OTA staging directory to the board.

From this repository root, update application files and the failsafe boot wrapper while leaving the board's private Wi-Fi/device config unchanged:

```bash
./deploy.sh wifi --no-config --include-main
```

By default, the updater expects the website at `/srv/http/formloop`, MariaDB config at `/srv/http/formloop/auth-system/config/db.php`, and the ring ID `esp32-cam-01`. Override defaults for a different installation:

```bash
./deploy.sh wifi \
  --no-config --include-main \
  --device-uid esp32-cam-01 \
  --base-url http://192.168.1.20/formloop/ota \
  --ota-root /srv/http/formloop/ota \
  --db-bootstrap /srv/http/formloop/auth-system/config/db.php
```

`--base-url` must be reachable by the ESP32 and match the host configured in its `SERVER_URL`. Only update over a trusted private network: the staging endpoint uses HTTP. The updater compiles the selected Python files on the host, stages them temporarily, queues an `ota_update`, and waits for both the board acknowledgement and a post-reboot heartbeat. The device checks the configured server host, expected file sizes, and SHA-256 hashes before replacing files. It refuses OTA while a workout is active, and the host removes staged files after acknowledgement.

To update the board's Wi-Fi or API credentials, make the change in your private `config.py` and omit `--no-config` so the updater includes it. Do not paste credentials into commands, README files, or Git.

The receiver checks every download before replacing the target and removes unfinished `.new` files on failure. Keep the board powered and connected to Wi-Fi until the updater reports a fresh heartbeat. If the application fails during boot, the failsafe launcher attempts to stay online in recovery mode for another OTA or reboot command.

## Safety and credential note

- Do not update during a workout; stop the session first.
- Keep the USB adapter available for recovery if the board loses Wi-Fi or cannot boot the recovery launcher.
- A prior commit on this branch contained a private `config.py` and generated Python bytecode. These files are removed from the current branch snapshot, but remain accessible in Git history. Treat any credentials that were in that file as exposed and rotate the Wi-Fi password and device token before using this branch. History has not been rewritten.
- Use a unique device token and avoid sharing it. Rotating the token in the website requires updating the private firmware config and rebooting the board.
