from authlib.integrations.flask_client import OAuth
from flask import Flask, redirect, render_template, session, url_for

app = Flask(__name__)

# Necesario para guardar la sesión del usuario de forma segura
app.secret_key = "clave_secreta_villarrupta_super_segura"

# --- DATOS DE PRUEBA (DIRECTOS AQUÍ PARA QUE NO FALTEN) ---
cards_data = [
    {
        "id": "1",
        "number": "**** **** **** 1234",
        "type": "Visa",
        "balance": 1500.0,
    },
    {
        "id": "2",
        "number": "**** **** **** 5678",
        "type": "Mastercard",
        "balance": 3200.5,
    },
]

transactions_data = [
    {
        "id": "t1",
        "description": "Supermercado",
        "amount": -45.50,
        "date": "2026-06-01",
    },
    {
        "id": "t2",
        "description": "Nómina",
        "amount": 2100.00,
        "date": "2026-05-30",
    },
]

alerts_data = [
    {
        "id": "a1",
        "title": "Inicio de sesión sospechoso",
        "description": "Se ha detectado un acceso desde una IP desconocida.",
    }
]


# --- CONFIGURACIÓN DE KEYCLOAK ---
oauth = OAuth(app)
keycloak = oauth.register(
    name="keycloak",
    client_id="financiera",
    client_secret=(
        "XDVFnBtHrd5n81Q06B8YSdeI6n8dHyAmLGVGGj8drOCsZ2n4EULWQg15erjCaiRd1aXLTitFbdC0JEGj8sj17y"
    ),
    server_metadata_url=(
        "http://10.11.0.79:8081/realms/ldap/.well-known/openid-configuration"
    ),
    client_kwargs={"scope": "openid email profile"},
)

# --- RUTAS DE LOGIN Y LOGOUT ---


@app.route("/login")
def login():
  redirect_uri = url_for("callback", _external=True)
  return keycloak.authorize_redirect(redirect_uri)


@app.route("/callback")
def callback():
  token = keycloak.authorize_access_token()
  session["user"] = token.get("userinfo")
  return redirect(url_for("dashboard"))


@app.route("/logout")
def logout():
  session.clear()
  return redirect(url_for("dashboard"))


# --- RUTAS DE LA APP FINANCIERA (PROTEGIDAS) ---


@app.route("/")
def dashboard():
  if "user" not in session:
    return redirect(url_for("login"))
  return render_template("dashboard.html", user=session["user"])


@app.route("/cards")
def cards_page():
  if "user" not in session:
    return redirect(url_for("login"))
  return render_template("cards.html", cards=cards_data)


@app.route("/cards/<card_id>")
def card_detail(card_id):
  if "user" not in session:
    return redirect(url_for("login"))
  selected_card = next((c for c in cards_data if c["id"] == card_id), None)
  return render_template("card_detail.html", card=selected_card)


@app.route("/simulate")
def simulate():
  if "user" not in session:
    return redirect(url_for("login"))
  result = {"status": "APPROVED", "risk_score": 12, "risk_level": "LOW"}
  return render_template("simulate.html", result=result)


@app.route("/cards/new")
def create_card():
  if "user" not in session:
    return redirect(url_for("login"))
  return render_template("create_card.html")


@app.route("/transactions")
def transactions():
  if "user" not in session:
    return redirect(url_for("login"))
  return render_template("transactions.html", transactions=transactions_data)


@app.route("/transactions/<transaction_id>")
def transaction_detail(transaction_id):
  if "user" not in session:
    return redirect(url_for("login"))
  selected_transaction = next(
      (t for t in transactions_data if t["id"] == transaction_id), None
  )
  return render_template(
      "transaction_detail.html", transaction=selected_transaction
  )


@app.route("/alerts")
def alerts():
  if "user" not in session:
    return redirect(url_for("login"))
  return render_template("alerts.html", alerts=alerts_data)


@app.route("/alerts/<alert_id>")
def alert_detail(alert_id):
  if "user" not in session:
    return redirect(url_for("login"))
  selected_alert = next((a for a in alerts_data if a["id"] == alert_id), None)
  return render_template("alert_detail.html", alert=selected_alert)


if __name__ == "__main__":
  app.run(host="0.0.0.0", port=5000, debug=True)
