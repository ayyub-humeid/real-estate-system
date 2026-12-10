<?php

return [
    'group' => 'التقارير',
    'download' => 'تنزيل CSV',
    'empty' => 'لا توجد بيانات لهذه المحددات.',
    'row_count' => ':count صف|:count صفوف',
    'filters' => [
        'property' => 'العقار',
        'all_properties' => 'كل العقارات',
        'from' => 'من',
        'to' => 'إلى',
    ],
    'collections' => [
        'title' => 'التحصيلات',
        'subheading' => 'المبالغ المستلمة من العملاء شهريًا بعد خصم المرتجعات.',
    ],
    'receivables' => [
        'title' => 'الأرصدة المستحقة',
        'subheading' => 'ما دُفع وما تبقّى على كل عقد بيع أو إيجار نشط.',
    ],
    'inventory' => [
        'title' => 'جرد الوحدات',
        'subheading' => 'عدد الوحدات في كل حالة لكل عقار حتى اليوم.',
    ],
    'expenses' => [
        'title' => 'ملخص المصروفات',
        'subheading' => 'المصروفات المدفوعة حسب العقار والتصنيف.',
    ],
    'columns' => [
        'month' => 'الشهر',
        'currency' => 'العملة',
        'payments' => 'عدد الدفعات',
        'received' => 'المستلم',
        'refunded' => 'المرتجع',
        'net' => 'الصافي',
        'contract' => 'العقد',
        'type' => 'النوع',
        'customer' => 'العميل',
        'property' => 'العقار',
        'unit' => 'الوحدة',
        'value' => 'القيمة المجدولة',
        'collected' => 'المحصّل',
        'outstanding' => 'المتبقي',
        'overdue' => 'المتأخر',
        'units' => 'الوحدات',
        'category' => 'التصنيف',
        'expenses' => 'العدد',
        'total' => 'الإجمالي',
    ],
    'totals' => [
        'net' => 'صافي التحصيل (:currency)',
        'outstanding' => 'المتبقي (:currency)',
        'overdue' => 'المتأخر (:currency)',
        'units' => 'كل الوحدات',
        'spent' => 'إجمالي المدفوع (:currency)',
    ],
];
