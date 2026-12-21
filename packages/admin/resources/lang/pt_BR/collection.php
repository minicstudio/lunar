<?php

return [

    'label' => 'Coleção',

    'plural_label' => 'Coleções',

    'form' => [
        'name' => [
            'label' => 'Nome',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Coleções filhas',
            'actions' => [
                'create_child' => [
                    'label' => 'Criar coleção filha',
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Qtd. de filhas',
                ],
                'name' => [
                    'label' => 'Nome',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Informações básicas',
        ],
        'products' => [
            'label' => 'Produtos',
            'actions' => [
                'attach' => [
                    'label' => 'Anexar produto',
                ],
            ],
        ],
    ],
    'ai_badge' => 'IA',
    'ai_badge_tooltip' => 'Criada pelo assistente de IA',
    'ai_tool' => [
        'label' => 'Criar coleções',
        'summary' => [
            'parent' => 'Coleção pai',
            'visibility' => 'Loja',
            'visible' => 'Visível',
            'hidden' => 'Oculta: desativada em todos os canais',
            'none' => 'Nenhum',
            'default' => 'padrão',
            'name' => 'Nome',
            'note' => 'Observação',
            'when_created' => 'Ao ser criado',
            'no_end' => 'Sem fim',
        ],
        'notes' => [
            'same_name' => '":collection" já tem o nome da nova coleção :number.',
        ],
    ],
];
