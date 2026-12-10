<?php

return [
    'group' => 'Reports',
    'download' => 'Download CSV',
    'empty' => 'Nothing to show for these filters.',
    'row_count' => ':count row|:count rows',
    'filters' => [
        'property' => 'Property',
        'all_properties' => 'All properties',
        'from' => 'From',
        'to' => 'To',
    ],
    'collections' => [
        'title' => 'Collections',
        'subheading' => 'Money received from customers each month, after refunds.',
    ],
    'receivables' => [
        'title' => 'Open balances',
        'subheading' => 'What each active sale and rental contract has paid and still owes.',
    ],
    'inventory' => [
        'title' => 'Unit inventory',
        'subheading' => 'Units in each state, by property, as of today.',
    ],
    'expenses' => [
        'title' => 'Expenses summary',
        'subheading' => 'Paid expenses by property and category.',
    ],
    'columns' => [
        'month' => 'Month',
        'currency' => 'Currency',
        'payments' => 'Payments',
        'received' => 'Received',
        'refunded' => 'Refunded',
        'net' => 'Net',
        'contract' => 'Contract',
        'type' => 'Type',
        'customer' => 'Customer',
        'property' => 'Property',
        'unit' => 'Unit',
        'value' => 'Scheduled value',
        'collected' => 'Collected',
        'outstanding' => 'Outstanding',
        'overdue' => 'Overdue',
        'units' => 'Units',
        'category' => 'Category',
        'expenses' => 'Count',
        'total' => 'Total',
    ],
    'totals' => [
        'net' => 'Net collected (:currency)',
        'outstanding' => 'Outstanding (:currency)',
        'overdue' => 'Overdue (:currency)',
        'units' => 'All units',
        'spent' => 'Total paid (:currency)',
    ],
];
