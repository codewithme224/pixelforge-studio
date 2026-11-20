<?php

namespace App\Http\Controllers;

use App\Billing\Ledger;
use App\Support\Nano;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** "Buy credits": a pretend purchase that adds credit to the balance. No payment is taken. */
class CreditController extends Controller
{
    public const PACKS = [5, 10, 25];

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $dollars = (int) $request->validate(['dollars' => ['required', 'integer', Rule::in(self::PACKS)]])['dollars'];
        $ledger->add($request->user(), Nano::dollars($dollars), 'purchase', "Bought \${$dollars} of credit (demo, no payment)");

        Inertia::flash('toast', ['type' => 'success', 'message' => "Added \${$dollars} of credit."]);

        return back();
    }
}
