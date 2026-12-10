# 2GB RAM VPS Self-Hosted DNS Server (PowerDNS 1-Click Setup)

Deploy your own open-source, license-free authoritative DNS server on any small 1–2 GB RAM Ubuntu 24.04 / Debian 12 VPS.

## Steps

1. **Create Glue Records at your Domain Registrar**
   - Point `ns1.yourdomain.com` → your VPS IPv4
   - Point `ns2.yourdomain.com` → your VPS IPv4 (or secondary VPS IP)
2. **Run the 1-Click Installer on the VPS (as root):**
   ```bash
   sudo bash install-powerdns.sh
   ```
3. **Connect in AmbitionHost Admin:**
   - Go to **Admin > DNS manager > Providers > Add 2GB VPS PowerDNS**
   - Enter the **API URL** (`http://<VPS-IP>:8081`), **Server ID** (`localhost`), **API Key**, and your **Nameservers** (`ns1.yourdomain.com, ns2.yourdomain.com`).
   - Toggle **Default for new zones** ON and save — those nameservers automatically sync across client & domain pages.
   - Click **Test** to verify the live connection.
