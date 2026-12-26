<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Support\BlogImage;
use Illuminate\Console\Command;

class MakeBlogImages extends Command
{
    protected $signature = 'blog:images';

    protected $description = 'Make lighter copies of article covers that do not have them yet';

    public function handle(): int
    {
        $made = 0;
        foreach (Post::whereNotNull('featured_image_path')->pluck('featured_image_path') as $path) {
            $made += BlogImage::makeCopies($path);
        }
        $this->info("{$made} copies made.");

        return self::SUCCESS;
    }
}
