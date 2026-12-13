<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar;

/**
 * Plugin settings: one autoloaded option array with defaults, plus the kill
 * switch and credit pause, which are read fresh every time.
 */
final class Settings
{
    public const OPTION = 'translate_sidecar_settings';
    public const KILL_OPTION = 'translate_sidecar_disabled';
    public const NETWORK_KILL_OPTION = 'translate_sidecar_network_disabled';
    public const CREDIT_PAUSE_OPTION = 'translate_sidecar_credit_pause_until';

    public const STALE_POLICIES = ['serve', 'hold_major', 'hold'];
    public const HEAD_MODES = ['auto', 'core', 'filters', 'rewrite'];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'source_lang' => '',
            'source_prefix' => '',
            'source_publish' => false,
            'source_index' => false,
            'post_types' => ['post'],
            'min_words' => 150,
            'adapter' => '',
            'daily_cap' => 100,
            'daily_chars' => 0,
            'stale_policy' => 'hold_major',
            'stale_major_share' => 0.20,
            'translate_alt' => true,
            'numbers_guard' => 'warn',
            'title_share' => 0.70,
            'body_share' => 0.60,
            'third_script' => 0.05,
            'ratio_min' => 0.4,
            'ratio_max' => 3.0,
            'unchanged_ceiling' => 0.20,
            'head_mode' => 'auto',
            'sitemap_max' => 2000,
            'sitemap_alternates' => false,
            'tick_interval' => 300,
            'jobs_per_tick' => 5,
            'time_budget' => 50,
            'use_queue' => false,
            'retention_days' => 30,
            'max_segments' => 200,
            'segment_budget' => 6000,
            'self_approval' => true,
            'do_not_translate' => [],
            'memory_days' => 180,
            'keep_versions' => 3,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->cache === null) {
            $stored = get_option(self::OPTION, []);
            $this->cache = array_merge(self::defaults(), is_array($stored) ? $stored : []);
        }

        return $this->cache;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function float(string $key): float
    {
        return (float) $this->get($key);
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    /** Upper bound for `min_words`. */
    public const MAX_MIN_WORDS = 10000;

    /** Bounds for `tick_interval`, in seconds: one minute to one day. */
    public const MIN_TICK = 60;
    public const MAX_TICK = 86400;

    /**
     * Saves validated settings. Unknown keys are dropped. A field that fails
     * validation keeps its current value and adds a message to the returned
     * list; the other fields are saved.
     *
     * @param array<string, mixed> $values
     * @return list<string> one message per refused field, empty when all were saved
     */
    public function save(array $values): array
    {
        $current = $this->all();
        $errors = [];
        foreach (self::validate($values) as $key => $message) {
            $values[$key] = $current[$key];
            $errors[] = $message;
        }
        $clean = self::sanitize(array_merge($current, $values));
        update_option(self::OPTION, $clean, true);
        $this->cache = null;

        return $errors;
    }

    /**
     * Checks the fields whose shape matters beyond their type. Only keys
     * present in `$values` are checked.
     *
     * @param array<string, mixed> $values
     * @return array<string, string> field to message, for each refused field
     */
    public static function validate(array $values): array
    {
        $errors = [];
        $text = static fn (mixed $v): ?string => is_scalar($v) ? trim((string) $v) : null;
        $list = static function (mixed $v): ?array {
            if (is_string($v)) {
                $v = preg_split('/[\r\n,]+/', $v) ?: [];
            }
            if (!is_array($v)) {
                return null;
            }
            $out = [];
            foreach ($v as $x) {
                if (!is_scalar($x)) {
                    return null;
                }
                $x = trim((string) $x);
                if ($x !== '') {
                    $out[] = $x;
                }
            }

            return $out;
        };

        if (array_key_exists('source_lang', $values)) {
            $v = $text($values['source_lang']);
            if ($v === null || ($v !== '' && !Language\Registry::hreflangIsWellFormed($v))) {
                $errors['source_lang'] = 'Source language must be a BCP 47 tag such as "en" or "en-GB", or empty to use the site language. It was not changed.';
            }
        }
        if (array_key_exists('source_prefix', $values)) {
            $v = $text($values['source_prefix']);
            if ($v === null || ($v !== '' && !Language\Registry::prefixIsWellFormed(strtolower($v)))) {
                $errors['source_prefix'] = 'Source prefix must look like "en" or "en-gb", or be empty. It was not changed.';
            }
        }
        if (array_key_exists('adapter', $values)) {
            $v = $text($values['adapter']);
            if ($v === null || ($v !== '' && preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $v) !== 1)) {
                $errors['adapter'] = 'Adapter must be an adapter name (letters, digits, "-", "_" or "."), or empty. It was not changed.';
            }
        }
        if (array_key_exists('post_types', $values)) {
            $v = $list($values['post_types']);
            $bad = [];
            foreach ($v ?? [] as $type) {
                if (preg_match('/^[a-z0-9_-]{1,20}$/', $type) !== 1 || !post_type_exists($type)) {
                    $bad[] = $type;
                }
            }
            if ($v === null || $bad !== []) {
                $errors['post_types'] = 'Post types must be registered post type names. Not registered: ' . implode(', ', $bad) . '. Post types were not changed.';
            }
        }
        if (array_key_exists('do_not_translate', $values)) {
            $v = $list($values['do_not_translate']);
            $bad = array_filter($v ?? [], static fn (string $x): bool => preg_match('/[<>]/', $x) === 1);
            if ($v === null || $bad !== []) {
                $errors['do_not_translate'] = 'Do-not-translate terms are plain text and may not contain "<" or ">". The list was not changed.';
            }
        }
        if (array_key_exists('min_words', $values)) {
            $v = $text($values['min_words']);
            if ($v === null || preg_match('/^\d+$/', $v) !== 1 || (int) $v > self::MAX_MIN_WORDS) {
                $errors['min_words'] = sprintf('Minimum words must be a whole number from 0 to %d. It was not changed.', self::MAX_MIN_WORDS);
            }
        }
        if (array_key_exists('tick_interval', $values)) {
            $v = $text($values['tick_interval']);
            if ($v === null || preg_match('/^\d+$/', $v) !== 1 || (int) $v < self::MIN_TICK || (int) $v > self::MAX_TICK) {
                $errors['tick_interval'] = sprintf('Tick interval must be from %d to %d seconds. It was not changed.', self::MIN_TICK, self::MAX_TICK);
            }
        }

        return $errors;
    }

    public function reset(): void
    {
        $this->cache = null;
    }

    /**
     * @param array<string, mixed> $in
     * @return array<string, mixed>
     */
    public static function sanitize(array $in): array
    {
        $d = self::defaults();
        $out = [];
        foreach ($d as $key => $default) {
            $v = $in[$key] ?? $default;
            if (is_bool($default)) {
                $out[$key] = (bool) $v;
            } elseif (is_int($default)) {
                $out[$key] = max(0, (int) $v);
            } elseif (is_float($default)) {
                $out[$key] = max(0.0, (float) $v);
            } elseif (is_array($default)) {
                if (is_string($v)) {
                    $v = preg_split('/[\r\n,]+/', $v) ?: [];
                }
                $out[$key] = array_values(array_filter(array_map(
                    static fn ($x): string => trim((string) $x),
                    is_array($v) ? $v : []
                ), static fn (string $x): bool => $x !== ''));
            } else {
                $out[$key] = trim((string) $v);
            }
        }
        if (!in_array($out['stale_policy'], self::STALE_POLICIES, true)) {
            $out['stale_policy'] = $d['stale_policy'];
        }
        if (!in_array($out['head_mode'], self::HEAD_MODES, true)) {
            $out['head_mode'] = $d['head_mode'];
        }
        if (!in_array($out['numbers_guard'], ['warn', 'fail'], true)) {
            $out['numbers_guard'] = 'warn';
        }
        $out['source_prefix'] = strtolower($out['source_prefix']);
        $out['sitemap_max'] = min(50000, max(1, $out['sitemap_max']));
        $out['jobs_per_tick'] = max(1, $out['jobs_per_tick']);
        $out['tick_interval'] = self::tickInterval($out['tick_interval']);
        $out['min_words'] = min(self::MAX_MIN_WORDS, $out['min_words']);
        $out['max_segments'] = max(1, $out['max_segments']);
        $out['segment_budget'] = max(200, $out['segment_budget']);
        $out['keep_versions'] = max(1, min(10, $out['keep_versions']));
        if ($out['post_types'] === []) {
            $out['post_types'] = ['post'];
        }

        return $out;
    }

    /**
     * A tick interval inside the allowed bounds, whatever was stored.
     */
    public static function tickInterval(int $seconds): int
    {
        return max(self::MIN_TICK, min(self::MAX_TICK, $seconds));
    }

    /**
     * The site's source language as a BCP 47 tag. A stored value that is not
     * a well-formed tag (written before validation existed, or straight to
     * the option) is ignored in favour of the site language.
     */
    public function sourceLanguage(): string
    {
        $tag = (string) $this->get('source_lang');
        if ($tag !== '' && !Language\Registry::hreflangIsWellFormed($tag)) {
            $tag = '';
        }
        if ($tag === '') {
            $tag = str_replace('_', '-', (string) get_locale());
        }

        return $tag !== '' ? $tag : 'en';
    }

    /**
     * The URL prefix registered for the source language, or empty.
     */
    public function sourcePrefix(): string
    {
        return (string) $this->get('source_prefix');
    }

    /**
     * The source language's Open Graph locale.
     */
    public function sourceLocale(): string
    {
        return str_replace('-', '_', $this->sourceLanguage());
    }

    public function dailyCap(): int
    {
        if (defined('TRANSLATE_SIDECAR_DAILY_CAP')) {
            return max(0, (int) constant('TRANSLATE_SIDECAR_DAILY_CAP'));
        }

        return $this->int('daily_cap');
    }

    /**
     * True when calls are allowed: not killed by option, constant or
     * network switch. Read fresh, never from a cache.
     */
    public function isEnabled(): bool
    {
        if (defined('TRANSLATE_SIDECAR_DISABLED') && constant('TRANSLATE_SIDECAR_DISABLED')) {
            return false;
        }
        wp_cache_delete(self::KILL_OPTION, 'options');
        if ((bool) get_option(self::KILL_OPTION, false)) {
            return false;
        }
        if (is_multisite() && (bool) get_site_option(self::NETWORK_KILL_OPTION, false)) {
            return false;
        }

        return true;
    }

    public function setKillSwitch(bool $on): void
    {
        update_option(self::KILL_OPTION, $on ? 1 : 0, false);
    }

    /**
     * Unix time until which calls are paused after an exhausted-credit
     * error, or 0.
     */
    public function creditPausedUntil(): int
    {
        wp_cache_delete(self::CREDIT_PAUSE_OPTION, 'options');

        return (int) get_option(self::CREDIT_PAUSE_OPTION, 0);
    }

    public function pauseCreditUntil(int $until): void
    {
        update_option(self::CREDIT_PAUSE_OPTION, $until, false);
    }

    /**
     * @return list<string>
     */
    public function postTypes(): array
    {
        $types = (array) apply_filters('translate_sidecar_post_types', (array) $this->get('post_types'));

        return array_values(array_unique(array_map('strval', $types)));
    }
}
