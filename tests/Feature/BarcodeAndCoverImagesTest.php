<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Support\BlogImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Fintech\Workflows\WorkflowFixtures;
use Tests\TestCase;

class BarcodeAndCoverImagesTest extends TestCase
{
    use RefreshDatabase;
    use WorkflowFixtures;

    public function test_the_item_with_the_scanned_code_comes_first(): void
    {
        $this->bootWorkflow();
        $biz = $this->makeBusiness(['name' => 'Counter Stores']);
        $owner = $this->ownerOf($biz);
        // Sixty names earlier in the alphabet also hold the code: the list stops at fifty.
        for ($i = 0; $i < 60; $i++) {
            $biz->products()->create(['user_id' => $owner->id, 'name' => sprintf('A%02d', $i), 'sku' => "8901-AB1-{$i}", 'hsn_sac' => '0909', 'rate' => 1, 'gst_rate' => 0, 'unit' => 'NOS', 'is_active' => true]);
        }
        $biz->products()->create(['user_id' => $owner->id, 'name' => 'Zeera 100 g', 'sku' => 'AB1', 'hsn_sac' => '0909', 'rate' => 40, 'gst_rate' => 5, 'unit' => 'NOS', 'is_active' => true]);

        $this->actingAs($owner)->getJson(route('products.search', ['q' => 'ab1']))->assertOk()->assertJsonPath('0.name', 'Zeera 100 g');

        // A barcode not met before is kept with the new item, once.
        $new = ['name' => 'Salt 1 kg', 'sku' => '8901234567890', 'rate' => 28, 'gst_rate' => 0];
        $this->actingAs($owner)->postJson(route('products.quick-create'), $new)->assertCreated()->assertJsonPath('sku', '8901234567890');
        $this->actingAs($owner)->postJson(route('products.quick-create'), ['name' => 'Again'] + $new)->assertStatus(422)->assertJsonValidationErrors('sku');
    }

    public function test_a_heavy_cover_gets_lighter_copies_and_keeps_its_original(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('posts/cover.png', UploadedFile::fake()->image('c.png', 1000, 560)->getContent());
        $post = Post::create(['user_id' => \App\Models\User::factory()->create()->id, 'title' => 'Cover', 'slug' => 'cover-post', 'body' => 'Text', 'status' => 'published',
            'published_at' => now()->subDay(), 'featured_image_path' => 'posts/cover.png']);
        $this->get(route('blog.index'))->assertOk()->assertSee('posts/cover.png')->assertDontSee('cover-480.webp');

        $this->artisan('blog:images')->expectsOutput('3 copies made.')->assertExitCode(0);
        $this->artisan('blog:images')->expectsOutput('0 copies made.');
        Storage::disk('public')->assertExists(['posts/cover.png', 'posts/cover-480.webp', 'posts/cover-800.webp', 'posts/cover-1000.webp']);

        $this->get(route('blog.index'))->assertSee('cover-480.webp 480w', false);
        $this->get(route('blog.show', $post->slug))->assertOk()->assertSee('imagesrcset', false)->assertSee('cover-1000.webp 1000w', false);

        BlogImage::deleteCopies('posts/cover.png');
        $this->assertSame(['posts/cover.png'], Storage::disk('public')->files('posts'));
        $this->assertSame(0, BlogImage::makeCopies('posts/missing.png'));
    }
}
