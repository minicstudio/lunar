<?php

return [

    'label' => 'Collectie',

    'plural_label' => 'Collecties',

    'form' => [
        'name' => [
            'label' => 'Naam',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Subcollecties',
            'actions' => [
                'create_child' => [
                    'label' => 'Maak Subcollectie',
                    'name' => [
                        'label' => 'Naam',
                    ],
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Aantal Kinderen',
                ],
                'name' => [
                    'label' => 'Naam',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Basisinformatie',
            'actions' => [
                'delete' => [
                    'select' => 'Doelcollectie',
                    'helper_text' => 'Kies naar welke collectie de onderliggende items van deze collectie moeten worden overgezet.',
                ],
            ],
        ],
        'products' => [
            'label' => 'Producten',
            'actions' => [
                'attach' => [
                    'label' => 'Product Toevoegen',
                    'select' => 'Product',
                ],
                'detach' => [
                    'modal' => [
                        'heading' => 'Product losmaken',
                    ],
                ],
            ],
        ],
    ],
    'nested_set_item' => [
        'more_actions' => 'Meer acties',
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Aangemaakt door de AI-assistent',
    'ai_tool' => [
        'label' => 'Collecties aanmaken',
        'summary' => [
            'parent' => 'Bovenliggende collectie',
            'visibility' => 'Webwinkel',
            'visible' => 'Zichtbaar',
            'hidden' => 'Verborgen: uitgeschakeld in elk kanaal',
            'none' => 'Geen',
            'default' => 'standaard',
            'name' => 'Naam',
            'note' => 'Opmerking',
            'when_created' => 'Bij aanmaken',
            'no_end' => 'Geen einde',
        ],
        'notes' => [
            'same_name' => '":collection" heeft al de naam van nieuwe collectie :number.',
        ],
    ],
];
