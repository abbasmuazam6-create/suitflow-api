<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListBusinessesRequest;
use App\Http\Requests\Api\V1\StoreBusinessRequest;
use App\Http\Requests\Api\V1\UpdateBusinessRequest;
use App\Models\Business;
use App\Services\BusinessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Businesses in the platform dashboard. The form rules are the same ones the
 * JSON API uses, so the dashboard and the API can never disagree.
 */
class BusinessController extends Controller
{
    public function __construct(private readonly BusinessService $businesses) {}

    public function index(ListBusinessesRequest $request): View
    {
        $businesses = $this->businesses
            ->paginate(
                $request->validated('status'),
                $request->validated('q'),
                (int) ($request->validated('per_page') ?: 25),
            )
            ->withQueryString();

        return view('platform.businesses.index', ['businesses' => $businesses]);
    }

    public function create(): View
    {
        return view('platform.businesses.create');
    }

    public function store(StoreBusinessRequest $request): RedirectResponse
    {
        $this->businesses->create(
            $request->safe()->only(['name', 'phone', 'address', 'manufacturing_enabled', 'features']),
            $request->validated('admin'),
        );

        return redirect()
            ->route('platform.businesses.index')
            ->with('status', 'Business added. Its first admin can sign in now.');
    }

    public function edit(Business $business): View
    {
        return view('platform.businesses.edit', ['business' => $business->loadCount('users')]);
    }

    public function update(UpdateBusinessRequest $request, Business $business): RedirectResponse
    {
        $this->businesses->update($business, $request->validated());

        return redirect()
            ->route('platform.businesses.edit', $business)
            ->with('status', 'Changes saved.');
    }

    public function suspend(Business $business): RedirectResponse
    {
        $this->businesses->suspend($business);

        return redirect()
            ->route('platform.businesses.edit', $business)
            ->with('status', 'Business suspended. Its users can no longer sign in.');
    }

    public function activate(Business $business): RedirectResponse
    {
        $this->businesses->activate($business);

        return redirect()
            ->route('platform.businesses.edit', $business)
            ->with('status', 'Business activated.');
    }
}
