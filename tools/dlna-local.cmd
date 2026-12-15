@echo off
rem Inicia o agente DLNA local (Transmitir para TV) em http://127.0.0.1:3210
setlocal
node "%~dp0dlna-agent.js"
if errorlevel 1 pause
