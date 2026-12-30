<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Optional 10-digit Indian mobile; stored normalised as +91XXXXXXXXXX.
            'phone' => ['nullable', 'string', 'regex:/^(\+?91)?[6-9]\d{9}$/'],
            // The email is the way back into the account, so a browser left
            // open is not enough to change it. An account opened with Google
            // may have no password its owner knows, and is not asked.
            'email_password' => $this->needsPassword() ? ['required', 'string', 'current_password'] : ['nullable'],
        ];
    }

    private function needsPassword(): bool
    {
        $user = $this->user();

        return $user->password !== null && blank($user->google_id)
            && is_string($this->email) && mb_strtolower($this->email) !== mb_strtolower((string) $user->email);
    }

    public function messages(): array
    {
        return ['email_password.required' => 'Enter your current password to change the email.',
            'email_password.current_password' => 'This is not your current password.',
            'phone.regex' => 'Enter a valid 10-digit Indian mobile number.'];
    }

    protected function prepareForValidation(): void
    {
        if (filled($this->phone)) {
            $digits = preg_replace('/\D/', '', (string) $this->phone);
            $this->merge(['phone' => preg_replace('/^(91|0)(?=[6-9]\d{9}$)/', '', $digits)]);
        }
    }
}
