#!/usr/bin/env bash
set -euo pipefail

# AmbitionHost License-Free KVM Node Installer (Ubuntu 24.04 / Debian 12)
if [[ $EUID -ne 0 ]]; then
  echo "Run as root: sudo bash install.sh"
  exit 1
fi

apt-get update
apt-get install -y --no-install-recommends \
  qemu-kvm libvirt-daemon-system libvirt-clients bridge-utils \
  cloud-image-utils qemu-utils novnc websockify \
  python3-venv python3-pip libvirt-dev pkg-config gcc openssl

systemctl enable --now libvirtd

mkdir -p /var/lib/libvirt/images/vms /var/lib/libvirt/images/templates /opt/ambition-kvm-agent /etc/ambition-kvm
cp "$(dirname "$0")/agent.py" /opt/ambition-kvm-agent/agent.py
cp "$(dirname "$0")/requirements.txt" /opt/ambition-kvm-agent/requirements.txt

python3 -m venv /opt/ambition-kvm-agent/venv
/opt/ambition-kvm-agent/venv/bin/pip install --upgrade pip
/opt/ambition-kvm-agent/venv/bin/pip install -r /opt/ambition-kvm-agent/requirements.txt

if [[ ! -f /etc/ambition-kvm/agent.env ]]; then
  TOKEN=$(openssl rand -hex 24)
  cat > /etc/ambition-kvm/agent.env <<EOF
KVM_API_TOKEN=${TOKEN}
KVM_LIBVIRT_URI=qemu:///system
KVM_IMAGES_DIR=/var/lib/libvirt/images/vms
KVM_TEMPLATES_DIR=/var/lib/libvirt/images/templates
KVM_DEFAULT_BRIDGE=br0
KVM_VNC_PUBLIC_HOST=127.0.0.1
KVM_VNC_PUBLIC_URL=
EOF
  chmod 600 /etc/ambition-kvm/agent.env
fi

if [[ ! -f /etc/ambition-kvm/cert.pem ]]; then
  openssl req -x509 -newkey rsa:4096 -nodes \
    -keyout /etc/ambition-kvm/key.pem \
    -out /etc/ambition-kvm/cert.pem \
    -days 3650 -subj "/CN=$(hostname -f)"
  chmod 600 /etc/ambition-kvm/key.pem
fi

cat > /etc/systemd/system/ambition-kvm-agent.service <<'EOF'
[Unit]
Description=AmbitionHost License-Free KVM Node Agent
After=network-online.target libvirtd.service
Requires=libvirtd.service

[Service]
EnvironmentFile=/etc/ambition-kvm/agent.env
WorkingDirectory=/opt/ambition-kvm-agent
ExecStart=/opt/ambition-kvm-agent/venv/bin/uvicorn agent:app --host 0.0.0.0 --port 8443 --ssl-keyfile /etc/ambition-kvm/key.pem --ssl-certfile /etc/ambition-kvm/cert.pem
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable --now ambition-kvm-agent

source /etc/ambition-kvm/agent.env
echo ""
echo "=================================================================="
echo "AmbitionHost KVM Agent is running on https://$(hostname -f):8443"
echo "Paste this token into Admin > VPS Nodes (Self-Hosted KVM):"
echo "  KVM_API_TOKEN=${KVM_API_TOKEN}"
echo "Place cloud qcow2 images into /var/lib/libvirt/images/templates/"
echo "Example: ubuntu-24.04.qcow2, debian-12.qcow2, almalinux-9.qcow2"
echo "=================================================================="
