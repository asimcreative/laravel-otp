<?php

declare(strict_types=1);

namespace AsimCreative\Otp\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $identifier
 * @property string $purpose
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property Carbon|null $locked_until
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class OtpCode extends Model
{
    /**
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * Never leak the hash through toArray()/toJson().
     *
     * @var list<string>
     */
    protected $hidden = ['code_hash'];

    public function getTable(): string
    {
        return (string) config('otp.table', 'otp_codes');
    }

    public function getConnectionName(): ?string
    {
        return config('otp.connection') ?? parent::getConnectionName();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'locked_until' => 'datetime',
        ];
    }

    /**
     * @param  Builder<OtpCode>  $query
     * @return Builder<OtpCode>
     */
    public function scopeFor(Builder $query, string $identifier, string $purpose): Builder
    {
        return $query->where('identifier', $identifier)->where('purpose', $purpose);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->lte(Carbon::now());
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->gt(Carbon::now());
    }
}
