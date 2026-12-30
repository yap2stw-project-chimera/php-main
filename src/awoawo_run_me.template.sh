AGENT_DIR="$HOME/.local/share/awoawo-agent"
SHARE_DIR="$HOME/awoawo"
AUTH_PATH="$AGENT_DIR/panel_auth.json"
IS_REINSTALL=0

if [[ -f "$AGENT_DIR/panel.py" || -f "$AGENT_DIR/agent.py" ]]; then
  IS_REINSTALL=1
  echo "=== AwoAwo Host Updater / Reinstall (Machine ID: ${AWOAWO_MACHINE_ID:-local}) ==="
else
  echo "=== AwoAwo Host Installer (Machine ID: ${AWOAWO_MACHINE_ID:-local}) ==="
fi

mkdir -p "$AGENT_DIR/scripts" "$SHARE_DIR" "$HOME/.ssh"
chmod 700 "$HOME/.ssh" "$AGENT_DIR" "$AGENT_DIR/scripts"

# 1. Unpack embedded agent.py and panel.py (overwrites on reinstall)
python3 - <<'PY'
import base64, os
from pathlib import Path

agent_dir = Path.home() / ".local" / "share" / "awoawo-agent"
for env_key, filename in [("AWOAWO_AGENT_B64", "agent.py"), ("AWOAWO_PANEL_B64", "panel.py")]:
    b64 = os.environ.get(env_key, "")
    if not b64:
        raise SystemExit(f"Missing embedded {filename} payload.")
    dest = agent_dir / filename
    dest.write_bytes(base64.b64decode(b64))
    os.chmod(dest, 0o700)
print("Updated agent.py and panel.py in ~/.local/share/awoawo-agent/")
PY

# Clean stale sudoers artifacts and regenerate from current policy.json
rm -f "$AGENT_DIR/sudoers.preview"
python3 - <<'PY'
import sys
from pathlib import Path
sys.path.insert(0, str(Path.home() / ".local" / "share" / "awoawo-agent"))
import panel
if panel.POLICY_PATH.exists():
    print(panel.write_sudoers_dropin(panel.load_policy()))
PY

# 2. Password prompt (ask twice + verify match; allow skipping on reinstall)
SET_PW=1
if [[ "$IS_REINSTALL" -eq 1 && -f "$AUTH_PATH" ]]; then
  read -rp "Existing panel password found. Reset it? [y/N]: " RESET_ANS
  if [[ ! "$RESET_ANS" =~ ^[Yy]$ ]]; then
    SET_PW=0
    echo "Keeping existing panel password."
  fi
fi

if [[ "$SET_PW" -eq 1 ]]; then
  while true; do
    read -rsp "Set local admin panel password (127.0.0.1:13337): " PANEL_PW
    echo
    if [[ -z "$PANEL_PW" ]]; then
      echo "Password cannot be empty. Try again."
      continue
    fi
    read -rsp "Confirm local admin panel password: " PANEL_PW2
    echo
    if [[ "$PANEL_PW" != "$PANEL_PW2" ]]; then
      echo "Passwords do not match. Try again."
      continue
    fi
    break
  done

  PANEL_PW="$PANEL_PW" python3 - <<'PY'
import base64, hashlib, json, os
from pathlib import Path

agent_dir = Path.home() / ".local" / "share" / "awoawo-agent"
salt = os.urandom(16)
pw_hash = hashlib.pbkdf2_hmac("sha256", os.environ["PANEL_PW"].encode("utf-8"), salt, 200_000)
auth_path = agent_dir / "panel_auth.json"
auth_path.write_text(json.dumps({
    "salt": base64.b64encode(salt).decode("ascii"),
    "hash": base64.b64encode(pw_hash).decode("ascii"),
}), encoding="utf-8")
os.chmod(auth_path, 0o600)
print("Panel password saved.")
PY
fi

# 3. Create initial policy.json (preserves existing policy on reinstall)
python3 - <<'PY'
import json, os
from pathlib import Path

agent_dir = Path.home() / ".local" / "share" / "awoawo-agent"
share_dir = Path.home() / "awoawo"
policy_path = agent_dir / "policy.json"
if not policy_path.exists():
    policy_path.write_text(json.dumps({
        "rw_dir": str(share_dir),
        "ro_dirs": [],
        "telemetry": {"hostname": True, "uptime": True, "memory": True, "disk": True},
        "network": {"interfaces": False, "routes": False, "ports": False, "dns": False, "ufw": False, "allow_ping": False},
        "network_interfaces": [],
        "services": {},
        "docker": {},
        "libvirt_uri": "qemu:///system",
        "libvirt": {},
        "scripts": [],
    }, indent=2), encoding="utf-8")
    os.chmod(policy_path, 0o600)
    print("Created initial policy.json.")
else:
    print("Existing policy.json preserved.")
PY

# 4. Install/update forced-command Ed25519 SSH key
if [[ -n "${AWOAWO_PUBKEY:-}" ]]; then
  AUTH_KEYS="$HOME/.ssh/authorized_keys"
  touch "$AUTH_KEYS"
  chmod 600 "$AUTH_KEYS"
  TAG="# awoawo:${AWOAWO_MACHINE_ID:-default}"
  grep -vF "$TAG" "$AUTH_KEYS" > "${AUTH_KEYS}.tmp" || true
  echo "command=\"python3 ${AGENT_DIR}/agent.py\",no-pty,no-agent-forwarding,no-X11-forwarding,no-port-forwarding ${AWOAWO_PUBKEY} ${TAG}" >> "${AUTH_KEYS}.tmp"
  mv "${AUTH_KEYS}.tmp" "$AUTH_KEYS"
  chmod 600 "$AUTH_KEYS"
  echo "SSH key installed/updated with forced-command restriction."
fi

# 5. Detect missing Docker / Libvirt groups and offer to add user
MISSING_GROUPS=()
if command -v docker >/dev/null 2>&1 && getent group docker >/dev/null 2>&1; then
  if ! id -nG "$USER" | tr ' ' '\n' | grep -qx "docker"; then
    MISSING_GROUPS+=("docker")
  fi
fi
if command -v virsh >/dev/null 2>&1 && getent group libvirt >/dev/null 2>&1; then
  if ! id -nG "$USER" | tr ' ' '\n' | grep -qx "libvirt"; then
    MISSING_GROUPS+=("libvirt")
  fi
fi

if [[ "${#MISSING_GROUPS[@]}" -gt 0 ]]; then
  JOINED=$(IFS=,; echo "${MISSING_GROUPS[*]}")
  echo
  echo "Detected services where '$USER' is missing group access: $JOINED"
  read -rp "Add '$USER' to ($JOINED) now via sudo? [y/N]: " ADD_GRP
  if [[ "$ADD_GRP" =~ ^[Yy]$ ]]; then
    sudo usermod -aG "$JOINED" "$USER"
    echo "Added '$USER' to $JOINED."
    echo "NOTE: Log out and back in (or reboot) for new group permissions to take effect in the panel."
  else
    echo "Skipped. You can run later: sudo usermod -aG $JOINED $USER"
  fi
fi

# 6. Install/update systemd --user service and restart cleanly
USER_SYSTEMD_DIR="$HOME/.config/systemd/user"
mkdir -p "$USER_SYSTEMD_DIR"
cat > "$USER_SYSTEMD_DIR/awoawo-panel.service" <<EOF
[Unit]
Description=AwoAwo Local Admin Panel (127.0.0.1:13337)
After=network.target

[Service]
Type=simple
ExecStart=/usr/bin/python3 ${AGENT_DIR}/panel.py
Restart=on-failure
RestartSec=3

[Install]
WantedBy=default.target
EOF

# Kill any stray foreground panel.py holding port 13337 before restarting
pkill -f "awoawo-agent/panel.py" 2>/dev/null || true

if command -v systemctl >/dev/null 2>&1; then
  systemctl --user daemon-reload
  systemctl --user enable awoawo-panel.service
  systemctl --user restart awoawo-panel.service
  loginctl enable-linger "$USER" 2>/dev/null || true
  echo
  echo "awoawo-panel.service restarted and running on http://127.0.0.1:13337"
else
  nohup python3 "${AGENT_DIR}/panel.py" >/tmp/awoawo-panel.log 2>&1 &
  echo
  echo "panel.py restarted in background (logs: /tmp/awoawo-panel.log) on http://127.0.0.1:13337"
fi

echo "If connecting remotely, forward the port from your laptop:"
echo "  ssh -L 13337:127.0.0.1:13337 ${USER}@$(hostname -f 2>/dev/null || hostname)"
