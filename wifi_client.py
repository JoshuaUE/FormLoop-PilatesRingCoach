"""Resilient Wi-Fi + HTTP JSON client for ESP32-CAM MicroPython.

Uses raw socket with tight timeouts so network hiccups never freeze the
local workout control loop. Supports capped TX power for 134N3P 5V boost
stability, backup Wi-Fi failover, bounded flash session queue, and
streaming SHA-256 Wi-Fi OTA updates.
"""
import gc
import hashlib
import json
import network
import os
import socket
import time

try:
    import ubinascii as binascii
except ImportError:
    import binascii

QUEUE_FILE = "/pending_sessions.json"
FS_ROOT = ""
_HEX_CHARS = "0123456789abcdef"


def _parse_url(url):
    proto = "http"
    rest = url
    if url.startswith("http://"):
        rest = url[7:]
    elif url.startswith("https://"):
        proto = "https"
        rest = url[8:]
    slash = rest.find("/")
    if slash == -1:
        host_port = rest
        path = "/"
    else:
        host_port = rest[:slash]
        path = rest[slash:]
    if ":" in host_port:
        host, port_s = host_port.split(":", 1)
        port = int(port_s)
    else:
        host = host_port
        port = 443 if proto == "https" else 80
    return proto, host, port, path


class FormLoopNet:
    def __init__(self, ssid, password, server_url, device_token, tx_power_dbm=8.5, backup_networks=None):
        self.ssid = ssid
        self.password = password
        self.server_url = server_url
        self.device_token = device_token
        self.tx_power_dbm = tx_power_dbm
        nets = []
        if ssid:
            nets.append((ssid, password))
        for item in (backup_networks or []):
            if isinstance(item, (tuple, list)) and len(item) >= 1 and item[0]:
                nets.append((item[0], item[1] if len(item) > 1 else ""))
        self._networks = nets or [(ssid, password)]
        self._net_idx = 0
        self._last_tried_idx = 0

        self.wlan = network.WLAN(network.STA_IF)
        self._last_connect_try = -20000
        self._was_connected = False
        self._last_err_ms = -30000
        self.last_error = ""
        self.proto, self.host, self.port, self.base_path = _parse_url(server_url)

    def _log_err(self, msg):
        self.last_error = msg
        now = time.ticks_ms()
        if time.ticks_diff(now, self._last_err_ms) >= 5000:
            self._last_err_ms = now
            print("Net error:", msg)

    def ensure_wifi(self):
        if self.wlan.isconnected():
            if not self._was_connected:
                self._was_connected = True
                if self._last_tried_idx == 0:
                    self._net_idx = 0
                print("Wi-Fi connected:", self.wlan.ifconfig()[0])
            return True

        if self._was_connected:
            self._was_connected = False
            print("Wi-Fi disconnected, reconnecting...")

        now = time.ticks_ms()
        if time.ticks_diff(now, self._last_connect_try) < 10000:
            return False
        self._last_connect_try = now
        try:
            self.wlan.active(True)
            if self.tx_power_dbm is not None:
                try:
                    self.wlan.config(txpower=self.tx_power_dbm)
                except Exception:
                    pass
            connecting_stat = getattr(network, "STAT_CONNECTING", 1001)
            if not self.wlan.isconnected() and self.wlan.status() != connecting_stat:
                idx = self._net_idx % len(self._networks)
                self._last_tried_idx = idx
                target_ssid, target_pw = self._networks[idx]
                self._net_idx = (idx + 1) % len(self._networks)
                if target_pw:
                    self.wlan.connect(target_ssid, target_pw)
                else:
                    self.wlan.connect(target_ssid)
        except Exception as e:
            self._log_err("wifi:" + str(e))
        if self.wlan.isconnected():
            self._was_connected = True
            if self._last_tried_idx == 0:
                self._net_idx = 0
            print("Wi-Fi connected:", self.wlan.ifconfig()[0])
            return True
        return False

    def post_json(self, action, payload, timeout_s=1.8):
        if not self.wlan.isconnected():
            return None
        body = json.dumps(payload).encode("utf-8")
        sep = "&" if "?" in self.base_path else "?"
        path = "%s%saction=%s" % (self.base_path, sep, action)
        default_port = 443 if self.proto == "https" else 80
        host_hdr = self.host if self.port == default_port else "%s:%d" % (self.host, self.port)
        req = (
            "POST %s HTTP/1.0\r\n"
            "Host: %s\r\n"
            "Content-Type: application/json\r\n"
            "X-Device-Token: %s\r\n"
            "Content-Length: %d\r\n"
            "Connection: close\r\n\r\n"
        ) % (path, host_hdr, self.device_token, len(body))

        sock = None
        try:
            addr = socket.getaddrinfo(self.host, self.port)[0][-1]
            sock = socket.socket()
            sock.settimeout(timeout_s)
            sock.connect(addr)
            if self.proto == "https":
                import ssl
                sock = ssl.wrap_socket(sock, server_hostname=self.host)
            sock.sendall(req.encode("utf-8") + body)
            chunks = []
            while True:
                data = sock.recv(512)
                if not data:
                    break
                chunks.append(data)
            raw = b"".join(chunks).decode("utf-8", "ignore")
            split_idx = raw.find("\r\n\r\n")
            if split_idx == -1:
                self._log_err("%s: malformed HTTP response" % action)
                return None
            header_txt = raw[:split_idx]
            status_line = header_txt.split("\r\n", 1)[0]
            status_code = 0
            parts = status_line.split(" ", 2)
            if len(parts) >= 2:
                try:
                    status_code = int(parts[1])
                except Exception:
                    status_code = 0
            body_txt = raw[split_idx + 4:].strip()
            if status_code < 200 or status_code >= 300:
                self._log_err("%s HTTP %d: %s" % (action, status_code, body_txt[:120]))
                return None
            start = body_txt.find("{")
            end = body_txt.rfind("}")
            if start != -1 and end != -1:
                self.last_error = ""
                return json.loads(body_txt[start:end + 1])
            self._log_err("%s: invalid JSON body" % action)
            return None
        except Exception as e:
            self._log_err("%s: %s" % (action, e))
            return None
        finally:
            if sock is not None:
                try:
                    sock.close()
                except Exception:
                    pass

    def ack_command(self, cmd_id, ok=True, error_message="", retries=1):
        payload = {
            "command_id": cmd_id,
            "status": "acked" if ok else "failed",
            "error_message": error_message,
        }
        attempts = max(1, int(retries))
        for i in range(attempts):
            res = self.post_json("ack", payload, timeout_s=1.5)
            if res is not None:
                return res
            if i + 1 < attempts:
                time.sleep_ms(200)
        return None

    def queue_session(self, session_payload):
        items = self._load_queue()
        items.append(session_payload)
        items = items[-10:]
        try:
            with open(QUEUE_FILE, "w") as f:
                json.dump(items, f)
        except Exception:
            pass

    def flush_queue(self):
        if not self.wlan.isconnected():
            return 0
        items = self._load_queue()
        if not items:
            return 0
        remaining = []
        sent = 0
        for item in items:
            res = self.post_json("upload_session", item, timeout_s=2.5)
            if res and res.get("ok"):
                sent += 1
            else:
                remaining.append(item)
        try:
            with open(QUEUE_FILE, "w") as f:
                json.dump(remaining, f)
        except Exception:
            pass
        return sent

    def _load_queue(self):
        try:
            with open(QUEUE_FILE, "r") as f:
                data = json.load(f)
                return data if isinstance(data, list) else []
        except Exception:
            return []

    def download_file(self, url, dst_path, expected_sha256, expected_size=None, timeout_s=5.0):
        """Stream an HTTP/1.0 GET response to dst_path while verifying byte size and SHA-256."""
        if not _is_valid_sha256(expected_sha256):
            return False, "Invalid expected sha256"
        exp_hex = expected_sha256.lower()
        proto, host, port, path = _parse_url(url)
        if proto != self.proto or host != self.host:
            return False, "Rejected foreign OTA host"

        default_port = 443 if proto == "https" else 80
        host_hdr = host if port == default_port else "%s:%d" % (host, port)
        req = (
            "GET %s HTTP/1.0\r\n"
            "Host: %s\r\n"
            "Connection: close\r\n\r\n"
        ) % (path, host_hdr)

        sock = None
        f = None
        completed = False
        try:
            addr = socket.getaddrinfo(host, port)[0][-1]
            sock = socket.socket()
            sock.settimeout(timeout_s)
            sock.connect(addr)
            if proto == "https":
                import ssl
                sock = ssl.wrap_socket(sock, server_hostname=host)
            sock.sendall(req.encode("utf-8"))

            buf = b""
            split_idx = -1
            while True:
                chunk = sock.recv(512)
                if not chunk:
                    break
                buf += chunk
                split_idx = buf.find(b"\r\n\r\n")
                if split_idx != -1:
                    break
                if len(buf) > 2048:
                    return False, "Header too large"
            if split_idx == -1:
                return False, "Malformed HTTP response"

            header_txt = buf[:split_idx].decode("utf-8", "ignore")
            first_line = header_txt.split("\r\n", 1)[0]
            parts = first_line.split(" ", 2)
            status_code = 0
            if len(parts) >= 2:
                try:
                    status_code = int(parts[1])
                except Exception:
                    status_code = 0
            if status_code != 200:
                return False, "HTTP %d" % status_code

            body_init = buf[split_idx + 4:]
            buf = b""
            hasher = hashlib.sha256()
            total_bytes = 0
            f = open(dst_path, "wb")
            if body_init:
                f.write(body_init)
                hasher.update(body_init)
                total_bytes += len(body_init)
                body_init = b""
            while True:
                data = sock.recv(512)
                if not data:
                    break
                f.write(data)
                hasher.update(data)
                total_bytes += len(data)
            f.close()
            f = None

            if total_bytes <= 0:
                return False, "Empty OTA payload"
            if expected_size is not None and int(expected_size) > 0 and total_bytes != int(expected_size):
                return False, "Size mismatch: got %d expected %d" % (total_bytes, int(expected_size))
            actual_hex = binascii.hexlify(hasher.digest()).decode()
            if actual_hex != exp_hex:
                return False, "SHA-256 mismatch"
            completed = True
            return True, ""
        except Exception as e:
            return False, "ota_dl:%s" % e
        finally:
            if f is not None:
                try:
                    f.close()
                except Exception:
                    pass
            if sock is not None:
                try:
                    sock.close()
                except Exception:
                    pass
            if not completed:
                _remove_quiet(dst_path)


def _is_valid_sha256(val):
    if not isinstance(val, str) or len(val) != 64:
        return False
    for ch in val.lower():
        if ch not in _HEX_CHARS:
            return False
    return True


def _has_bad_path_chars(path):
    if ".." in path or "//" in path:
        return True
    for ch in (" ", "\t", "\r", "\n"):
        if ch in path:
            return True
    return False


def _remove_quiet(path):
    try:
        os.remove(path)
    except OSError:
        pass


def _replace_file(src_tmp, dst_path):
    try:
        os.rename(src_tmp, dst_path)
    except OSError:
        _remove_quiet(dst_path)
        os.rename(src_tmp, dst_path)


def _set_ota_led(active):
    try:
        from machine import Pin
        Pin(33, Pin.OUT, value=0 if active else 1)
    except Exception:
        pass


def apply_ota_update(net, payload):
    """Download, verify SHA-256 for every file, then atomically swap staged files."""
    if not isinstance(payload, dict):
        return False, "Invalid OTA payload", False
    base_url = payload.get("base_url")
    files = payload.get("files")
    if not isinstance(base_url, str) or not base_url:
        return False, "Missing base_url", False
    b_proto, b_host, _, _ = _parse_url(base_url)
    if b_proto != net.proto or b_host != net.host:
        return False, "Rejected foreign OTA base_url", False
    if not isinstance(files, list) or len(files) == 0 or len(files) > 10:
        return False, "Invalid OTA file list", False

    allow_main = bool(payload.get("allow_main", False))
    base_clean = base_url.rstrip("/")
    fs_root = FS_ROOT.rstrip("/") if FS_ROOT else ""
    seen_dsts = set()
    plan = []

    for item in files:
        if not isinstance(item, dict):
            return False, "Invalid OTA file entry", False
        src = item.get("src")
        dst = item.get("dst")
        sha = item.get("sha256")
        size = item.get("size")
        if not isinstance(src, str) or not src or _has_bad_path_chars(src):
            return False, "Invalid OTA src", False
        if not isinstance(dst, str) or len(dst) <= 1 or not dst.startswith("/") or _has_bad_path_chars(dst):
            return False, "Invalid OTA dst", False
        if dst.endswith(".new"):
            return False, "Invalid OTA dst suffix", False
        if dst == "/main.py" and not allow_main:
            return False, "Replacing /main.py requires allow_main", False
        if not _is_valid_sha256(sha):
            return False, "Invalid OTA sha256", False
        if size is not None:
            try:
                size = int(size)
            except Exception:
                return False, "Invalid OTA size", False
            if size <= 0:
                return False, "Invalid OTA size", False

        fs_dst = (fs_root + dst) if fs_root else dst
        if fs_dst in seen_dsts:
            return False, "Duplicate OTA dst", False
        seen_dsts.add(fs_dst)
        url = "%s/%s" % (base_clean, src.lstrip("/"))
        plan.append((url, fs_dst, sha, size))

    if not net.wlan.isconnected():
        return False, "Wi-Fi not connected", False

    staged = []
    _set_ota_led(True)
    try:
        for url, fs_dst, sha, size in plan:
            tmp_path = fs_dst + ".new"
            staged.append((tmp_path, fs_dst))
            gc.collect()
            ok, err = net.download_file(url, tmp_path, sha, expected_size=size)
            if not ok:
                for t_path, _ in staged:
                    _remove_quiet(t_path)
                return False, err, False

        for tmp_path, fs_dst in staged:
            _replace_file(tmp_path, fs_dst)
        gc.collect()
        return True, "", bool(payload.get("reboot", True))
    except Exception as e:
        for t_path, _ in staged:
            _remove_quiet(t_path)
        return False, "ota_commit:%s" % e, False
    finally:
        _set_ota_led(False)
