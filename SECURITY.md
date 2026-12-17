# Security policy

The current source version is **1.0.1**. This maintenance update sanitizes report nonces before verification and uses the WordPress uploads base for its default advisory-lock directory. Recorded checks qualify only their stated environments and scenarios. Use the approved installation package for the version being reported.

## Reporting status

An active Private Vulnerability Reporting channel has not been verified for this update. No active reporting endpoint, security email address or response SLA is advertised. Reporting instructions will be added after the route is configured and verified.

Do not disclose exploit details in public issues or attach credentials, real customer data, order exports, raw attribution URLs or production logs. A safe initial report should identify the affected version and code path and describe a minimal synthetic reproduction, without sensitive data.

## Boundaries

- Reports and exports require capabilities and nonces; a nonce alone is not authorization.
- Detailed diagnostics additionally require administrative privileges, debug configuration and an explicit diagnostics request.
- Existing order/attribution labels are untrusted input; escaping and CSV injection protection do not anonymize them.
- Reports use bounded synchronous requests and a local advisory lock in the dedicated uploads-base subdirectory by default. No background analytics service, visitor tracking or external telemetry is introduced.
- Deactivation/deletion is not a mechanism for erasing WooCommerce orders, downloaded exports or browser preferences.

Automated checks and targeted tests do not constitute a penetration-test certificate, full accessibility certification or a guarantee that all hosting configurations are supported.
