<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinerRequest;
use App\Http\Requests\UpdatePoolRequest;
use App\Models\Miner;
use App\Models\PoolAuditLog;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MinerController extends Controller
{
    use AuthorizesRequests;

    /**
     * List the logged-in user's miners.
     */
    public function index(Request $request): View
    {
        $miners = $request->user()->miners()->latest()->get();

        return view('miners.index', ['miners' => $miners]);
    }

    /**
     * Show the form for adding a miner.
     */
    public function create(): View
    {
        return view('miners.create');
    }

    /**
     * Store a new miner owned by the logged-in user.
     */
    public function store(StoreMinerRequest $request): RedirectResponse
    {
        $request->user()->miners()->create($request->validated());

        return redirect()->route('miners.index')->with('status', 'miner-created');
    }

    /**
     * Show the form for changing a miner's pool URL.
     */
    public function editPool(Miner $miner): View
    {
        $this->authorize('update', $miner);

        return view('miners.edit-pool', ['miner' => $miner]);
    }

    /**
     * Change only the pool URL of a miner the logged-in user owns, and audit the change.
     *
     * The row is re-read with a lock inside the transaction, so the logged old value is
     * accurate even if another request changes the same miner at the same time.
     */
    public function updatePool(UpdatePoolRequest $request, Miner $miner): RedirectResponse
    {
        $this->authorize('update', $miner);

        DB::transaction(function () use ($request, $miner): void {
            $lockedMiner = Miner::query()->whereKey($miner->getKey())->lockForUpdate()->firstOrFail();

            $lockedMiner->fill($request->validated());

            if (! $lockedMiner->isDirty('pool_url')) {
                return;
            }

            $oldPoolUrl = $lockedMiner->getOriginal('pool_url');

            $lockedMiner->save();

            PoolAuditLog::create([
                'user_id' => $request->user()->getKey(),
                'miner_id' => $lockedMiner->getKey(),
                'old_value' => $oldPoolUrl,
                'new_value' => $lockedMiner->pool_url,
                'ip_address' => $request->ip(),
            ]);
        });

        return redirect()->route('miners.index')->with('status', 'pool-updated');
    }
}
