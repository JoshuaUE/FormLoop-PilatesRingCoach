#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PORT="${ESP_PORT:-/dev/ttyUSB0}"
MPY_HELPER="$ROOT/host/mpr_cam.py"
WIFI_UPDATER="$ROOT/host/wifi_flash.py"

usage() {
    cat <<'EOF'
Usage:
  ./deploy.sh formloop
      Install FormLoop modules and the failsafe boot wrapper over USB.
  ./deploy.sh wifi [OTA options...]
      Update firmware over Wi-Fi (for example: --no-config --include-main).
  ./deploy.sh wifi-reboot [OTA options...]
      Reboot the ring over Wi-Fi.
  ./deploy.sh ls
      List files on the board over USB.
  ./deploy.sh reset
      Soft-reset the board over USB.

Set ESP_PORT to override the default serial port /dev/ttyUSB0.
EOF
}

need_board() {
    if [[ ! -e "$PORT" ]]; then
        printf 'No board found at %s. Connect the ESP32-CAM USB flashboard or set ESP_PORT.\n' "$PORT" >&2
        exit 1
    fi
}

mpremote() {
    python3 "$MPY_HELPER" connect "$PORT" "$@"
}

case "${1:-help}" in
    formloop)
        need_board
        if [[ ! -f "$ROOT/config.py" ]]; then
            echo "Create config.py from Your ring's generated settings before USB deployment." >&2
            exit 1
        fi
        mpremote fs cp "$ROOT/sensors.py" :/sensors.py
        mpremote fs cp "$ROOT/wifi_client.py" :/wifi_client.py
        mpremote fs cp "$ROOT/formloop_main.py" :/formloop_main.py
        mpremote fs cp "$ROOT/config.example.py" :/config_example.py
        mpremote fs cp "$ROOT/config.py" :/config.py
        mpremote fs cp "$ROOT/boot_main.py" :/main.py
        echo "FormLoop installed. The board will use the failsafe boot wrapper on restart."
        ;;
    wifi)
        shift
        python3 "$WIFI_UPDATER" "$@"
        ;;
    wifi-reboot)
        shift
        python3 "$WIFI_UPDATER" --reboot-only "$@"
        ;;
    ls)
        need_board
        mpremote fs ls :
        ;;
    reset)
        need_board
        mpremote reset
        ;;
    help|-h|--help)
        usage
        ;;
    *)
        usage >&2
        exit 2
        ;;
esac
