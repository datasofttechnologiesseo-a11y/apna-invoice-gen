<?php

namespace Tests\Feature\Blog;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReplaceBlogCoversTest extends TestCase
{
    use RefreshDatabase;

    public function test_covers_are_replaced_only_when_asked_and_can_be_put_back(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $slug = 'gst-invoicing-in-india-the-complete-2026-guide-for-small-businesses';
        $make = fn ($slug) => Post::forceCreate([
            'user_id' => User::factory()->create()->id, 'title' => $slug, 'slug' => $slug, 'body' => 'Text', 'status' => 'published',
            'published_at' => now()->subDay(), 'featured_image_path' => 'posts/old.png', 'og_image_path' => 'posts/old-card.png',
        ]);
        $post = $make($slug);
        $other = $make('another-post');

        $this->artisan('blog:replace-covers')->expectsOutputToContain('Would replace: ' . $slug)->assertSuccessful();
        $this->assertSame('posts/old.png', $post->fresh()->featured_image_path);

        $this->artisan('blog:replace-covers', ['--apply' => true])->assertSuccessful();
        $new = $post->fresh();
        $this->assertStringStartsWith('posts/cover-', $new->featured_image_path);
        $this->assertNull($new->og_image_path);
        $this->assertSame('Text', $new->body);
        Storage::disk('public')->assertExists($new->featured_image_path);
        $this->assertSame('posts/old.png', $other->fresh()->featured_image_path);
        $this->artisan('blog:replace-covers', ['--apply' => true])->expectsOutputToContain('0 covers replaced')->assertSuccessful();

        $this->artisan('blog:replace-covers', ['--undo' => true])->assertSuccessful();
        $this->assertSame(['posts/old.png', 'posts/old-card.png'], array_values($post->fresh()->only(['featured_image_path', 'og_image_path'])));
    }
}
