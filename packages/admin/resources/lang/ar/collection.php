<?php

return [

    'label' => 'تشكيلة',

    'plural_label' => 'التشكيلات',

    'form' => [
        'name' => [
            'label' => 'الاسم',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'التشكيلات الفرعية',
            'actions' => [
                'create_child' => [
                    'label' => 'إنشاء تشكيلة فرعية',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'عدد التشكيلات الفرعية',
                ],
                'name' => [
                    'label' => 'الاسم',
                ],
            ],
        ],
        'edit' => [
            'label' => 'المعلومات الأساسية',
        ],
        'products' => [
            'label' => 'المنتجات',
            'actions' => [
                'attach' => [
                    'label' => 'إرفاق منتج',
                ],
            ],
        ],
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'أنشأه مساعد الذكاء الاصطناعي',
    'ai_tool' => [
        'label' => 'إنشاء تشكيلات',
        'summary' => [
            'parent' => 'التشكيلة الأم',
            'visibility' => 'واجهة المتجر',
            'visible' => 'مرئية',
            'hidden' => 'مخفية: معطلة في كل القنوات',
            'none' => 'لا يوجد',
            'default' => 'افتراضي',
            'name' => 'الاسم',
            'note' => 'ملاحظة',
            'when_created' => 'عند الإنشاء',
            'no_end' => 'بلا نهاية',
        ],
        'notes' => [
            'same_name' => '":collection" تحمل بالفعل اسم التشكيلة الجديدة :number.',
        ],
    ],
];
