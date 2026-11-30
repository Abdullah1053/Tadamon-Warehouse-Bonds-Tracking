<?php

namespace Tests\Feature;

use App\Models\Bond;
use App\Models\Stack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateStackTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_stack_compares_serials_numerically_and_preserves_assigned_bonds(): void
    {
        $existingStack = Stack::create([
            'stack_name' => 'Existing Stack',
            'start_serial' => 28501,
            'end_serial' => 28550,
        ]);

        // Unassigned bonds that SHOULD be attached to the new 2851..2900 stack
        $matchA = Bond::create([
            'type' => 'receipt',
            'bond_serial' => '02851',
            'date' => '2026-01-01',
            'operation_name' => 'Op',
            'received_from' => 'Recv',
        ]);
        $matchB = Bond::create([
            'type' => 'receipt',
            'bond_serial' => '02900',
            'date' => '2026-01-01',
            'operation_name' => 'Op',
            'received_from' => 'Recv',
        ]);

        // Unassigned bonds with leading zeros that match lexicographically ('02851'..'02900')
        // but NOT numerically (28510, 28701)
        $noMatch1 = Bond::create([
            'type' => 'receipt',
            'bond_serial' => '028510',
            'date' => '2026-01-01',
            'operation_name' => 'Op',
            'received_from' => 'Recv',
        ]);
        $noMatch2 = Bond::create([
            'type' => 'receipt',
            'bond_serial' => '028701',
            'date' => '2026-01-01',
            'operation_name' => 'Op',
            'received_from' => 'Recv',
        ]);

        // Non-numeric serial should not cause an error or be attached
        $nonNumeric = Bond::create([
            'type' => 'receipt',
            'bond_serial' => 'ABC-2855',
            'date' => '2026-01-01',
            'operation_name' => 'Op',
            'received_from' => 'Recv',
        ]);

        // Already-assigned bond whose serial happens to fall in range should NOT be stolen
        $alreadyAssigned = Bond::create([
            'stack_id' => $existingStack->id,
            'type' => 'receipt',
            'bond_serial' => '02860',
            'date' => '2026-01-01',
            'operation_name' => 'Op',
            'received_from' => 'Recv',
        ]);

        $response = $this->post(route('stacks.create'), [
            'stack_name' => 'New Stack 2851-2900',
            'start' => 2851,
            'end' => 2900,
        ]);

        $response->assertRedirect();

        $newStack = Stack::where('stack_name', 'New Stack 2851-2900')->firstOrFail();

        $this->assertSame($newStack->id, $matchA->fresh()->stack_id);
        $this->assertSame($newStack->id, $matchB->fresh()->stack_id);
        $this->assertNull($noMatch1->fresh()->stack_id);
        $this->assertNull($noMatch2->fresh()->stack_id);
        $this->assertNull($nonNumeric->fresh()->stack_id);
        $this->assertSame($existingStack->id, $alreadyAssigned->fresh()->stack_id);
    }
}
