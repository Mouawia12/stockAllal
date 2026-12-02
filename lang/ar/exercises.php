<?php

// Les exercices de Gescomm (App\Models\Exercise) : le menu "السنة المالية", sa banniere, la page des branches
return [
    'title' => 'السنة المالية',
    'current' => 'السنة الحالية',
    'current_help' => 'ما يقرؤه الوكيل الآن من Gescomm',
    'closed' => 'سنوات مغلقة',
    'years' => '{1} سنة مغلقة واحدة|{2} سنتان مغلقتان|[3,10] :count سنوات مغلقة|[11,*] :count سنة مغلقة',
    'of_branch' => 'السنوات المغلقة لفرع :branch',
    'banner' => 'أنت تتصفح السنة المالية المغلقة «:name» لفرع :branch (:from → :to). كل الصفحات تعرضها كما لو فتحت ملفها في Gescomm، و«آخر 30 يوماً» وغيرها تُحسب حتى آخر يوم فيها.',
    'back' => 'رجوع إلى السنة الحالية',
    'pill' => 'السنة المالية :name',
    'balance_closed' => 'عند قفل السنة المالية :name',
    'counts' => ':sales بون بيع، :purchases بون شراء، :payments دفعة',
    'waiting' => 'لم تصل كاملة بعد',
    'synced' => 'وصلت كاملة :time',
    'none' => 'لا توجد سنة مغلقة بعد. الوكيل 1.0.11 يرسل الأرشيف وحده.',
];
