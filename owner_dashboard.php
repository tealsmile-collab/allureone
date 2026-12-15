<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_login();
require_owner_dashboard_access();

$pageTitle = 'Dashboard';
$activeNav = 'owner_dashboard';
require __DIR__ . '/includes/layout_start.php';

$tzNow = new DateTimeZone('Asia/Kolkata');
$todayYmd = (new DateTime('now', $tzNow))->format('Y-m-d');
$monthStart = (new DateTime('now', $tzNow))->modify('first day of this month')->format('Y-m-d');
$monthEnd = (new DateTime('now', $tzNow))->modify('last day of this month')->format('Y-m-d');
$selectedLabel = (new DateTime($monthStart, $tzNow))->format('d-m-Y') . ' - ' . (new DateTime($monthEnd, $tzNow))->format('d-m-Y');
?>

<div class="owner-dash">
    <header class="owner-dash__header">
        <div>
            <h1 class="owner-dash__title">Dashboard</h1>
            <p class="owner-dash__subtitle">All Branches Overview · Real-time Business Performance</p>
        </div>
        <form class="owner-dash__filters" id="owner-dash-filters">
            <input type="hidden" id="owner-dash-preset" name="preset" value="month">
            <input type="hidden" id="owner-dash-start" name="start" value="<?= e($monthStart) ?>">
            <input type="hidden" id="owner-dash-end" name="end" value="<?= e($monthEnd) ?>">

            <div class="owner-date" id="owner-date">
                <div class="owner-date__presets" role="group" aria-label="Date range mode">
                    <button type="button" class="owner-date__preset" data-preset="day">Day</button>
                    <button type="button" class="owner-date__preset" data-preset="week">Week</button>
                    <button type="button" class="owner-date__preset is-active" data-preset="month">Month</button>
                    <button type="button" class="owner-date__preset" data-preset="custom">Custom Range</button>
                </div>
                <button type="button" class="owner-date__selected" id="owner-date-selected" aria-expanded="false" aria-controls="owner-date-popover">
                    Selected date: <span id="owner-date-label"><?= e($selectedLabel) ?></span>
                </button>
                <div class="owner-date__popover" id="owner-date-popover" hidden>
                    <div class="owner-date__nav">
                        <button type="button" class="owner-date__nav-btn" id="owner-cal-prev" aria-label="Previous month">‹</button>
                        <div class="owner-date__nav-title">
                            <select id="owner-cal-month" aria-label="Month"></select>
                            <select id="owner-cal-year" aria-label="Year"></select>
                        </div>
                        <button type="button" class="owner-date__nav-btn" id="owner-cal-next" aria-label="Next month">›</button>
                    </div>
                    <p class="owner-date__hint" id="owner-date-hint" hidden>Select a start date, then an end date (max 6 months).</p>
                    <div class="owner-date__calendars" id="owner-date-calendars"></div>
                    <div class="owner-date__popover-actions">
                        <button type="button" class="btn btn--ghost" id="owner-date-cancel">Cancel</button>
                        <button type="button" class="btn btn--primary" id="owner-date-apply">Apply</button>
                    </div>
                </div>
            </div>

            <label class="owner-dash__field" id="owner-dash-branch-field">
                <span>Branch</span>
                <select id="owner-dash-branch" name="branch_id">
                    <option value="">Select branch</option>
                </select>
            </label>
            <button type="submit" class="btn btn--primary" id="owner-dash-apply">Apply</button>
        </form>
    </header>

    <p class="owner-dash__status" id="owner-dash-status" aria-live="polite"></p>

    <div class="owner-branch-modal" id="owner-branch-modal" hidden role="dialog" aria-modal="true" aria-labelledby="owner-branch-modal-title">
        <div class="owner-branch-modal__backdrop" aria-hidden="true"></div>
        <div class="owner-branch-modal__panel">
            <h2 class="owner-branch-modal__title" id="owner-branch-modal-title">Please select a branch first</h2>
            <p class="owner-branch-modal__text">Choose a branch to load the dashboard, or select All Branches.</p>
            <label class="owner-branch-modal__field" for="owner-branch-modal-select">Branch</label>
            <select id="owner-branch-modal-select" class="owner-branch-modal__select">
                <option value="">Select branch</option>
            </select>
            <p class="owner-branch-modal__error" id="owner-branch-modal-error" hidden>Please select a branch to continue.</p>
            <div class="owner-branch-modal__actions">
                <button type="button" class="btn btn--primary" id="owner-branch-modal-continue">Continue</button>
            </div>
        </div>
    </div>

    <section class="owner-dash__metrics" aria-label="Key metrics">
        <article class="owner-metric owner-section is-loading" data-section="revenue">
            <div class="owner-section__loader" aria-hidden="false">
                <div class="owner-dash__spinner" role="status" aria-label="Loading revenue"></div>
            </div>
            <div class="owner-section__body owner-metric__split" hidden>
                <div class="owner-metric__primary">
                    <p class="owner-metric__label">Total Revenue</p>
                    <p class="owner-metric__value" id="metric-revenue">—</p>
                    <p class="owner-metric__target" id="metric-revenue-target">Target: —</p>
                    <p class="owner-metric__delta" id="metric-revenue-delta"></p>
                </div>
                <div class="owner-metric__today" id="owner-sale-today" hidden>
                    <p class="owner-metric__label">
                        <button type="button" class="owner-sale-today-link" id="owner-sale-today-open" title="View day-wise sale">Sale</button>
                        Today <span class="owner-metric__date" id="owner-sale-today-date"></span>
                    </p>
                    <p class="owner-metric__value" id="metric-sale-today">—</p>
                    <p class="owner-metric__delta" id="metric-sale-today-note"></p>
                </div>
            </div>
        </article>
        <article class="owner-metric owner-section is-loading owner-dash__collapsible" data-section="services">
            <div class="owner-section__loader" aria-hidden="false">
                <div class="owner-dash__spinner" role="status" aria-label="Loading services"></div>
            </div>
            <div class="owner-section__body" hidden>
                <p class="owner-metric__label">Service Revenue</p>
                <p class="owner-metric__value" id="metric-services">—</p>
                <p class="owner-metric__delta" id="metric-services-note">From by-service report</p>
            </div>
        </article>
    </section>

    <section class="owner-sale-month" id="owner-sale-month-section" hidden>
        <article class="card" id="owner-sale-month-card">
            <div class="owner-sale-month__toolbar">
                <button type="button" class="btn btn--ghost" id="owner-sale-month-back">← Back</button>
                <strong class="owner-sale-month__heading" id="owner-sale-month-heading">Monthly sale</strong>
            </div>
            <div class="card__body">
                <div class="owner-sale-month__loader" id="owner-sale-month-loader" hidden>
                    <div class="owner-dash__spinner" role="status" aria-label="Loading day-wise sale"></div>
                    <p>Loading day-wise sale…</p>
                </div>
                <p class="owner-chart-empty" id="owner-sale-month-empty" hidden>No sale data for this month.</p>
                <p class="main__meta" id="owner-sale-month-error" hidden></p>
                <div class="table-wrap" id="owner-sale-month-table-wrap" hidden>
                    <table class="data owner-sale-month-table" id="owner-sale-month-table">
                        <thead>
                            <tr>
                                <th scope="col">Date</th>
                                <th scope="col">Total sale (₹)</th>
                                <th scope="col">Membership (₹)</th>
                                <th scope="col">Services (₹)</th>
                            </tr>
                        </thead>
                        <tbody id="owner-sale-month-body"></tbody>
                    </table>
                </div>
            </div>
        </article>
    </section>

    <section class="owner-dash__charts owner-dash__collapsible">
        <article class="card owner-chart-card owner-section is-loading" data-section="revenue">
            <div class="card__head"><span>Revenue Trend</span></div>
            <div class="owner-section__loader" aria-hidden="false">
                <div class="owner-dash__spinner" role="status" aria-label="Loading revenue trend"></div>
                <p>Loading revenue…</p>
            </div>
            <div class="card__body owner-section__body" hidden>
                <div class="owner-chart-wrap">
                    <canvas id="owner-revenue-chart" height="140"></canvas>
                </div>
                <p class="owner-chart-empty" id="owner-revenue-empty" hidden>No revenue data for this range.</p>
            </div>
        </article>
        <article class="card owner-chart-card owner-section is-loading" data-section="services">
            <div class="card__head"><span>Service Category Performance</span></div>
            <div class="owner-section__loader" aria-hidden="false">
                <div class="owner-dash__spinner" role="status" aria-label="Loading services"></div>
                <p>Loading services…</p>
            </div>
            <div class="card__body owner-section__body owner-donut-body" hidden>
                <div class="owner-donut-wrap">
                    <canvas id="owner-service-chart" height="200"></canvas>
                    <div class="owner-donut-center" id="owner-service-center">
                        <strong id="owner-service-total">—</strong>
                        <span>Total</span>
                    </div>
                </div>
                <ul class="owner-legend" id="owner-service-legend"></ul>
                <p class="owner-chart-empty" id="owner-service-empty" hidden>No service sales for this range.</p>
            </div>
        </article>
    </section>

    <section class="owner-dash__bottom">
        <article class="card owner-leads-card owner-section is-loading" data-section="leads" id="owner-leads-card">
            <div class="card__head owner-leads-card__head">
                <span id="owner-leads-card-title">Leads &amp; Inquiries (All Channels)</span>
                <button type="button" class="btn btn--ghost owner-meta-summary__close" id="owner-meta-summary-close" hidden>← Back to dashboard</button>
            </div>
            <div class="owner-section__loader" aria-hidden="false">
                <div class="owner-dash__spinner" role="status" aria-label="Loading leads"></div>
                <p>Loading leads…</p>
            </div>
            <div class="card__body owner-section__body" hidden>
                <div class="owner-leads-overview" id="owner-leads-overview">
                    <div class="owner-leads-total">
                        <span class="owner-leads-total__count" id="leads-total-big">—</span>
                        <span class="owner-leads-total__delta" id="leads-total-delta"></span>
                    </div>
                    <div class="owner-leads-sources">
                        <button type="button" class="owner-lead-source owner-lead-source--clickable" id="owner-meta-ad-open" title="View Meta Ad branch wise summary">
                            <span class="owner-lead-source__logo owner-lead-source__logo--meta" title="Meta">
                                <img src="assets/images/logo-meta.svg" alt="Meta" width="28" height="28">
                            </span>
                            <div>
                                <strong>Meta Ad</strong>
                                <p id="leads-meta-count">—</p>
                                <p class="owner-lead-source__converted">Converted: <span id="leads-meta-converted-amount">—</span> (<span id="leads-meta-converted">—</span>)</p>
                            </div>
                        </button>
                        <div class="owner-lead-source">
                            <span class="owner-lead-source__logo owner-lead-source__logo--google" title="Google">
                                <img src="assets/images/logo-google.svg" alt="Google" width="28" height="28">
                            </span>
                            <div>
                                <strong>Google <span class="owner-lead-source__hint">(Organic)</span></strong>
                                <p id="leads-google-count">—</p>
                                <p class="owner-lead-source__converted">Converted: <span id="leads-google-converted-amount">—</span> (<span id="leads-google-converted">—</span>)</p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="owner-meta-summary" id="owner-meta-summary" hidden>
                    <p class="owner-meta-summary__subtitle" id="owner-meta-summary-subtitle">Meta Ad branch wise summary</p>
                    <div class="owner-meta-summary__loader" id="owner-meta-summary-loader" hidden>
                        <div class="owner-dash__spinner" role="status" aria-label="Loading Meta Ad summary"></div>
                        <p>Loading Meta Ad Conversion summary…</p>
                    </div>
                    <p class="owner-meta-summary__empty" id="owner-meta-summary-empty" hidden>No Insta-Fb leads for this range.</p>
                    <div class="table-wrap" id="owner-meta-summary-table-wrap" hidden>
                        <table class="data leads-summary-table" id="owner-meta-summary-table">
                            <thead>
                                <tr>
                                    <th scope="col">Location</th>
                                    <th scope="col">Leads count</th>
                                    <th scope="col">Converted</th>
                                    <th scope="col">Amount (converted) Rs.</th>
                                    <th scope="col" id="owner-meta-spent-head">Amount spent Rs.</th>
                                </tr>
                            </thead>
                            <tbody id="owner-meta-summary-body"></tbody>
                            <tfoot>
                                <tr class="leads-summary-table__total-row">
                                    <th class="leads-summary-table__total-label" scope="row">Totals</th>
                                    <td id="owner-meta-tot-count">0</td>
                                    <td id="owner-meta-tot-converted">0</td>
                                    <td id="owner-meta-tot-amount">0</td>
                                    <td id="owner-meta-tot-spent">0</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <div class="owner-meta-daily" id="owner-meta-daily" hidden>
                        <div class="owner-meta-daily__toolbar">
                            <button type="button" class="btn btn--ghost" id="owner-meta-daily-back">← Back to lead count view</button>
                            <strong class="owner-meta-daily__heading" id="owner-meta-daily-heading">Date-wise leads</strong>
                        </div>
                        <div class="owner-meta-daily__loader" id="owner-meta-daily-loader" hidden>
                            <div class="owner-dash__spinner" role="status" aria-label="Loading date-wise leads"></div>
                            <p>Loading date-wise leads…</p>
                        </div>
                        <p class="owner-meta-summary__empty" id="owner-meta-daily-empty" hidden>No leads for this location in the selected range.</p>
                        <div class="table-wrap" id="owner-meta-daily-table-wrap" hidden>
                            <table class="data leads-summary-table" id="owner-meta-daily-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Date</th>
                                        <th scope="col">Leads count</th>
                                        <th scope="col">Converted</th>
                                    </tr>
                                </thead>
                                <tbody id="owner-meta-daily-body"></tbody>
                                <tfoot>
                                    <tr class="leads-summary-table__total-row">
                                        <th class="leads-summary-table__total-label" scope="row">Totals</th>
                                        <td id="owner-meta-daily-tot-count">0</td>
                                        <td id="owner-meta-daily-tot-converted">0</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </article>
        <article class="card owner-section is-loading owner-dash__collapsible" data-section="other_data" id="owner-other-data-card">
            <div class="card__head"><span>Other Data</span></div>
            <div class="owner-section__loader" aria-hidden="false">
                <div class="owner-dash__spinner" role="status" aria-label="Loading other data"></div>
                <p>Loading other data…</p>
            </div>
            <div class="card__body owner-section__body" hidden>
                <div class="owner-other-sub">
                    <h3 class="owner-other-sub__title">Customer visits</h3>
                    <p class="owner-insight-line">Unique customers in range: <strong id="insight-unique">—</strong></p>
                    <p class="owner-insight-line">Total visits logged: <strong id="insight-visits">—</strong></p>
                </div>
                <div class="owner-other-sub">
                    <h3 class="owner-other-sub__title">Gift Card Sale</h3>
                    <p class="owner-insight-line">Total sale: <strong id="insight-gift-total">—</strong></p>
                    <p class="main__meta" id="owner-gift-cards-error" hidden></p>
                </div>
                <p class="main__meta" id="owner-partial-errors" style="margin-top:0.75rem"></p>
            </div>
        </article>
    </section>

    <section class="owner-dash__therapists owner-dash__collapsible" id="owner-therapists-section" hidden>
        <article class="card owner-section" data-section="therapists" id="owner-therapists-card">
            <div class="card__head"><span>Staff Performance</span></div>
            <div class="owner-section__loader" aria-hidden="true">
                <div class="owner-dash__spinner" role="status" aria-label="Loading staff performance"></div>
                <p>Loading staff performance…</p>
            </div>
            <div class="card__body owner-section__body">
                <p class="owner-chart-empty" id="owner-therapists-empty" hidden>No staff services for this range.</p>
                <p class="main__meta" id="owner-therapists-error" hidden></p>
                <div class="table-wrap" id="owner-therapists-table-wrap" hidden>
                    <table class="data leads-summary-table" id="owner-therapists-table">
                        <thead>
                            <tr>
                                <th scope="col">Staff</th>
                                <th scope="col">Service count</th>
                                <th scope="col">Amount</th>
                            </tr>
                        </thead>
                        <tbody id="owner-therapists-body"></tbody>
                        <tfoot>
                            <tr class="leads-summary-table__total-row">
                                <th class="leads-summary-table__total-label" scope="row">Totals</th>
                                <td class="leads-summary-table__total-count" id="owner-therapists-tot-count">0</td>
                                <td class="leads-summary-table__total-count" id="owner-therapists-tot-amount">0</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </article>
    </section>
</div>

<style>
.owner-dash {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}
.owner-section {
  position: relative;
  min-height: 5.5rem;
}
.owner-section.card {
  min-height: 12rem;
}
.owner-section__loader {
  display: none;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.55rem;
  min-height: 5rem;
  padding: 1.25rem 0.75rem;
  color: var(--muted);
  font-size: 0.88rem;
}
.owner-section.is-loading > .owner-section__loader {
  display: flex;
}
.owner-section.is-loading > .owner-section__body {
  display: none !important;
}
.owner-section:not(.is-loading) > .owner-section__loader {
  display: none !important;
}
.owner-dash__spinner {
  width: 1.75rem;
  height: 1.75rem;
  border: 3px solid #d4deea;
  border-top-color: #244a73;
  border-radius: 50%;
  animation: owner-dash-spin 0.75s linear infinite;
}
@keyframes owner-dash-spin {
  to { transform: rotate(360deg); }
}
.owner-dash__header {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 1rem;
  align-items: flex-end;
}
.owner-dash__title {
  margin: 0;
  font-size: 1.55rem;
  letter-spacing: -0.02em;
}
.owner-dash__subtitle {
  margin: 0.25rem 0 0;
  color: var(--muted);
  font-size: 0.95rem;
}
.owner-dash__filters {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  align-items: flex-end;
}
.owner-dash__field {
  display: flex;
  flex-direction: column;
  gap: 0.25rem;
  font-size: 0.8rem;
  color: var(--muted);
}
.owner-dash__field select {
  min-width: 9.5rem;
  padding: 0.45rem 0.6rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: #fff;
  color: var(--text);
}
.owner-date {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
  min-width: min(100%, 28rem);
}
.owner-date__presets {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.owner-date__preset {
  border: 1px solid var(--border);
  background: #fff;
  color: var(--text);
  border-radius: 8px;
  padding: 0.4rem 0.75rem;
  font: inherit;
  font-size: 0.88rem;
  cursor: pointer;
}
.owner-date__preset.is-active {
  color: #e67e22;
  border-color: #f0b27a;
  background: #fff7f0;
  font-weight: 600;
}
.owner-date__selected {
  text-align: left;
  border: 1px solid var(--border);
  background: #fff;
  border-radius: 8px;
  padding: 0.5rem 0.75rem;
  font: inherit;
  font-size: 0.9rem;
  color: var(--text);
  cursor: pointer;
}
.owner-date__selected:hover,
.owner-date__selected[aria-expanded="true"] {
  border-color: #f0b27a;
}
.owner-date__popover {
  position: absolute;
  top: calc(100% + 0.35rem);
  left: 0;
  z-index: 40;
  width: min(36rem, calc(100vw - 2rem));
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 12px;
  box-shadow: 0 16px 40px rgba(22, 35, 52, 0.16);
  padding: 0.85rem;
}
.owner-date__nav {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.65rem;
}
.owner-date__nav-btn {
  width: 2rem;
  height: 2rem;
  border: 1px solid var(--border);
  border-radius: 8px;
  background: #fff;
  cursor: pointer;
  font-size: 1.1rem;
  line-height: 1;
}
.owner-date__nav-title {
  display: flex;
  gap: 0.4rem;
}
.owner-date__nav-title select {
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 0.3rem 0.45rem;
  background: #fff;
}
.owner-date__hint {
  margin: 0 0 0.55rem;
  font-size: 0.8rem;
  color: var(--muted);
}
.owner-date__hint.is-error {
  color: #b42318;
}
.owner-date__calendars {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.85rem;
}
.owner-cal {
  min-width: 0;
}
.owner-cal__title {
  margin: 0 0 0.4rem;
  font-size: 0.85rem;
  font-weight: 600;
  text-align: center;
  color: var(--muted);
}
.owner-cal__grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 2px;
}
.owner-cal__dow,
.owner-cal__day {
  text-align: center;
  font-size: 0.78rem;
  padding: 0.35rem 0;
}
.owner-cal__dow {
  color: var(--muted);
  font-weight: 600;
}
.owner-cal__day {
  border: 0;
  background: transparent;
  border-radius: 6px;
  cursor: pointer;
  color: var(--text);
  font: inherit;
}
.owner-cal__day:hover:not(:disabled) {
  background: #fff1e6;
}
.owner-cal__day:disabled {
  color: #c5ccd6;
  cursor: default;
}
.owner-cal__day.is-outside {
  visibility: hidden;
}
.owner-cal__day.is-in-range {
  background: #ffe4cc;
  border-radius: 0;
}
.owner-cal__day.is-start,
.owner-cal__day.is-end,
.owner-cal__day.is-single {
  background: #e67e22;
  color: #fff;
  font-weight: 600;
  border-radius: 6px;
}
.owner-cal__day.is-start.is-in-range {
  border-radius: 6px 0 0 6px;
}
.owner-cal__day.is-end.is-in-range {
  border-radius: 0 6px 6px 0;
}
.owner-date__popover-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  margin-top: 0.75rem;
}
@media (max-width: 720px) {
  .owner-date__calendars { grid-template-columns: 1fr; }
  .owner-date__popover { width: min(22rem, calc(100vw - 1.5rem)); }
}
.owner-dash__status {
  margin: 0;
  min-height: 1.25rem;
  color: var(--muted);
  font-size: 0.9rem;
}
.owner-dash__metrics {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.85rem;
}
.owner-other-sub {
  padding: 0.65rem 0;
  border-bottom: 1px solid var(--border);
}
.owner-other-sub:last-of-type {
  border-bottom: 0;
  padding-bottom: 0;
}
.owner-other-sub:first-of-type {
  padding-top: 0;
}
.owner-other-sub__title {
  margin: 0 0 0.45rem;
  font-size: 0.82rem;
  font-weight: 700;
  letter-spacing: 0.03em;
  text-transform: uppercase;
  color: var(--muted);
}
.owner-metric {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow);
  padding: 1rem 1.1rem;
}
.owner-metric__split {
  display: flex;
  align-items: stretch;
  gap: 1rem;
  padding: 0;
}
.owner-metric__primary {
  flex: 1 1 auto;
  min-width: 0;
}
.owner-metric__today {
  flex: 0 0 auto;
  min-width: 9.5rem;
  padding-left: 1rem;
  border-left: 1px solid var(--border);
  text-align: right;
}
.owner-metric__date {
  display: inline;
  font-weight: 600;
  letter-spacing: 0;
  text-transform: none;
  color: var(--muted);
}
.owner-metric__label {
  margin: 0;
  color: var(--muted);
  font-size: 0.82rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.owner-metric__value {
  margin: 0.35rem 0 0;
  font-size: 1.55rem;
  font-weight: 700;
  letter-spacing: -0.02em;
}
.owner-metric__target {
  margin: 0.3rem 0 0;
  font-size: 0.88rem;
  font-weight: 600;
  color: #244a73;
}
.owner-metric__delta {
  margin: 0.35rem 0 0;
  font-size: 0.85rem;
  color: var(--muted);
}
.owner-metric__delta.is-up { color: #1a7f4b; }
.owner-metric__delta.is-down { color: #b42318; }
.owner-dash__charts {
  display: grid;
  grid-template-columns: 1.4fr 1fr;
  gap: 1rem;
}
.owner-chart-wrap { position: relative; min-height: 240px; }
.owner-donut-body {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
  align-items: center;
}
.owner-donut-wrap {
  position: relative;
  min-height: 220px;
}
.owner-donut-center {
  position: absolute;
  inset: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  pointer-events: none;
  text-align: center;
}
.owner-donut-center strong {
  font-size: 1.05rem;
  line-height: 1.2;
}
.owner-donut-center span {
  color: var(--muted);
  font-size: 0.8rem;
}
.owner-legend {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 0.45rem;
  font-size: 0.86rem;
}
.owner-legend li {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.owner-legend__swatch {
  width: 10px;
  height: 10px;
  border-radius: 2px;
  flex: 0 0 auto;
}
.owner-chart-empty {
  margin: 0.5rem 0 0;
  color: var(--muted);
}
.owner-dash__bottom {
  display: grid;
  grid-template-columns: 1.2fr 1fr;
  gap: 1rem;
}
.owner-leads-total {
  display: flex;
  align-items: baseline;
  gap: 0.75rem;
  margin-bottom: 1rem;
}
.owner-leads-total__count {
  font-size: 2rem;
  font-weight: 700;
  letter-spacing: -0.03em;
}
.owner-leads-total__delta { color: var(--muted); font-size: 0.9rem; }
.owner-leads-total__delta.is-up { color: #1a7f4b; }
.owner-leads-total__delta.is-down { color: #b42318; }
.owner-leads-sources {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.75rem;
}
.owner-dash__therapists {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1rem;
}
.owner-dash__therapists[hidden] {
  display: none !important;
}
#owner-therapists-table {
  table-layout: fixed;
  width: 100%;
}
#owner-therapists-table th:nth-child(1),
#owner-therapists-table td:nth-child(1) {
  width: 40%;
  text-align: left;
}
#owner-therapists-table th:nth-child(2),
#owner-therapists-table td:nth-child(2),
#owner-therapists-table th:nth-child(3),
#owner-therapists-table td:nth-child(3) {
  width: 30%;
  text-align: right;
  white-space: nowrap;
}
.owner-dash.is-meta-drilldown .owner-dash__collapsible {
  display: none !important;
}
.owner-dash.is-meta-drilldown .owner-dash__metrics {
  display: none !important;
}
.owner-dash.is-meta-drilldown .owner-dash__bottom {
  grid-template-columns: 1fr;
}
.owner-dash.is-meta-drilldown #owner-leads-overview {
  display: none;
}
.owner-branch-modal {
  position: fixed;
  inset: 0;
  z-index: 80;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}
.owner-branch-modal[hidden] {
  display: none !important;
}
.owner-branch-modal__backdrop {
  position: absolute;
  inset: 0;
  background: rgba(18, 38, 58, 0.45);
}
.owner-branch-modal__panel {
  position: relative;
  z-index: 1;
  width: min(100%, 26rem);
  background: var(--surface, #fff);
  border: 1px solid var(--border, #d7e0ea);
  border-radius: var(--radius, 10px);
  box-shadow: 0 18px 48px rgba(18, 38, 58, 0.22);
  padding: 1.25rem 1.35rem 1.15rem;
}
.owner-branch-modal__title {
  margin: 0 0 0.45rem;
  font-size: 1.15rem;
  font-weight: 700;
  color: #12263a;
}
.owner-branch-modal__text {
  margin: 0 0 1rem;
  color: var(--muted, #5b6b7c);
  font-size: 0.95rem;
  line-height: 1.4;
}
.owner-branch-modal__field {
  display: block;
  margin: 0 0 0.35rem;
  font-size: 0.82rem;
  font-weight: 600;
  color: var(--muted, #5b6b7c);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}
.owner-branch-modal__select {
  width: 100%;
  box-sizing: border-box;
  min-height: 2.4rem;
  padding: 0.45rem 0.65rem;
  border: 1px solid var(--border, #d7e0ea);
  border-radius: 8px;
  font: inherit;
  background: #fff;
  color: #12263a;
}
.owner-branch-modal__error {
  margin: 0.55rem 0 0;
  color: #b42318;
  font-size: 0.88rem;
}
.owner-branch-modal__error[hidden] {
  display: none !important;
}
.owner-branch-modal__actions {
  margin-top: 1rem;
  display: flex;
  justify-content: flex-end;
}
.owner-sale-today-link {
  appearance: none;
  border: 0;
  background: none;
  padding: 0;
  margin: 0;
  font: inherit;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: #244a73;
  text-decoration: underline;
  text-underline-offset: 0.12em;
  cursor: pointer;
}
.owner-sale-today-link:hover,
.owner-sale-today-link:focus-visible {
  color: #12263a;
}
.owner-sale-month {
  margin: 0 0 1rem;
}
.owner-sale-month__toolbar {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem 1.1rem 0;
  flex-wrap: wrap;
}
.owner-sale-month__heading {
  font-size: 1rem;
  font-weight: 700;
  color: #12263a;
}
.owner-sale-month__loader {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  color: var(--muted);
  margin: 0 0 0.75rem;
}
.owner-sale-month__loader[hidden] {
  display: none !important;
}
.owner-sale-month-table {
  table-layout: fixed;
  width: 100%;
}
.owner-sale-month-table th,
.owner-sale-month-table td {
  white-space: nowrap;
}
.owner-sale-month-table th:first-child,
.owner-sale-month-table td:first-child {
  text-align: left;
  width: 28%;
}
.owner-sale-month-table th:not(:first-child),
.owner-sale-month-table td:not(:first-child) {
  text-align: right;
}
.owner-dash.is-sale-drilldown .owner-dash__collapsible {
  display: none !important;
}
.owner-dash.is-sale-drilldown .owner-dash__bottom {
  display: none !important;
}
.owner-dash.is-sale-drilldown .owner-dash__metrics {
  grid-template-columns: 1fr;
}
.owner-dash.is-sale-drilldown .owner-metric__primary {
  display: none;
}
.owner-dash.is-sale-drilldown .owner-metric__today {
  border-left: 0;
  padding-left: 0;
  text-align: left;
  min-width: 0;
  width: 100%;
}
.owner-dash.is-sale-drilldown #owner-sale-month-section {
  display: block !important;
}
.owner-leads-card__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}
.owner-lead-source {
  display: flex;
  gap: 0.75rem;
  align-items: center;
  padding: 0.75rem;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: #f8fafc;
}
.owner-lead-source--clickable {
  width: 100%;
  text-align: left;
  font: inherit;
  color: inherit;
  cursor: pointer;
}
.owner-lead-source--clickable:hover {
  border-color: #93c5fd;
  background: #eff6ff;
}
.owner-meta-summary__subtitle {
  margin: 0 0 0.75rem;
  color: var(--muted);
  font-size: 0.92rem;
}
.owner-meta-summary__loader {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.55rem;
  min-height: 8rem;
  color: var(--muted);
}
.owner-meta-summary__loader[hidden],
.owner-meta-summary__empty[hidden],
#owner-meta-summary-table-wrap[hidden],
#owner-meta-summary[hidden],
.owner-meta-summary__close[hidden],
#owner-meta-daily[hidden],
#owner-meta-daily-loader[hidden],
#owner-meta-daily-empty[hidden],
#owner-meta-daily-table-wrap[hidden] {
  display: none !important;
}
.owner-meta-daily__toolbar {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex-wrap: wrap;
  margin: 0 0 0.75rem;
}
.owner-meta-daily__heading {
  font-size: 0.95rem;
  font-weight: 700;
  color: #12263a;
}
.owner-meta-daily__loader {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  color: var(--muted);
  margin: 0 0 0.75rem;
}
.owner-meta-count-link {
  appearance: none;
  border: 0;
  background: none;
  padding: 0;
  margin: 0;
  font: inherit;
  font-weight: 700;
  color: #244a73;
  text-decoration: underline;
  text-underline-offset: 0.12em;
  cursor: pointer;
}
.owner-meta-count-link:hover,
.owner-meta-count-link:focus-visible {
  color: #12263a;
}
.owner-meta-summary .leads-summary-table th,
.owner-meta-summary .leads-summary-table td {
  text-align: right;
}
.owner-meta-summary .leads-summary-table th:first-child,
.owner-meta-summary .leads-summary-table td:first-child {
  text-align: left;
}
.owner-lead-source p {
  margin: 0.15rem 0 0;
  font-size: 1.15rem;
  font-weight: 700;
}
.owner-lead-source__hint {
  font-weight: 500;
  color: var(--muted);
  font-size: 0.82rem;
}
.owner-lead-source__converted {
  font-size: 0.86rem !important;
  font-weight: 500 !important;
  color: var(--muted);
}
.owner-lead-source__logo {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: 0 0 auto;
  background: #fff;
  border: 1px solid var(--border);
}
.owner-lead-source__logo img {
  display: block;
  width: 28px;
  height: 28px;
  object-fit: contain;
}
.owner-lead-source__logo--meta {
  background: #f0f6ff;
  border-color: #c9ddff;
}
.owner-lead-source__logo--google {
  background: #fff;
}
.owner-insight-line { margin: 0 0 0.45rem; }
@media (max-width: 1100px) {
  .owner-dash__metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .owner-dash__charts,
  .owner-dash__bottom,
  .owner-donut-body { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
  .owner-dash__metrics { grid-template-columns: 1fr; }
  .owner-leads-sources { grid-template-columns: 1fr; }
  .owner-metric__split {
    flex-direction: column;
    gap: 0.75rem;
  }
  .owner-metric__today {
    padding-left: 0;
    padding-top: 0.75rem;
    border-left: 0;
    border-top: 1px solid var(--border);
    text-align: left;
    min-width: 0;
  }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  var form = document.getElementById('owner-dash-filters');
  var presetEl = document.getElementById('owner-dash-preset');
  var startEl = document.getElementById('owner-dash-start');
  var endEl = document.getElementById('owner-dash-end');
  var branchEl = document.getElementById('owner-dash-branch');
  var statusEl = document.getElementById('owner-dash-status');
  var applyBtn = document.getElementById('owner-dash-apply');
  var selectedBtn = document.getElementById('owner-date-selected');
  var selectedLabel = document.getElementById('owner-date-label');
  var popover = document.getElementById('owner-date-popover');
  var calendarsEl = document.getElementById('owner-date-calendars');
  var monthSel = document.getElementById('owner-cal-month');
  var yearSel = document.getElementById('owner-cal-year');
  var MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
  var DOW = ['Mo','Tu','We','Th','Fr','Sa','Su'];
  var revenueChart = null;
  var serviceChart = null;
  var SERVICE_COLORS = ['#244a73', '#3d7ea6', '#5b9bd5', '#7eb6d9', '#a8cfe5', '#c9dce8', '#6b7280', '#94a3b8'];
  var pending = 0;
  var errorNotes = [];
  var viewYear = Number(startEl.value.slice(0, 4));
  var viewMonth = Number(startEl.value.slice(5, 7)) - 1;
  var draftStart = startEl.value;
  var draftEnd = endEl.value;
  var picking = null;
  var MAX_CUSTOM_MONTHS = 6;
  var dateHintEl = document.getElementById('owner-date-hint');

  function pad(n) { return n < 10 ? '0' + n : String(n); }
  function toYmd(d) {
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
  }
  function parseYmd(s) {
    var p = String(s || '').split('-');
    if (p.length !== 3) return null;
    return new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]));
  }
  function fmtDisplay(ymd) {
    var d = parseYmd(ymd);
    if (!d) return ymd;
    return pad(d.getDate()) + '-' + pad(d.getMonth() + 1) + '-' + d.getFullYear();
  }
  function rangeLabel(a, b) {
    return fmtDisplay(a) + ' - ' + fmtDisplay(b);
  }
  function startOfWeek(d) {
    var x = new Date(d.getFullYear(), d.getMonth(), d.getDate());
    var dow = (x.getDay() + 6) % 7; // Mon=0
    x.setDate(x.getDate() - dow);
    return x;
  }
  function endOfWeek(d) {
    var x = startOfWeek(d);
    x.setDate(x.getDate() + 6);
    return x;
  }
  function startOfMonth(d) {
    return new Date(d.getFullYear(), d.getMonth(), 1);
  }
  function endOfMonth(d) {
    return new Date(d.getFullYear(), d.getMonth() + 1, 0);
  }
  /** Inclusive max end date for a custom start (start + N months − 1 day). */
  function maxCustomEndYmd(startYmd) {
    var a = parseYmd(startYmd);
    if (!a) return startYmd;
    var maxEnd = new Date(a.getFullYear(), a.getMonth() + MAX_CUSTOM_MONTHS, a.getDate());
    maxEnd.setDate(maxEnd.getDate() - 1);
    return toYmd(maxEnd);
  }
  function isCustomRangeAllowed(startYmd, endYmd) {
    if (!startYmd || !endYmd || startYmd > endYmd) return false;
    return endYmd <= maxCustomEndYmd(startYmd);
  }
  function setDateHint(text, isError) {
    if (!dateHintEl) return;
    if (!text) {
      dateHintEl.hidden = presetEl.value !== 'custom';
      dateHintEl.textContent = presetEl.value === 'custom'
        ? 'Select a start date, then an end date (max 6 months).'
        : '';
      dateHintEl.classList.toggle('is-error', false);
      return;
    }
    dateHintEl.hidden = false;
    dateHintEl.textContent = text;
    dateHintEl.classList.toggle('is-error', !!isError);
  }
  function resolveRangeForPreset(preset, anchorYmd) {
    var d = parseYmd(anchorYmd) || new Date();
    if (preset === 'day') {
      var day = toYmd(d);
      return [day, day];
    }
    if (preset === 'week') {
      return [toYmd(startOfWeek(d)), toYmd(endOfWeek(d))];
    }
    if (preset === 'month') {
      return [toYmd(startOfMonth(d)), toYmd(endOfMonth(d))];
    }
    return [draftStart, draftEnd];
  }

  function money(n) {
    var v = Number(n || 0);
    if (!isFinite(v)) v = 0;
    if (v >= 10000000) return '₹' + (v / 10000000).toFixed(2) + ' Cr';
    if (v >= 100000) return '₹' + (v / 100000).toFixed(2) + ' L';
    return '₹' + v.toLocaleString('en-IN', { maximumFractionDigits: 0 });
  }

  function intFmt(n) {
    return Number(n || 0).toLocaleString('en-IN');
  }

  function setDelta(el, pct) {
    if (!el) return;
    if (pct === null || pct === undefined || pct === '') {
      el.textContent = '';
      el.className = 'owner-metric__delta';
      return;
    }
    var n = Number(pct);
    var sign = n > 0 ? '+' : '';
    el.textContent = sign + n.toFixed(1) + '% vs prior period';
    el.className = 'owner-metric__delta ' + (n > 0 ? 'is-up' : (n < 0 ? 'is-down' : ''));
  }

  function syncPresetButtons() {
    document.querySelectorAll('.owner-date__preset').forEach(function (btn) {
      btn.classList.toggle('is-active', btn.getAttribute('data-preset') === presetEl.value);
    });
  }

  function updateSelectedLabel() {
    selectedLabel.textContent = rangeLabel(startEl.value, endEl.value);
  }

  function fillMonthYearSelects() {
    monthSel.innerHTML = '';
    MONTHS.forEach(function (name, idx) {
      var opt = document.createElement('option');
      opt.value = String(idx);
      opt.textContent = name;
      if (idx === viewMonth) opt.selected = true;
      monthSel.appendChild(opt);
    });
    yearSel.innerHTML = '';
    var yNow = new Date().getFullYear();
    for (var y = yNow - 5; y <= yNow + 1; y++) {
      var optY = document.createElement('option');
      optY.value = String(y);
      optY.textContent = String(y);
      if (y === viewYear) optY.selected = true;
      yearSel.appendChild(optY);
    }
  }

  function buildMonthGrid(year, month) {
    var wrap = document.createElement('div');
    wrap.className = 'owner-cal';
    var title = document.createElement('p');
    title.className = 'owner-cal__title';
    title.textContent = MONTHS[month] + ' ' + year;
    wrap.appendChild(title);
    var grid = document.createElement('div');
    grid.className = 'owner-cal__grid';
    DOW.forEach(function (d) {
      var cell = document.createElement('div');
      cell.className = 'owner-cal__dow';
      cell.textContent = d;
      grid.appendChild(cell);
    });
    var first = new Date(year, month, 1);
    var startPad = (first.getDay() + 6) % 7;
    var daysInMonth = new Date(year, month + 1, 0).getDate();
    var totalCells = Math.ceil((startPad + daysInMonth) / 7) * 7;
    for (var i = 0; i < totalCells; i++) {
      var dayNum = i - startPad + 1;
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'owner-cal__day';
      if (dayNum < 1 || dayNum > daysInMonth) {
        btn.classList.add('is-outside');
        btn.disabled = true;
        btn.textContent = '';
      } else {
        var ymd = year + '-' + pad(month + 1) + '-' + pad(dayNum);
        btn.textContent = String(dayNum);
        btn.setAttribute('data-ymd', ymd);
        var inRange = draftStart && draftEnd && ymd >= draftStart && ymd <= draftEnd;
        if (inRange) btn.classList.add('is-in-range');
        if (ymd === draftStart && ymd === draftEnd) btn.classList.add('is-single');
        else {
          if (ymd === draftStart) btn.classList.add('is-start');
          if (ymd === draftEnd) btn.classList.add('is-end');
        }
        btn.addEventListener('click', function () {
          onPickDay(this.getAttribute('data-ymd'));
        });
      }
      grid.appendChild(btn);
    }
    wrap.appendChild(grid);
    return wrap;
  }

  function renderCalendars() {
    calendarsEl.innerHTML = '';
    var dual = presetEl.value === 'custom';
    if (dateHintEl) {
      dateHintEl.hidden = !dual && !dateHintEl.classList.contains('is-error');
      if (dual && !dateHintEl.classList.contains('is-error')) {
        dateHintEl.textContent = picking === 'end'
          ? 'Now select an end date (max 6 months from start).'
          : 'Select a start date, then an end date (max 6 months).';
      }
    }
    calendarsEl.appendChild(buildMonthGrid(viewYear, viewMonth));
    if (dual) {
      var next = new Date(viewYear, viewMonth + 1, 1);
      calendarsEl.appendChild(buildMonthGrid(next.getFullYear(), next.getMonth()));
    }
  }

  function onPickDay(ymd) {
    var preset = presetEl.value;
    if (preset === 'day') {
      draftStart = ymd;
      draftEnd = ymd;
      renderCalendars();
      commitDraft(true);
      return;
    }
    if (preset === 'week') {
      var range = resolveRangeForPreset('week', ymd);
      draftStart = range[0];
      draftEnd = range[1];
      renderCalendars();
      commitDraft(true);
      return;
    }
    if (preset === 'month') {
      // Any day click selects the full calendar month (1st → last day).
      var mRange = resolveRangeForPreset('month', ymd);
      draftStart = mRange[0];
      draftEnd = mRange[1];
      var picked = parseYmd(ymd);
      if (picked) {
        viewYear = picked.getFullYear();
        viewMonth = picked.getMonth();
        fillMonthYearSelects();
      }
      renderCalendars();
      commitDraft(true);
      return;
    }

    // Custom range: click start, then end (any dates, max 6 months).
    if (!picking || picking === 'done') {
      draftStart = ymd;
      draftEnd = ymd;
      picking = 'end';
      selectedLabel.textContent = rangeLabel(draftStart, draftEnd);
      setDateHint('Now select an end date (max 6 months from start).', false);
      renderCalendars();
      return;
    }
    var nextStart = draftStart;
    var nextEnd = ymd;
    if (ymd < draftStart) {
      nextEnd = draftStart;
      nextStart = ymd;
    }
    if (!isCustomRangeAllowed(nextStart, nextEnd)) {
      setDateHint('Range cannot exceed 6 months. Pick an earlier end date.', true);
      renderCalendars();
      return;
    }
    draftStart = nextStart;
    draftEnd = nextEnd;
    picking = 'done';
    selectedLabel.textContent = rangeLabel(draftStart, draftEnd);
    setDateHint('', false);
    renderCalendars();
    // Commit immediately after a valid end date so the range sticks.
    commitDraft(true);
  }

  function syncDraftToViewedMonth() {
    if (presetEl.value !== 'month') return;
    var anchor = viewYear + '-' + pad(viewMonth + 1) + '-01';
    var mRange = resolveRangeForPreset('month', anchor);
    draftStart = mRange[0];
    draftEnd = mRange[1];
  }

  function openPopover() {
    draftStart = startEl.value;
    draftEnd = endEl.value;
    picking = null;
    var d = parseYmd(draftStart) || new Date();
    viewYear = d.getFullYear();
    viewMonth = d.getMonth();
    fillMonthYearSelects();
    setDateHint('', false);
    renderCalendars();
    popover.hidden = false;
    selectedBtn.setAttribute('aria-expanded', 'true');
  }

  function closePopover() {
    popover.hidden = true;
    selectedBtn.setAttribute('aria-expanded', 'false');
    if (dateHintEl) {
      dateHintEl.hidden = true;
      dateHintEl.classList.remove('is-error');
    }
  }

  function commitDraft(andRefresh) {
    if (presetEl.value === 'custom') {
      if (!draftStart || !draftEnd || draftStart > draftEnd) {
        setDateHint('Select a valid start and end date.', true);
        return;
      }
      if (!isCustomRangeAllowed(draftStart, draftEnd)) {
        setDateHint('Custom range cannot exceed 6 months.', true);
        return;
      }
    }
    startEl.value = draftStart;
    endEl.value = draftEnd;
    updateSelectedLabel();
    closePopover();
    if (andRefresh) refreshAll();
  }

  /** null = not selected, 0 = all branches, >0 = one branch */
  function branchSelection() {
    var v = branchEl.value;
    if (v === '' || v === null || v === undefined) return null;
    var n = Number(v);
    return isFinite(n) ? n : null;
  }

  function queryParams() {
    var q = new URLSearchParams();
    q.set('preset', presetEl.value || 'month');
    q.set('start', startEl.value || '');
    q.set('end', endEl.value || '');
    var sel = branchSelection();
    if (sel !== null && sel > 0) q.set('branch_id', String(sel));
    return q;
  }

  var branchModal = document.getElementById('owner-branch-modal');
  var branchModalSelect = document.getElementById('owner-branch-modal-select');
  var branchModalError = document.getElementById('owner-branch-modal-error');
  var branchModalContinue = document.getElementById('owner-branch-modal-continue');

  function syncBranchModalOptions() {
    if (!branchModalSelect || !branchEl) return;
    branchModalSelect.innerHTML = '';
    Array.prototype.forEach.call(branchEl.options, function (opt) {
      var copy = document.createElement('option');
      copy.value = opt.value;
      copy.textContent = opt.textContent;
      branchModalSelect.appendChild(copy);
    });
    branchModalSelect.value = branchEl.value;
  }

  function openBranchModal() {
    if (!branchModal) return;
    syncBranchModalOptions();
    if (branchModalError) branchModalError.hidden = true;
    branchModal.hidden = false;
    if (branchModalSelect) {
      window.setTimeout(function () { branchModalSelect.focus(); }, 0);
    }
  }

  function closeBranchModal() {
    if (!branchModal) return;
    branchModal.hidden = true;
    if (branchModalError) branchModalError.hidden = true;
  }

  function showBranchPrompt() {
    pending = 0;
    if (applyBtn) applyBtn.disabled = false;
    if (dashRoot && dashRoot.classList.contains('is-sale-drilldown')) {
      setSaleDrilldown(false);
    }
    setTherapistsVisible(false);
    ['revenue', 'leads', 'services', 'other_data', 'therapists'].forEach(function (section) {
      setSectionLoading(section, false);
    });
    var revenueVal = document.getElementById('metric-revenue');
    var revenueDelta = document.getElementById('metric-revenue-delta');
    var revenueTarget = document.getElementById('metric-revenue-target');
    var servicesVal = document.getElementById('metric-services');
    if (revenueVal) revenueVal.textContent = '—';
    if (revenueDelta) revenueDelta.textContent = '';
    if (revenueTarget) revenueTarget.textContent = 'Target: —';
    if (servicesVal) servicesVal.textContent = '—';
    renderSaleToday({ sale_today: null });
    statusEl.textContent = 'Please select a branch first.';
    var field = document.getElementById('owner-dash-branch-field');
    if (!field || field.style.display === 'none') {
      closeBranchModal();
      return;
    }
    openBranchModal();
  }

  function applyBranchModalSelection() {
    if (!branchModalSelect) return;
    var val = branchModalSelect.value;
    if (val === '' || val === null || val === undefined) {
      if (branchModalError) branchModalError.hidden = false;
      branchModalSelect.focus();
      return;
    }
    if (branchModalError) branchModalError.hidden = true;
    branchEl.value = val;
    closeBranchModal();
    refreshAll();
  }

  function apiUrl(action) {
    var q = queryParams();
    q.set('action', action);
    return 'owner_dashboard_api.php?' + q.toString();
  }

  function setSectionLoading(section, isLoading) {
    document.querySelectorAll('.owner-section[data-section="' + section + '"]').forEach(function (el) {
      el.classList.toggle('is-loading', isLoading);
      var loader = el.querySelector('.owner-section__loader');
      var body = el.querySelector('.owner-section__body');
      if (loader) loader.setAttribute('aria-hidden', isLoading ? 'false' : 'true');
      if (body) body.hidden = isLoading;
    });
  }

  function beginLoad(section) {
    pending += 1;
    if (section) setSectionLoading(section, true);
    if (applyBtn) applyBtn.disabled = true;
    statusEl.textContent = 'Loading dashboard data…';
  }

  function endLoad(section) {
    pending = Math.max(0, pending - 1);
    if (section) setSectionLoading(section, false);
    if (pending === 0) {
      if (applyBtn) applyBtn.disabled = false;
      statusEl.textContent = errorNotes.length
        ? 'Loaded with some branch warnings.'
        : 'Updated for selected range.';
      var errEl = document.getElementById('owner-partial-errors');
      if (errEl) {
        errEl.textContent = errorNotes.length ? ('Warnings: ' + errorNotes.slice(0, 4).join(' · ')) : '';
      }
    }
  }

  function collectErrors(payload) {
    if (!payload || !Array.isArray(payload.errors)) return;
    payload.errors.forEach(function (e) {
      if (e && errorNotes.indexOf(e) === -1) errorNotes.push(String(e));
    });
  }

  function formatYmdDisplay(ymd) {
    if (!ymd || ymd.length < 10) return '';
    return ymd.slice(8, 10) + '-' + ymd.slice(5, 7) + '-' + ymd.slice(0, 4);
  }

  var saleMonthSection = document.getElementById('owner-sale-month-section');
  var saleMonthHeading = document.getElementById('owner-sale-month-heading');
  var saleMonthLoader = document.getElementById('owner-sale-month-loader');
  var saleMonthEmpty = document.getElementById('owner-sale-month-empty');
  var saleMonthError = document.getElementById('owner-sale-month-error');
  var saleMonthWrap = document.getElementById('owner-sale-month-table-wrap');
  var saleMonthBody = document.getElementById('owner-sale-month-body');
  var saleMonthBack = document.getElementById('owner-sale-month-back');
  var saleTodayOpen = document.getElementById('owner-sale-today-open');
  var saleMonthLoading = false;

  function formatSaleMonthAmount(val) {
    if (val === null || val === undefined || val === '') return '—';
    var n = Number(val);
    if (!isFinite(n)) return '—';
    return Math.round(n).toLocaleString('en-IN', { maximumFractionDigits: 0 });
  }

  function formatSaleMonthDate(ymd) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(String(ymd || ''))) return String(ymd || '');
    var parts = String(ymd).split('-');
    var d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
    if (isNaN(d.getTime())) return String(ymd);
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
  }

  function setSaleDrilldown(open) {
    if (!dashRoot) return;
    if (open && dashRoot.classList.contains('is-meta-drilldown')) {
      setMetaDrilldown(false);
    }
    dashRoot.classList.toggle('is-sale-drilldown', open);
    if (saleMonthSection) saleMonthSection.hidden = !open;
    if (!open) {
      if (saleMonthBody) saleMonthBody.innerHTML = '';
      if (saleMonthEmpty) saleMonthEmpty.hidden = true;
      if (saleMonthError) {
        saleMonthError.hidden = true;
        saleMonthError.textContent = '';
      }
      if (saleMonthWrap) saleMonthWrap.hidden = true;
      if (saleMonthLoader) saleMonthLoader.hidden = true;
    }
  }

  function renderSaleMonthRows(payload) {
    var rows = (payload && payload.rows) || [];
    var branchName = (payload && payload.branch_name) || 'Branch';
    var monthLabel = (payload && payload.month_label) || '';
    if (saleMonthHeading) {
      saleMonthHeading.textContent = monthLabel
        ? (branchName + ' — ' + monthLabel)
        : (branchName + ' — monthly sale');
    }
    if (!saleMonthBody) return;
    if (rows.length === 0) {
      saleMonthBody.innerHTML = '';
      if (saleMonthEmpty) saleMonthEmpty.hidden = false;
      if (saleMonthWrap) saleMonthWrap.hidden = true;
      return;
    }
    if (saleMonthEmpty) saleMonthEmpty.hidden = true;
    var html = '';
    var totalSale = 0;
    var totalMembership = 0;
    var totalServices = 0;
    var hasSale = false;
    var hasMembership = false;
    var hasServices = false;
    rows.forEach(function (row) {
      row = row || {};
      if (row.total_sale !== null && row.total_sale !== undefined && row.total_sale !== '') {
        totalSale += Number(row.total_sale) || 0;
        hasSale = true;
      }
      if (row.membership !== null && row.membership !== undefined && row.membership !== '') {
        totalMembership += Number(row.membership) || 0;
        hasMembership = true;
      }
      if (row.services !== null && row.services !== undefined && row.services !== '') {
        totalServices += Number(row.services) || 0;
        hasServices = true;
      }
      html += '<tr>' +
        '<td>' + formatSaleMonthDate(row.date) + '</td>' +
        '<td>' + formatSaleMonthAmount(row.total_sale) + '</td>' +
        '<td>' + formatSaleMonthAmount(row.membership) + '</td>' +
        '<td>' + formatSaleMonthAmount(row.services) + '</td>' +
        '</tr>';
    });
    html += '<tr class="leads-summary-table__total-row">' +
      '<th scope="row">TOTAL</th>' +
      '<th>' + (hasSale ? formatSaleMonthAmount(totalSale) : '—') + '</th>' +
      '<th>' + (hasMembership ? formatSaleMonthAmount(totalMembership) : '—') + '</th>' +
      '<th>' + (hasServices ? formatSaleMonthAmount(totalServices) : '—') + '</th>' +
      '</tr>';
    saleMonthBody.innerHTML = html;
    if (saleMonthWrap) saleMonthWrap.hidden = false;
  }

  function openSaleMonth() {
    var bid = Number(branchEl.value || 0);
    if (bid <= 0 || saleMonthLoading) return;
    saleMonthLoading = true;
    setSaleDrilldown(true);
    if (saleMonthLoader) saleMonthLoader.hidden = false;
    if (saleMonthEmpty) saleMonthEmpty.hidden = true;
    if (saleMonthError) {
      saleMonthError.hidden = true;
      saleMonthError.textContent = '';
    }
    if (saleMonthWrap) saleMonthWrap.hidden = true;
    if (saleMonthBody) saleMonthBody.innerHTML = '';
    if (saleMonthHeading) saleMonthHeading.textContent = 'Loading monthly sale…';
    if (statusEl) statusEl.textContent = 'Loading day-wise sale…';

    fetch(apiUrl('sale_month'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.ok) {
          throw new Error((json && json.error) || 'Could not load day-wise sale.');
        }
        renderSaleMonthRows(json);
        if (statusEl) statusEl.textContent = 'Day-wise sale loaded.';
      })
      .catch(function (err) {
        if (saleMonthError) {
          saleMonthError.hidden = false;
          saleMonthError.textContent = (err && err.message) ? String(err.message) : 'Could not load day-wise sale.';
        }
        if (statusEl) statusEl.textContent = 'Could not load day-wise sale.';
      })
      .finally(function () {
        saleMonthLoading = false;
        if (saleMonthLoader) saleMonthLoader.hidden = true;
      });
  }

  function renderSaleToday(payload) {
    var box = document.getElementById('owner-sale-today');
    var dateEl = document.getElementById('owner-sale-today-date');
    var valueEl = document.getElementById('metric-sale-today');
    var noteEl = document.getElementById('metric-sale-today-note');
    if (!box || !valueEl) return;
    var bid = Number(branchEl.value || 0);
    var today = payload && payload.sale_today ? payload.sale_today : null;
    if (bid <= 0 || !today) {
      box.hidden = true;
      valueEl.textContent = '—';
      if (dateEl) dateEl.textContent = '';
      if (noteEl) noteEl.textContent = '';
      if (dashRoot && dashRoot.classList.contains('is-sale-drilldown')) {
        setSaleDrilldown(false);
      }
      return;
    }
    box.hidden = false;
    if (dateEl) dateEl.textContent = '(' + formatYmdDisplay(today.date || '') + ')';
    if (today.total === null || today.total === undefined) {
      valueEl.textContent = '—';
      if (noteEl) noteEl.textContent = today.error || 'Unavailable';
    } else {
      valueEl.textContent = money(today.total);
      if (noteEl) noteEl.textContent = today.error || '';
    }
  }

  function renderRevenue(payload) {
    var series = (payload && payload.series) || [];
    var labels = series.map(function (r) { return r.date; });
    var values = series.map(function (r) { return Number(r.revenue || 0); });
    document.getElementById('metric-revenue').textContent = money(payload.total || 0);
    setDelta(document.getElementById('metric-revenue-delta'), payload.growth_pct);
    var targetEl = document.getElementById('metric-revenue-target');
    if (targetEl) {
      var target = payload && payload.monthly_target;
      var monthLabel = (payload && payload.monthly_target_label) ? String(payload.monthly_target_label) : '';
      var pct = payload && payload.pct_of_target;
      if (target === null || target === undefined || target === '') {
        targetEl.textContent = monthLabel ? ('Target (' + monthLabel + '): —') : 'Target: —';
      } else {
        var tTxt = 'Target' + (monthLabel ? ' (' + monthLabel + ')' : '') + ': ' + money(target);
        if (pct !== null && pct !== undefined && pct !== '') {
          tTxt += ' · ' + Number(pct).toLocaleString('en-IN', { maximumFractionDigits: 1 }) + '%';
        }
        targetEl.textContent = tTxt;
      }
    }
    renderSaleToday(payload);
    var empty = document.getElementById('owner-revenue-empty');
    empty.hidden = values.some(function (v) { return v > 0; });
    var ctx = document.getElementById('owner-revenue-chart');
    if (revenueChart) revenueChart.destroy();
    revenueChart = new Chart(ctx, {
      type: 'line',
      data: {
        labels: labels,
        datasets: [{
          label: 'Revenue',
          data: values,
          borderColor: '#244a73',
          backgroundColor: 'rgba(36,74,115,0.12)',
          fill: true,
          tension: 0.3,
          pointRadius: 2,
          borderWidth: 2
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: {
            ticks: {
              maxRotation: 0,
              autoSkip: true,
              maxTicksLimit: 8,
              callback: function (val, idx) {
                var d = labels[idx] || '';
                return d.length >= 10 ? d.slice(8, 10) + ' ' + MONTHS[Number(d.slice(5, 7)) - 1] : d;
              }
            }
          },
          y: {
            ticks: {
              callback: function (v) { return money(v); }
            }
          }
        }
      }
    });
  }

  function renderGiftCards(payload) {
    var total = Number((payload && payload.grand_total) || 0);
    var err = payload && payload.error ? String(payload.error) : '';
    var totalEl = document.getElementById('insight-gift-total');
    var errorEl = document.getElementById('owner-gift-cards-error');
    if (totalEl) totalEl.textContent = money(total);
    if (errorEl) {
      errorEl.hidden = !err;
      errorEl.textContent = err;
    }
  }

  function renderServices(payload) {
    var cats = (payload && payload.categories) || [];
    document.getElementById('metric-services').textContent = money(payload.total || 0);
    var legend = document.getElementById('owner-service-legend');
    var empty = document.getElementById('owner-service-empty');
    legend.innerHTML = '';
    document.getElementById('owner-service-total').textContent = money(payload.total || 0);
    empty.hidden = cats.length > 0;
    var labels = cats.map(function (c) { return c.name; });
    var values = cats.map(function (c) { return Number(c.amount || 0); });
    var colors = labels.map(function (_, i) { return SERVICE_COLORS[i % SERVICE_COLORS.length]; });
    cats.forEach(function (c, i) {
      var li = document.createElement('li');
      li.innerHTML = '<span class="owner-legend__swatch" style="background:' + colors[i] + '"></span>' +
        '<span>' + c.name + ' · ' + (c.pct || 0) + '% · ' + money(c.amount || 0) + '</span>';
      legend.appendChild(li);
    });
    var ctx = document.getElementById('owner-service-chart');
    if (serviceChart) serviceChart.destroy();
    serviceChart = new Chart(ctx, {
      type: 'doughnut',
      data: {
        labels: labels,
        datasets: [{
          data: values,
          backgroundColor: colors,
          borderWidth: 0
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '68%',
        plugins: { legend: { display: false } }
      }
    });
  }

  function renderCustomers(payload) {
    var uniqueEl = document.getElementById('insight-unique');
    var visitsEl = document.getElementById('insight-visits');
    if (uniqueEl) uniqueEl.textContent = intFmt(payload.unique_customers || 0);
    if (visitsEl) visitsEl.textContent = intFmt(payload.total_visits || 0);
  }

  var therapistsSection = document.getElementById('owner-therapists-section');
  var therapistsCard = document.getElementById('owner-therapists-card');
  var therapistsBody = document.getElementById('owner-therapists-body');
  var therapistsEmpty = document.getElementById('owner-therapists-empty');
  var therapistsError = document.getElementById('owner-therapists-error');
  var therapistsWrap = document.getElementById('owner-therapists-table-wrap');

  function setTherapistsVisible(visible) {
    if (!therapistsSection) return;
    therapistsSection.hidden = !visible;
    if (!visible && therapistsCard) {
      therapistsCard.classList.remove('is-loading');
    }
  }

  function renderTherapists(payload) {
    var visible = !!(payload && payload.visible);
    setTherapistsVisible(visible);
    if (!visible) return;

    var rows = (payload && payload.rows) || [];
    var totals = (payload && payload.totals) || {};
    var err = payload && payload.error ? String(payload.error) : '';

    if (therapistsError) {
      therapistsError.hidden = !err;
      therapistsError.textContent = err;
    }
    if (therapistsBody) therapistsBody.innerHTML = '';
    rows.forEach(function (row) {
      var tr = document.createElement('tr');
      [
        { val: row.stylist || '—', cls: 'leads-summary-table__location' },
        { val: intFmt(row.service_count || 0), cls: 'leads-summary-table__count' },
        { val: money(row.amount || 0), cls: 'leads-summary-table__amt' }
      ].forEach(function (cell) {
        var td = document.createElement('td');
        td.textContent = cell.val;
        td.className = cell.cls;
        tr.appendChild(td);
      });
      if (therapistsBody) therapistsBody.appendChild(tr);
    });

    var totCount = document.getElementById('owner-therapists-tot-count');
    var totAmount = document.getElementById('owner-therapists-tot-amount');
    if (totCount) {
      totCount.className = 'leads-summary-table__total-count';
      totCount.textContent = intFmt(totals.service_count || 0);
    }
    if (totAmount) {
      totAmount.className = 'leads-summary-table__total-count';
      totAmount.textContent = money(totals.amount || 0);
    }

    var hasRows = rows.length > 0;
    if (therapistsEmpty) {
      therapistsEmpty.hidden = hasRows || !!err;
      if (!hasRows && !err) {
        therapistsEmpty.textContent = 'No staff services for this range.';
      }
    }
    if (therapistsWrap) therapistsWrap.hidden = !hasRows;
  }

  function renderLeads(payload) {
    document.getElementById('leads-total-big').textContent = intFmt(payload.total || 0);
    var delta = document.getElementById('leads-total-delta');
    setDelta(delta, payload.growth_pct);
    delta.className = delta.className.replace('owner-metric__delta', 'owner-leads-total__delta');
    document.getElementById('leads-meta-count').textContent = intFmt(payload.meta_ad || 0);
    document.getElementById('leads-meta-converted').textContent = intFmt(payload.meta_ad_converted || 0);
    document.getElementById('leads-meta-converted-amount').textContent = money(payload.meta_ad_converted_amount || 0);
    document.getElementById('leads-google-count').textContent = intFmt(payload.google || 0);
    document.getElementById('leads-google-converted').textContent = intFmt(payload.google_converted || 0);
    document.getElementById('leads-google-converted-amount').textContent = money(payload.google_converted_amount || 0);
  }

  var dashRoot = document.querySelector('.owner-dash');
  var metaSummaryEl = document.getElementById('owner-meta-summary');
  var metaSummaryLoader = document.getElementById('owner-meta-summary-loader');
  var metaSummaryEmpty = document.getElementById('owner-meta-summary-empty');
  var metaSummaryWrap = document.getElementById('owner-meta-summary-table-wrap');
  var metaSummaryBody = document.getElementById('owner-meta-summary-body');
  var metaCloseBtn = document.getElementById('owner-meta-summary-close');
  var metaCardTitle = document.getElementById('owner-leads-card-title');
  var metaSpentHead = document.getElementById('owner-meta-spent-head');
  var metaTotSpent = document.getElementById('owner-meta-tot-spent');
  var metaDailyEl = document.getElementById('owner-meta-daily');
  var metaDailyBack = document.getElementById('owner-meta-daily-back');
  var metaDailyHeading = document.getElementById('owner-meta-daily-heading');
  var metaDailyLoader = document.getElementById('owner-meta-daily-loader');
  var metaDailyEmpty = document.getElementById('owner-meta-daily-empty');
  var metaDailyWrap = document.getElementById('owner-meta-daily-table-wrap');
  var metaDailyBody = document.getElementById('owner-meta-daily-body');
  var metaCacheKey = '';
  var metaCachePayload = null;
  var metaSummaryLoading = false;
  var metaDailyLoading = false;

  function showMetaBranchView() {
    if (metaDailyEl) metaDailyEl.hidden = true;
    if (metaSummaryEmpty) metaSummaryEmpty.hidden = !(metaCachePayload && (metaCachePayload.rows || []).length === 0);
    if (metaSummaryWrap) {
      metaSummaryWrap.hidden = !(metaCachePayload && (metaCachePayload.rows || []).length > 0);
    }
    if (metaCardTitle) metaCardTitle.textContent = 'Meta Ad branch wise summary';
    if (metaSummaryEl && !metaSummaryEl.hidden) {
      var sub = document.getElementById('owner-meta-summary-subtitle');
      if (sub && metaCachePayload) {
        // leave subtitle as last rendered by renderMetaSummary
      }
    }
  }

  function showMetaDailyView() {
    if (metaSummaryWrap) metaSummaryWrap.hidden = true;
    if (metaSummaryEmpty) metaSummaryEmpty.hidden = true;
    if (metaDailyEl) metaDailyEl.hidden = false;
  }

  function currentMetaCacheKey() {
    return ['spendv2', presetEl.value, startEl.value, endEl.value, branchEl.value || '0'].join('|');
  }

  function setMetaDrilldown(open) {
    if (!dashRoot) return;
    if (open && dashRoot.classList.contains('is-sale-drilldown')) {
      setSaleDrilldown(false);
    }
    dashRoot.classList.toggle('is-meta-drilldown', open);
    if (metaSummaryEl) metaSummaryEl.hidden = !open;
    if (metaCloseBtn) metaCloseBtn.hidden = !open;
    if (!open) {
      if (metaDailyEl) metaDailyEl.hidden = true;
      if (metaDailyBody) metaDailyBody.innerHTML = '';
    }
    if (metaCardTitle) {
      metaCardTitle.textContent = open
        ? 'Meta Ad branch wise summary'
        : 'Leads & Inquiries (All Channels)';
    }
  }

  function renderMetaSummary(payload) {
    var rows = (payload && payload.rows) || [];
    var totals = (payload && payload.totals) || {};
    var showSpent = !!(payload && payload.show_amount_spent);
    if (metaSpentHead) metaSpentHead.hidden = false;
    if (metaTotSpent) metaTotSpent.hidden = false;
    metaSummaryBody.innerHTML = '';
    rows.forEach(function (row) {
      var tr = document.createElement('tr');
      // Prefer server-formatted amount_spent; fall back to raw so zeros still show.
      var spentVal = '—';
      if (showSpent) {
        if (row.amount_spent != null && String(row.amount_spent) !== '') {
          spentVal = String(row.amount_spent);
        } else if (row.amount_spent_raw != null) {
          spentVal = String(row.amount_spent_raw);
        } else {
          spentVal = '0';
        }
      }
      var cells = [
        row.location || '—',
        intFmt(row.count || 0),
        intFmt(row.converted || 0),
        String(row.amount_converted != null ? row.amount_converted : '0'),
        spentVal
      ];
      cells.forEach(function (val, idx) {
        var td = document.createElement('td');
        if (idx === 1 && Number(row.branch_id || 0) > 0 && Number(row.count || 0) > 0) {
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'owner-meta-count-link';
          btn.textContent = val;
          btn.title = 'View date-wise leads';
          btn.setAttribute('data-meta-branch-id', String(row.branch_id));
          btn.setAttribute('data-meta-location', String(row.location || ''));
          td.appendChild(btn);
        } else {
          td.textContent = val;
        }
        if (idx === 0) td.className = 'leads-summary-table__location';
        if (idx === 4) td.className = 'leads-summary-table__amt';
        tr.appendChild(td);
      });
      metaSummaryBody.appendChild(tr);
    });
    document.getElementById('owner-meta-tot-count').textContent = intFmt(totals.count || 0);
    document.getElementById('owner-meta-tot-converted').textContent = intFmt(totals.converted || 0);
    document.getElementById('owner-meta-tot-amount').textContent = String(totals.amount_converted != null ? totals.amount_converted : '0');
    if (metaTotSpent) {
      metaTotSpent.textContent = showSpent
        ? String(totals.amount_spent != null && String(totals.amount_spent) !== '' ? totals.amount_spent : '0')
        : '—';
    }
    showMetaBranchView();
    metaSummaryEmpty.hidden = rows.length > 0;
    metaSummaryWrap.hidden = rows.length === 0;
    var sub = document.getElementById('owner-meta-summary-subtitle');
    if (sub) {
      var note = '';
      var spendMonth = payload && payload.spend_month ? String(payload.spend_month) : '';
      if (spendMonth) {
        note += ' · spend ' + spendMonth;
      }
      if (!showSpent) {
        note += payload && payload.error ? (' · ' + payload.error) : ' · Amount spent unavailable';
      } else if (payload && payload.error) {
        note += ' · ' + payload.error;
      }
      sub.textContent = 'Insta-Fb · ' + rangeLabel(startEl.value, endEl.value) + note;
    }
  }

  function renderMetaDaily(payload) {
    var rows = (payload && payload.rows) || [];
    var totals = (payload && payload.totals) || {};
    var location = (payload && payload.location) ? String(payload.location) : 'Location';
    if (metaDailyHeading) {
      metaDailyHeading.textContent = location + ' — date-wise leads';
    }
    if (metaCardTitle) {
      metaCardTitle.textContent = location + ' — date-wise leads';
    }
    if (metaDailyBody) metaDailyBody.innerHTML = '';
    rows.forEach(function (row) {
      var tr = document.createElement('tr');
      var cells = [
        formatSaleMonthDate(row.date),
        intFmt(row.count || 0),
        intFmt(row.converted || 0)
      ];
      cells.forEach(function (val, idx) {
        var td = document.createElement('td');
        td.textContent = val;
        if (idx === 0) td.className = 'leads-summary-table__location';
        tr.appendChild(td);
      });
      if (metaDailyBody) metaDailyBody.appendChild(tr);
    });
    var totCount = document.getElementById('owner-meta-daily-tot-count');
    var totConv = document.getElementById('owner-meta-daily-tot-converted');
    if (totCount) totCount.textContent = intFmt(totals.count || 0);
    if (totConv) totConv.textContent = intFmt(totals.converted || 0);
    if (metaDailyEmpty) {
      metaDailyEmpty.hidden = rows.length > 0;
      if (rows.length === 0) {
        metaDailyEmpty.textContent = (payload && payload.error)
          ? String(payload.error)
          : 'No leads for this location in the selected range.';
      }
    }
    if (metaDailyWrap) metaDailyWrap.hidden = rows.length === 0;
  }

  function openMetaDaily(branchId, location) {
    branchId = Number(branchId || 0);
    if (branchId <= 0 || metaDailyLoading) return;
    metaDailyLoading = true;
    showMetaDailyView();
    if (metaDailyLoader) metaDailyLoader.hidden = false;
    if (metaDailyEmpty) metaDailyEmpty.hidden = true;
    if (metaDailyWrap) metaDailyWrap.hidden = true;
    if (metaDailyBody) metaDailyBody.innerHTML = '';
    if (metaDailyHeading) {
      metaDailyHeading.textContent = (location || 'Location') + ' — date-wise leads';
    }
    if (statusEl) statusEl.textContent = 'Loading date-wise leads…';

    var q = queryParams();
    q.set('action', 'meta_daily');
    q.set('meta_branch_id', String(branchId));
    fetch('owner_dashboard_api.php?' + q.toString(), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || json.ok === false) {
          throw new Error((json && json.error) || 'Could not load date-wise leads');
        }
        renderMetaDaily(json);
        if (statusEl) statusEl.textContent = 'Date-wise leads loaded.';
      })
      .catch(function (err) {
        if (metaDailyEmpty) {
          metaDailyEmpty.hidden = false;
          metaDailyEmpty.textContent = (err && err.message) ? String(err.message) : 'Could not load date-wise leads';
        }
        if (metaDailyWrap) metaDailyWrap.hidden = true;
        if (statusEl) statusEl.textContent = 'Could not load date-wise leads.';
      })
      .finally(function () {
        metaDailyLoading = false;
        if (metaDailyLoader) metaDailyLoader.hidden = true;
      });
  }

  function openMetaSummary(forceReload) {
    setMetaDrilldown(true);
    showMetaBranchView();
    var key = currentMetaCacheKey();
    // Never reuse a cache entry that failed to load Amount spent — Meta token
    // may have been refreshed on leads.php / Meta Config since then.
    var cacheOk = !forceReload
      && metaCachePayload
      && metaCacheKey === key
      && !!metaCachePayload.show_amount_spent;
    if (cacheOk) {
      metaSummaryLoader.hidden = true;
      renderMetaSummary(metaCachePayload);
      return;
    }
    metaSummaryLoading = true;
    metaSummaryLoader.hidden = false;
    metaSummaryEmpty.hidden = true;
    metaSummaryWrap.hidden = true;
    if (metaDailyEl) metaDailyEl.hidden = true;
    fetch(apiUrl('meta_summary'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.ok) {
          throw new Error((json && json.error) || 'Could not load Meta Ad summary');
        }
        metaCacheKey = key;
        metaCachePayload = json;
        renderMetaSummary(json);
      })
      .catch(function (err) {
        metaSummaryEmpty.hidden = false;
        metaSummaryEmpty.textContent = err && err.message ? err.message : 'Could not load Meta Ad summary';
        metaSummaryWrap.hidden = true;
      })
      .finally(function () {
        metaSummaryLoading = false;
        metaSummaryLoader.hidden = true;
      });
  }

  function closeMetaSummary() {
    showMetaBranchView();
    setMetaDrilldown(false);
  }

  // After a Meta token refresh, drop any stale drill-down cache so the next
  // open always re-fetches Amount spent.
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      metaCachePayload = null;
      metaCacheKey = '';
    }
  });

  function loadSection(action, handler) {
    beginLoad(action);
    fetch(apiUrl(action), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.ok) {
          throw new Error((json && json.error) || 'Request failed');
        }
        collectErrors(json);
        handler(json);
      })
      .catch(function (err) {
        errorNotes.push(action + ': ' + (err && err.message ? err.message : 'failed'));
      })
      .finally(function () {
        endLoad(action);
      });
  }

  function refreshAll() {
    if (branchSelection() === null) {
      showBranchPrompt();
      return;
    }
    errorNotes = [];
    metaCacheKey = '';
    metaCachePayload = null;
    if (dashRoot && dashRoot.classList.contains('is-meta-drilldown')) {
      // Keep drilldown open but refresh summary for the new filters.
      openMetaSummary();
    }
    if (dashRoot && dashRoot.classList.contains('is-sale-drilldown')) {
      openSaleMonth();
    }
    ['revenue', 'leads', 'services', 'other_data'].forEach(function (section) {
      setSectionLoading(section, true);
    });
    loadSection('leads', renderLeads);
    loadSection('revenue', renderRevenue);
    loadSection('services', renderServices);

    // Other Data card: customers + gift card sale share one loader.
    beginLoad('other_data');
    var otherLeft = 2;
    function finishOther() {
      otherLeft -= 1;
      if (otherLeft <= 0) endLoad('other_data');
    }
    fetch(apiUrl('unique_customers'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.ok) {
          throw new Error((json && json.error) || 'Request failed');
        }
        collectErrors(json);
        renderCustomers(json);
      })
      .catch(function (err) {
        errorNotes.push('unique_customers: ' + (err && err.message ? err.message : 'failed'));
      })
      .finally(finishOther);
    fetch(apiUrl('gift_cards'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.ok) {
          throw new Error((json && json.error) || 'Request failed');
        }
        collectErrors(json);
        renderGiftCards(json);
      })
      .catch(function (err) {
        errorNotes.push('gift_cards: ' + (err && err.message ? err.message : 'failed'));
        var giftTotal = document.getElementById('insight-gift-total');
        if (giftTotal) giftTotal.textContent = '—';
      })
      .finally(finishOther);

    var bid = branchSelection() || 0;
    if (bid > 0) {
      setTherapistsVisible(true);
      setSectionLoading('therapists', true);
      loadSection('therapists', renderTherapists);
    } else {
      setTherapistsVisible(false);
    }
  }

  function loadBootstrap() {
    fetch(apiUrl('bootstrap'), { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (json) {
        if (!json || !json.ok) return;
        var branches = json.branches || [];
        var field = document.getElementById('owner-dash-branch-field');
        var hideSelect = !!json.hide_branch_select || branches.length <= 1;
        var current = branchEl.value;
        branchEl.innerHTML = '';
        if (hideSelect) {
          if (field) field.style.display = 'none';
          var only = branches[0];
          if (only) {
            var onlyOpt = document.createElement('option');
            onlyOpt.value = String(only.branch_id || json.default_branch_id || 0);
            onlyOpt.textContent = only.branch_name || 'Branch';
            onlyOpt.selected = true;
            branchEl.appendChild(onlyOpt);
          } else if (json.default_branch_id) {
            var defOpt = document.createElement('option');
            defOpt.value = String(json.default_branch_id);
            defOpt.selected = true;
            branchEl.appendChild(defOpt);
          }
        } else {
          if (field) field.style.display = '';
          var promptOpt = document.createElement('option');
          promptOpt.value = '';
          promptOpt.textContent = 'Select branch';
          branchEl.appendChild(promptOpt);
          if (json.show_all_option !== false) {
            var allOpt = document.createElement('option');
            allOpt.value = '0';
            allOpt.textContent = 'All Branches (' + (json.branch_count || branches.length) + ')';
            branchEl.appendChild(allOpt);
          }
          branches.forEach(function (b) {
            var opt = document.createElement('option');
            opt.value = String(b.branch_id);
            opt.textContent = b.branch_name;
            branchEl.appendChild(opt);
          });
          if (current !== '' && current != null) {
            branchEl.value = current;
          } else {
            branchEl.value = '';
          }
        }
      })
      .finally(refreshAll);
  }

  document.querySelectorAll('.owner-date__preset').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var preset = btn.getAttribute('data-preset') || 'month';
      presetEl.value = preset;
      syncPresetButtons();
      var anchor = startEl.value || toYmd(new Date());
      if (preset !== 'custom') {
        var range = resolveRangeForPreset(preset, anchor);
        draftStart = range[0];
        draftEnd = range[1];
        startEl.value = draftStart;
        endEl.value = draftEnd;
        updateSelectedLabel();
        refreshAll();
      } else {
        // Fresh custom pick: keep current dates as preview, require start→end clicks.
        picking = null;
        setDateHint('Select a start date, then an end date (max 6 months).', false);
        openPopover();
      }
    });
  });

  selectedBtn.addEventListener('click', function () {
    if (popover.hidden) openPopover();
    else closePopover();
  });
  document.getElementById('owner-date-cancel').addEventListener('click', closePopover);
  document.getElementById('owner-date-apply').addEventListener('click', function () {
    commitDraft(true);
  });
  document.getElementById('owner-cal-prev').addEventListener('click', function () {
    var d = new Date(viewYear, viewMonth - 1, 1);
    viewYear = d.getFullYear();
    viewMonth = d.getMonth();
    fillMonthYearSelects();
    syncDraftToViewedMonth();
    renderCalendars();
  });
  document.getElementById('owner-cal-next').addEventListener('click', function () {
    var d = new Date(viewYear, viewMonth + 1, 1);
    viewYear = d.getFullYear();
    viewMonth = d.getMonth();
    fillMonthYearSelects();
    syncDraftToViewedMonth();
    renderCalendars();
  });
  monthSel.addEventListener('change', function () {
    viewMonth = Number(monthSel.value);
    syncDraftToViewedMonth();
    renderCalendars();
  });
  yearSel.addEventListener('change', function () {
    viewYear = Number(yearSel.value);
    syncDraftToViewedMonth();
    renderCalendars();
  });
  document.addEventListener('click', function (e) {
    var root = document.getElementById('owner-date');
    if (popover.hidden || !root) return;
    // Calendar re-render detaches the clicked day node; don't treat that as an outside click
    // or the popover closes before the custom range can be applied.
    var t = e.target;
    if (!t || (t.isConnected === false)) return;
    if (!root.contains(t)) closePopover();
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    refreshAll();
  });
  branchEl.addEventListener('change', function () {
    if (branchSelection() !== null) closeBranchModal();
    refreshAll();
  });
  if (branchModalContinue) {
    branchModalContinue.addEventListener('click', applyBranchModalSelection);
  }
  if (branchModalSelect) {
    branchModalSelect.addEventListener('change', function () {
      if (branchModalError) branchModalError.hidden = true;
    });
    branchModalSelect.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault();
        applyBranchModalSelection();
      }
    });
  }

  var metaOpenBtn = document.getElementById('owner-meta-ad-open');
  if (metaOpenBtn) {
    metaOpenBtn.addEventListener('click', function () {
      openMetaSummary();
    });
  }
  if (metaCloseBtn) {
    metaCloseBtn.addEventListener('click', function () {
      closeMetaSummary();
    });
  }
  if (metaSummaryBody) {
    metaSummaryBody.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      var btn = t.closest('.owner-meta-count-link');
      if (!btn) return;
      e.preventDefault();
      openMetaDaily(btn.getAttribute('data-meta-branch-id'), btn.getAttribute('data-meta-location'));
    });
  }
  if (metaDailyBack) {
    metaDailyBack.addEventListener('click', function () {
      showMetaBranchView();
      if (metaCachePayload) {
        renderMetaSummary(metaCachePayload);
      }
      if (statusEl) statusEl.textContent = 'Updated for selected range.';
    });
  }
  if (saleTodayOpen) {
    saleTodayOpen.addEventListener('click', function () {
      openSaleMonth();
    });
  }
  if (saleMonthBack) {
    saleMonthBack.addEventListener('click', function () {
      setSaleDrilldown(false);
      if (statusEl) statusEl.textContent = 'Updated for selected range.';
    });
  }

  syncPresetButtons();
  updateSelectedLabel();
  loadBootstrap();
})();
</script>

<?php require __DIR__ . '/includes/layout_end.php'; ?>
