"""Continuous VL53L0X readout for AI-Thinker ESP32-CAM (one line per sample).

Two ways to use it:
  1. Attach a console and watch (needs /lib/vl53l0x.py on the board):
         mpremote connect /dev/ttyUSB0 run firmware/tof_stream.py

  2. Autostart at boot so a plain screen is enough:
         ./deploy.sh stream          # copies this file to /main.py
         screen /dev/ttyUSB0 115200

     Ctrl-C   stops the loop and drops to the REPL
     Ctrl-D   soft-reboots, the loop starts again
     ./deploy.sh unstream           removes /main.py (stops autostart)
"""
import time
from machine import I2C, Pin

SDA_PIN = 14         # ESP32-CAM GPIO14 (shared I2C)
SCL_PIN = 15         # ESP32-CAM GPIO15 (shared I2C)
I2C_FREQ = 100000    # 100 kHz reliable over ring harness
ADDR = 0x29          # VL53L0X default
PERIOD_MS = 200      # 5 Hz - readable on a console, still smooth
NO_TARGET_MM = 8190
USABLE_MM = (30, 1200)


def main():
    i2c = I2C(0, sda=Pin(SDA_PIN), scl=Pin(SCL_PIN), freq=I2C_FREQ)
    if ADDR not in i2c.scan():
        print("no VL53L0X at 0x29 - power (3.3V), XSHUT tied high, GPIO14/GPIO15 seated?")
        return
    try:
        from vl53l0x import VL53L0X
    except ImportError:
        print("driver missing - /lib/vl53l0x.py")
        return

    tof = VL53L0X(i2c, io_timeout_s=2)
    print("VL53L0X ready (GPIO14/15 I2C) - Ctrl-C to stop")
    while True:
        d = tof.range
        if d >= NO_TARGET_MM:
            print("%5s      no target" % "-")
        elif d < USABLE_MM[0]:
            print("%5d mm   %4.1f cm  too close" % (d, d / 10.0))
        elif d > USABLE_MM[1]:
            print("%5d mm   %4.1f cm  weak return" % (d, d / 10.0))
        else:
            print("%5d mm   %4.1f cm" % (d, d / 10.0))
        time.sleep_ms(PERIOD_MS)


main()
