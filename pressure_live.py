"""Continuous FSR402 pressure readout for AI-Thinker ESP32-CAM (runs on boot).

Wiring (low-side 5.1 kOhm keeps GPIO12 MTDI LOW at boot):
    3V3 -- FSR402 lead --*-- GPIO12 (ADC2_CH5)
                         |
                       [5.1k]
                         |
                        GND

Watch:  screen /dev/ttyUSB0 115200      quit: Ctrl-A then K
Stop and get a prompt: Ctrl-C
"""
import time
from machine import ADC, Pin

PIN = 12         # GPIO12 = ADC2_CH5

adc = ADC(Pin(PIN))
adc.atten(ADC.ATTN_11DB)
try:
    adc.width(ADC.WIDTH_12BIT)
except Exception:
    pass


def read_safe(prev):
    try:
        return adc.read()
    except OSError:
        return prev


print("\nFSR402 live readout - ESP32-CAM GPIO12 (ADC2_CH5)")
print("  raw  = 0 (rest) .. 4095 (clipped)")
print("  V    = approx volts at the junction (11 dB atten, ~3.1 V full scale)")
print()
print("     t     raw    V     level")
print("-" * 62)

t0 = time.ticks_ms()
peak = 0
peak_t = 0
last = time.ticks_ms()
last_v = 0
while True:
    v = read_safe(last_v)
    last_v = v
    t = time.ticks_diff(time.ticks_ms(), t0) / 1000.0
    if v > peak:
        peak = v
        peak_t = t
    bar = "#" * int(v / 4095 * 40)
    flags = ""
    if v > 4000:
        flags = "  <- CLIPPED"
    elif v > 1200:
        flags = "  <- press"
    elif v > 300:
        flags = "  <- light"
    print("%6.1f  %4d  %4.2f  %-40s%s" % (t, v, v * 3.1 / 4095, bar, flags))

    if time.ticks_diff(time.ticks_ms(), last) > 10000:
        print("       --- peak in last 10 s: %d counts at t=%.1fs ---" % (peak, peak_t))
        peak = 0
        last = time.ticks_ms()
    time.sleep_ms(150)
