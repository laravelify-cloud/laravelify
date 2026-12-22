<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An IP the panel blocked on a website by itself, or one a person unblocked (never blocked by
 * itself again). The list nginx uses is the website's blocked_ips.
 */
class IpBlock extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'website_id',
        'ip',
        'country',
        'requests',
        'threats',
        'blocked_at',
        'released_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requests' => 'integer',
            'blocked_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Website, $this>
     */
    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
