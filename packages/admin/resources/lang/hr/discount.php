<?php

use Lunar\Models\Discount;

return [
    'plural_label' => 'Popusti',
    'label' => 'Popust',
    'form' => [
        'conditions' => [
            'heading' => 'Uvjeti',
        ],
        'buy_x_get_y' => [
            'heading' => 'Kupi X, dobij Y',
        ],
        'amount_off' => [
            'heading' => 'Iznos popusta',
        ],
        'name' => [
            'label' => 'Naziv',
        ],
        'handle' => [
            'label' => 'Identifikator',
        ],
        'starts_at' => [
            'label' => 'Datum početka',
        ],
        'ends_at' => [
            'label' => 'Datum završetka',
        ],
        'priority' => [
            'label' => 'Prioritet',
            'helper_text' => 'Popusti s višim prioritetom primjenjuju se prvi.',
            'options' => [
                'low' => [
                    'label' => 'Nizak',
                ],
                'medium' => [
                    'label' => 'Srednji',
                ],
                'high' => [
                    'label' => 'Visok',
                ],
            ],
        ],
        'stop' => [
            'label' => 'Ne primjenjuj daljnje popuste nakon ovoga',
        ],
        'coupon' => [
            'label' => 'Kupon',
            'helper_text' => 'Unesite kupon koji je potreban kako bi se popust primijenio. Ako je prazno, popust se primjenjuje automatski.',
        ],
        'max_uses' => [
            'label' => 'Maksimalan broj korištenja',
            'helper_text' => 'Ostavite prazno za neograničen broj korištenja.',
        ],
        'max_uses_per_user' => [
            'label' => 'Maksimalan broj korištenja po korisniku',
            'helper_text' => 'Ostavite prazno za neograničen broj korištenja.',
        ],
        'minimum_cart_amount' => [
            'label' => 'Minimalna vrijednost košarice',
        ],
        'min_qty' => [
            'label' => 'Količina proizvoda',
            'helper_text' => 'Odredite koliko je kvalificiranih proizvoda potrebno kako bi se popust primijenio.',
        ],
        'reward_qty' => [
            'label' => 'Broj besplatnih artikala',
            'helper_text' => 'Koliko se artikala od svakog umanjuje cijenom.',
        ],
        'max_reward_qty' => [
            'label' => 'Maksimalna količina nagrade',
            'helper_text' => 'Maksimalan broj proizvoda kojima se može odobriti popust neovisno o kriterijima.',
        ],
        'automatic_rewards' => [
            'label' => 'Automatski dodaj nagrade',
            'helper_text' => 'Uključite kako biste dodali nagradne proizvode ako se ne nalaze u košarici.',
        ],
        'free_shipping' => [
            'label' => 'Besplatna dostava',
            'helper_text' => 'S kodom kupona: sve opcije dostave su besplatne kada se kupon iskoristi. Bez koda kupona: dostava je besplatna kada je barem jedan proizvod u košarici prihvatljiv za popust. Postotak ili fiksna vrijednost mogu ostati prazni ako popust daje samo besplatnu dostavu. Svaka narudžba isporučena na ovaj način računa se kao jedno korištenje.',
        ],
    ],
    'table' => [
        'name' => [
            'label' => 'Naziv',
        ],
        'created_by_ai' => [
            'label' => 'Izradila umjetna inteligencija',
            'badge' => 'AI',
        ],
        'status' => [
            'label' => 'Status',
            Discount::ACTIVE => [
                'label' => 'Aktivan',
            ],
            Discount::PENDING => [
                'label' => 'Na čekanju',
            ],
            Discount::EXPIRED => [
                'label' => 'Istekao',
            ],
            Discount::SCHEDULED => [
                'label' => 'Zakazan',
            ],
        ],
        'type' => [
            'label' => 'Tip',
        ],
        'starts_at' => [
            'label' => 'Datum početka',
        ],
        'ends_at' => [
            'label' => 'Datum završetka',
        ],
    ],
    'pages' => [
        'availability' => [
            'label' => 'Dostupnost',
        ],
        'limitations' => [
            'label' => 'Ograničenja',
        ],
    ],
    'relationmanagers' => [
        'collections' => [
            'title' => 'Kolekcije',
            'description' => 'Odaberite na koje kolekcije ovaj popust treba biti ograničen.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj kolekciju',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Naziv',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Ograničenje',
                    ],
                    'exclusion' => [
                        'label' => 'Isključenje',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograničenje',
                        ],
                        'exclusion' => [
                            'label' => 'Isključenje',
                        ],
                    ],
                ],
            ],
        ],
        'brands' => [
            'title' => 'Brendovi',
            'description' => 'Odaberite na koje brendove ovaj popust treba biti ograničen.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj brend',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Naziv',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Ograničenje',
                    ],
                    'exclusion' => [
                        'label' => 'Izuzetak',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograničenje',
                        ],
                        'exclusion' => [
                            'label' => 'Izuzetak',
                        ],
                    ],
                ],
            ],
        ],
        'products' => [
            'title' => 'Proizvodi',
            'description' => 'Odaberite na koje proizvode ovaj popust treba biti ograničen.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj proizvod',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Naziv',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Ograničenje',
                    ],
                    'exclusion' => [
                        'label' => 'Izuzetak',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograničenje',
                        ],
                        'exclusion' => [
                            'label' => 'Izuzetak',
                        ],
                    ],
                ],
            ],
        ],
        'rewards' => [
            'title' => 'Nagradni proizvodi',
            'description' => 'Odaberite koji se proizvodi umanjuju popustom kada se nalaze u košarici i kada su gore navedeni uvjeti ispunjeni.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj proizvod',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Naziv',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Ograničenje',
                    ],
                    'exclusion' => [
                        'label' => 'Izuzetak',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograničenje',
                        ],
                        'exclusion' => [
                            'label' => 'Izuzetak',
                        ],
                    ],
                ],
            ],
        ],
        'conditions' => [
            'title' => 'Uvjeti proizvoda',
            'description' => 'Odaberite proizvode koji su potrebni kako bi se popust primijenio.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj proizvod',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Naziv',
                ],
                'type' => [
                    'label' => 'Tip',
                    'limitation' => [
                        'label' => 'Ograničenje',
                    ],
                    'exclusion' => [
                        'label' => 'Izuzetak',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograničenje',
                        ],
                        'exclusion' => [
                            'label' => 'Izuzetak',
                        ],
                    ],
                ],
            ],
        ],
        'productvariants' => [
            'title' => 'Varijante proizvoda',
            'description' => 'Odaberite na koje varijante proizvoda ovaj popust treba biti ograničen.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj varijantu proizvoda',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Naziv',
                ],
                'sku' => [
                    'label' => 'SKU',
                ],
                'values' => [
                    'label' => 'Opcija(e)',
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograničenje',
                        ],
                        'exclusion' => [
                            'label' => 'Izuzetak',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'ai_tool' => [
        'label' => 'Izradi popust',
        'summary' => [
            'default' => 'zadano',
            'none' => 'Nema',
            'unlimited' => 'Neograničeno',
            'starts_at' => 'Početak',
            'ends_at' => 'Kraj',
            'when_created' => 'Pri izradi',
            'no_end' => 'Bez kraja',
            'all_customers' => 'Svi kupci',
            'limitations' => 'Ograničenja',
            'exclusions' => 'Isključenja',
        ],
    ],
];
