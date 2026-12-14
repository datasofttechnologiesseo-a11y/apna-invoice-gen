<?php

namespace App\Support;

use App\Models\State;

/**
 * Place of supply on an invoice: automatic (the customer's state, as every
 * invoice has always been) or chosen on the draft.
 *
 * The law puts it in the customer's state in most cases, but not all:
 *  - goods: where the movement ends for delivery to the buyer (s.10(1)(a)
 *    IGST Act), so goods delivered to the buyer's site in another state;
 *    goods delivered to a third person on the buyer's instructions stay
 *    with the buyer's state (s.10(1)(b));
 *  - services: the location of the immovable property (s.12(3)), where a
 *    restaurant, training or event service is performed (s.12(4), (5),
 *    (6)), and so on.
 * The chosen state decides CGST+SGST against IGST, exactly as the customer's
 * state does when nothing is chosen.
 *
 * Exports always have place of supply 96 (outside India), so a choice made
 * there is ignored.
 */
final class PlaceOfSupply
{
    public const FIELD = 'place_of_supply_override_id';

    public static function rules(): array
    {
        return [self::FIELD => ['nullable', 'integer', 'exists:states,id']];
    }

    /**
     * The override to store from validated input: null when none was chosen,
     * when it is the customer's own state (nothing to override), or for an
     * export. $current is kept when the field was not sent at all (an API
     * update that leaves it out).
     */
    public static function overrideFrom(array $data, ?int $customerStateId, string $supplyType, ?int $current = null, bool $sent = true): ?int
    {
        if (str_starts_with($supplyType, 'export_')) {
            return null;
        }
        $chosen = $sent ? ($data[self::FIELD] ?? null) : $current;
        $chosen = $chosen ? (int) $chosen : null;

        return $chosen && $chosen !== $customerStateId ? $chosen : null;
    }

    /** The state the invoice is taxed and reported by. */
    public static function resolve(?int $override, ?int $customerStateId): ?int
    {
        return $override ?: $customerStateId;
    }

    /** Why the place of supply is what it is, for the form and the invoice page. */
    public static function reason(?int $override): string
    {
        return $override ? 'Chosen on the invoice' : "Customer's state";
    }

    /** "Gujarat (24)" for a state id, or null. */
    public static function label(?int $stateId): ?string
    {
        if (! $stateId) {
            return null;
        }
        $s = State::find($stateId);

        return $s ? $s->name . ($s->gst_code ? ' (' . $s->gst_code . ')' : '') : null;
    }
}
