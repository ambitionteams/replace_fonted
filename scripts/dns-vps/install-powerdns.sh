#!/usr/bin/env bash
set -euo pipefail

# AmbitionHost 1-Click Self-Hosted PowerDNS Installer for a small 1-2 GB RAM Ubuntu/Debian VPS
if [[ $EUID -ne 0 ]]; then
  echo "Run as root: sudo bash install-powerdns.sh"
  exit 1
fi

export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y --no-install-recommends pdns-server pdns-backend-sqlite3 sqlite3 openssl curl

# Free port 53 if systemd-resolved stub listener is active
if systemctl is-active --quiet systemd-resolved; then
  mkdir -p /etc/systemd/resolved.conf.d
  cat > /etc/systemd/resolved.conf.d/99-pdns.conf <<'EOF'
[Resolve]
DNSStubListener=no
EOF
  systemctl restart systemd-resolved
  ln -sf /run/systemd/resolve/resolv.conf /etc/resolv.conf
fi

mkdir -p /var/lib/powerdns
DB_FILE="/var/lib/powerdns/pdns.sqlite3"
if [[ ! -f "$DB_FILE" ]]; then
  SCHEMA_SQL=$(find /usr/share/doc/pdns-backend-sqlite3 /usr/share/pdns-backend-sqlite3 -name '*schema*.sql' 2>/dev/null | head -n 1 || true)
  if [[ -z "$SCHEMA_SQL" ]]; then
    echo "Could not locate PowerDNS SQLite schema automatically."
    exit 1
  fi
  sqlite3 "$DB_FILE" < "$SCHEMA_SQL"
fi
chown -R pdns:pdns /var/lib/powerdns

API_KEY=$(openssl rand -hex 24)
CONF_FILE="/etc/powerdns/pdns.conf"
if [[ -f "$CONF_FILE" ]]; then
  cp "$CONF_FILE" "${CONF_FILE}.bak.$(date +%s)"
fi

cat > "$CONF_FILE" <<EOF
launch=gsqlite3
gsqlite3-database=/var/lib/powerdns/pdns.sqlite3
local-address=0.0.0.0
local-port=53
api=yes
api-key=${API_KEY}
webserver=yes
webserver-address=0.0.0.0
webserver-port=8081
webserver-allow-from=0.0.0.0/0
default-soa-content=ns1.@ hostmaster.@ 0 10800 3600 604800 3600
EOF

chmod 600 "$CONF_FILE"
chown pdns:pdns "$CONF_FILE"

systemctl enable --now pdns
systemctl restart pdns

VPS_IP=$(curl -4 -s --max-time 5 https://ifconfig.me || hostname -I | awk '{print $1}')

echo ""
echo "=================================================================="
echo "PowerDNS Authoritative Server is running!"
echo "Paste these details into Admin > DNS manager > Providers > Add 2GB VPS PowerDNS:"
echo "  API URL      : http://${VPS_IP}:8081"
echo "  Server ID    : localhost"
echo "  API Key      : ${API_KEY}"
echo "  Nameservers  : ns1.yourdomain.com, ns2.yourdomain.com"
echo ""
echo "IMPORTANT SECURITY STEP:"
echo "  Allow port 53 (TCP/UDP) publicly for DNS, and restrict port 8081 to your Laravel server IP only:"
echo "  ufw allow 53/tcp && ufw allow 53/udp && ufw allow from YOUR_APP_IP to any port 8081"
echo "=================================================================="
