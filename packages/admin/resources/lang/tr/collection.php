<?php

return [

    'label' => 'Koleksiyon',

    'plural_label' => 'Koleksiyonlar',

    'form' => [
        'name' => [
            'label' => 'Ad',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Alt Koleksiyonlar',
            'actions' => [
                'create_child' => [
                    'label' => 'Alt Koleksiyon Oluştur',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Alt Koleksiyon Sayısı',
                ],
                'name' => [
                    'label' => 'Ad',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Temel Bilgiler',
        ],
        'products' => [
            'label' => 'Ürünler',
            'actions' => [
                'attach' => [
                    'label' => 'Ürün Ekle',
                ],
            ],
        ],
    ],
    'ai_badge' => 'YZ',
    'ai_badge_tooltip' => 'Yapay zekâ asistanı tarafından oluşturuldu',
    'ai_tool' => [
        'label' => 'Koleksiyon oluştur',
        'summary' => [
            'parent' => 'Üst koleksiyon',
            'visibility' => 'Mağaza',
            'visible' => 'Görünür',
            'hidden' => 'Gizli: tüm kanallarda devre dışı',
            'none' => 'Yok',
            'default' => 'varsayılan',
            'name' => 'Ad',
            'note' => 'Not',
            'when_created' => 'Oluşturulduğunda',
            'no_end' => 'Bitiş yok',
        ],
        'notes' => [
            'same_name' => '":collection" zaten :number numaralı yeni koleksiyonun adını taşıyor.',
        ],
    ],
];
