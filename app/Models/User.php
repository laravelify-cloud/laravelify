<?php

namespace App\Models;

use App\Support\AccessRules;
use App\Support\FolderLimit;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * "role" and "access" are left out of the fillable fields on purpose: only setup, a used
 * invitation, and Users and access set them.
 */
#[Fillable(['name', 'email', 'password', 'two_factor_secret', 'two_factor_confirmed_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Made the panel. Cannot be removed or limited. */
    public const OWNER = 'owner';

    /** Full permission, given by the owner. */
    public const ADMIN = 'admin';

    /** Sees and changes only what its access rules give. */
    public const MEMBER = 'member';

    /** The rules of the saved access, read once for each value it has. */
    private ?AccessRules $rules = null;

    private ?string $rulesOf = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access' => 'array',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return HasOne<TelegramChat, $this>
     */
    public function telegramChat(): HasOne
    {
        return $this->hasOne(TelegramChat::class);
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    public function isOwner(): bool
    {
        return $this->role === self::OWNER;
    }

    public function hasFullAccess(): bool
    {
        return in_array($this->role, [self::OWNER, self::ADMIN], true);
    }

    public function accessRules(): AccessRules
    {
        $saved = (string) ($this->attributes['access'] ?? '');

        if ($this->rules === null || $this->rulesOf !== $saved) {
            $this->rules = AccessRules::from($this->access);
            $this->rulesOf = $saved;
        }

        return $this->rules;
    }

    /** Changes whenever the role or the rules do, so an open page knows it shows an older access. */
    public function accessVersion(): string
    {
        return substr(sha1($this->role.'|'.($this->attributes['access'] ?? '')), 0, 16);
    }

    /**
     * Give a role and its rules. Full access needs no rules.
     */
    public function grant(string $role, AccessRules $rules): void
    {
        $this->forceFill(['role' => $role, 'access' => $role === self::MEMBER ? $rules->toArray() : null])->save();
    }

    /** Whether the website is shown to this account, or one section of it. */
    public function canSee(Website $website, ?string $section = null): bool
    {
        return $this->hasFullAccess() || $this->accessRules()->allows($website, $section);
    }

    /** Whether this account may change something in a section of the website. */
    public function canChange(Website $website, string $section): bool
    {
        return $this->hasFullAccess() || $this->accessRules()->allows($website, $section, true);
    }

    /** The folders of the website this account may open in its files. */
    public function foldersOf(Website $website): FolderLimit
    {
        return new FolderLimit($this->hasFullAccess() ? null : $this->accessRules()->foldersOf($website));
    }

    public function canSeeServer(): bool
    {
        return $this->hasFullAccess() || $this->accessRules()->server;
    }
}
