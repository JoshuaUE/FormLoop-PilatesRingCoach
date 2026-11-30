"""Unified hardware driver for FormLoop AI-Thinker ESP32-CAM sensor ring (v03).

Sensors & actuator:
- HC-SR04 Ultrasonic (TRIG GPIO4, ECHO GPIO2 via 5V->3.3V divider) -> ring compression distance in mm
- GY-521 MPU-6050 / MPU-6500 (0x68/0x69 on GPIO14/GPIO15 dedicated I2C) -> pitch / roll tilt in deg
- FSR402 (GPIO12 + 5.1 kOhm or 2.55 kOhm parallel pulldown to GND) -> grip squeeze
  Supports Wi-Fi-safe "digital" Pin.IN threshold mode (default, zero ADC2 lock),
  "rc_timing", or "adc2" (with retry/cache guard).
- Coin vibration motor (GPIO13 PWM, 50 Ohm series + 100 uF cap) -> non-blocking soft-start cues
"""
import math
import struct
import time
from machine import ADC, I2C, PWM, Pin, SoftI2C, time_pulse_us

OUT_OF_RANGE_MM = 8190
IMU_REG_PWR_MGMT_1 = 0x6B
IMU_REG_ACCEL_CFG = 0x1C
IMU_REG_GYRO_CFG = 0x1B
IMU_REG_ACCEL_XOUT = 0x3B
IMU_REG_WHO_AM_I = 0x75
ACCEL_SCALE = 16384.0


class FormLoopSensors:
    def __init__(
        self,
        sda_pin=14,
        scl_pin=15,
        fsr_pin=12,
        us_trig_pin=4,
        us_echo_pin=2,
        i2c_freq=100000,
        fsr_mode="digital",
        us_timeout_us=15000,
        us_min_period_ms=60,
        us_min_mm=20,
        us_max_mm=2500,
        us_speed_mm_per_us=0.343,
        fsr_digital_high_raw=1400,
        fsr_digital_high_pct=65.0,
    ):
        try:
            self.i2c = I2C(0, sda=Pin(sda_pin), scl=Pin(scl_pin), freq=i2c_freq)
        except Exception:
            self.i2c = SoftI2C(sda=Pin(sda_pin), scl=Pin(scl_pin), freq=i2c_freq, timeout=5000)

        self.us_trig = Pin(us_trig_pin, Pin.OUT, value=0)
        self.us_echo = Pin(us_echo_pin, Pin.IN)
        self.us_timeout_us = int(us_timeout_us)
        self.us_min_period_ms = int(us_min_period_ms)
        self.us_min_mm = int(us_min_mm)
        self.us_max_mm = int(us_max_mm)
        self.us_speed_mm_per_us = float(us_speed_mm_per_us)
        self.us_ok = False
        self._us_miss_count = 0
        self._us_last_ping_ms = -1000
        self._us_window = []
        self._last_dist_mm = None

        self.fsr_pin_num = fsr_pin
        self.fsr_mode = fsr_mode
        self.fsr_digital_high_raw = int(fsr_digital_high_raw)
        self.fsr_digital_high_pct = float(fsr_digital_high_pct)
        self._last_fsr_raw = 0
        self.fsr_adc_busy_count = 0

        if self.fsr_mode in ("rc_timing", "digital"):
            self.adc = None
            self._fsr_pin = Pin(fsr_pin, Pin.IN)
        else:
            self.adc = ADC(Pin(fsr_pin))
            self.adc.atten(ADC.ATTN_11DB)
            try:
                self.adc.width(ADC.WIDTH_12BIT)
            except Exception:
                pass

        self.imu_addr = None
        self.imu_who = 0
        self.last_error = ""
        self.init_bus()

    def _ping_raw_us(self):
        if self.us_echo.value() == 1:
            self._us_last_ping_ms = time.ticks_ms()
            return -2
        self.us_trig.value(0)
        time.sleep_us(2)
        self.us_trig.value(1)
        time.sleep_us(10)
        self.us_trig.value(0)
        pulse_us = time_pulse_us(self.us_echo, 1, self.us_timeout_us)
        self._us_last_ping_ms = time.ticks_ms()
        return pulse_us

    def _convert_pulse_mm(self, pulse_us):
        mm = int((pulse_us * self.us_speed_mm_per_us) / 2.0)
        if mm < self.us_min_mm or mm > self.us_max_mm:
            return OUT_OF_RANGE_MM
        return mm

    def init_bus(self):
        errors = []

        # HC-SR04 Ultrasonic probe (TRIG GPIO4, ECHO GPIO2)
        if not self.us_ok:
            pulse_us = self._ping_raw_us()
            if pulse_us == -2:
                time.sleep_ms(self.us_min_period_ms)
                pulse_us = self._ping_raw_us()
            if pulse_us == -2:
                self.us_ok = False
                self._us_window = []
                self._last_dist_mm = None
                errors.append("us_missing")
            else:
                self.us_ok = True
                self._us_miss_count = 0
                if pulse_us == -1:
                    self._us_window = []
                    self._last_dist_mm = OUT_OF_RANGE_MM
                else:
                    mm = self._convert_pulse_mm(pulse_us)
                    if mm == OUT_OF_RANGE_MM:
                        self._us_window = []
                        self._last_dist_mm = OUT_OF_RANGE_MM
                    else:
                        self._us_window = [mm]
                        self._last_dist_mm = mm

        found = self.i2c.scan()

        # GY-521 IMU @ 0x68 or 0x69 (MPU-6050 WHO_AM_I=0x68; supports 0x70/0x71)
        found_imu = 0x68 if 0x68 in found else (0x69 if 0x69 in found else None)
        if found_imu is not None:
            if self.imu_addr != found_imu:
                try:
                    self.imu_who = self.i2c.readfrom_mem(found_imu, IMU_REG_WHO_AM_I, 1)[0]
                    self.i2c.writeto_mem(found_imu, IMU_REG_PWR_MGMT_1, b"\x00")
                    self.i2c.writeto_mem(found_imu, IMU_REG_ACCEL_CFG, b"\x00")
                    self.i2c.writeto_mem(found_imu, IMU_REG_GYRO_CFG, b"\x00")
                    time.sleep_ms(30)
                    self.imu_addr = found_imu
                except Exception as e:
                    self.imu_addr = None
                    errors.append("imu_init:" + str(e))
        else:
            self.imu_addr = None
            errors.append("imu_missing")

        self.last_error = " ".join(errors)
        return self.us_ok and self.imu_addr is not None

    def _read_fsr_rc_timing(self):
        pin = Pin(self.fsr_pin_num, Pin.OUT, value=1)
        time.sleep_us(500)
        pin = Pin(self.fsr_pin_num, Pin.IN)
        t0 = time.ticks_us()
        while pin.value() == 1:
            elapsed = time.ticks_diff(time.ticks_us(), t0)
            if elapsed >= 4095:
                return 4095
        raw = time.ticks_diff(time.ticks_us(), t0)
        if raw < 0:
            raw = 0
        elif raw > 4095:
            raw = 4095
        self._last_fsr_raw = raw
        return raw

    def read_fsr_raw(self):
        if self.fsr_mode == "digital":
            hits = 0
            for _ in range(4):
                hits += 1 if self._fsr_pin.value() else 0
                time.sleep_us(200)
            raw = int(self.fsr_digital_high_raw * hits // 4)
            self._last_fsr_raw = raw
            return raw

        if self.fsr_mode == "rc_timing":
            return self._read_fsr_rc_timing()

        samples = []
        for _ in range(4):
            try:
                samples.append(self.adc.read())
            except OSError:
                time.sleep_us(200)
        if samples:
            avg = sum(samples) // len(samples)
            self._last_fsr_raw = avg
            return avg
        self.fsr_adc_busy_count += 1
        return self._last_fsr_raw

    def read_distance_mm(self):
        if not self.us_ok:
            return None
        now = time.ticks_ms()
        if (
            self._last_dist_mm is not None
            and time.ticks_diff(now, self._us_last_ping_ms) < self.us_min_period_ms
        ):
            return self._last_dist_mm

        pulse_us = self._ping_raw_us()
        if pulse_us == -2:
            self._us_miss_count += 1
            if self._us_miss_count >= 5:
                self.us_ok = False
                self._us_window = []
                self._last_dist_mm = None
                self.last_error = "us_no_echo"
                return None
            return self._last_dist_mm if self._last_dist_mm is not None else OUT_OF_RANGE_MM

        self._us_miss_count = 0
        if pulse_us == -1:
            self._us_window = []
            self._last_dist_mm = OUT_OF_RANGE_MM
            return OUT_OF_RANGE_MM

        mm = self._convert_pulse_mm(pulse_us)
        if mm == OUT_OF_RANGE_MM:
            self._last_dist_mm = OUT_OF_RANGE_MM
            return OUT_OF_RANGE_MM

        self._us_window.append(mm)
        if len(self._us_window) > 3:
            self._us_window.pop(0)
        med = sorted(self._us_window)[len(self._us_window) // 2]
        self._last_dist_mm = med
        return med

    read_tof_mm = read_distance_mm

    def read_imu_angles(self):
        if self.imu_addr is None:
            return None
        try:
            raw = self.i2c.readfrom_mem(self.imu_addr, IMU_REG_ACCEL_XOUT, 6)
            ax, ay, az = struct.unpack(">hhh", raw)
            ax /= ACCEL_SCALE
            ay /= ACCEL_SCALE
            az /= ACCEL_SCALE
            mag = math.sqrt(ax * ax + ay * ay + az * az)
            if mag < 0.2:
                return None
            roll = math.degrees(math.atan2(ay, az))
            pitch = math.degrees(math.atan2(-ax, math.sqrt(ay * ay + az * az)))
            return (round(pitch, 2), round(roll, 2), round(mag, 3))
        except Exception as e:
            self.imu_addr = None
            self.last_error = "imu_read:" + str(e)
            return None

    def read_all(self, calibration):
        fsr_raw = self.read_fsr_raw()
        dist_mm = self.read_distance_mm()
        imu = self.read_imu_angles()

        if self.fsr_mode == "digital":
            fsr_pct = (fsr_raw / max(1, self.fsr_digital_high_raw)) * self.fsr_digital_high_pct
        else:
            fsr_rest = calibration.get("fsr_rest_raw", 10)
            fsr_comfort = calibration.get("fsr_comfort_raw", 1800)
            span = max(120, fsr_comfort - fsr_rest)
            fsr_pct = ((fsr_raw - fsr_rest) / span) * 100.0
        if fsr_pct < 0.0:
            fsr_pct = 0.0
        elif fsr_pct > 100.0:
            fsr_pct = 100.0

        dist_ok = dist_mm is not None
        imu_ok = imu is not None
        fault = (not dist_ok) or (not imu_ok)
        if imu is not None:
            pitch, roll, _ = imu
            dp = pitch - float(calibration.get("ref_pitch_deg", 0.0))
            dr = roll - float(calibration.get("ref_roll_deg", 0.0))
            tilt = math.sqrt(dp * dp + dr * dr)
        else:
            pitch, roll, tilt = 0.0, 0.0, 0.0

        val_mm = 0 if dist_mm is None else dist_mm
        return {
            "fsr_raw": fsr_raw,
            "fsr_pct": round(fsr_pct, 1),
            "dist_mm": val_mm,
            "tof_mm": val_mm,
            "pitch_deg": round(pitch, 2),
            "roll_deg": round(roll, 2),
            "tilt_deg": round(tilt, 2),
            "dist_ok": dist_ok,
            "tof_ok": dist_ok,
            "imu_ok": imu_ok,
            "fault": fault,
        }


class MotorHaptics:
    """Non-blocking PWM pulse scheduler with soft-start ramp and IMU settling guard."""

    PATTERNS = {
        "squeeze": ((1023, 320),),
        "compression": ((1023, 280), (0, 140), (1023, 280)),
        "tilt": ((1023, 600),),
        "rep_done": ((1023, 220), (0, 120), (1023, 220)),
        "complete": ((1023, 250), (0, 120), (1023, 250), (0, 120), (1023, 450)),
        "start": ((1023, 300),),
        "test_all": ((1023, 350), (0, 180), (1023, 500)),
        "probe": ((1023, 1000),),
    }

    def __init__(self, pin=13, freq=250, settling_ms=350, max_duty=1023, soft_start_ms=40):
        self.pwm = PWM(Pin(pin), freq=freq, duty=0)
        self.settling_ms = settling_ms
        self.max_duty = max(0, min(1023, int(max_duty)))
        self.soft_start_ms = max(0, int(soft_start_ms))
        self._queue = []
        self._step_end_ms = 0
        self._last_active_ms = -10000
        self._active = False

    def trigger(self, name):
        steps = self.PATTERNS.get(name)
        if not steps:
            return
        expanded = []
        prev_duty = 0
        for raw_duty, dur in steps:
            scaled = int(raw_duty * self.max_duty / 1023) if raw_duty > 0 else 0
            if prev_duty == 0 and scaled > 0 and self.soft_start_ms > 0 and dur > self.soft_start_ms:
                expanded.append((scaled // 2, self.soft_start_ms))
                expanded.append((scaled, dur - self.soft_start_ms))
            else:
                expanded.append((scaled, dur))
            prev_duty = scaled
        self._queue = expanded
        self._advance(time.ticks_ms())

    def _advance(self, now):
        if not self._queue:
            self.pwm.duty(0)
            if self._active:
                self._last_active_ms = now
                self._active = False
            return
        duty, dur = self._queue.pop(0)
        self.pwm.duty(duty)
        self._step_end_ms = time.ticks_add(now, dur)
        if duty > 0:
            self._active = True
            self._last_active_ms = now
        elif self._active:
            self._last_active_ms = now
            self._active = False

    def update(self):
        if not self._queue and not self._active:
            return
        now = time.ticks_ms()
        if time.ticks_diff(now, self._step_end_ms) >= 0:
            self._advance(now)

    def is_settling(self):
        if self._active or self._queue:
            return True
        return time.ticks_diff(time.ticks_ms(), self._last_active_ms) < self.settling_ms

    def off(self):
        self._queue = []
        self._active = False
        self.pwm.duty(0)
