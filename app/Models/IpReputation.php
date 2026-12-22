<?php

namespace App\Models;

use App\Services\AbuseIpdb;
use Illuminate\Database\Eloquent\Model;

/**
 * What AbuseIPDB said about an IP when it was last checked.
 */
class IpReputation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'ip',
        'score',
        'reports',
        'isp',
        'checked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'reports' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    public function isAbusive(): bool
    {
        return $this->score >= AbuseIpdb::BLOCK_SCORE;
    }
}
