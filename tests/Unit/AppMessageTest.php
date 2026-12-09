<?php

namespace Tests\Unit;

use App\Support\AppMessage;
use App\Support\AppNotifier;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Tests\TestCase;

class AppMessageTest extends TestCase
{
    public function test_resolves_master_message_templates_with_placeholders_and_fallbacks(): void
    {
        $this->assertSame(
            'House Main House created.',
            AppMessage::get('houses.created', ['name' => 'Main House'])
        );

        $this->assertSame(
            'Main House still holds 1,340.5 kg. Move the stock before deleting.',
            AppMessage::get('houses.guard_has_stock', [
                'name' => 'Main House',
                'weight' => '1,340.5',
                'action' => 'deleting',
            ])
        );

        $this->assertSame(
            'Products imported successfully.',
            AppMessage::get('product_import.confirmed')
        );

        $this->assertSame(
            'Explicit custom error message.',
            AppMessage::get('Explicit custom error message.')
        );

        $this->assertSame(
            'Fallback notice.',
            AppMessage::get('non.existent.message_key', [], 'Fallback notice.')
        );
    }

    public function test_app_notifier_pushes_unique_deduplicated_flash_notifications(): void
    {
        $request = Request::create('/test', 'POST');
        $session = new Store('test', new ArraySessionHandler(120));
        $session->start();
        $request->setLaravelSession($session);

        $notifier = new AppNotifier();
        $notifier->push($request, 'success', 'houses.created', ['name' => 'Alpha House']);
        // Exact duplicate within same request must be deduplicated
        $notifier->push($request, 'success', 'houses.created', ['name' => 'Alpha House']);
        $notifier->push($request, 'error', 'houses.guard_has_stock', [
            'name' => 'Beta House',
            'weight' => '25.0',
            'action' => 'deleting',
        ]);

        $queued = $session->get(AppNotifier::SESSION_KEY, []);
        $this->assertCount(2, $queued);
        $this->assertSame('success', $queued[0]['type']);
        $this->assertSame('House Alpha House created.', $queued[0]['message']);
        $this->assertSame('houses.created', $queued[0]['key']);
        $this->assertNotEmpty($queued[0]['id']);

        $this->assertSame('error', $queued[1]['type']);
        $this->assertSame('Beta House still holds 25.0 kg. Move the stock before deleting.', $queued[1]['message']);
        $this->assertNotSame($queued[0]['id'], $queued[1]['id']);
    }
}
