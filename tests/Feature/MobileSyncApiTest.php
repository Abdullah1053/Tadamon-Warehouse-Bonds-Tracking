<?php

namespace Tests\Feature;

use App\Models\Bond;
use App\Models\BondItem;
use App\Models\Stack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileSyncApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_endpoint_returns_counts_and_last_updated_at(): void
    {
        // Empty database should return zero counts and null last_updated_at
        $emptyRes = $this->getJson('/api/v1/sync/meta');
        $emptyRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'counts' => [
                    'stacks' => 0,
                    'bonds' => 0,
                    'bond_items' => 0,
                ],
                'last_updated_at' => null,
            ]);

        $stack = Stack::create([
            'stack_name' => 'دفتر 1',
            'start_serial' => 1,
            'end_serial' => 50,
        ]);

        $bond = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_RECEIPT,
            'bond_serial' => '00001',
            'date' => '2026-01-01',
            'operation_name' => 'جسر النصر',
            'received_from' => 'احمد',
        ]);

        BondItem::create([
            'bond_id' => $bond->id,
            'item_description' => 'اسمنت',
            'quantity' => 12.5,
        ]);

        $res = $this->getJson('/api/v1/sync/meta');
        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('counts.stacks', 1)
            ->assertJsonPath('counts.bonds', 1)
            ->assertJsonPath('counts.bond_items', 1)
            ->assertJsonStructure(['success', 'server_time', 'counts' => ['stacks', 'bonds', 'bond_items'], 'last_updated_at']);

        $this->assertNotNull($res->json('last_updated_at'));
    }

    public function test_snapshot_endpoint_returns_flat_normalized_dataset(): void
    {
        $stack = Stack::create([
            'stack_name' => 'دفتر الاختبار',
            'start_serial' => 851,
            'end_serial' => 900,
        ]);

        // Normal receipt bond with leading-zero serial and local image path
        $normalBond = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_RECEIPT,
            'bond_serial' => '00851',
            'date' => '2026-01-10',
            'operation_name' => 'جسر النصر',
            'received_from' => 'شركة التضامن',
            'car_number' => '1234',
            'note' => 'ملاحظة',
            'bond_link' => '/storage/bonds/bond_851.jpg',
            'is_missing' => false,
        ]);

        BondItem::create([
            'bond_id' => $normalBond->id,
            'item_description' => 'حديد تسليح',
            'quantity' => 100.5,
        ]);

        // Cancelled disbursement bond without image
        $cancelledBond = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_DISBURSEMENT,
            'bond_serial' => '00852',
            'date' => '2026-01-11',
            'operation_name' => 'ملغي',
            'received_from' => 'ملغي',
            'is_missing' => false,
        ]);

        // Missing bond with external HTTPS image URL
        $missingBond = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_RECEIPT,
            'bond_serial' => '00853',
            'date' => '2026-01-12',
            'operation_name' => 'مفقود',
            'received_from' => 'مفقود',
            'bond_link' => 'https://ik.imagekit.io/demo/bond_853.jpg',
            'is_missing' => true,
        ]);

        $res = $this->getJson('https://test.althuraya-yemen.com/api/v1/sync/snapshot');

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.schema_version', 1)
            ->assertJsonPath('meta.counts.stacks', 1)
            ->assertJsonPath('meta.counts.bonds', 3)
            ->assertJsonPath('meta.counts.bond_items', 1);

        // Verify flat stacks
        $res->assertJsonPath('stacks.0.id', $stack->id)
            ->assertJsonPath('stacks.0.stack_name', 'دفتر الاختبار');

        // Verify normal receipt bond
        $res->assertJsonPath('bonds.0.id', $normalBond->id)
            ->assertJsonPath('bonds.0.bond_serial', '00851')
            ->assertJsonPath('bonds.0.type', 'receipt')
            ->assertJsonPath('bonds.0.type_label', 'سند استلام مواد')
            ->assertJsonPath('bonds.0.status', 'normal')
            ->assertJsonPath('bonds.0.status_label', 'سليم')
            ->assertJsonPath('bonds.0.is_missing', false)
            ->assertJsonPath('bonds.0.has_image', true)
            ->assertJsonPath('bonds.0.image_url', 'https://test.althuraya-yemen.com/storage/bonds/bond_851.jpg');

        // Ensure items are NOT nested inside bonds
        $this->assertArrayNotHasKey('items', $res->json('bonds.0'));

        // Verify cancelled disbursement bond
        $res->assertJsonPath('bonds.1.type', 'disbursement')
            ->assertJsonPath('bonds.1.type_label', 'سند صرف مواد')
            ->assertJsonPath('bonds.1.status', 'cancelled')
            ->assertJsonPath('bonds.1.status_label', 'ملغي')
            ->assertJsonPath('bonds.1.has_image', false)
            ->assertJsonPath('bonds.1.image_url', null);

        // Verify missing bond
        $res->assertJsonPath('bonds.2.status', 'missing')
            ->assertJsonPath('bonds.2.status_label', 'مفقود')
            ->assertJsonPath('bonds.2.is_missing', true)
            ->assertJsonPath('bonds.2.image_url', 'https://ik.imagekit.io/demo/bond_853.jpg');

        // Verify flat bond_items
        $res->assertJsonPath('bond_items.0.bond_id', $normalBond->id)
            ->assertJsonPath('bond_items.0.item_description', 'حديد تسليح')
            ->assertJsonPath('bond_items.0.quantity', 100.5);
    }

    public function test_optional_api_key_protection(): void
    {
        // When unset, open access is allowed
        config(['services.mobile_sync.api_key' => null]);
        $this->getJson('/api/v1/sync/meta')->assertStatus(200);
        $this->getJson('/api/v1/sync/snapshot')->assertStatus(200);

        // When configured, X-API-KEY header is required
        config(['services.mobile_sync.api_key' => 'secret-sync-key']);

        $this->getJson('/api/v1/sync/meta')->assertStatus(401);
        $this->getJson('/api/v1/sync/snapshot')->assertStatus(401);
        $this->getJson('/api/v1/sync/meta', ['X-API-KEY' => 'wrong-key'])->assertStatus(401);

        $this->getJson('/api/v1/sync/meta', ['X-API-KEY' => 'secret-sync-key'])->assertStatus(200);
        $this->getJson('/api/v1/sync/snapshot', ['X-API-KEY' => 'secret-sync-key'])->assertStatus(200);
    }

    public function test_export_excel_endpoint_returns_xlsx_and_respects_api_key(): void
    {
        // Empty database returns 404 JSON
        $this->getJson('/api/v1/sync/export-excel')
            ->assertStatus(404)
            ->assertJson([
                'success' => false,
                'message' => 'لا توجد سندات للتصدير.',
            ]);

        $stack = Stack::create([
            'stack_name' => 'دفتر تصدير',
            'start_serial' => 100,
            'end_serial' => 150,
        ]);

        $bond = Bond::create([
            'stack_id' => $stack->id,
            'type' => Bond::TYPE_RECEIPT,
            'bond_serial' => '00100',
            'date' => '2026-02-01',
            'operation_name' => 'جسر النصر',
            'received_from' => 'مورد تجريبي',
        ]);

        BondItem::create([
            'bond_id' => $bond->id,
            'item_description' => 'اسمنت',
            'quantity' => 10,
        ]);

        // Unauthenticated when API key is configured -> 401
        config(['services.mobile_sync.api_key' => 'secret-sync-key']);
        $this->getJson('/api/v1/sync/export-excel')->assertStatus(401);

        // Authenticated -> 200 with .xlsx content type & non-empty PKZIP binary
        $res = $this->get('/api/v1/sync/export-excel', ['X-API-KEY' => 'secret-sync-key']);
        $res->assertStatus(200);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $res->headers->get('content-type')
        );

        $binary = $res->getFile() ? file_get_contents($res->getFile()->getPathname()) : $res->getContent();
        $this->assertNotEmpty($binary);
        $this->assertStringStartsWith('PK', $binary);
    }
}
