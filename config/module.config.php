<?php
declare(strict_types=1);

namespace DRESiteUrls;

return [
    'router' => [
        'routes' => [
            // Core's `site` route with another class. Only `type` is given:
            // Omeka merges module configuration into core's, so the route
            // keeps core's options, defaults and child routes (and every other
            // module's children of `site`), and its place in the stack, which
            // is what lets top-level routes win over a site at the root of a
            // host. Never install this alongside CleanUrl, which replaces the
            // same route.
            'site' => [
                'type' => Router\SiteRoute::class,
            ],
        ],
    ],
    'service_manager' => [
        'invokables' => [
            SiteUrls::class => SiteUrls::class,
        ],
    ],
    'view_helpers' => [
        'factories' => [
            'dreSiteUrls' => Service\DreSiteUrlsFactory::class,
        ],
        // Omeka's url() prefixes serverUrl() to every force_canonical URL,
        // which would double a cross-host link that is already absolute.
        // Module delegators come after core's, so this wraps Omeka's helper.
        'delegators' => [
            'Laminas\View\Helper\Url' => [
                Service\UrlDelegatorFactory::class,
            ],
        ],
    ],
    'view_manager' => [
        'template_path_stack' => [
            dirname(__DIR__) . '/view',
        ],
    ],
    'translator' => [
        'translation_file_patterns' => [
            [
                'type' => 'gettext',
                'base_dir' => dirname(__DIR__) . '/language',
                'pattern' => '%s.mo',
                'text_domain' => null,
            ],
        ],
    ],
];
