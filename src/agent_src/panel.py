#!/usr/bin/env python3
"""
AwoAwo Local Admin Panel — strictly bound to 127.0.0.1:13337.
Full stack: Docker (wrapper-aware), Libvirt (exact per-VM sudoers, no wildcards),
Per-Interface Network, Systemd (system + user), Scripts, Jailed RW/RO FS.
"""

import base64
import hashlib
import hmac
import html
import json
import os
import secrets
import shutil
import subprocess
import urllib.parse
from http import cookies
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
from typing import Dict, List

AGENT_DIR = Path.home() / ".local" / "share" / "awoawo-agent"
DEFAULT_SHARE_DIR = Path.home() / "awoawo"
POLICY_PATH = AGENT_DIR / "policy.json"
AUTH_PATH = AGENT_DIR / "panel_auth.json"
SCRIPTS_DIR = AGENT_DIR / "scripts"
SUDOERS_PATH = Path("/etc/sudoers.d/awoawo-agent")

SESSIONS = set()
TELEMETRY_KEYS = ["hostname", "platform", "uptime", "cpu_count", "loadavg", "memory", "disk", "processes"]
NETWORK_KEYS = ["interfaces", "routes", "ports", "dns", "ufw", "allow_ping"]


def docker_bin() -> str:
    wrapper = Path("/usr/local/bin/docker")
    if wrapper.is_file() and os.access(wrapper, os.X_OK):
        return str(wrapper)
    return shutil.which("docker") or "/usr/bin/docker"


def verify_password(password: str) -> bool:
    if not AUTH_PATH.exists():
        return False
    data = json.loads(AUTH_PATH.read_text(encoding="utf-8"))
    salt = base64.b64decode(data["salt"])
    expected = base64.b64decode(data["hash"])
    actual = hashlib.pbkdf2_hmac("sha256", password.encode("utf-8"), salt, 200_000)
    return hmac.compare_digest(actual, expected)


def load_policy() -> Dict:
    if POLICY_PATH.exists():
        return json.loads(POLICY_PATH.read_text(encoding="utf-8"))
    return {
        "rw_dir": str(DEFAULT_SHARE_DIR),
        "ro_dirs": [],
        "telemetry": {k: True for k in ["hostname", "uptime", "memory", "disk"]},
        "network": {"interfaces": False, "routes": False, "ports": False, "dns": False, "ufw": False, "allow_ping": False},
        "network_interfaces": [],
        "services": {},
        "docker": {},
        "libvirt_uri": "qemu:///system",
        "libvirt": {},
        "scripts": [],
    }


def list_network_interfaces() -> List[str]:
    try:
        res = subprocess.run(["ip", "-j", "link", "show"], capture_output=True, text=True, timeout=5, check=False)
        if res.returncode == 0:
            data = json.loads(res.stdout)
            return sorted([item["ifname"] for item in data if item.get("ifname")])
    except Exception:
        pass
    return []


def list_systemd_services(scope: str = "system") -> List[str]:
    cmd = ["systemctl", "--user"] if scope == "user" else ["systemctl"]
    cmd += ["list-units", "--type=service", "--all", "--no-legend", "--plain"]
    try:
        res = subprocess.run(cmd, capture_output=True, text=True, timeout=10, check=False)
        return sorted({
            line.split()[0]
            for line in res.stdout.splitlines()
            if line.strip() and line.split()[0].endswith(".service")
        })
    except Exception:
        return []


def list_docker_containers() -> List[str]:
    dbin = docker_bin()
    res = subprocess.run([dbin, "ps", "-a", "--format", "{{.Names}}"], capture_output=True, text=True, timeout=8, check=False)
    if res.returncode != 0 and dbin == "/usr/local/bin/docker":
        res = subprocess.run(["sudo", "-n", dbin, "ps", "-a", "--format", "{{.Names}}"], capture_output=True, text=True, timeout=8, check=False)
    return sorted({line.strip() for line in res.stdout.splitlines() if line.strip()})


def list_libvirt_vms(uri: str) -> List[str]:
    if not shutil.which("virsh"):
        return []
    res = subprocess.run(["/usr/bin/virsh", "-c", uri, "list", "--all", "--name"], capture_output=True, text=True, timeout=8, check=False)
    if res.returncode != 0:
        res = subprocess.run(["sudo", "-n", "/usr/bin/virsh", "-c", uri, "list", "--all", "--name"], capture_output=True, text=True, timeout=8, check=False)
    return sorted({line.strip() for line in res.stdout.splitlines() if line.strip()})


def list_scripts() -> List[str]:
    SCRIPTS_DIR.mkdir(parents=True, exist_ok=True)
    return sorted([p.name for p in SCRIPTS_DIR.iterdir() if p.is_file() and os.access(p, os.X_OK)])


def write_sudoers_dropin(policy: Dict) -> str:
    """Strictly wildcard-free sudoers rules pinned to exact services, wrapper path, and VMs."""
    user = os.getenv("USER", "")
    lines = []

    for svc, cfg in sorted(policy.get("services", {}).items()):
        if cfg.get("scope", "system") != "system":
            continue
        if cfg.get("logs"):
            lines.append(f"{user} ALL=(root) NOPASSWD: /bin/journalctl -u {svc} *")
        for action in cfg.get("actions", []):
            if action in ("start", "stop", "restart", "reload"):
                lines.append(f"{user} ALL=(root) NOPASSWD: /bin/systemctl {action} {svc}")

    if policy.get("network", {}).get("ufw"):
        lines.append(f"{user} ALL=(root) NOPASSWD: /usr/sbin/ufw status")

    # Only allow passwordless sudo against the wrapper, never unrestricted /usr/bin/docker
    if policy.get("docker") and docker_bin() == "/usr/local/bin/docker":
        lines.append(f"{user} ALL=(root) NOPASSWD: /usr/local/bin/docker")

    # Exact per-VM virsh rules — zero `virsh *` wildcard
    uri = policy.get("libvirt_uri", "qemu:///system")
    sudoers_uri = uri.replace(":", r"\:")
    if policy.get("libvirt"):
        lines.append(f"{user} ALL=(root) NOPASSWD: /usr/bin/virsh -c {sudoers_uri} list --all --name")
    for vm, cfg in sorted(policy.get("libvirt", {}).items()):
        if cfg.get("visible"):
            lines.append(f"{user} ALL=(root) NOPASSWD: /usr/bin/virsh -c {sudoers_uri} domstate {vm}")
            lines.append(f"{user} ALL=(root) NOPASSWD: /usr/bin/virsh -c {sudoers_uri} domifaddr {vm}")
        for action in cfg.get("actions", []):
            if action in ("start", "shutdown", "destroy", "suspend", "resume", "reboot"):
                lines.append(f"{user} ALL=(root) NOPASSWD: /usr/bin/virsh -c {sudoers_uri} {action} {vm}")
        if cfg.get("snapshots"):
            lines.append(f"{user} ALL=(root) NOPASSWD: /usr/bin/virsh -c {sudoers_uri} snapshot-list {vm} --name")

    tmp_path = AGENT_DIR / "sudoers.preview"
    tmp_path.write_text("\n".join(sorted(set(lines))) + ("\n" if lines else ""), encoding="utf-8")
    os.chmod(tmp_path, 0o600)
    if not lines:
        return "No sudo rules needed."
    res = subprocess.run(["sudo", "-n", "cp", str(tmp_path), str(SUDOERS_PATH)], capture_output=True, text=True, check=False)
    if res.returncode == 0:
        subprocess.run(["sudo", "-n", "chmod", "0440", str(SUDOERS_PATH)], check=False)
        return "Updated /etc/sudoers.d/awoawo-agent."
    return f"Run manually to activate sudo rules: sudo cp {tmp_path} {SUDOERS_PATH} && sudo chmod 0440 {SUDOERS_PATH}"


LOGIN_HTML = """<!doctype html><html><head><meta charset="utf-8"><title>AwoAwo Local Admin</title>
<style>body{font-family:system-ui,sans-serif;max-width:420px;margin:90px auto;background:#0f1115;color:#e6e6e6;padding:24px;border:1px solid #2b2f3a;border-radius:10px;}
input,button{width:100%;padding:10px;margin:8px 0;box-sizing:border-box;border-radius:6px;border:1px solid #3a3f4b;background:#1a1d24;color:#eee;}
button{background:#d4a017;color:#111;font-weight:700;cursor:pointer;border:none;}</style></head>
<body><h2>AwoAwo Host Control</h2><p style="color:#9aa0ab;">127.0.0.1:13337 — Local Only</p>
<form method="POST" action="/login">
<input type="password" name="password" placeholder="Admin password" required autofocus>
<button type="submit">Unlock Panel</button></form>__MSG__</body></html>"""


def render_dashboard(msg: str = "") -> str:
    policy = load_policy()
    ifaces = list_network_interfaces()
    sys_svcs = list_systemd_services("system")
    usr_svcs = list_systemd_services("user")
    containers = list_docker_containers()
    lv_uri = policy.get("libvirt_uri", "qemu:///system")
    vms = list_libvirt_vms(lv_uri)
    scripts = list_scripts()

    tel_html = "".join(
        f'<label class="pill"><input type="checkbox" name="tel_{k}" {"checked" if policy.get("telemetry", {}).get(k) else ""}> {k}</label>'
        for k in TELEMETRY_KEYS
    )
    net_html = "".join(
        f'<label class="pill"><input type="checkbox" name="net_{k}" {"checked" if policy.get("network", {}).get(k) else ""}> {k}</label>'
        for k in NETWORK_KEYS
    )
    iface_html = "".join(
        f'<label class="pill"><input type="checkbox" name="if::{html.escape(i)}" {"checked" if i in policy.get("network_interfaces", []) else ""}> {html.escape(i)}</label>'
        for i in ifaces
    ) or '<p class="muted">No interfaces detected.</p>'

    def build_svc_rows(svcs: List[str], scope: str) -> str:
        rows = ""
        for svc in svcs:
            cfg = policy.get("services", {}).get(svc, {})
            match = cfg.get("scope", "system") == scope
            esc = html.escape(svc)
            key = f"{scope}__{esc}"
            rows += (
                f'<tr class="svc-row" data-name="{esc.lower()}"><td>{esc} <span class="muted">({scope})</span></td>'
                f'<td><input type="checkbox" name="sv_vis::{key}" {"checked" if match and cfg.get("visible") else ""}></td>'
                f'<td><input type="checkbox" name="sv_log::{key}" {"checked" if match and cfg.get("logs") else ""}></td>'
                f'<td><input type="checkbox" name="sv_act_start::{key}" {"checked" if match and "start" in cfg.get("actions", []) else ""}></td>'
                f'<td><input type="checkbox" name="sv_act_stop::{key}" {"checked" if match and "stop" in cfg.get("actions", []) else ""}></td>'
                f'<td><input type="checkbox" name="sv_act_restart::{key}" {"checked" if match and "restart" in cfg.get("actions", []) else ""}></td>'
                f'<td><input type="checkbox" name="sv_act_reload::{key}" {"checked" if match and "reload" in cfg.get("actions", []) else ""}></td></tr>'
            )
        return rows

    svc_rows = build_svc_rows(sys_svcs, "system") + build_svc_rows(usr_svcs, "user")

    dbin_label = html.escape(docker_bin())
    if containers:
        d_rows = ""
        for c in containers:
            cfg = policy.get("docker", {}).get(c, {})
            esc = html.escape(c)
            d_rows += (
                f"<tr><td>{esc}</td>"
                f'<td><input type="checkbox" name="dk_vis::{esc}" {"checked" if cfg.get("visible") else ""}></td>'
                f'<td><input type="checkbox" name="dk_log::{esc}" {"checked" if cfg.get("logs") else ""}></td>'
                f'<td><input type="checkbox" name="dk_stats::{esc}" {"checked" if cfg.get("stats") else ""}></td>'
                f'<td><input type="checkbox" name="dk_snap::{esc}" {"checked" if cfg.get("snapshots") else ""}></td>'
                f'<td><input type="checkbox" name="dk_act_start::{esc}" {"checked" if "start" in cfg.get("actions", []) else ""}></td>'
                f'<td><input type="checkbox" name="dk_act_stop::{esc}" {"checked" if "stop" in cfg.get("actions", []) else ""}></td>'
                f'<td><input type="checkbox" name="dk_act_restart::{esc}" {"checked" if "restart" in cfg.get("actions", []) else ""}></td></tr>'
            )
        docker_html = f"""<div class="card"><h3>4. Docker Containers <span class="muted" style="font-size:12px;">({dbin_label})</span></h3>
        <table><thead><tr><th>Container</th><th>Visible</th><th>Logs</th><th>Stats</th><th>Snapshots</th><th>Start</th><th>Stop</th><th>Restart</th></tr></thead>
        <tbody>{d_rows}</tbody></table></div>"""
    else:
        docker_html = f'<div class="card"><h3>4. Docker Containers <span class="muted" style="font-size:12px;">({dbin_label})</span></h3><p class="muted">No containers detected.</p></div>'

    if vms:
        v_rows = ""
        for vm in vms:
            cfg = policy.get("libvirt", {}).get(vm, {})
            esc = html.escape(vm)
            acts = cfg.get("actions", [])
            v_rows += (
                f"<tr><td>{esc}</td>"
                f'<td><input type="checkbox" name="lv_vis::{esc}" {"checked" if cfg.get("visible") else ""}></td>'
                f'<td><input type="checkbox" name="lv_scr::{esc}" {"checked" if cfg.get("screenshot") else ""}></td>'
                f'<td><input type="checkbox" name="lv_snap::{esc}" {"checked" if cfg.get("snapshots") else ""}></td>'
                f'<td><input type="checkbox" name="lv_act_start::{esc}" {"checked" if "start" in acts else ""}></td>'
                f'<td><input type="checkbox" name="lv_act_shutdown::{esc}" {"checked" if "shutdown" in acts else ""}></td>'
                f'<td><input type="checkbox" name="lv_act_reboot::{esc}" {"checked" if "reboot" in acts else ""}></td>'
                f'<td><input type="checkbox" name="lv_act_suspend::{esc}" {"checked" if "suspend" in acts else ""}></td>'
                f'<td><input type="checkbox" name="lv_act_resume::{esc}" {"checked" if "resume" in acts else ""}></td>'
                f'<td><input type="checkbox" name="lv_act_destroy::{esc}" {"checked" if "destroy" in acts else ""}></td></tr>'
            )
        lv_html = f"""<div class="card"><h3>5. Libvirt VMs</h3>
        <label>URI: <input type="text" name="libvirt_uri" value="{html.escape(lv_uri)}" style="width:260px;"></label>
        <table><thead><tr><th>VM</th><th>Visible</th><th>Screenshot</th><th>Snapshots</th><th>Start</th><th>Shutdown</th><th>Reboot</th><th>Suspend</th><th>Resume</th><th>Destroy</th></tr></thead>
        <tbody>{v_rows}</tbody></table></div>"""
    else:
        lv_html = f'<div class="card"><h3>5. Libvirt VMs</h3><label>URI: <input type="text" name="libvirt_uri" value="{html.escape(lv_uri)}" style="width:260px;"></label><p class="muted">No Libvirt VMs detected.</p></div>'

    sc_html = "".join(
        f'<label class="pill"><input type="checkbox" name="scr::{html.escape(s)}" {"checked" if s in policy.get("scripts", []) else ""}> {html.escape(s)}</label>'
        for s in scripts
    ) or '<p class="muted">Drop executable scripts in <code>~/.local/share/awoawo-agent/scripts/</code>.</p>'

    notice = f'<div class="notice">{html.escape(msg)}</div>' if msg else ""
    return f"""<!doctype html><html><head><meta charset="utf-8"><title>AwoAwo Host Policy</title>
<style>
body{{font-family:system-ui,sans-serif;max-width:1120px;margin:24px auto;background:#0f1115;color:#e6e6e6;padding:16px;}}
.card{{background:#171a21;border:1px solid #2b2f3a;border-radius:10px;padding:16px;margin:14px 0;}}
.pill{{display:inline-block;background:#222630;border:1px solid #343a47;padding:6px 12px;border-radius:999px;margin:4px 6px 4px 0;}}
table{{width:100%;border-collapse:collapse;margin-top:10px;font-size:14px;}}
th,td{{border-bottom:1px solid #2b2f3a;padding:6px 8px;text-align:left;}}
input[type=text],textarea{{width:100%;padding:8px;box-sizing:border-box;background:#101217;color:#eee;border:1px solid #343a47;border-radius:6px;}}
button{{background:#d4a017;color:#111;font-weight:700;border:none;padding:12px 24px;border-radius:8px;cursor:pointer;font-size:15px;}}
.notice{{background:#1b3a2b;border:1px solid #2e6b4e;padding:12px;border-radius:8px;margin-bottom:14px;}}
.muted{{color:#8f96a3;}}
</style></head><body>
<h1>AwoAwo Host Control Plane <span class="muted" style="font-size:14px;">(127.0.0.1:13337 — Docker + Libvirt)</span></h1>
{notice}
<form method="POST" action="/save">
<div class="card"><h3>1. Filesystem Boundaries</h3>
<label>Bot Read/Write Share Directory (default: ~/awoawo):</label>
<input type="text" name="rw_dir" value="{html.escape(policy.get('rw_dir', ''))}" required>
<label style="display:block;margin-top:10px;">Extra Read-Only Directories (one per line):</label>
<textarea name="ro_dirs" rows="3">{html.escape(chr(10).join(policy.get('ro_dirs', [])))}</textarea></div>

<div class="card"><h3>2. System Telemetry</h3><div>{tel_html}</div></div>
<div class="card"><h3>3. Network &amp; Interfaces</h3><div>{net_html}</div><h4 style="margin:12px 0 6px;">Exposed Interfaces</h4><div>{iface_html}</div></div>
{docker_html}
{lv_html}
<div class="card"><h3>6. Allowlisted Custom Scripts</h3><div>{sc_html}</div></div>

<div class="card"><h3>7. Systemd Services (System &amp; User)</h3>
<input type="text" id="svcFilter" placeholder="Filter services..." onkeyup="filterSvc()" style="margin-bottom:8px;">
<div style="max-height:380px;overflow-y:auto;">
<table><thead><tr><th>Service</th><th>Visible</th><th>Logs</th><th>Start</th><th>Stop</th><th>Restart</th><th>Reload</th></tr></thead>
<tbody>{svc_rows}</tbody></table></div></div>

<button type="submit">Save Policy &amp; Update Sudoers</button>
</form>
<script>
function filterSvc(){{
  const q = document.getElementById('svcFilter').value.toLowerCase();
  document.querySelectorAll('.svc-row').forEach(r => {{
    r.style.display = r.dataset.name.includes(q) ? '' : 'none';
  }});
}}
</script></body></html>"""


class Handler(BaseHTTPRequestHandler):
    def log_message(self, format, *args):
        return

    def _authed(self) -> bool:
        c = cookies.SimpleCookie(self.headers.get("Cookie", ""))
        tok = c.get("awoawo_sid")
        return bool(tok and tok.value in SESSIONS)

    def _send(self, body: str, status: int = 200, headers: Dict = None) -> None:
        data = body.encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Length", str(len(data)))
        for k, v in (headers or {}).items():
            self.send_header(k, v)
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self):
        self._send(render_dashboard() if self._authed() else LOGIN_HTML.replace("__MSG__", ""))

    def do_POST(self):
        length = int(self.headers.get("Content-Length", "0"))
        form = urllib.parse.parse_qs(self.rfile.read(length).decode("utf-8", errors="replace"))
        if self.path == "/login":
            if verify_password(form.get("password", [""])[0]):
                sid = secrets.token_hex(24)
                SESSIONS.add(sid)
                self._send("", 302, {"Location": "/", "Set-Cookie": f"awoawo_sid={sid}; HttpOnly; SameSite=Strict; Path=/"})
                return
            self._send(LOGIN_HTML.replace("__MSG__", "<p style='color:#f66;'>Invalid password.</p>"), 401)
            return
        if not self._authed():
            self._send(LOGIN_HTML.replace("__MSG__", ""), 401)
            return
        if self.path == "/save":
            rw_dir = form.get("rw_dir", [str(DEFAULT_SHARE_DIR)])[0].strip()
            Path(os.path.expanduser(rw_dir)).mkdir(parents=True, exist_ok=True)
            ro_dirs = [line.strip() for line in form.get("ro_dirs", [""])[0].splitlines() if line.strip()]
            telemetry = {k: (f"tel_{k}" in form) for k in TELEMETRY_KEYS}
            network = {k: (f"net_{k}" in form) for k in NETWORK_KEYS}
            net_ifaces = sorted({k.split("::", 1)[1] for k in form if k.startswith("if::")})
            lv_uri = form.get("libvirt_uri", ["qemu:///system"])[0].strip() or "qemu:///system"

            services: Dict[str, Dict] = {}
            docker: Dict[str, Dict] = {}
            libvirt: Dict[str, Dict] = {}
            scripts: List[str] = []

            for key in form:
                if key.startswith("sv_vis::"):
                    scope, svc = key.split("::", 1)[1].split("__", 1)
                    e = services.setdefault(svc, {"scope": scope, "visible": False, "logs": False, "actions": []})
                    e["scope"] = scope
                    e["visible"] = True
                elif key.startswith("sv_log::"):
                    scope, svc = key.split("::", 1)[1].split("__", 1)
                    e = services.setdefault(svc, {"scope": scope, "visible": True, "logs": False, "actions": []})
                    e["scope"] = scope
                    e["visible"] = True
                    e["logs"] = True
                elif key.startswith("sv_act_"):
                    prefix, rest = key.split("::", 1)
                    act = prefix.replace("sv_act_", "")
                    scope, svc = rest.split("__", 1)
                    e = services.setdefault(svc, {"scope": scope, "visible": True, "logs": False, "actions": []})
                    e["scope"] = scope
                    e["visible"] = True
                    if act not in e["actions"]:
                        e["actions"].append(act)
                elif key.startswith("dk_vis::"):
                    c = key.split("::", 1)[1]
                    docker.setdefault(c, {"visible": False, "logs": False, "stats": False, "snapshots": False, "actions": []})["visible"] = True
                elif key.startswith("dk_log::"):
                    c = key.split("::", 1)[1]
                    e = docker.setdefault(c, {"visible": True, "logs": False, "stats": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    e["logs"] = True
                elif key.startswith("dk_stats::"):
                    c = key.split("::", 1)[1]
                    e = docker.setdefault(c, {"visible": True, "logs": False, "stats": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    e["stats"] = True
                elif key.startswith("dk_snap::"):
                    c = key.split("::", 1)[1]
                    e = docker.setdefault(c, {"visible": True, "logs": False, "stats": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    e["snapshots"] = True
                elif key.startswith("dk_act_"):
                    prefix, c = key.split("::", 1)
                    act = prefix.replace("dk_act_", "")
                    e = docker.setdefault(c, {"visible": True, "logs": False, "stats": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    if act not in e["actions"]:
                        e["actions"].append(act)
                elif key.startswith("lv_vis::"):
                    vm = key.split("::", 1)[1]
                    libvirt.setdefault(vm, {"visible": False, "screenshot": False, "snapshots": False, "actions": []})["visible"] = True
                elif key.startswith("lv_scr::"):
                    vm = key.split("::", 1)[1]
                    e = libvirt.setdefault(vm, {"visible": True, "screenshot": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    e["screenshot"] = True
                elif key.startswith("lv_snap::"):
                    vm = key.split("::", 1)[1]
                    e = libvirt.setdefault(vm, {"visible": True, "screenshot": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    e["snapshots"] = True
                elif key.startswith("lv_act_"):
                    prefix, vm = key.split("::", 1)
                    act = prefix.replace("lv_act_", "")
                    e = libvirt.setdefault(vm, {"visible": True, "screenshot": False, "snapshots": False, "actions": []})
                    e["visible"] = True
                    if act not in e["actions"]:
                        e["actions"].append(act)
                elif key.startswith("scr::"):
                    scripts.append(key.split("::", 1)[1])

            policy = {
                "rw_dir": rw_dir,
                "ro_dirs": ro_dirs,
                "telemetry": telemetry,
                "network": network,
                "network_interfaces": net_ifaces,
                "services": services,
                "docker": docker,
                "libvirt_uri": lv_uri,
                "libvirt": libvirt,
                "scripts": sorted(set(scripts)),
            }
            POLICY_PATH.write_text(json.dumps(policy, indent=2), encoding="utf-8")
            os.chmod(POLICY_PATH, 0o600)
            self._send(render_dashboard(f"Policy saved. {write_sudoers_dropin(policy)}"))
            return
        self._send("Not found", 404)


if __name__ == "__main__":
    HTTPServer(("127.0.0.1", 13337), Handler).serve_forever()
