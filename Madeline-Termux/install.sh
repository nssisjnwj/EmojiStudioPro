#!/data/data/com.termux/files/usr/bin/bash
set -euo pipefail

echo "== Termux / PHP environment setup =="

if ! command -v pkg >/dev/null 2>&1; then
  echo "This script must be run inside Termux on Android."
  exit 1
fi

pkg update -y
pkg install -y php composer git

php -v
composer --version

cd "$(dirname "$0")"

if [ ! -f composer.json ]; then
  cat > composer.json <<'JSON'
{
  "name": "local/madeline-termux-checker",
  "description": "Local Termux environment checker for MadelineProto",
  "type": "project",
  "require": {
    "danog/madelineproto": "^8"
  },
  "config": {
    "sort-packages": true,
    "allow-plugins": {
      "php-http/discovery": true
    }
  }
}
JSON
fi

composer install --no-interaction --prefer-dist

mkdir -p session
touch session/.gitkeep

echo
echo "Installation completed."
echo "Run: php checker.php"
