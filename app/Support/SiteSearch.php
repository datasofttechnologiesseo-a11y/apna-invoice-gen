<?php

namespace App\Support;

use App\Models\Post;
use Illuminate\Support\Str;

/**
 * What the search on the public website can find: tools, features, guides,
 * pages, every question on /faq and the blog. Built from the same config the
 * pages are, so a new feature page or question is searchable at once.
 * Matching happens in the browser (resources/js/search.js).
 */
final class SiteSearch
{
    /** @return list<array{label: string, hint: string, group: string, keywords: string, url: string, top: bool}> */
    public static function entries(): array
    {
        // [label, hint, group, route, keywords, shown before anything is typed]
        $pages = [
            ['Free GST Calculator', 'Add or remove GST, with the CGST, SGST and IGST split', 'Tools', 'pages.gst-calculator', 'gst calculator tax percentage inclusive exclusive reverse gst rate kitna 5% 18% 40%', true],
            ['Pricing', 'What it costs, and what is included first', 'Pages', 'pages.pricing', 'price cost plan charges fees monthly subscription kitna paisa rate', true],
            ['How to use Apna Invoice', 'Video tutorial in Hindi, and every step in writing', 'Guides', 'pages.how-to-use', 'how to make invoice create bill steps start learn tutorial video youtube hindi demo watch bill banaye', true],
            ['Install the app', 'On Android, iPhone, Windows or Mac', 'Guides', 'pages.install', 'install app download mobile phone android iphone apk desktop windows mac home screen play store', true],
            ['All features', 'Billing, stock, bank and GST returns', 'Features', 'pages.features', 'features list what can it do modules', false],
            ['GST invoice format', 'What a tax invoice must show, with a sample', 'Guides', 'pages.gst-invoice-format', 'tax invoice format bill format template sample rule 46 download', true],
            ['Cash memo format', 'For counter sales and small buys', 'Guides', 'pages.cash-memo-format', 'cash memo cash bill format shop kirana', false],
            ['Credit note format', 'Sales return or a price cut after billing', 'Guides', 'pages.credit-note-format', 'credit note sales return refund section 34', false],
            ['GST billing software for every business', 'Who it is for and what it does', 'Pages', 'pages.billing-software', 'billing software shop retail kirana small business', false],
            ['Questions and answers', 'Straight answers on price, invoices and returns', 'Pages', 'pages.faq', 'faq questions help support doubts', false],
            ['Contact us', 'Call, WhatsApp or email', 'Pages', 'pages.contact', 'contact phone number whatsapp email support customer care help call address', false],
            ['Create your account', 'No card required', 'Pages', 'register', 'sign up signup register new account start join', false],
            ['Log in', 'Go to your account', 'Pages', 'login', 'login log in sign in signin password account', false],
            ['Forgot password', 'Get a link to set a new one', 'Pages', 'password.request', 'forgot reset password cannot login', false],
            ['Blog', 'GST and billing guides', 'Pages', 'blog.index', 'blog articles news guides', false],
            ['PDF handbook', 'The full guide, to read or print', 'Guides', 'pages.manuals.handbook', 'pdf handbook manual guide download print', false],
            ['Quick start PDF', 'The first steps on a few pages', 'Guides', 'pages.manuals.quick-start', 'pdf quick start manual download', false],
            ['About us', 'Who makes Apna Invoice', 'Pages', 'pages.about', 'about company datasoft technologies made in india', false],
            ['Security', 'How your data is protected', 'Pages', 'pages.security', 'security safe data protection privacy backup', false],
            ['Privacy policy', '', 'Pages', 'pages.privacy', 'privacy data dpdp policy', false],
            ['Terms of service', '', 'Pages', 'pages.terms', 'terms conditions legal', false],
            ['Refund policy', '', 'Pages', 'pages.refund', 'refund money cancel plan', false],
        ];
        $out = array_map(fn ($p) => self::entry($p[0], $p[1], $p[2], route($p[3], [], false), $p[4], $p[5]), $pages);

        // Everyday words for features, beside the page's own search phrases.
        $words = [
            'whatsapp-invoice' => 'share send bill payment reminder link qr scan',
            'voice-billing' => 'speak voice mic bolkar awaaz hindi',
            'inventory' => 'stock maal godown items products barcode',
            'e-way-bill' => 'eway transport vehicle challan',
            'accounting-export' => 'ca accountant export excel xml',
            'quotations' => 'estimate quote proforma challan',
        ];
        foreach (config('feature_pages.pages') as $slug => $f) {
            $out[] = self::entry($f['nav'], $f['hint'], 'Features', route('pages.feature', $slug, false), $f['keywords'] . ' ' . ($words[$slug] ?? ''), in_array($slug, ['e-invoice', 'voice-billing'], true));
        }
        foreach (config('guide_pages.pages') as $slug => $g) {
            $out[] = self::entry($g['nav'], $g['title'], 'Guides', route('pages.guide', $slug, false), $g['keywords'], false);
        }
        foreach (config('faqs.groups') as $group) {
            foreach ($group['items'] as $f) {
                // The answer itself, so many questions are settled in the results.
                $out[] = self::entry($f['q'], Str::limit($f['a'], 130), 'Questions', route('pages.faq', [], false) . '#' . self::faqId($f['q']), Str::limit($f['a'], 400, ''), false);
            }
        }
        foreach (Post::published()->orderByDesc('published_at')->limit(100)->get(['title', 'slug', 'meta_keywords']) as $post) {
            $out[] = self::entry($post->title, '', 'Blog', route('blog.show', $post->slug, false), (string) $post->meta_keywords, false);
        }

        return $out;
    }

    /** The id of one question on /faq. */
    public static function faqId(string $question): string
    {
        return 'q-' . Str::limit(Str::slug($question), 60, '');
    }

    private static function entry(string $label, string $hint, string $group, string $url, string $keywords, bool $top): array
    {
        return compact('label', 'hint', 'group', 'keywords', 'url', 'top');
    }
}
