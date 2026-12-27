<?php

namespace App\Http\Controllers\Panel\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\System\SettingsRequest;
use App\Models\User;
use App\Services\Mail\MailSettings;
use App\Services\Mail\SchedulerHeartbeat;
use App\Services\Settings\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SettingsController extends Controller
{
    /** Users and how mail is sent. */
    public function index(): View
    {
        return view('panel.system.settings.index', [
            'users' => User::query()->orderBy('username')->get(),
            'mail' => MailSettings::summary(),
            'schedulerRun' => SchedulerHeartbeat::lastRun(),
        ]);
    }

    /** What an organiser may change: names, addresses and links. */
    public function general(SiteSettings $settings): View
    {
        $values = [];

        foreach (array_keys($settings->defaults()) as $key) {
            $values[$key] = $settings->get($key);
        }

        return view('panel.system.settings.general', [
            'values' => $values,
            'senderAddress' => (string) config('mail.from.address'),
            'secrets' => MailSettings::secrets(),
        ]);
    }

    public function update(SettingsRequest $request, SiteSettings $settings): RedirectResponse
    {
        $settings->save($request->settings());

        return to_route('panel.settings.general')->with('success', 'Instellingen opgeslagen.');
    }
}
