<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Title
    |--------------------------------------------------------------------------
    |
    | Here you can change the default title of your admin panel.
    |
    | For detailed instructions you can look the title section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'title' => 'MRGARCIA RD - RESTAURANTE POS',
    'title_prefix' => '',
    'title_postfix' => ' | MRGARCIA RD - RESTAURANTE POS',

    /*
    |--------------------------------------------------------------------------
    | Favicon
    |--------------------------------------------------------------------------
    |
    | Here you can activate the favicon.
    |
    | For detailed instructions you can look the favicon section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'use_ico_only' => false,
    'use_full_favicon' => false,

    /*
    |--------------------------------------------------------------------------
    | Google Fonts
    |--------------------------------------------------------------------------
    |
    | Here you can allow or not the use of external google fonts. Disabling the
    | google fonts may be useful if your admin panel internet access is
    | restricted somehow.
    |
    | For detailed instructions you can look the google fonts section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'google_fonts' => [
        'allowed' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Logo
    |--------------------------------------------------------------------------
    |
    | Here you can change the logo of your admin panel.
    |
    | For detailed instructions you can look the logo section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    // El nombre completo no cabe en el menú lateral; va completo en el
    // título de la pestaña y en el footer.
    'logo' => '<b>MRGARCIA RD</b> RESTAURANTE',
    'logo_img' => 'vendor/adminlte/dist/img/AdminLTELogo.png',
    'logo_img_class' => 'brand-image img-circle elevation-3',
    'logo_img_xl' => null,
    'logo_img_xl_class' => 'brand-image-xs',
    'logo_img_alt' => 'Admin Logo',

    /*
    |--------------------------------------------------------------------------
    | Authentication Logo
    |--------------------------------------------------------------------------
    |
    | Here you can setup an alternative logo to use on your login and register
    | screens. When disabled, the admin panel logo will be used instead.
    |
    | For detailed instructions you can look the auth logo section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'auth_logo' => [
        'enabled' => false,
        'img' => [
            'path' => 'vendor/adminlte/dist/img/AdminLTELogo.png',
            'alt' => 'Auth Logo',
            'class' => '',
            'width' => 50,
            'height' => 50,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Preloader Animation
    |--------------------------------------------------------------------------
    |
    | Here you can change the preloader animation configuration. Currently, two
    | modes are supported: 'fullscreen' for a fullscreen preloader animation
    | and 'cwrapper' to attach the preloader animation into the content-wrapper
    | element and avoid overlapping it with the sidebars and the top navbar.
    |
    | For detailed instructions you can look the preloader section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'preloader' => [
        'enabled' => true,
        'mode' => 'fullscreen',
        'img' => [
            'path' => 'vendor/adminlte/dist/img/AdminLTELogo.png',
            'alt' => 'AdminLTE Preloader Image',
            'effect' => 'animation__shake',
            'width' => 60,
            'height' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Menu
    |--------------------------------------------------------------------------
    |
    | Here you can activate and change the user menu.
    |
    | For detailed instructions you can look the user menu section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'usermenu_enabled' => true,
    'usermenu_header' => false,
    'usermenu_header_class' => 'bg-primary',
    'usermenu_image' => false,
    'usermenu_desc' => false,
    'usermenu_profile_url' => false,

    /*
    |--------------------------------------------------------------------------
    | Layout
    |--------------------------------------------------------------------------
    |
    | Here we change the layout of your admin panel.
    |
    | For detailed instructions you can look the layout section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'layout_topnav' => null,
    'layout_boxed' => null,
    'layout_fixed_sidebar' => null,
    'layout_fixed_navbar' => null,
    'layout_fixed_footer' => null,
    'layout_dark_mode' => null,

    /*
    |--------------------------------------------------------------------------
    | Authentication Views Classes
    |--------------------------------------------------------------------------
    |
    | Here you can change the look and behavior of the authentication views.
    |
    | For detailed instructions you can look the auth classes section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'classes_auth_card' => 'card-outline card-primary',
    'classes_auth_header' => '',
    'classes_auth_body' => '',
    'classes_auth_footer' => '',
    'classes_auth_icon' => '',
    'classes_auth_btn' => 'btn-flat btn-primary',

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Classes
    |--------------------------------------------------------------------------
    |
    | Here you can change the look and behavior of the admin panel.
    |
    | For detailed instructions you can look the admin panel classes here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'classes_body' => '',
    'classes_brand' => '',
    'classes_brand_text' => '',
    'classes_content_wrapper' => '',
    'classes_content_header' => '',
    'classes_content' => '',
    'classes_sidebar' => 'sidebar-dark-primary elevation-4',
    'classes_sidebar_nav' => '',
    'classes_topnav' => 'navbar-white navbar-light',
    'classes_topnav_nav' => 'navbar-expand',
    'classes_topnav_container' => 'container',

    /*
    |--------------------------------------------------------------------------
    | Sidebar
    |--------------------------------------------------------------------------
    |
    | Here we can modify the sidebar of the admin panel.
    |
    | For detailed instructions you can look the sidebar section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'sidebar_mini' => 'lg',
    'sidebar_collapse' => false,
    'sidebar_collapse_auto_size' => false,
    'sidebar_collapse_remember' => false,
    'sidebar_collapse_remember_no_transition' => true,
    'sidebar_scrollbar_theme' => 'os-theme-light',
    'sidebar_scrollbar_auto_hide' => 'l',
    'sidebar_nav_accordion' => true,
    'sidebar_nav_animation_speed' => 300,

    /*
    |--------------------------------------------------------------------------
    | Control Sidebar (Right Sidebar)
    |--------------------------------------------------------------------------
    |
    | Here we can modify the right sidebar aka control sidebar of the admin panel.
    |
    | For detailed instructions you can look the right sidebar section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'right_sidebar' => false,
    'right_sidebar_icon' => 'fas fa-cogs',
    'right_sidebar_theme' => 'dark',
    'right_sidebar_slide' => true,
    'right_sidebar_push' => true,
    'right_sidebar_scrollbar_theme' => 'os-theme-light',
    'right_sidebar_scrollbar_auto_hide' => 'l',

    /*
    |--------------------------------------------------------------------------
    | URLs
    |--------------------------------------------------------------------------
    |
    | Here we can modify the url settings of the admin panel.
    |
    | For detailed instructions you can look the urls section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'use_route_url' => true,
    'dashboard_url' => 'dashboard',
    'login_url' => 'login',
    'logout_url' => 'logout',
    'register_url' => false,
    'password_reset_url' => 'forgot-password',
    'password_email_url' => 'forgot-password',
    'profile_url' => false,
    'disable_darkmode_routes' => false,

    /*
    |--------------------------------------------------------------------------
    | Laravel Asset Bundling
    |--------------------------------------------------------------------------
    |
    | Here we can enable the Laravel Asset Bundling option for the admin panel.
    | Currently, the next modes are supported: 'mix', 'vite' and 'vite_js_only'.
    | When using 'vite_js_only', it's expected that your CSS is imported using
    | JavaScript. Typically, in your application's 'resources/js/app.js' file.
    | If you are not using any of these, leave it as 'false'.
    |
    | For detailed instructions you can look the asset bundling section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Other-Configuration
    |
    */

    'laravel_asset_bundling' => false,
    'laravel_css_path' => 'css/app.css',
    'laravel_js_path' => 'js/app.js',

    /*
    |--------------------------------------------------------------------------
    | Menu Items
    |--------------------------------------------------------------------------
    |
    | Here we can modify the sidebar/top navigation of the admin panel.
    |
    | For detailed instructions you can look here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Menu-Configuration
    |
    */

    'menu' => [

        [
            'text' => 'Dashboard',
            'route' => 'dashboard',
            'icon' => 'fas fa-tachometer-alt',
            'can' => 'dashboard.view',
        ],

        // VENTAS
        ['header' => 'VENTAS', 'can' => ['sales.create', 'sales.view', 'cash.operate']],

        [
            'text' => 'Punto de Venta',
            'route' => 'pos.index',
            'icon' => 'fas fa-shopping-basket',
            'icon_color' => 'success',
            'can' => 'sales.create',
        ],
        [
            'text' => 'Mi Turno de Caja',
            'route' => 'cash-sessions.current',
            'icon' => 'fas fa-cash-register',
            'can' => 'cash.operate',
        ],
        [
            'text' => 'Ventas',
            'route' => 'sales.index',
            'icon' => 'fas fa-receipt',
            'can' => 'sales.view',
        ],
        [
            'text' => 'Pre-cuentas',
            'route' => 'quotes.index',
            'icon' => 'fas fa-file-alt',
            'can' => 'sales.view',
        ],
        [
            'text' => 'Devoluciones',
            'route' => 'credit-notes.index',
            'icon' => 'fas fa-undo-alt',
            'can' => ['sales.view', 'sales.return'],
        ],
        [
            'text' => 'Clientes',
            'route' => 'customers.index',
            'icon' => 'fas fa-users',
            'can' => 'customers.manage',
        ],

        // RESTAURANTE
        ['header' => 'RESTAURANTE', 'can' => ['orders.take', 'orders.bill', 'kitchen.view', 'dining.manage']],
        [
            'text' => 'Pedidos y mesas',
            'route' => 'restaurant.orders.index',
            'icon' => 'fas fa-utensils',
            'icon_color' => 'warning',
            'can' => 'orders.take',
        ],
        [
            'text' => 'Reservaciones',
            'route' => 'restaurant.reservations.index',
            'icon' => 'fas fa-calendar-check',
            'icon_color' => 'info',
            'can' => 'orders.take',
        ],
        [
            'text' => 'Caja del restaurante',
            'route' => 'restaurant.cashier.index',
            'icon' => 'fas fa-cash-register',
            'can' => 'orders.bill',
        ],
        [
            'text' => 'Cocina y bar',
            'route' => 'restaurant.kitchen.index',
            'icon' => 'fas fa-concierge-bell',
            'can' => 'kitchen.view',
        ],
        [
            'text' => 'Configuración',
            'route' => 'restaurant.config.index',
            'icon' => 'fas fa-sliders-h',
            'can' => 'dining.manage',
        ],

        // CUENTAS
        ['header' => 'CUENTAS', 'can' => ['receivables.manage', 'payables.manage']],

        [
            'text' => 'Cuentas por Cobrar',
            'route' => 'receivables.index',
            'icon' => 'fas fa-hand-holding-usd',
            'can' => 'receivables.manage',
        ],
        [
            'text' => 'Cuentas por Pagar',
            'route' => 'payables.index',
            'icon' => 'fas fa-file-invoice-dollar',
            'can' => 'payables.manage',
        ],

        // INVENTARIO
        ['header' => 'INVENTARIO', 'can' => ['products.manage', 'purchases.manage', 'inventory.manage']],

        [
            'text' => 'Productos',
            'route' => 'products.index',
            'icon' => 'fas fa-box',
            'can' => 'products.manage',
        ],
        [
            'text' => 'Categorías',
            'route' => 'product-categories.index',
            'icon' => 'fas fa-tags',
            'can' => 'products.manage',
        ],
        [
            'text' => 'Ofertas',
            'route' => 'promotions.index',
            'icon' => 'fas fa-percent',
            'can' => 'products.manage',
        ],
        [
            'text' => 'Compras',
            'route' => 'purchases.index',
            'icon' => 'fas fa-truck-loading',
            'can' => 'purchases.manage',
        ],
        [
            'text' => 'Suplidores',
            'route' => 'suppliers.index',
            'icon' => 'fas fa-industry',
            'can' => 'purchases.manage',
        ],
        [
            'text' => 'Ajustes / Conteo',
            'route' => 'inventory-adjustments.index',
            'icon' => 'fas fa-balance-scale',
            'can' => 'inventory.manage',
        ],
        [
            'text' => 'Kardex',
            'route' => 'inventory-movements.index',
            'icon' => 'fas fa-stream',
            'can' => 'inventory.manage',
        ],

        // CAJA Y GASTOS
        ['header' => 'CAJA Y GASTOS', 'can' => ['cash.supervise', 'cash-registers.manage', 'expenses.manage']],

        [
            'text' => 'Historial de Turnos',
            'route' => 'cash-sessions.history',
            'icon' => 'fas fa-history',
            'can' => 'cash.supervise',
        ],
        [
            'text' => 'Cajas',
            'route' => 'cash-registers.index',
            'icon' => 'fas fa-desktop',
            'can' => 'cash-registers.manage',
        ],
        [
            'text' => 'Gastos',
            'route' => 'expenses.index',
            'icon' => 'fas fa-money-bill-wave',
            'can' => 'expenses.manage',
        ],
        [
            'text' => 'Categorías de Gastos',
            'route' => 'expense-categories.index',
            'icon' => 'fas fa-tags',
            'can' => 'expenses.manage',
        ],

        // FISCAL Y REPORTES
        ['header' => 'FISCAL Y REPORTES', 'can' => ['reports.view', 'reports.fiscal', 'ncf-sequences.view', 'ecf.manage']],

        [
            'text' => 'Estado de Resultados',
            'route' => 'reports.profit',
            'icon' => 'fas fa-chart-line',
            'can' => 'reports.view',
        ],
        [
            'text' => 'Reporte de Ventas',
            'route' => 'reports.sales',
            'icon' => 'fas fa-chart-bar',
            'can' => 'reports.view',
        ],
        [
            'text' => 'Valor del Inventario',
            'route' => 'reports.inventory',
            'icon' => 'fas fa-warehouse',
            'can' => 'reports.view',
        ],
        [
            'text' => 'Inventario al Cierre',
            'route' => 'reports.inventory-close',
            'icon' => 'fas fa-calendar-check',
            'can' => 'reports.view',
        ],
        [
            'text' => 'Antigüedad de Saldos',
            'route' => 'reports.aging',
            'icon' => 'fas fa-hourglass-half',
            'can' => 'reports.view',
        ],
        [
            'text' => 'Reportes DGII (606/607/608)',
            'route' => 'reports.dgii',
            'icon' => 'fas fa-landmark',
            'can' => 'reports.fiscal',
        ],
        [
            'text' => 'Libros para el Contador',
            'route' => 'reports.books',
            'icon' => 'fas fa-book',
            'can' => 'reports.fiscal',
        ],
        [
            'text' => 'Envío de e-CF a la DGII',
            'route' => 'reports.ecf',
            'icon' => 'fas fa-paper-plane',
            'can' => 'reports.fiscal',
        ],
        [
            'text' => 'Facturación Electrónica',
            'route' => 'ecf.index',
            'icon' => 'fas fa-cloud-upload-alt',
            'can' => 'ecf.manage',
        ],
        [
            'text' => 'Comprobantes (NCF)',
            'route' => 'ncf-sequences.index',
            'icon' => 'fas fa-file-invoice',
            'can' => 'ncf-sequences.view',
        ],

        // ADMINISTRACIÓN
        ['header' => 'ADMINISTRACIÓN', 'can' => ['admin.view', 'company-settings.view', 'activity-log.view']],

        [
            'text' => 'Empresa',
            'route' => 'company-settings.index',
            'icon' => 'fas fa-building',
            'can' => 'company-settings.view',
        ],
        [
            'text' => 'Usuarios',
            'route' => 'users.index',
            'icon' => 'fas fa-users-cog',
            'can' => 'admin.view',
        ],
        [
            'text' => 'Roles y Permisos',
            'route' => 'roles.index',
            'icon' => 'fas fa-user-shield',
            'can' => 'admin.view',
        ],
        [
            'text' => 'Respaldos',
            'route' => 'backups.index',
            'icon' => 'fas fa-database',
            'can' => 'admin.view',
        ],
        [
            'text' => 'Bitácora',
            'route' => 'activity-log.index',
            'icon' => 'fas fa-clipboard-list',
            'can' => 'activity-log.view',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Menu Filters
    |--------------------------------------------------------------------------
    |
    | Here we can modify the menu filters of the admin panel.
    |
    | For detailed instructions you can look the menu filters section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Menu-Configuration
    |
    */

    'filters' => [
        JeroenNoten\LaravelAdminLte\Menu\Filters\GateFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\HrefFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\SearchFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\ActiveFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\ClassesFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\LangFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\DataFilter::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Plugins Initialization
    |--------------------------------------------------------------------------
    |
    | Here we can modify the plugins used inside the admin panel.
    |
    | For detailed instructions you can look the plugins section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Plugins-Configuration
    |
    */

    'plugins' => [
        // Guiones automáticos en cédula/RNC/teléfono y MAYÚSCULA (public/js/form-masks.js)
        'FormMasks' => [
            'active' => true,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => true,
                    'location' => 'js/form-masks.js',
                ],
            ],
        ],
        'Datatables' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/js/jquery.dataTables.min.js',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/js/dataTables.bootstrap4.min.js',
                ],
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/css/dataTables.bootstrap4.min.css',
                ],
            ],
        ],
        'Select2' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.3/js/select2.min.js',
                ],
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.3/css/select2.css',
                ],
            ],
        ],
        'Chartjs' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/Chart.js/2.7.0/Chart.bundle.min.js',
                ],
            ],
        ],
        'Sweetalert2' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.jsdelivr.net/npm/sweetalert2@8',
                ],
            ],
        ],
        'Pace' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/pace/1.0.2/themes/blue/pace-theme-center-radar.min.css',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/pace/1.0.2/pace.min.js',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | IFrame
    |--------------------------------------------------------------------------
    |
    | Here we change the IFrame mode configuration. Note these changes will
    | only apply to the view that extends and enable the IFrame mode.
    |
    | For detailed instructions you can look the iframe mode section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/IFrame-Mode-Configuration
    |
    */

    'iframe' => [
        'default_tab' => [
            'url' => null,
            'title' => null,
        ],
        'buttons' => [
            'close' => true,
            'close_all' => true,
            'close_all_other' => true,
            'scroll_left' => true,
            'scroll_right' => true,
            'fullscreen' => true,
        ],
        'options' => [
            'loading_screen' => 1000,
            'auto_show_new_tab' => true,
            'use_navbar_items' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Livewire
    |--------------------------------------------------------------------------
    |
    | Here we can enable the Livewire support.
    |
    | For detailed instructions you can look the livewire here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Other-Configuration
    |
    */

    'livewire' => false,
];
