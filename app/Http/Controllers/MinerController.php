<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMinerRequest;
use App\Http\Requests\UpdatePoolRequest;
use App\Models\Miner;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
     * Change only the pool URL of a miner the logged-in user owns.
     */
    public function updatePool(UpdatePoolRequest $request, Miner $miner): RedirectResponse
    {
        $this->authorize('update', $miner);

        $miner->update($request->validated());

        return redirect()->route('miners.index')->with('status', 'pool-updated');
    }
}
