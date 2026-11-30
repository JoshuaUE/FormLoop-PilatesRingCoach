#!/usr/bin/env python3
"""mpremote wrapper for CH340 ESP32-CAM-MB adapters.

Standard pyserial/mpremote asserts DTR/RTS on open, which holds CH340
ESP32-CAM-MB boards in reset or UART bootloader mode. Clearing DTR/RTS around
Serial.open() and waiting briefly for ROM boot lets mpremote enter MicroPython's
REPL reliably without hardware modifications.
"""
import os
import shutil
import sys
import time


def resolve_mpremote_python(mpr_bin=None):
    """Return the Python interpreter paired with mpremote (or fallback)."""
    if mpr_bin is None:
        mpr_bin = shutil.which("mpremote") or os.path.expanduser("~/.local/opt/mpy/bin/mpremote")
    if mpr_bin and os.path.isfile(mpr_bin):
        try:
            with open(mpr_bin, "r", encoding="utf-8", errors="ignore") as f:
                first = f.readline().strip()
            if first.startswith("#!"):
                parts = first[2:].strip().split()
                if parts:
                    cand = parts[1] if os.path.basename(parts[0]) == "env" and len(parts) > 1 else parts[0]
                    if shutil.which(cand) or (os.path.isfile(cand) and os.access(cand, os.X_OK)):
                        return cand
        except OSError:
            pass
    fallback = os.path.expanduser("~/.local/opt/mpy/bin/python")
    if os.path.isfile(fallback) and os.access(fallback, os.X_OK):
        return fallback
    return sys.executable


def build_mpremote_cmd(port, *args, mpr_bin=None):
    """Build subprocess argv invoking this CH340-safe mpremote wrapper."""
    py_bin = resolve_mpremote_python(mpr_bin)
    return [py_bin, os.path.abspath(__file__), "connect", port, *args]


def _patch_pyserial():
    import serial

    orig_open = serial.Serial.open

    def _safe_open(self):
        self.dtr = False
        self.rts = False
        orig_open(self)
        try:
            self.dtr = False
            self.rts = False
        except OSError:
            pass
        # CH340 on Linux briefly resets ESP32-CAM on open. Wait for ROM+VM boot,
        # and if main.py autostarted, interrupt it cleanly to >>> before mpremote runs.
        start = time.monotonic()
        deadline = start + 4.5
        buf = b""
        seen_entry = False
        entry_t = 0.0
        last_ctrl_c = 0.0
        while time.monotonic() < deadline:
            waiting = self.in_waiting
            if waiting:
                buf += self.read(waiting)
                if b">>> " in buf:
                    break
                if (not seen_entry) and (b"entry 0x" in buf):
                    seen_entry = True
                    entry_t = time.monotonic()
            now = time.monotonic()
            ready_to_break = (seen_entry and (now - entry_t) >= 1.1) or ((now - start) >= 1.5)
            if ready_to_break and (now - last_ctrl_c) >= 0.30:
                self.write(b"\r\x03")
                last_ctrl_c = now
            time.sleep(0.05)

    serial.Serial.open = _safe_open


def main():
    _patch_pyserial()
    from mpremote.main import main as mpremote_main

    sys.exit(mpremote_main())


if __name__ == "__main__":
    main()
