#!/data/data/com.termux/files/usr/bin/bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
TOOL_DIR="$ROOT/Madeline-Termux"

if ! command -v pkg >/dev/null 2>&1; then
  echo "This launcher must be run inside Termux on Android."
  exit 1
fi

if [ ! -d "$TOOL_DIR" ]; then
  echo "Madeline-Termux folder was not found in the repository root."
  exit 1
fi

cd "$TOOL_DIR"
chmod +x install.sh
./install.sh

echo
echo "Opening the local session manager..."
php manager.php

echo
echo "When login is complete, create an encrypted backup with:"
echo "  cd "$TOOL_DIR" && termux-setup-storage && php transfer.php"
echo "Never upload a raw session or an unencrypted backup to GitHub."
