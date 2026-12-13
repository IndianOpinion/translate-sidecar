<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Tests\Unit;

use IndianOpinion\TranslateSidecar\Privacy;
use IndianOpinion\TranslateSidecar\Storage\Row;
use IndianOpinion\TranslateSidecar\Tests\Support\TestCase;

/**
 * Issue 21: rows keyed by created_by and approved_by are covered by a
 * personal data exporter and eraser.
 */
final class PrivacyTest extends TestCase
{
    private function row(int $post, int $createdBy, int $approvedBy, string $note = ''): int
    {
        $r = new Row();
        $r->postId = $post;
        $r->lang = 'fr';
        $r->state = $approvedBy > 0 ? Row::LIVE : Row::CANDIDATE;
        $r->createdBy = $createdBy;
        $r->approvedBy = $approvedBy;
        $r->note = $note;
        $r->createdGmt = '2026-12-01 10:00:00';
        $r->approvedGmt = $approvedBy > 0 ? '2026-12-02 10:00:00' : null;

        return $this->store->insert($r);
    }

    public function testRegisteredThroughCoreFiltersAndExportsTheUsersRows(): void
    {
        \WpStub::$users = [5 => 'canary@example.test', 6 => 'other@example.test'];
        $this->plugin->boot();
        $exporters = apply_filters('wp_privacy_personal_data_exporters', []);
        $erasers = apply_filters('wp_privacy_personal_data_erasers', []);
        self::assertArrayHasKey(Privacy::ID, $exporters);
        self::assertArrayHasKey(Privacy::ID, $erasers);

        $mine = $this->row(1, 5, 0);
        $approved = $this->row(2, 6, 5, 'Names only');
        $this->row(3, 6, 6, 'not mine');

        $out = ($exporters[Privacy::ID]['callback'])('canary@example.test', 1);
        self::assertTrue($out['done']);
        self::assertSame(['translate-sidecar-row-' . $mine, 'translate-sidecar-row-' . $approved], array_column($out['data'], 'item_id'));
        $fields = array_column($out['data'][1]['data'], 'value', 'name');
        self::assertSame('reviewed', $fields['Your part']);
        self::assertSame('Names only', $fields['Review note']);
        self::assertArrayNotHasKey('Review note', array_column($out['data'][0]['data'], 'value', 'name'));

        self::assertSame(['data' => [], 'done' => true], ($exporters[Privacy::ID]['callback'])('nobody@example.test', 1));
    }

    public function testEraseRemovesTheUserIdAndReportsWhatIsKept(): void
    {
        \WpStub::$users = [5 => 'canary@example.test'];
        $privacy = new Privacy($this->store);
        $a = $this->row(1, 5, 5, 'edited by 5');
        $b = $this->row(2, 6, 5, 'withdrawn by 5');
        $c = $this->row(3, 6, 6, 'edited by 6');

        $r = $privacy->erase('canary@example.test');
        self::assertTrue($r['items_removed']);
        self::assertTrue($r['items_retained']);
        self::assertTrue($r['done']);
        self::assertStringContainsString('2 translation rows', $r['messages'][0]);

        self::assertSame([0, 0, 'edited'], [$this->store->find($a)?->createdBy, $this->store->find($a)?->approvedBy, $this->store->find($a)?->note]);
        self::assertSame([6, 0, 'withdrawn'], [$this->store->find($b)?->createdBy, $this->store->find($b)?->approvedBy, $this->store->find($b)?->note]);
        self::assertSame([6, 6, 'edited by 6'], [$this->store->find($c)?->createdBy, $this->store->find($c)?->approvedBy, $this->store->find($c)?->note], 'Another user untouched.');
        self::assertSame([], $this->store->rowsForUser(5, 0, 100));

        $again = $privacy->erase('canary@example.test');
        self::assertFalse($again['items_removed']);
        self::assertSame([], $again['messages']);
    }
}
