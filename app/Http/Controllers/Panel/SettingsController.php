<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Mailing;
use App\Models\User;
use App\Services\MailSettings;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        return view('panel.settings.index', [
            'users' => User::query()->orderBy('username')->get(),
            'mail' => MailSettings::summary(),
            'schedulerRun' => Mailing::lastSchedulerRun(),
        ]);
    }
}
