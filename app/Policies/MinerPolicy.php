<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;

class MinerPolicy
{
    /**
     * Determine whether the user can view the miner.
     */
    public function view(User $user, Miner $miner): bool
    {
        return $this->owns($user, $miner);
    }

    /**
     * Determine whether the user can update the miner.
     */
    public function update(User $user, Miner $miner): bool
    {
        return $this->owns($user, $miner);
    }

    /**
     * Determine whether the user can delete the miner.
     */
    public function delete(User $user, Miner $miner): bool
    {
        return $this->owns($user, $miner);
    }

    /**
     * Determine whether the user owns the miner.
     */
    private function owns(User $user, Miner $miner): bool
    {
        return $miner->user()->is($user);
    }
}
