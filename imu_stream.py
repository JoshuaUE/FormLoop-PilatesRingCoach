"""Continuous IMU readout - MPU-6050 / MPU-6500 on AI-Thinker ESP32-CAM (GPIO14/15).

Meant to autostart so a plain serial console is enough:

    ./deploy.sh imu
    screen /dev/ttyUSB0 115200

Keys:
    Ctrl-C     stop the loop, drop to the >>> prompt
    Ctrl-D     soft reboot (readout starts again)
    Ctrl-A K   quit screen AND free the port

Why it rescans: if 0x68/0x69 stops answering, this prints a status block every
2 s with the bus scan and the pull-up state, then starts streaming the moment
the IMU reappears.
"""
import math
import struct
import time
from machine import I2C, SoftI2C, Pin

SDA_PIN = 14         # ESP32-CAM GPIO14
SCL_PIN = 15         # ESP32-CAM GPIO15
PERIOD_MS = 200      # 5 Hz - readable on a console
RETRY_MS = 2000
ADDRS = (0x68, 0x69)

REG_WHO_AM_I = 0x75
REG_PWR_MGMT_1 = 0x6B
REG_ACCEL_CFG = 0x1C
REG_GYRO_CFG = 0x1B
REG_ACCEL_XOUT = 0x3B
REG_TEMP = 0x41
REG_GYRO_XOUT = 0x43
ACCEL_SCALE = 16384.0        # +-2 g
GYRO_SCALE = 131.0           # +-250 dps

CHIPS = {
    0x68: ("MPU-6050", lambda r: r / 340.0 + 36.53),
    0x70: ("MPU-6500", lambda r: r / 333.87 + 21.0),
    0x71: ("MPU-9250", lambda r: r / 333.87 + 21.0),
}


def line_state():
    """Pull-down test: 1 means something external is holding the line high."""
    s = Pin(SDA_PIN, Pin.IN, Pin.PULL_DOWN)
    c = Pin(SCL_PIN, Pin.IN, Pin.PULL_DOWN)
    time.sleep_ms(5)
    return s.value(), c.value()


def open_bus():
    """Return (i2c, addr, addrs, freq) or (None, None, addrs, 0)."""
    addrs = []
    last = ""
    for freq in (100000, 400000):
        try:
            try:
                i2c = I2C(0, sda=Pin(SDA_PIN), scl=Pin(SCL_PIN), freq=freq)
            except Exception:
                i2c = SoftI2C(sda=Pin(SDA_PIN), scl=Pin(SCL_PIN), freq=freq, timeout=5000)
            addrs = i2c.scan()
            for a in ADDRS:
                if a in addrs:
                    return i2c, a, addrs, freq
        except Exception as e:
            last = str(e)
    if last:
        print("  scan error: %s" % last)
    return None, None, addrs, 0


def boot_imu(i2c, addr):
    who = i2c.readfrom_mem(addr, REG_WHO_AM_I, 1)[0]
    name, _ = CHIPS.get(who, ("unknown (0x%02x)" % who, None))
    i2c.writeto_mem(addr, REG_PWR_MGMT_1, b"\x00")   # wake
    i2c.writeto_mem(addr, REG_ACCEL_CFG, b"\x00")    # +-2 g
    i2c.writeto_mem(addr, REG_GYRO_CFG, b"\x00")     # +-250 dps
    time.sleep_ms(50)
    return name, who


def read_accel(i2c, addr):
    ax, ay, az = struct.unpack(">hhh", i2c.readfrom_mem(addr, REG_ACCEL_XOUT, 6))
    return ax / ACCEL_SCALE, ay / ACCEL_SCALE, az / ACCEL_SCALE


def read_gyro(i2c, addr):
    gx, gy, gz = struct.unpack(">hhh", i2c.readfrom_mem(addr, REG_GYRO_XOUT, 6))
    return gx / GYRO_SCALE, gy / GYRO_SCALE, gz / GYRO_SCALE


def read_temp(i2c, addr, who):
    raw = struct.unpack(">h", i2c.readfrom_mem(addr, REG_TEMP, 2))[0]
    fn = CHIPS.get(who, (None, lambda r: r / 340.0 + 36.53))[1]
    return fn(raw)


def main():
    print("\n=== ESP32-CAM IMU live (GPIO14 = SDA, GPIO15 = SCL) ===")
    attempts = 0

    while True:
        i2c, addr, addrs, freq = open_bus()

        if addr is None:
            attempts += 1
            sda, scl = line_state()
            print("\nIMU MISSING at 0x68 / 0x69   (retry %d)" % attempts)
            print("  bus scan     : %s" % [hex(a) for a in addrs])
            print("  idle lines   : SDA=%d SCL=%d  (1 = pull-up present)" % (sda, scl))
            print("  check        : VCC->3V3  GND->GND  SDA->GPIO14  SCL->GPIO15  AD0->GND")
            time.sleep_ms(RETRY_MS)
            continue

        name, who = boot_imu(i2c, addr)
        attempts = 0
        print("\nIMU FOUND at 0x%02x : %s  (WHO_AM_I=0x%02x, bus %d kHz)"
              % (addr, name, who, freq // 1000))
        print("  bus scan     : %s" % [hex(a) for a in addrs])

        # gyro bias while still
        bx = by = bz = 0.0
        n = 100
        for _ in range(n):
            g = read_gyro(i2c, addr)
            bx += g[0]
            by += g[1]
            bz += g[2]
        bx /= n
        by /= n
        bz /= n
        print("  gyro bias    : %+.2f %+.2f %+.2f deg/s" % (bx, by, bz))
        print("\n   t      pitch    roll    |a|     gx      gy      gz    temp")
        print("-" * 68)

        t0 = time.ticks_ms()
        try:
            while True:
                ax, ay, az = read_accel(i2c, addr)
                gx, gy, gz = read_gyro(i2c, addr)
                t = read_temp(i2c, addr, who)
                mag = math.sqrt(ax * ax + ay * ay + az * az)
                pitch = math.degrees(math.atan2(-ax, math.sqrt(ay * ay + az * az)))
                roll = math.degrees(math.atan2(ay, az))
                print("%6.1f  %+7.2f %+7.2f  %.3f  %+6.1f %+6.1f %+6.1f  %4.1fC"
                      % (time.ticks_diff(time.ticks_ms(), t0) / 1000.0,
                         pitch, roll, mag,
                         gx - bx, gy - by, gz - bz, t))
                time.sleep_ms(PERIOD_MS)
        except OSError as e:
            print("\nIMU dropped: %s  - rescanning" % e)
            time.sleep_ms(200)
        except KeyboardInterrupt:
            print("\nstopped at the REPL")
            return


main()
