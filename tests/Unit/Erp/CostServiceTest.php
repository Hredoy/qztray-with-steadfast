<?php

namespace Tests\Unit\Erp;

use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CostServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_writes_history_and_updates_last_and_simple_avg(): void
    {
        $v = ProductVariant::factory()->create();
        $user = User::factory()->create();
        $svc = new CostService;

        $svc->setLastCost($v, 100, 'manual', null, $user);
        $svc->setLastCost($v, 200, 'manual');

        $v->refresh();
        $this->assertEquals(200, $v->last_cost);
        $this->assertEquals(150, $v->avg_cost);
        $rows = $v->costHistory()->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertNull($rows[0]->old_cost);
        $this->assertEquals(100, $rows[1]->old_cost);
        $this->assertEquals($user->id, $rows[0]->user_id);
        $this->assertSame('manual', $rows[1]->source);
    }

    public function test_weighted_avg_by_received_qty(): void
    {
        $v = ProductVariant::factory()->create(['stock' => 0]);
        $svc = new CostService;
        $svc->setLastCost($v, 100, 'purchase', null, null, 10);
        $v->update(['stock' => 10]);
        $svc->setLastCost($v, 200, 'purchase', null, null, 30);

        $this->assertEquals(175, $v->refresh()->avg_cost); // (100*10+200*30)/40
    }
}
