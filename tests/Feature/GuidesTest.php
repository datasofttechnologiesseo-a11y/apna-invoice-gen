<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The How to use page, the handbook and the presentation must say the same thing. */
class GuidesTest extends TestCase
{
    use RefreshDatabase;

    private function slides(): array
    {
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open(public_path('downloads/apna-invoice-getting-started.pptx')));
        $text = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            if (preg_match('#^ppt/(slides|notesSlides)/\w+?(\d+)\.xml$#', $zip->getNameIndex($i), $m)) {
                $text[$m[1]][(int) $m[2]] = html_entity_decode(strip_tags(str_replace('</a:p>', ' ', $zip->getFromIndex($i))));
            }
        }

        return $text;
    }

    public function test_the_page_counts_the_chapters_and_slides_correctly(): void
    {
        $slides = count($this->slides()['slides']);
        $this->get('/how-to-use')->assertOk()
            ->assertSee('PDF · ' . count(config('handbook.chapters')) . ' chapters')
            ->assertSee("PowerPoint · {$slides} slides")
            ->assertSee('downloads/apna-invoice-getting-started.pptx', false);
        $this->assertStringContainsString("presentation ({$slides} slides)", file_get_contents(resource_path('views/help/index.blade.php')));
    }

    public function test_the_presentation_has_the_price_of_today_and_no_words_we_do_not_use(): void
    {
        $all = implode(' ', array_merge(...array_values($this->slides())));
        $this->assertStringContainsString('₹' . config('billing.price'), $all);
        $this->assertStringContainsString('first ' . config('billing.included_invoices') . ' invoices', $all);
        $this->assertStringContainsString(config('contacts.email'), $all);
        foreach (['handbook' => json_encode(config('handbook'), JSON_UNESCAPED_UNICODE), 'presentation' => $all] as $what => $text) {
            $this->assertDoesNotMatchRegularExpression('/\bfree\b(?! Calculator)|\bbeta\b|\bunlimited\b|\blifetime\b|\btally\b|—|–/iu', str_replace('Sign up for free', '', $text), $what);
        }
    }
}
