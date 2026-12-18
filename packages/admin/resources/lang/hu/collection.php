<?php

return [

    'label' => 'Gyűjtemény',

    'plural_label' => 'Gyűjtemények',

    'form' => [
        'name' => [
            'label' => 'Név',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Gyermek gyűjtemények',
            'actions' => [
                'create_child' => [
                    'label' => 'Gyermek gyűjtemény létrehozása',
                    'name' => [
                        'label' => 'Név',
                    ],
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Gyermekek száma',
                ],
                'name' => [
                    'label' => 'Név',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Alapvető információk',
            'actions' => [
                'delete' => [
                    'select' => 'Célgyűjtemény',
                    'helper_text' => 'Válassza ki, hogy a gyűjtemény gyermekei melyik gyűjteménybe legyenek áthelyezve.',
                ],
            ],
        ],
        'products' => [
            'label' => 'Termékek',
            'actions' => [
                'attach' => [
                    'label' => 'Termék csatolása',
                    'select' => 'Termék',
                ],
                'detach' => [
                    'modal' => [
                        'heading' => 'Termék leválasztása',
                    ],
                ],
            ],
        ],
    ],
    'nested_set_item' => [
        'more_actions' => 'További műveletek',
    ],
    'ai_badge' => 'MI',
    'ai_badge_tooltip' => 'Az MI asszisztens hozta létre',
    'ai_tool' => [
        'label' => 'Gyűjtemények létrehozása',
        'summary' => [
            'parent' => 'Szülő gyűjtemény',
            'visibility' => 'Webáruház',
            'visible' => 'Látható',
            'hidden' => 'Rejtett: minden csatornán letiltva',
            'none' => 'Nincs',
            'default' => 'alapértelmezett',
            'name' => 'Név',
            'note' => 'Megjegyzés',
            'when_created' => 'Létrehozáskor',
            'no_end' => 'Nincs vége',
        ],
        'notes' => [
            'same_name' => '":collection" már viseli a(z) :number számú új gyűjtemény nevét.',
        ],
    ],
];
