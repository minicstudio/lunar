<?php

return [

    'label' => 'Sammlung',

    'plural_label' => 'Sammlungen',

    'form' => [
        'name' => [
            'label' => 'Name',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Untergeordnete Sammlungen',
            'actions' => [
                'create_child' => [
                    'label' => 'Untergeordnete Sammlung erstellen',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Anzahl der Untergeordneten',
                ],
                'name' => [
                    'label' => 'Name',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Grundinformation',
        ],
        'media' => [
            'label' => 'Medien',
        ],
        'products' => [
            'label' => 'Produkte',
            'actions' => [
                'attach' => [
                    'label' => 'Produkt zuordnen',
                ],
            ],
        ],
    ],
    'ai_badge' => 'KI',
    'ai_badge_tooltip' => 'Vom KI-Assistenten erstellt',
    'ai_tool' => [
        'label' => 'Sammlungen erstellen',
        'summary' => [
            'parent' => 'Übergeordnete Sammlung',
            'visibility' => 'Shop',
            'visible' => 'Sichtbar',
            'hidden' => 'Ausgeblendet: in allen Kanälen deaktiviert',
            'none' => 'Keine',
            'default' => 'Standard',
            'name' => 'Name',
            'note' => 'Hinweis',
            'when_created' => 'Bei Erstellung',
            'no_end' => 'Kein Ende',
        ],
        'notes' => [
            'same_name' => '":collection" hat bereits den Namen der neuen Sammlung :number.',
        ],
    ],
];
