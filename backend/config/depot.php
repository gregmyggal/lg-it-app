<?php

/** DEP-01 : dépôt de fichiers d'enfants sur les stages (voir docs/adr/0003). */
return [
    // Disque privé : jamais le disque public.
    'disque' => env('DEPOT_DISQUE', 'local'),

    'taille_max_octets' => (int) env('DEPOT_TAILLE_MAX_OCTETS', 10 * 1024 * 1024),

    // Quota par espace (stage entier ou une séance).
    'quota_espace_octets' => (int) env('DEPOT_QUOTA_ESPACE_OCTETS', 200 * 1024 * 1024),

    // Extension => types MIME réels acceptés (détection serveur, pas celle du navigateur).
    // Pas de html, svg, js, php, exécutables. Un .sb3 (Scratch) est une archive zip.
    'types' => [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'sb3' => ['application/zip', 'application/x-zip-compressed'],
        'sb2' => ['application/zip', 'application/x-zip-compressed'],
        // Roblox Studio : lieux (.rbxl/.rbxlx) et modèles (.rbxm/.rbxmx). Le type MIME détecté est générique (binaire ou XML) :
        // la vraie vérification est la signature ci-dessous.
        'rbxl' => ['application/octet-stream'],
        'rbxm' => ['application/octet-stream'],
        'rbxlx' => ['text/xml', 'application/xml', 'text/plain', 'application/octet-stream'],
        'rbxmx' => ['text/xml', 'application/xml', 'text/plain', 'application/octet-stream'],
    ],

    // DEP-02 : extensions acceptées quand c'est un enfant qui dépose (ni zip ni txt).
    'types_enfant' => ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf', 'sb3', 'sb2', 'rbxl', 'rbxm', 'rbxlx', 'rbxmx'],

    'avatars' => [
        'renard' => '🦊', 'tortue' => '🐢', 'panda' => '🐼', 'lion' => '🦁', 'pieuvre' => '🐙', 'hibou' => '🦉',
        'chat' => '🐱', 'chien' => '🐶', 'lapin' => '🐰', 'grenouille' => '🐸', 'pingouin' => '🐧', 'koala' => '🐨',
    ],

    // Les 12 images secrètes (l'enfant en choisit 2).
    'images' => [
        'fusee' => '🚀', 'pizza' => '🍕', 'ballon' => '⚽', 'arc_en_ciel' => '🌈', 'guitare' => '🎸', 'fraise' => '🍓',
        'soleil' => '🌞', 'etoile' => '⭐', 'velo' => '🚲', 'robot' => '🤖', 'fleur' => '🌻', 'glace' => '🍦',
    ],

    // Extension => début obligatoire du contenu (cherché dans les 512 premiers octets pour le XML, au tout début pour le binaire).
    'signatures' => [
        'rbxl' => ['debut' => '<roblox!'],
        'rbxm' => ['debut' => '<roblox!'],
        'rbxlx' => ['contient' => '<roblox'],
        'rbxmx' => ['contient' => '<roblox'],
    ],
];
