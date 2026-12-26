@echo off
title Test data
cd /d "%~dp0"
set "PY=python"
where python >nul 2>nul || set "PY=py"
if not exist "local\dashboard.env" (
  echo Start the dashboard first, with "1 Start Dashboard.bat".
  pause
  exit /b 1
)
%PY% edge\demo.py --local
pause
