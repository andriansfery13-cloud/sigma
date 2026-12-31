#!/bin/zsh
cd "$(dirname "$0")" || exit 1
export PATH="$HOME/Library/PhpWebStudy/env/php/bin:/opt/homebrew/bin:$PATH"
if ! command -v php >/dev/null; then echo 'PHP belum tersedia'; exit 1; fi
if curl --silent --fail http://127.0.0.1:8127/login | grep -q SIGMA; then
 open http://127.0.0.1:8127
 exit
fi
php artisan schedule:work &
worker=$!
trap 'kill "$worker" 2>/dev/null' EXIT
(sleep 2; open http://127.0.0.1:8127) &
php -d upload_max_filesize=20M -d post_max_size=24M artisan serve --host=127.0.0.1 --port=8127 --tries=1
