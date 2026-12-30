#!/usr/bin/env python3
"""
AwoAwo Host Agent — Forced-command JSON RPC over SSH.
Full stack: Docker (wrapper-aware), Libvirt (power/screenshot/snapshots),
Systemd (system + user), Per-interface Network, Scripts, Jailed RW/RO FS.
Zero wildcard sudoers.
"""

import base64
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path
from typing import Any, Dict, List

AGENT_DIR = Path.home() / ".local" / "share" / "awoawo-agent"
POLICY_PATH = AGENT_DIR / "policy.json"
SCRIPTS_DIR = AGENT_DIR / "scripts"
MAX_FILE_BYTES = 2 * 1024 * 1024
MAX_LOG_LINES = 200
SAFE_HOST_RE = re.compile(r"^[a-zA-Z0-9._:-]{1,253}$")
SAFE_NAME_RE = re.compile(r"^[a-zA-Z0-9._@-]{1,128}$")
SAFE_SNAP_RE = re.compile(r"^[a-zA-Z0-9._-]{1,64}$")


def docker_bin() -> str:
    wrapper = Path("/usr/local/bin/docker")
    if wrapper.is_file() and os.access(wrapper, os.X_OK):
        return str(wrapper)
    return shutil.which("docker") or "/usr/bin/docker"


def reply(ok: bool, data: Any = None, error: str = "") -> None:
    payload: Dict[str, Any] = {"ok": ok}
    if ok:
        payload["data"] = data
    else:
        payload["error"] = error
    sys.stdout.write(json.dumps(payload) + "\n")
    sys.stdout.flush()
    sys.exit(0)


def load_policy() -> Dict[str, Any]:
    if not POLICY_PATH.exists():
        reply(False, error="POLICY_MISSING")
    try:
        return json.loads(POLICY_PATH.read_text(encoding="utf-8"))
    except Exception:
        reply(False, error="POLICY_CORRUPT")
    return {}


def is_within(target: Path, roots: List[str]) -> bool:
    try:
        real_target = target.resolve(strict=False)
    except Exception:
        return False
    for root_str in roots:
        if not root_str:
            continue
        try:
            real_root = Path(os.path.expanduser(root_str)).resolve(strict=False)
            real_target.relative_to(real_root)
            return True
        except ValueError:
            continue
    return False


def run_cmd(cmd: List[str], timeout: int = 15) -> Dict[str, Any]:
    try:
        res = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout, check=False)
        return {"rc": res.returncode, "stdout": res.stdout.strip(), "stderr": res.stderr.strip()}
    except subprocess.TimeoutExpired:
        return {"rc": -1, "stdout": "", "stderr": "TIMEOUT"}
    except FileNotFoundError:
        return {"rc": -1, "stdout": "", "stderr": "BINARY_NOT_FOUND"}


def docker_cmd(args: List[str], timeout: int = 20) -> Dict[str, Any]:
    dbin = docker_bin()
    res = run_cmd([dbin] + args, timeout=timeout)
    if res["rc"] != 0 and dbin == "/usr/local/bin/docker":
        res = run_cmd(["sudo", "-n", dbin] + args, timeout=timeout)
    return res


def virsh_cmd(uri: str, args: List[str], timeout: int = 20) -> Dict[str, Any]:
    base = ["/usr/bin/virsh", "-c", uri] + args
    res = run_cmd(base, timeout=timeout)
    if res["rc"] != 0:
        res = run_cmd(["sudo", "-n"] + base, timeout=timeout)
    return res


# --- Policy & Telemetry ---

def handle_get_policy(policy: Dict[str, Any]) -> None:
    reply(True, {
        "rw_dir": policy.get("rw_dir"),
        "ro_dirs": policy.get("ro_dirs", []),
        "telemetry": policy.get("telemetry", {}),
        "network": policy.get("network", {}),
        "network_interfaces": policy.get("network_interfaces", []),
        "services": policy.get("services", {}),
        "docker": policy.get("docker", {}),
        "docker_bin": docker_bin(),
        "libvirt_uri": policy.get("libvirt_uri", "qemu:///system"),
        "libvirt": policy.get("libvirt", {}),
        "scripts": policy.get("scripts", []),
    })


def handle_system_info(policy: Dict[str, Any]) -> None:
    allowed = policy.get("telemetry", {})
    out: Dict[str, str] = {}
    cmds = {
        "hostname": ["hostname"],
        "platform": ["uname", "-a"],
        "uptime": ["uptime", "-p"],
        "cpu_count": ["nproc"],
        "loadavg": ["cat", "/proc/loadavg"],
        "memory": ["free", "-m"],
        "disk": ["df", "-h"],
        "processes": ["ps", "-eo", "pid,user,comm,%cpu,%mem", "--sort=-%cpu"],
    }
    for key, cmd in cmds.items():
        if allowed.get(key):
            res = run_cmd(cmd)
            val = res["stdout"]
            if key == "processes":
                val = "\n".join(val.splitlines()[:21])
            out[key] = val
    if not out:
        reply(False, error="DENIED_BY_POLICY")
    reply(True, out)


# --- Network (Per-Interface) ---

def handle_network_info(policy: Dict[str, Any]) -> None:
    allowed = policy.get("network", {})
    ifaces = policy.get("network_interfaces", [])
    out: Dict[str, Any] = {}

    if allowed.get("interfaces") and ifaces:
        selected = {}
        for iface in ifaces:
            if SAFE_NAME_RE.match(iface):
                res = run_cmd(["ip", "-brief", "addr", "show", "dev", iface])
                if res["rc"] == 0:
                    selected[iface] = res["stdout"]
        out["interfaces"] = selected

    cmds = {
        "routes": ["ip", "r"],
        "ports": ["ss", "-tulnp"],
        "dns": ["cat", "/etc/resolv.conf"],
        "ufw": ["sudo", "-n", "/usr/sbin/ufw", "status"],
    }
    for key, cmd in cmds.items():
        if allowed.get(key):
            res = run_cmd(cmd)
            out[key] = res["stdout"] if res["rc"] == 0 else res["stderr"]

    if not out:
        reply(False, error="DENIED_BY_POLICY")
    reply(True, out)


def handle_net_ping(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    if not policy.get("network", {}).get("allow_ping"):
        reply(False, error="DENIED_BY_POLICY")
    host = str(params.get("host", "")).strip()
    count = max(1, min(int(params.get("count", 3)), 5))
    if not SAFE_HOST_RE.match(host):
        reply(False, error="INVALID_HOST")
    res = run_cmd(["ping", "-c", str(count), "-W", "2", host], timeout=15)
    reply(True, {"host": host, "ok": res["rc"] == 0, "output": res["stdout"] or res["stderr"]})


# --- Systemd (System & User Scopes) ---

def _systemctl_prefix(scope: str, action: List[str]) -> List[str]:
    if scope == "user":
        return ["systemctl", "--user"] + action
    return ["sudo", "-n", "/bin/systemctl"] + action


def handle_service_status(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    service = str(params.get("service", "")).strip()
    cfg = policy.get("services", {}).get(service)
    if not SAFE_NAME_RE.match(service) or not cfg or not cfg.get("visible"):
        reply(False, error="DENIED_BY_POLICY")
    scope = cfg.get("scope", "system")
    cmd = ["systemctl", "--user", "is-active", service] if scope == "user" else ["systemctl", "is-active", service]
    res = run_cmd(cmd)
    reply(True, {"service": service, "scope": scope, "status": res["stdout"] or "unknown"})


def handle_service_logs(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    service = str(params.get("service", "")).strip()
    lines = max(1, min(int(params.get("lines", 50)), MAX_LOG_LINES))
    cfg = policy.get("services", {}).get(service)
    if not SAFE_NAME_RE.match(service) or not cfg or not cfg.get("logs"):
        reply(False, error="DENIED_BY_POLICY")
    scope = cfg.get("scope", "system")
    if scope == "user":
        res = run_cmd(["journalctl", "--user", "-u", service, "-n", str(lines), "--no-pager"], timeout=15)
    else:
        res = run_cmd(["journalctl", "-u", service, "-n", str(lines), "--no-pager"], timeout=15)
        if res["rc"] != 0:
            res = run_cmd(["sudo", "-n", "/bin/journalctl", "-u", service, "-n", str(lines), "--no-pager"], timeout=15)
    reply(True, {"service": service, "scope": scope, "lines": lines, "logs": res["stdout"] or res["stderr"]})


def handle_service_action(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    service = str(params.get("service", "")).strip()
    action = str(params.get("action", "")).strip().lower()
    if action not in ("start", "stop", "restart", "reload"):
        reply(False, error="INVALID_ACTION")
    cfg = policy.get("services", {}).get(service)
    if not SAFE_NAME_RE.match(service) or not cfg or action not in cfg.get("actions", []):
        reply(False, error="DENIED_BY_POLICY")
    scope = cfg.get("scope", "system")
    res = run_cmd(_systemctl_prefix(scope, [action, service]), timeout=25)
    if res["rc"] != 0:
        reply(False, error="ACTION_FAILED")
    reply(True, {"service": service, "scope": scope, "action": action, "status": "ok"})


# --- Docker (Logs, Stats, Power & Snapshots via Wrapper) ---

def handle_docker_list(policy: Dict[str, Any]) -> None:
    allowed = policy.get("docker", {})
    if not allowed:
        reply(False, error="DENIED_BY_POLICY")
    res = docker_cmd(["ps", "-a", "--format", "{{.Names}}\t{{.State}}\t{{.Status}}\t{{.Image}}"])
    if res["rc"] != 0:
        reply(False, error=res["stderr"] or "DOCKER_LIST_FAILED")
    containers = []
    for line in res["stdout"].splitlines():
        parts = line.split("\t")
        if len(parts) == 4 and allowed.get(parts[0], {}).get("visible"):
            containers.append({"name": parts[0], "state": parts[1], "status": parts[2], "image": parts[3]})
    reply(True, {"containers": containers})


def handle_docker_logs(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    name = str(params.get("container", "")).strip()
    lines = max(1, min(int(params.get("lines", 50)), MAX_LOG_LINES))
    cfg = policy.get("docker", {}).get(name)
    if not SAFE_NAME_RE.match(name) or not cfg or not cfg.get("logs"):
        reply(False, error="DENIED_BY_POLICY")
    res = docker_cmd(["logs", "--tail", str(lines), name], timeout=15)
    reply(True, {"container": name, "logs": res["stdout"] or res["stderr"]})


def handle_docker_stats(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    name = str(params.get("container", "")).strip()
    cfg = policy.get("docker", {}).get(name)
    if not SAFE_NAME_RE.match(name) or not cfg or not cfg.get("stats"):
        reply(False, error="DENIED_BY_POLICY")
    res = docker_cmd(["stats", "--no-stream", "--format", "{{json .}}", name], timeout=15)
    if res["rc"] != 0:
        reply(False, error="STATS_FAILED")
    try:
        parsed = json.loads(res["stdout"]) if res["stdout"] else {}
    except json.JSONDecodeError:
        parsed = {"raw": res["stdout"]}
    reply(True, {"container": name, "stats": parsed})


def handle_docker_action(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    name = str(params.get("container", "")).strip()
    action = str(params.get("action", "")).strip().lower()
    if action not in ("start", "stop", "restart"):
        reply(False, error="INVALID_ACTION")
    cfg = policy.get("docker", {}).get(name)
    if not SAFE_NAME_RE.match(name) or not cfg or action not in cfg.get("actions", []):
        reply(False, error="DENIED_BY_POLICY")
    res = docker_cmd([action, name], timeout=30)
    if res["rc"] != 0:
        reply(False, error="ACTION_FAILED")
    reply(True, {"container": name, "action": action, "status": "ok"})


def handle_docker_snapshot_create(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    name = str(params.get("container", "")).strip()
    tag = str(params.get("tag", "")).strip()
    cfg = policy.get("docker", {}).get(name)
    if not SAFE_NAME_RE.match(name) or not SAFE_SNAP_RE.match(tag) or not cfg or not cfg.get("snapshots"):
        reply(False, error="DENIED_BY_POLICY")
    image_ref = f"awoawo-snap/{name}:{tag}"
    res = docker_cmd(["commit", name, image_ref], timeout=60)
    if res["rc"] != 0:
        reply(False, error="SNAPSHOT_FAILED")
    reply(True, {"container": name, "snapshot_image": image_ref, "id": res["stdout"]})


def handle_docker_snapshot_list(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    name = str(params.get("container", "")).strip()
    cfg = policy.get("docker", {}).get(name)
    if not SAFE_NAME_RE.match(name) or not cfg or not cfg.get("snapshots"):
        reply(False, error="DENIED_BY_POLICY")
    res = docker_cmd(["images", f"awoawo-snap/{name}", "--format", "{{.Repository}}:{{.Tag}}\t{{.ID}}\t{{.CreatedSince}}\t{{.Size}}"])
    snaps = []
    for line in res["stdout"].splitlines():
        parts = line.split("\t")
        if len(parts) == 4:
            snaps.append({"image": parts[0], "id": parts[1], "created": parts[2], "size": parts[3]})
    reply(True, {"container": name, "snapshots": snaps})


# --- Libvirt (Power, Screenshots, Snapshots — no wildcard sudoers) ---

def handle_vm_list(policy: Dict[str, Any]) -> None:
    if not shutil.which("virsh"):
        reply(False, error="LIBVIRT_NOT_INSTALLED")
    allowed = policy.get("libvirt", {})
    if not allowed:
        reply(False, error="DENIED_BY_POLICY")
    uri = policy.get("libvirt_uri", "qemu:///system")
    res = virsh_cmd(uri, ["list", "--all", "--name"])
    vms = []
    for vm in res["stdout"].splitlines():
        vm = vm.strip()
        if vm and allowed.get(vm, {}).get("visible"):
            st = virsh_cmd(uri, ["domstate", vm])
            ip_res = virsh_cmd(uri, ["domifaddr", vm])
            vms.append({
                "name": vm,
                "state": st["stdout"] or "unknown",
                "interfaces": ip_res["stdout"] if ip_res["rc"] == 0 else "",
            })
    reply(True, {"uri": uri, "vms": vms})


def handle_vm_action(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    vm = str(params.get("vm", "")).strip()
    action = str(params.get("action", "")).strip().lower()
    if action not in ("start", "shutdown", "destroy", "suspend", "resume", "reboot"):
        reply(False, error="INVALID_ACTION")
    cfg = policy.get("libvirt", {}).get(vm)
    if not SAFE_NAME_RE.match(vm) or not cfg or action not in cfg.get("actions", []):
        reply(False, error="DENIED_BY_POLICY")
    uri = policy.get("libvirt_uri", "qemu:///system")
    res = virsh_cmd(uri, [action, vm], timeout=30)
    if res["rc"] != 0:
        reply(False, error="ACTION_FAILED")
    reply(True, {"vm": vm, "action": action, "output": res["stdout"] or "ok"})


def handle_vm_screenshot(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    vm = str(params.get("vm", "")).strip()
    cfg = policy.get("libvirt", {}).get(vm)
    if not SAFE_NAME_RE.match(vm) or not cfg or not cfg.get("screenshot"):
        reply(False, error="DENIED_BY_POLICY")
    uri = policy.get("libvirt_uri", "qemu:///system")
    fd, tmp_path = tempfile.mkstemp(prefix=f"awoawo_{vm}_", suffix=".png", dir="/tmp")
    os.close(fd)
    try:
        res = virsh_cmd(uri, ["screenshot", vm, tmp_path], timeout=20)
        if res["rc"] != 0 or not os.path.exists(tmp_path):
            reply(False, error="SCREENSHOT_FAILED")
        raw = Path(tmp_path).read_bytes()
        reply(True, {
            "vm": vm,
            "mime": "image/png",
            "bytes": len(raw),
            "base64": base64.b64encode(raw).decode("ascii"),
        })
    finally:
        if os.path.exists(tmp_path):
            os.remove(tmp_path)


def handle_vm_snapshot_list(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    vm = str(params.get("vm", "")).strip()
    cfg = policy.get("libvirt", {}).get(vm)
    if not SAFE_NAME_RE.match(vm) or not cfg or not cfg.get("snapshots"):
        reply(False, error="DENIED_BY_POLICY")
    uri = policy.get("libvirt_uri", "qemu:///system")
    res = virsh_cmd(uri, ["snapshot-list", vm, "--name"])
    snaps = [s.strip() for s in res["stdout"].splitlines() if s.strip()]
    reply(True, {"vm": vm, "snapshots": snaps})


def handle_vm_snapshot_action(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    vm = str(params.get("vm", "")).strip()
    action = str(params.get("action", "")).strip().lower()
    snap = str(params.get("snapshot", "")).strip()
    if action not in ("create", "revert", "delete"):
        reply(False, error="INVALID_ACTION")
    cfg = policy.get("libvirt", {}).get(vm)
    if not SAFE_NAME_RE.match(vm) or not SAFE_SNAP_RE.match(snap) or not cfg or not cfg.get("snapshots"):
        reply(False, error="DENIED_BY_POLICY")
    uri = policy.get("libvirt_uri", "qemu:///system")
    if action == "create":
        res = virsh_cmd(uri, ["snapshot-create-as", vm, "--name", snap], timeout=60)
    elif action == "revert":
        res = virsh_cmd(uri, ["snapshot-revert", vm, "--snapshotname", snap], timeout=60)
    else:
        res = virsh_cmd(uri, ["snapshot-delete", vm, "--snapshotname", snap], timeout=60)
    if res["rc"] != 0:
        reply(False, error="SNAPSHOT_ACTION_FAILED")
    reply(True, {"vm": vm, "action": action, "snapshot": snap, "output": res["stdout"] or "ok"})


# --- Custom Scripts & Jailed Filesystem ---

def handle_run_script(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    name = str(params.get("script", "")).strip()
    if name not in policy.get("scripts", []) or "/" in name or ".." in name:
        reply(False, error="DENIED_BY_POLICY")
    script_path = (SCRIPTS_DIR / name).resolve()
    if not is_within(script_path, [str(SCRIPTS_DIR)]) or not script_path.is_file():
        reply(False, error="DENIED_BY_POLICY")
    res = run_cmd([str(script_path)], timeout=60)
    reply(True, {"script": name, "rc": res["rc"], "stdout": res["stdout"], "stderr": res["stderr"]})


def handle_list_dir(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    raw = str(params.get("path", "")).strip() or policy.get("rw_dir", "")
    target = Path(os.path.expanduser(raw))
    roots = [policy.get("rw_dir", "")] + policy.get("ro_dirs", [])
    if not is_within(target, roots) or not target.resolve().is_dir():
        reply(False, error="DENIED_BY_POLICY")
    entries = [
        {"name": p.name, "is_dir": p.is_dir(), "size": p.stat().st_size}
        for p in sorted(target.resolve().iterdir(), key=lambda x: x.name)
    ]
    reply(True, {"path": str(target.resolve()), "entries": entries})


def handle_read_file(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    raw = str(params.get("path", "")).strip()
    target = Path(os.path.expanduser(raw))
    roots = [policy.get("rw_dir", "")] + policy.get("ro_dirs", [])
    if not raw or not is_within(target, roots):
        reply(False, error="DENIED_BY_POLICY")
    real = target.resolve()
    if not real.is_file():
        reply(False, error="NOT_FOUND")
    if real.stat().st_size > MAX_FILE_BYTES:
        reply(False, error="FILE_TOO_LARGE")
    reply(True, {"path": str(real), "content": real.read_text(encoding="utf-8", errors="replace")})


def handle_write_file(policy: Dict[str, Any], params: Dict[str, Any]) -> None:
    raw = str(params.get("path", "")).strip()
    content = params.get("content", "")
    rw_dir = policy.get("rw_dir", "")
    if not raw or not rw_dir or not isinstance(content, str):
        reply(False, error="DENIED_BY_POLICY")
    target = Path(os.path.expanduser(raw))
    if not is_within(target, [rw_dir]):
        reply(False, error="DENIED_BY_POLICY")
    real = target.resolve(strict=False)
    real.parent.mkdir(parents=True, exist_ok=True)
    real.write_text(content, encoding="utf-8")
    reply(True, {"path": str(real), "bytes": len(content.encode("utf-8"))})


def main() -> None:
    policy = load_policy()
    raw = sys.stdin.read(1024 * 1024)
    if not raw.strip():
        reply(False, error="EMPTY_REQUEST")
    try:
        req = json.loads(raw)
    except json.JSONDecodeError:
        reply(False, error="INVALID_JSON")

    method = str(req.get("method", "")).strip()
    params = req.get("params") or {}
    if not isinstance(params, dict):
        reply(False, error="INVALID_PARAMS")

    dispatch = {
        "get_policy": lambda: handle_get_policy(policy),
        "system_info": lambda: handle_system_info(policy),
        "network_info": lambda: handle_network_info(policy),
        "net_ping": lambda: handle_net_ping(policy, params),
        "service_status": lambda: handle_service_status(policy, params),
        "service_logs": lambda: handle_service_logs(policy, params),
        "service_action": lambda: handle_service_action(policy, params),
        "docker_list": lambda: handle_docker_list(policy),
        "docker_logs": lambda: handle_docker_logs(policy, params),
        "docker_stats": lambda: handle_docker_stats(policy, params),
        "docker_action": lambda: handle_docker_action(policy, params),
        "docker_snapshot_create": lambda: handle_docker_snapshot_create(policy, params),
        "docker_snapshot_list": lambda: handle_docker_snapshot_list(policy, params),
        "vm_list": lambda: handle_vm_list(policy),
        "vm_action": lambda: handle_vm_action(policy, params),
        "vm_screenshot": lambda: handle_vm_screenshot(policy, params),
        "vm_snapshot_list": lambda: handle_vm_snapshot_list(policy, params),
        "vm_snapshot_action": lambda: handle_vm_snapshot_action(policy, params),
        "run_script": lambda: handle_run_script(policy, params),
        "list_dir": lambda: handle_list_dir(policy, params),
        "read_file": lambda: handle_read_file(policy, params),
        "write_file": lambda: handle_write_file(policy, params),
    }

    handler = dispatch.get(method)
    if not handler:
        reply(False, error="UNKNOWN_METHOD")
    handler()


if __name__ == "__main__":
    main()
