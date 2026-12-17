<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_google_ads_view_access();
require_not_accounts_role();
require_not_franchise_officer_role();
require_not_hr_manager_role();

header('Content-Type: application/json; charset=utf-8');
set_time_limit(120);

require_once __DIR__ . '/includes/google_ads_amplitude.php';

$showCallsOrganic = ((int) (current_user()['role_id'] ?? 0) === ROLE_SUPERADMIN);

$apiKey = 'e616b0354f9af02d249bfe8942463141';
$secretKey = 'dd2b761a626303a25249c9d57d6b2fb0';
$selectedPeriod = strtolower(trim((string) ($_GET['period'] ?? 'day')));
$selectedDateInput = trim((string) ($_GET['date'] ?? ''));
$bounds = google_ads_view_period_bounds($selectedPeriod, $selectedDateInput);
$startDate = $bounds['start'];
$endDate = $bounds['end'];
$selectedPeriod = $bounds['period'];
$selectedDateInput = $bounds['date'];

/** @var list<string> Fixed display order (Franchise appended at bottom) */
$visitEvents = [
    'google-Ad-Visit-Marol',
    'google-Ad-Visit-AndheriWest',
    'google-Ad-Visit-BorivaliWest',
    'google-Ad-Visit-Powai',
    'google-Ad-Visit-MulundRunwal',
    'google-Ad-Visit-Seawoods',
    'google-Ad-Visit-ThaneLodha',
    'google-Ad-Visit-VartakNagar',
    'google-Ad-Visit-Malad',
    'google-Ad-Visit-Manikonda-Hyderabad',
];

/** Custom rows: display label + Amplitude event names per column */
$customRows = [
    [
        'event' => 'Byke - Thane',
        'visit_event' => 'google-Ad-Visit-BykeThane',
        'call_event' => 'google-Ad-Call-BykeThane',
        'whatsapp_event' => 'google-Ad-Whatsapp-BykeThane',
        'organic_event' => 'Organic-Visit-BykeThane',
    ],
    [
        'event' => 'Gift Card',
        'visit_event' => 'GiftCard-MetaAd-visit',
        'call_event' => 'GiftCard-MetaAd-Add2Cart-Click',
        'whatsapp_event' => '',
        'organic_event' => 'GiftCard-Organic-Visit',
    ],
    [
        'event' => 'Byke Thane MenuPage',
        'visit_event' => 'Byke-Thane-MenuCard-Visit',
        'call_event' => 'Byke-Thane-MenuCard-Call',
        'whatsapp_event' => 'Byke-Thane-MenuCard-Whatsapp',
        'organic_event' => '',
    ],
];

/** @var list<string> Visit events shown last in the table */
$visitEventsBottom = [
    'google-Ad-Visit-Franchise',
];

if (!function_exists('curl_init')) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'cURL extension is not enabled on this server.']);
    exit;
}
if ($apiKey === 'YOUR_API_KEY' || $secretKey === 'YOUR_SECRET_KEY') {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Please set Amplitude API key and secret key in google-ads-view-api.php.']);
    exit;
}

$credentials = base64_encode($apiKey . ':' . $secretKey);

$allVisitEvents = array_merge($visitEvents, $visitEventsBottom);
$amplitudeEvents = $allVisitEvents;
foreach ($allVisitEvents as $visitEvent) {
    $callEvent = google_ads_call_event_for_visit($visitEvent);
    if ($callEvent !== null) {
        $amplitudeEvents[] = $callEvent;
    }
    $whatsappEvent = google_ads_whatsapp_event_for_visit($visitEvent);
    if ($whatsappEvent !== null) {
        $amplitudeEvents[] = $whatsappEvent;
    }
}
foreach ($customRows as $customRow) {
    foreach (['visit_event', 'call_event', 'whatsapp_event', 'organic_event'] as $ek) {
        $ev = trim((string) ($customRow[$ek] ?? ''));
        if ($ev !== '') {
            $amplitudeEvents[] = $ev;
        }
    }
    if ($showCallsOrganic) {
        $organicCallEv = google_ads_organic_call_event_for_row((string) ($customRow['event'] ?? ''));
        if ($organicCallEv !== null) {
            $amplitudeEvents[] = $organicCallEv;
        }
    }
}
foreach ($allVisitEvents as $visitEvent) {
    $organicEvent = google_ads_organic_event_for_row($visitEvent);
    if ($organicEvent !== null) {
        $amplitudeEvents[] = $organicEvent;
    }
    if ($showCallsOrganic) {
        $organicCallEvent = google_ads_organic_call_event_for_row($visitEvent);
        if ($organicCallEvent !== null) {
            $amplitudeEvents[] = $organicCallEvent;
        }
    }
}

$eventCounts = google_ads_fetch_amplitude_event_counts($amplitudeEvents, $startDate, $endDate, $credentials);

$results = [];
foreach ($visitEvents as $event) {
    $callEvent = google_ads_call_event_for_visit($event);
    $whatsappEvent = google_ads_whatsapp_event_for_visit($event);
    $organicEvent = google_ads_organic_event_for_row($event);
    $organicCallEvent = $showCallsOrganic ? google_ads_organic_call_event_for_row($event) : null;
    $results[] = [
        'event' => google_ads_event_label_with_organic($event, $organicEvent, $eventCounts),
        'count' => $eventCounts[$event] ?? 0,
        'call_event' => $callEvent,
        'call_count' => $callEvent !== null ? ($eventCounts[$callEvent] ?? 0) : null,
        'organic_call_event' => $organicCallEvent,
        'organic_call_count' => $organicCallEvent !== null ? ($eventCounts[$organicCallEvent] ?? 0) : null,
        'whatsapp_event' => $whatsappEvent,
        'whatsapp_count' => $whatsappEvent !== null ? ($eventCounts[$whatsappEvent] ?? 0) : null,
    ];
}
foreach ($customRows as $customRow) {
    $label = (string) ($customRow['event'] ?? '');
    $visitEv = (string) ($customRow['visit_event'] ?? '');
    $callEv = (string) ($customRow['call_event'] ?? '');
    $waEv = (string) ($customRow['whatsapp_event'] ?? '');
    $organicEv = trim((string) ($customRow['organic_event'] ?? ''));
    $organicEvent = $organicEv !== '' ? $organicEv : null;
    $organicCallEvent = $showCallsOrganic ? google_ads_organic_call_event_for_row($label) : null;
    $results[] = [
        'event' => google_ads_event_label_with_organic($label, $organicEvent, $eventCounts),
        'count' => $visitEv !== '' ? ($eventCounts[$visitEv] ?? 0) : 0,
        'call_event' => $callEv !== '' ? $callEv : null,
        'call_count' => $callEv !== '' ? ($eventCounts[$callEv] ?? 0) : null,
        'organic_call_event' => $organicCallEvent,
        'organic_call_count' => $organicCallEvent !== null ? ($eventCounts[$organicCallEvent] ?? 0) : null,
        'whatsapp_event' => $waEv !== '' ? $waEv : null,
        'whatsapp_count' => $waEv !== '' ? ($eventCounts[$waEv] ?? 0) : null,
    ];
}
foreach ($visitEventsBottom as $event) {
    $callEvent = google_ads_call_event_for_visit($event);
    $whatsappEvent = google_ads_whatsapp_event_for_visit($event);
    $organicEvent = google_ads_organic_event_for_row($event);
    $organicCallEvent = $showCallsOrganic ? google_ads_organic_call_event_for_row($event) : null;
    $results[] = [
        'event' => google_ads_event_label_with_organic($event, $organicEvent, $eventCounts),
        'count' => $eventCounts[$event] ?? 0,
        'call_event' => $callEvent,
        'call_count' => $callEvent !== null ? ($eventCounts[$callEvent] ?? 0) : null,
        'organic_call_event' => $organicCallEvent,
        'organic_call_count' => $organicCallEvent !== null ? ($eventCounts[$organicCallEvent] ?? 0) : null,
        'whatsapp_event' => $whatsappEvent,
        'whatsapp_count' => $whatsappEvent !== null ? ($eventCounts[$whatsappEvent] ?? 0) : null,
    ];
}

$totalVisits = 0;
$totalCalls = 0;
$totalOrganicCalls = 0;
$totalWhatsapp = 0;
$countedCallEvents = [];
$countedOrganicCallEvents = [];
$countedWaEvents = [];
foreach ($results as $row) {
    $totalVisits += (int) ($row['count'] ?? 0);
    $callEventKey = (string) ($row['call_event'] ?? '');
    if ($callEventKey !== '' && !isset($countedCallEvents[$callEventKey])) {
        $totalCalls += (int) ($row['call_count'] ?? 0);
        $countedCallEvents[$callEventKey] = true;
    }
    $organicCallEventKey = (string) ($row['organic_call_event'] ?? '');
    if ($organicCallEventKey !== '' && !isset($countedOrganicCallEvents[$organicCallEventKey])) {
        $totalOrganicCalls += (int) ($row['organic_call_count'] ?? 0);
        $countedOrganicCallEvents[$organicCallEventKey] = true;
    }
    $waEventKey = (string) ($row['whatsapp_event'] ?? '');
    if ($waEventKey !== '' && !isset($countedWaEvents[$waEventKey])) {
        $totalWhatsapp += (int) ($row['whatsapp_count'] ?? 0);
        $countedWaEvents[$waEventKey] = true;
    }
}

echo json_encode([
    'ok' => true,
    'period' => $selectedPeriod,
    'date' => $selectedDateInput,
    'start' => $startDate,
    'end' => $endDate,
    'results' => $results,
    'total' => $totalVisits,
    'total_calls' => $totalCalls,
    'total_organic_calls' => $totalOrganicCalls,
    'total_whatsapp' => $totalWhatsapp,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
