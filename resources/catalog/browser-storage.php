<?php

declare(strict_types=1);

/*
 * What the components store in the reader's browser, one entry per key a component writes. Read
 * through BrowserStorage::entries() and BrowserStorage::of(), which every caller uses; this file is
 * data and holds no logic. The fields and what they mean are described on BrowserStorage::entries().
 */

return [
    [
        'component' => 'announcement-banner',
        'key' => 'wk-banner:{dismiss-key}',
        'key_from' => 'dismiss-key',
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader dismisses a banner that has a dismiss-key and keeps persist on, its default',
        // A banner with a key is dismissible unless `dismissible` says otherwise, and a strip never is.
        'written_with' => [
            'persist' => ['value' => true, 'default' => true],
            'dismissible' => ['value' => true, 'default' => true],
            'strip' => ['value' => false, 'default' => false],
        ],
    ],
    [
        'component' => 'app-rail',
        'key' => '{persist}',
        'key_from' => 'persist',
        'stores' => ['local', 'cookie'],
        'store_from' => 'persist-driver',
        'written' => 'when the reader widens or narrows an expandable rail',
        'written_with' => ['expandable' => ['value' => true, 'default' => false]],
    ],
    [
        'component' => 'card',
        'key' => '{persist}',
        'key_from' => 'persist',
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader opens or closes a collapsible card',
        'written_with' => ['collapsible' => ['value' => true, 'default' => false]],
    ],
    [
        'component' => 'color-picker',
        'key' => 'wk-color-picker-recents',
        'key_from' => 'recents-key',
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader settles on a color: at the end of a drag, on a swatch, a recent color, the eyedropper or a typed value; it keeps the last eight',
        'written_with' => [
            'popover' => ['value' => true, 'default' => false],
            'with-recents' => ['value' => true, 'default' => true],
        ],
    ],
    [
        'component' => 'external-link-question',
        'key' => 'wirekit-external-links-trusted',
        'key_from' => null,
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader trusts a host, with remember set to browser, its default',
        // The default comes from `components.external-link-question.remember` in the configuration.
        'written_with' => ['remember' => ['value' => 'browser', 'default' => 'browser']],
    ],
    [
        'component' => 'reading-bookmark',
        'key' => '{key}',
        'key_from' => 'key',
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader comes to rest after scrolling further than the threshold; removed once the reader is back at the top',
        'written_with' => null,
    ],
    [
        'component' => 'shortcuts',
        'key' => 'wk-shortcuts-single-keys',
        'key_from' => null,
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader turns off the shortcuts on a single key; removed when the reader turns them on again',
        'written_with' => null,
    ],
    [
        'component' => 'sidebar',
        'key' => '{persist}',
        'key_from' => 'persist',
        'stores' => ['local', 'cookie'],
        'store_from' => 'persist-driver',
        'written' => 'when the reader folds or unfolds a collapsible sidebar',
        'written_with' => ['collapsible' => ['value' => true, 'default' => false]],
    ],
    [
        'component' => 'sidebar',
        'key' => '{persist}-width',
        'key_from' => 'persist',
        'stores' => ['local', 'cookie'],
        'store_from' => 'persist-driver',
        'written' => 'when the reader drags a resizable sidebar to a width, or moves its edge with the keys',
        'written_with' => ['resizable' => ['value' => true, 'default' => false]],
    ],
    [
        'component' => 'sidebar.collapsible',
        'key' => '{persist}',
        'key_from' => 'persist',
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader opens or closes the section',
        'written_with' => ['foldable' => ['value' => true, 'default' => true]],
    ],
    [
        'component' => 'sidebar.group',
        'key' => '{persist}',
        'key_from' => 'persist',
        'stores' => ['local'],
        'store_from' => null,
        'written' => 'when the reader opens or closes a collapsible group',
        'written_with' => ['collapsible' => ['value' => true, 'default' => false]],
    ],
    [
        'component' => 'theme-controller',
        'key' => 'wirekit-theme',
        'key_from' => 'wirekit.theme.storage_key',
        'stores' => ['local', 'cookie'],
        'store_from' => 'wirekit.theme.storage',
        'written' => 'when the reader picks light or dark; picking the system theme removes it',
        'written_with' => null,
    ],
];
