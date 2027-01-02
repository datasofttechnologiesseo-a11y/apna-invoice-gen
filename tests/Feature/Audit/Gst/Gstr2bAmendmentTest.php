<?php

namespace Tests\Feature\Audit\Gst;

use App\Services\Gstr2bMatcher;
use App\Services\Gstr2bReader;
use App\Services\Gstr3bBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

/** GSTR-2B: numbers used again next year, and invoices the supplier amended. */
class Gstr2bAmendmentTest extends TestCase
{
    use BuildsGstBooks, RefreshDatabase;

    private const SUPPLIER = '27PQRST1234U1Z1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooks();
        $this->vendor('m', 'MH', self::SUPPLIER, 'Mumbai Metals');
    }

    private function booked(string $date, string $number, float $taxable)
    {
        return $this->bill('m', $date . ' 10:00', $number, [$this->l('Goods', '72085100', 1, $taxable, 18)]);
    }

    private function doc(string $number, string $date, float $taxable, ?array $original = null): array
    {
        return ($original ? ['oinum' => $original[0], 'oidt' => $original[1]] : []) + ['inum' => $number, 'typ' => 'R', 'dt' => $date, 'val' => $taxable * 1.18,
            'pos' => '27', 'rev' => 'N', 'itcavl' => 'Y', 'items' => [['num' => 1, 'rt' => 18, 'txval' => $taxable, 'igst' => 0, 'cgst' => $taxable * .09, 'sgst' => $taxable * .09, 'cess' => 0]]];
    }

    private function twoB(string $month, array $sections): void
    {
        $data = array_map(fn ($docs) => [['ctin' => self::SUPPLIER, 'trdnm' => 'Mumbai Metals', 'inv' => $docs]], $sections);
        $this->at($month . '-28 10:00');
        $this->uploadJson2b(json_encode(['data' => ['gstin' => '27AAKCS1234M1Z5', 'rtnprd' => Carbon::parse($month . '-01')->format('mY'), 'docdata' => $data]]));
    }

    private function match(string $month): array
    {
        return app(Gstr2bMatcher::class)->match($this->company, $month);
    }

    private function claim(string $month): array
    {
        return app(Gstr3bBuilder::class)->build($this->company, Carbon::parse($month . '-01'), Carbon::parse($month . '-01')->endOfMonth())['itc_2b'];
    }

    public function test_the_same_number_from_last_year_is_another_invoice(): void
    {
        $this->booked('2026-04-05', '1', 10000);
        $this->twoB('2026-04', ['b2b' => [$this->doc('OTHER', '05-04-2026', 1)]]);
        $this->twoB('2027-04', ['b2b' => [$this->doc('1', '05-04-2027', 10000)]]);

        $r = $this->match('2027-04');
        $this->assertCount(1, $r['missing']);
        $this->assertSame([], $r['matched']);
        $this->assertSame('2026-04-05', $r['missing'][0]['other_year']->bill_date->toDateString());
        $this->actingAs($this->user)->get(route('finance.gstr2b', ['month' => '2027-04']))->assertOk()->assertSee('If it is this invoice, correct its date.');
        $this->assertEqualsWithDelta(0, $this->claim('2027-04')['held_earlier']['total'], 0.01);
    }

    public function test_a_bill_dated_a_few_days_off_across_31_march_still_matches(): void
    {
        $this->booked('2026-04-01', 'K-9', 10000);
        $this->twoB('2026-04', ['b2b' => [$this->doc('K-9', '31-03-2026', 10000)]]);
        $this->assertCount(1, $this->match('2026-04')['matched']);
    }

    public function test_an_amended_number_finds_the_bill_already_booked(): void
    {
        $this->booked('2026-09-05', 'A-55', 10000);
        $this->twoB('2026-09', ['b2b' => [$this->doc('A-55', '05-09-2026', 10000)]]);
        $this->twoB('2026-11', ['b2ba' => [$this->doc('A-56', '05-09-2026', 10000, ['A-55', '05-09-2026'])]]);

        $r = $this->match('2026-11');
        $this->assertSame([[], 1], [$r['missing'], count($r['matched'])]);
        $this->assertEqualsWithDelta(0, $r['summary']['itc_in_2b'], 0.01, 'no credit a second time');
        $this->assertEqualsWithDelta(0, $this->claim('2026-11')['held_earlier']['total'], 0.01);
        $this->actingAs($this->user)->get(route('finance.gstr2b', ['month' => '2026-11']))->assertOk()->assertSee('Amended, was A-55');
    }

    public function test_an_amended_value_counts_only_the_difference(): void
    {
        $this->booked('2026-09-05', 'A-55', 10000);
        $this->twoB('2026-09', ['b2b' => [$this->doc('A-55', '05-09-2026', 10000)]]);
        $this->twoB('2026-11', ['b2ba' => [$this->doc('A-55', '05-09-2026', 11000, ['A-55', '05-09-2026'])]]);
        $this->assertEqualsWithDelta(180, $this->match('2026-11')['summary']['itc_in_2b'], 0.01);
    }

    public function test_an_invoice_lowered_in_the_same_2b_gives_the_lower_credit(): void
    {
        $this->booked('2026-09-05', 'A-55', 10000);
        $this->twoB('2026-09', ['b2b' => [$this->doc('A-55', '05-09-2026', 10000)], 'b2ba' => [$this->doc('A-55', '05-09-2026', 5000, ['A-55', '05-09-2026'])]]);
        $r = $this->match('2026-09');
        $this->assertSame([0, 1], [count($r['matched']), count($r['mismatch'])]);
        $this->assertEqualsWithDelta(900, $r['summary']['itc_in_2b'], 0.01);
        $this->assertEqualsWithDelta(900, $this->claim('2026-09')['in_2b']['total'], 0.01);
    }

    public function test_the_excel_keeps_two_years_apart_and_reads_the_amendment_sheet(): void
    {
        $head = [['GSTIN of supplier', 'Trade/Legal name', 'Invoice Details', '', '', '', 'Place of supply', 'Supply Attract Reverse Charge', 'Taxable Value (₹)', 'Tax Amount', '', '', '', 'Period', 'Filing Date', 'ITC Availability'],
            ['', '', 'Invoice number', 'Invoice type', 'Invoice Date', 'Invoice Value(₹)', '', '', '', 'Integrated Tax(₹)', 'Central Tax(₹)', 'State/UT Tax(₹)', 'Cess(₹)', '', '', '']];
        $row = fn ($no, $d, $t) => [self::SUPPLIER, 'Mumbai Metals', $no, 'Regular', $d, $t * 1.18, 'Maharashtra', 'No', $t, 0, $t * .09, $t * .09, 0, 'Apr-26', '11-05-2026', 'Yes'];
        $path = tempnam(sys_get_temp_dir(), '2b') . '.xlsx';
        $w = new Writer();
        $w->openToFile($path);
        $w->getCurrentSheet()->setName('B2B');
        foreach ([...$head, $row('1', '20-03-2026', 1000), $row('1', '02-04-2026', 5000)] as $cells) {
            $w->addRow(Row::fromValues($cells));
        }
        $w->addNewSheetAndMakeItCurrent()->setName('B2BA');
        foreach ([['Original Details', '', ...$head[0]], ['Invoice number', 'Invoice Date', ...$head[1]], ['A-55', '05-09-2026', ...$row('A-56', '06-09-2026', 11000)]] as $cells) {
            $w->addRow(Row::fromValues($cells));
        }
        $w->close();

        $e = app(Gstr2bReader::class)->fromXlsx($path)['entries'];
        $this->assertSame([1000.0, 5000.0, 11000.0], array_column($e, 'taxable_value'));
        $this->assertSame(['A-56', '2026-09-06', true, 'A-55', '2026-09-05'], [$e[2]['document_number'], $e[2]['document_date'], $e[2]['is_amendment'], $e[2]['original_number'], $e[2]['original_date']]);
        $this->assertFalse($e[0]['is_amendment']);
    }
}
