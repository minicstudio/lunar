<?php

return [

    'label' => 'Collection',

    'plural_label' => 'Collections',

    'form' => [
        'name' => [
            'label' => 'Name',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Child Collections',
            'actions' => [
                'create_child' => [
                    'label' => 'Create Child Collection',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'No. Children',
                ],
                'name' => [
                    'label' => 'Name',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Basic Information',
        ],
        'products' => [
            'label' => 'Products',
            'actions' => [
                'attach' => [
                    'label' => 'Attach Product',
                ],
            ],
        ],
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'ایجادشده توسط دستیار هوش مصنوعی',
    'ai_tool' => [
        'label' => 'ایجاد مجموعه‌ها',
        'summary' => [
            'parent' => 'مجموعه والد',
            'visibility' => 'فروشگاه',
            'visible' => 'قابل مشاهده',
            'hidden' => 'پنهان: در همه کانال‌ها غیرفعال',
            'none' => 'هیچ',
            'default' => 'پیش‌فرض',
            'name' => 'نام',
            'note' => 'یادداشت',
            'when_created' => 'هنگام ایجاد',
            'no_end' => 'بدون پایان',
        ],
        'notes' => [
            'same_name' => '":collection" از قبل نام مجموعه جدید :number را دارد.',
        ],
    ],
];
