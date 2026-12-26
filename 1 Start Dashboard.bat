@echo off
title Kigali Junction Monitor
cd /d "%~dp0"
set "PY=python"
where python >nul 2>nul || set "PY=py"
%PY% run_local.py --open
echo.
echo The dashboard has stopped. If there is an error above, take a picture of it.
pause
