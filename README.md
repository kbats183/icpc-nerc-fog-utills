# NERC FOG deployment

These playbooks configure a Debian or Ubuntu FOG server with the NERC x86-64
imaging workflow. The PXE entry registers unknown clients, optionally measures
throughput, and waits in FOS for an operator to queue a task. A compatible deploy
continues in the same boot. Captures and tasks that require a different kernel,
initramfs or arguments go through a fresh PXE boot for normal FOG task handling.

## Source pins

The playbooks pin the FOG server to commit
`cd60b891acadc912b591bd9e91dff9cedbabbe2c` from the kbats fork's `stable` branch.
Deployment defaults live in `playbooks/fog/vars/defaults.yml`. To use a
different checkout, override `fog_source_repo` and `fog_source_ref` with
`-e`. The target server needs access to that repository. Ansible copies the
prebuilt NERC initramfs from the controller.

## Prepare and install FOG

Use Ansible Core 2.19 or later. Copy `inventory/inventory.ini.example` to `inventory/inventory.ini` for a new
deployment. Use your existing SSH access and Ansible Vault or interactive
prompts for credentials. The first commit contains the original
station files from the handoff archive, including its legacy credentials.

```bash
ansible-galaxy collection install -r requirements.yml
ansible-playbook playbooks/fog/initial.yml --ask-become-pass
```

To write a NetworkManager profile for a dedicated imaging NIC, set
`fog_manage_imaging_network: true`, `fog_imaging_interface`, and optionally
`fog_imaging_cidr` and `fog_imaging_gateway`. Activate the profile from the
server console if changing the active connection.

The playbook runs the pinned upstream installer with `-y` by default, including
on upgrades. Set `fog_run_installer: false` to prepare a checkout for a manual
install. Use `fog_installer_args` for additional upstream CLI arguments.

The default is an isolated Kea imaging network at `10.172.0.1/16`. Ansible
selects the interface that already has this address, or uses the interface
named in `fog_imaging_interface`. On first install, pass
`-e fog_imaging_interface=eth0` if the imaging address is absent, substituting
the server's interface name. On Ubuntu Ansible persists the static address in
`/etc/netplan/99-nerc-fog-imaging.yaml` before invoking the installer. On Debian,
configure the address before running the play. The installer uses Kea with the
pool from `fog_dhcp_range_start` and `fog_dhcp_range_end`. A fresh install with
these settings omits router and DNS options for imaging clients. The server
can use another interface for installer downloads. Set `fog_isolated_dhcp: false`
when a separate server provides DHCP.

To restore a missing address on an existing Ubuntu server without rerunning the
installer, run the initial play with `--tags fog_imaging_network` and pass
`-e fog_imaging_interface=eth0` (using the actual interface name).

Back up an existing server's database and settings before upgrading. The
installer uses its saved interface, router and DNS settings on upgrades. Once
the schema is current, run the NERC configuration play. It expects MariaDB on
a local Unix socket with root socket authentication. Set `fog_db_name` or
`fog_db_socket` if your local database uses different values.

## Deploy the prebuilt NERC initramfs

The default artifact is `files/fog/init_nerc_1.8.1_5371f11.xz`. Ansible verifies its
SHA-256 checksum on the controller before it copies the image to the directory
configured by `FOG_TFTP_PXE_KERNEL_DIR`. The play uses the matching stock
x86-64 FOG kernel by default. The bundled NERC scripts are pinned to FOS commit
`5371f11ed737d44ff7bff1facb07df1ed1c411f3`. The base image is the official
FOS 1.8.1 x86-64 initramfs from commit `6911ffd7e24df6bd11fa50db9c8a8fe152e7f8f4`.
It replaces `bin/fog`, `bin/fog.auto.reg`, `bin/fog.debug`, `bin/fog.diskdiag` and
`etc/init.d/S99fog` and adds `bin/fog.nerc.wait`.
The original initramfs SHA-256 is
`b8f9e1dde31e3683f8c09b9a9885e88740e9f2f53af71eb29bd64f3abb8aa15e`.

```bash
ansible-playbook playbooks/fog/config.yml --ask-become-pass
```

FOS maintainers build and publish new images from the NERC branch in the FOS
repository. To deploy another prebuilt image, supply its `.xz` and `.xz.sha256`
files under `fog_fos_artifact_dir` and set `fog_fos_init` to the versioned
filename. For a custom kernel, install it in FOG's boot directory, sign it for
your boot chain if using Secure Boot, and set `fog_fos_kernel` to its basename.

On an x86-64 PXE client, select **Register host and wait for task (NERC)**, then
queue a deploy to a disposable disk. For a capture, confirm the task is queued
and boot the client from its wired PXE entry. If you queue the capture while
FOS is waiting, FOS reboots and the firmware selects the next boot device.
Choose PXE again from the one-time boot menu, or put PXE before the local disk
in the firmware boot order. FOG starts the queued capture automatically on
the next PXE boot. Set `fog_nerc_default_menu: true` to use NERC
as the countdown default on an x86-64 imaging network. The entry is installed
without replacing an unrelated existing default unless that option is enabled.
On migration, an old NERC countdown default is cleared when this option is off.

After a client registers and starts waiting, queue **Disk Diagnostics** to
collect SMART results under **Host Management → Disk Health**. When the task
can run with the loaded kernel and initramfs, the client completes it and
returns to waiting. A standalone **Debug** task completes as it opens a console,
whether it was queued while FOS was waiting or before the client booted via PXE.
A compatible debug deploy or debug Disk Diagnostics task also opens that
console. Type `fog` when ready to start the underlying deploy or diagnostics
task.

The throughput test connects to the boot menu's storage node on TCP 5202.
The config play installs the listener on the FOG server. On a deployment with
separate storage nodes, run the listener where clients will test or set
`fog_nerc_iperf: false`. Use `sudo journalctl -u nerc-iperf -f` for throughput
and MAC logs. Use FOG's own Debug Mode for an interactive shell.

If the SSH user has a `Desktop` directory, the config play adds a **FOG Web
Interface** shortcut that opens `http://localhost/fog/management` in the default
browser. Set `fog_desktop_user` if you sign in to the desktop with a different
account. On Ubuntu GNOME, right-click the shortcut and choose **Allow
Launching** if prompted. To install just the shortcut, rerun the config play
with `--tags fog_desktop`.

On Apache, the config play redirects `/` to `/fog/management`. Use
`--tags fog_web_redirect` to apply just the redirect.

The multicast reset script remains a manual troubleshooting tool.

## Roll back the NERC boot configuration

In **Kernels & Inits → Local files**, set the stock x86-64 kernel and init back
to `bzImage` and `init.xz`. Remove or hide `fog.autoimage` in iPXE Menu
Customization and reselect your usual default. Restore the previous Quick
Registration setting and background if needed. Stop and disable
`nerc-iperf.service` if the listener is no longer needed.
