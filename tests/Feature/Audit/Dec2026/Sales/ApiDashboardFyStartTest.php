<?php

namespace Tests\Feature\Audit\Dec2026\Sales;

use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Audit\Sales\SalesAuditCase;

/**
 * The app's dashboard (Api\DashboardController) works out the financial-year
 * start as now()->month(4)->startOfMonth(). On the 31st of a month, month(4)
 * rolls over to 1 May (April has 30 days), so on 31 Dec, 31 Jan, 31 Mar,
 * 31 May, 31 Jul, 31 Aug and 31 Oct "Sales this FY" drops every April invoice.
 *
 *   Invoice Rs 11,800 dated 15 Apr 2026. On 31 Dec 2026 the app shows
 *   revenue_fy Rs 0 (it showed Rs 11,800 on 30 Dec).
 */
class ApiDashboardFyStartTest extends SalesAuditCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_sales_this_fy_counts_april_on_the_31st(): void
    {
        Carbon::setTestNow('2026-12-30 11:00:00');
        $this->issue($this->draft(
            [['description' => 'Item', 'hsn_sac' => '8471', 'quantity' => 1, 'rate' => 10000, 'gst_rate' => 18]],
            null, ['invoice_date' => '2026-04-15']
        ));
        Sanctum::actingAs($this->user);
        $this->assertEqualsWithDelta(11800.0, $this->getJson('/api/dashboard')->assertOk()->json('data.kpis.revenue_fy'), 0.001, 'precondition: 30 Dec');

        Carbon::setTestNow('2026-12-31 11:00:00');
        $this->assertEqualsWithDelta(11800.0, $this->getJson('/api/dashboard')->assertOk()->json('data.kpis.revenue_fy'), 0.001,
            'on 31 Dec the FY starts on 1 May and April sales vanish');
    }

    /**
     * Web "Sales this month" is "Incl. GST, net of credit notes"; the app's
     * revenue_this_month / revenue_fy add up grand totals only, so the same
     * month reads Rs 11,800 in the app and Rs 10,620 on the website after a
     * Rs 1,180 credit note.
     */
    public function test_app_sales_figure_is_net_of_credit_notes_like_the_website(): void
    {
        Carbon::setTestNow('2026-12-10 11:00:00');
        $inv = $this->issue($this->draft(
            [['description' => 'Item', 'hsn_sac' => '8471', 'quantity' => 1, 'rate' => 10000, 'gst_rate' => 18]]
        ));
        $this->actingAs($this->user)->post(route('credit-notes.store', $inv), [
            'credit_note_date' => now()->toDateString(), 'amount' => 1180, 'reason' => 'post_sale_discount',
        ])->assertSessionHasNoErrors();

        $web = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('₹10,620', $web, 'precondition: website tile is net of the credit note');

        Sanctum::actingAs($this->user);
        $this->assertEqualsWithDelta(10620.0, $this->getJson('/api/dashboard')->assertOk()->json('data.kpis.revenue_this_month'), 0.001,
            'app shows gross sales, website shows sales net of credit notes');
    }
}
