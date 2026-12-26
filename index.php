<?php
/**
 * Ledger — application shell.
 */

require_once __DIR__ . '/lib/db.php';

$openingBalance = (float) ledger_setting('opening_balance', '0');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f172a">
    <meta name="description" content="Track CBE and Telebirr transactions by day, week and month.">

    <title>Ledger — CBE & Telebirr Transaction Tracker</title>

    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='22' fill='%230f172a'/><path d='M28 22h44v12H40v10h28v12H40v12h32v12H28z' fill='%2338bdf8'/></svg>">

    <link rel="stylesheet" href="assets/app.css">
</head>
<body>

<header class="topbar">
    <div class="topbar-inner">

        <div class="brand">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false"><path d="M4 4h16v4H8v4h10v4H8v4h12v4H4z"/></svg>
            </span>
            <span class="brand-text">
                <strong>Ledger</strong>
                <small>CBE &amp; Telebirr tracker</small>
            </span>
        </div>

        <div class="topbar-balance">
            <span class="topbar-balance-label">Current balance</span>
            <span class="topbar-balance-value" id="currentBalance">ETB 0.00</span>
        </div>

        <div class="topbar-actions">
            <button class="btn btn-ghost" id="settingsBtn" type="button">Settings</button>
            <button class="btn btn-primary" id="openAddBtn" type="button">
                <svg class="btn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg>
                Add transaction
            </button>
        </div>

    </div>
</header>

<main class="shell">

    <!-- Period switcher -->
    <section class="period-bar">
        <div class="period-tabs" role="tablist" aria-label="Reporting period">
            <button class="period-tab" role="tab" data-period="day">Today</button>
            <button class="period-tab is-active" role="tab" data-period="week">This Week</button>
            <button class="period-tab" role="tab" data-period="month">This Month</button>
            <button class="period-tab" role="tab" data-period="all">All Time</button>
            <button class="period-tab" role="tab" data-period="custom">Custom</button>
        </div>

        <div class="period-custom" id="customRange" hidden>
            <input type="date" id="customStart" aria-label="Range start">
            <span class="period-custom-sep">to</span>
            <input type="date" id="customEnd" aria-label="Range end">
            <button class="btn btn-sm btn-ghost" id="applyCustom" type="button">Apply</button>
        </div>

        <p class="period-label" id="periodLabel">This Week</p>
    </section>

    <!-- Totals -->
    <section class="stat-grid" aria-label="Period totals">

        <article class="stat stat-in">
            <header class="stat-head">
                <span class="stat-title">Money In</span>
                <span class="stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                </span>
            </header>
            <p class="stat-value" id="totalIn">ETB 0.00</p>
            <p class="stat-delta" id="deltaIn"></p>
        </article>

        <article class="stat stat-out">
            <header class="stat-head">
                <span class="stat-title">Money Out</span>
                <span class="stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="M12 5v14M19 12l-7 7-7-7"/></svg>
                </span>
            </header>
            <p class="stat-value" id="totalOut">ETB 0.00</p>
            <p class="stat-delta" id="deltaOut"></p>
        </article>

        <article class="stat stat-net" id="netCard">
            <header class="stat-head">
                <span class="stat-title">Net Balance</span>
                <span class="stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="M4 12h16M14 6l6 6-6 6"/></svg>
                </span>
            </header>
            <p class="stat-value" id="totalNet">ETB 0.00</p>
            <p class="stat-delta" id="deltaNet"></p>
        </article>

        <article class="stat stat-count">
            <header class="stat-head">
                <span class="stat-title">Transactions</span>
                <span class="stat-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="M4 6h16v12H4zM4 10h16"/></svg>
                </span>
            </header>
            <p class="stat-value" id="totalCount">0</p>
            <p class="stat-delta" id="deltaCount"></p>
        </article>

    </section>

    <!-- Breakdown -->
    <section class="panel-grid">

        <article class="card card-chart">
            <header class="card-head">
                <h2>Daily breakdown</h2>
                <p class="card-sub" id="chartSub">Money in and out for each day</p>
            </header>
            <div class="chart" id="dailyChart"></div>
            <p class="chart-empty" id="chartEmpty" hidden>No activity in this period yet.</p>
        </article>

        <article class="card card-channels">
            <header class="card-head">
                <h2>By channel</h2>
                <p class="card-sub">Where the money moved</p>
            </header>
            <div class="channel-list" id="channelList"></div>
        </article>

    </section>

    <!-- Transactions -->
    <section class="card card-table">
        <header class="card-head card-head-row">
            <div>
                <h2>Transactions</h2>
                <p class="card-sub" id="tableSub">0 entries</p>
            </div>

            <div class="table-tools">
                <div class="search-box">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <input type="search" id="searchInput" placeholder="Search name, reference, notes…">
                </div>

                <select id="filterChannel" aria-label="Filter by channel">
                    <option value="all">All channels</option>
                    <option value="cbe">CBE</option>
                    <option value="telebirr">Telebirr</option>
                    <option value="other">Other</option>
                </select>

                <select id="filterDirection" aria-label="Filter by direction">
                    <option value="all">In &amp; out</option>
                    <option value="in">Money in</option>
                    <option value="out">Money out</option>
                </select>

                <button class="btn btn-sm btn-ghost" id="exportBtn" type="button">
                    <svg class="btn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 4v12M7 11l5 5 5-5M4 20h16"/></svg>
                    Export
                </button>
            </div>
        </header>

        <div class="table-scroll">
            <table class="txn-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Name</th>
                        <th scope="col">Channel</th>
                        <th scope="col">Reference</th>
                        <th scope="col">Category</th>
                        <th scope="col" class="num">Amount</th>
                        <th scope="col" class="num">Actions</th>
                    </tr>
                </thead>
                <tbody id="txnBody"></tbody>
            </table>
        </div>

        <p class="table-empty" id="tableEmpty" hidden>
            <strong>Nothing here yet</strong>
            Add a transaction, paste an SMS, or drop in a screenshot.
        </p>
    </section>

</main>

<!-- ============ ADD / EDIT ============ -->
<div class="modal" id="txnModal" hidden>
    <div class="modal-backdrop" data-close></div>

    <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="modalTitle">

        <header class="modal-head">
            <h2 id="modalTitle">Add transaction</h2>
            <button class="icon-btn" type="button" data-close aria-label="Close">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </header>

        <div class="modal-tabs" role="tablist" aria-label="Entry method">
            <button class="modal-tab is-active" role="tab" data-entry="manual">Manual</button>
            <button class="modal-tab" role="tab" data-entry="sms">Paste SMS</button>
            <button class="modal-tab" role="tab" data-entry="ocr">Screenshot</button>
        </div>

        <!-- Manual / shared form -->
        <form class="modal-body" id="txnForm" novalidate>

            <!-- Smart entry panels -->
            <div class="entry-panel" id="panelSms" hidden>
                <label class="field-label" for="smsText">Paste the SMS notification</label>
                <textarea id="smsText" rows="4" placeholder="You have received 500.00 Birr from Abel Tadesse. Transaction ID: FT23145XYZ…"></textarea>
                <div class="entry-actions">
                    <button class="btn btn-sm btn-soft" type="button" id="parseSmsBtn">Read it</button>
                    <span class="entry-hint" id="smsHint">The amount, name, date and reference are filled in for you to check.</span>
                </div>
            </div>

            <div class="entry-panel" id="panelOcr" hidden>
                <div class="drop-zone" id="dropZone" tabindex="0" role="button" aria-label="Choose a screenshot to read">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 5h16v14H4z"/><path d="M4 15l4-4 3 3 3-3 6 6"/><circle cx="9" cy="9" r="1.5"/></svg>
                    <strong>Drop a screenshot here</strong>
                    <span>or click to choose a file — the text is read on your device</span>
                    <input type="file" id="ocrFile" accept="image/*" hidden>
                </div>
                <div class="entry-actions">
                    <button class="btn btn-sm btn-soft" type="button" id="parseOcrBtn" hidden>Read it</button>
                    <span class="entry-hint" id="ocrHint">Reading a screenshot happens entirely in your browser — nothing is uploaded.</span>
                </div>
                <pre class="ocr-preview" id="ocrPreview" hidden></pre>
            </div>

            <div class="confidence" id="confidence" hidden></div>

            <div class="form-grid">
                <div class="form-field">
                    <label for="fName">Name</label>
                    <input type="text" id="fName" name="person_name" placeholder="Who was it with?" autocomplete="off" required>
                    <p class="field-error" id="fNameError" hidden></p>
                </div>

                <div class="form-field">
                    <label for="fAmount">Amount (ETB)</label>
                    <input type="number" id="fAmount" name="amount" placeholder="0.00" step="0.01" min="0.01" inputmode="decimal" required>
                    <p class="field-error" id="fAmountError" hidden></p>
                </div>

                <div class="form-field">
                    <label for="fDirection">Direction</label>
                    <select id="fDirection" name="direction" required>
                        <option value="">Choose…</option>
                        <option value="in">Money in</option>
                        <option value="out">Money out</option>
                    </select>
                    <p class="field-error" id="fDirectionError" hidden></p>
                </div>

                <div class="form-field">
                    <label for="fDate">Date</label>
                    <input type="date" id="fDate" name="txn_date" required>
                    <p class="field-error" id="fDateError" hidden></p>
                </div>

                <div class="form-field">
                    <label for="fChannel">Channel</label>
                    <select id="fChannel" name="channel">
                        <option value="cbe">CBE</option>
                        <option value="telebirr">Telebirr</option>
                        <option value="other">Other</option>
                    </select>
                </div>

                <div class="form-field">
                    <label for="fTxnId">Transaction ID</label>
                    <input type="text" id="fTxnId" name="txn_id" placeholder="FT23145XYZ" autocomplete="off">
                    <p class="field-error" id="fTxnIdError" hidden></p>
                </div>

                <div class="form-field">
                    <label for="fCategory">Category</label>
                    <select id="fCategory" name="category">
                        <option value="">None</option>
                    </select>
                </div>

                <div class="form-field form-field-wide">
                    <label for="fNotes">Notes</label>
                    <input type="text" id="fNotes" name="notes" placeholder="Anything worth remembering" autocomplete="off">
                </div>
            </div>

            <footer class="modal-foot">
                <button class="btn btn-ghost" type="button" data-close>Cancel</button>
                <button class="btn btn-primary" type="submit" id="saveBtn">Save transaction</button>
            </footer>
        </form>

    </div>
</div>

<!-- ============ SETTINGS ============ -->
<div class="modal" id="settingsModal" hidden>
    <div class="modal-backdrop" data-close></div>

    <div class="modal-panel modal-panel-sm" role="dialog" aria-modal="true" aria-labelledby="settingsTitle">
        <header class="modal-head">
            <h2 id="settingsTitle">Settings</h2>
            <button class="icon-btn" type="button" data-close aria-label="Close">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </header>

        <form class="modal-body" id="settingsForm">
            <div class="form-field">
                <label for="openingBalance">Opening balance (ETB)</label>
                <input type="number" id="openingBalance" step="0.01" inputmode="decimal" placeholder="0.00">
                <p class="field-help">What your balance was before the first transaction you tracked. Every running balance is measured from here.</p>
            </div>

            <footer class="modal-foot">
                <button class="btn btn-ghost" type="button" data-close>Close</button>
                <button class="btn btn-primary" type="submit">Save</button>
            </footer>
        </form>
    </div>
</div>

<div class="toast-stack" id="toastStack" aria-live="polite"></div>

<script src="vendor/tesseract/tesseract.min.js"></script>
<script src="assets/app.js"></script>
</body>
</html>
