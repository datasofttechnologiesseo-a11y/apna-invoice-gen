<?php

namespace App\Console\Commands;

use App\Models\Post;
use Illuminate\Console\Command;

/**
 * Lists blog posts whose text does not fit how the product is sold now: calls
 * it free or beta, promises unlimited invoices, or names another billing
 * product. Changes nothing; posts are edited in the admin panel.
 */
class CheckBlogWording extends Command
{
    protected $signature = 'blog:check-wording';

    protected $description = 'List blog posts that say free, beta or unlimited, or name another billing product';

    private const WORDS = '/(?<![\w-])(free|beta|unlimited|vyapar|busy (?:win|software|accounting)|zoho|tally(?:prime)?|mybillbook|khatabook|marg erp|quickbooks|swipe app|refrens)(?![\w-])/iu';

    public function handle(): int
    {
        $found = 0;
        foreach (Post::orderBy('id')->cursor() as $post) {
            $text = collect($post->only(['title', 'meta_title', 'excerpt', 'meta_description', 'slug', 'body']))->filter()
                ->map(fn ($v) => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('-', ' ', (string) $v))))))->implode(' | ');
            if (! preg_match_all(self::WORDS, $text, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $found++;
            $this->line('');
            $this->info("#{$post->id} {$post->title} (" . count($m[0]) . ')');
            foreach (array_slice($m[0], 0, 8) as [$word, $at]) {
                $this->line('   ' . mb_strcut($text, max(0, $at - 40), 100));
            }
        }
        $this->line('');
        $this->info($found ? "{$found} posts to edit under Admin, Blog." : 'Nothing to change.');

        return self::SUCCESS;
    }
}
