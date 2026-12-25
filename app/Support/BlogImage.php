<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Lighter copies of an article's cover, in three widths, kept beside the
 * original (posts/cover.png, posts/cover-480.webp and so on). A cover
 * uploaded as a 2 MB file took so long on a phone that its card stayed
 * blank. The original is never changed: it stays the fallback.
 */
class BlogImage
{
    private const WIDTHS = [480, 800, 1280];

    /** Make the copies that are missing. Returns how many were made. */
    public static function makeCopies(?string $path): int
    {
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path) || self::copies($path)) {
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
            foreach (array_unique(array_map(fn ($x) => min($x, $w), self::WIDTHS)) as $width) {
                $dst = imagecreatetruecolor($width, max(1, (int) round($h * $width / $w)));
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, imagesy($dst), $w, $h);
                ob_start();
                $ok = imagewebp($dst, null, 78);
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
