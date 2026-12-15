<?php

use Lunar\Models\Discount;

return [
    'plural_label' => 'Reduceri',
    'label' => 'Reducere',
    'notifications' => [
        'fixed_value_requires_minimum_cart_amount' => 'O reducere cu valoare fixă necesită o valoare minimă a coșului. Vă rugăm să setați o valoare minimă a coșului înainte de salvare.',
        'minimum_cart_amount_below_fixed_value' => 'Valoarea minimă a coșului nu poate fi mai mică decât valoarea fixă a reducerii.',
    ],
    'form' => [
        'conditions' => [
            'heading' => 'Condiții',
        ],
        'buy_x_get_y' => [
            'heading' => 'Cumperi X, primești Y',
        ],
        'amount_off' => [
            'heading' => 'Reducere sumă',
        ],
        'advanced_amount_off' => [
            'heading' => 'Reducere avansată sumă',
        ],
        'type' => [
            'label' => 'Tip',
            'options' => [
                'buy_x_get_y' => [
                    'label' => 'Cumperi X, primești Y',
                ],
                'amount_off' => [
                    'label' => 'Reducere sumă',
                ],
                'advanced_amount_off' => [
                    'label' => 'Reducere avansată sumă',
                ],
            ],
        ],
        'name' => [
            'label' => 'Nume',
        ],
        'handle' => [
            'label' => 'Identificator',
        ],
        'starts_at' => [
            'label' => 'Data de început',
        ],
        'ends_at' => [
            'label' => 'Data de sfârșit',
        ],
        'priority' => [
            'label' => 'Prioritate',
            'helper_text' => 'Reducerile cu prioritate mai mare vor fi aplicate primele.',
            'options' => [
                'low' => [
                    'label' => 'Scăzută',
                ],
                'medium' => [
                    'label' => 'Mediu',
                ],
                'high' => [
                    'label' => 'Ridicată',
                ],
            ],
        ],
        'stop' => [
            'label' => 'Oprește aplicarea altor reduceri după aceasta',
        ],
        'coupon' => [
            'label' => 'Cupon',
            'helper_text' => 'Introduceți cuponul necesar pentru aplicarea reducerii; dacă este lăsat gol, se aplică automat.',
        ],
        'max_uses' => [
            'label' => 'Utilizări maxime',
            'helper_text' => 'Lăsați gol pentru utilizări nelimitate.',
        ],
        'max_uses_per_user' => [
            'label' => 'Utilizări maxime per utilizator',
            'helper_text' => 'Lăsați gol pentru utilizări nelimitate.',
        ],
        'minimum_cart_amount' => [
            'label' => 'Valoare minimă coș',
        ],
        'min_qty' => [
            'label' => 'Cantitate produs',
            'helper_text' => 'Stabiliți câte produse eligibile sunt necesare pentru aplicarea reducerii.',
        ],
        'reward_qty' => [
            'label' => 'Nr. articole gratuite',
            'helper_text' => 'Câte unități din fiecare articol sunt reduse.',
        ],
        'max_reward_qty' => [
            'label' => 'Cantitate maximă recompensă',
            'helper_text' => 'Numărul maxim de produse ce pot fi reduse, indiferent de criterii.',
        ],
        'automatic_rewards' => [
            'label' => 'Adaugă automat recompense',
            'helper_text' => 'Activați pentru a adăuga produse-recompensă când nu sunt în coș.',
        ],
        'fixed_value' => [
            'label' => 'Valoare fixă',
            'helper_text' => 'Cu un cod de cupon, reducerea este aplicată la nivelul coșului. Fără cod de cupon, suma este scăzută automat din fiecare linie eligibilă — dar numai dacă rămâne cel puțin procentul minim configurat din preț; altfel reducerea nu se aplică deloc.',
        ],
        'percentage' => [
            'label' => 'Procent',
        ],
        'free_shipping' => [
            'label' => 'Livrare gratuită',
            'helper_text' => 'Cu cod de cupon: toate metodele de livrare sunt gratuite când cuponul este folosit. Fără cod de cupon: dacă în coș există cel puțin un produs eligibil pentru reducere. Procentul sau valoarea fixă pot rămâne goale dacă reducerea oferă doar livrare gratuită. Fiecare comandă livrată astfel contează ca o utilizare.',
        ],
    ],
    'table' => [
        'name' => [
            'label' => 'Nume',
        ],
        'created_by_ai' => [
            'label' => 'Creată de AI',
            'badge' => 'AI',
        ],
        'status' => [
            'label' => 'Stare',
            Discount::ACTIVE => [
                'label' => 'Activă',
            ],
            Discount::PENDING => [
                'label' => 'În așteptare',
            ],
            Discount::EXPIRED => [
                'label' => 'Expirată',
            ],
            Discount::SCHEDULED => [
                'label' => 'Programată',
            ],
        ],
        'type' => [
            'label' => 'Tip',
        ],
        'starts_at' => [
            'label' => 'Data de început',
        ],
        'ends_at' => [
            'label' => 'Data de sfârșit',
        ],
        'created_at' => [
            'label' => 'Creat la',
        ],
        'coupon' => [
            'label' => 'Cupon',
        ],
    ],
    'pages' => [
        'availability' => [
            'label' => 'Disponibilitate',
        ],
        'edit' => [
            'title' => 'Informații de bază',
        ],
        'limitations' => [
            'label' => 'Limitări',
        ],
    ],
    'relationmanagers' => [
        'collections' => [
            'title' => 'Colecții',
            'description' => 'Selectați colecțiile la care se limitează această reducere.',
            'actions' => [
                'attach' => [
                    'label' => 'Atașează colecție',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Limitare',
                    ],
                    'exclusion' => [
                        'label' => 'Excludere',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitare',
                        ],
                        'exclusion' => [
                            'label' => 'Excludere',
                        ],
                    ],
                ],
            ],
        ],
        'customers' => [
            'title' => 'Clienți',
            'description' => 'Selectați clienții la care se limitează această reducere.',
            'actions' => [
                'attach' => [
                    'label' => 'Atașează client',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
            ],
        ],
        'brands' => [
            'title' => 'Mărci',
            'description' => 'Selectați mărcile la care se limitează această reducere.',
            'actions' => [
                'attach' => [
                    'label' => 'Atașează marcă',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Limitare',
                    ],
                    'exclusion' => [
                        'label' => 'Excludere',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitare',
                        ],
                        'exclusion' => [
                            'label' => 'Excludere',
                        ],
                    ],
                ],
            ],
        ],
        'products' => [
            'title' => 'Produse',
            'description' => 'Selectați produsele la care se limitează această reducere.',
            'actions' => [
                'attach' => [
                    'label' => 'Adaugă produs',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Limitare',
                    ],
                    'exclusion' => [
                        'label' => 'Excludere',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitare',
                        ],
                        'exclusion' => [
                            'label' => 'Excludere',
                        ],
                    ],
                ],
            ],
        ],
        'rewards' => [
            'title' => 'Recompense',
            'description' => 'Selectați produsele care vor fi reduse dacă sunt în coș și sunt îndeplinite condițiile de mai sus.',
            'actions' => [
                'attach' => [
                    'label' => 'Adaugă recompensă',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Limitare',
                    ],
                    'exclusion' => [
                        'label' => 'Excludere',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitare',
                        ],
                        'exclusion' => [
                            'label' => 'Excludere',
                        ],
                    ],
                ],
            ],
        ],
        'conditions' => [
            'title' => 'Condiții',
            'description' => 'Selectați condițiile necesare pentru aplicarea reducerii.',
            'actions' => [
                'attach' => [
                    'label' => 'Adaugă condiție',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Limitare',
                    ],
                    'exclusion' => [
                        'label' => 'Excludere',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitare',
                        ],
                        'exclusion' => [
                            'label' => 'Excludere',
                        ],
                    ],
                ],
            ],
        ],
        'productvariants' => [
            'title' => 'Variante de produs',
            'description' => 'Selectați variantele de produs la care se limitează această reducere.',
            'actions' => [
                'attach' => [
                    'label' => 'Adaugă variantă de produs',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nume',
                ],
                'sku' => [
                    'label' => 'Cod stoc intern (SKU)',
                ],
                'values' => [
                    'label' => 'Opțiune(i)',
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitare',
                        ],
                        'exclusion' => [
                            'label' => 'Excludere',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'ai_tool' => [
        'label' => 'Creare reducere',
        'summary' => [
            'default' => 'implicit',
            'none' => 'Fără',
            'unlimited' => 'Nelimitat',
            'starts_at' => 'Începe',
            'ends_at' => 'Se termină',
            'when_created' => 'La creare',
            'no_end' => 'Fără sfârșit',
            'all_customers' => 'Toți clienții',
            'limitations' => 'Limitări',
            'exclusions' => 'Excluderi',
        ],
    ],
];
