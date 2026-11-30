#!/usr/bin/env python3
"""Stage SHA-256 verified firmware files and push Wi-Fi OTA updates to FormLoop."""
import argparse
import hashlib
import json
import os
import py_compile
import secrets
import shutil
import subprocess
import sys
import tempfile
import time

REPO_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
FW_DIR = os.path.join(REPO_ROOT, "firmware")
if not os.path.isdir(FW_DIR):
    FW_DIR = REPO_ROOT

DEFAULT_BASE_URL = "http://192.168.50.1/formloop/ota"
DEFAULT_OTA_ROOT = "/srv/http/formloop/ota"
DEFAULT_DB_BOOTSTRAP = "/srv/http/formloop/auth-system/config/db.php"

KNOWN_TARGETS = {
    "sensors.py": "/sensors.py",
    "wifi_client.py": "/wifi_client.py",
    "formloop_main.py": "/formloop_main.py",
    "config.example.py": "/config_example.py",
    "config.py": "/config.py",
    "boot_main.py": "/main.py",
}

PHP_ENQUEUE = r"""
$in = json_decode(stream_get_contents(STDIN), true);
if (!is_array($in) || empty($in['bootstrap'])) {
    fwrite(STDERR, "Invalid JSON input\n");
    exit(2);
}
require_once $in['bootstrap'];
$pdo = db();
$stmt = $pdo->prepare('SELECT id, user_id, firmware_version, last_seen_at, live_state FROM devices WHERE device_uid = ? LIMIT 1');
$stmt->execute([$in['device_uid']]);
$dev = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$dev) {
    fwrite(STDERR, "Device not found: " . $in['device_uid'] . "\n");
    exit(3);
}
$pdo->beginTransaction();
$cancel = $pdo->prepare(
    "UPDATE device_commands
     SET status = 'cancelled', error_message = 'Superseded by newer Wi-Fi OTA'
     WHERE device_id = ? AND command_type IN ('ota_update', 'reboot') AND status = 'pending'"
);
$cancel->execute([(int) $dev['id']]);
$ins = $pdo->prepare(
    "INSERT INTO device_commands (user_id, device_id, command_type, payload_json, status)
     VALUES (?, ?, ?, ?, 'pending')"
);
$ins->execute([
    (int) $dev['user_id'],
    (int) $dev['id'],
    $in['command_type'],
    json_encode($in['payload'], JSON_UNESCAPED_SLASHES),
]);
$cmdId = (int) $pdo->lastInsertId();
$pdo->commit();
echo json_encode([
    'command_id' => $cmdId,
    'device_id' => (int) $dev['id'],
    'firmware_version' => $dev['firmware_version'],
    'last_seen_at' => $dev['last_seen_at'],
    'live_state' => $dev['live_state'],
]);
"""

PHP_POLL = r"""
$in = json_decode(stream_get_contents(STDIN), true);
require_once $in['bootstrap'];
$pdo = db();
$c = $pdo->prepare('SELECT id, status, error_message, acked_at FROM device_commands WHERE id = ? LIMIT 1');
$c->execute([(int) $in['command_id']]);
$cmd = $c->fetch(PDO::FETCH_ASSOC);
$d = $pdo->prepare('SELECT firmware_version, last_seen_at, live_state, live_tof_ok, live_imu_ok FROM devices WHERE id = ? LIMIT 1');
$d->execute([(int) $in['device_id']]);
$dev = $d->fetch(PDO::FETCH_ASSOC);
echo json_encode(['command' => $cmd, 'device' => $dev]);
"""


def _run_php_json(code, payload):
    proc = subprocess.run(
        ["php", "-r", code],
        input=json.dumps(payload),
        text=True,
        capture_output=True,
        check=False,
    )
    if proc.returncode != 0:
        msg = (proc.stderr or proc.stdout or "PHP helper failed").strip()
        raise RuntimeError(msg)
    try:
        return json.loads(proc.stdout)
    except json.JSONDecodeError as exc:
        raise RuntimeError(f"Unexpected PHP output: {proc.stdout!r}") from exc


def _resolve_file_specs(raw_specs, no_config, include_main):
    specs = []
    if raw_specs:
        for item in raw_specs:
            if ":" in item:
                src_raw, dst = item.split(":", 1)
                src = src_raw if os.path.isabs(src_raw) else os.path.join(FW_DIR, src_raw)
            else:
                name = os.path.basename(item)
                src = item if os.path.isabs(item) else os.path.join(FW_DIR, item)
                if name not in KNOWN_TARGETS:
                    raise ValueError(f"Unknown file '{item}': pass src:/dst mapping")
                dst = KNOWN_TARGETS[name]
            specs.append((src, dst))
        return specs

    defaults = ["sensors.py", "wifi_client.py", "formloop_main.py", "config.example.py"]
    if not no_config and os.path.isfile(os.path.join(FW_DIR, "config.py")):
        defaults.append("config.py")
    if include_main:
        defaults.append("boot_main.py")

    for name in defaults:
        specs.append((os.path.join(FW_DIR, name), KNOWN_TARGETS[name]))
    return specs


def _compile_and_hash(src_path):
    if not os.path.isfile(src_path):
        raise FileNotFoundError(f"Firmware file missing: {src_path}")
    if src_path.endswith(".py"):
        with tempfile.NamedTemporaryFile(suffix=".pyc") as tmp_pyc:
            py_compile.compile(src_path, cfile=tmp_pyc.name, doraise=True)
    h = hashlib.sha256()
    size = 0
    with open(src_path, "rb") as f:
        while True:
            chunk = f.read(65536)
            if not chunk:
                break
            h.update(chunk)
            size += len(chunk)
    return h.hexdigest(), size


def _cleanup_staging(stage_dir, ota_root):
    if stage_dir and os.path.isdir(stage_dir):
        shutil.rmtree(stage_dir, ignore_errors=True)
    if ota_root and os.path.isdir(ota_root):
        try:
            if not os.listdir(ota_root):
                os.rmdir(ota_root)
        except OSError:
            pass


def _parse_args(argv):
    p = argparse.ArgumentParser(description="Push FormLoop MicroPython OTA update over Wi-Fi")
    p.add_argument("--device-uid", default="esp32-cam-01", help="Target device UID in MariaDB")
    p.add_argument("--no-config", action="store_true", help="Skip pushing firmware/config.py")
    p.add_argument("--include-main", action="store_true", help="Also update /main.py (boot_main.py)")
    p.add_argument("--reboot-only", action="store_true", help="Queue a wireless reboot command only")
    p.add_argument("--timeout", type=int, default=30, help="Seconds to wait for device ACK")
    p.add_argument("--base-url", default=DEFAULT_BASE_URL, help="Base HTTP URL served to ESP32-CAM")
    p.add_argument("--ota-root", default=DEFAULT_OTA_ROOT, help="Webroot directory for temporary staging")
    p.add_argument("--db-bootstrap", default=DEFAULT_DB_BOOTSTRAP, help="Path to FormLoop db.php")
    p.add_argument("--files", nargs="+", help="Optional subset of firmware files (or src:/dst pairs)")
    return p.parse_args(argv)


def main(argv=None):
    args = _parse_args(argv)
    if not os.path.isfile(args.db_bootstrap):
        print(f"ERROR: db.php not found at {args.db_bootstrap}", file=sys.stderr)
        return 1

    stage_dir = None
    try:
        if args.reboot_only:
            cmd_type = "reboot"
            payload = {}
            print(f"== Queuing wireless reboot for {args.device_uid} ==")
        else:
            specs = _resolve_file_specs(args.files, args.no_config, args.include_main)
            if not specs:
                print("ERROR: No files selected for OTA.", file=sys.stderr)
                return 1

            prepared = []
            for src, dst in specs:
                sha256, size = _compile_and_hash(src)
                prepared.append((src, dst, sha256, size))

            run_id = secrets.token_hex(6)
            os.makedirs(args.ota_root, mode=0o755, exist_ok=True)
            stage_dir = os.path.join(args.ota_root, run_id)
            os.makedirs(stage_dir, mode=0o755, exist_ok=True)

            files_manifest = []
            allow_main = False
            print(f"== Staging {len(prepared)} verified file(s) in {stage_dir} ==")
            for idx, (src, dst, sha256, size) in enumerate(prepared):
                safe_name = f"f{idx}_{os.path.basename(src)}.ota"
                staged_file = os.path.join(stage_dir, safe_name)
                shutil.copyfile(src, staged_file)
                os.chmod(staged_file, 0o644)
                if dst == "/main.py":
                    allow_main = True
                files_manifest.append({"src": safe_name, "dst": dst, "sha256": sha256, "size": size})
                print(f"   {os.path.basename(src):18s} -> {dst:18s} ({size:5d} B, sha256:{sha256[:12]}...)")

            cmd_type = "ota_update"
            payload = {
                "base_url": f"{args.base_url.rstrip('/')}/{run_id}",
                "files": files_manifest,
                "reboot": True,
                "allow_main": allow_main,
            }

        enq = _run_php_json(PHP_ENQUEUE, {
            "bootstrap": args.db_bootstrap,
            "device_uid": args.device_uid,
            "command_type": cmd_type,
            "payload": payload,
        })
        cmd_id = enq["command_id"]
        dev_id = enq["device_id"]
        pre_seen = enq.get("last_seen_at") or ""
        print(
            f"Queued command #{cmd_id} ({cmd_type}) for {args.device_uid} "
            f"(was fw={enq.get('firmware_version')}, last_seen={pre_seen or 'never'})"
        )

        deadline = time.monotonic() + max(5, args.timeout)
        acked_at = None
        while time.monotonic() < deadline:
            res = _run_php_json(PHP_POLL, {
                "bootstrap": args.db_bootstrap,
                "command_id": cmd_id,
                "device_id": dev_id,
            })
            cmd = res.get("command") or {}
            status = cmd.get("status")
            if status == "acked":
                acked_at = cmd.get("acked_at") or pre_seen
                print(f"Command #{cmd_id} ACKED at {acked_at}.")
                break
            if status in ("failed", "cancelled"):
                print(f"ERROR: Command #{cmd_id} {status}: {cmd.get('error_message', '')}", file=sys.stderr)
                return 1
            time.sleep(0.5)
        else:
            print(f"ERROR: Timed out waiting {args.timeout}s for command #{cmd_id} ACK.", file=sys.stderr)
            return 1

        # Remove staged files immediately after ACK before waiting for reboot heartbeat
        _cleanup_staging(stage_dir, args.ota_root)
        stage_dir = None

        baseline = max(pre_seen, acked_at or "")
        print("Waiting up to 15s for post-reboot heartbeat...")
        reboot_deadline = time.monotonic() + 15.0
        while time.monotonic() < reboot_deadline:
            res = _run_php_json(PHP_POLL, {
                "bootstrap": args.db_bootstrap,
                "command_id": cmd_id,
                "device_id": dev_id,
            })
            dev = res.get("device") or {}
            seen = dev.get("last_seen_at") or ""
            if seen and seen > baseline:
                print(
                    f"ONLINE post-reboot: fw={dev.get('firmware_version')} state={dev.get('live_state')} "
                    f"tof_ok={dev.get('live_tof_ok')} imu_ok={dev.get('live_imu_ok')} last_seen={seen}"
                )
                return 0
            time.sleep(0.5)

        print("WARN: Command was ACKed, but no fresh heartbeat arrived within 15s.", file=sys.stderr)
        return 1
    except Exception as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        return 1
    finally:
        _cleanup_staging(stage_dir, args.ota_root)


if __name__ == "__main__":
    sys.exit(main())
