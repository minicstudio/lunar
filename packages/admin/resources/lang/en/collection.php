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
                    'name' => [
                        'label' => 'Name',
                    ],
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
            'actions' => [
                'delete' => [
                    'select' => 'Target collection',
                    'helper_text' => 'Choose which collection the children of this collection should be transferred to.',
                ],
            ],
        ],
        'products' => [
            'label' => 'Products',
            'actions' => [
                'attach' => [
                    'label' => 'Attach Product',
                    'select' => 'Product',
                ],
                'detach' => [
                    'modal' => [
                        'heading' => 'Detach Product',
                    ],
                ],
            ],
        ],
    ],
    'nested_set_item' => [
        'more_actions' => 'More Actions',
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Created by the AI assistant',
    'ai_tool' => [
        'label' => 'Create collections',
        'summary' => [
            'parent' => 'Parent collection',
            'visibility' => 'Storefront',
            'visible' => 'Visible',
            'hidden' => 'Hidden: disabled in every channel',
            'none' => 'None',
            'default' => 'default',
            'name' => 'Name',
            'note' => 'Note',
            'when_created' => 'When created',
            'no_end' => 'No end',
        ],
        'notes' => [
            'same_name' => '":collection" already has the name of new collection :number.',
        ],
    ],
];
