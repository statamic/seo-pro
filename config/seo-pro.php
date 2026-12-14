<?php

return [

    'assets' => [
        'container' => null,
        'folder' => null,
        'twitter_preset' => [
            'w' => 1200,
            'h' => 600,
        ],
        'open_graph_preset' => [
            'w' => 1146,
            'h' => 600,
        ],
    ],

    'sitemap' => [
        'enabled' => true,
        'url' => 'sitemap.xml',
        'expire' => 60,
        'pagination' => [
            'enabled' => false,
            'url' => 'sitemap_{page}.xml',
            'limit' => 100,
        ],
    ],

    'humans' => [
        'enabled' => true,
        'url' => 'humans.txt',
    ],

    'pagination' => [
        'enabled_in_canonical_url' => true,
        'enabled_on_first_page' => false,
    ],

    'twitter' => [
        'card' => 'summary_large_image',
    ],

    'alternate_locales' => [
        'enabled' => true,
        'excluded_sites' => [],
    ],

    'json_ld' => [
        'use_glide_for_logo' => true,
    ],

    'reports' => [
        'driver' => 'file',
        'directory' => storage_path('statamic/seopro/reports'),
        'keep_recent' => 'all',
        'queue_chunk_size' => 1000,
        'title_length' => [
            'warn_min' => 30,
            'pass_max' => 60,
            'warn_max' => 70,
        ],
        'meta_description_length' => [
            'warn_min' => 120,
            'pass_max' => 160,
            'warn_max' => 240,
        ],
    ],

    'redirects' => [
        'driver' => 'file',
        'directory' => base_path('content/seo-pro/redirects'),
        'preserve_query_string' => true,
        'default_response_code' => 301,
        'track_hits' => true,
        'automatic_redirects' => [
            'enabled' => env('SEO_PRO_AUTOMATIC_REDIRECTS', false),
            'collections' => ['*'],
            'taxonomies' => ['*'],
        ],
        'errors' => [
            'enabled' => env('SEO_PRO_TRACK_ERRORS', false),
            'driver' => 'file',
            'directory' => storage_path('statamic/seopro/errors'),
            'purge_after_days' => 30,
            'max_errors' => 0,
        ],
    ],

    'broken_links' => [
        'enabled' => env('SEO_PRO_TRACK_BROKEN_LINKS', false),
        'driver' => 'file',
        'directory' => storage_path('statamic/seopro/external-links'),
        'excluded_hosts' => [],
        'check' => [
            'frequency' => 'hourly',
            'timeout' => 10,
            'batch_size' => 100,
            'concurrency' => 10,
            'user_agent' => 'Mozilla/5.0 (compatible; SeoProLinkChecker/1.0; +https://statamic.com)',
        ],
        'notifications' => [
            'recipients' => [
                // 'you@example.com',
            ],
        ],
    ],

];
