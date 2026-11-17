from flask import Flask, render_template
app = Flask(__name__)
@app.route('/')
def dashboard():
    return render_template('dashboard.html')
@app.route('/cards')
def cards():
    return render_template('cards.html')
@app.route('/transactions')
def transactions():
    return render_template('transactions.html')
@app.route('/alerts')
def alerts():
    return render_template('alerts.html')
if __name__ == '__main__':
    app.run(debug=True)
@app.route("/cards/new")
def create_card():
    return render_template("create_card.html")