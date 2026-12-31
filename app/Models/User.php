<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function activeCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'active_company_id');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    /**
     * Current marketing-consent state, derived from the latest consent event.
     * The immutable consent log is the source of truth (DPDP §6 audit trail);
     * we never store a mutable boolean that could drift from it.
     */
    public function marketingConsentGiven(): bool
    {
        return $this->agreedTo('email');
    }

    /** What a yes to news and offers is recorded as, by email or on WhatsApp. */
    public static function consentType(string $channel): string
    {
        return $channel === 'whatsapp' ? 'marketing_whatsapp' : 'marketing';
    }

    /** The latest answer to news and offers by email or on WhatsApp. */
    public function agreedTo(string $channel): bool
    {
        return (bool) $this->consents()->where('consent_type', self::consentType($channel))->latest('id')->value('given');
    }

    public function isErased(): bool
    {
        return $this->erased_at !== null;
    }

    /**
     * Return (creating if necessary) the currently selected company for this user.
     * Used by every controller that needs "the company context for this request".
     */
    public function ensureCompany(): Company
    {
        if ($this->active_company_id) {
            $active = $this->companies()->find($this->active_company_id);
            if ($active) {
                return $active;
            }
            // A business this user works in as a team member.
            $joined = Company::whereKey($this->active_company_id)
                ->whereHas('members', fn ($q) => $q->where('user_id', $this->id)->whereNotNull('accepted_at'))->first();
            if ($joined) {
                return $joined;
            }
        }

        $first = $this->companies()->orderBy('id')->first();
        if ($first) {
            $this->forceFill(['active_company_id' => $first->id])->save();
            return $first;
        }

        $new = $this->companies()->create([
            'user_id' => $this->id,
            'name' => $this->name . "'s Company",
            'country' => 'India',
            'default_currency' => 'INR',
        ]);
        $this->forceFill(['active_company_id' => $new->id])->save();
        return $new;
    }

    /** Businesses this user was invited into and joined. */
    public function memberships(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CompanyMember::class)->whereNotNull('accepted_at');
    }

    public function switchCompany(Company $company): void
    {
        $isMember = CompanyMember::where('company_id', $company->id)->where('user_id', $this->id)->whereNotNull('accepted_at')->exists();
        if ((int) $company->user_id !== (int) $this->id && ! $isMember) {
            abort(403);
        }
        $this->forceFill(['active_company_id' => $company->id])->save();
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    /**
     * Mass-assignable via `create()`/`update($request->all())`. Intentionally
     * narrow: anything sensitive (is_super_admin, referral_code, referral
     * link, backup preferences) is set via forceFill in controllers that are
     * guaranteed to have already validated the caller.
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'password',
        'active_company_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'computer_key',
        'phone_key',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'erased_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
            'auto_backup_enabled' => 'boolean',
            'last_backup_sent_at' => 'datetime',
            'review_prompt_shown_at' => 'datetime',
            'review_given_at' => 'datetime',
            'notifications_seen_at' => 'datetime',
            'lifetime_free_at' => 'datetime',
            'referred_friends' => 'integer',
            'referral_months_used' => 'integer',
            'plan_ends_on' => 'date',
            'plan_notice_sent_at' => 'datetime',
            'signup_attribution' => 'array',
            'guide_completed_at' => 'datetime',
        ];
    }

    /** The business the user works in now, else their first one. Expects companies to be loaded. */
    public function mainCompany(): ?Company
    {
        return $this->companies->firstWhere('id', $this->active_company_id) ?? $this->companies->sortBy('id')->first();
    }

    /**
     * Earned through the first referral offer. It is no longer given for new
     * sign-ups (see ReferralRewards), and stays with everyone who earned it.
     * The monthly plan is never asked of this account (see PlanService).
     */
    public function hasLifetimeFreeAccess(): bool
    {
        return $this->lifetime_free_at !== null;
    }

    public function isSuperAdmin(): bool
    {
        if (! $this->is_super_admin) {
            return false;
        }

        // Defence in depth: the DB flag alone is not enough. Admin access is
        // also restricted to an explicit email allowlist (config/admin.php ←
        // SUPER_ADMIN_EMAILS), so a flag flipped on any other account grants
        // nothing. An empty allowlist (test env) falls back to the flag alone.
        $allow = config('admin.super_admin_emails', []);

        return $allow === []
            || in_array(strtolower((string) $this->email), $allow, true);
    }

    public function planPayments(): HasMany
    {
        return $this->hasMany(PlanPayment::class);
    }

    public function planReminders(): HasMany
    {
        return $this->hasMany(PlanReminder::class);
    }

    /** Leaves out team members: they work in someone else's business and have no subscription of their own. */
    public function scopeOwnAccounts(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where(fn ($q) => $q->has('companies')->orWhereDoesntHave('memberships'));
    }

    public function referralsMade(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_user_id');
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by_user_id');
    }

    /**
     * Return the user's unique referral code, generating one on first access.
     * Uses AI-<4 char alphanum> — short, shareable, ~1.6m combinations.
     *
     * The unique constraint on the column is the source of truth for
     * uniqueness; we catch the QueryException from a colliding insert and
     * retry rather than relying on a pre-flight SELECT (which is racy under
     * concurrent sign-ups).
     */
    public function ensureReferralCode(): string
    {
        if ($this->referral_code) {
            return $this->referral_code;
        }

        for ($i = 0; $i < 10; $i++) {
            $candidate = 'AI-' . strtoupper(\Illuminate\Support\Str::random(4));
            try {
                $this->forceFill(['referral_code' => $candidate])->save();
                return $candidate;
            } catch (\Illuminate\Database\QueryException $e) {
                // 23000 / 23505 = integrity constraint violation. Retry.
                if (! in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                    throw $e;
                }
                // Clear the local copy so the next save() inserts again.
                $this->referral_code = null;
            }
        }

        throw new \RuntimeException('Could not allocate a unique referral code after 10 attempts.');
    }

    /**
     * Sign this user out of every other browser: their rows in the database
     * session table go, except the one making the request (if given). Used
     * after a password reset or change, so a browser signed in with the old
     * password does not stay in.
     */
    public function endOtherBrowserSessions(?string $keepSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }
        \Illuminate\Support\Facades\DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $this->getKey())
            ->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))
            ->delete();
    }
}
