"""Main FormLoop firmware for AI-Thinker ESP32-CAM (MicroPython v03).

Connects HC-SR04 Ultrasonic (TRIG GPIO4 / ECHO GPIO2 via 5V->3.3V divider),
GY-521 MPU-6050 (dedicated IMU I2C on GPIO14/15), FSR402 (squeeze on GPIO12
ADC2 with Wi-Fi guard), and coin vibration motor (GPIO13 PWM, 50 Ohm + 100 uF
cap) to the FormLoop PHP/MariaDB website.
"""
import gc
import json
import os
import time
import ubinascii
import machine

from sensors import FormLoopSensors, MotorHaptics
from wifi_client import FormLoopNet, apply_ota_update

try:
    import config
except ImportError:
    import config_example as config  # fallback if config.py not copied yet

FW_VERSION = "3.2.0-esp32cam-us"
ACTIVE_CFG_FILE = "/active_config.json"
INCOMPLETE_MARKER = "/active_session.json"

LOOP_MS = 40                 # ~25 Hz local control loop
STABILIZE_MS = 300           # valid entry stabilization
VIOLATION_MS = 200           # sustained violation confirmation
CUE_COOLDOWN_MS = 1800       # rate-limit repeated corrective pulses
I2C_RETRY_MS = 3000          # throttled I2C recovery interval while idle
HEARTBEAT_IDLE_MS = getattr(config, "HEARTBEAT_IDLE_MS", 1500)
HEARTBEAT_ACTIVE_MS = getattr(
    config,
    "HEARTBEAT_ACTIVE_MS",
    800 if getattr(config, "LOW_POWER_MODE", True) else 500,
)

DEFAULT_CONFIG = {
    "participant_id": None,
    "participant_name": "My Practice",
    "routine": {
        "id": None,
        "name": "Beginner Gentle Hold",
        "version": 1,
        "reps": 5,
        "hold_seconds": 5,
        "recovery_seconds": 4,
        "fsr_min_pct": 25,
        "fsr_max_pct": 85,
        "tof_min_mm": 165,
        "tof_max_mm": 245,
        "tilt_max_deg": 15.0,
    },
    "calibration": {
        "id": None,
        "version": 0,
        "fsr_rest_raw": 10,
        "fsr_comfort_raw": 1800,
        "tof_relaxed_mm": 280,
        "tof_compressed_mm": 205,
        "ref_pitch_deg": 0.0,
        "ref_roll_deg": 0.0,
    },
}


def make_uuid(prefix="fl"):
    rnd = ubinascii.hexlify(os.urandom(8)).decode()
    return "%s_%d_%s" % (prefix, time.ticks_ms(), rnd)


def load_active_config():
    try:
        with open(ACTIVE_CFG_FILE, "r") as f:
            data = json.load(f)
            if isinstance(data, dict) and "routine" in data and "calibration" in data:
                return data
    except Exception:
        pass
    return DEFAULT_CONFIG


def save_active_config(cfg):
    try:
        with open(ACTIVE_CFG_FILE, "w") as f:
            json.dump(cfg, f)
    except Exception:
        pass


def _configure_board_power():
    try:
        # Drive HC-SR04 TRIG (GPIO4) LOW immediately so the white flash LED stays dark at boot
        machine.Pin(getattr(config, "PIN_US_TRIG", 4), machine.Pin.OUT, value=0)
    except Exception:
        pass
    try:
        # Onboard red LED on GPIO33 is active LOW (HIGH turns it OFF)
        machine.Pin(getattr(config, "PIN_RED_LED", 33), machine.Pin.OUT, value=1)
    except Exception:
        pass
    if getattr(config, "LOW_POWER_MODE", True):
        try:
            machine.freq(int(getattr(config, "CPU_FREQ_HZ", 80000000)))
        except Exception:
            pass


class FormLoopApp:
    def __init__(self):
        _configure_board_power()
        self.cfg = load_active_config()
        self.sensors = FormLoopSensors(
            sda_pin=getattr(config, "PIN_SDA", 14),
            scl_pin=getattr(config, "PIN_SCL", 15),
            fsr_pin=getattr(config, "PIN_FSR", 12),
            us_trig_pin=getattr(config, "PIN_US_TRIG", 4),
            us_echo_pin=getattr(config, "PIN_US_ECHO", 2),
            i2c_freq=getattr(config, "I2C_FREQ", 100000),
            fsr_mode=getattr(config, "FSR_MODE", "digital"),
            us_timeout_us=getattr(config, "US_TIMEOUT_US", 15000),
            us_min_period_ms=getattr(config, "US_MIN_PERIOD_MS", 60),
            us_min_mm=getattr(config, "US_MIN_MM", 20),
            us_max_mm=getattr(config, "US_MAX_MM", 2500),
            us_speed_mm_per_us=getattr(config, "US_SPEED_MM_PER_US", 0.343),
            fsr_digital_high_raw=getattr(config, "FSR_DIGITAL_HIGH_RAW", 1400),
            fsr_digital_high_pct=getattr(config, "FSR_DIGITAL_HIGH_PCT", 65.0),
        )
        self.motor = MotorHaptics(
            pin=getattr(config, "PIN_MOTOR", 13),
            max_duty=getattr(config, "MOTOR_MAX_DUTY", 1023),
            soft_start_ms=getattr(config, "MOTOR_SOFT_START_MS", 40),
        )
        self.net = FormLoopNet(
            config.WIFI_SSID,
            config.WIFI_PASSWORD,
            config.SERVER_URL,
            config.DEVICE_TOKEN,
            tx_power_dbm=getattr(config, "WIFI_TX_POWER_DBM", 8.5),
            backup_networks=getattr(config, "WIFI_BACKUP_NETWORKS", None),
        )

        self.state = "IDLE"
        self.rep = 0
        self.hold_ms = 0
        self.session_valid_ms = 0
        self.session_start_ms = 0
        self.last_tick_ms = time.ticks_ms()
        self.last_hb_ms = -10000
        self.last_i2c_retry_ms = -3000
        self._last_fault_log_ms = -10000
        self._hb_ok = True

        self.stable_since_ms = None
        self.violation_since_ms = None
        self.recovery_since_ms = None
        self.last_cue_ms = -10000
        self.last_cue_name = "none"

        self.client_uuid = ""
        self.events = []
        self.event_seq = 0
        self.episode_id = 0
        self.in_episode = False
        self.active_causes = []
        self._settling_logged = False

        self._recover_interrupted_session()

    def _recover_interrupted_session(self):
        try:
            with open(INCOMPLETE_MARKER, "r") as f:
                stale = json.load(f)
            os.remove(INCOMPLETE_MARKER)
            if isinstance(stale, dict) and stale.get("client_uuid"):
                stale["status"] = "incomplete_reboot"
                self.net.queue_session(stale)
        except Exception:
            pass

    def _write_marker(self):
        try:
            with open(INCOMPLETE_MARKER, "w") as f:
                json.dump(self._build_session_payload("incomplete_reboot"), f)
        except Exception:
            pass

    def _clear_marker(self):
        try:
            os.remove(INCOMPLETE_MARKER)
        except Exception:
            pass

    def _log_event(self, event_type, reading, causes=None, cue="none"):
        self.event_seq += 1
        elapsed = time.ticks_diff(time.ticks_ms(), self.session_start_ms)
        self.events.append({
            "client_event_id": "%s_%d" % (self.client_uuid, self.event_seq),
            "seq": self.event_seq,
            "rep_index": self.rep,
            "episode_id": self.episode_id,
            "elapsed_ms": max(0, elapsed),
            "valid_hold_ms": self.session_valid_ms,
            "event_type": event_type,
            "causes": list(causes or []),
            "cue": cue,
            "fsr_pct": reading["fsr_pct"],
            "tof_mm": reading["tof_mm"],
            "tilt_deg": reading["tilt_deg"],
        })
        if len(self.events) > 120:
            self.events = self.events[-120:]

    def _check_causes(self, reading):
        if reading["fault"]:
            return ["sensor_fault"]
        r = self.cfg["routine"]
        causes = []
        if not (r["fsr_min_pct"] <= reading["fsr_pct"] <= r["fsr_max_pct"]):
            causes.append("squeeze")
        if not (r["tof_min_mm"] <= reading["tof_mm"] <= r["tof_max_mm"]):
            causes.append("compression")
        # Freeze tilt violation checks while motor is vibrating/settling
        if not self.motor.is_settling():
            if reading["tilt_deg"] > float(r["tilt_max_deg"]):
                causes.append("tilt")
        elif "tilt" in self.active_causes:
            causes.append("tilt")
        return causes

    def _pick_cue(self, causes):
        for name in ("squeeze", "compression", "tilt"):
            if name in causes:
                return name
        return "none"

    def start_workout(self, reading):
        self.client_uuid = make_uuid("ses")
        self.state = "READY"
        self.rep = 1
        self.hold_ms = 0
        self.session_valid_ms = 0
        self.session_start_ms = time.ticks_ms()
        self.stable_since_ms = None
        self.violation_since_ms = None
        self.recovery_since_ms = None
        self.events = []
        self.event_seq = 0
        self.episode_id = 0
        self.in_episode = False
        self.active_causes = []
        self._settling_logged = False
        self.motor.trigger("start")
        self._log_event("state_change", reading, [], "start")
        self._write_marker()
        print("Workout START:", self.client_uuid, "reps=", self.cfg["routine"].get("reps"))

    def finish_workout(self, status, reading):
        self.state = "COMPLETE" if status == "completed" else ("FAULT" if status == "fault" else "STOPPED")
        self._log_event("state_change", reading, self.active_causes, "complete" if status == "completed" else "none")
        if status == "completed":
            self.motor.trigger("complete")
        else:
            self.motor.off()
        print("Workout END:", status, "rep=", self.rep, "valid_ms=", self.session_valid_ms)
        payload = self._build_session_payload(status)
        self._clear_marker()
        res = self.net.post_json("upload_session", payload, timeout_s=2.5)
        if not (res and res.get("ok")):
            self.net.queue_session(payload)

    def _build_session_payload(self, status):
        r = self.cfg["routine"]
        elapsed = time.ticks_diff(time.ticks_ms(), self.session_start_ms) if self.session_start_ms else 0
        completed_reps = r["reps"] if status == "completed" else max(0, self.rep - 1)
        return {
            "client_uuid": self.client_uuid,
            "participant_id": self.cfg.get("participant_id"),
            "participant_name": self.cfg.get("participant_name", "My Practice"),
            "routine_id": r.get("id"),
            "routine_name": r.get("name", "Ring Routine"),
            "routine_version": r.get("version", 1),
            "settings_snapshot": r,
            "calibration_snapshot": self.cfg.get("calibration", {}),
            "status": status,
            "planned_reps": r.get("reps", 5),
            "completed_reps": completed_reps,
            "valid_hold_ms": self.session_valid_ms,
            "elapsed_wall_ms": max(0, elapsed),
            "events": self.events,
        }

    def step_fsm(self, reading, dt_ms, now_ms):
        if self.state in ("IDLE", "COMPLETE", "STOPPED", "FAULT"):
            return

        if reading["fault"]:
            self.finish_workout("fault", reading)
            return

        r = self.cfg["routine"]
        target_hold_ms = int(r["hold_seconds"]) * 1000
        recovery_ms = int(r["recovery_seconds"]) * 1000
        causes = self._check_causes(reading)

        if self.state == "READY":
            if not causes:
                if self.stable_since_ms is None:
                    self.stable_since_ms = now_ms
                elif time.ticks_diff(now_ms, self.stable_since_ms) >= STABILIZE_MS:
                    self.state = "HOLDING"
                    self.stable_since_ms = None
                    self.violation_since_ms = None
                    self._log_event("state_change", reading, [], "none")
                    print("State: READY -> HOLDING (rep %d)" % self.rep)
            else:
                self.stable_since_ms = None

        elif self.state == "HOLDING":
            if not causes:
                self.violation_since_ms = None
                self.hold_ms += dt_ms
                self.session_valid_ms += dt_ms
                if self.hold_ms >= target_hold_ms:
                    self.hold_ms = target_hold_ms
                    self._log_event("rep_complete", reading, [], "rep_done")
                    if self.rep >= int(r["reps"]):
                        self.finish_workout("completed", reading)
                    else:
                        self.state = "RECOVERY"
                        self.recovery_since_ms = now_ms
                        self.motor.trigger("rep_done")
                        print("Rep %d complete -> RECOVERY" % self.rep)
            else:
                # Do NOT advance hold_ms while out of range
                if self.violation_since_ms is None:
                    self.violation_since_ms = now_ms
                elif time.ticks_diff(now_ms, self.violation_since_ms) >= VIOLATION_MS:
                    self.state = "CORRECTING"
                    self.violation_since_ms = None
                    self.in_episode = True
                    self.episode_id += 1
                    self.active_causes = causes
                    cue = self._pick_cue(causes)
                    self.last_cue_name = cue
                    self.last_cue_ms = now_ms
                    self.motor.trigger(cue)
                    self._log_event("episode_start", reading, causes, cue)
                    print("State: HOLDING -> CORRECTING causes=%s cue=%s" % (causes, cue))

        elif self.state == "CORRECTING":
            if not causes:
                if self.stable_since_ms is None:
                    self.stable_since_ms = now_ms
                elif time.ticks_diff(now_ms, self.stable_since_ms) >= STABILIZE_MS:
                    self.in_episode = False
                    self.active_causes = []
                    self.stable_since_ms = None
                    self.state = "HOLDING"
                    self._log_event("episode_end", reading, [], "none")
                    print("State: CORRECTING -> HOLDING")
            else:
                self.stable_since_ms = None
                if causes != self.active_causes:
                    self.active_causes = causes
                    cue = self._pick_cue(causes)
                    self._log_event("cause_change", reading, causes, cue)
                if time.ticks_diff(now_ms, self.last_cue_ms) >= CUE_COOLDOWN_MS:
                    cue = self._pick_cue(causes)
                    self.last_cue_name = cue
                    self.last_cue_ms = now_ms
                    self.motor.trigger(cue)

        elif self.state == "RECOVERY":
            released = reading["fsr_pct"] < max(10.0, float(r["fsr_min_pct"]) - 10.0)
            elapsed_rec = time.ticks_diff(now_ms, self.recovery_since_ms)
            if elapsed_rec >= recovery_ms and released:
                self.rep += 1
                self.hold_ms = 0
                self.state = "READY"
                self.stable_since_ms = None
                self._log_event("state_change", reading, [], "none")
                print("State: RECOVERY -> READY (rep %d)" % self.rep)

        if not self.motor.is_settling():
            self._settling_logged = False
        elif self.state == "HOLDING" and not self._settling_logged:
            self._log_event("motor_settling", reading, [], self.last_cue_name)
            self._settling_logged = True

    def handle_commands(self, commands, reading):
        for cmd in commands:
            cid = cmd.get("id")
            ctype = cmd.get("command_type")
            payload = cmd.get("payload") or {}
            ok = True
            err = ""
            do_reboot = False
            print("Cmd:", cid, ctype)

            if ctype in ("apply_routine", "start_workout"):
                if isinstance(payload.get("routine"), dict):
                    self.cfg["routine"] = payload["routine"]
                if isinstance(payload.get("calibration"), dict):
                    self.cfg["calibration"] = payload["calibration"]
                if "participant_id" in payload:
                    self.cfg["participant_id"] = payload["participant_id"]
                    self.cfg["participant_name"] = payload.get("participant_name", "My Practice")
                save_active_config(self.cfg)
                if ctype == "start_workout":
                    if reading["fault"]:
                        self.sensors.init_bus()
                        reading = self.sensors.read_all(self.cfg["calibration"])
                    if reading["fault"]:
                        ok = False
                        err = "Sensor fault: " + self.sensors.last_error
                        self.state = "FAULT"
                    else:
                        self.start_workout(reading)
            elif ctype == "stop_workout":
                if self.state in ("READY", "HOLDING", "CORRECTING", "RECOVERY"):
                    self.finish_workout("stopped", reading)
                else:
                    self.state = "IDLE"
            elif ctype == "test_motor":
                pattern = payload.get("pattern") or "test_all"
                if pattern not in MotorHaptics.PATTERNS:
                    pattern = "test_all"
                self.motor.trigger(pattern)
            elif ctype == "motor_probe":
                self.motor.trigger("probe")
            elif ctype == "ota_update":
                if self.state in ("READY", "HOLDING", "CORRECTING", "RECOVERY"):
                    ok = False
                    err = "Stop active workout before OTA"
                else:
                    self.motor.off()
                    ok, err, do_reboot = apply_ota_update(self.net, payload)
            elif ctype == "reboot":
                self.motor.off()
                ok = True
                err = ""
                do_reboot = True
            else:
                ok = False
                err = "Unknown command"

            self.net.ack_command(cid, ok=ok, error_message=err, retries=3 if do_reboot else 1)
            if do_reboot:
                print("Rebooting...")
                time.sleep_ms(300)
                machine.reset()

    def run(self):
        print(
            "FormLoop starting (%s) - I2C scan:" % FW_VERSION,
            [hex(a) for a in self.sensors.i2c.scan()],
            "us_ok:",
            self.sensors.us_ok,
            "fsr_adc_busy:",
            self.sensors.fsr_adc_busy_count,
        )
        self.net.ensure_wifi()

        while True:
            now = time.ticks_ms()
            dt_ms = time.ticks_diff(now, self.last_tick_ms)
            self.last_tick_ms = now
            if dt_ms < 0 or dt_ms > 1000:
                dt_ms = LOOP_MS

            self.motor.update()
            reading = self.sensors.read_all(self.cfg["calibration"])
            if reading["fault"] and self.state in ("IDLE", "FAULT"):
                if time.ticks_diff(now, self.last_i2c_retry_ms) >= I2C_RETRY_MS:
                    self.last_i2c_retry_ms = now
                    if self.sensors.init_bus():
                        if self.state == "FAULT":
                            self.state = "IDLE"
                            print("Sensors recovered -> IDLE")
                        else:
                            print("Sensors recovered:", [hex(a) for a in self.sensors.i2c.scan()], "us_ok:", self.sensors.us_ok)
                        reading = self.sensors.read_all(self.cfg["calibration"])
                    elif time.ticks_diff(now, self._last_fault_log_ms) >= 10000:
                        self._last_fault_log_ms = now
                        print(
                            "Sensor fault:",
                            self.sensors.last_error,
                            "fsr_adc_busy:",
                            self.sensors.fsr_adc_busy_count,
                        )

            self.step_fsm(reading, dt_ms, now)

            hb_period = HEARTBEAT_ACTIVE_MS if self.state in ("READY", "HOLDING", "CORRECTING", "RECOVERY") else HEARTBEAT_IDLE_MS
            if (not self.motor._active) and time.ticks_diff(now, self.last_hb_ms) >= hb_period:
                self.last_hb_ms = now
                if self.net.ensure_wifi():
                    self.net.flush_queue()
                    r = self.cfg["routine"]
                    c = self.cfg["calibration"]
                    if self.active_causes:
                        hb_causes = self.active_causes
                    elif reading["fault"]:
                        hb_causes = ["sensor_fault"]
                        if not reading["tof_ok"]:
                            hb_causes.append("tof_missing")
                        if not reading["imu_ok"]:
                            hb_causes.append("imu_missing")
                    else:
                        hb_causes = []
                    res = self.net.post_json("heartbeat", {
                        "firmware_version": FW_VERSION,
                        "state": self.state,
                        "rep": self.rep,
                        "target_reps": r.get("reps", 5),
                        "hold_ms": self.hold_ms,
                        "target_hold_ms": int(r.get("hold_seconds", 5)) * 1000,
                        "fsr_raw": reading["fsr_raw"],
                        "fsr_pct": reading["fsr_pct"],
                        "tof_mm": reading["tof_mm"],
                        "tof_ok": reading["tof_ok"],
                        "pitch_deg": reading["pitch_deg"],
                        "roll_deg": reading["roll_deg"],
                        "tilt_deg": reading["tilt_deg"],
                        "imu_ok": reading["imu_ok"],
                        "causes": hb_causes,
                        "cue": self.last_cue_name,
                        "ack_routine_id": r.get("id"),
                        "ack_routine_version": r.get("version"),
                        "ack_calibration_id": c.get("id"),
                    }, timeout_s=1.2)
                    if res is None:
                        if self._hb_ok:
                            self._hb_ok = False
                            print(
                                "Heartbeat failed:",
                                self.net.last_error,
                                "fsr_adc_busy:",
                                self.sensors.fsr_adc_busy_count,
                            )
                    else:
                        if not self._hb_ok:
                            self._hb_ok = True
                            print("Heartbeat OK")
                        if res.get("commands"):
                            self.handle_commands(res["commands"], reading)
                gc.collect()
                self.motor.update()

            time.sleep_ms(LOOP_MS)


def main():
    app = FormLoopApp()
    try:
        app.run()
    except KeyboardInterrupt:
        app.motor.off()
        print("FormLoop stopped.")
    except Exception as e:
        app.motor.off()
        print("FormLoop error:", e)
        raise


if __name__ == "__main__":
    main()
