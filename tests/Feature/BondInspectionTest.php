<?php

namespace Tests\Feature;

use App\Models\Bond;
use App\Models\BondItem;
use App\Models\Stack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BondInspectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_inspection_page_renders_standalone_without_core_nav_or_edit_links(): void
    {
        $response = $this->get(route('bonds.inspect'));

        $response->assertStatus(200);
        $response->assertSee('نظام فحص السندات');
        $response->assertDontSee('Stacking Dashboard');
        $response->assertDontSee('Bonds Archive');
        $response->assertDontSee('Upload Images');
        $response->assertDontSee('تعديل السند');
    }

    public function test_inspection_lookup_finds_padded_serial_stack_and_related_bonds(): void
    {
        $stack = Stack::create([
            'stack_name' => 'دفتر اختبار 1',
            'start_serial' => 851,
            'end_serial' => 900,
        ]);

        $bond1 = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_RECEIPT,
            'bond_serial' => '00851',
            'date' => '2026-01-10',
            'operation_name' => 'جسر النصر',
            'received_from' => 'احمد غالب',
        ]);
        BondItem::create([
            'bond_id' => $bond1->id,
            'item_description' => 'اسمنت',
            'quantity' => 50,
        ]);

        $bond2 = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_RECEIPT,
            'bond_serial' => '00852',
            'date' => '2026-01-11',
            'operation_name' => 'ملغي',
            'received_from' => 'ملغي',
        ]);

        // Search without leading zeros ('851') -> should match '00851'
        $response = $this->getJson(route('bonds.inspectLookup', ['serial' => '851']));

        $response->assertStatus(200)
            ->assertJsonPath('found', true)
            ->assertJsonPath('bond.id', $bond1->id)
            ->assertJsonPath('bond.bond_serial', '00851')
            ->assertJsonPath('bond.items.0.item_description', 'اسمنت')
            ->assertJsonPath('stack.id', $stack->id)
            ->assertJsonPath('stack.stack_name', 'دفتر اختبار 1')
            ->assertJsonPath('stack.stats.total', 2)
            ->assertJsonPath('stack.stats.cancelled', 1);

        $related = $response->json('related_bonds');
        $this->assertCount(2, $related);
        $this->assertSame($bond2->id, $related[1]['id']);

        // Clicking related bond_id switches inspection in place
        $switchResponse = $this->getJson(route('bonds.inspectLookup', ['bond_id' => $bond2->id]));
        $switchResponse->assertStatus(200)
            ->assertJsonPath('found', true)
            ->assertJsonPath('bond.id', $bond2->id)
            ->assertJsonPath('bond.status', 'cancelled');
    }
}
