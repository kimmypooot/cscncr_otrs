<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLandingSectionRequest;
use App\Support\LandingContent;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The words and photos of the landing page. HRD only. */
class LandingContentController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('landing-page/Edit', [
            'content' => LandingContent::current(),
            'changed' => LandingContent::changed(),
        ]);
    }

    public function update(UpdateLandingSectionRequest $request, string $section): RedirectResponse
    {
        LandingContent::save($section, $request->content(), $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved. The landing page shows it now.']);

        return back();
    }

    public function restore(string $section): RedirectResponse
    {
        LandingContent::restore($section);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'The original is back.']);

        return back();
    }
}
