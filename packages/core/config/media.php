<?php

use Lunar\Base\ProductMediaDefinitions;
use Lunar\Base\StandardMediaDefinitions;

return [

    'definitions' => [
        'asset' => StandardMediaDefinitions::class,
        'brand' => StandardMediaDefinitions::class,
        'collection' => StandardMediaDefinitions::class,
        'product' => ProductMediaDefinitions::class,
        'product-option' => StandardMediaDefinitions::class,
        'product-option-value' => StandardMediaDefinitions::class,
    ],

    'collection' => 'images',

    'fallback' => [
        'url' => env('FALLBACK_IMAGE_URL', null),
        'path' => env('FALLBACK_IMAGE_PATH', null),
    ],

    /*
    |--------------------------------------------------------------------------
    | File Upload Configuration
    |--------------------------------------------------------------------------
    |
    | Configure file upload constraints, size limits, and allowed file types
    | for media uploads throughout the application.
    |
    */

    'max_file_size' => 10240,

    'accepted_file_types' => [
        'image/jpeg',
        'image/png',
        'image/webp',
    ],

    'allowed_file_extensions' => [
        'jpg', 'jpeg', 'png', 'webp',
    ],

    /*
    |--------------------------------------------------------------------------
    | Product Video Upload Configuration
    |--------------------------------------------------------------------------
    |
    | The product video collection (ProductMediaDefinitions) and its limits.
    | Videos are stored as uploaded, without transcoding. Sizes above 12 MB
    | also need higher Livewire, PHP and web server upload limits. Changing
    | the collection name hides already uploaded videos until their
    | `media.collection_name` is updated to the new name.
    |
    */

    'videos' => [
        'collection' => 'videos',

        'max_file_size' => 51200,

        'accepted_file_types' => [
            'video/mp4',
            'video/webm',
        ],

        'allowed_file_extensions' => [
            'mp4', 'webm',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Configuration
    |--------------------------------------------------------------------------
    |
    | File security validation to prevent malicious uploads and protect
    | against common file upload vulnerabilities.
    |
    */

    'dangerous_file_extensions' => [
        'php', 'phtml', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
        'phar', 'exe', 'dll', 'js', 'html', 'htm',
    ],
];
