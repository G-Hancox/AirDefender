#!/bin/bash
# FPP command "Air Defender: Emergency Close". fppd runs this as root;
# emergency.json is shared with the dashboard, which runs as fpp, so run as fpp.
CLI="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)/scripts/airdefender_test_cli.php"
FPPUSER="${FPPUSER:-fpp}"
if [ "$(id -u)" = "0" ] && id "${FPPUSER}" >/dev/null 2>&1; then
    command -v runuser >/dev/null 2>&1 && exec runuser -u "${FPPUSER}" -- php "${CLI}" emergency "${1:-On}"
    exec sudo -u "${FPPUSER}" php "${CLI}" emergency "${1:-On}"
fi
exec php "${CLI}" emergency "${1:-On}"
