# NERC FOG deployment

These playbooks configure a Debian or Ubuntu FOG server with the NERC x86-64
imaging workflow. The PXE entry registers unknown clients, optionally measures
throughput, and waits in FOS for an operator to queue a task. A compatible deploy
continues in the same boot. Captures and tasks that require a different kernel,
initramfs or arguments go through a fresh PXE boot for normal FOG task handling.

## Source pins

The default FOG server pin points to the kbats fork. That historical commit
predates this deployment. `inventory/local.yml.example` pins the modern FOG
server. Pass your local copy as `-e @inventory/local.yml`, with
`fog_source_repo` accessible from the target server and `fog_source_ref` set
to the corresponding commit. The Ansible deployment takes the prebuilt NERC
initramfs from the controller.

## Prepare and install FOG

Use Ansible Core 2.19 or later. Copy `inventory/inventory.ini.example` to `inventory/inventory.ini` for a new
deployment. Use your existing SSH access and Ansible Vault or interactive
prompts for credentials. The first commit contains the original
station files from the handoff archive, including its legacy credentials.

```bash
cp inventory/local.yml.example inventory/local.yml
ansible-galaxy collection install -r requirements.yml
ansible-playbook playbooks/fog/initial.yml -e @inventory/local.yml --ask-become-pass
```

By default, the playbook uses the server's existing network configuration. To
write a NetworkManager profile for a dedicated imaging NIC, set
`fog_manage_imaging_network: true`, `fog_imaging_interface`, and optionally
`fog_imaging_cidr` and `fog_imaging_gateway`. Activate the profile from the
server console if changing the active connection.

On the server, run `cd /opt/fogproject/bin && sudo ./installfog.sh` and complete
FOG's installer prompts for the imaging interface, DHCP and storage. Use the
upstream installer for upgrades as well. For unattended installs or upgrades,
set `fog_run_installer: true` and provide any needed `fog_installer_args` as a
list of upstream CLI arguments. This runs the installer with `-y` on each
explicitly enabled run. If you have an existing FOG server,
back up its database and settings before upgrading, then proceed to the NERC
configuration once the schema is current. This playbook expects MariaDB on a
local Unix socket with root socket authentication. Set `fog_db_name` or
`fog_db_socket` if your local database uses different values.

## Deploy the prebuilt NERC initramfs

The default artifact is `files/fog/init_nerc_1.8.1_84f9866.xz`. Ansible verifies its
SHA-256 checksum on the controller before it copies the image to the directory
configured by `FOG_TFTP_PXE_KERNEL_DIR`. The play uses the matching stock
x86-64 FOG kernel by default. The bundled NERC scripts are pinned to FOS commit
`84f9866c7b86285ca80eb4060cc85f02643eb58e`. The base image is the official
FOS 1.8.1 x86-64 initramfs from commit `6911ffd7e24df6bd11fa50db9c8a8fe152e7f8f4`.
It replaces `bin/fog` and `bin/fog.auto.reg` and adds `bin/fog.nerc.wait`.
The original initramfs SHA-256 is
`b8f9e1dde31e3683f8c09b9a9885e88740e9f2f53af71eb29bd64f3abb8aa15e`.

```bash
ansible-playbook playbooks/fog/config.yml -e @inventory/local.yml --ask-become-pass
```

FOS maintainers build and publish new images from the NERC branch in the FOS
repository. To deploy another prebuilt image, supply its `.xz` and `.xz.sha256`
files under `fog_fos_artifact_dir` and set `fog_fos_init` to the versioned
filename. For a custom kernel, install it in FOG's boot directory, sign it for
your boot chain if using Secure Boot, and set `fog_fos_kernel` to its basename.

On an x86-64 PXE client, select **Register host and wait for task (NERC)**, then
queue a deploy to a disposable disk. Check that the host boots into the normal
FOG task after queuing a capture. Set `fog_nerc_default_menu: true` to use NERC
as the countdown default on an x86-64 imaging network. The entry is installed
without replacing an unrelated existing default unless that option is enabled.
On migration, an old NERC countdown default is cleared when this option is off.

The throughput test connects to the boot menu's storage node on TCP 5202.
The config play installs the listener on the FOG server. On a deployment with
separate storage nodes, run the listener where clients will test or set
`fog_nerc_iperf: false`. Use `sudo journalctl -u nerc-iperf -f` for throughput
and MAC logs. Use FOG's own Debug Mode for an interactive shell.

The legacy desktop setup and the 2025 web patch are no longer part of the server
automation. The multicast reset script remains a manual troubleshooting tool.

## Roll back the NERC boot configuration

In **Kernels & Inits → Local files**, set the stock x86-64 kernel and init back
to `bzImage` and `init.xz`. Remove or hide `fog.autoimage` in iPXE Menu
Customization and reselect your usual default. Restore the previous Quick
Registration setting and background if needed. Stop and disable
`nerc-iperf.service` if the listener is no longer needed.
