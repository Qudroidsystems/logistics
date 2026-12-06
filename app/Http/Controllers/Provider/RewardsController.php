<?php

namespace App\Http\Controllers\Provider;

use App\Modules\Drivers\RewardsService;
use App\Support\Money;
use Illuminate\Http\Request;
use RuntimeException;

/** The provider's driver rewards: quests and busy-hour bonuses, paid from the company wallet, and the weekly leaderboard. */
class RewardsController extends WorkspaceController
{
    private const ROLES = ['owner', 'admin', 'driver_manager'];

    public function index(Request $request, RewardsService $rewards)
    {
        [$op, $role] = $this->ctx($request);
        abort_unless(in_array($role, self::ROLES, true), 403, 'Your role does not include driver rewards.');

        return $this->view('provider.rewards', $request, ['rows' => $rewards->list($op->id), 'leaders' => $rewards->leaderboard($op->id), 'types' => RewardsService::TYPES, 'pagetitle' => 'Driver rewards']);
    }

    public function store(Request $request, RewardsService $rewards)
    {
        [$op, $role] = $this->ctx($request);
        abort_unless(in_array($role, self::ROLES, true), 403);
        $d = $request->validate([
            'type' => 'required|in:quest,peak_hour', 'name' => 'required|string|max:120', 'reward' => 'required|string|max:12', 'budget' => 'nullable|string|max:14',
            'valid_from' => 'required|date', 'valid_to' => 'required|date', 'target' => 'nullable|integer|min:1|max:10000',
            'hours' => 'nullable|array', 'hours.*' => 'integer|between:0,23', 'days' => 'nullable|array', 'days.*' => 'integer|between:1,7',
        ]);
        try {
            $rewards->create($op->id, ['reward' => (int) (Money::toMinor($d['reward']) ?? 0), 'budget' => ! empty($d['budget']) ? Money::toMinor($d['budget']) : null] + $d);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Reward started. Drivers see it in their app; bonuses are paid from your wallet as they are earned.');
    }

    public function end(Request $request, int $campaign, RewardsService $rewards)
    {
        [$op, $role] = $this->ctx($request);
        abort_unless(in_array($role, self::ROLES, true), 403);
        $rewards->end($op->id, $campaign);

        return back()->with('success', 'Reward ended. Bonuses already earned stay paid.');
    }
}
