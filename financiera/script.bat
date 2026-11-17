@echo off

echo ==========================================
echo CREANDO APP FINANCIERA DEE-AED
echo ==========================================

mkdir app-financiera
cd app-financiera

mkdir routes
mkdir services
mkdir templates
mkdir static
mkdir static\css
mkdir static\js
mkdir data

REM =====================
REM PYTHON
REM =====================

(
echo from flask import Flask, render_template
echo.
echo app = Flask(__name__)
echo.
echo @app.route("/")
echo def dashboard():
echo     return render_template("dashboard.html")
echo.
echo @app.route("/cards")
echo def cards():
echo     return render_template("cards.html")
echo.
echo @app.route("/transactions")
echo def transactions():
echo     return render_template("transactions.html")
echo.
echo @app.route("/alerts")
echo def alerts():
echo     return render_template("alerts.html")
echo.
echo if __name__ == "__main__":
echo     app.run(debug=True)
) > app.py

(
echo MKD_BASE_URL = ""
echo CLIENT_ID = ""
echo CLIENT_SECRET = ""
echo.
echo KEYCLOAK_URL = ""
echo KEYCLOAK_REALM = ""
echo KEYCLOAK_CLIENT_ID = ""
) > config.py

(
echo def get_group_info():
echo     pass
echo.
echo def get_cards():
echo     pass
echo.
echo def get_transactions():
echo     pass
echo.
echo def get_alerts():
echo     pass
) > services\mkd_service.py

(
echo def get_user():
echo     pass
) > services\auth_service.py

(
echo cards = [
echo     {
echo         "masked_pan":"****1234",
echo         "status":"ACTIVE",
echo         "credit_limit":5000,
echo         "available_limit":4200
echo     }
echo ]
) > data\demo_data.py

(
echo flask
echo requests
echo python-dotenv
) > requirements.txt

REM =====================
REM CSS
REM =====================

(
echo body{
echo     background-color:#f5f6fa;
echo }
) > static\css\style.css

echo // DEE-AED > static\js\app.js

REM =====================
REM BASE.HTML
REM =====================

(
echo ^<!DOCTYPE html^>
echo ^<html lang="es"^>
echo ^<head^>
echo     ^<meta charset="UTF-8"^>
echo     ^<title^>DEE-AED Finance^</title^>
echo     ^<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"^>
echo ^</head^>
echo ^<body^>
echo.
echo ^<nav class="navbar navbar-dark bg-dark"^>
echo     ^<div class="container-fluid"^>
echo         ^<span class="navbar-brand"^>
echo             DEE-AED Finance Portal
echo         ^</span^>
echo     ^</div^>
echo ^</nav^>
echo.
echo ^<div class="container mt-4"^>
echo.
echo ^<div class="row"^>
echo.
echo ^<div class="col-md-3"^>
echo.
echo ^<div class="list-group"^>
echo.
echo ^<a href="/" class="list-group-item list-group-item-action"^>Dashboard^</a^>
echo ^<a href="/cards" class="list-group-item list-group-item-action"^>Tarjetas^</a^>
echo ^<a href="/transactions" class="list-group-item list-group-item-action"^>Transacciones^</a^>
echo ^<a href="/alerts" class="list-group-item list-group-item-action"^>Alertas^</a^>
echo.
echo ^</div^>
echo.
echo ^</div^>
echo.
echo ^<div class="col-md-9"^>
echo.
echo {%% block content %%}
echo {%% endblock %%}
echo.
echo ^</div^>
echo.
echo ^</div^>
echo.
echo ^</div^>
echo.
echo ^</body^>
echo ^</html^>
) > templates\base.html

REM =====================
REM DASHBOARD
REM =====================

(
echo {%% extends "base.html" %%}
echo.
echo {%% block content %%}
echo.
echo ^<h2 class="mb-4"^>Dashboard Financiero^</h2^>
echo.
echo ^<div class="row"^>
echo.
echo ^<div class="col-md-4"^>
echo ^<div class="card text-bg-primary mb-3"^>
echo ^<div class="card-body"^>
echo ^<h5^>Tarjetas activas^</h5^>
echo ^<h2^>12^</h2^>
echo ^</div^>
echo ^</div^>
echo ^</div^>
echo.
echo ^<div class="col-md-4"^>
echo ^<div class="card text-bg-success mb-3"^>
echo ^<div class="card-body"^>
echo ^<h5^>Transacciones^</h5^>
echo ^<h2^>47^</h2^>
echo ^</div^>
echo ^</div^>
echo ^</div^>
echo.
echo ^<div class="col-md-4"^>
echo ^<div class="card text-bg-danger mb-3"^>
echo ^<div class="card-body"^>
echo ^<h5^>Alertas^</h5^>
echo ^<h2^>3^</h2^>
echo ^</div^>
echo ^</div^>
echo ^</div^>
echo.
echo ^</div^>
echo.
echo {%% endblock %%}
) > templates\dashboard.html

REM =====================
REM CARDS
REM =====================

(
echo {%% extends "base.html" %%}
echo.
echo {%% block content %%}
echo.
echo ^<h2^>Tarjetas^</h2^>
echo.
echo ^<table class="table table-striped"^>
echo.
echo ^<thead^>
echo ^<tr^>
echo ^<th^>PAN^</th^>
echo ^<th^>Estado^</th^>
echo ^<th^>Limite^</th^>
echo ^<th^>Disponible^</th^>
echo ^</tr^>
echo ^</thead^>
echo.
echo ^<tbody^>
echo ^<tr^>
echo ^<td^>****1234^</td^>
echo ^<td^>ACTIVE^</td^>
echo ^<td^>5000€^</td^>
echo ^<td^>4200€^</td^>
echo ^</tr^>
echo ^</tbody^>
echo.
echo ^</table^>
echo.
echo {%% endblock %%}
) > templates\cards.html

REM =====================
REM TRANSACTIONS
REM =====================

(
echo {%% extends "base.html" %%}
echo.
echo {%% block content %%}
echo.
echo ^<h2^>Transacciones^</h2^>
echo ^<p^>Pagina en construccion.^</p^>
echo.
echo {%% endblock %%}
) > templates\transactions.html

REM =====================
REM ALERTS
REM =====================

(
echo {%% extends "base.html" %%}
echo.
echo {%% block content %%}
echo.
echo ^<h2^>Alertas^</h2^>
echo ^<p^>Pagina en construccion.^</p^>
echo.
echo {%% endblock %%}
) > templates\alerts.html

type nul > templates\card_detail.html
type nul > templates\create_card.html
type nul > templates\transaction_detail.html
type nul > templates\alert_detail.html

echo.
echo ==========================================
echo ESTRUCTURA CREADA CORRECTAMENTE
echo ==========================================
echo.
tree /f

pause
