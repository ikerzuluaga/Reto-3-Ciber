@echo off

REM Crear carpeta principal
mkdir app-financiera

REM Entrar en la carpeta
cd app-financiera

REM Crear carpetas
mkdir routes
mkdir services
mkdir templates
mkdir static
mkdir static\css
mkdir static\js

REM Crear archivos Python
type nul > app.py
type nul > routes\dashboard.py
type nul > routes\cards.py
type nul > routes\transactions.py
type nul > routes\alerts.py
type nul > services\mkd_service.py

REM Crear plantillas HTML
type nul > templates\dashboard.html
type nul > templates\cards.html
type nul > templates\transactions.html
type nul > templates\alerts.html

REM Crear requirements
echo flask > requirements.txt
echo requests>>requirements.txt
echo python-dotenv>>requirements.txt

echo.
echo ==========================================
echo Estructura creada correctamente
echo ==========================================
tree /f
pause