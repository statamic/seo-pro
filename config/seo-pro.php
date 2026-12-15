<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Assets
    |--------------------------------------------------------------------------
    |
    | When using assets in your meta, like social images, SEO Pro will pull
    | them from the container and folder configured here. Glide presets
    | resize those images to the ideal size for each platform.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Sitemap
    |--------------------------------------------------------------------------
    |
    | SEO Pro automatically generates a sitemap.xml file, which helps search
    | engines discover your content. You may change its URL, its expiry,
    | or paginate it when your site has a large amount of content.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Humans.txt
    |--------------------------------------------------------------------------
    |
    | SEO Pro automatically generates a humans.txt file, giving credit to
    | the people behind your site. You may disable it or change its URL.
    |
    */

    'humans' => [
        'enabled' => true,
        'url' => 'humans.txt',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    |
    | When paginating with Statamic, SEO Pro includes the current page in
    | the canonical URL and outputs rel="prev" and rel="next" links.
    |
    */

    'pagination' => [
        'enabled_in_canonical_url' => true,
        'enabled_on_first_page' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Twitter Card
    |--------------------------------------------------------------------------
    |
    | This option controls the type of twitter:card meta tag rendered on
    | each page. Supported: "summary_large_image", "summary".
    |
    */

    'twitter' => [
        'card' => 'summary_large_image',
    ],

    /*
    |--------------------------------------------------------------------------
    | Alternate Locales
    |--------------------------------------------------------------------------
    |
    | On multi-site setups, SEO Pro outputs hreflang tags pointing to each
    | localization of the current page, in your meta and the sitemap.
    | You may disable them entirely, or exclude specific sites.
    |
    */

    'alternate_locales' => [
        'enabled' => true,
        'excluded_sites' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON-LD
    |--------------------------------------------------------------------------
    |
    | SEO Pro outputs JSON-LD structured data describing your site. Its
    | logo is resized with Glide by default, though you may disable
    | this to use the original image instead.
    |
    */

    'json_ld' => [
        'use_glide_for_logo' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Reports
    |--------------------------------------------------------------------------
    |
    | Reports crawl your site and flag common SEO issues, like missing or
    | overly long titles and meta descriptions. Here you may configure
    | where reports are stored and the thresholds used for checks.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Redirects
    |--------------------------------------------------------------------------
    |
    | Redirects allow you to send visitors from old URLs to new ones. SEO
    | Pro can also create redirects automatically when URLs change, and
    | track 404 errors so you know where redirects are needed.
    |
    */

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

    /*
    |--------------------------------------------------------------------------
    | Broken Links
    |--------------------------------------------------------------------------
    |
    | SEO Pro can periodically check the external links in your content and
    | notify you when they break. Here you may specify how often to check
    | these links and who should be notified when a link is broken.
    |
    */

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
