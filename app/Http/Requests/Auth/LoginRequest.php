<?php

namespace App\Http\Requests\Auth;

use App\Rules\TurnstileValid;
use App\Support\SignInLimit;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'cf-turnstile-response' => ['nullable', 'string', new TurnstileValid($this->ip())],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $email = (string) $this->string('email');
        try {
            SignInLimit::check($this, $email);
        } catch (ValidationException $e) {
            event(new Lockout($this));
            throw $e;
        }

        if (! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            SignInLimit::wrong($this, $email);

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        SignInLimit::right($this, $email);
    }
}
