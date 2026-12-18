<?php

return [

    'label' => 'Colecție',

    'plural_label' => 'Colecții',

    'form' => [
        'name' => [
            'label' => 'Nume',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Colecții copil',
            'actions' => [
                'create_child' => [
                    'label' => 'Creează colecție copil',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Nr. copii',
                ],
                'name' => [
                    'label' => 'Nume',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Informații de bază',
        ],
        'products' => [
            'label' => 'Produse',
            'actions' => [
                'attach' => [
                    'label' => 'Atașează produs',
                ],
            ],
        ],
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Creată de asistentul AI',
    'ai_tool' => [
        'label' => 'Creare colecții',
        'summary' => [
            'parent' => 'Colecție părinte',
            'visibility' => 'Magazin',
            'visible' => 'Vizibilă',
            'hidden' => 'Ascunsă: dezactivată în toate canalele',
            'none' => 'Fără',
            'default' => 'implicit',
            'name' => 'Nume',
            'note' => 'Notă',
            'when_created' => 'La creare',
            'no_end' => 'Fără sfârșit',
        ],
        'notes' => [
            'same_name' => '":collection" are deja numele noii colecții :number.',
        ],
    ],
];
