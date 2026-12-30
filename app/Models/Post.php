<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Environment\Environment;

/**
 * Blog post for the public-facing /blog section.
 *
 * Markdown rendering is centralised here so the controllers and views never
 * see raw input — everything goes through league/commonmark with strict
 * HTML escaping, so even if an admin pastes <script>, it gets sanitised.
 */
class Post extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'title', 'slug', 'excerpt', 'body',
        'featured_image_path', 'featured_image_alt',
        'meta_title', 'meta_description', 'meta_keywords', 'og_image_path',
        'status', 'published_at', 'reading_minutes',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // ─── Scopes ─────────────────────────────────────────────────────────

    /** Visible to the public — published AND publish date in the past. */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')
                 ->whereNotNull('published_at')
                 ->where('published_at', '<=', now());
    }

    // ─── Helpers ────────────────────────────────────────────────────────

    public function isPublished(): bool
    {
        return $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->isPast();
    }

    public function isScheduled(): bool
    {
        return $this->status === 'published'
            && $this->published_at !== null
            && $this->published_at->isFuture();
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * Topic tags for this post, lower-cased and de-duplicated.
     *
     * meta_keywords doubles as the tag list - the article footer renders them
     * as chips and the index searches the same column, so a tag is already
     * working navigation. This is the one place that decides how the string
     * splits.
     */
    public function topics(): array
    {
        return collect(explode(',', (string) $this->meta_keywords))
            ->map(fn ($t) => mb_strtolower(trim($t)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Other published posts worth reading after this one.
     *
     * This used to be "the three newest posts", which cost twice over: a
     * reader finishing a piece on e-way bills was offered whatever happened to
     * ship last week, and the three newest posts collected an internal link
     * from every article in the archive while everything older collected none.
     *
     * Candidates are narrowed in SQL by a LIKE on any shared tag, then ranked
     * in PHP - LIKE cannot count how many tags actually overlap, and it also
     * matches inside words ("transport" inside "transporter"), so the exact
     * intersection is recomputed here and non-matches drop out. The candidate
     * set is capped, so this stays two queries however big the archive gets.
     *
     * Short of a full set, it tops up with recent posts: the end of an article
     * should never be a dead end.
     */
    public function relatedPosts(int $limit = 3): \Illuminate\Support\Collection
    {
        $topics = $this->topics();
        $picked = collect();

        if ($topics !== []) {
            $picked = static::published()
                ->where('id', '!=', $this->id)
                ->where(function (Builder $q) use ($topics) {
                    foreach ($topics as $topic) {
                        $q->orWhereLiteralLike('meta_keywords', $topic);
                    }
                })
                ->orderByDesc('published_at')
                ->limit(max($limit * 4, 12))
                ->get()
                ->map(fn (self $post) => [
                    'post' => $post,
                    'shared' => count(array_intersect($topics, $post->topics())),
                ])
                ->filter(fn (array $row) => $row['shared'] > 0)
                // More shared tags first; recency breaks the tie, which the
                // query already ordered by.
                ->sortByDesc('shared')
                ->take($limit)
                ->map(fn (array $row) => $row['post'])
                ->values();
        }

        if ($picked->count() < $limit) {
            $picked = $picked->concat(
                static::published()
                    ->where('id', '!=', $this->id)
                    ->whereNotIn('id', $picked->pluck('id')->all())
                    ->orderByDesc('published_at')
                    ->limit($limit - $picked->count())
                    ->get()
            );
        }

        return $picked->values();
    }

    /** Effective <title> — falls back to the heading title. */
    public function effectiveMetaTitle(): string
    {
        return $this->meta_title ?: $this->title;
    }

    /** Effective <meta description> — falls back to the excerpt or auto-summary. */
    public function effectiveMetaDescription(): string
    {
        if ($this->meta_description) {
            return $this->meta_description;
        }
        if ($this->excerpt) {
            return Str::limit($this->excerpt, 160);
        }
        // Strip markdown to get a plain-text summary
        $plain = preg_replace('/[#*_`>\[\]\(\)]/', '', (string) $this->body);
        $plain = preg_replace('/\s+/', ' ', $plain);
        return Str::limit(trim($plain), 160);
    }

    /** Effective social-share image — falls back to the featured image. */
    public function effectiveOgImage(): ?string
    {
        return $this->og_image_path ?: $this->featured_image_path;
    }

    /**
     * Render the Markdown body to safe HTML. Escaped output by default —
     * raw <script> and on*= handlers are stripped, but standard formatting
     * (links, lists, code blocks, tables) renders correctly.
     */
    public function renderedBody(): string
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new AutolinkExtension());

        $converter = new MarkdownConverter($environment);
        $html = $converter->convert((string) $this->body)->getContent();

        // SEO: the post title is the page's one <h1>. A "# Heading" in the
        // body would emit a second <h1> — which also rendered as plain 16px
        // text because nothing styled body h1s. Demote body h1 → h2 so the
        // author's heading displays properly AND the page keeps a single H1.
        $html = str_replace(['<h1>', '<h1 ', '</h1>'], ['<h2>', '<h2 ', '</h2>'], $html);

        // Performance: body images lazy-load so they never block LCP; width
        // is bounded by CSS, decoding=async keeps paint off the main thread.
        $html = str_replace('<img ', '<img loading="lazy" decoding="async" ', $html);
        $html = \App\Support\BlogImage::inBody($html);

        // SEO: stamp slug ids on h2/h3 server-side so the table of contents
        // and #fragment deep-links are crawlable without JavaScript. The h2
        // entries double as the table of contents (cached for this instance).
        $used = [];
        $toc = [];
        $html = preg_replace_callback('#<h([23])>(.*?)</h\1>#s', function ($m) use (&$used, &$toc) {
            $text = trim(strip_tags($m[2]));
            $id = static::headingSlug($text, $used);
            if ($m[1] === '2') {
                $toc[] = ['id' => $id, 'text' => $text];
            }
            return "<h{$m[1]} id=\"{$id}\">{$m[2]}</h{$m[1]}>";
        }, $html);

        $this->tocCache = $toc;

        // Wide tables must scroll inside their own box, not push the page
        // sideways. Code blocks already had overflow-x; tables did not, and
        // the paste-to-Markdown converter now produces them routinely.
        $html = preg_replace(
            '#<table>#',
            '<div class="overflow-x-auto -mx-4 px-4 sm:mx-0 sm:px-0"><table>',
            $html
        );
        $html = str_replace('</table>', '</table></div>', $html);

        // Contextual internal links. Runs last so it sees the finished markup
        // and can avoid headings and existing links; see InternalLinker for
        // the first-occurrence-only and cap rules.
        $html = \App\Services\Blog\InternalLinker::fromConfig()
            ->apply($html, $this->slug ? route('blog.show', $this->slug, false) : null);

        return $html;
    }

    /** Populated as a byproduct of renderedBody(); see tableOfContents(). */
    protected ?array $tocCache = null;

    /**
     * Question-and-answer pairs in the body, for FAQPage structured data.
     *
     * Posts in this subject area are written as questions - "Can a GST invoice
     * be sent through WhatsApp?", "What must appear on the invoice?" - and
     * Google renders FAQPage markup as an expandable block in the results,
     * which is a large click-through difference on exactly this kind of query.
     *
     * Only h2/h3 headings that are genuine questions count, and each needs a
     * real answer under it: Google's guidance is that the markup must reflect
     * visible content, and thin or invented answers risk a manual action.
     *
     * @return array<int, array{question:string, answer:string}>
     */
    public function faqPairs(): array
    {
        $html = $this->renderedBody();
        if ($html === '') {
            return [];
        }

        // Split on question headings, keeping what follows each one.
        // [^<]*\? rather than .*?\? - the latter runs past the closing tag and
        // swallows every heading up to the next question mark, turning three
        // sections into one enormous "question".
        $pattern = '#<h[23][^>]*>([^<]*\?)\s*</h[23]>(.*?)(?=<h[23][\s>]|$)#si';
        if (! preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            return [];
        }

        $pairs = [];
        foreach ($matches as $m) {
            $question = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
            $answer = trim(preg_replace('/\s+/u', ' ',
                html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8')));

            // An answer too short to be useful would be thin content in the
            // eyes of the guidance, so it is left out of the markup entirely.
            if ($question === '' || mb_strlen($answer) < 40) {
                continue;
            }

            $pairs[] = [
                'question' => $question,
                'answer' => mb_substr($answer, 0, 900),
            ];
        }

        return $pairs;
    }

    /**
     * The post's table of contents: [['id' => ..., 'text' => ...], …] for
     * every h2 in the rendered body. Ids are stamped in the same pass as
     * renderedBody(), so anchor links always resolve.
     */
    public function tableOfContents(): array
    {
        if ($this->tocCache === null) {
            $this->renderedBody();
        }

        return $this->tocCache ?? [];
    }

    /** Slugify a heading for use as an anchor id, unique within one document. */
    protected static function headingSlug(string $text, array &$used): string
    {
        $base = Str::slug(Str::limit(trim($text), 80, '')) ?: 'section';
        $id = $base;
        $i = 2;
        while (in_array($id, $used, true)) {
            $id = $base . '-' . $i++;
        }
        $used[] = $id;
        return $id;
    }

    /** Compute reading minutes from body. ~200 wpm is the SEO industry default. */
    public function computeReadingMinutes(): int
    {
        $words = str_word_count(strip_tags((string) $this->body));
        return max(1, (int) ceil($words / 200));
    }

    /** Generate a URL-safe slug from a title; ensures uniqueness. */
    public static function generateSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'post';
        $slug = $base;
        $i = 2;
        while (self::query()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q, $id) => $q->where('id', '!=', $id))
                ->exists()) {
            $slug = $base . '-' . $i;
            $i++;
        }
        return $slug;
    }
}
