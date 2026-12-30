<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuses the passwords that are tried first by anyone guessing: the well
 * known ones, one repeated or running pattern, and the person's own email or
 * mobile. Only for a password being set now; nobody's present one stops
 * working.
 */
class HardToGuess implements ValidationRule, DataAwareRule
{
    /** Compared without capitals, and without the digits and signs at the end. */
    private const WORDS = [
        'password', 'passw0rd', 'pass', 'p@ssword', 'p@ssw0rd', 'qwerty', 'qwertyuiop', 'asdfgh', 'asdfghjkl', 'zxcvbnm',
        'admin', 'administrator', 'welcome', 'letmein', 'iloveyou', 'login', 'user', 'test', 'demo', 'abcd', 'abcdef', 'abcdefgh',
        'india', 'bharat', 'indian', 'krishna', 'ganesh', 'jaishreeram', 'shreeram', 'sairam', 'omsairam', 'waheguru', 'bismillah',
        'apnainvoice', 'apna', 'invoice', 'billing', 'business', 'company', 'office', 'google', 'gmail',
        'monkey', 'dragon', 'sunshine', 'princess', 'football', 'cricket', 'computer', 'samsung', 'secret', 'changeme',
    ];

    private array $data = [];

    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = mb_strtolower(trim((string) $value));
        $word = rtrim($password, '0123456789@#$!&*._-+% ');

        if (in_array($password, self::WORDS, true) || in_array($word, self::WORDS, true)
            || $this->isPattern($password) || $this->isTheirs($password)) {
            $fail('This password is easy to guess. Choose another, such as three words that do not belong together.');
        }
    }

    /** 11111111, 12345678, 87654321, abcdefgh, 12341234, 1q2w3e4r */
    private function isPattern(string $password): bool
    {
        if ($password === '' || preg_match('/^(.{1,4}?)\1+$/us', $password)) {
            return true;
        }
        foreach (['01234567890123456789', 'abcdefghijklmnopqrstuvwxyz', '1q2w3e4r5t6y7u8i9o0p', '1qaz2wsx3edc4rfv5tgb', 'qwertyuiopasdfghjklzxcvbnm'] as $row) {
            if (str_contains($row, $password) || str_contains(strrev($row), $password)) {
                return true;
            }
        }

        return false;
    }

    private function isTheirs(string $password): bool
    {
        $user = request()->user();
        $email = mb_strtolower((string) ($this->data['email'] ?? $user?->email ?? ''));
        $mobile = substr(preg_replace('/\D/', '', (string) ($this->data['phone'] ?? $user?->phone ?? '')), -10);

        return ($email !== '' && in_array($password, [$email, strstr($email, '@', true)], true))
            || (strlen($mobile) === 10 && str_contains($password, $mobile));
    }
}
