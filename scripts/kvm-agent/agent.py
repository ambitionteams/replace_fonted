"""
AmbitionHost License-Free KVM Node Agent (FastAPI + libvirt + QEMU + cloud-init + noVNC)
Run on any Ubuntu/Debian bare-metal server with KVM hardware virtualization.
Zero licensing cost — uses native Linux KVM, libvirt, qemu-img, cloud-localds, and websockify/noVNC.
"""

from __future__ import annotations

import hmac
import ipaddress
import os
import re
import secrets
import shutil
import subprocess
import time
import xml.etree.ElementTree as ET
from pathlib import Path
from typing import Literal, Optional

import libvirt
from fastapi import Depends, FastAPI, Header, HTTPException, status
from pydantic import BaseModel, Field

API_TOKEN = os.environ.get("KVM_API_TOKEN", "")
LIBVIRT_URI = os.environ.get("KVM_LIBVIRT_URI", "qemu:///system")
IMAGES_DIR = Path(os.environ.get("KVM_IMAGES_DIR", "/var/lib/libvirt/images/vms"))
TEMPLATES_DIR = Path(os.environ.get("KVM_TEMPLATES_DIR", "/var/lib/libvirt/images/templates"))
DEFAULT_BRIDGE = os.environ.get("KVM_DEFAULT_BRIDGE", "br0")
VNC_PUBLIC_HOST = os.environ.get("KVM_VNC_PUBLIC_HOST", "127.0.0.1")
VNC_PUBLIC_URL = os.environ.get("KVM_VNC_PUBLIC_URL", "").rstrip("/")

SAFE_NAME = re.compile(r"^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$")

app = FastAPI(title="AmbitionHost KVM Node Agent", version="1.0.0")


def verify_token(authorization: Optional[str] = Header(default=None)) -> None:
    if not API_TOKEN:
        raise HTTPException(status_code=503, detail="KVM_API_TOKEN is not configured on this node.")
    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Missing Bearer token.")
    token = authorization[7:].strip()
    if not hmac.compare_digest(token, API_TOKEN):
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="Invalid API token.")


def safe_id(value: str, label: str = "identifier") -> str:
    if not SAFE_NAME.match(value) or ".." in value:
        raise HTTPException(status_code=422, detail=f"Invalid {label}.")
    return value


def get_conn() -> libvirt.virConnect:
    try:
        conn = libvirt.open(LIBVIRT_URI)
    except libvirt.libvirtError as exc:
        raise HTTPException(status_code=503, detail=f"libvirt unavailable: {exc}") from exc
    if conn is None:
        raise HTTPException(status_code=503, detail="Could not connect to libvirt.")
    return conn


def get_domain(conn: libvirt.virConnect, vm_id: str) -> libvirt.virDomain:
    vm_id = safe_id(vm_id, "vm_id")
    try:
        return conn.lookupByName(vm_id)
    except libvirt.libvirtError as exc:
        raise HTTPException(status_code=404, detail=f"VM {vm_id} not found.") from exc


def build_cloud_init_iso(
    seed_iso: Path,
    hostname: str,
    vm_id: str,
    root_password: str,
    ssh_keys: list[str],
    ip_pool: Optional[str] = None,
) -> None:
    work = seed_iso.parent / f".ci-{vm_id}"
    work.mkdir(parents=True, exist_ok=True)
    try:
        user_data_lines = [
            "#cloud-config",
            f"hostname: {hostname}",
            "manage_etc_hosts: true",
            "disable_root: false",
            "ssh_pwauth: true",
            "chpasswd:",
            "  expire: false",
            "  list: |",
            f"    root:{root_password}",
        ]
        if ssh_keys:
            user_data_lines.append("ssh_authorized_keys:")
            for key in ssh_keys:
                clean_key = key.replace("\r", "").replace("\n", "").strip()
                if clean_key:
                    user_data_lines.append(f"  - {clean_key}")

        (work / "user-data").write_text("\n".join(user_data_lines) + "\n", encoding="utf-8")
        (work / "meta-data").write_text(
            f"instance-id: {vm_id}\nlocal-hostname: {hostname}\n", encoding="utf-8"
        )

        cmd = ["cloud-localds"]
        if ip_pool and ip_pool.lower() != "dhcp" and "/" in ip_pool:
            # Optional static network-config when CIDR + gateway are configured
            net_cfg = work / "network-config"
            net_cfg.write_text(
                "version: 2\nethernets:\n  eth0:\n    dhcp4: true\n", encoding="utf-8"
            )
            cmd.extend(["--network-config", str(net_cfg)])

        cmd.extend([str(seed_iso), str(work / "user-data"), str(work / "meta-data")])
        subprocess.run(cmd, check=True, capture_output=True, text=True)
    finally:
        shutil.rmtree(work, ignore_errors=True)


def domain_xml(
    vm_id: str,
    cores: int,
    ram_mb: int,
    disk_path: Path,
    seed_iso: Path,
    bridge: str,
    vnc_password: str,
) -> str:
    return f"""<domain type='kvm'>
  <name>{vm_id}</name>
  <memory unit='MiB'>{ram_mb}</memory>
  <vcpu placement='static'>{cores}</vcpu>
  <os>
    <type arch='x86_64' machine='pc-q35-6.2'>hvm</type>
    <boot dev='hd'/>
  </os>
  <features>
    <acpi/>
    <apic/>
  </features>
  <cpu mode='host-passthrough'/>
  <clock offset='utc'/>
  <devices>
    <emulator>/usr/bin/qemu-system-x86_64</emulator>
    <disk type='file' device='disk'>
      <driver name='qemu' type='qcow2' discard='unmap'/>
      <source file='{disk_path}'/>
      <target dev='vda' bus='virtio'/>
    </disk>
    <disk type='file' device='cdrom'>
      <driver name='qemu' type='raw'/>
      <source file='{seed_iso}'/>
      <target dev='sda' bus='sata'/>
      <readonly/>
    </disk>
    <interface type='bridge'>
      <source bridge='{bridge}'/>
      <model type='virtio'/>
    </interface>
    <channel type='unix'>
      <target type='virtio' name='org.qemu.guest_agent.0'/>
    </channel>
    <serial type='pty'><target port='0'/></serial>
    <console type='pty'><target type='serial' port='0'/></console>
    <graphics type='vnc' port='-1' autoport='yes' listen='127.0.0.1' passwd='{vnc_password}'/>
    <video><model type='virtio'/></video>
  </devices>
</domain>"""


class CreateVmRequest(BaseModel):
    hostname: str = Field(..., min_length=1, max_length=253)
    package: str = ""
    template: str = Field(..., min_length=1, max_length=64)
    cores: int = Field(default=1, ge=1, le=128)
    ram_mb: int = Field(default=1024, ge=256, le=1048576)
    disk_gb: int = Field(default=20, ge=5, le=16384)
    bandwidth_gb: Optional[int] = None
    root_password: str = Field(..., min_length=8, max_length=128)
    ssh_keys: list[str] = Field(default_factory=list)
    client_ref: str = ""
    bridge: Optional[str] = None
    storage_pool: Optional[str] = None
    ip_pool: Optional[str] = None


class PowerRequest(BaseModel):
    action: Literal["start", "stop", "reboot", "poweroff"]


class ReinstallRequest(BaseModel):
    template: str = Field(..., min_length=1, max_length=64)
    root_password: str = Field(..., min_length=8, max_length=128)
    ssh_keys: list[str] = Field(default_factory=list)


class PasswordRequest(BaseModel):
    root_password: str = Field(..., min_length=8, max_length=128)


class ResizeRequest(BaseModel):
    cores: Optional[int] = Field(default=None, ge=1, le=128)
    ram_mb: Optional[int] = Field(default=None, ge=256, le=1048576)
    disk_gb: Optional[int] = Field(default=None, ge=5, le=16384)
    bandwidth_gb: Optional[int] = None


@app.get("/api/v1/health", dependencies=[Depends(verify_token)])
def health() -> dict:
    conn = get_conn()
    try:
        hostname = conn.getHostname()
        version = conn.getLibVersion()
        return {"ok": True, "hostname": hostname, "libvirt_version": version}
    finally:
        conn.close()


@app.post("/api/v1/vms", dependencies=[Depends(verify_token)])
def create_vm(req: CreateVmRequest) -> dict:
    template = safe_id(req.template, "template")
    bridge = safe_id(req.bridge or DEFAULT_BRIDGE, "bridge")
    template_path = TEMPLATES_DIR / f"{template}.qcow2"
    if not template_path.is_file():
        raise HTTPException(status_code=404, detail=f"Template {template}.qcow2 not found in {TEMPLATES_DIR}.")

    vm_id = f"vm-{secrets.token_hex(4)}"
    vm_dir = IMAGES_DIR / vm_id
    vm_dir.mkdir(parents=True, exist_ok=True)
    disk_path = vm_dir / "disk.qcow2"
    seed_iso = vm_dir / "seed.iso"

    try:
        subprocess.run(
            ["qemu-img", "create", "-f", "qcow2", "-b", str(template_path), "-F", "qcow2", str(disk_path), f"{req.disk_gb}G"],
            check=True,
            capture_output=True,
            text=True,
        )
        build_cloud_init_iso(seed_iso, req.hostname, vm_id, req.root_password, req.ssh_keys, req.ip_pool)

        vnc_pass = secrets.token_urlsafe(12)
        xml = domain_xml(vm_id, req.cores, req.ram_mb, disk_path, seed_iso, bridge, vnc_pass)
        conn = get_conn()
        try:
            dom = conn.defineXML(xml)
            dom.setAutostart(1)
            dom.create()
        finally:
            conn.close()

        return {"vm_id": vm_id, "ip": None}
    except subprocess.CalledProcessError as exc:
        shutil.rmtree(vm_dir, ignore_errors=True)
        raise HTTPException(status_code=500, detail=f"Image build failed: {exc.stderr}") from exc
    except libvirt.libvirtError as exc:
        shutil.rmtree(vm_dir, ignore_errors=True)
        raise HTTPException(status_code=500, detail=f"libvirt create failed: {exc}") from exc


@app.get("/api/v1/vms/{vm_id}/status", dependencies=[Depends(verify_token)])
def vm_status(vm_id: str) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        state_code, _ = dom.state()
        state_map = {
            libvirt.VIR_DOMAIN_RUNNING: "running",
            libvirt.VIR_DOMAIN_PAUSED: "suspended",
            libvirt.VIR_DOMAIN_SHUTDOWN: "stopped",
            libvirt.VIR_DOMAIN_SHUTOFF: "stopped",
            libvirt.VIR_DOMAIN_CRASHED: "stopped",
            libvirt.VIR_DOMAIN_PMSUSPENDED: "suspended",
        }
        state = state_map.get(state_code, "unknown")
        info = dom.info()  # [state, maxMemKiB, memKiB, nrVirtCpu, cpuTimeNs]
        cores = int(info[3])
        ram_total = int(info[1]) * 1024
        ram_used = int(info[2]) * 1024 if state == "running" else 0

        cpu_percent = None
        if state == "running" and cores > 0:
            t1 = dom.info()[4]
            time.sleep(0.15)
            t2 = dom.info()[4]
            cpu_percent = round(min(100.0, max(0.0, ((t2 - t1) / (0.15 * 1e9 * cores)) * 100.0)), 1)

        disk_total = None
        disk_used = None
        disk_read = None
        disk_write = None
        try:
            cap, alloc, _ = dom.blockInfo("vda")
            disk_total = int(cap)
            disk_used = int(alloc)
            _, r_bytes, _, w_bytes, _ = dom.blockStats("vda")
            disk_read = int(r_bytes)
            disk_write = int(w_bytes)
        except libvirt.libvirtError:
            pass

        ipv4: list[str] = []
        ipv6: list[str] = []
        bw_used = None
        if state == "running":
            try:
                ifaces = dom.interfaceAddresses(libvirt.VIR_DOMAIN_INTERFACE_ADDRESSES_SRC_AGENT, 0)
                for iface in ifaces.values():
                    for addr in iface.get("addrs", []):
                        ip_str = addr.get("addr", "")
                        try:
                            ip_obj = ipaddress.ip_address(ip_str)
                        except ValueError:
                            continue
                        if ip_obj.is_loopback or ip_obj.is_link_local or ip_obj.is_private:
                            continue
                        if ip_obj.version == 4:
                            ipv4.append(ip_str)
                        elif ip_obj.version == 6:
                            ipv6.append(ip_str)
            except libvirt.libvirtError:
                pass

            try:
                root = ET.fromstring(dom.XMLDesc(0))
                target = root.find("./devices/interface/target")
                if target is not None and target.attrib.get("dev"):
                    rx_bytes, _, _, _, tx_bytes, _, _, _ = dom.interfaceStats(target.attrib["dev"])
                    bw_used = int(rx_bytes + tx_bytes)
            except libvirt.libvirtError:
                pass

        return {
            "state": state,
            "hostname": dom.name(),
            "ipv4": ipv4,
            "ipv6": ipv6,
            "os": "KVM Linux",
            "cpu_percent": cpu_percent,
            "cpu_cores": cores,
            "ram_used": ram_used,
            "ram_total": ram_total,
            "disk_used": disk_used,
            "disk_total": disk_total,
            "disk_read": disk_read,
            "disk_write": disk_write,
            "bandwidth_used": bw_used,
            "bandwidth_limit": None,
            "bandwidth_period": "Since last boot",
            "uptime": None,
        }
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/power", dependencies=[Depends(verify_token)])
def power_vm(vm_id: str, req: PowerRequest) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        if req.action == "start":
            if not dom.isActive():
                dom.create()
        elif req.action == "stop":
            if dom.isActive():
                dom.shutdown()
        elif req.action == "reboot":
            if dom.isActive():
                dom.reboot(0)
        elif req.action == "poweroff":
            if dom.isActive():
                dom.destroy()
        return {"ok": True, "action": req.action}
    except libvirt.libvirtError as exc:
        raise HTTPException(status_code=422, detail=f"Power action failed: {exc}") from exc
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/reinstall", dependencies=[Depends(verify_token)])
def reinstall_vm(vm_id: str, req: ReinstallRequest) -> dict:
    template = safe_id(req.template, "template")
    template_path = TEMPLATES_DIR / f"{template}.qcow2"
    if not template_path.is_file():
        raise HTTPException(status_code=404, detail=f"Template {template}.qcow2 not found.")

    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        if dom.isActive():
            dom.destroy()

        vm_dir = IMAGES_DIR / safe_id(vm_id, "vm_id")
        disk_path = vm_dir / "disk.qcow2"
        seed_iso = vm_dir / "seed.iso"
        cap_gb = 20
        try:
            cap, _, _ = dom.blockInfo("vda")
            cap_gb = max(5, int(cap // (1024**3)))
        except libvirt.libvirtError:
            pass

        disk_path.unlink(missing_ok=True)
        subprocess.run(
            ["qemu-img", "create", "-f", "qcow2", "-b", str(template_path), "-F", "qcow2", str(disk_path), f"{cap_gb}G"],
            check=True,
            capture_output=True,
            text=True,
        )
        build_cloud_init_iso(seed_iso, dom.name(), vm_id, req.root_password, req.ssh_keys)
        dom.create()
        return {"ok": True}
    except (subprocess.CalledProcessError, libvirt.libvirtError) as exc:
        raise HTTPException(status_code=500, detail=f"Reinstall failed: {exc}") from exc
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/password", dependencies=[Depends(verify_token)])
def reset_password(vm_id: str, req: PasswordRequest) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        if not dom.isActive():
            raise HTTPException(status_code=422, detail="VM must be running to reset root password via QEMU guest agent.")
        dom.setUserPassword("root", req.root_password, 0)
        return {"ok": True}
    except libvirt.libvirtError as exc:
        raise HTTPException(status_code=422, detail=f"Password reset failed (ensure qemu-guest-agent is running): {exc}") from exc
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/console", dependencies=[Depends(verify_token)])
def console_vm(vm_id: str) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        if not dom.isActive():
            raise HTTPException(status_code=422, detail="Start the VM before opening its console.")
        root = ET.fromstring(dom.XMLDesc(0))
        graphics = root.find("./devices/graphics[@type='vnc']")
        if graphics is None or not graphics.attrib.get("port") or graphics.attrib["port"] == "-1":
            raise HTTPException(status_code=422, detail="VNC graphics port is not active.")
        port = int(graphics.attrib["port"])
        password = graphics.attrib.get("passwd", "")
        url = None
        if VNC_PUBLIC_URL:
            url = f"{VNC_PUBLIC_URL}/vnc.html?autoconnect=true&port={port}&password={password}"
        return {"url": url, "host": VNC_PUBLIC_HOST, "port": port, "password": password}
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/suspend", dependencies=[Depends(verify_token)])
def suspend_vm(vm_id: str) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        dom.setAutostart(0)
        if dom.isActive():
            dom.destroy()
        return {"ok": True}
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/unsuspend", dependencies=[Depends(verify_token)])
def unsuspend_vm(vm_id: str) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        dom.setAutostart(1)
        if not dom.isActive():
            dom.create()
        return {"ok": True}
    finally:
        conn.close()


@app.post("/api/v1/vms/{vm_id}/resize", dependencies=[Depends(verify_token)])
def resize_vm(vm_id: str, req: ResizeRequest) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        was_active = dom.isActive()
        if was_active:
            dom.shutdown()
            for _ in range(20):
                if not dom.isActive():
                    break
                time.sleep(0.5)
            if dom.isActive():
                dom.destroy()

        if req.cores:
            dom.setVcpusFlags(req.cores, libvirt.VIR_DOMAIN_AFFECT_CONFIG | libvirt.VIR_DOMAIN_VCPU_MAXIMUM)
            dom.setVcpusFlags(req.cores, libvirt.VIR_DOMAIN_AFFECT_CONFIG)
        if req.ram_mb:
            mem_kib = req.ram_mb * 1024
            dom.setMemoryFlags(mem_kib, libvirt.VIR_DOMAIN_AFFECT_CONFIG | libvirt.VIR_DOMAIN_MEM_MAXIMUM)
            dom.setMemoryFlags(mem_kib, libvirt.VIR_DOMAIN_AFFECT_CONFIG)
        if req.disk_gb:
            disk_path = IMAGES_DIR / safe_id(vm_id, "vm_id") / "disk.qcow2"
            if disk_path.is_file():
                subprocess.run(
                    ["qemu-img", "resize", str(disk_path), f"{req.disk_gb}G"],
                    check=True,
                    capture_output=True,
                    text=True,
                )
        if was_active:
            dom.create()
        return {"ok": True}
    except (subprocess.CalledProcessError, libvirt.libvirtError) as exc:
        raise HTTPException(status_code=500, detail=f"Resize failed: {exc}") from exc
    finally:
        conn.close()


@app.delete("/api/v1/vms/{vm_id}", dependencies=[Depends(verify_token)])
def terminate_vm(vm_id: str) -> dict:
    conn = get_conn()
    try:
        dom = get_domain(conn, vm_id)
        if dom.isActive():
            dom.destroy()
        dom.undefine()
    finally:
        conn.close()
    shutil.rmtree(IMAGES_DIR / safe_id(vm_id, "vm_id"), ignore_errors=True)
    return {"ok": True}
