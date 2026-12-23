# Paw Power

[Paw Power home](https://pawpower.cat-fi.com/) · **Battery** · [Tracer](https://github.com/MadMeower/PawPower-Tracer) · [Display](https://github.com/MadMeower/PawPower-Display) · [Website](https://github.com/MadMeower/PawPower-Web)

[![Buy Donut a treat](https://img.shields.io/badge/Buy_Donut_a_treat-FFCC75?style=for-the-badge)](https://catscifi.com/#treats)

Start in [modules/](modules/README.md) for the current firmware. The full project ZIP also contains the Android app and optional server sources.

[Download source ZIP](https://github.com/MadMeower/PawPower/archive/refs/heads/esp32-s3.zip) · [Revision history](https://github.com/MadMeower/PawPower/commits/esp32-s3/)

![Local dashboard with simulated readings](dashboard.jpg)

~~~text
WonVon / Junctek shunt ── RS-485 ── ESP32-S3 ── CAN ── EG4 6000XP
~~~

For the industrial board, see [PawPower.yaml](modules/PawPower.yaml) for GPIO assignments and [the setup guide](modules/README.md) for ESPHome requirements.

**Source update** — Added the project links, sample dashboard and optional treat button. Firmware and device settings are unchanged.

About:
PawPower connects a Wonvon battery shunt to an EG4 6000XP inverter, translating battery readings from RS-485 into CAN communication. Available with or without a touchscreen, it provides local webpages for battery monitoring, settings, graphs, and daily energy totals.

A separate Tracer module monitors an EPEVER Tracer solar charge controller over RS-485, including solar generation, charging status, temperatures, and history.

Both modules work locally without a server. Optional server integration connects the Android app for remote monitoring and configurable push notifications.


# PawPower source and fallback checkpoint

Current Android app source is in **[app/](ANDROID.md)**, device firmware is in **[modules/](modules/README.md)**, and optional server companion code is in **[server/](server/README.md)**. See **[CHECKPOINT.md](CHECKPOINT.md)** for the November 22 fallback and **[NEXT-REVISION.md](NEXT-REVISION.md)** for pending work. Public configurations use examples; supply your own private credentials.

## Current three-board firmware

The latest reviewed firmware for the original shunt board, LCD display board and Tracer is in **[modules/](modules/README.md)**. It includes the shared code, local webpages, history, charging controls and optional cloud support. Public configurations use DHCP and a dummy secrets template; cloud uploads default Off. Keep your real secrets and local network settings private.

This snapshot preserves the older branch layout below for reference. Use the module entry files and shared folders together when installing the latest firmware.

Optional cloud companion source and setup notes are in **[server/](server/README.md)**. Credentials and runtime data are not included; see the package status before deploying.

---

# Paw Power — non-display ESP32-S3

Standalone WonVon/Junctek RS485 battery monitor and Pylontech-style CAN bridge. Home Assistant is not required.

## Choose the board branch

- [esp32-s3](https://github.com/MadMeower/PawPower/tree/esp32-s3): original non-display industrial ESP32-S3 board.
- [display-4.3](https://github.com/MadMeower/PawPower/tree/display-4.3): Waveshare ESP32-S3-Touch-LCD-4.3B-BOX.

This branch builds **PawPower.yaml**. Keep pawpower_shared/ beside that entry. The other board entry is intentionally absent.

## Configure and compile

Create a local secrets.yaml using secrets.yaml.example as a guide. Replace all example values and the dummy API key. Public entries use DHCP. Existing installations should retain their own hostname/network identity. Keep private configuration and build artifacts out of Git.

Compile/install PawPower.yaml in ESPHome Device Builder (2026.10.2 or later). Only one device may poll the live shunt or emulate the CAN battery at a time. Review the complete saved battery profile before enabling CAN. Discharge SOC stop/resume are separate from charging SOC thresholds; voltage protection remains a backup. Match all thresholds and limits to the battery and inverter.

## Validation and limits

Both local board configurations compiled successfully. Recorder compiler-evaluated assertions and 13 web interface tests passed. The owner confirmed EG4 AC/battery transfer at discharge SOC thresholds and the SD maintenance interface. A downloaded minute CSV correctly contained missing rows on the bench without shunt readings. Live CSV energy accuracy, restart/full-card recovery, and long-duration logging still need hardware tests. The display branch now includes daily SD power/SOC graphs in the browser; missing readings remain gaps. Both branches include webpage traffic indicators and browser-only Paw Pong with optional sound. The non-display branch has no SD recording or daily graph panel.

Run web tests from this directory with: node --test tests/*.test.cjs

## Latest checkpoint

RS485/CAN activity indicators and browser-only Paw Pong (mouse, touch, keyboard; first to seven; optional paddle/wall/point beeps and synthesized Donut victory meow). The game makes no device requests.

Validation: 43 JavaScript tests and source generation for both local board entries passed. Earlier graph/traffic revisions had full successful builds; latest game, QR and timeout changes were checked through source generation, not a new full build here. Browser audio, phone QR scan, timeout/wake, long-run display stability and live-data graph behavior require device testing.
