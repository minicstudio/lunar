<?php

use Lunar\Models\Discount;

return [
    'plural_label' => 'Rabaty',
    'label' => 'Rabat',
    'form' => [
        'conditions' => [
            'heading' => 'Warunki',
        ],
        'buy_x_get_y' => [
            'heading' => 'Kup X, Zdobądź Y',
        ],
        'amount_off' => [
            'heading' => 'Kwota zniżki',
        ],
        'name' => [
            'label' => 'Nazwa',
        ],
        'handle' => [
            'label' => 'Slug',
        ],
        'starts_at' => [
            'label' => 'Data rozpoczęcia',
        ],
        'ends_at' => [
            'label' => 'Data zakończenia',
        ],
        'priority' => [
            'label' => 'Priorytet',
            'helper_text' => 'Rabaty o wyższym priorytecie będą stosowane jako pierwsze.',
            'options' => [
                'low' => [
                    'label' => 'Niski',
                ],
                'medium' => [
                    'label' => 'Średni',
                ],
                'high' => [
                    'label' => 'Wysoki',
                ],
            ],
        ],
        'stop' => [
            'label' => 'Zatrzymaj inne rabaty po zastosowaniu tego',
        ],
        'coupon' => [
            'label' => 'Kupon',
            'helper_text' => 'Wprowadź kupon wymagany do zastosowania rabatu. Pole puste oznacza, że zostanie on zastosowany automatycznie.',
        ],
        'max_uses' => [
            'label' => 'Maksymalna liczba użyć',
            'helper_text' => 'Pozostaw puste dla nieograniczonej liczby użyć.',
        ],
        'max_uses_per_user' => [
            'label' => 'Maksymalna liczba użyć na użytkownika',
            'helper_text' => 'Pozostaw puste dla nieograniczonej liczby użyć.',
        ],
        'minimum_cart_amount' => [
            'label' => 'Minimalna kwota koszyka',
        ],
        'min_qty' => [
            'label' => 'Minimalna ilość produktów',
            'helper_text' => 'Minimalna ilość produktów, które muszą być w koszyku, aby rabat mógł zostać zastosowany.',
        ],
        'reward_qty' => [
            'label' => 'Ilość zrabatowanych produktów',
            'helper_text' => 'Ile sztuk każdego produktu objętych zniżką.',
        ],
        'max_reward_qty' => [
            'label' => 'Maksymalna ilość zrabatowanych produktów',
            'helper_text' => 'Maksymalna ilość sztuk każdego produktu, która może być objęta zniżką.',
        ],
        'fixed_value' => [
            'label' => 'Stała wartość',
        ],
        'percentage' => [
            'label' => 'Procent',
        ],
        'free_shipping' => [
            'label' => 'Darmowa dostawa',
            'helper_text' => 'Z kodem kuponu: wszystkie opcje dostawy są darmowe, gdy kupon zostanie użyty. Bez kodu kuponu: dostawa jest darmowa, gdy co najmniej jeden produkt w koszyku kwalifikuje się do rabatu. Procent lub stałą wartość można pozostawić puste, jeśli rabat daje tylko darmową dostawę. Każde zamówienie wysłane w ten sposób liczy się jako jedno użycie.',
        ],
    ],
    'table' => [
        'name' => [
            'label' => 'Nazwa',
        ],
        'created_by_ai' => [
            'label' => 'Utworzony przez AI',
            'badge' => 'AI',
        ],
        'status' => [
            'label' => 'Status',
            Discount::ACTIVE => [
                'label' => 'Aktywny',
            ],
            Discount::PENDING => [
                'label' => 'Oczekujący',
            ],
            Discount::EXPIRED => [
                'label' => 'Wygasły',
            ],
            Discount::SCHEDULED => [
                'label' => 'Zaplanowany',
            ],
        ],
        'type' => [
            'label' => 'Typ',
        ],
        'starts_at' => [
            'label' => 'Data rozpoczęcia',
        ],
        'ends_at' => [
            'label' => 'Data zakończenia',
        ],
    ],
    'pages' => [
        'availability' => [
            'label' => 'Dostępność',
        ],
        'edit' => [
            'title' => 'Informacje podstawowe',
        ],
        'limitations' => [
            'label' => 'Ograniczenia',
        ],
    ],
    'relationmanagers' => [
        'collections' => [
            'title' => 'Kolekcje',
            'description' => 'Wybierz, do których kolekcji ma być ograniczony ten rabat.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj kolekcję',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nazwa',
                ],
                'type' => [
                    'label' => 'Typ',
                    'limitation' => [
                        'label' => 'Ograniczenie',
                    ],
                    'exclusion' => [
                        'label' => 'Wykluczenie',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograniczenie',
                        ],
                        'exclusion' => [
                            'label' => 'Wykluczenie',
                        ],
                    ],
                ],
            ],
        ],
        'brands' => [
            'title' => 'Marki',
            'description' => 'Wybierz, do których marek ma być ograniczony ten rabat.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj markę',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nazwa',
                ],
                'type' => [
                    'label' => 'Typ',
                    'limitation' => [
                        'label' => 'Ograniczenie',
                    ],
                    'exclusion' => [
                        'label' => 'Wykluczenie',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograniczenie',
                        ],
                        'exclusion' => [
                            'label' => 'Wykluczenie',
                        ],
                    ],
                ],
            ],
        ],
        'products' => [
            'title' => 'Produkty',
            'description' => 'Wybierz, do których produktów ma być ograniczony ten rabat.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj produkt',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nazwa',
                ],
                'type' => [
                    'label' => 'Typ',
                    'limitation' => [
                        'label' => 'Ograniczenie',
                    ],
                    'exclusion' => [
                        'label' => 'Wykluczenie',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograniczenie',
                        ],
                        'exclusion' => [
                            'label' => 'Wykluczenie',
                        ],
                    ],
                ],
            ],
        ],
        'rewards' => [
            'title' => 'Produkty zniżkowane',
            'description' => 'Wybierz produkty, które będą zniżkowane.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj produkt',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nazwa',
                ],
                'type' => [
                    'label' => 'Typ',
                    'limitation' => [
                        'label' => 'Ograniczenie',
                    ],
                    'exclusion' => [
                        'label' => 'Wykluczenie',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograniczenie',
                        ],
                        'exclusion' => [
                            'label' => 'Wykluczenie',
                        ],
                    ],
                ],
            ],
        ],
        'conditions' => [
            'title' => 'Produkty wymagane',
            'description' => 'Wybierz produkty wymagane do zastosowania rabatu.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj produkt',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nazwa',
                ],
                'type' => [
                    'label' => 'Typ',
                    'limitation' => [
                        'label' => 'Ograniczenie',
                    ],
                    'exclusion' => [
                        'label' => 'Wykluczenie',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograniczenie',
                        ],
                        'exclusion' => [
                            'label' => 'Wykluczenie',
                        ],
                    ],
                ],
            ],
        ],
        'productvariants' => [
            'title' => 'Warianty produktów',
            'description' => 'Wybierz, do których wariantów produktów ma być ograniczony ten rabat.',
            'actions' => [
                'attach' => [
                    'label' => 'Dodaj wariant',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Nazwa',
                ],
                'sku' => [
                    'label' => 'SKU',
                ],
                'values' => [
                    'label' => 'Opcje',
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Ograniczenie',
                        ],
                        'exclusion' => [
                            'label' => 'Wykluczenie',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'ai_tool' => [
        'label' => 'Utwórz rabat',
        'summary' => [
            'default' => 'domyślnie',
            'none' => 'Brak',
            'unlimited' => 'Bez limitu',
            'starts_at' => 'Początek',
            'ends_at' => 'Koniec',
            'when_created' => 'Przy utworzeniu',
            'no_end' => 'Bez końca',
            'all_customers' => 'Wszyscy klienci',
            'limitations' => 'Ograniczenia',
            'exclusions' => 'Wykluczenia',
        ],
    ],
];
