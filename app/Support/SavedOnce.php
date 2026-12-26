<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * The same form sent twice (double click, no reply on a slow connection, Back
 * and Save) is saved once. The form carries a hidden form_key made when it was
 * opened, so a second entry with the same details, made on purpose in a newly
 * opened form, is always a new one. A page opened before the key existed has
 * none: for it the same details within two minutes count as a repeat.
 *
 * Use inside a transaction that holds the company row lock, so a repeat that
 * arrives while the first is being saved waits for it.
 */
final class SavedOnce
{
    public const MESSAGE = 'This was already saved the first time. No second copy was made.';

    private function __construct(private readonly string $name, private readonly \DateTimeInterface $until) {}

    public static function for(Request $request, string $what, int $companyId): self
    {
        $formKey = $request->input('form_key');
        $sent = json_encode($request->except(['_token', '_offline_id', 'post_save_action']), JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return new self(
            "once:{$what}:{$companyId}:" . Team::realUser()?->id . ':' . hash('sha256', $sent),
            is_string($formKey) && $formKey !== '' ? now()->addDays(3) : now()->addMinutes(2),
        );
    }

    /** Id of the record this form already made, or null. */
    public function id(): ?int
    {
        $id = Cache::get($this->name);

        return $id ? (int) $id : null;
    }

    public function remember(int $id): void
    {
        Cache::put($this->name, $id, $this->until);
    }
}
