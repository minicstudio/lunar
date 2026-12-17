<?php

return [
    'label' => 'Hirdetés',
    'plural_label' => 'Hirdetések',

    'edit' => [
        'label' => 'Hirdetés szerkesztése',
    ],

    'sections' => [
        'content' => 'Banner tartalom',
        'scheduling' => 'Láthatóság és időzítés',
    ],

    'form' => [
        'text' => [
            'label' => 'Banner szöveg',
            'helper' => 'Sortörés, félkövér, dőlt és aláhúzott szöveg támogatott.',
        ],
        'link_url' => [
            'label' => 'Link URL',
        ],
        'link_label' => [
            'label' => 'Link felirat',
        ],
        'bg_color' => [
            'label' => 'Háttérszín',
        ],
        'text_color' => [
            'label' => 'Szövegszín',
        ],
        'is_closable' => [
            'label' => 'Bezárható',
            'helper' => 'Ha be van kapcsolva, a látogatók elrejthetik a bannert. A rögzített bannerek mindig láthatók maradnak.',
        ],
        'is_active' => [
            'label' => 'Aktív',
        ],
        'sort_order' => [
            'label' => 'Sorrend',
        ],
        'starts_at' => [
            'label' => 'Kezdés',
        ],
        'ends_at' => [
            'label' => 'Befejezés',
        ],
    ],

    'table' => [
        'text' => [
            'label' => 'Szöveg',
        ],
        'created_by_ai' => [
            'label' => 'MI által létrehozva',
            'badge' => 'MI',
        ],
        'is_active' => [
            'label' => 'Aktív',
        ],
        'is_closable' => [
            'label' => 'Bezárható',
        ],
        'sort_order' => [
            'label' => 'Sorrend',
        ],
        'starts_at' => [
            'label' => 'Kezdés',
        ],
        'ends_at' => [
            'label' => 'Befejezés',
        ],
    ],

    'ai_tool' => [
        'label' => 'Hirdetés létrehozása',
    ],
];
