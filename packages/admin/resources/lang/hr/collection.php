<?php

return [

    'label' => 'Kolekcija',

    'plural_label' => 'Kolekcije',

    'form' => [
        'name' => [
            'label' => 'Naziv',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Podređene kolekcije',
            'actions' => [
                'create_child' => [
                    'label' => 'Stvori podređenu kolekciju',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Broj podređenih',
                ],
                'name' => [
                    'label' => 'Naziv',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Osnovni podaci',
        ],
        'media' => [
            'label' => 'Mediji',
        ],
        'products' => [
            'label' => 'Proizvodi',
            'actions' => [
                'attach' => [
                    'label' => 'Pridruži proizvod',
                ],
            ],
        ],
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Izradio AI asistent',
    'ai_tool' => [
        'label' => 'Izradi kolekcije',
        'summary' => [
            'parent' => 'Nadređena kolekcija',
            'visibility' => 'Trgovina',
            'visible' => 'Vidljivo',
            'hidden' => 'Skriveno: onemogućeno u svim kanalima',
            'none' => 'Nema',
            'default' => 'zadano',
            'name' => 'Naziv',
            'note' => 'Napomena',
            'when_created' => 'Pri izradi',
            'no_end' => 'Bez kraja',
        ],
        'notes' => [
            'same_name' => '":collection" već ima naziv nove kolekcije :number.',
        ],
    ],
];
