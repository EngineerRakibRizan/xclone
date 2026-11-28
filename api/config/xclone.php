<?php

return [

    // Each network is served at <subdomain>.<root domain>.
    'root_domain' => env('ROOT_DOMAIN', 'socielbar.com'),

    // Youngest age allowed to register.
    'min_age' => (int) env('XCLONE_MIN_AGE', 13),

    // Longest post body, in characters.
    'post_max_length' => (int) env('XCLONE_POST_MAX_LENGTH', 500),

    // Comma-separated addresses of proxies (the web app, a load balancer) whose
    // X-Forwarded-For header may be trusted. Empty means trust none.
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    // Usernames that would collide with app routes or mislead people.
    'reserved_usernames' => [
        'admin', 'administrator', 'api', 'explore', 'home', 'login', 'logout',
        'signup', 'register', 'settings', 'support', 'help', 'about', 'terms',
        'privacy', 'official', 'system', 'moderator', 'operator', 'staff',
        'welcome', 'post', 'u', 'search', 'notifications', 'messages', 'xclone', 'socielbar', 'sociel', 'network', 'legal',
    ],

];
