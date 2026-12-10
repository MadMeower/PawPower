# Tracer PV contactor control · 2026-11-24

## Upload these two files

- Upload server/public/tracer-control.php to the website's public HTML folder, alongside api.php.
- Upload server/private/tracer-control.php to the existing private PawPower directory, alongside backend.php and battery-settings.php.

These are two different files with the same name. Keep the private file outside the public HTML folder. Existing private configuration, Firebase credentials, app/device tokens and notifications do not change. The endpoint uses the existing Tracer device token for device reports and the existing app token for Android editing. Nothing privileged is added to browser code.

## Firmware and app

Live ESPHome files are updated in C:/Users/Mad/esphome. Build/install PawPower-Tracer.yaml and refresh its webpage; footer v2026.11.24.4. The Display/shunt firmware does not need updating.

Android version 1.1.19 (22) adds **menu → Tracer charging**. The built APK is app/build/outputs/apk/debug/app-debug.apk.

## Operation

Control starts **Disabled** and leaves the relay unchanged until configured. Choose:
- Manual PV connected / disconnected.
- Automatic battery voltage, using Tracer's local battery voltage.
- Automatic Wonvon shunt SOC, using authenticated shunt history through the server.

Set stop and resume levels; voltage requires at least 0.5 V separation, SOC at least 1%. Match **Relay On connects PV** to the contactor wiring. These are external PV contactor requests through the LOAD relay, not the earlier unsupported charger coil or temperature workaround. Relay readback confirms controller state, not electrical isolation.

At or above the stop limit the relay requests PV disconnected. At or below resume it requests connected; inside the band it holds state. Automatic reconnection waits at least sixty seconds after an observed change to disconnected. Manual On/Off selects a persistent manual mode and replaces automatic control until you select an automatic mode again. Disabling control leaves the current relay state unchanged.

Voltage control runs without Internet or the Android app. SOC comes only from the Wonvon shunt, never Tracer's estimated SOC. As requested, stale/missing SOC holds the last relay state with no voltage fallback. Server samples older than ninety seconds are unavailable; the ESP continues aging a received sample and does not reset its age on repeated reads. Loss of local voltage likewise holds the last relay state in voltage mode. Startup reads the current controller state before acting.

Settings are validated and saved to ESP NVS. Poll - no dongle is required; listener mode sends no commands. The controller's own charge-voltage and other protections remain independent. No generator relay, temperature limit or battery protection register is changed.

Relay transport reads 0x903D and coil 0x0002, selects manual mode if necessary with a single-register function-16 write, then uses function 05 on coil 0x0002 and function 01 readback. Unconfirmed commands retry after thirty seconds; an acknowledged write alone is never completion. Normal monitoring continues between attempts.

The website edits the ESP directly and works offline for voltage/manual modes. Android queues boot/revision-bound authenticated server requests; only the device's saved readback acknowledges completion. Requests expire after two minutes and cannot overwrite another pending edit. Remote settings/status can take about a minute to synchronize. No rapid relay cycling, automatic changes on first report, or phone background polling is required.

## Verification

Android debug build and 45 unit tests pass. Seventy-three webpage checks pass, including local save/readback, validation, collapsed/hidden polling, draft retention and manual commands. PHP 8.4 fixtures verify authentication, device/app separation, conflicts, acknowledgement, reboot/expiry, and fresh/stale SOC. ESP32-S3 compiler-evaluated checks cover voltage/SOC hysteresis, stale hold, manual modes, polarity, minimum Off hold, persistence failure, exact relay wire commands, echoes, errors and shared-bus behavior. ESPHome source generation and generated control/preference/uploader header compilation pass.

No live relay commands were sent during development. Full ESPHome build/install remains with Device Builder.
