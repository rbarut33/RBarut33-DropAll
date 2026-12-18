#!/usr/bin/env bash
set -Eeuo pipefail

TARGET_DIR="${1:-drupal-cms}"

if ! command -v php >/dev/null 2>&1; then
  echo "HATA: PHP bulunamadı. PHP 8.3 veya üzeri kurulu olmalıdır." >&2
  exit 1
fi

PHP_VERSION="$(php -r 'echo PHP_VERSION;')"
if ! php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);'; then
  echo "HATA: PHP 8.3 veya üzeri gerekli. Bulunan sürüm: ${PHP_VERSION}" >&2
  exit 1
fi

if ! command -v composer >/dev/null 2>&1; then
  echo "HATA: Composer bulunamadı. Önce Composer 2.9.8 veya üzerini kurun." >&2
  exit 1
fi

COMPOSER_VERSION="$(composer --version --no-ansi | awk '{print $3}')"
if ! php -r 'exit(version_compare($argv[1], "2.9.8", ">=") ? 0 : 1);' "$COMPOSER_VERSION"; then
  echo "HATA: Composer 2.9.8 veya üzeri gerekli. Bulunan sürüm: ${COMPOSER_VERSION}" >&2
  exit 1
fi

if [ -e "$TARGET_DIR" ]; then
  echo "HATA: '$TARGET_DIR' zaten mevcut. Hiçbir dosya değiştirilmedi." >&2
  exit 1
fi

echo "Drupal CMS 2.3.1 kurulumu başlatılıyor..."
composer create-project 'drupal/cms:2.3.1' "$TARGET_DIR" --no-interaction

echo
echo "Kurulum dosyaları hazır."
echo "Web belge kökü: $TARGET_DIR/web"
echo "Şimdi alan adınızı bu dizine yönlendirin ve tarayıcıdaki Drupal kurulum sihirbazını tamamlayın."
