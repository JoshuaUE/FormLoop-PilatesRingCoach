"""Failsafe /main.py launcher for FormLoop AI-Thinker ESP32-CAM.

Launches formloop_main.main() on boot. If an uncaught runtime or import
exception prevents normal startup, puts outputs into a safe idle state and
stays online in Wi-Fi recovery mode so ota_update / reboot commands can repair
the board wirelessly without pulling it back onto the USB flashboard.
"""
import gc
import machine
import time


def _safe_hw_idle():
    for pin_num, val in ((4, 0), (13, 0), (33, 1)):
        try:
            machine.Pin(pin_num, machine.Pin.OUT, value=val)
        except Exception:
            pass


def _recovery_loop(err_text):
    _safe_hw_idle()
    print("FormLoop RECOVERY mode:", err_text)

    try:
        import config
    except ImportError:
        import config_example as config

    if getattr(config, "LOW_POWER_MODE", True):
        try:
            machine.freq(int(getattr(config, "CPU_FREQ_HZ", 80000000)))
        except Exception:
            pass

    from wifi_client import FormLoopNet, apply_ota_update

    net = FormLoopNet(
        config.WIFI_SSID,
        config.WIFI_PASSWORD,
        config.SERVER_URL,
        config.DEVICE_TOKEN,
        tx_power_dbm=getattr(config, "WIFI_TX_POWER_DBM", 8.5),
        backup_networks=getattr(config, "WIFI_BACKUP_NETWORKS", None),
    )

    try:
        while True:
            gc.collect()
            if net.ensure_wifi():
                res = net.post_json("heartbeat", {
                    "firmware_version": "recovery",
                    "state": "FAULT",
                    "rep": 0,
                    "target_reps": 0,
                    "hold_ms": 0,
                    "target_hold_ms": 0,
                    "fsr_raw": 0,
                    "fsr_pct": 0.0,
                    "tof_mm": 0,
                    "tof_ok": False,
                    "pitch_deg": 0.0,
                    "roll_deg": 0.0,
                    "tilt_deg": 0.0,
                    "imu_ok": False,
                    "causes": ["boot_error"],
                    "cue": "none",
                }, timeout_s=1.2)
                if res and res.get("commands"):
                    for cmd in res["commands"]:
                        cid = cmd.get("id")
                        ctype = cmd.get("command_type")
                        payload = cmd.get("payload") or {}
                        ok = True
                        err = ""
                        do_reboot = False
                        if ctype == "ota_update":
                            ok, err, do_reboot = apply_ota_update(net, payload)
                        elif ctype == "reboot":
                            do_reboot = True
                        else:
                            ok = False
                            err = "Recovery mode: boot_error (" + err_text[:120] + ")"
                        net.ack_command(cid, ok=ok, error_message=err, retries=3 if do_reboot else 1)
                        if do_reboot:
                            print("Recovery rebooting...")
                            time.sleep_ms(300)
                            machine.reset()
            time.sleep_ms(2000)
    except KeyboardInterrupt:
        _safe_hw_idle()
        raise


def _boot():
    _safe_hw_idle()
    try:
        import formloop_main
        formloop_main.main()
    except KeyboardInterrupt:
        _safe_hw_idle()
        raise
    except Exception as e:
        try:
            import sys
            if hasattr(sys, "print_exception"):
                sys.print_exception(e)
        except Exception:
            pass
        _recovery_loop(str(e))


if __name__ == "__main__":
    _boot()
