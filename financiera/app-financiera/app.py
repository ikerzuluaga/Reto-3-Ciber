from flask import Flask, render_template
from data.demo_data import cards as cards_data
from data.demo_data import transactions as transactions_data
from data.demo_data import alerts as alerts_data

app = Flask(__name__)


@app.route('/')
def dashboard():
    return render_template('dashboard.html')


@app.route("/cards")
def cards_page():

    return render_template(
        "cards.html",
        cards=cards_data
    )

@app.route("/cards/<card_id>")
def card_detail(card_id):

    selected_card = None

    for card in cards_data:

        if card["id"] == card_id:
            selected_card = card
            break

    return render_template(
        "card_detail.html",
        card=selected_card
    )

@app.route("/simulate")
def simulate():

    result = {
        "status": "APPROVED",
        "risk_score": 12,
        "risk_level": "LOW"
    }

    return render_template(
        "simulate.html",
        result=result
    )

@app.route("/cards/new")
def create_card():
    return render_template("create_card.html")


@app.route("/transactions")
def transactions():

    return render_template(
        "transactions.html",
        transactions=transactions_data
    )

@app.route("/transactions/<transaction_id>")
def transaction_detail(transaction_id):

    selected_transaction = None

    for transaction in transactions_data:

        if transaction["id"] == transaction_id:
            selected_transaction = transaction
            break

    return render_template(
        "transaction_detail.html",
        transaction=selected_transaction
    )

@app.route("/alerts")
def alerts():

    return render_template(
        "alerts.html",
        alerts=alerts_data
    )

@app.route("/alerts/<alert_id>")
def alert_detail(alert_id):

    selected_alert = None

    for alert in alerts_data:

        if alert["id"] == alert_id:
            selected_alert = alert
            break

    return render_template(
        "alert_detail.html",
        alert=selected_alert
    )


if __name__ == '__main__':
    app.run(debug=True)