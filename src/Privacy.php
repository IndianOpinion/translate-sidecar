<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar;

use IndianOpinion\TranslateSidecar\Storage\Store;

/**
 * Personal data exporter and eraser for the translation rows a user
 * requested (`created_by`) or reviewed (`approved_by`).
 *
 * Export lists those rows. Erasure removes the user's id from them; the
 * rows themselves, the translated text and reviewer reasons stay, because
 * they are the site's editorial record and published content, and the
 * eraser says so.
 */
final class Privacy
{
    public const ID = 'translate-sidecar';
    public const PAGE = 100;

    public function __construct(private readonly Store $store)
    {
    }

    public function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [$this, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [$this, 'erasers']);
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public function exporters(mixed $exporters): mixed
    {
        if (is_array($exporters)) {
            $exporters[self::ID] = ['exporter_friendly_name' => 'Translations (translate-sidecar)', 'callback' => [$this, 'export']];
        }

        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public function erasers(mixed $erasers): mixed
    {
        if (is_array($erasers)) {
            $erasers[self::ID] = ['eraser_friendly_name' => 'Translations (translate-sidecar)', 'callback' => [$this, 'erase']];
        }

        return $erasers;
    }

    /**
     * @return array{data: list<array<string, mixed>>, done: bool}
     */
    public function export(mixed $email, mixed $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0) {
            return ['data' => [], 'done' => true];
        }
        $page = max(1, (int) $page);
        $rows = $this->store->rowsForUser($userId, ($page - 1) * self::PAGE, self::PAGE);
        $data = [];
        foreach ($rows as $row) {
            $roles = [];
            if ($row->createdBy === $userId) {
                $roles[] = 'requested or edited';
            }
            if ($row->approvedBy === $userId) {
                $roles[] = 'reviewed';
            }
            $items = [
                ['name' => 'Translation row', 'value' => (string) $row->id],
                ['name' => 'Post ID', 'value' => (string) $row->postId],
                ['name' => 'Language', 'value' => $row->lang],
                ['name' => 'State', 'value' => $row->state],
                ['name' => 'Your part', 'value' => implode(', ', $roles)],
                ['name' => 'Created (UTC)', 'value' => (string) $row->createdGmt],
            ];
            if ($row->approvedBy === $userId) {
                $items[] = ['name' => 'Reviewed (UTC)', 'value' => (string) $row->approvedGmt];
                if ($row->note !== '') {
                    $items[] = ['name' => 'Review note', 'value' => $row->note];
                }
            }
            $data[] = [
                'group_id' => self::ID,
                'group_label' => 'Translations',
                'item_id' => 'translate-sidecar-row-' . $row->id,
                'data' => $items,
            ];
        }

        return ['data' => $data, 'done' => count($rows) < self::PAGE];
    }

    /**
     * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
     */
    public function erase(mixed $email, mixed $page = 1): array
    {
        $userId = self::userId($email);
        if ($userId === 0 || !$this->store->isWritable()) {
            return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        }
        $changed = $this->store->anonymiseUser($userId);
        $messages = [];
        if ($changed > 0) {
            $messages[] = sprintf('translate-sidecar: the user was removed from %d translation rows. The rows, their translated text and any review notes were kept as the site\'s editorial record.', $changed);
        }

        return ['items_removed' => $changed > 0, 'items_retained' => $changed > 0, 'messages' => $messages, 'done' => true];
    }

    private static function userId(mixed $email): int
    {
        if (!is_string($email) || $email === '' || !function_exists('get_user_by')) {
            return 0;
        }
        $user = get_user_by('email', $email);

        return $user instanceof \WP_User ? (int) $user->ID : 0;
    }
}
