"""Continuous HC-SR04 ultrasonic readout for AI-Thinker ESP32-CAM (one line per sample).

Two ways to use it:
  1. Attach a console and watch:
         mpremote connect /dev/ttyUSB0 run firmware/ultrasonic_stream.py

  2. Autostart at boot so a plain screen is enough:
         ./deploy.sh stream          # copies this file to /main.py
         screen /dev/ttyUSB0 115200

     Ctrl-C   stops the loop and drops to the REPL
     Ctrl-D   soft-reboots, the loop starts again
     ./deploy.sh unstream           removes /main.py (stops autostart)
"""
import time
from machine import Pin, time_pulse_us

TRIG_PIN = 4         # HC-SR04 TRIG (10 us pulse; onboard 47k pulldown keeps flash LED off)
ECHO_PIN = 2         # HC-SR04 ECHO (via 5V -> 3.3V resistor voltage divider)
TIMEOUT_US = 15000   # ~2.57 m max round-trip timeout
PERIOD_MS = 200      # 5 Hz - readable on a console, well above 60 ms min ping interval
USABLE_MM = (20, 2500)
SPEED_MM_PER_US = 0.343


def ping_mm(trig, echo):
    if echo.value() == 1:
        return -2
    trig.value(0)
    time.sleep_us(2)
    trig.value(1)
    time.sleep_us(10)
    trig.value(0)
    pulse_us = time_pulse_us(echo, 1, TIMEOUT_US)
    if pulse_us < 0:
        return pulse_us
    return int((pulse_us * SPEED_MM_PER_US) / 2.0)


def main():
    trig = Pin(TRIG_PIN, Pin.OUT, value=0)
    echo = Pin(ECHO_PIN, Pin.IN)
    time.sleep_ms(50)
    if echo.value() == 1:
        print("ECHO stuck HIGH on GPIO2 - check 5V->3.3V divider and common GND")
        return

    print("HC-SR04 ready (TRIG=GPIO4, ECHO=GPIO2) - Ctrl-C to stop")
    while True:
        d = ping_mm(trig, echo)
        if d == -2:
            print("%5s      no echo pulse (check VCC/TRIG/ECHO)" % "-")
        elif d == -1:
            print("%5s      no target (timeout)" % "-")
        elif d < USABLE_MM[0]:
            print("%5d mm   %4.1f cm  too close" % (d, d / 10.0))
        elif d > USABLE_MM[1]:
            print("%5d mm   %4.1f cm  out of range" % (d, d / 10.0))
        else:
            print("%5d mm   %4.1f cm" % (d, d / 10.0))
        time.sleep_ms(PERIOD_MS)


main()
