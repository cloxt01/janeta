# JANETA Cacti Integration

Read-only integration for legacy Cacti 0.8.8h. JANETA reads device metadata from the Cacti MySQL database and stores a local copy for dashboard/API use. It does not write to Cacti, modify poller settings, or access SNMP directly.

## Configuration

Create a dedicated MySQL account on the Cacti server with SELECT-only access to the Cacti database. Configure these values in JANETA's environment:

```dotenv
CACTI_ENABLED=true
CACTI_SYNC_ENABLED=false
CACTI_DB_CONNECTION=mysql
CACTI_DB_HOST=10.0.0.10
CACTI_DB_PORT=3306
CACTI_DB_DATABASE=cacti
CACTI_DB_USERNAME=janeta_cacti_ro
CACTI_DB_PASSWORD=
CACTI_SYNC_LIMIT=500

# Reserved for the RRDTool reader; credentials must be read-only.
CACTI_SSH_HOST=10.0.0.10
CACTI_SSH_PORT=22
CACTI_SSH_USERNAME=janeta_rrd_ro
CACTI_SSH_PASSWORD=
CACTI_RRD_BASE_PATH=/var/lib/cacti/rra
CACTI_RRDTOOL_BIN=/usr/bin/rrdtool
CACTI_SSH_TIMEOUT=10
```

## Deploy

1. Run `php artisan migrate --force`.
2. Run `php artisan db:seed --class=AccessControlSeeder --force` to register `cacti.view`.
3. Grant the permission to the intended roles in Access Control.
4. Keep `CACTI_SYNC_ENABLED=false` until the Cacti schema and RRD data-source names have been checked.
5. Test metadata discovery with `php artisan janeta:cacti-sync --discover`.
6. When verified, enable the scheduler with `CACTI_SYNC_ENABLED=true`; it runs once per minute.

## Current scope

- Device metadata discovery from Cacti `host`.
- Local device inventory, sync run history, read-only dashboard, and JSON endpoints.
- Interface and traffic tables are prepared, but interface/RRD sampling is deliberately not enabled until the actual 0.8.8h schema, interface data-template mapping, RRD paths, DS names, and sample output are verified. This avoids silently recording incorrect inbound/outbound values.

## Endpoints

- `GET /dashboard/cacti`
- `GET /dashboard/cacti/devices`
- `GET /dashboard/cacti/devices/{id}/interfaces`
- `GET /dashboard/cacti/interfaces/{id}/traffic`
- `GET /dashboard/cacti/sync/status`

All routes require authentication and `cacti.view`.
