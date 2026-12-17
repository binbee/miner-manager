<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per pool_url change, written explicitly by MinerController::updatePool.
 */
#[Fillable(['user_id', 'miner_id', 'old_value', 'new_value', 'ip_address'])]
class PoolAuditLog extends Model
{
    /**
     * Audit rows are never updated, so the table has created_at only.
     */
    public const UPDATED_AT = null;

    /**
     * Get the user who made the change.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the miner whose pool URL changed.
     *
     * @return BelongsTo<Miner, $this>
     */
    public function miner(): BelongsTo
    {
        return $this->belongsTo(Miner::class);
    }
}
