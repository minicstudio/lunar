<?php

use Lunar\Models\Discount;

return [
    'plural_label' => 'Kedvezmények',
    'label' => 'Kedvezmény',
    'notifications' => [
        'fixed_value_requires_minimum_cart_amount' => 'A fix összegű kedvezményhez meg kell adni a minimum kosárértéket.',
        'minimum_cart_amount_below_fixed_value' => 'A minimum kosárérték nem lehet kisebb, mint a fix összegű kedvezmény értéke.',
    ],
    'form' => [
        'conditions' => [
            'heading' => 'Feltételek',
        ],
        'buy_x_get_y' => [
            'heading' => 'Vásárolj X-et, kapj Y-t',
        ],
        'amount_off' => [
            'heading' => 'Összeg alapú kedvezmény',
        ],
        'advanced_amount_off' => [
            'heading' => 'Fejlett összeg alapú kedvezmény',
        ],
        'type' => [
            'label' => 'Típus',
            'options' => [
                'buy_x_get_y' => [
                    'label' => 'Vásárolj X-et, kapj Y-t',
                ],
                'amount_off' => [
                    'label' => 'Összeg alapú kedvezmény',
                ],
                'advanced_amount_off' => [
                    'label' => 'Fejlett összeg alapú kedvezmény',
                ],
            ],
        ],
        'name' => [
            'label' => 'Név',
        ],
        'handle' => [
            'label' => 'Azonosító',
        ],
        'starts_at' => [
            'label' => 'Kezdés dátuma (UTC)',
        ],
        'ends_at' => [
            'label' => 'Befejezés dátuma (UTC)',
        ],
        'priority' => [
            'label' => 'Prioritás',
            'helper_text' => 'A magasabb prioritású kedvezmények kerülnek először alkalmazásra.',
            'options' => [
                'low' => [
                    'label' => 'Alacsony',
                ],
                'medium' => [
                    'label' => 'Közepes',
                ],
                'high' => [
                    'label' => 'Magas',
                ],
            ],
        ],
        'stop' => [
            'label' => 'Más kedvezmények alkalmazásának megakadályozása ez után',
        ],
        'coupon' => [
            'label' => 'Kupon',
            'helper_text' => 'Adja meg a kuponkódot, amely szükséges a kedvezmény alkalmazásához. Üresen hagyva automatikusan alkalmazódik.',
        ],
        'max_uses' => [
            'label' => 'Maximális felhasználás',
            'helper_text' => 'Hagyja üresen a korlátlan felhasználáshoz.',
        ],
        'max_uses_per_user' => [
            'label' => 'Maximális felhasználás felhasználónként',
            'helper_text' => 'Hagyja üresen a korlátlan felhasználáshoz.',
        ],
        'minimum_cart_amount' => [
            'label' => 'Minimum kosárérték',
        ],
        'min_qty' => [
            'label' => 'Termék mennyisége',
            'helper_text' => 'Adja meg, hogy hány jogosult termék szükséges a kedvezmény érvényesítéséhez.',
        ],
        'reward_qty' => [
            'label' => 'Ingyenes termékek száma',
            'helper_text' => 'Hány terméket kedvezményesítenek.',
        ],
        'max_reward_qty' => [
            'label' => 'Maximális kedvezményes mennyiség',
            'helper_text' => 'A maximális kedvezményesíthető termékmennyiség a feltételektől függetlenül.',
        ],
        'automatic_rewards' => [
            'label' => 'Jutalmak automatikus hozzáadása',
            'helper_text' => 'Kapcsolja be, hogy a jutalomtermékek automatikusan hozzáadódjanak, ha nem szerepelnek a kosárban.',
        ],
        'fixed_value' => [
            'label' => 'Fix összeg',
            'helper_text' => 'Kuponkóddal a kedvezmény kosár szinten van kezelve. Kuponkód nélkül minden érintett tételből automatikusan levonódik az összeg — de csak akkor, ha a levonás után is megmarad legalább a beállított minimum százalék az árból; egyébként a kedvezmény egyáltalán nem alkalmazódik.',
        ],
        'percentage' => [
            'label' => 'Százalék',
        ],
        'free_shipping' => [
            'label' => 'Ingyenes szállítás',
            'helper_text' => 'Kuponkóddal: a kupon használatakor minden szállítási mód ingyenes. Kuponkód nélkül: ha a kosárban van legalább egy termék, amire a kedvezmény érvényes. A százalék vagy fix összeg üresen hagyható, ha csak ingyenes szállítást ad. Minden így kiszolgált rendelés egy felhasználásnak számít.',
        ],
    ],
    'table' => [
        'name' => [
            'label' => 'Név',
        ],
        'created_by_ai' => [
            'label' => 'MI által létrehozva',
            'badge' => 'MI',
        ],
        'status' => [
            'label' => 'Státusz',
            Discount::ACTIVE => [
                'label' => 'Aktív',
            ],
            Discount::PENDING => [
                'label' => 'Függőben',
            ],
            Discount::EXPIRED => [
                'label' => 'Lejárt',
            ],
            Discount::SCHEDULED => [
                'label' => 'Ütemezett',
            ],
        ],
        'type' => [
            'label' => 'Típus',
        ],
        'starts_at' => [
            'label' => 'Kezdés dátuma',
        ],
        'ends_at' => [
            'label' => 'Befejezés dátuma',
        ],
        'created_at' => [
            'label' => 'Létrehozva',
        ],
        'coupon' => [
            'label' => 'Kupon',
        ],
    ],
    'pages' => [
        'availability' => [
            'label' => 'Elérhetőség',
        ],
        'limitations' => [
            'label' => 'Korlátozások',
        ],
        'edit' => [
            'title' => 'Alapinformációk',
            'navigation_label' => 'Kedvezmény szerkesztése',
        ],
    ],
    'relationmanagers' => [
        'collections' => [
            'title' => 'Gyűjtemények',
            'description' => 'Válassza ki, mely gyűjteményekre legyen érvényes ez a kedvezmény.',
            'actions' => [
                'attach' => [
                    'label' => 'Gyűjtemény csatolása',
                ],
                'detach' => [
                    'label' => 'Gyűjtemény leválasztása',
                    'bulk' => [
                        'label' => 'Kiválasztott gyűjtemények leválasztása',
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
                'type' => [
                    'label' => 'Típus',
                    'limitation' => [
                        'label' => 'Korlátozás',
                    ],
                    'exclusion' => [
                        'label' => 'Kizárás',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'label' => 'Típus',
                    'options' => [
                        'limitation' => [
                            'label' => 'Korlátozás',
                        ],
                        'exclusion' => [
                            'label' => 'Kizárás',
                        ],
                    ],
                ],
            ],
        ],
        'customers' => [
            'title' => 'Ügyfelek',
            'description' => 'Válassza ki, mely ügyfelekre vonatkozzon ez a kedvezmény.',
            'actions' => [
                'attach' => [
                    'label' => 'Ügyfél csatolása',
                ],
                'detach' => [
                    'label' => 'Ügyfél leválasztása',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
            ],
        ],
        'brands' => [
            'title' => 'Márkák',
            'description' => 'Válassza ki, mely márkákra legyen érvényes ez a kedvezmény.',
            'actions' => [
                'attach' => [
                    'label' => 'Márka csatolása',
                ],
                'detach' => [
                    'heading' => 'Márka leválasztása',
                    'bulk' => [
                        'heading' => 'Kiválasztott márkák leválasztása',
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
                'type' => [
                    'label' => 'Típus',
                    'limitation' => [
                        'label' => 'Korlátozás',
                    ],
                    'exclusion' => [
                        'label' => 'Kizárás',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'label' => 'Típus',
                    'options' => [
                        'limitation' => [
                            'label' => 'Korlátozás',
                        ],
                        'exclusion' => [
                            'label' => 'Kizárás',
                        ],
                    ],
                ],
            ],
        ],
        'products' => [
            'title' => 'Termékek',
            'description' => 'Válassza ki, mely termékekre legyen érvényes ez a kedvezmény.',
            'actions' => [
                'attach' => [
                    'label' => 'Termék hozzáadása',
                    'modal' => [
                        'heading' => 'Kedvezményes termék létrehozása',
                    ],
                ],
                'delete' => [
                    'heading' => 'Kedvezményes tétel törlése',
                    'bulk' => [
                        'heading' => 'Kiválasztott kedvezményes tételek törlése',
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
                'type' => [
                    'label' => 'Típus',
                    'limitation' => [
                        'label' => 'Korlátozás',
                    ],
                    'exclusion' => [
                        'label' => 'Kizárás',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Korlátozás',
                        ],
                        'exclusion' => [
                            'label' => 'Kizárás',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Vásárolható tétel',
                    'types' => [
                        'product' => [
                            'label' => 'Termék',
                        ],
                    ],
                ],
            ],
        ],
        'rewards' => [
            'title' => 'Termékjutalmak',
            'description' => 'Válassza ki, mely termékek kapnak kedvezményt, ha a kosárban megtalálhatók és a fenti feltételek teljesülnek.',
            'actions' => [
                'attach' => [
                    'label' => 'Termék hozzáadása',
                    'modal' => [
                        'heading' => 'Kedvezményes tétel létrehozása',
                    ],
                ],
                'delete' => [
                    'modal' => [
                        'heading' => 'Kedvezményes tétel törlése',
                        'bulk' => [
                            'heading' => 'Kiválasztott kedvezményes tételek törlése',
                        ],
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
                'type' => [
                    'label' => 'Típus',
                    'limitation' => [
                        'label' => 'Korlátozás',
                    ],
                    'exclusion' => [
                        'label' => 'Kizárás',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Korlátozás',
                        ],
                        'exclusion' => [
                            'label' => 'Kizárás',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Vásárolható tétel',
                    'types' => [
                        'product' => [
                            'label' => 'Termék',
                        ],
                    ],
                ],
            ],
        ],
        'conditions' => [
            'title' => 'Termékfeltételek',
            'description' => 'Válassza ki a kedvezmény érvényesítéséhez szükséges termékeket.',
            'actions' => [
                'attach' => [
                    'label' => 'Termék hozzáadása',
                    'modal' => [
                        'heading' => 'Kedvezményes tétel létrehozása',
                    ],
                ],
                'delete' => [
                    'modal' => [
                        'heading' => 'Kedvezményes tétel törlése',
                        'bulk' => [
                            'heading' => 'Kiválasztott kedvezményes tételek törlése',
                        ],
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
                'type' => [
                    'label' => 'Típus',
                    'limitation' => [
                        'label' => 'Korlátozás',
                    ],
                    'exclusion' => [
                        'label' => 'Kizárás',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Korlátozás',
                        ],
                        'exclusion' => [
                            'label' => 'Kizárás',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Vásárolható tétel',
                    'types' => [
                        'product' => [
                            'label' => 'Termék',
                        ],
                    ],
                ],
            ],
        ],
        'productvariants' => [
            'title' => 'Termékváltozatok',
            'description' => 'Válassza ki, mely termékváltozatokra vonatkozzon ez a kedvezmény.',
            'actions' => [
                'attach' => [
                    'label' => 'Termékváltozat hozzáadása',
                    'modal' => [
                        'heading' => 'Kedvezményes termékváltozat létrehozása',
                    ],
                ],
                'delete' => [
                    'modal' => [
                        'heading' => 'Kedvezményes tétel törlése',
                        'bulk' => [
                            'heading' => 'Kiválasztott kedvezményes tételek törlése',
                        ],
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Név',
                ],
                'sku' => [
                    'label' => 'SKU (Egyedi azonosító)',
                ],
                'values' => [
                    'label' => 'Opció(k)',
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Korlátozás',
                        ],
                        'exclusion' => [
                            'label' => 'Kizárás',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Vásárolható tétel',
                    'types' => [
                        'product_variant' => [
                            'label' => 'Termékváltozat',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'ai_tool' => [
        'label' => 'Kedvezmény létrehozása',
        'summary' => [
            'default' => 'alapértelmezett',
            'none' => 'Nincs',
            'unlimited' => 'Korlátlan',
            'starts_at' => 'Kezdete',
            'ends_at' => 'Vége',
            'when_created' => 'Létrehozáskor',
            'no_end' => 'Nincs vége',
            'all_customers' => 'Minden vásárló',
            'limitations' => 'Korlátozások',
            'exclusions' => 'Kizárások',
        ],
    ],
];
