<?php

namespace Tests\Feature\Shop;

use App\Models\ShopProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * A product carries as many pictures as the operator gives it.
 *
 * There used to be a cap of eight per save. It is gone; the only ceiling left is
 * the server's own per-request limit, which the form warns about in the browser.
 */
class ProductImageLimitTest extends ShopAddonTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('public');
        $this->gatewayShopSettings();
    }

    private function admin(): User
    {
        return $this->userWith([
            'admin.access',
            'shop.products.view',
            'shop.products.create',
            'shop.products.update',
        ]);
    }

    /** @return array<int, UploadedFile> */
    private function pictures(int $count, string $prefix = 'pic'): array
    {
        return array_map(
            fn (int $i) => UploadedFile::fake()->image("{$prefix}-{$i}.jpg", 50, 50),
            range(1, $count),
        );
    }

    public function test_more_than_eight_pictures_go_up_in_one_save(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.shop.products.store'), $this->productForm([
                'images' => $this->pictures(12),
            ]))
            ->assertSessionHasNoErrors();

        $product = ShopProduct::where('name', 'Champion Medal')->firstOrFail();

        $this->assertSame(12, $product->images()->count());
        $this->assertSame(1, $product->images()->where('is_featured', true)->count());
    }

    public function test_later_saves_keep_adding_to_the_pictures_already_there(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.shop.products.store'), $this->productForm([
                'images' => $this->pictures(10, 'first'),
            ]))
            ->assertSessionHasNoErrors();

        $product = ShopProduct::where('name', 'Champion Medal')->firstOrFail();

        $this->actingAs($this->admin())
            ->put(route('admin.shop.products.update', $product), $this->productForm([
                'slug' => $product->slug,
                'images' => $this->pictures(10, 'second'),
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame(20, $product->images()->count());
    }

    public function test_a_bad_picture_is_named_by_its_position(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.shop.products.store'), $this->productForm([
                'images' => [
                    UploadedFile::fake()->image('ok.jpg', 50, 50),
                    UploadedFile::fake()->image('ok2.jpg', 50, 50),
                    UploadedFile::fake()->create('huge.jpg', 5000, 'image/jpeg'),
                ],
            ]))
            ->assertSessionHasErrors(['images.2' => 'Picture 3 is larger than 4 MB.']);
    }

    public function test_the_form_no_longer_promises_a_cap_of_eight(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.shop.products.create'))
            ->assertOk()
            ->assertDontSee('up to 8 per product')
            ->assertSee('data-max-files=', false);
    }
}
