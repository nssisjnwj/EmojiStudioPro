#!/data/data/com.termux/files/usr/bin/bash
set -euo pipefail
cd "$(dirname "$0")"

if [ ! -f vendor/autoload.php ]; then
  echo "Dependencies not found. Run ./install.sh first."
  exit 1
fi

php login.php
