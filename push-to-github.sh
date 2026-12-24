#!/usr/bin/env bash
set -e
[ ! -d .git ] && git init -b main
git remote remove origin 2>/dev/null || true
git remote add origin https://github.com/ffpoke/phpvms7-AfterburnerDispatch.git
git add .
git commit -m "Release v5.0.0-beta.17.5: The Wingman Update Beta 3 Multiplayer, Shared Cockpit & Alliance Bridge"
git tag -f v5.0.0-beta.17.5
git push -f -u origin main --tags
