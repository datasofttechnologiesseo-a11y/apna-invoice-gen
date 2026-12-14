<?php

namespace App\Services;

use App\Models\PurchaseBill;
use App\Models\SupplierNote;

/**
 * The taxable value and tax heads of a supplier's credit or debit note
 * (s.34), the purchase side twin of CreditNoteSplit.
 *
 * The note is the supplier's document, so its taxable value and GST are
 * typed in as printed. When the GST is left blank it is worked out at the
 * invoice's own effective rate (its tax over its taxable value). The GST
 * goes to IGST, or half to CGST and half to SGST, the way the invoice
 * charged it.
 *
 * Guards, as on the sales side: a credit note never takes off more than is
 * left on the invoice (its value plus debit notes, less earlier credit
 * notes), head by head; and the note that clears what is left takes the
 * exact remainder, so the notes reverse the invoice to the paisa.
 */
class SupplierNoteSplit
{
    private const HEADS = ['taxable_value', 'total_cgst', 'total_sgst', 'total_igst'];

    /**
     * What is still left on the bill to credit, head by head: the invoice
     * plus debit notes, less credit notes (optionally leaving one out).
     *
     * @return array{taxable_value: float, total_cgst: float, total_sgst: float, total_igst: float}
     */
    public function leftToCredit(PurchaseBill $bill, ?int $exceptNoteId = null): array
    {
        $left = [
            'taxable_value' => (float) $bill->subtotal,
            'total_cgst' => (float) $bill->total_cgst,
            'total_sgst' => (float) $bill->total_sgst,
            'total_igst' => (float) $bill->total_igst,
        ];
        if (! SupplierNote::available()) {
            return $left;
        }
        $notes = $bill->supplierNotes()->reorder()
            ->when($exceptNoteId, fn ($q) => $q->whereKeyNot($exceptNoteId))
            ->get(array_merge(['kind'], self::HEADS));
        foreach ($notes as $note) {
            $sign = $note->kind === SupplierNote::KIND_CREDIT ? -1 : 1;
            foreach (self::HEADS as $k) {
                $left[$k] += $sign * (float) $note->{$k};
            }
        }

        return array_map(fn ($v) => max(0.0, round($v, 2)), $left);
    }

    /**
     * @return array{taxable_value: float, total_cgst: float, total_sgst: float, total_igst: float, amount: float}
     */
    public function for(PurchaseBill $bill, string $kind, float $taxable, ?float $tax = null): array
    {
        $taxable = round($taxable, 2);
        $left = $kind === SupplierNote::KIND_CREDIT ? $this->leftToCredit($bill) : null;

        // A credit note for all that is left, with the GST left to us: the
        // exact remainder, so nothing is left over by rounding.
        if ($left !== null && $tax === null && $taxable > 0 && abs($taxable - $left['taxable_value']) < 0.005) {
            return $left + ['amount' => round(array_sum($left), 2)];
        }

        if ($tax === null) {
            $rate = (float) $bill->subtotal > 0 ? (float) $bill->total_tax / (float) $bill->subtotal : 0.0;
            $tax = round($taxable * $rate, 2);
        }
        $tax = round(max(0.0, $tax), 2);

        if ($bill->is_interstate) {
            $heads = ['total_cgst' => 0.0, 'total_sgst' => 0.0, 'total_igst' => $tax];
        } else {
            $cgst = round($tax / 2, 2);
            $heads = ['total_cgst' => $cgst, 'total_sgst' => round($tax - $cgst, 2), 'total_igst' => 0.0];
        }
        // An odd paisa on a credit note goes to the head that still has room.
        if ($left !== null && ! $bill->is_interstate && $heads['total_sgst'] > $left['total_sgst'] && $heads['total_cgst'] < $left['total_cgst']) {
            [$heads['total_cgst'], $heads['total_sgst']] = [$heads['total_sgst'], $heads['total_cgst']];
        }

        $out = ['taxable_value' => $taxable] + $heads;

        return $out + ['amount' => round($taxable + $tax, 2)];
    }
}
