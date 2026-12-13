<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Tests\Unit;

use IndianOpinion\TranslateSidecar\Storage\Schema;
use IndianOpinion\TranslateSidecar\Storage\WpdbStore;
use IndianOpinion\TranslateSidecar\Tests\Support\OptionsTableWpdb;
use PHPUnit\Framework\TestCase;

/**
 * Issue 24: a holder that overran and was taken over must not release the
 * new holder's lock. Each store stands for one PHP process; they share one
 * options table.
 */
final class LockTest extends TestCase
{
    /** @var \ArrayObject<string, string> */
    private \ArrayObject $table;

    protected function setUp(): void
    {
        \WpStub::reset();
        $this->table = new \ArrayObject();
    }

    private function process(): WpdbStore
    {
        $wpdb = new OptionsTableWpdb($this->table);

        return new WpdbStore($wpdb, new Schema($wpdb));
    }

    public function testOverrunHolderCannotReleaseTheTakeoverHoldersLock(): void
    {
        $a = $this->process();
        $b = $this->process();
        $c = $this->process();
        self::assertTrue($a->lock('tick', 60));
        self::assertFalse($b->lock('tick', 60), 'Held and not expired.');

        (new OptionsTableWpdb($this->table))->expire('tick');
        self::assertTrue($b->lock('tick', 60), 'An expired lock is taken over.');
        $bRow = $this->table['translate_sidecar_lock_tick'];

        $a->unlock('tick');
        self::assertSame($bRow, $this->table['translate_sidecar_lock_tick'] ?? null, "B's row survives A's release.");
        self::assertFalse($c->lock('tick', 60), 'C is refused while B holds the lock.');

        $b->unlock('tick');
        self::assertArrayNotHasKey('translate_sidecar_lock_tick', $this->table->getArrayCopy());
        self::assertTrue($c->lock('tick', 60));
    }

    public function testUnlockWithoutHoldingDoesNothing(): void
    {
        $a = $this->process();
        self::assertTrue($a->lock('row_1_fr', 30));
        $this->process()->unlock('row_1_fr');
        self::assertArrayHasKey('translate_sidecar_lock_row_1_fr', $this->table->getArrayCopy());
        $a->unlock('row_1_fr');
        $a->unlock('row_1_fr');
        self::assertSame([], $this->table->getArrayCopy());
    }

    public function testALockLeftBy010IsReadAndTakenOverWhenExpired(): void
    {
        $this->table['translate_sidecar_lock_tick'] = (string) (time() + 60);
        self::assertFalse($this->process()->lock('tick', 60), 'A live bare-expiry lock still holds.');
        $this->table['translate_sidecar_lock_tick'] = (string) (time() - 1);
        $b = $this->process();
        self::assertTrue($b->lock('tick', 60));
        self::assertStringContainsString(':', $this->table['translate_sidecar_lock_tick']);
    }
}
