<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDetailTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create([
            'name' => 'Test shirt',
            'image' => 'products/cover.jpg',
            'price' => 200000,
            'stock' => 5,
        ]);
    }

    public function test_cover_is_shown_on_mobile_and_desktop_without_gallery(): void
    {
        $product = $this->product();

        $response = $this->get("/product/{$product->id}")->assertOk()
            ->assertSee('Test shirt')->assertDontSee('onclick="nextSlide()"', false);

        $this->assertSame(2, substr_count($response->getContent(), 'src="'.asset('storage/products/cover.jpg').'"'));
    }

    public function test_gallery_images_keep_priority_over_cover(): void
    {
        $product = $this->product();
        $product->images()->create(['image' => 'products/first.jpg']);
        $product->images()->create(['image' => 'products/second.jpg']);

        $this->get("/product/{$product->id}")->assertOk()
            ->assertSeeInOrder(['id="mainImage"', 'products/first.jpg', 'products/second.jpg'], false)
            ->assertSee('onclick="nextSlide()"', false);
    }
}
