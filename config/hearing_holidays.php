<?php

/**
 * Offline, informational calendar data. Verified against the linked official issuances.
 * Annual maintenance: add explicit YYYY-MM-DD entries and a source reference after
 * checking the new proclamation and local issuances, then update reviewed_on/years.
 * Add each overlapping holiday as another entry in the date's list. Never copy
 * movable dates into another year or infer holidays from festivals/office closures.
 * 2027 Eid dates and additional local proclamations remain pending verification.
 * This registry is deliberately independent of KP reminder non-working-day settings.
 */
return [
    'reviewed_on' => '2026-12-13',
    'years' => [2026, 2027],
    'sources' => [
        '1006' => ['title' => 'Proclamation No. 1006, s. 2025', 'url' => 'https://lgu-godod.gov.ph/nationwide-holidays-2026/'],
        '1427' => ['title' => 'Proclamation No. 1427, s. 2026', 'url' => 'https://pco.gov.ph/news_releases/pbbm-declares-2027-regular-and-special-holidays/'],
        '1189' => ['title' => 'Proclamation No. 1189, s. 2026', 'url' => 'https://pco.gov.ph/news_releases/palace-declares-march-20-regular-holiday-nationwide-for-eidl-fitr/'],
        '1264' => ['title' => 'Proclamation No. 1264, s. 2026', 'url' => 'https://pco.gov.ph/news_releases/palace-declares-may-27-as-a-regular-holiday-for-eidl-adha-observance/'],
        '1350' => ['title' => 'Proclamation No. 1350, s. 2026', 'url' => 'https://pco.gov.ph/news_releases/president-marcos-declares-special-non-working-days-in-digos-davao-del-sur-and-general-nakar-quezon/'],
        '6380' => ['title' => 'Republic Act No. 6380', 'url' => 'https://www.csc.gov.ph/regional-offices/region-xi/regional-advisory'],
    ],
    'dates' => [
        '2026-01-01' => [['name' => 'New Year\'s Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-02-17' => [['name' => 'Chinese New Year', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-03-20' => [['name' => 'Eid\'l Fitr', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1189']],
        '2026-04-02' => [['name' => 'Maundy Thursday', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-04-03' => [['name' => 'Good Friday', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-04-04' => [['name' => 'Black Saturday', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-04-09' => [['name' => 'Araw ng Kagitingan', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-05-01' => [['name' => 'Labor Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-05-27' => [['name' => 'Eid\'l Adha', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1264']],
        '2026-06-12' => [['name' => 'Independence Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-07-01' => [['name' => 'Araw ng Davao del Sur', 'type' => 'Public holiday', 'area' => 'Davao del Sur', 'source' => '6380']],
        '2026-07-20' => [['name' => 'Padigosan Festival', 'type' => 'Special non-working holiday', 'area' => 'Digos City', 'source' => '1350']],
        '2026-08-21' => [['name' => 'Ninoy Aquino Day', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-08-31' => [['name' => 'National Heroes Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-11-01' => [['name' => 'All Saints\' Day', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-11-02' => [['name' => 'All Souls\' Day', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-11-30' => [['name' => 'Bonifacio Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-12-08' => [['name' => 'Feast of the Immaculate Conception of Mary', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-12-24' => [['name' => 'Christmas Eve', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-12-25' => [['name' => 'Christmas Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-12-30' => [['name' => 'Rizal Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2026-12-31' => [['name' => 'Last Day of the Year', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1006']],
        '2027-01-01' => [['name' => 'New Year\'s Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-02-06' => [['name' => 'Chinese New Year', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-03-25' => [['name' => 'Maundy Thursday', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-03-26' => [['name' => 'Good Friday', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-03-27' => [['name' => 'Black Saturday', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-04-09' => [['name' => 'Araw ng Kagitingan', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-05-01' => [['name' => 'Labor Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-06-12' => [['name' => 'Independence Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-07-01' => [['name' => 'Araw ng Davao del Sur', 'type' => 'Public holiday', 'area' => 'Davao del Sur', 'source' => '6380']],
        '2027-08-21' => [['name' => 'Ninoy Aquino Day', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-08-30' => [['name' => 'National Heroes Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-11-01' => [['name' => 'All Saints\' Day', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-11-02' => [['name' => 'All Souls\' Day', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-11-30' => [['name' => 'Bonifacio Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-12-08' => [['name' => 'Feast of the Immaculate Conception of Mary', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-12-24' => [['name' => 'Christmas Eve', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-12-25' => [['name' => 'Christmas Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-12-30' => [['name' => 'Rizal Day', 'type' => 'Regular holiday', 'area' => 'Philippines', 'source' => '1427']],
        '2027-12-31' => [['name' => 'Last Day of the Year', 'type' => 'Special non-working holiday', 'area' => 'Philippines', 'source' => '1427']],
    ],
];
