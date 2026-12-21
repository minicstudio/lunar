<?php

return [

    'label' => 'Коллекц',

    'plural_label' => 'Коллекцүүд',

    'form' => [
        'name' => [
            'label' => 'Нэр',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Дэд коллекцүүд',
            'actions' => [
                'create_child' => [
                    'label' => 'Дэд коллекц үүсгэх',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Дэд коллекцийн тоо',
                ],
                'name' => [
                    'label' => 'Нэр',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Үндсэн мэдээлэл',
        ],
        'products' => [
            'label' => 'Бүтээгдэхүүнүүд',
            'actions' => [
                'attach' => [
                    'label' => 'Бүтээгдэхүүн холбох',
                ],
            ],
        ],
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Хиймэл оюун ухааны туслах үүсгэсэн',
    'ai_tool' => [
        'label' => 'Коллекц үүсгэх',
        'summary' => [
            'parent' => 'Эх коллекц',
            'visibility' => 'Дэлгүүр',
            'visible' => 'Харагдана',
            'hidden' => 'Нуугдсан: бүх сувагт идэвхгүй',
            'none' => 'Байхгүй',
            'default' => 'үндсэн',
            'name' => 'Нэр',
            'note' => 'Тэмдэглэл',
            'when_created' => 'Үүсгэх үед',
            'no_end' => 'Дуусах хугацаагүй',
        ],
        'notes' => [
            'same_name' => '":collection" аль хэдийн шинэ коллекц :number-ийн нэртэй байна.',
        ],
    ],
];
