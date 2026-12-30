<?php

namespace Tests\Feature\Blog;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Every article picture is shown as WebP, up to full HD, and the original stays. */
class BlogWebpTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_pictures_get_full_hd_webp_copies_and_the_text_is_not_changed(): void
    {
        Storage::fake('public');
        $put = fn ($name, $w, $h) => UploadedFile::fake()->image($name, $w, $h)->storeAs('posts', $name, 'public');
        $put('cover.png', 1672, 941);
        $put('small.jpg', 1000, 563);
        $body = "Text\n\n![Shop](" . asset('storage/posts/small.jpg') . ')';
        $post = Post::create(['user_id' => User::factory()->create()->id, 'title' => 'T', 'slug' => 't-post', 'body' => $body, 'excerpt' => 'e',
            'featured_image_path' => 'posts/cover.png', 'status' => 'published', 'published_at' => now()->subDay()]);

        $this->artisan('blog:images')->expectsOutputToContain('7 copies made')->assertSuccessful();
        $this->artisan('blog:images')->expectsOutputToContain('0 copies made')->assertSuccessful();

        $disk = Storage::disk('public');
        $this->assertSame([1920, 1081], array_slice(getimagesize($disk->path('posts/cover-1920.webp')), 0, 2));
        $disk->assertExists(['posts/cover.png', 'posts/small.jpg', 'posts/small-1000.webp']);
        $disk->assertMissing('posts/small-1920.webp');

        $html = $this->get('/blog/t-post')->assertOk()->getContent();
        $this->assertStringContainsString('posts/cover-1920.webp 1920w', $html);
        $this->assertStringContainsString('src="' . asset('storage/posts/small-1000.webp') . '"', $html);
        $this->assertStringNotContainsString('cover.png', $html);
        $this->assertStringNotContainsString('small.jpg', $html);
        $this->get('/blog')->assertOk()->assertSee('cover-800.webp')->assertDontSee('cover.png');
        $this->assertSame($body, $post->fresh()->body);
    }
}
