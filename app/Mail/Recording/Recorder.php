<?php

namespace App\Mail\Recording;

use App\Models\EmailLog;
use App\Models\User;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Writes each email down for Admin, Emails. A fault here must never stop an
 * email. Codes and links that open an account are taken out first: whoever
 * reads this list or the database must not be able to sign in as a customer.
 */
final class Recorder
{
    private const HIDDEN = '••••••';

    public static function start(Email $email, array $data): ?EmailLog
    {
        return rescue(function () use ($email, $data) {
            $kind = EmailLog::kindOf($data['__laravel_mailable'] ?? $data['__laravel_notification'] ?? null);
            $addresses = fn (array $list) => array_map(fn (Address $a) => $a->getAddress(), $list);
            $to = $addresses($email->getTo());
            $copies = [...array_slice($to, 1), ...$addresses($email->getCc()), ...$addresses($email->getBcc())];
            $code = is_scalar($data['code'] ?? null) ? (string) $data['code'] : '';
            $keep = ! in_array($kind, [...EmailLog::TO_CUSTOMERS, 'message'], true);

            return EmailLog::create([
                'user_id' => self::userId($kind, $to[0] ?? '', $data),
                'kind' => $kind,
                'to_email' => mb_substr($to[0] ?? '', 0, 255),
                'copies' => $copies ? mb_substr(implode(', ', $copies), 0, 500) : null,
                'subject' => mb_substr(self::clean((string) $email->getSubject(), $code), 0, 255),
                'body' => $keep ? self::body($email, $code) : null,
                'attachments' => mb_substr(implode(', ', array_filter(array_map(fn ($a) => $a->getFilename(), $email->getAttachments()))), 0, 500) ?: null,
            ]);
        });
    }

    public static function finish(?EmailLog $log, string $status, ?\Throwable $e = null): void
    {
        if ($log) {
            rescue(fn () => $log->forceFill(['status' => $status, 'error' => $e ? mb_substr(mb_scrub($e->getMessage()), 0, 500) : null])->save());
        }
    }

    private static function userId(string $kind, string $to, array $data): ?int
    {
        if (in_array($kind, EmailLog::TO_CUSTOMERS, true)) {
            return ($data['invoice'] ?? $data['quotation'] ?? null)?->user_id;
        }

        return $to === '' ? null : User::where('email', $to)->value('id');
    }

    private static function body(Email $email, string $code): ?string
    {
        $html = $email->getHtmlBody();
        $text = is_string($html) ? $html : (is_string($email->getTextBody()) ? '<pre style="white-space:pre-wrap;font-family:sans-serif">' . e($email->getTextBody()) . '</pre>' : null);

        return $text === null || strlen($text) > 300_000 ? null : self::clean($text, $code);
    }

    /** No code, no link that works, and no script. */
    private static function clean(string $text, string $code): string
    {
        if ($code !== '') {
            $text = str_replace($code, self::HIDDEN, $text);
        }
        $text = preg_replace('~<(script|iframe|object|embed|form)\b.*?(</\1\s*>|$)~is', '', $text);
        $text = preg_replace('~\bhref\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', 'href="#"', $text);

        // An address written out: with a key in it, it works as well as the button. Pictures (src) stay.
        return preg_replace_callback('~(?<!src=["\'])https?://[^\s"\'<>]+~i', function ($m) {
            $url = html_entity_decode($m[0]);

            return str_contains($url, '?') || preg_match('~/[^/?]{20,}~', substr($url, 8)) ? '(link hidden)' : $m[0];
        }, $text);
    }
}
