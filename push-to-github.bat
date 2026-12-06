@echo off
if not exist .git ( git init -b main )
git remote remove origin 2>nul
git remote add origin https://github.com/ffpoke/phpvms7-AfterburnerDispatch.git
git add .
git commit -m "Release v4.18.2: Scenery Lookup UI Parity with Route Request Renderer"
git tag -f v4.18.2
git push -f -u origin main --tags
pause
