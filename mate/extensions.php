<?php

// This file is managed by Mate - use `discover` or `skills:*` commands
// over manual editing. Only changes to `mode` or `enabled` are kept,
// every other key is overwritten by Mate.

return [
    'survos/deployment-bundle' => [
        'enabled' => true,
        'skills' => [
            'dokku-deploy' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/survos/deployment-bundle/skills/dokku-deploy',
                'source_hash' => 'sha256:39b1e632be676f24774701cb4ec882db1d8b1bc98187afaa9f1654c57543fd4e',
                'hash' => 'sha256:c85a60e23f50015dc1425df230fc45cbe383611c4bcd3ca17b699f8bb7360b46',
                'targets' => [
                    '.agents/skills/mate-dokku-deploy',
                    '.claude/skills/mate-dokku-deploy',
                ],
            ],
        ],
    ],
    'survos/jsonl-bundle' => [
        'enabled' => true,
        'skills' => [
            'survos-jsonl' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/survos/jsonl-bundle/skills/survos-jsonl',
                'source_hash' => 'sha256:b132a09e220aa0b7de2ae9745c6f3053dd36f055dc8950875bf96923959e1abd',
                'hash' => 'sha256:40e6d8624e8eb99014b7b0df902c123e76a3b94bf5fb7d1a61129de9d6fefa00',
                'targets' => [
                    '.agents/skills/mate-survos-jsonl',
                    '.claude/skills/mate-survos-jsonl',
                ],
            ],
        ],
    ],
    'symfony/ai-mate' => [
        'enabled' => true,
        'skills' => [
            'php-environment-check' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-mate/skills/php-environment-check',
                'source_hash' => 'sha256:475400c87571d228335fb80f414c56a80110e182268df65f9f84bc9bfb2aa6f3',
                'hash' => 'sha256:56de92962de6233284c439de64b1cef66487c56c07e6c3357658139cf4d82527',
                'targets' => [
                    '.agents/skills/mate-php-environment-check',
                    '.claude/skills/mate-php-environment-check',
                ],
            ],
            'system-information' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-mate/skills/system-information',
                'source_hash' => 'sha256:7249544b603ecd416fae22cd92b465257619306f88a50dc8efd9653606e9e460',
                'hash' => 'sha256:fcbfe6ea831b35299f5ba646bf63dbd761e184e7ad196087a350a060f9915973',
                'targets' => [
                    '.agents/skills/mate-system-information',
                    '.claude/skills/mate-system-information',
                ],
            ],
        ],
    ],
];
