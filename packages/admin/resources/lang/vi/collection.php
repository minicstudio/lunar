<?php

return [

    'label' => 'Bộ sưu tập',

    'plural_label' => 'Bộ sưu tập',

    'form' => [
        'name' => [
            'label' => 'Tên',
        ],
    ],

    'pages' => [
        'children' => [
            'label' => 'Bộ sưu tập con',
            'actions' => [
                'create_child' => [
                    'label' => 'Tạo bộ sưu tập con',
                    'name' => [
                        'label' => 'Tên',
                    ],
                ],
            ],
            'table' => [
                'children_count' => [
                    'label' => 'Số lượng con',
                ],
                'name' => [
                    'label' => 'Tên',
                ],
            ],
        ],
        'edit' => [
            'label' => 'Thông tin cơ bản',
            'actions' => [
                'delete' => [
                    'select' => 'Bộ sưu tập mục tiêu',
                    'helper_text' => 'Chọn bộ sưu tập mà các phần tử con của bộ sưu tập này sẽ được chuyển đến.',
                ],
            ],
        ],
        'products' => [
            'label' => 'Sản phẩm',
            'actions' => [
                'attach' => [
                    'label' => 'Thêm sản phẩm',
                    'select' => 'Sản phẩm',
                ],
                'detach' => [
                    'modal' => [
                        'heading' => 'Tách sản phẩm',
                    ],
                ],
            ],
        ],
    ],
    'nested_set_item' => [
        'more_actions' => 'Thêm hành động',
    ],
    'ai_badge' => 'AI',
    'ai_badge_tooltip' => 'Được tạo bởi trợ lý AI',
    'ai_tool' => [
        'label' => 'Tạo bộ sưu tập',
        'summary' => [
            'parent' => 'Bộ sưu tập cha',
            'visibility' => 'Cửa hàng',
            'visible' => 'Hiển thị',
            'hidden' => 'Ẩn: bị tắt ở mọi kênh',
            'none' => 'Không có',
            'default' => 'mặc định',
            'name' => 'Tên',
            'note' => 'Ghi chú',
            'when_created' => 'Khi tạo',
            'no_end' => 'Không có ngày kết thúc',
        ],
        'notes' => [
            'same_name' => '":collection" đã có tên của bộ sưu tập mới :number.',
        ],
    ],
];
