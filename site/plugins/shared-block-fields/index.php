<?php

use Kirby\Cms\App as Kirby;
use Kirby\Cms\Block;
use Kirby\Content\Field;

/**
 * Fields inside blocks cannot be made untranslatable with `translate: false`
 * (Kirby only honours it on top-level fields). Every language stores its own
 * copy of the blocks JSON, so images, links, etc. drift apart.
 *
 * `$block->shared('illustration')` returns the field from the same block
 * (matched by id) in the default language, and falls back to the block's own
 * value when the block does not exist there.
 */

/**
 * Index every block-like entry (an array with "id" and "content") found in the
 * given data, at any depth.
 */
$collect = function (mixed $data, array &$map) use (&$collect): void {
    if (is_string($data)) {
        $trimmed = ltrim($data);
        if ($trimmed === '' || ($trimmed[0] !== '[' && $trimmed[0] !== '{')) {
            return;
        }
        $decoded = json_decode($data, true);
        if (!is_array($decoded)) {
            return;
        }
        $data = $decoded;
    }

    if (!is_array($data)) {
        return;
    }

    if (isset($data['id'], $data['content']) && is_array($data['content'])) {
        $map[$data['id']] = $data['content'];
    }

    foreach ($data as $value) {
        $collect($value, $map);
    }
};


/**
 * Non-translatable fields per block type. Keep in sync with the blueprints
 * (every field that has `translate: false` inside a block).
 */
final class SharedBlockFields
{
    /** Translation fields captured before a save, by page id. */
    public static array $before = [];

    public const FIELDS = [
        'split'          => ['illustration', 'gallery', 'side'],
        'slideshow'      => ['autoplay'],
        'slideshow-item' => ['image', 'link'],
        'index-entry'    => ['illustration', 'attachments', 'link'],
    ];

    /**
     * Blueprint defaults of those fields. A block created in a translation
     * never receives them (the Panel disables the fields there), so they are
     * applied when the block is carried over to the default language.
     */
    public const DEFAULTS = [
        'split'     => ['side' => 'auto'],
        'slideshow' => ['autoplay' => '4'],
    ];

    /** Decodes a stored blocks value into a list of blocks, or null. */
    public static function decode(mixed $value): ?array
    {
        if (is_string($value)) {
            $trimmed = ltrim($value);
            if ($trimmed === '' || $trimmed[0] !== '[') {
                return null;
            }
            $value = json_decode($value, true);
        }

        if (!is_array($value) || $value === [] || !array_is_list($value)) {
            return null;
        }

        foreach ($value as $block) {
            if (!is_array($block) || !isset($block['id'], $block['type']) || !is_array($block['content'] ?? null)) {
                return null;
            }
        }

        return $value;
    }

    /**
     * Mirrors the structure of the default-language blocks into the target
     * blocks: same blocks in the same order, with the non-translatable fields
     * taken from the default language. Translatable fields stay untouched.
     */
    public static function sync(array $source, array $target): array
    {
        $existing = [];
        foreach ($target as $block) {
            $existing[$block['id']] = $block;
        }

        $result = [];
        foreach ($source as $src) {
            $block = $existing[$src['id']] ?? [
                'content'  => [],
                'id'       => $src['id'],
                'isHidden' => $src['isHidden'] ?? false,
                'type'     => $src['type'],
            ];

            foreach (self::FIELDS[$src['type']] ?? [] as $field) {
                if (array_key_exists($field, $src['content'])) {
                    $block['content'][$field] = $src['content'][$field];
                } else {
                    unset($block['content'][$field]);
                }
            }

            // nested blocks (slideshow items, index entries)
            foreach ($src['content'] as $key => $value) {
                $nested = self::decode($value);
                if ($nested === null) {
                    continue;
                }
                $current = self::decode($block['content'][$key] ?? null) ?? [];
                $synced  = self::sync($nested, $current);
                // keep the storage format of the source (JSON string or array)
                $block['content'][$key] = is_string($value)
                    ? json_encode($synced, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $synced;
            }

            $result[] = $block;
        }

        return $result;
    }

    /**
     * Applies structural changes made in a translation to the default
     * language: blocks added there are created in the default language,
     * blocks removed there are removed from it. Text is copied as a
     * placeholder for the editors of the default language.
     *
     * @param array $before the translation's blocks before the save
     * @param array $after  the translation's blocks after the save
     * @param array $source the default language's blocks
     */
    public static function reconcile(array $before, array $after, array $source): array
    {
        $beforeIds = array_column($before, 'id');
        $afterIds  = array_column($after, 'id');
        $removed   = array_diff($beforeIds, $afterIds);

        $result = array_values(array_filter(
            $source,
            fn ($block) => !in_array($block['id'], $removed, true)
        ));

        $beforeById = [];
        foreach ($before as $block) {
            $beforeById[$block['id']] = $block;
        }
        $afterById = [];
        foreach ($after as $block) {
            $afterById[$block['id']] = $block;
        }

        // blocks added in the translation
        $previous = null;
        foreach ($after as $block) {
            $ids = array_column($result, 'id');
            if (!isset($beforeById[$block['id']]) && !in_array($block['id'], $ids, true)) {
                $position = $previous === null ? 0 : array_search($previous, $ids, true);
                $position = $position === false ? count($result) : ($previous === null ? 0 : $position + 1);
                foreach (self::DEFAULTS[$block['type']] ?? [] as $field => $default) {
                    $block['content'][$field] ??= $default;
                }
                array_splice($result, $position, 0, [$block]);
            }
            $previous = $block['id'];
        }

        // nested blocks of blocks that exist in both
        foreach ($result as $i => $block) {
            $counterpart = $afterById[$block['id']] ?? null;
            if ($counterpart === null) {
                continue;
            }
            foreach ($block['content'] as $key => $value) {
                $nested = self::decode($value);
                $nestedAfter = self::decode($counterpart['content'][$key] ?? null);
                if ($nested === null && $nestedAfter === null) {
                    continue;
                }
                $nestedBefore = self::decode($beforeById[$block['id']]['content'][$key] ?? null) ?? [];
                $merged = self::reconcile($nestedBefore, $nestedAfter ?? [], $nested ?? []);
                $result[$i]['content'][$key] = is_string($value)
                    ? json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $merged;
            }
        }

        return $result;
    }

    /**
     * After a save in a translation, carries added/removed blocks over to the
     * default language. $before holds the translation's fields before the save.
     */
    public static function reconcilePage(\Kirby\Cms\Page $page, string $code, array $before): void
    {
        $kirby   = kirby();
        $default = $kirby->defaultLanguage();
        $version = $page->version('latest');

        if ($default === null || $default->code() === $code || !$version->exists($default)) {
            return;
        }

        $source = $version->read($default) ?? [];
        $after  = $version->read($code) ?? [];
        $dirty  = false;

        foreach ($after as $key => $value) {
            $afterBlocks = self::decode($value);
            if ($afterBlocks === null) {
                continue;
            }
            $sourceBlocks = self::decode($source[$key] ?? null) ?? [];
            $merged  = self::reconcile(self::decode($before[$key] ?? null) ?? [], $afterBlocks, $sourceBlocks);
            $encoded = json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded !== ($source[$key] ?? null)) {
                $source[$key] = $encoded;
                $dirty = true;
            }
        }

        if ($dirty) {
            $version->save($source, $default, true);
        }
    }

    /** Syncs all non-default translations of a page. Returns the languages changed. */
    public static function syncPage(\Kirby\Cms\Page $page): array
    {
        $kirby   = kirby();
        $default = $kirby->defaultLanguage();
        if ($default === null) {
            return [];
        }

        $version = $page->version('latest');
        $source  = $version->exists($default) ? $version->read($default) : null;
        if (!$source) {
            return [];
        }

        $changed = [];
        foreach ($kirby->languages() as $language) {
            if ($language->isDefault() || !$version->exists($language)) {
                continue;
            }

            $fields = $version->read($language) ?? [];
            $dirty  = false;

            foreach ($source as $key => $value) {
                $blocks = self::decode($value);
                if ($blocks === null) {
                    continue;
                }
                $current = self::decode($fields[$key] ?? null) ?? [];
                $synced  = self::sync($blocks, $current);
                $encoded = is_string($value)
                    ? json_encode($synced, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : $synced;

                if ($encoded !== ($fields[$key] ?? null)) {
                    $fields[$key] = $encoded;
                    $dirty = true;
                }
            }

            if ($dirty) {
                $version->save($fields, $language, true);
                $changed[] = $language->code();
            }
        }

        return $changed;
    }
}

Kirby::plugin('centro-sur/shared-block-fields', [
    'hooks' => [
        // Keep the non-translatable block fields of every translation in step
        // with the default language, so the Panel shows the current values.
        // Runs after saves in any language, because saving a translation
        // makes Kirby drop those fields from it.
        'page.update:before' => function (\Kirby\Cms\Page $page) {
            $code = kirby()->language()?->code();
            if ($code !== null) {
                $version = $page->version('latest');
                SharedBlockFields::$before[$page->id()] = $version->exists($code) ? ($version->read($code) ?? []) : [];
            }
        },
        'page.update:after' => function (\Kirby\Cms\Page $newPage, \Kirby\Cms\Page $oldPage) {
            static $running = false;
            if ($running) {
                return;
            }
            $running = true;
            try {
                $code   = kirby()->language()?->code();
                $before = SharedBlockFields::$before[$newPage->id()] ?? null;
                if ($code !== null && $before !== null) {
                    SharedBlockFields::reconcilePage($newPage, $code, $before);
                }
                SharedBlockFields::syncPage($newPage);
            } finally {
                $running = false;
            }
        },
    ],
    'blockMethods' => [
        'shared' => function (string $field) use ($collect): Field {
            /** @var Block $this */
            $kirby   = kirby();
            $default = $kirby->defaultLanguage();
            $parent  = $this->parent();

            if (
                $default === null ||
                $kirby->language()?->isDefault() !== false ||
                $parent === null
            ) {
                return $this->content()->get($field);
            }

            static $cache = [];
            $key = $parent->id() ?? '';
            $key = $parent::class . ':' . $key;

            if (!isset($cache[$key])) {
                $map = [];
                foreach ($parent->content($default->code())->toArray() as $value) {
                    $collect($value, $map);
                }
                $cache[$key] = $map;
            }

            $content = $cache[$key][$this->id()] ?? null;

            if ($content === null) {
                return $this->content()->get($field);
            }

            // block field names are case-insensitive in Kirby content
            $content = array_change_key_case($content, CASE_LOWER);

            return new Field($parent, $field, $content[strtolower($field)] ?? null);
        },
    ],
]);
