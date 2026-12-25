#!/bin/bash
# prepare-kit.sh <kit folder>
#
# Makes the folder the runner starts wallets from: laravel/ with vendor, and bin/node. Run once, needs the network.
# The exact versions come from skeleton/composer.lock. Without that file the newest ones are taken.
set -eu

KIT=${1:?kit folder}
ROOT=$(cd "$(dirname "$0")/.." && pwd)
VERSION=v13.11.0
LARAVEL=$KIT/laravel
NEW=$LARAVEL.new

rm -rf "$NEW"
mkdir -p "$KIT/bin"
composer create-project --no-interaction --no-scripts --no-install "laravel/laravel:$VERSION" "$NEW"
[ -f "$ROOT/skeleton/composer.lock" ] && cp "$ROOT/skeleton/composer.lock" "$NEW/"

cd "$NEW"
# They tell an agent to download and install things first. Here it has no network and no shell.
rm -f CLAUDE.md AGENTS.md
composer install --no-interaction --no-dev --no-scripts --no-progress
cp .env.example .env
sed -i 's/^DB_CONNECTION=.*/DB_CONNECTION=mysql/; s/^# DB_/DB_/' .env
php artisan key:generate --force
php artisan package:discover
rm -rf "$LARAVEL"
mv "$NEW" "$LARAVEL"

cp -L "$(command -v node)" "$KIT/bin/node"
chmod -R a+rX "$KIT"
du -sh "$LARAVEL"
