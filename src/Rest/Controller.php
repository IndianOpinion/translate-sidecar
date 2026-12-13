<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Rest;

use IndianOpinion\TranslateSidecar\Plugin;
use IndianOpinion\TranslateSidecar\Storage\Row;

/**
 * REST API under translate-sidecar/v1. Write routes need a capability; the
 * REST nonce is checked by core cookie authentication.
 */
final class Controller
{
    public const NS = 'translate-sidecar/v1';

    public function __construct(private readonly Plugin $plugin)
    {
    }

    public function register(): void
    {
        register_rest_route(self::NS, '/posts/(?P<id>\d+)/translations', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'listTranslations'],
                'permission_callback' => '__return_true',
                'args' => ['id' => ['type' => 'integer', 'required' => true]],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'request'],
                'permission_callback' => fn (): bool => Plugin::can('request'),
                'args' => [
                    'id' => ['type' => 'integer', 'required' => true],
                    'langs' => ['type' => 'array', 'items' => ['type' => 'string'], 'required' => true],
                    'replace' => ['type' => 'boolean', 'default' => false],
                    'dry_run' => ['type' => 'boolean', 'default' => false],
                ],
            ],
        ]);
        $id = ['type' => 'integer', 'required' => true];
        register_rest_route(self::NS, '/rows/(?P<id>\d+)', [
            'methods' => 'GET',
            'callback' => [$this, 'row'],
            'permission_callback' => fn (): bool => Plugin::can('review'),
            'args' => ['id' => $id],
        ]);
        foreach (['approve', 'reject', 'withdraw', 'rollback'] as $verb) {
            register_rest_route(self::NS, '/rows/(?P<id>\d+)/' . $verb, [
                'methods' => 'POST',
                'callback' => fn ($request) => $this->change($verb, $request),
                'permission_callback' => fn (): bool => Plugin::can('review'),
                'args' => self::rowArgs($verb) + ['id' => $id],
            ]);
        }
    }

    /**
     * Typed arguments of a row action, so core answers 400
     * `rest_invalid_param` for a wrong type and hands the handler real
     * booleans and strings.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function rowArgs(string $verb): array
    {
        return match ($verb) {
            'approve' => [
                'with_warnings' => ['type' => 'boolean', 'default' => false],
                'reason' => ['type' => 'string', 'default' => ''],
            ],
            'reject' => [
                'reason' => ['type' => 'string', 'default' => ''],
            ],
            default => [],
        };
    }

    /**
     * Public: routed translations only. Nothing about candidates.
     *
     * @return array<int, array<string, string>>
     */
    public function listTranslations(mixed $request): array
    {
        $id = (int) self::param($request, 'id');
        $out = [];
        foreach ($this->plugin->translations->routedLanguages($id) as $prefix => $lang) {
            $row = $this->plugin->translations->live($id, $prefix);
            $out[] = [
                'language' => $lang->hreflang,
                'prefix' => $prefix,
                'url' => (string) $this->plugin->translations->url($id, $prefix),
                'approved_gmt' => (string) ($row->approvedGmt ?? ''),
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function request(mixed $request): array
    {
        $langs = (array) self::param($request, 'langs');

        return $this->plugin->requester->request((int) self::param($request, 'id'), array_values(array_map('strval', $langs)), [
            'replace' => (bool) self::param($request, 'replace'),
            'dry_run' => (bool) self::param($request, 'dry_run'),
            'source' => 'rest',
            'user_id' => get_current_user_id(),
        ]);
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public function row(mixed $request): array|\WP_Error
    {
        $row = $this->plugin->store->find((int) self::param($request, 'id'));
        if ($row === null) {
            return new \WP_Error('not_found', 'No such translation.', ['status' => 404]);
        }

        return [
            'id' => $row->id,
            'post_id' => $row->postId,
            'lang' => $row->lang,
            'state' => $row->state,
            'title' => $row->title,
            'excerpt' => $row->excerpt,
            'content' => $row->content,
            'adapter' => $row->adapter,
            'reason' => $row->reason,
            'guard_report' => $row->guardReport,
            'approved_gmt' => $row->approvedGmt,
        ];
    }

    /**
     * @return array<string, mixed>|\WP_Error
     */
    public function change(string $verb, mixed $request): array|\WP_Error
    {
        $id = (int) self::param($request, 'id');
        $user = get_current_user_id();
        $review = $this->plugin->review;
        if ($verb === 'rollback') {
            $row = $this->plugin->store->find($id);
            if ($row === null) {
                return new \WP_Error('not_found', 'No such translation.', ['status' => 404]);
            }
            $result = $review->rollback($row->postId, $row->lang, $user);
        } else {
            // Checked again here so a request that reaches the handler
            // without core's argument validation (a filter, a direct call)
            // cannot turn the string "false" into true.
            $withWarnings = $verb === 'approve' ? self::boolParam($request, 'with_warnings') : false;
            $reason = $verb !== 'withdraw' ? self::stringParam($request, 'reason') : '';
            if ($withWarnings === null) {
                return self::invalid('with_warnings', 'boolean');
            }
            if ($reason === null) {
                return self::invalid('reason', 'string');
            }
            $result = match ($verb) {
                'approve' => $review->approve($id, $user, [
                    'with_warnings' => $withWarnings,
                    'reason' => $reason,
                ]),
                'reject' => $review->reject($id, $user, $reason),
                default => $review->withdraw($id, $user),
            };
        }
        if ($result instanceof \WP_Error) {
            $result->add_data(['status' => 409]);

            return $result;
        }
        $row = $this->plugin->store->find($id);

        return ['ok' => true, 'state' => $row !== null ? $row->state : Row::LIVE];
    }

    /**
     * A boolean parameter: absent is false; true, false, 1, 0 and their
     * string forms are accepted; anything else is null (invalid).
     */
    private static function boolParam(mixed $request, string $key): ?bool
    {
        $v = self::param($request, $key);
        if ($v === null || is_bool($v)) {
            return (bool) $v;
        }
        if (is_int($v) || is_string($v)) {
            return filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        return null;
    }

    /**
     * A string parameter: absent is empty; a scalar other than a string is
     * cast; an array or object is null (invalid).
     */
    private static function stringParam(mixed $request, string $key): ?string
    {
        $v = self::param($request, $key);
        if ($v === null) {
            return '';
        }

        return is_scalar($v) ? (string) $v : null;
    }

    private static function invalid(string $key, string $type): \WP_Error
    {
        return new \WP_Error('rest_invalid_param', sprintf('Invalid parameter: %s must be a %s.', $key, $type), ['status' => 400, 'params' => [$key => $type]]);
    }

    private static function param(mixed $request, string $key): mixed
    {
        if (is_object($request) && method_exists($request, 'get_param')) {
            return $request->get_param($key);
        }

        return is_array($request) ? ($request[$key] ?? null) : null;
    }
}
