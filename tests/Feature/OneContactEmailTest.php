<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Customers see one address, sales@datasofttechnologies.com, everywhere. */
class OneContactEmailTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'sales@datasofttechnologies.com';

    public function test_every_public_page_shows_only_the_one_address(): void
    {
        foreach (['/', '/pricing', '/features', '/how-to-use', '/faq', '/about', '/contact', '/press', '/start', '/login', '/register', '/terms', '/privacy', '/refund', '/cookies', '/security'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            preg_match_all('/[\w.+-]+@(?:datasofttechnologies|apnainvoice)\.com/i', $html, $m);
            $this->assertSame([], array_values(array_diff(array_unique($m[0]), [self::EMAIL])), $path);
        }
        foreach (['/contact', '/faq', '/about', '/privacy', '/security', '/terms', '/refund', '/press'] as $path) {
            $this->get($path)->assertSee('mailto:' . self::EMAIL, false);
        }
    }

    public function test_no_other_address_is_written_in_the_code(): void
    {
        foreach (['resources/views', 'app', 'config', 'lang'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                // The admin login is an account, not a contact address.
                if ($file->getBasename() === 'admin.php') {
                    continue;
                }
                preg_match_all('/[\w.+-]+@(?:datasofttechnologies|apnainvoice)\.com/i', file_get_contents($file->getPathname()), $m);
                $this->assertSame([], array_values(array_diff($m[0], [self::EMAIL])), $file->getPathname());
            }
        }
        $this->assertSame(self::EMAIL, config('billing.email'));
        $this->assertSame(self::EMAIL, config('legal.grievance.email'));
        $this->assertSame(self::EMAIL, config('legal.privacy_email'));
    }
}
