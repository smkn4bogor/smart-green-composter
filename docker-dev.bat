@echo off
setlocal enabledelayedexpansion

REM ==============================================================
REM Wrapper Runner untuk Docker Local Dev -- Smart Green Composter
REM Otomatis membypass PowerShell ExecutionPolicy restriction
REM Contoh:
REM   docker-dev.bat start
REM   docker-dev.bat stop
REM   docker-dev.bat test
REM ==============================================================

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0docker-dev.ps1" %*
