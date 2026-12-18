<?php

return [

    'label' => 'Колекция',

    'plural_label' => 'Колекции',

    'form' => [
        'name' => [
            'label' => 'Име',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Подколекции',
            'actions' => [
                'create_child' => [
                    'label' => 'Създаване на подколекция',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Брой подколекции',
                ],
                'name' => [
                    'label' => 'Име',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Основна информация',
        ],
        'products' => [
            'label' => 'Продукти',
            'actions' => [
                'attach' => [
                    'label' => 'Добавяне на продукт',
                ],
            ],
        ],
    ],
    'ai_badge' => 'ИИ',
    'ai_badge_tooltip' => 'Създадено от ИИ асистента',
    'ai_tool' => [
        'label' => 'Създаване на колекции',
        'summary' => [
            'parent' => 'Родителска колекция',
            'visibility' => 'Онлайн магазин',
            'visible' => 'Видима',
            'hidden' => 'Скрита: изключена във всички канали',
            'none' => 'Няма',
            'default' => 'по подразбиране',
            'name' => 'Име',
            'note' => 'Бележка',
            'when_created' => 'При създаване',
            'no_end' => 'Без край',
        ],
        'notes' => [
            'same_name' => '":collection" вече има името на новата колекция :number.',
        ],
    ],
];
