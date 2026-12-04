<?php

return [

    // Each network is served at <subdomain>.<root domain>.
    'root_domain' => env('ROOT_DOMAIN', 'socielbar.com'),

    // Where a network's web app is reached, for links in emails.
    // {network} is replaced by the network's subdomain.
    'network_url' => env('NETWORK_URL', 'https://{network}.'.env('ROOT_DOMAIN', 'socielbar.com')),

    // Landing page designs a network can choose from. The web app has one
    // component per name (web/src/landing).
    'landing_templates' => [
        'classic', 'spotlight', 'terminal', 'editorial', 'gradient', 'split',
        'minimal', 'bento', 'stadium', 'newsroom', 'aurora', 'community',
    ],

    // Youngest age allowed to register.
    'min_age' => (int) env('XCLONE_MIN_AGE', 13),

    // Pictures and video on posts. Off: the network is text only, nothing is
    // downloaded or stored, and the upload button is hidden. The web app's
    // NEXT_PUBLIC_MEDIA must match.
    'media_enabled' => (bool) env('XCLONE_MEDIA', false),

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
