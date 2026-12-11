@echo off
setlocal
title Hospital System - Hostinger Deploy

cd /d "%~dp0"

:menu
cls
echo ========================================================
echo        Hospital System - Hostinger Auto Deploy
echo ========================================================
echo.
echo Working directory: %CD%
echo.
echo Select Deployment Mode:
echo --------------------------------------------------------
echo  [1] Quick Code Deploy (Pull Code + Cache Clear ONLY - NO DB Touch)
echo  [2] Normal Deploy (Pull Code + Migrations + Cache Clear)
echo  [3] Deploy + CLEAN 98 Operational Tables on Server
echo  [4] Clean 98 Operational Tables ONLY on Server
echo  [5] Exit
echo --------------------------------------------------------
echo.

set "userchoice="
set /p userchoice="Enter choice [1, 2, 3, 4, 5] (Default is 1, Q to quit): "

if "%userchoice%"=="" set userchoice=1
if /i "%userchoice%"=="5" goto exit_script
if /i "%userchoice%"=="q" goto exit_script
if "%userchoice%"=="4" goto clean_only
if "%userchoice%"=="3" goto deploy_with_clean
if "%userchoice%"=="2" goto normal_deploy
if "%userchoice%"=="1" goto code_only_deploy

echo.
echo [!] Invalid choice, returning to menu...
timeout /t 2 >nul
goto menu

:code_only_deploy
echo.
echo [1/2] Staging and pushing local changes to GitHub main...
git add .
git diff-index --quiet HEAD || git commit -m "chore(deploy): auto-commit before hostinger code-only deploy"
git pull --rebase origin main
git push origin main
echo.
echo [2/2] Connecting to Hostinger via SSH (Code Only - NO DB TOUCH)...
echo Please enter your SSH password if prompted:
echo --------------------------------------------------------
ssh -p 65002 -t u175868711@92.113.18.46 "cd domains/hinpa.icu/public_html/hearmz && echo '=== [1/4] Resetting to GitHub Main ===' && git stash --include-untracked && git fetch origin main && git reset --hard origin/main && echo '=== [2/4] Ensuring Storage Permissions ===' && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs && chmod -R 775 storage bootstrap/cache && echo '=== [3/4] Resetting Permissions Cache ===' && php artisan permission:cache-reset && echo '=== [4/4] Rebuilding Safe Cache ===' && php artisan optimize:clear && php artisan config:cache && php artisan view:cache && echo '=============================================' && echo 'Code-Only Deployment completed successfully! (DB UNTOUCHED)' && echo '============================================='"
goto finish_task

:normal_deploy
echo.
echo [1/2] Staging and pushing local changes to GitHub main...
git add .
git diff-index --quiet HEAD || git commit -m "chore(deploy): auto-commit before hostinger deploy"
git pull --rebase origin main
git push origin main
echo.
echo [2/2] Connecting to Hostinger via SSH (Normal Deploy)...
echo Please enter your SSH password if prompted:
echo --------------------------------------------------------
ssh -p 65002 -t u175868711@92.113.18.46 "cd domains/hinpa.icu/public_html/hearmz && echo '=== [1/8] Resetting to GitHub Main ===' && git stash --include-untracked && git fetch origin main && git reset --hard origin/main && echo '=== [2/8] Ensuring Storage Permissions ===' && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs && chmod -R 775 storage bootstrap/cache && echo '=== [3/8] Running Migrations ===' && php artisan migrate --force && echo '=== [4/8] Seeding Official Medicines ===' && php artisan db:seed --class=OfficialMedicinesSeeder --force && echo '=== [5/8] Seeding Radiology Types ===' && php artisan db:seed --class=RadiologyTypesSeeder --force && echo '=== [6/8] Resetting Permissions Cache ===' && php artisan permission:cache-reset && echo '=== [7/8] Setting Telegram Webhook ===' && php artisan telegram:set-webhook https://hinpa.icu/hearmz/telegram/webhook && echo '=== [8/8] Rebuilding Safe Cache ===' && php artisan optimize:clear && php artisan config:cache && php artisan view:cache && echo '=============================================' && echo 'Deployment completed successfully!' && echo '============================================='"
goto finish_task

:deploy_with_clean
echo.
echo [1/2] Staging and pushing local changes to GitHub main...
git add .
git diff-index --quiet HEAD || git commit -m "chore(deploy): auto-commit before hostinger deploy with clean"
git pull --rebase origin main
git push origin main
echo.
echo [2/2] Connecting to Hostinger via SSH (Deploy + Clean Operational Tables)...
echo Please enter your SSH password if prompted:
echo --------------------------------------------------------
ssh -p 65002 -t u175868711@92.113.18.46 "cd domains/hinpa.icu/public_html/hearmz && echo '=== [1/9] Resetting to GitHub Main ===' && git stash --include-untracked && git fetch origin main && git reset --hard origin/main && echo '=== [2/9] Ensuring Storage Permissions ===' && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs && chmod -R 775 storage bootstrap/cache && echo '=== [3/9] Running Migrations ===' && php artisan migrate --force && echo '=== [4/9] Safely Cleaning 98 Operational Tables ===' && php artisan db:clean-operational-data --force && echo '=== [5/9] Seeding Official Medicines ===' && php artisan db:seed --class=OfficialMedicinesSeeder --force && echo '=== [6/9] Seeding Radiology Types ===' && php artisan db:seed --class=RadiologyTypesSeeder --force && echo '=== [7/9] Resetting Permissions Cache ===' && php artisan permission:cache-reset && echo '=== [8/9] Setting Telegram Webhook ===' && php artisan telegram:set-webhook https://hinpa.icu/hearmz/telegram/webhook && echo '=== [9/9] Rebuilding Safe Cache ===' && php artisan optimize:clear && php artisan config:cache && php artisan view:cache && echo '=============================================' && echo 'Deployment with Operational Clean completed successfully!' && echo '============================================='"
goto finish_task

:clean_only
echo.
echo Connecting to Hostinger via SSH (Clean Operational Tables Only)...
echo Please enter your SSH password if prompted:
echo --------------------------------------------------------
ssh -p 65002 -t u175868711@92.113.18.46 "cd domains/hinpa.icu/public_html/hearmz && echo '=== [1/5] Pulling Latest Code from GitHub Main ===' && git stash --include-untracked && git fetch origin main && git reset --hard origin/main && echo '=== [2/5] Ensuring Storage Permissions ===' && mkdir -p storage/framework/sessions storage/framework/views storage/framework/cache/data storage/logs && chmod -R 775 storage bootstrap/cache && echo '=== [3/5] Safely Cleaning 98 Operational Tables ===' && php artisan db:clean-operational-data --force && echo '=== [4/5] Resetting Permissions Cache ===' && php artisan permission:cache-reset && echo '=== [5/5] Rebuilding Safe Cache ===' && php artisan optimize:clear && php artisan config:cache && php artisan view:cache && echo '=============================================' && echo 'Operational Clean completed successfully!' && echo '============================================='"
goto finish_task

:finish_task
echo.
echo ========================================================
echo Task finished.
echo ========================================================
echo.
echo Press any key to return to Main Menu...
pause >nul
goto menu

:exit_script
echo.
echo Goodbye!
timeout /t 1 >nul
exit /b 0
