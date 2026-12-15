@echo off
rem Inicia a API DiceBear local (avatares CC0) em http://127.0.0.1:3100
setlocal
cd /d "%~dp0dicebear-api"
if not exist dist\server.js (
  echo API DiceBear nao compilada. Rode dentro de tools\dicebear-api: npm ci ^&^& npm run build
  exit /b 1
)
set HOST=127.0.0.1
set PORT=3100
node ./dist/server.js
