<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Str;

/**
 * Reads one spoken or typed sentence into the parts of a bill:
 *
 *   "I have sold 3 computers to Dheeraj Raj Singh for 230000 rupees with GST 18%, create a bill"
 *   "Bill for Sharma Traders, 2 laptops at 45000 each and 3 mouse at 500 each, 18 percent GST"
 *   "Ramesh ko 5 kg cheeni 45 rupaye kilo ke hisab se, bill banao"
 *
 * Nothing is saved here. The result fills the ordinary invoice form, where
 * the user checks it and issues the bill, so a misheard word never becomes a
 * numbered invoice on its own.
 *
 * The reading is by rules, not a paid service: the customer is matched
 * against the business's customers, each item against its saved items, and
 * whatever could not be matched is said in `notes`.
 */
class SpokenBill
{
    public const MAX_LENGTH = 400;

    /** A removed phrase leaves this behind so words on either side do not run together. */
    private const GAP = '|';

    private const UNIT_WORDS = [
        'kg' => 'KGS', 'kgs' => 'KGS', 'kilo' => 'KGS', 'kilos' => 'KGS', 'kilogram' => 'KGS', 'kilograms' => 'KGS',
        'g' => 'GMS', 'gm' => 'GMS', 'gms' => 'GMS', 'gram' => 'GMS', 'grams' => 'GMS',
        'litre' => 'LTR', 'litres' => 'LTR', 'liter' => 'LTR', 'liters' => 'LTR', 'ltr' => 'LTR', 'ltrs' => 'LTR',
        'ml' => 'MLT', 'meter' => 'MTR', 'meters' => 'MTR', 'metre' => 'MTR', 'metres' => 'MTR', 'mtr' => 'MTR', 'mtrs' => 'MTR',
        'piece' => 'PCS', 'pieces' => 'PCS', 'pc' => 'PCS', 'pcs' => 'PCS',
        'nos' => 'NOS', 'no' => 'NOS', 'number' => 'NOS', 'numbers' => 'NOS', 'nag' => 'NOS', 'unit' => 'UNT', 'units' => 'UNT',
        'dozen' => 'DOZ', 'dozens' => 'DOZ', 'box' => 'BOX', 'boxes' => 'BOX', 'bag' => 'BAG', 'bags' => 'BAG',
        'packet' => 'PAC', 'packets' => 'PAC', 'pack' => 'PAC', 'packs' => 'PAC', 'bottle' => 'BTL', 'bottles' => 'BTL',
        'pair' => 'PRS', 'pairs' => 'PRS', 'set' => 'SET', 'sets' => 'SET', 'roll' => 'ROL', 'rolls' => 'ROL',
        'carton' => 'CTN', 'cartons' => 'CTN', 'bundle' => 'BDL', 'bundles' => 'BDL', 'can' => 'CAN', 'cans' => 'CAN',
        'ton' => 'TON', 'tons' => 'TON', 'tonne' => 'TON', 'tonnes' => 'TON', 'quintal' => 'QTL', 'quintals' => 'QTL',
        'tablet' => 'TBS', 'tablets' => 'TBS', 'yard' => 'YDS', 'yards' => 'YDS',
    ];

    private const NUMBER_WORDS = [
        'zero' => 0, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8,
        'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12, 'thirteen' => 13, 'fourteen' => 14, 'fifteen' => 15,
        'sixteen' => 16, 'seventeen' => 17, 'eighteen' => 18, 'nineteen' => 19, 'twenty' => 20, 'thirty' => 30, 'forty' => 40,
        'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90,
    ];

    /** Used only when the sentence is in Hindi written in English letters. */
    private const HINDI_NUMBER_WORDS = [
        'ek' => 1, 'do' => 2, 'teen' => 3, 'tin' => 3, 'char' => 4, 'chaar' => 4, 'panch' => 5, 'paanch' => 5, 'chhe' => 6, 'chhah' => 6,
        'saat' => 7, 'aath' => 8, 'nau' => 9, 'das' => 10, 'gyarah' => 11, 'barah' => 12, 'pandrah' => 15, 'bees' => 20,
        'pachees' => 25, 'pachis' => 25, 'tees' => 30, 'chalis' => 40, 'chalees' => 40, 'pachas' => 50, 'pachaas' => 50,
        // "saath" is left out: it is far more often "with" than sixty.
        'sattar' => 70, 'assi' => 80, 'nabbe' => 90, 'dedh' => 1.5, 'dhai' => 2.5,
    ];

    private const MULTIPLIERS = [
        'hundred' => 100, 'sau' => 100,
        'thousand' => 1000, 'thousands' => 1000, 'hazar' => 1000, 'hazaar' => 1000, 'hajar' => 1000, 'hajaar' => 1000,
        'lakh' => 100000, 'lakhs' => 100000, 'lac' => 100000, 'lacs' => 100000,
        'crore' => 10000000, 'crores' => 10000000, 'karod' => 10000000, 'cr' => 10000000,
    ];

    /** Raw words of the sentence, as they stand at this point of the reading. */
    private array $words = [];

    private array $notes = [];

    /**
     * What is being made: a sale invoice, a quotation, a purchase invoice
     * (the supplier is matched against the vendors) or a cash memo (a
     * purchase from a seller, written by hand).
     */
    public const KINDS = ['invoice', 'quotation', 'purchase', 'cash_memo'];

    private string $kind = 'invoice';

    /** A purchase or cash memo: the other party is the seller, and the saved price is the purchase price. */
    private function buying(): bool
    {
        return in_array($this->kind, ['purchase', 'cash_memo'], true);
    }

    /** What the other party is called, in notes: customer, supplier or seller. */
    public static function partyWord(string $kind): string
    {
        return match ($kind) {
            'purchase' => 'supplier',
            'cash_memo' => 'seller',
            default => 'customer',
        };
    }

    /**
     * @param  array{amount?: 'each'|'total', gst?: 'included'|'extra'}  $as  how the user asked the price to be read, when the first reading was not what they meant
     * @return array{heard: string, ok: bool, customer: array, lines: array, gst: array, amount: array, notes: array}
     */
    public function read(string $said, Company $company, array $as = [], string $kind = 'invoice'): array
    {
        $heard = Str::limit(trim(preg_replace('/\s+/u', ' ', $said) ?? ''), self::MAX_LENGTH, '');
        $this->kind = in_array($kind, self::KINDS, true) ? $kind : 'invoice';
        $this->notes = [];
        $this->words = $this->toWords($heard);

        if ($this->has('(?:discount|chhoot|chhut)') || $this->has('\d+(?:\.\d+)? percent off')) {
            // Never read "10 percent discount" as a GST rate.
            $this->cut('(?:less |minus |with |and |after )?(?:a |an )?\d+(?:\.\d+)? percent (?:discount|off|chhoot|chhut)');
            $this->cut('(?:less |minus |with |and |after )?(?:a |an )?(?:discount|chhoot|chhut)(?: of| ka)?(?: rs)? \d+(?:\.\d+)?(?: rs| percent)?');
            $this->cut('(?:rs )?\d+(?:\.\d+)?(?: rs)? (?:ka |ki |of )?(?:discount|chhoot|chhut)');
            $this->cut('(?:discount|chhoot|chhut)');
            $this->notes[] = 'A discount was said. Enter it in the Discount box.';
        }

        $gst = $this->readGst($company, $as);
        $this->dropCommandsAndVerbs();
        $customer = $this->readCustomer($company);
        [$lines, $amount] = $this->readLines($company, $gst, $as);

        if ($lines === []) {
            $this->notes[] = $this->buying()
                ? 'No item was heard. Say what was bought, how many and the price.'
                : 'No item was heard. Say what was sold, how many and the price.';
        }

        return [
            'heard' => $heard,
            'ok' => $lines !== [],
            'customer' => $customer,
            'lines' => $lines,
            'gst' => $gst,
            'amount' => $amount,
            'notes' => array_values(array_unique($this->notes)),
        ];
    }

    /**
     * Listening gives more than one guess at what was said. Each is read, and
     * the one that makes the most sense as a bill for this business is kept:
     * a customer on the books, saved items and a price count for it.
     *
     * @param  string[]  $guesses  the listening's first choice first
     */
    public function best(array $guesses, Company $company, array $as = [], string $kind = 'invoice'): array
    {
        $best = null;
        $bestScore = -1;
        foreach (array_slice(array_values(array_unique(array_filter(array_map('trim', $guesses)))), 0, 5) as $guess) {
            $draft = $this->read($guess, $company, $as, $kind);
            $score = ($draft['ok'] ? 10 : 0)
                + ($draft['customer']['id'] ? 6 : ($draft['customer']['name'] ? 2 : 0))
                + ($draft['gst']['said'] ? 1 : 0);
            foreach ($draft['lines'] as $line) {
                $score += ($line['product_id'] ? 3 : 0) + ($line['amount_said'] !== null ? 2 : 0);
            }
            if ($score > $bestScore) {
                [$best, $bestScore] = [$draft, $score];
            }
        }

        return $best ?? $this->read('', $company, $as, $kind);
    }

    /**
     * The reading in a few plain lines, for the "this is what I understood"
     * box shown before the bill opens.
     *
     * @return array{customer: ?string, customer_is_new: bool, lines: string[], gst: ?string, missing: string[], complete: bool}
     */
    public function summary(array $draft): array
    {
        $money = fn (float $n) => '₹' . \App\Support\IndianNumber::format($n, fmod($n, 1.0) == 0.0 ? 0 : 2);
        $lines = [];
        $unpriced = false;
        foreach ($draft['lines'] as $l) {
            $qty = $this->plain((float) $l['quantity']);
            $text = $qty . ($l['unit'] && ! in_array($l['unit'], ['NOS', 'PCS', 'UNT', 'OTH'], true) ? ' ' . $l['unit'] : '') . ' × ' . $l['description'];
            if ($l['amount_said'] !== null) {
                $text .= ', ' . $money((float) $l['amount_said'])
                    . ((float) $l['quantity'] == 1.0 ? '' : ($l['amount_is'] === 'each' ? ' each' : ' for all ' . $qty));
            } elseif ((float) $l['rate'] > 0) {
                $text .= ', ' . $money((float) $l['rate']) . ' each, the saved price';
            } else {
                $text .= ', price not heard';
                $unpriced = true;
            }
            $lines[] = $text;
        }
        $rates = array_values(array_unique(array_map(fn ($l) => $this->plain((float) $l['gst_rate']), $draft['lines'])));
        $gst = match (true) {
            $rates === [] => null,
            count($rates) > 1 => 'GST ' . implode('% and ', $rates) . '%',
            $rates[0] === '0' => 'No GST',
            default => 'GST ' . $rates[0] . '%' . ($draft['gst']['included'] ? ', included in the price' : ', added on top'),
        };
        $missing = array_values(array_filter([
            $draft['customer']['name'] === null ? 'the ' . self::partyWord($this->kind) . '\'s name' : null,
            $unpriced ? 'the price' : null,
        ]));

        return [
            'customer' => $draft['customer']['name'],
            'customer_is_new' => (bool) $draft['customer']['is_new'],
            'lines' => $lines,
            'gst' => $gst,
            'missing' => $missing,
            'complete' => $draft['ok'] && $missing === [],
        ];
    }

    // ---------------------------------------------------------------- words

    /** Split the sentence into words, with money, percent and numbers written one way. */
    private function toWords(string $heard): array
    {
        $s = $heard;
        $s = preg_replace('/(?<=\d),(?=\d)/u', '', $s);                  // 2,30,000
        $s = str_replace(['₹', '/-', '%', '@', '&', '+'], [' rs ', ' ', ' percent ', ' at ', ' and ', ' plus '], $s);
        $s = preg_replace('/\b(rs|inr)\.?(?=\d)/iu', 'rs ', $s);          // Rs.500
        $s = preg_replace('/(?<=\d)(rs|rupees?)\b/iu', ' rs', $s);        // 500rs
        $s = preg_replace('/[,;]/u', ' , ', $s);
        $s = preg_replace('/(?<!\d)\.|\.(?!\d)/u', ' ', $s);              // full stops, not decimal points
        $s = preg_replace('/[!?"“”‘’()\[\]{}:]/u', ' ', $s);
        $s = preg_replace('/\bper\s+cent\b/iu', 'percent', $s);
        $raw = preg_split('/\s+/u', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $low = array_map(fn ($w) => mb_strtolower($w), $raw);
        $hindi = (bool) array_intersect($low, ['ko', 'ka', 'ke', 'ki', 'mein', 'rupaye', 'rupay', 'rupaiye', 'rupiye', 'banao', 'bana', 'becha', 'beche', 'bechi', 'aur', 'naam', 'wala', 'wale']);

        $out = [];
        $n = count($raw);
        for ($i = 0; $i < $n; $i++) {
            $w = $low[$i];
            if (in_array($w, ['rupees', 'rupee', 'rupaye', 'rupay', 'rupaiye', 'rupiye', 'rupiya', 'rupya', 'rs', 'inr', 'bucks'], true)) {
                $out[] = 'rs';
                continue;
            }
            if (in_array($w, ['percent', 'percentage', 'pratishat', 'persent', 'parsent', 'pct'], true)) {
                $out[] = 'percent';
                continue;
            }
            if (preg_match('/^(\d+(?:\.\d+)?)k$/', $w, $m)) {              // 50k
                $out[] = $this->plain((float) $m[1] * 1000);
                continue;
            }
            if ($w === '4' && $i > 0 && preg_match('/^\d{3,}$/', str_replace(',', '', $low[$i + 1] ?? '')) && ! preg_match('/^\d/', $low[$i - 1])) {
                $out[] = 'for';      // listening often writes "for" as "4"
                continue;
            }
            [$value, $used] = $this->numberAt($low, $i, $hindi);
            if ($used > 0) {
                $out[] = $this->plain($value);
                $i += $used - 1;
                continue;
            }
            $out[] = $raw[$i];
        }

        return $out;
    }

    /**
     * A number that starts at word $i: digits with "lakh" or "thousand" after
     * them, or number words ("two lakh thirty thousand").
     *
     * @return array{0: float, 1: int} the value and how many words it took (0 when it is not such a number)
     */
    private function numberAt(array $low, int $i, bool $hindi): array
    {
        $isDigits = fn (string $w) => (bool) preg_match('/^\d+(?:\.\d+)?$/', $w);
        $wordValue = function (string $w) use ($hindi): ?float {
            if (isset(self::NUMBER_WORDS[$w])) {
                return (float) self::NUMBER_WORDS[$w];
            }

            return $hindi && isset(self::HINDI_NUMBER_WORDS[$w]) ? (float) self::HINDI_NUMBER_WORDS[$w] : null;
        };
        $first = $low[$i];
        $next = $low[$i + 1] ?? '';
        $startsWithDigits = $isDigits($first) && isset(self::MULTIPLIERS[$next]);
        $startsWithWord = $wordValue($first) !== null
            // "do" is two in Hindi and a verb in English.
            && ! ($first === 'do' && in_array($next, ['', 'a', 'an', 'the', 'it', 'this', 'create', 'make', 'bill', 'invoice', 'please'], true));
        // "sau rupaye", "thousand rupees": a bare hundred or thousand is one of them.
        $startsWithMultiplier = in_array($first, ['hundred', 'thousand', 'lakh', 'sau', 'hazar', 'hazaar'], true);
        if (! $startsWithDigits && ! $startsWithWord && ! $startsWithMultiplier) {
            return [0.0, 0];
        }

        $total = 0.0;
        $current = 0.0;
        $used = 0;
        $afterMultiplier = true;
        for ($j = $i, $n = count($low); $j < $n; $j++) {
            $w = $low[$j];
            if ($isDigits($w)) {
                // Plain digits join a number only right after "lakh", "thousand" and the like.
                if (! $afterMultiplier || ($used > 0 && $current > 0)) {
                    break;
                }
                $current += (float) $w;
                $afterMultiplier = false;
            } elseif (($v = $wordValue($w)) !== null) {
                $current += $v;
                $afterMultiplier = false;
            } elseif (isset(self::MULTIPLIERS[$w])) {
                $by = self::MULTIPLIERS[$w];
                if ($by === 100) {
                    $current = ($current ?: 1) * 100;
                } else {
                    $total += ($current ?: 1) * $by;
                    $current = 0.0;
                }
                $afterMultiplier = true;
            } elseif ($w === 'and' && $used > 0 && isset($low[$j + 1]) && ($wordValue($low[$j + 1]) !== null) && isset(self::MULTIPLIERS[$low[$j - 1]])) {
                // "two hundred and fifty"
            } else {
                break;
            }
            $used++;
        }

        return [$total + $current, $used];
    }

    private function plain(float $n): string
    {
        return rtrim(rtrim(number_format($n, 3, '.', ''), '0'), '.');
    }

    private function low(): string
    {
        return mb_strtolower(implode(' ', $this->words));
    }

    private function has(string $pattern): bool
    {
        return (bool) preg_match('/(?<![^ ])(?:' . $pattern . ')(?![^ ])/u', $this->low());
    }

    /**
     * Take the first run of whole words that matches out of the sentence.
     *
     * @return array<int, array{low: string, raw: string}>|null the match and its groups, in lower case and as said
     */
    private function cut(string $pattern, bool $leaveGap = true): ?array
    {
        $low = $this->low();
        if (! preg_match('/(?<![^ ])(?:' . $pattern . ')(?![^ ])/u', $low, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $groups = [];
        foreach ($m as $k => [$text, $at]) {
            if ($at < 0 || $text === '') {
                $groups[$k] = ['low' => '', 'raw' => ''];

                continue;
            }
            $from = substr_count(substr($low, 0, $at), ' ');
            $count = substr_count($text, ' ') + 1;
            $groups[$k] = ['low' => $text, 'raw' => implode(' ', array_slice($this->words, $from, $count))];
            if ($k === 0) {
                $cutFrom = $from;
                $cutCount = $count;
            }
        }
        array_splice($this->words, $cutFrom, $cutCount, $leaveGap ? [self::GAP] : []);

        // A group that took no part in the match is still there, empty.
        return $groups + array_fill(0, 6, ['low' => '', 'raw' => '']);
    }

    private function cutAll(string $pattern, bool $leaveGap = true): void
    {
        for ($guard = 0; $guard < 12 && $this->cut($pattern, $leaveGap) !== null; $guard++);
    }

    // ------------------------------------------------------------------ GST

    private function readGst(Company $company, array $as): array
    {
        $rate = null;
        $included = null;
        // "with GST 18%", "at the percentage of 18% GST", "plus a GST of 18 percent on it"
        $before = '((?:(?:including|inclusive|incl|included|excluding|exclusive|with|plus|and|extra|at|aur|sahit|the|a|an|of|rate|percent|add|adding|added|apply|applying|charge|charging|on|is) )*)';
        $after = '((?: (?:included|inclusive|including|extra|alag se|alag|sahit|milakar|mila ke|milake|ke saath|ke sath|lagakar|laga ke|lagake|additional|separately|separate|applicable|on it|on top|on that|on this|on them|on the amount|on the bill|bhi))*)';
        $mid = '(?: (?:rate|of|at|is|ka|ki|the|will be|would be))*';
        $tax = '(?:gst|igst|cgst|sgst|g s t|tax|vat)';

        if ($this->cut('(?:without|no|bina|zero|nil)(?: any)? ' . $tax . '|' . $tax . ' (?:nahi|nahin|free|nil|exempt|zero)|(?:0|zero) percent(?: ' . $tax . ')?')) {
            $rate = 0.0;
        } elseif (($m = $this->cut($before . '(\d{1,2}(?:\.\d+)?) percent(?: of| ka| ki)? ' . $tax . $after))
            || ($m = $this->cut($before . $tax . $mid . ' (\d{1,2}(?:\.\d+)?)(?: percent)?' . $after))
            || ($m = $this->cut($before . '(\d{1,2}(?:\.\d+)?) ' . $tax . $after))
            || ($m = $this->cut($before . '(\d{1,2}(?:\.\d+)?) percent' . $after))) {
            $rate = (float) $m[2]['low'];
            $words = trim($m[1]['low'] . ' ' . $m[3]['low']);
            if (preg_match('/includ|inclusive|incl|sahit|milak|mila ke/', $words)) {
                $included = true;
            } elseif (preg_match('/plus|extra|exclu|alag|additional|separate/', $words)) {
                $included = false;
            }
        }
        // "including GST", "GST included", "all inclusive", with or without a rate.
        if ($this->cut('(?:including|inclusive of|inclusive|incl|included)(?: of)?(?: all)? (?:' . $tax . '|taxes)|(?:' . $tax . '|taxes) (?:included|inclusive|including|sahit|milakar|mila ke|milake)|all inclusive|sab milakar|sab mila ke')) {
            $included = true;
        } elseif ($this->cut('(?:plus|excluding|exclusive of|extra) (?:' . $tax . '|taxes)|(?:' . $tax . '|taxes) (?:extra|alag se|alag|separate|additional)')) {
            $included = false;
        }

        $said = $rate !== null;
        $allowed = array_map('floatval', config('gst.allowed_values'));
        if ($said && ! in_array($rate, $allowed, true)) {
            $this->notes[] = 'GST ' . $this->plain($rate) . '% is not a GST rate. Choose the rate on the line.';
            $rate = null;
            $said = false;
        }
        // A composition dealer charges no GST on its sales; its suppliers still charge it.
        if ($company->composition_dealer && ! $this->buying()) {
            if ($said && $rate > 0) {
                $this->notes[] = 'This business is under the composition scheme, so the bill carries no GST.';
            }
            $rate = 0.0;
            $said = true;
        }
        if (($as['gst'] ?? null) === 'included') {
            $included = true;
        } elseif (($as['gst'] ?? null) === 'extra') {
            $included = false;
        }

        return ['rate' => $rate, 'said' => $said, 'included' => (bool) $included];
    }

    // ------------------------------------------------------- commands, verbs

    private function dropCommandsAndVerbs(): void
    {
        $bill = '(?:gst |tax )?(?:bill|abill|invoice|challan)';
        $make = '(?:create|make|generate|prepare|raise|issue|ready|banao|banado|bana|banaiye|nikalo|nikal|kar|karo|kardo|chahiye)';
        $this->cutAll('(?:please|kindly|pls|plz)', false);
        // "create a bill", "bill banao", "iska bill bana do"
        $this->cutAll('(?:and |aur |then |so )?' . $make . '(?: do| dijiye| dena| de)?(?: a| an| the| ek| new| naya| iska| uska| my| me a)* ' . $bill . '(?: now| abhi)?');
        $this->cutAll('(?:and |aur |then |so )?(?:iska |uska |inka |ek |a |the |ka |ki )*' . $bill . ' (?:' . $make . ')(?: do| dijiye| dena| de| karo| kar do)?(?: now| abhi)?');
        // "bill for Sharma Traders", "invoice of 3 computers": only the word goes, "for" stays for the name.
        $this->cutAll('(?:a |an |the |new |ek )*' . $bill . '(?= (?:for|to|of|in) )', false);
        $this->cutAll('(?:i|we) (?:want|need|wish|would like|have|am going|are going) to (?:sell|bill|give|supply)');
        $this->cutAll('(?:i|we) (?:have |had |just |am |are )*(?:sold|supplied|delivered|given|gave|billed|sell|selling)');
        $this->cutAll('(?:sold|supplied|delivered|billed)');
        $this->cutAll('(?:sale|sales|selling|supply) of', false);
        $this->cutAll('(?:maine|meine|mene|humne|hamne)', false);
        $this->cutAll('(?:bech|de|kar) (?:diya|diye|di)(?: hai| hain| h| tha| the)?');
        $this->cutAll('(?:becha|beche|bechi|bikri)(?: hai| hain| h| tha| the| ki| kiya)?');

        // The name of the document itself: "make a quotation", "estimate banao", "purchase bill", "cash memo".
        $doc = '(?:quotation|quote|estimate|proforma(?: invoice)?|delivery challan|purchase (?:bill|invoice|entry)|cash memo|cashmemo|memo|voucher|kharid (?:ka )?bill)';
        $this->cutAll('(?:and |aur |then |so )?' . $make . '(?: do| dijiye| dena| de)?(?: a| an| the| ek| new| naya| my)* ' . $doc . '(?: now| abhi)?');
        $this->cutAll('(?:and |aur |then |so )?(?:iska |uska |ek |a |the |ka |ki )*' . $doc . ' (?:' . $make . ')(?: do| dijiye| dena| de| karo| kar do)?(?: now| abhi)?');
        $this->cutAll('(?:a |an |the |new |ek )*' . $doc . '(?= (?:for|to|of|from|in) )', false);
        $this->cutAll('(?:a |an |the |new |ek )*' . $doc, false);
        $this->cutAll('(?:i|we) (?:want|need|would like) to (?:quote|give a quote)');
        $this->cutAll('(?:i|we) (?:have |had |just )*quoted');
        if (! $this->buying()) {
            return;
        }
        // "I bought", "we purchased", "maine kharida", "le liya"
        $this->cutAll('(?:i|we) (?:want|need|have|am going|are going) to (?:buy|purchase)');
        $this->cutAll('(?:i|we) (?:have |had |just |am |are )*(?:bought|purchased|buy|buying|got|received|paid for)');
        $this->cutAll('(?:bought|purchased)');
        $this->cutAll('(?:purchase|buying) of', false);
        $this->cutAll('(?:kharid|khareed|mangwa|mangva|le)(?:a|e|i)? (?:liya|liye|li|lie)(?: hai| hain| h| tha| the)?');
        $this->cutAll('(?:kharida|kharide|kharidi|khareeda|khareede|kharidari|mangwaya|mangwaye)(?: hai| hain| h| tha| the| ki| kiya)?');
    }

    // -------------------------------------------------------------- customer

    private function readCustomer(Company $company): array
    {
        // Sales are to a customer; a purchase or cash memo is from a vendor.
        $customers = $this->buying()
            ? $company->vendors()->orderBy('name')->get(['id', 'name', 'state_id'])
            : $company->customers()->orderBy('name')->get(['id', 'name', 'state_id']);
        $party = self::partyWord($this->kind);
        $norm = $customers->mapWithKeys(fn ($c) => [$c->id => $this->normName($c->name)])->filter(fn ($n) => mb_strlen($n) >= 3);
        $none = ['id' => null, 'name' => null, 'said' => null, 'state_id' => $company->state_id, 'is_new' => false, 'suggestions' => []];

        // A customer's name, said in full, wherever it stands in the sentence.
        $low = ' ' . $this->normName($this->low(), false) . ' ';
        $found = $norm->filter(fn ($n) => str_contains($low, ' ' . $n . ' '))->sortByDesc(fn ($n) => mb_strlen($n))->keys()->first();
        if ($found) {
            $c = $customers->firstWhere('id', $found);
            $name = preg_quote($norm[$found], '/');
            $name = str_replace(' ', '[^a-z0-9 |]* [^a-z0-9 |]*', $name);
            // Listening often writes "to" as "2": "3 computers 2 Dheeraj Raj Singh".
            $this->cut('(?:2 (?=[^ ]*[a-z]))?(?:(?:to|for|from|the|customer|party|buyer|client|supplier|vendor|seller|dealer|in the name of|in name of|naam|mr|mrs|ms|shri|smt|m\/s) )*[^a-z0-9 |]*' . $name . '[^a-z0-9 |]*(?: (?:ji|sir|madam|sahab|saab))?(?: (?:ko|se|ke naam par|ke naam se|ke naam|ke liye|ka|ki))?');

            return ['id' => $c->id, 'name' => $c->name, 'said' => $c->name, 'state_id' => $c->state_id] + $none;
        }

        // Otherwise the name is where the grammar puts it.
        $word = '(?!rs |rs$|\d)[^ |,]+';
        $stop = '(?= (?:for|at|of|with|rs|worth|costing|total|each|ka|ke|ki|ko|mein|me|and|aur|,|\||\d[^ ]*)(?![^ ])| *$)';
        $notAName = '(?!(?:sell|make|create|generate|give|be|do|have|get|prepare|raise|issue|send|print|save|add|bill|invoice|a|an|my|me|you|him|her|them|us|it|this|that)(?: |$))';
        $said = null;
        if ($this->buying()) {
            // "from Pune Pipes", "supplier Pune Pipes", "Sharma ji se"
            if ($m = $this->cut('(?:from (?:the |my |our )?(?:supplier|vendor|seller|dealer|shop|party)|from|supplier|vendor|seller|dealer) ' . $notAName . '(' . $word . '(?: ' . $word . '){0,5}?)' . $stop)) {
                $said = $m[1]['raw'];
            } elseif ($m = $this->cut('(?:^|(?<=\| )|(?<=, ))(' . $word . '(?: ' . $word . '){0,4}) (?:se|ki dukan se|ke yahan se)(?= |$)')) {
                $said = $m[1]['raw'];
            } elseif ($m = $this->cut('\d[^ ]* [^ |,\d]+ \K(' . $word . '(?: ' . $word . '){0,3}) (?:se|ki dukan se|ke yahan se)(?= |$)')) {
                $said = $m[1]['raw'];
            }
        } elseif ($m = $this->cut('^(?:\| )*(?:bill|abill|invoice) (' . $word . '(?: ' . $word . '){0,4}?)(?= \d)')) {
            $said = $m[1]['raw'];       // "bill Mr Verma 2 fans ..."
        } elseif ($m = $this->cut('(?:to (?:the |my |our )?(?:customer|party|buyer|client)|to|customer|party|buyer|client|in the name of|in name of|on the name of|name of) ' . $notAName . '(' . $word . '(?: ' . $word . '){0,5}?)' . $stop)) {
            $said = $m[1]['raw'];
        } elseif ($m = $this->cut('(?:^|(?<=\| )|(?<=, ))(' . $word . '(?: ' . $word . '){0,4}) (?:ko|ke naam par|ke naam se|ke naam|ke liye)')) {
            $said = $m[1]['raw'];
        } elseif ($m = $this->cut('\d[^ ]* [^ |,\d]+ \K(' . $word . '(?: ' . $word . '){0,3}) (?:ko|ke naam par|ke naam se|ke naam|ke liye)')) {
            // "3 computer Dheeraj Raj ko": the word after the number is the item, the rest the name.
            $said = $m[1]['raw'];
        } elseif ($m = $this->cut('for ' . $notAName . '(' . $word . '(?: ' . $word . '){0,5}?)' . $stop)) {
            $said = $m[1]['raw'];
        }
        if ($said === null) {
            $this->notes[] = "No {$party} name was heard. " . ($this->kind === 'cash_memo' ? 'Enter the seller.' : "Pick the {$party}.");

            return $none;
        }

        // "Mr Verma" is Verma; "Shree Balaji Traders" is the firm's own name.
        $firm = (bool) preg_match('/\b(?:traders?|trading|enterprises?|stores?|agenc(?:y|ies)|industries|hardware|electricals?|electronics|pvt|private|ltd|limited|llp|co|company|sons|brothers|bros|mart|marketing|suppliers?|distributors?|works|corporation|associates|steels?|cement|textiles?|pharma|medicals?|motors|automobiles|constructions?|builders|kirana|bhandar|bhandaar)\b/iu', $said);
        $titles = $firm ? 'the|mr|mrs|ms|miss|smt|m\/s' : 'the|mr|mrs|ms|miss|shri|shree|sri|smt|m\/s';
        $said = trim(preg_replace('/^(?:(?:' . $titles . ')\.? )+|(?: (?:ji|sir|madam))+$/iu', '', $said));
        if ($said === '') {
            $this->notes[] = "No {$party} name was heard. " . ($this->kind === 'cash_memo' ? 'Enter the seller.' : "Pick the {$party}.");

            return $none;
        }
        // "DHeeraj Raj singh" is written as a name: Dheeraj Raj Singh. Short capitals (ABC, LLP) and McDonald stay.
        $said = implode(' ', array_map(function (string $word) {
            $keep = preg_match('/\d/', $word)
                || preg_match('/^\p{Lu}\p{Ll}+(?:\p{Lu}\p{Ll}+)*$/u', $word)
                || (mb_strlen($word) <= 4 && $word === mb_strtoupper($word));

            return $keep ? $word : Str::ucfirst(mb_strtolower($word));
        }, explode(' ', $said)));
        $key = $this->normName($said);
        $sound = $this->sound($key);
        $scored = $norm->map(function ($n) use ($key, $sound) {
            if ($n === $key) {
                return 1.0;
            }
            if ($this->sound($n) === $sound) {
                return 0.97;
            }
            // Speech drops a last s: "Patil Construction" is Patil Constructions.
            if ($this->singular($n) === $this->singular($key)) {
                return 0.96;
            }
            $a = explode(' ', $key);
            $b = explode(' ', $n);
            if (count($a) >= 2 && count($b) >= 2 && (! array_diff($a, $b) || ! array_diff($b, $a))) {
                return 0.9;
            }
            // Alike on paper is not the same person: "Ramesh Kumar" is never picked for "Rajesh Kumar".
            similar_text($key, $n, $pct);

            return min($pct / 100, 0.89);
        })->sortDesc();
        $best = $scored->keys()->first();
        $second = $scored->values()->get(1, 0.0);
        if ($best && $scored[$best] >= 0.9 && $scored[$best] - $second >= 0.05) {
            $c = $customers->firstWhere('id', $best);
            if ($scored[$best] < 1.0) {
                $this->notes[] = Str::ucfirst($party) . " taken as {$c->name}. You said \"{$said}\".";
            }

            return ['id' => $c->id, 'name' => $c->name, 'said' => $said, 'state_id' => $c->state_id] + $none;
        }
        // Offer only names that are alike in their own part: "Kolhapur Traders"
        // is not offered for "Sharma Traders" just because both are traders.
        $core = $this->coreName($key);
        $suggestions = $scored->filter(function ($s, $id) use ($norm, $core) {
            if ($s < 0.6) {
                return false;
            }
            $theirs = $this->coreName($norm[$id]);
            if ($core === '' || $theirs === '' || $s >= 0.9) {
                return true;
            }
            similar_text($core, $theirs, $pct);

            return $pct >= 60;
        })->take(3)->keys()
            ->map(fn ($id) => ['id' => $id, 'name' => $customers->firstWhere('id', $id)->name])->values()->all();

        return ['name' => $said, 'said' => $said, 'is_new' => true, 'suggestions' => $suggestions] + $none;
    }

    private function normName(string $name, bool $dropTitles = true): string
    {
        $n = preg_replace('/[^a-z0-9 |]+/u', ' ', mb_strtolower($name));
        $n = trim(preg_replace('/\s+/', ' ', $n));

        return $dropTitles ? trim(preg_replace('/^(?:(?:mr|mrs|ms|miss|shri|shree|sri|smt|m s) )+|(?: ji)+$/', '', $n)) : $n;
    }

    /** A business name without the words many businesses share. */
    private function coreName(string $name): string
    {
        $common = ['traders', 'trader', 'trading', 'enterprises', 'enterprise', 'industries', 'industry', 'stores', 'store',
            'agency', 'agencies', 'company', 'co', 'pvt', 'private', 'ltd', 'limited', 'llp', 'and', 'sons', 'brothers', 'bros',
            'corporation', 'corp', 'solutions', 'services', 'international', 'india', 'impex', 'exports', 'suppliers',
            'distributors', 'mart', 'emporium', 'works', 'associates', 'constructions', 'builders', 'electricals', 'hardware'];

        return implode(' ', array_diff(explode(' ', $this->singular($name)), $common, array_map(fn ($w) => $this->singular($w), $common)));
    }

    /** The name with the last s taken off its long words. */
    private function singular(string $name): string
    {
        return implode(' ', array_map(fn ($w) => strlen($w) > 5 && ! str_ends_with($w, 'ss') ? preg_replace('/s$/', '', $w) : $w, explode(' ', $name)));
    }

    /** How a name sounds, so "Dhiraj" finds "Dheeraj". */
    private function sound(string $name): string
    {
        return implode(' ', array_map(fn ($w) => ctype_digit($w) ? $w : metaphone($w), explode(' ', $name)));
    }

    // ----------------------------------------------------------------- lines

    /** @return array{0: array, 1: array} the lines, and how the price was read */
    private function readLines(Company $company, array $gst, array $as): array
    {
        $words = array_values(array_filter(array_map(fn ($w) => mb_strtolower($w), $this->words), fn ($w) => $w !== self::GAP));
        $raw = array_values(array_filter($this->words, fn ($w) => $w !== self::GAP));
        $isNumber = fn (?string $w) => $w !== null && (bool) preg_match('/^\d+(?:\.\d+)?$/', $w);

        // One part per item: a new one starts at "and", "aur" or a comma that is followed by a quantity.
        $parts = [[]];
        foreach ($words as $i => $w) {
            $next = $words[$i + 1] ?? null;
            if (in_array($w, ['and', 'aur', ',', 'plus', 'also', 'then'], true)) {
                if ($isNumber($next) || in_array($next, ['a', 'an', 'one', 'ek'], true)) {
                    $parts[] = [];
                } elseif ($w !== ',') {
                    $parts[count($parts) - 1][] = [$w, $raw[$i]];
                }

                continue;
            }
            $parts[count($parts) - 1][] = [$w, $raw[$i]];
        }

        $products = $company->products()->where('is_active', true)
            // A purchase invoice links goods only (stock comes in on them).
            ->when($this->kind === 'purchase', fn ($q) => $q->where('kind', 'goods'))
            ->get(['id', 'name', 'sku', 'hsn_sac', 'unit', 'rate', 'purchase_rate', 'gst_rate', 'tax_category']);
        if ($this->buying()) {
            // What is bought is priced at what it was last bought for, not the selling price.
            $products->each(fn ($p) => $p->setAttribute('rate', (float) ($p->purchase_rate ?? 0)));
        }
        $lines = [];
        $anyAmount = false;
        $anyUnclear = false;
        foreach ($parts as $part) {
            $line = $this->readLine($part, $products, $gst, $as, $company);
            if ($line === null) {
                continue;
            }
            $anyAmount = $anyAmount || $line['amount_said'] !== null;
            $anyUnclear = $anyUnclear || ($line['amount_said'] !== null && $line['quantity'] != 1 && ! $line['amount_clear']);
            $lines[] = $line;
        }
        $priced = array_keys(array_filter($lines, fn ($l) => $l['amount_said'] !== null));
        if (count($lines) > 1 && count($priced) === 1 && $priced[0] === count($lines) - 1 && $lines[$priced[0]]['amount_is'] === 'total') {
            // "2 laptops and 1 printer for 100000": one price for the lot cannot be shared out by rule.
            $last = $priced[0];
            $this->notes[] = '₹' . $this->plain($lines[$last]['amount_said']) . ' was said once for ' . count($lines) . ' items. Enter the rate of each.';
            $lines[$last]['rate'] = (float) ($lines[$last]['product_rate'] ?? 0);
            $lines[$last]['amount_said'] = null;
            $lines[$last]['amount_is'] = null;
            $anyAmount = false;
            $anyUnclear = false;
            $this->notes = array_values(array_filter($this->notes, fn ($n) => ! str_starts_with($n, 'No price was heard') && ! str_contains($n, 'does not divide evenly')));
        } elseif (count($lines) > 1 && count($priced) < count($lines) && $anyAmount) {
            $this->notes[] = 'A price was not heard for every item. Check the rate on each line.';
        }
        $lines = array_map(fn ($l) => array_diff_key($l, ['product_rate' => 1]), $lines);

        $first = collect($lines)->first(fn ($l) => $l['amount_said'] !== null);

        return [$lines, [
            'said' => $first['amount_said'] ?? null,
            'is' => $first['amount_is'] ?? null,
            // Offer the other reading only when the words did not settle it.
            'can_switch' => $anyUnclear || (isset($as['amount']) && collect($lines)->contains(fn ($l) => $l['amount_said'] !== null && $l['quantity'] != 1)),
            'can_switch_gst' => $anyAmount && collect($lines)->contains(fn ($l) => $l['gst_rate'] > 0),
        ]];
    }

    private function readLine(array $part, $products, array $gst, array $as, Company $company): ?array
    {
        $w = array_column($part, 0);
        $raw = array_column($part, 1);
        $n = count($w);
        if ($n === 0) {
            return null;
        }
        $isNumber = fn (?string $x) => $x !== null && (bool) preg_match('/^\d+(?:\.\d+)?$/', $x);
        $used = array_fill(0, $n, false);
        $numbers = array_values(array_filter(array_keys($w), fn ($i) => $isNumber($w[$i])));

        // Which number is the price and which the quantity.
        //   surely the price:    "230000 rupees", "500 each", "48 per kg"
        //   surely the quantity: "5 kg", "qty 3"
        // The rest go by place: of two numbers the first is how many and the
        // last the price; a lone number after "for" or "at" is the price,
        // unless an item follows it ("for 3 chairs").
        $after = fn (int $i) => $w[$i + 1] ?? null;
        $before = fn (int $i) => $w[$i - 1] ?? null;
        $priceWords = ['for', 'at', 'worth', 'costing', 'cost', 'price', 'rate', 'total'];
        $notAnItem = [null, 'rs', 'each', 'per', 'a', 'total', 'only', 'in', 'mein', 'me', 'altogether', 'apiece', 'and', 'aur', ',', 'at', 'the', 'with', 'to', 'on', 'is', 'please', 'ka', 'ke', 'ki', 'se', 'hai'];
        $surePrice = array_values(array_filter($numbers, fn ($i) => $before($i) === 'rs' || $after($i) === 'rs'
            || in_array($after($i), ['each', 'per', 'apiece', 'total', 'mein'], true)));
        $sureQty = array_values(array_filter($numbers, fn ($i) => ! in_array($i, $surePrice, true)
            && (isset(self::UNIT_WORDS[$after($i) ?? '']) || in_array($before($i), ['qty', 'quantity'], true))));
        $priceAt = $surePrice ? end($surePrice) : null;
        $qtyAt = $sureQty[0] ?? null;
        $open = array_values(array_filter($numbers, fn ($i) => $i !== $priceAt && $i !== $qtyAt));
        if ($priceAt === null && $open) {
            $worded = array_values(array_filter($open, fn ($i) => in_array($before($i), $priceWords, true)));
            if ($qtyAt !== null) {
                $priceAt = $worded ? end($worded) : end($open);          // "5 kg sugar 240"
            } elseif (count($open) >= 2) {
                $later = array_values(array_filter($worded, fn ($i) => $i !== $open[0]));
                $priceAt = $later ? end($later) : end($open);            // "3 computers for 130000", "3 computers 230000"
            } elseif (($worded && in_array($after($open[0]), $notAnItem, true))
                || ($open[0] === $n - 1 && $n > 1 && (float) $w[$open[0]] >= 100)) {
                $priceAt = $open[0];                                     // "laptop for 45000", "computer 50000"
            }
        }
        $open = array_values(array_filter($open, fn ($i) => $i !== $priceAt));
        $qtyAt ??= $open[0] ?? null;
        $quantity = $qtyAt !== null ? (float) $w[$qtyAt] : 1.0;
        $article = (bool) array_intersect(['a', 'an', 'ek'], $w);
        if ($qtyAt !== null) {
            $used[$qtyAt] = true;
        }
        if ($quantity <= 0) {
            $quantity = 1.0;
        }

        // The unit, when one follows the quantity: "5 kg sugar", "2 boxes of tiles".
        $unit = null;
        $unitAt = $qtyAt !== null ? $qtyAt + 1 : null;
        if ($unitAt !== null && isset(self::UNIT_WORDS[$w[$unitAt] ?? '']) && $unitAt !== $priceAt) {
            // "3 sets" with nothing else is an item called "sets", not a unit.
            $restHasWords = collect($w)->filter(fn ($x, $i) => $i > $unitAt && ! $isNumber($x) && ! in_array($x, ['rs', 'of', 'for', 'at', 'each', 'per', 'total', 'mein', 'ka', 'ke', 'ki'], true) && ! isset(self::UNIT_WORDS[$x]))->isNotEmpty();
            if ($restHasWords) {
                $unit = self::UNIT_WORDS[$w[$unitAt]];
                $used[$unitAt] = true;
            }
        }

        // The price and whether it is for one or for all.
        $amount = null;
        $amountIs = null;
        $priceFrom = $n;
        if ($priceAt !== null) {
            $amount = (float) $w[$priceAt];
            $used[$priceAt] = true;
            $before = $priceAt - 1;
            if (($w[$before] ?? null) === 'rs') {
                $used[$before] = true;
                $before--;
            }
            $prep = $w[$before] ?? null;
            if (in_array($prep, ['for', 'at', 'worth', 'costing', 'cost', 'price', 'rate', 'total', 'of'], true)) {
                $used[$before] = true;
                $amountIs = match ($prep) {
                    'at', 'rate', 'price' => 'each',
                    'for', 'total' => 'total',
                    default => null,
                };
                $before--;
            }
            $priceFrom = $before + 1;
            $after = $priceAt + 1;
            if (($w[$after] ?? null) === 'rs') {
                $used[$after] = true;
                $after++;
            }
            $tail = implode(' ', array_slice($w, $after, 5));
            if (preg_match('/^(each|apiece|a piece|per piece|per unit|per [a-z]+|a [a-z]+|ek ka|har ek|prati [a-z]+|ke hisab se|ke hisaab se|ke rate se|ke bhav se|ke bhaav se|(?:ka |ki |ke )?(?:ek|rate|bhav|bhaav)|[a-z]+ ke hisab se|[a-z]+ ke hisaab se|wala|wale)(?: |$)/', $tail, $m)) {
                $amountIs = 'each';
            } elseif (preg_match('/^(in total|in all|total|altogether|only|mein|me|ka total|kul|sab)(?: |$)/', $tail, $m)) {
                $amountIs = 'total';
            } elseif (($w[$after - 1] ?? null) === 'rs' && isset(self::UNIT_WORDS[$w[$after] ?? '']) && ! $isNumber($w[$after + 1] ?? null)) {
                // "400 rupaye kilo", "45 rupees metre": the price of one kilo, one metre.
                $amountIs = 'each';
                $m = [1 => $w[$after]];
            }
            if (! empty($m[1])) {
                for ($k = 0, $c = substr_count($m[1], ' ') + 1; $k < $c; $k++) {
                    $used[$after + $k] = true;
                }
            }
        }
        $clear = $amountIs !== null;

        // The item's name is what stands between how many and the price. What
        // comes before the quantity is talk ("Hi I should 3 computers": the
        // listening often mishears "I have sold"), and so is what trails after
        // the price.
        $skip = ['of', 'the', 'a', 'an', 'for', 'at', 'in', 'on', 'rs', 'each', 'per', 'total', 'only', 'mein', 'me', 'ka', 'ke', 'ki', 'ko', 'se', 'and', 'aur', 'with', 'qty', 'quantity', 'worth', 'costing', 'hai', 'hain', 'items', 'item', 'to', 'percent'];
        $talk = ['hi', 'hello', 'hey', 'ok', 'okay', 'so', 'well', 'yes', 'yeah', 'um', 'uh', 'i', 'we', 'you', 'have', 'has', 'had', 'should', 'would', 'could', 'can',
            'will', 'shall', 'want', 'need', 'sell', 'selling', 'sale', 'sold', 'give', 'gave', 'make', 'create', 'generate', 'please', 'just', 'now', 'new', 'my', 'our', 'is', 'am',
            'are', 'was', 'it', 'this', 'that', 'there', 'here', 'some', 'also', 'sir', 'bhai', 'ji', 'haan', 'acha', 'accha', 'theek', 'thanks', 'thank', 'fast', 'quickly',
            'diya', 'diye', 'di', 'kiya', 'kiye', 'tha', 'the', 'bill', 'abill', 'invoice', 'ready', 'karo', 'kar', 'do', 'dena', 'chahiye'];
        $nameOf = function (array $at, bool $dropTalk) use ($w, $raw, $skip, $talk) {
            $drop = $dropTalk ? array_merge($skip, $talk) : $skip;
            while ($at && in_array($w[$at[0]], $drop, true)) {
                array_shift($at);
            }
            while ($at && in_array($w[end($at)], $drop, true)) {
                array_pop($at);
            }

            return trim(implode(' ', array_map(fn ($i) => $raw[$i], $at)));
        };
        $free = array_values(array_filter(array_keys($w), fn ($i) => ! $used[$i]));
        $place = $qtyAt !== null
            ? array_values(array_filter($free, fn ($i) => $i > $qtyAt && ($priceAt === null || $priceAt < $qtyAt || $i < $priceFrom)))
            : array_values(array_filter($free, fn ($i) => $i < $priceFrom));
        $at = $nameOf($place, true) !== '' ? $place : $free;
        $said = $nameOf($at, true);
        // A saved item may itself begin with such a word ("Can 500 ml"), so the fuller wording is tried first.
        [$product, $choices] = [null, []];
        foreach (array_unique([$nameOf($at, false), $said]) as $try) {
            if ($try !== '' && $product === null) {
                [$product, $found] = $this->findProduct($try, $products);
                $choices = $choices ?: $found;
            }
        }
        if ($said === '' && $amount === null) {
            return null;
        }
        // Words with no number, no price and no saved item behind them are not a line: "hello, can you hear me".
        if ($product === null && $amount === null && $qtyAt === null && ! $article) {
            return null;
        }

        // Unsettled "3 computers worth 230000": the saved price says which is meant, else it is the total.
        if ($amount !== null && isset($as['amount']) && in_array($as['amount'], ['each', 'total'], true)) {
            $amountIs = $as['amount'];
        } elseif ($amount !== null && $amountIs === null) {
            $saved = (float) ($product->rate ?? 0);
            $amountIs = ($saved > 0 && $quantity != 1 && abs($amount - $saved) < abs($amount / $quantity - $saved)) ? 'each' : 'total';
        }

        $taxable = ! $product || in_array($product->tax_category ?? 'taxable', ['taxable', null], true);
        $gstRate = match (true) {
            ! $taxable => 0.0,
            $gst['said'] => (float) $gst['rate'],
            $product !== null => (float) $product->gst_rate,
            // A cash memo is mostly from a seller who charges no GST.
            $this->kind === 'cash_memo' => 0.0,
            default => 18.0,
        };
        if ($product && $taxable && $gst['said'] && ! $company->composition_dealer && (float) $product->gst_rate !== $gstRate) {
            $this->notes[] = "{$product->name} is saved at " . $this->plain((float) $product->gst_rate) . '% GST. The bill uses the ' . $this->plain($gstRate) . '% you said.';
        }
        if ($product && ! $taxable && $gst['said'] && $gst['rate'] > 0) {
            $this->notes[] = "{$product->name} is saved as not taxable, so no GST is added on it.";
        }

        if ($amount === null) {
            $rate = (float) ($product->rate ?? 0);
            $this->notes[] = $product && $rate > 0
                ? "No price was heard for {$product->name}. Its saved price is used."
                : 'No price was heard for ' . ($product->name ?? ($said ?: 'the item')) . '. Enter the rate.';
        } else {
            $beforeTax = $gst['included'] && $gstRate > 0 ? $amount / (1 + $gstRate / 100) : $amount;
            $rate = round($amountIs === 'each' ? $beforeTax : $beforeTax / $quantity, 2);
            if ($amountIs === 'total' && ! $gst['included'] && abs(round($rate * $quantity, 2) - $amount) >= 0.01) {
                $this->notes[] = '₹' . $this->plain($amount) . ' does not divide evenly by ' . $this->plain($quantity) . ', so the line comes to ₹' . number_format($rate * $quantity, 2, '.', '') . '.';
            }
        }

        if ($said !== '' && ! $product) {
            $this->notes[] = $choices
                ? "More than one saved item matches \"{$said}\": " . implode(', ', $choices) . '. Pick one on the line.'
                : "\"{$said}\" is not a saved item. It is on the bill as said."
                    // A GST-registered business must give the HSN code, and only a saved item carries one.
                    . (empty($company->gstin) || $this->kind === 'cash_memo' ? '' : ' Enter its HSN code before saving.');
        }
        if ($said === '') {
            $this->notes[] = 'No item name was heard for one line. Enter what was ' . ($this->buying() ? 'bought.' : 'sold.');
        }

        return [
            'product_id' => $product->id ?? null,
            'description' => $product->name ?? Str::ucfirst($said),
            'hsn_sac' => $product->hsn_sac ?? null,
            'unit' => $unit ?? ($product->unit ?? null),
            'quantity' => $quantity,
            'rate' => $rate,
            'gst_rate' => $gstRate,
            'tax_category' => $product->tax_category ?? 'taxable',
            'product_rate' => (float) ($product->rate ?? 0),
            'said' => $said,
            'amount_said' => $amount,
            'amount_is' => $amount === null ? null : $amountIs,
            'amount_clear' => $clear,
        ];
    }

    /** @return array{0: ?\App\Models\Product, 1: string[]} the saved item, or the names it could be */
    private function findProduct(string $said, $products): array
    {
        $key = $this->itemKey($said);
        if ($key === '') {
            return [null, []];
        }
        $keyed = $products->map(fn ($p) => ['p' => $p, 'key' => $this->itemKey($p->name), 'sku' => mb_strtolower((string) $p->sku)]);

        $exact = $keyed->filter(fn ($k) => $k['key'] === $key || ($k['sku'] !== '' && $k['sku'] === mb_strtolower($said)));
        if ($exact->count() === 1) {
            return [$exact->first()['p'], []];
        }
        $sound = $this->sound($key);
        $sounds = $keyed->filter(fn ($k) => $this->sound($k['key']) === $sound);
        if ($exact->isEmpty() && $sounds->count() === 1) {
            return [$sounds->first()['p'], []];
        }
        $a = explode(' ', $key);
        $near = $keyed->filter(function ($k) use ($a) {
            $b = explode(' ', $k['key']);

            return ! array_diff($a, $b) || ! array_diff($b, $a);
        });
        if ($exact->isEmpty() && $near->count() === 1) {
            return [$near->first()['p'], []];
        }
        $pool = $exact->isNotEmpty() ? $exact : $near;

        return [null, $pool->take(3)->map(fn ($k) => $k['p']->name)->values()->all()];
    }

    /** An item's name without case, punctuation or plural endings: "Computers" and "computer" are one. */
    private function itemKey(string $name): string
    {
        $n = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9 ]+/u', ' ', mb_strtolower($name))));

        return implode(' ', array_map(function ($w) {
            if (mb_strlen($w) <= 3 || ctype_digit($w)) {
                return $w;
            }
            if (preg_match('/(.+)ies$/', $w, $m)) {
                return $m[1] . 'y';
            }
            if (preg_match('/(.+(?:s|x|z|ch|sh))es$/', $w, $m)) {
                return $m[1];
            }

            return preg_match('/(.+[^s])s$/', $w, $m) ? $m[1] : $w;
        }, explode(' ', $n)));
    }
}
