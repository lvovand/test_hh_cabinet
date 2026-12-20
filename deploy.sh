#!/usr/bin/env bash
# Выкладка на хостинг (FastPanel, PHP 8.3, MySQL). Повторяемая: только добавляет и перезаписывает файлы.
#
#   DEPLOY_TARGET=user@host ./deploy.sh
#
# Необязательно: DEPLOY_SSH_SOCKET=/tmp/ssh-sock — использовать открытое мастер-соединение ssh.
# Первичная настройка сервера (один раз) описана в README, раздел «Публикация».
set -euo pipefail

TARGET="${DEPLOY_TARGET:?Укажите DEPLOY_TARGET=user@host}"
APP_DIR="${DEPLOY_APP_DIR:-app}"
SSH=(ssh)
[[ -n "${DEPLOY_SSH_SOCKET:-}" ]] && SSH=(ssh -S "$DEPLOY_SSH_SOCKET")
ROOT="$(cd "$(dirname "$0")" && pwd)"

echo "==> Тесты"
(cd "$ROOT/backend" && ./vendor/bin/pest --compact)
(cd "$ROOT/frontend" && npm run test --silent)

echo "==> Сборка фронтенда → backend/public/app"
(cd "$ROOT/frontend" && npm run build --silent)

echo "==> Копирование кода на сервер"
rsync -az -e "${SSH[*]}" \
  --exclude '.env' --exclude 'vendor/' --exclude 'node_modules/' \
  --exclude 'storage/logs/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/views/*' \
  --exclude 'storage/app/invoices/*' --exclude 'storage/app/mpdf-tmp/*' \
  --exclude 'bootstrap/cache/*.php' --exclude 'database/*.sqlite' --exclude 'tests/' \
  "$ROOT/backend/" "$TARGET:$APP_DIR/backend/"

echo "==> Зависимости, миграции, кэши"
"${SSH[@]}" "$TARGET" bash -se <<REMOTE
set -euo pipefail
cd "$APP_DIR/backend"
php ~/bin/composer install --no-dev --optimize-autoloader --no-interaction --no-progress --ignore-platform-req=ext-intl
php artisan migrate --force
php artisan optimize:clear >/dev/null
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:optimize >/dev/null || true
REMOTE

echo "==> Готово"
