<?php

return [

    'label' => 'Kolekcja',

    'plural_label' => 'Kolekcje',

    'form' => [
        'name' => [
            'label' => 'Nazwa',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Podkolekcje',
            'actions' => [
                'create_child' => [
                    'label' => 'Dodaj podkolekcję',
                    'name' => [
                        'label' => 'Nazwa',
                    ],
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Liczba podkolekcji',
                ],
                'name' => [
                    'label' => 'Nazwa',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Podstawowe informacje',
            'actions' => [
                'delete' => [
                    'select' => 'Kolekcja docelowa',
                    'helper_text' => 'Wybierz kolekcję, do której mają zostać przeniesione elementy podrzędne tej kolekcji.',
                ],
            ],
        ],
        'media' => [
            'label' => 'Media',
        ],
        'products' => [
            'label' => 'Produkty',
            'actions' => [
                'attach' => [
                    'label' => 'Dołącz produkt',
                    'select' => 'Produkt',
                ],
                'detach' => [
                    'modal' => [
                        'heading' => 'Odłącz produkt',
                    ],
                ],
            ],
        ],
    ],
    'nested_set_item' => [
        'more_actions' => 'Więcej akcji',
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Utworzona przez asystenta AI',
    'ai_tool' => [
        'label' => 'Utwórz kolekcje',
        'summary' => [
            'parent' => 'Kolekcja nadrzędna',
            'visibility' => 'Sklep',
            'visible' => 'Widoczna',
            'hidden' => 'Ukryta: wyłączona we wszystkich kanałach',
            'none' => 'Brak',
            'default' => 'domyślnie',
            'name' => 'Nazwa',
            'note' => 'Uwaga',
            'when_created' => 'Przy utworzeniu',
            'no_end' => 'Bez końca',
        ],
        'notes' => [
            'same_name' => '":collection" ma już nazwę nowej kolekcji :number.',
        ],
    ],
];
