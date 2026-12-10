# AmbitionHost License-Free Self-Hosted KVM Agent

100% open-source, zero-license KVM virtualization stack for bare-metal Ubuntu 24.04 / Debian 12 servers.
Replaces paid Virtualizor / SolusVM licenses with native **Linux KVM + libvirt + QEMU + cloud-init + noVNC**.

## Features Supported
- Instant VM creation from cloud-init `.qcow2` images (vCPU, RAM, disk size, root password, SSH keys)
- Live telemetry (CPU %, RAM, disk usage, disk read/write I/O, network bandwidth, public IPv4/IPv6 via QEMU Guest Agent)
- Power actions: Start, Graceful Shutdown, Reboot, Force Power Off
- OS Reinstall (wipes disk, re-seeds cloud-init with new root password + client SSH keys)
- Root password reset via `qemu-guest-agent`
- VNC / HTML5 noVNC console access
- Billing suspension / unsuspension, disk & compute resize, and termination

## Quick Setup on Bare-Metal Linux Node

1. Copy `scripts/kvm-agent/` to your KVM host server and run:
   ```bash
   sudo bash install.sh
   ```
2. Download official cloud images into `/var/lib/libvirt/images/templates/` (with `qemu-guest-agent` pre-installed or cloud-init enabled):
   ```bash
   wget -O /var/lib/libvirt/images/templates/ubuntu-24.04.qcow2 \
     https://cloud-images.ubuntu.com/noble/current/noble-server-cloudimg-amd64.img
   wget -O /var/lib/libvirt/images/templates/debian-12.qcow2 \
     https://cloud.debian.org/images/cloud/bookworm/latest/debian-12-genericcloud-amd64.qcow2
   ```
3. In AmbitionHost **Admin > VPS Nodes > Add VPS node**:
   - **Virtualization panel:** `Self-Hosted KVM (License-Free)`
   - **Panel hostname:** `kvm1.yourdomain.com` (Port `8443`)
   - **KVM Agent API token:** paste the `KVM_API_TOKEN` printed by `install.sh`
   - **Operating systems:** map `ubuntu-24.04` → `ubuntu-24.04`, `debian-12` → `debian-12`, etc.
4. Click **Test** to verify connectivity. In **Admin > Pricing**, set `server_module = vps` and `server_package = kvm=default` (or plan specs) for your VPS plans.
