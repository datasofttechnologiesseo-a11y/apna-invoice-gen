<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * WebP copies of an article's pictures, up to full HD (1920 wide), kept beside
 * the original (posts/cover.png, posts/cover-480.webp and so on). A cover
 * uploaded as a 2 MB file took so long on a phone that its card stayed
 * blank. The original is never changed: it stays the fallback.
 */
class BlogImage
{
    private const WIDTHS = [480, 800, 1280, 1920];

    /** A picture at least this wide gets a full HD copy; a smaller one would only turn soft. */
    private const NEAR_FULL_HD = 1500;

    /** Make the copies that are missing. Returns how many were made. */
    public static function makeCopies(?string $path): int
    {
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path) || ! preg_match('/\.(png|jpe?g|webp)$/i', $path)) {
            return 0;
        }
        $w = (int) (@getimagesize($disk->path($path))[0] ?? 0);
        $widths = array_unique(array_map(fn ($x) => $x === 1920 && $w >= self::NEAR_FULL_HD ? 1920 : min($x, $w), self::WIDTHS));
        $widths = $w ? array_diff($widths, array_keys(self::copies($path))) : [];
        if (! $widths) {
            return 0;
        }
        $made = 0;
        try {
            $src = @imagecreatefromstring($disk->get($path));
            if (! $src) {
                return 0;
            }
            imagepalettetotruecolor($src);
            [$w, $h] = [imagesx($src), imagesy($src)];
            foreach ($widths as $width) {
                $dst = imagecreatetruecolor($width, max(1, (int) round($h * $width / $w)));
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, imagesy($dst), $w, $h);
                ob_start();
                $ok = imagewebp($dst, null, 82);
                $data = ob_get_clean();
                if ($ok && $data) {
                    $made += (int) $disk->put(self::base($path) . "-{$width}.webp", $data);
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $made;
    }

    /** The srcset value, or null when there are no copies yet. */
    public static function srcset(?string $path): ?string
    {
        $copies = $path ? self::copies($path) : [];

        return $copies
            ? implode(', ', array_map(fn ($file, $w) => asset('storage/' . $file) . " {$w}w", $copies, array_keys($copies)))
            : null;
    }

    /** The WebP copy nearest to a width (the largest by default), or the original when there is none. */
    public static function url(?string $path, int $width = 1920): ?string
    {
        if (! $path) {
            return null;
        }
        $copies = self::copies($path);
        $fits = array_filter($copies, fn ($w) => $w <= $width, ARRAY_FILTER_USE_KEY);

        return asset('storage/' . (end($fits) ?: (reset($copies) ?: $path)));
    }

    /** Pictures inside the article: shown from their WebP copies. The text is not touched. */
    public static function inBody(string $html): string
    {
        return preg_replace_callback('#<img ([^>]*?)src="([^"]*/storage/(posts/[^"?]+)[^"]*)"#', function ($m) {
            $path = rawurldecode($m[3]);
            $set = str_contains($path, '..') ? null : self::srcset($path);

            return $set
                ? '<img ' . $m[1] . 'src="' . e(self::url($path)) . '" srcset="' . e($set) . '" sizes="(min-width: 768px) 704px, 100vw"'
                : $m[0];
        }, $html) ?? $html;
    }

    /** Every stored picture an article uses: cover, social card and those in the text. */
    public static function paths(\App\Models\Post $post): array
    {
        preg_match_all('#/storage/(posts/[^\s"\')<>?]+)#', (string) $post->body, $m);

        return array_values(array_unique(array_filter([$post->featured_image_path, $post->og_image_path, ...$m[1]], fn ($p) => $p && ! str_contains($p, '..'))));
    }

    public static function deleteCopies(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete(array_values(self::copies($path)));
        }
    }

    /** @return array<int, string> width => file */
    private static function copies(string $path): array
    {
        $out = [];
        foreach (glob(Storage::disk('public')->path(self::base($path)) . '-*.webp') ?: [] as $file) {
            if (preg_match('/-(\d+)\.webp$/', $file, $m)) {
                $out[(int) $m[1]] = self::base($path) . "-{$m[1]}.webp";
            }
        }
        ksort($out);

        return $out;
    }

    private static function base(string $path): string
    {
        return preg_replace('/\.[a-z0-9]+$/i', '', $path);
    }
}
