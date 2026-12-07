#!/usr/bin/env bash
set -e
[ ! -d .git ] && git init -b main
git remote remove origin 2>/dev/null || true
git remote add origin https://github.com/ffpoke/phpvms7-AfterburnerDispatch.git
git add .
git commit -m "Release v4.18.4: PHP 8.3.37+ Enforcement, Signed Drop-Folder Updater & ABPKG3 Bridge"
git tag -f v4.18.4
git push -f -u origin main --tags
