# Ledger — CBE & Telebirr transaction tracker

Tracks every CBE and Telebirr transaction and reports **money in, money out and
the net balance** for any day, week, month or custom range.

Three ways to record a transaction:

| Method | How |
| --- | --- |
| **Manual** | Fill in the form yourself. |
| **Paste SMS** | Paste the bank's SMS notification — the amount, name, date and reference are read out of it. |
| **Screenshot** | Drop in a screenshot of the notification or receipt. The text is read **on your device**, then parsed the same way. |

Nothing leaves your device for the screenshot path — OCR runs entirely in the
browser.

---

## Running it

```bash
php -S localhost:5502 -t .
```

Open <http://localhost:5502>.

There is no install step: the SQLite database is created automatically on first
use, including its schema.

---

## What gets tracked

| Field | Notes |
| --- | --- |
| **Name** | Who the transaction was with. |
| **Amount** | In ETB. |
| **Direction** | Money in or money out. |
| **Date** | Defaults to today. |
| **Transaction ID** | The bank's reference (`FT…`, trace ID, …). |
| **Channel** | CBE, Telebirr or Other. |
| **Category** | Optional tag. |
| **Notes** | Free text. |
| **Source** | Manual, OCR or SMS — shown as a badge in the table. |

The running balance is measured from an **opening balance** you set in
Settings, so it reflects your real balance rather than just this ledger's
totals.

---

## Reporting

The period bar switches between **Today**, **This Week**, **This Month**,
**All Time** and a **Custom** range. Weeks start on Monday, matching the
Ethiopian calendar week.

Each period shows:

- Money in, money out, net balance and the transaction count
- How each figure compares with the previous period
- A day-by-day breakdown with the running balance
- Totals split by channel
- The full transaction list, filterable by channel, direction and free text

**Export** writes the current view to CSV.

---

## SMS tracking

### Pasting by hand

Open **Add transaction → Paste SMS**, paste the notification, press **Read
it**. The parser recognises:

- Telebirr: *You have received / sent … Birr from / to …*
- CBE USSD: *CBE Birr: You have transferred … Ref: FT…*
- Card and bank alerts: *Purchase of ETB … at … Trace ID: …*
- Credits: *ETB … has been credited to your account …*
- Airtime and bill payments

Amounts quoted next to the word *balance* are ignored, so the balance is never
mistaken for the amount. Dates are read day-first (Ethiopian format) unless
the month is 13 or higher, which can only be a month.

### Automatic — from your phone

`api/sms.php` accepts a raw message and records it:

```bash
curl -X POST http://localhost:5502/api/sms.php \
     -H "Content-Type: text/plain" \
     --data-raw "You have received 500.00 Birr from Abel Tadesse. Transaction ID: FT23145XYZ"
```

Point a phone automation at it (Tasker, MacroDroid, Shortcuts, Termux, …) so
every incoming bank SMS is logged automatically. Set a secret first:

```bash
export LEDGER_SMS_TOKEN='a-long-random-string'
# then post to /api/sms.php?token=a-long-random-string
```

Messages that have already been recorded are recognised and ignored, so a
repeated automation run will not duplicate anything.

---

## Files

```
index.php            The app
assets/app.css       Styles
assets/app.js        Behaviour, including the OCR pipeline
lib/db.php           SQLite connection and schema
lib/parser.php       Text → transaction fields (shared by every entry path)
lib/periods.php      Reporting periods
lib/api.php          JSON helpers and validation
api/transactions.php List, create, update, delete
api/summary.php      Period totals, daily breakdown, channel split
api/parse.php        Parse text into fields (nothing is saved)
api/sms.php          SMS webhook — parse and record in one step
api/settings.php     Opening balance
seed-demo.php        Add or clear sample data
vendor/              Tesseract.js and the English language data
```

---

## Sample data

```bash
php seed-demo.php           # add 18 sample transactions
php seed-demo.php --clear   # remove them again
```

Sample rows are tagged with the category **Demo** so they are easy to spot.

---

## Notes

- **OCR assets** live in `vendor/` (about 19 MB) so the screenshot reader works
  offline and never depends on a CDN. Delete them and the rest of the app
  still runs — only the screenshot tab stops working.
- **The database** is `storage/ledger.sqlite` and is not tracked by git. Copy
  that file to back everything up.
- The parser reads a person's name from the text; it always shows you what it
  found and flags anything it could not read, so check the details before
  saving.
