<?php

use Lunar\Models\Discount;

return [
    'plural_label' => 'Discounts',
    'label' => 'Discount',
    'notifications' => [
        'fixed_value_requires_minimum_cart_amount' => 'A fixed value discount requires a minimum cart amount. Please set a minimum cart amount before saving.',
        'minimum_cart_amount_below_fixed_value' => 'The minimum cart amount cannot be lower than the fixed value discount amount.',
    ],
    'form' => [
        'conditions' => [
            'heading' => 'Conditions',
        ],
        'buy_x_get_y' => [
            'heading' => 'Buy X Get Y',
        ],
        'amount_off' => [
            'heading' => 'Amount Off',
        ],
        'advanced_amount_off' => [
            'heading' => 'Advanced Amount Off',
        ],
        'type' => [
            'label' => 'Type',
            'options' => [
                'buy_x_get_y' => [
                    'label' => 'Buy X Get Y',
                ],
                'amount_off' => [
                    'label' => 'Amount Off',
                ],
                'advanced_amount_off' => [
                    'label' => 'Advanced Amount Off',
                ],
            ],
        ],
        'name' => [
            'label' => 'Name',
        ],
        'handle' => [
            'label' => 'Handle',
        ],
        'starts_at' => [
            'label' => 'Start Date (UTC)',
        ],
        'ends_at' => [
            'label' => 'End Date (UTC)',
        ],
        'priority' => [
            'label' => 'Priority',
            'helper_text' => 'A higher number means higher priority. Discounts with a higher priority are applied first. Must be between 1 and 100.',
        ],
        'stop' => [
            'label' => 'Stop other discounts applying after this one',
            'helper_text' => 'When this discount applies, any discount with a lower priority will be skipped. Give discounts different priorities to control the order they apply in.',
        ],
        'coupon' => [
            'label' => 'Coupon',
            'helper_text' => 'Enter the coupon required for the discount to apply, if left blank it will apply automatically.',
        ],
        'max_uses' => [
            'label' => 'Max uses',
            'helper_text' => 'Leave blank for unlimited uses.',
        ],
        'max_uses_per_user' => [
            'label' => 'Max uses per user',
            'helper_text' => 'Leave blank for unlimited uses.',
        ],
        'minimum_cart_amount' => [
            'label' => 'Minimum Cart Amount',
        ],
        'min_qty' => [
            'label' => 'Product Quantity',
            'helper_text' => 'Set how many qualifying products are required for the discount to apply.',
        ],
        'reward_qty' => [
            'label' => 'No. of free items',
            'helper_text' => 'How many of each item are discounted.',
        ],
        'max_reward_qty' => [
            'label' => 'Maximum reward quantity',
            'helper_text' => 'The maximum amount of products which can be discounted, regardless of criteria.',
        ],
        'automatic_rewards' => [
            'label' => 'Automatically add rewards',
            'helper_text' => 'Switch on to add reward products when not present in the basket.',
        ],
        'fixed_value' => [
            'label' => 'Fixed value',
            'helper_text' => 'If a coupon code is set, the discount is applied at the cart level. If left without a coupon, the amount is deducted from every eligible cart line automatically — but only if what remains is still at least the configured minimum percentage of the price; otherwise it is not applied at all.',
        ],
        'percentage' => [
            'label' => 'Percentage',
        ],
        'free_shipping' => [
            'label' => 'Free shipping',
            'helper_text' => 'With a coupon code: every shipping option is free when the coupon is used. Without a coupon code: shipping is free when at least one cart product is eligible for the discount. The percentage or fixed value can be left empty if the discount only gives free shipping. Every order shipped this way counts as one use.',
        ],
    ],
    'table' => [
        'name' => [
            'label' => 'Name',
        ],
        'created_by_ai' => [
            'label' => 'Created by AI',
            'badge' => 'AI',
        ],
        'status' => [
            'label' => 'Status',
            Discount::ACTIVE => [
                'label' => 'Active',
            ],
            Discount::PENDING => [
                'label' => 'Pending',
            ],
            Discount::EXPIRED => [
                'label' => 'Expired',
            ],
            Discount::SCHEDULED => [
                'label' => 'Scheduled',
            ],
        ],
        'type' => [
            'label' => 'Type',
        ],
        'starts_at' => [
            'label' => 'Start Date',
        ],
        'ends_at' => [
            'label' => 'End Date',
        ],
        'created_at' => [
            'label' => 'Created At',
        ],
        'coupon' => [
            'label' => 'Coupon',
        ],
    ],
    'pages' => [
        'availability' => [
            'label' => 'Availability',
        ],
        'edit' => [
            'title' => 'Basic Information',
            'navigation_label' => 'Edit Discount',
        ],
        'limitations' => [
            'label' => 'Limitations',
        ],
    ],
    'relationmanagers' => [
        'collections' => [
            'title' => 'Collections',
            'description' => 'Select which collections this discount should be limited to.',
            'actions' => [
                'attach' => [
                    'label' => 'Attach Collection',
                ],
                'detach' => [
                    'label' => 'Detach Collection',
                    'bulk' => [
                        'label' => 'Detach selected collections',
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
                'type' => [
                    'label' => 'Type',
                    'limitation' => [
                        'label' => 'Limitation',
                    ],
                    'exclusion' => [
                        'label' => 'Exclusion',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'label' => 'Type',
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitation',
                        ],
                        'exclusion' => [
                            'label' => 'Exclusion',
                        ],
                    ],
                ],
            ],
        ],
        'customers' => [
            'title' => 'Customers',
            'description' => 'Select which customers this discount should be limited to.',
            'actions' => [
                'attach' => [
                    'label' => 'Attach Customer',
                ],
                'detach' => [
                    'label' => 'Detach Customer',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
            ],
        ],
        'brands' => [
            'title' => 'Brands',
            'description' => 'Select which brands this discount should be limited to.',
            'actions' => [
                'attach' => [
                    'label' => 'Attach Brand',
                ],
                'detach' => [
                    'heading' => 'Detach Brand',
                    'bulk' => [
                        'heading' => 'Detach selected brands',
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
                'type' => [
                    'label' => 'Type',
                    'limitation' => [
                        'label' => 'Limitation',
                    ],
                    'exclusion' => [
                        'label' => 'Exclusion',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'label' => 'Type',
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitation',
                        ],
                        'exclusion' => [
                            'label' => 'Exclusion',
                        ],
                    ],
                ],
            ],
        ],
        'products' => [
            'title' => 'Products',
            'description' => 'Select which products this discount should be limited to.',
            'actions' => [
                'attach' => [
                    'label' => 'Add Product',
                    'modal' => [
                        'heading' => 'Create discount purchasable',
                    ],
                ],
                'delete' => [
                    'heading' => 'Delete discount purchasable',
                    'bulk' => [
                        'heading' => 'Delete selected discount purchasables',
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
                'type' => [
                    'label' => 'Type',
                    'limitation' => [
                        'label' => 'Limitation',
                    ],
                    'exclusion' => [
                        'label' => 'Exclusion',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitation',
                        ],
                        'exclusion' => [
                            'label' => 'Exclusion',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Product',
                    'types' => [
                        'product' => [
                            'label' => 'Product',
                        ],
                    ],
                ],
            ],
        ],
        'rewards' => [
            'title' => 'Rewards',
            'description' => 'Select which products will be discounted if they exist in the cart and the above conditions are met.',
            'actions' => [
                'attach' => [
                    'label' => 'Add Reward',
                    'modal' => [
                        'heading' => 'Create discount purchasable',
                    ],
                ],
                'delete' => [
                    'modal' => [
                        'heading' => 'Delete discount purchasable',
                        'bulk' => [
                            'heading' => 'Delete selected discount purchasables',
                        ],
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
                'type' => [
                    'label' => 'Type',
                    'limitation' => [
                        'label' => 'Limitation',
                    ],
                    'exclusion' => [
                        'label' => 'Exclusion',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitation',
                        ],
                        'exclusion' => [
                            'label' => 'Exclusion',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Purchasable',
                    'types' => [
                        'product' => [
                            'label' => 'Product',
                        ],
                    ],
                ],
            ],
        ],
        'conditions' => [
            'title' => 'Product and Variant Conditions',
            'description' => 'Select the product or variant conditions required for the discount to apply.',
            'actions' => [
                'attach' => [
                    'label' => 'Add Condition',
                    'modal' => [
                        'heading' => 'Create discount purchasable',
                    ],
                ],
                'delete' => [
                    'modal' => [
                        'heading' => 'Delete discount purchasable',
                        'bulk' => [
                            'heading' => 'Delete selected discount purchasables',
                        ],
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
                'type' => [
                    'label' => 'Type',
                    'limitation' => [
                        'label' => 'Limitation',
                    ],
                    'exclusion' => [
                        'label' => 'Exclusion',
                    ],
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitation',
                        ],
                        'exclusion' => [
                            'label' => 'Exclusion',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Purchasable',
                    'types' => [
                        'product' => [
                            'label' => 'Product',
                        ],
                    ],
                ],
            ],
        ],
        'collection_conditions' => [
            'title' => 'Collection Conditions',
            'description' => 'Select the collection conditions required for the discount to apply.',
            'actions' => [
                'attach' => [
                    'label' => 'Add Condition',
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
            ],
        ],
        'productvariants' => [
            'title' => 'Product Variants',
            'description' => 'Select which product variants this discount should be limited to.',
            'actions' => [
                'attach' => [
                    'label' => 'Add Product Variant',
                    'modal' => [
                        'heading' => 'Create discount purchasable',
                    ],
                ],
                'delete' => [
                    'modal' => [
                        'heading' => 'Delete discount purchasable',
                        'bulk' => [
                            'heading' => 'Delete selected discount purchasables',
                        ],
                    ],
                ],
            ],
            'table' => [
                'name' => [
                    'label' => 'Name',
                ],
                'sku' => [
                    'label' => 'SKU',
                ],
                'values' => [
                    'label' => 'Option(s)',
                ],
            ],
            'form' => [
                'type' => [
                    'options' => [
                        'limitation' => [
                            'label' => 'Limitation',
                        ],
                        'exclusion' => [
                            'label' => 'Exclusion',
                        ],
                    ],
                ],
                'purchasable' => [
                    'label' => 'Purchasable',
                    'types' => [
                        'product_variant' => [
                            'label' => 'Product Variant',
                        ],
                    ],
                ],
            ],
        ],
    ],
    'ai_tool' => [
        'label' => 'Create discount',
        'summary' => [
            'default' => 'default',
            'none' => 'None',
            'unlimited' => 'Unlimited',
            'starts_at' => 'Starts',
            'ends_at' => 'Ends',
            'when_created' => 'When created',
            'no_end' => 'No end',
            'all_customers' => 'All customers',
            'limitations' => 'Limitations',
            'exclusions' => 'Exclusions',
        ],
    ],
];
