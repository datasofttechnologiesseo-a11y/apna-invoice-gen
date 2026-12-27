<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Support\BlogImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Swaps the covers of older blog posts for the ones in resources/blog-covers,
 * named by the post's address. The old covers had claims drawn into the
 * picture that no longer fit how the product is sold, and a deploy cannot
 * reach them: posts live in the database and storage of the server.
 * Shows what it would do unless --apply is given. The old picture files stay
 * in storage and their names in a list, so --undo puts them back.
 */
class ReplaceBlogCovers extends Command
{
    protected $signature = 'blog:replace-covers {--apply : Make the change} {--undo : Put the earlier covers back}';

    protected $description = 'Replace the covers of older blog posts with the ones that come with the code';

    private const LIST = 'blog-covers-before.json';

    public function handle(): int
    {
        $before = json_decode((string) Storage::disk('local')->get(self::LIST), true) ?: [];
        if ($this->option('undo')) {
            foreach ($before as $id => $paths) {
                Post::find($id)?->forceFill($paths)->save();
            }
            Storage::disk('local')->delete(self::LIST);
            $this->info(count($before) . ' covers put back.');

            return self::SUCCESS;
        }

        $changed = 0;
        foreach (glob(resource_path('blog-covers/*.webp')) as $file) {
            $slug = basename($file, '.webp');
            $post = Post::where('slug', $slug)->first();
            $path = 'posts/cover-' . substr(md5_file($file), 0, 12) . '.webp';
            if (! $post || ($post->featured_image_path === $path && ! $post->og_image_path)) {
                $this->line(($post ? 'Already done: ' : 'No such post: ') . $slug);
                continue;
            }
            $changed++;
            $this->line(($this->option('apply') ? 'Replaced: ' : 'Would replace: ') . $slug);
            if (! $this->option('apply')) {
                continue;
            }
            $before[$post->id] ??= $post->only(['featured_image_path', 'og_image_path']);
            Storage::disk('local')->put(self::LIST, json_encode($before));
            Storage::disk('public')->put($path, file_get_contents($file));
            BlogImage::makeCopies($path);
            // The card shown when a link is shared falls back to the cover.
            $post->forceFill(['featured_image_path' => $path, 'og_image_path' => null])->save();
        }
        $this->info($this->option('apply') ? "{$changed} covers replaced. Undo with --undo." : "{$changed} covers to replace. Run again with --apply.");

        return self::SUCCESS;
    }
}
