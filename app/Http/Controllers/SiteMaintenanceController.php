<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMaintenanceRequest;
use App\Services\AuditLog;
use App\Services\MaintenanceMode;
use App\Support\CourierSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** The maintenance switch. Port of admin/hrd/maintenance.php; closes BOTH applications. */
class SiteMaintenanceController extends Controller
{
    public function edit(): Response
    {
        $settings = MaintenanceMode::settings();

        return Inertia::render('site-maintenance/Edit', [
            'courier'  => CourierSettings::enabled(),
            'settings' => [
                'enabled'   => $settings['enabled'],
                'title'     => $settings['title'],
                'message'   => $settings['message'],
                'eta'       => $settings['eta'],
                'updatedBy' => $settings['updated_by'],
                'updatedAt' => $settings['updated_at']
                    ? Carbon::parse($settings['updated_at'])->timezone('Asia/Manila')->format('j F Y, g:i A')
                    : null,
            ],
        ]);
    }

    public function courier(Request $request): RedirectResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];
        CourierSettings::setEnabled($enabled, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled ? 'Courier delivery is on.' : 'Courier delivery is off.']);

        return back();
    }

    public function update(UpdateMaintenanceRequest $request): RedirectResponse
    {
        $snapshot = fn (): array => [
            'enabled' => (int) MaintenanceMode::isEnabled(),
            'title'   => MaintenanceMode::settings()['title'],
            'message' => MaintenanceMode::settings()['message'],
            'eta'     => MaintenanceMode::settings()['eta'],
        ];
        $before = $snapshot();

        MaintenanceMode::save(
            $request->boolean('enabled'),
            (string) $request->validated('title'),
            (string) $request->validated('message'),
            (string) $request->validated('eta'),
            (string) $request->user()->username,
        );

        $after = $snapshot();

        AuditLog::recordChange(
            match ($after['enabled'] <=> $before['enabled']) {
                1       => 'MAINTENANCE_ENABLED',
                -1      => 'MAINTENANCE_DISABLED',
                default => 'MAINTENANCE_UPDATED',
            },
            'system_setting',
            'maintenance_mode',
            $before,
            $after,
        );

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => $after['enabled'] ? 'Saved. The public site is closed.' : 'Saved. The public site is open.',
        ]);

        return back();
    }
}
