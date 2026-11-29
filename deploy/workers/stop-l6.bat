@echo off
REM ====================================================================
REM  YTautomation L6 - arret propre du worker et du scheduler
REM  (les taches Windows se relancent seules : desactivez-les d'abord si
REM  vous voulez un arret long, voir docs/QUEUE_OPERATIONS.md)
REM ====================================================================
cd /d "%~dp0\..\.."

echo Arret propre demande...
type nul > storage\framework\l6-worker.stop
type nul > storage\framework\l6-scheduler.stop

REM Arret force de toute boucle queue:work residuelle (fenetre ~1 min)
taskkill /F /FI "WINDOWTITLE eq l6-worker*" >nul 2>nul

echo Les processes L6 s'arretent a la fin du cycle en cours.
echo Pour desactiver les taches :
echo   Unregister-ScheduledTask -TaskName "YTautomation-L6-Worker"
echo   Unregister-ScheduledTask -TaskName "YTautomation-L6-Scheduler"
