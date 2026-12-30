<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Support\BlogImage;
use Illuminate\Console\Command;

class MakeBlogImages extends Command
{
    protected $signature = 'blog:images';

    protected $description = 'Make full HD and lighter WebP copies of article pictures that do not have them yet';

    public function handle(): int
    {
        $made = 0;
        foreach (Post::lazyById(50) as $post) {
            foreach (BlogImage::paths($post) as $path) {
                $made += BlogImage::makeCopies($path);
            }
        }
        $this->info("{$made} copies made.");

        return self::SUCCESS;
    }
}
