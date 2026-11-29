@echo off
REM ====================================================================
REM  YTautomation L6 - installation initiale (Windows / XAMPP)
REM  Emplacement attendu : D:\YTautomation\laravel-6-analytics-intelligence
REM  Aucune operation destructive : uniquement composer install,
REM  key:generate et la migration securisee l6:migrate (tables l6_*).
REM ====================================================================
setlocal enabledelayedexpansion
cd /d "%~dp0\.."

echo === [L6] Verification de l'environnement ===
where php >nul 2>nul || (echo PHP introuvable dans PATH. Ajoutez le PHP de XAMPP. & exit /b 1)
php -v | findstr /C:"PHP 8" >nul || echo ATTENTION : PHP 8.2+ recommande (Laravel 12).

echo === [L6] Verification du dossier ===
if not exist ".env" (
    copy .env.example .env
    echo .env cree depuis .env.example : renseignez les acces DB + credentials OAuth.
)

echo === [L6] Dependances Composer ===
where composer >nul 2>nul || (echo Composer introuvable : https://getcomposer.org & exit /b 1)
call composer install --no-interaction --prefer-dist || exit /b 1

echo === [L6] Cle d'application ===
php artisan key:generate --ansi --force

echo === [L6] Diagnostic avant migration ===
php artisan l6:doctor || echo Corrigez les problemes signales avant de continuer.

echo === [L6] Migration SECURISEE (uniquement les tables l6_*) ===
php artisan l6:migrate

echo === [L6] Utilisateur du dashboard ===
set /p L6_EMAIL="Email de l'operateur L6 : "
set /p L6_PASS="Mot de passe (vide = genere) : "
if "%L6_PASS%"=="" (
    php artisan l6:admin:user --email="%L6_EMAIL%"
) else (
    php artisan l6:admin:user --email="%L6_EMAIL%" --password="%L6_PASS%"
)

echo.
echo === [L6] Installation terminee ===
echo Prochaines etapes :
echo  1. Enregistrer les URIs OAuth (docs\OAUTH_SETUP.md)
echo  2. Integrer deploy\apache\httpd-l6.conf dans httpd-vhosts.conf + relancer Apache
echo  3. Installer les taches Windows : deploy\workers\install-l6-tasks.ps1
echo  4. Ouvrir http://l6.ytauto.local/ et connecter les comptes sociaux
endlocal
