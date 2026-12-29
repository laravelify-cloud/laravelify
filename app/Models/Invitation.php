<?php

namespace App\Models;

use App\Support\AccessRules;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A registration link that makes one account with the access chosen for it. The link is found by
 * the hash of its token; the token itself is kept encrypted, so the link can be copied again.
 */
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /** Days a link can work. */
    public const DAYS = [1, 7, 30];

    protected $fillable = [
        'label',
        'email',
        'role',
        'access',
        'token_hash',
        'token',
        'created_by',
        'user_id',
        'expires_at',
        'used_at',
    ];

    protected $hidden = ['token', 'token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access' => 'array',
            'token' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function issue(User $creator, string $label, ?string $email, string $role, AccessRules $rules, int $days): self
    {
        $token = Str::random(48);

        return self::query()->create([
            'label' => $label,
            'email' => $email,
            'role' => $role,
            'access' => $role === User::MEMBER ? $rules->toArray() : null,
            'token_hash' => hash('sha256', $token),
            'token' => $token,
            'created_by' => $creator->id,
            'expires_at' => now()->addDays($days),
        ]);
    }

    /**
     * @param  Builder<Invitation>  $query
     * @return Builder<Invitation>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('used_at')->where('expires_at', '>', now());
    }

    /** The invitation of a link that still works. */
    public static function findOpen(string $token): ?self
    {
        return strlen($token) === 48 ? self::query()->open()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function url(): string
    {
        return route('invite', $this->token);
    }
}
