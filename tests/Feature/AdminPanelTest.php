<?php

namespace Tests\Feature;

use App\Models\Audio;
use App\Models\Event;
use App\Models\LiveSet;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function order(string $id, string $payment = 'paid', string $status = 'paid'): Order
    {
        return Order::create([
            'email' => 'order@example.com', 'first_name' => 'Tari', 'last_name' => 'Aditya',
            'address' => 'Kemang', 'province' => 'Jakarta', 'postal_code' => '00000',
            'phone' => 'xxxx', 'midtrans_order_id' => $id, 'payment_status' => $payment,
            'status' => $status, 'subtotal' => 175000, 'shipping_cost' => 15000,
            'total' => 190000, 'tracking_number' => 'TRACK-123', 'shipping_status' => 'in_transit',
        ]);
    }

    public function test_admin_only_and_empty_states(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/orders')->assertForbidden();
        $this->get('/admin/search?q=ab')->assertForbidden();
        $this->admin();
        foreach (['dashboard', 'orders', 'products', 'audios', 'livesets', 'events'] as $page) {
            $this->get('/admin/'.$page)->assertOk()->assertSee('No ');
        }
    }

    public function test_admin_assets_work_with_a_separate_document_root(): void
    {
        $this->admin();
        $this->app->usePublicPath(storage_path('framework/testing/empty-root'));
        $this->get('/admin/dashboard')->assertOk()
            ->assertSee('<style>'.file_get_contents(resource_path('css/admin.css')).'</style>', false)
            ->assertSee('<script>'.file_get_contents(resource_path('js/admin.js')).'</script>', false)
            ->assertDontSee('/css/admin.css', false)
            ->assertDontSee('/js/admin.js', false);
    }

    public function test_metrics_orders_and_status_changes_use_distinct_fields(): void
    {
        $this->admin();
        $order = $this->order('SF-PAID-21');
        $order->items()->create(['product_name' => 'Order item snapshot', 'image' => 'storage/product.png', 'size' => 'XL', 'qty' => 1, 'price' => 175000]);
        $this->order('SF-NOT-PAID', 'pending', 'pending');
        $this->order('SF-CANCEL', 'failed', 'cancelled');
        $this->order('SF-OLD')->forceFill(['created_at' => now()->subDays(10)])->save();
        $this->get('/admin/dashboard')->assertOk()->assertSee('Rp 380.000')->assertSee('SF-NOT-PAID')
            ->assertViewHas('metrics', fn ($metrics) => $metrics['Orders']['value'] === 4);
        $this->get('/admin/dashboard?days=7')->assertOk()
            ->assertViewHas('metrics', fn ($metrics) => $metrics['Revenue']['value'] === 190000 && $metrics['Orders']['value'] === 3);
        $this->get('/admin/orders')->assertOk()->assertSee('SF-PAID-21')->assertSee('SF-CANCEL')->assertSee('SF-NOT-PAID');
        $this->get('/admin/orders?stage=pending&q=SF-NOT-PAID')->assertOk()->assertSee('SF-NOT-PAID')->assertDontSee('SF-PAID-21');
        $this->get('/admin/orders?stage=cancelled&payment=failed&q=Tari+Aditya')->assertOk()->assertSee('SF-CANCEL')->assertDontSee('SF-PAID-21');
        $this->get('/admin/search?q=SF-PAID')->assertOk()->assertJsonFragment(['url' => url('admin/orders/'.$order->id)]);
        $url = '/admin/orders/'.$order->id;
        $this->get($url)->assertOk()->assertSee('Order item snapshot')->assertSee('TRACK-123')->assertSee('Rp 15.000');
        $this->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('<html', false)->assertSee('Order item snapshot');
        $this->put($url, ['status' => 'shipped'])->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped', 'payment_status' => 'paid', 'shipping_status' => 'in_transit', 'total' => 190000]);
        $this->put($url, ['status' => 'invalid'])->assertSessionHasErrors('status');
        foreach (range(1, 9) as $n) {
            $this->order('EXTRA-'.$n);
        }
        $this->get('/admin/orders?payment=paid&page=2')->assertOk()->assertViewHas('orders', fn ($orders) => $orders->count() === 3);
    }

    public function test_all_catalog_screens_render_saved_fields_and_keep_stock_on_metadata_edit(): void
    {
        $this->admin();
        $product = Product::create(['name' => 'Original shirt', 'image' => 'shirt.png', 'category' => 'Apparel', 'price' => 210000, 'saleprice' => 195000, 'stock' => 12, 'slug' => 'original-shirt']);
        $product->sizes()->create(['size' => 'XS', 'stock' => 4]);
        $product->images()->create(['image' => 'other.png']);
        $audio = Audio::create(['title' => 'New collection', 'artist' => 'Sample artist', 'image' => 'art.png', 'category' => 'EP']);
        $audio->tracks()->create(['title' => 'First track', 'file_path' => 'music.mp3', 'track_number' => 1, 'is_active' => true, 'allow_download' => false]);
        $event = Event::create(['title' => 'Evening set', 'location' => 'Bandung', 'image' => 'flyer.jpg', 'date' => '2026-12-10']);
        $set = LiveSet::create(['title' => 'Morning session', 'dj' => 'DJ Example', 'youtube_url' => 'https://example.com', 'image' => 'set.jpg']);
        foreach (['products' => $product, 'audios' => $audio, 'events' => $event, 'livesets' => $set] as $type => $record) {
            $name = $record->title ?? $record->name;
            $this->get("/admin/$type")->assertOk()->assertSee($name);
            $this->get("/admin/$type/create")->assertOk()->assertSee('multipart/form-data');
            $this->get("/admin/$type/$record->id/edit")->assertOk()->assertSee($name)->assertSee($record->image);
        }
        $this->put('/admin/events/'.$event->id, [
            'title' => $event->title, 'location' => $event->location, 'date' => $event->date,
            'status' => 'completed', 'headliner' => 'Evening DJ', 'lineup' => 'Evening lineup',
        ])->assertRedirect();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'headliner' => 'Evening DJ', 'lineup' => 'Evening lineup', 'image' => 'flyer.jpg']);
        $this->put('/admin/livesets/'.$set->id, [
            'title' => $set->title, 'dj' => $set->dj, 'youtube_url' => $set->youtube_url, 'genre' => 'Garage',
        ])->assertRedirect();
        $this->assertDatabaseHas('livesets', ['id' => $set->id, 'genre' => 'Garage', 'image' => 'set.jpg']);
        $track = $audio->tracks()->first();
        $this->postJson('/admin/audios/track/'.$track->id.'/toggle-download')->assertOk()->assertJson(['allow_download' => true]);
        $this->postJson('/admin/audios/track/'.$track->id.'/toggle')->assertOk()->assertJson(['is_active' => false]);
        $this->put('/admin/audios/'.$audio->id, [
            'title' => $audio->title, 'artist' => $audio->artist, 'category' => 'EP',
            'existing_track_titles' => [$track->id => 'First track'],
            'existing_track_download' => [$track->id => 1],
        ])->assertRedirect();
        $this->assertDatabaseHas('audio_tracks', ['id' => $track->id, 'is_active' => false, 'allow_download' => true, 'file_path' => 'music.mp3']);
        $this->get('/admin/dashboard')->assertOk()->assertSee('Original shirt')->assertSee('Morning session');
        $this->get('/admin/audios/'.$audio->id.'/edit')->assertSee('First track')->assertSee('music.mp3');
        $this->get('/admin/products/'.$product->id.'/edit')->assertSee('sizes[XS]')->assertSee('other.png');
        $this->put('/admin/products/'.$product->id, [
            'name' => $product->name, 'price' => 210000, 'saleprice' => 195000, 'category' => 'Apparel', 'sizes' => ['XS' => 4, 'S' => 0],
            'description' => 'Changed description',
        ])->assertRedirect();
        $this->assertSame(12, $product->fresh()->stock);
        $this->assertSame(1, $product->sizes()->count());
        $this->put('/admin/products/'.$product->id, [
            'name' => $product->name, 'price' => 210000, 'sizes' => ['XS' => 3, 'S' => 4],
        ])->assertRedirect();
        $this->assertSame(7, $product->fresh()->stock);
        $this->assertSame(195000, $product->fresh()->saleprice);
        $this->put('/admin/products/'.$product->id, [
            'name' => $product->name, 'price' => 210000, 'sizes' => ['XS' => 4, 'S' => 0],
            'previous_sizes' => ['XS' => 4, 'S' => 0],
        ])->assertRedirect();
        $this->assertSame(7, $product->fresh()->stock);
    }
}
