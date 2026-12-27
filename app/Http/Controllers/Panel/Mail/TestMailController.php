<?php

namespace App\Http\Controllers\Panel\Mail;

use App\Http\Controllers\Concerns\SendsTestMail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Mail\TestMailRequest;
use App\Mail\TestMail;
use Illuminate\Http\RedirectResponse;

/** The button under the mail settings. */
class TestMailController extends Controller
{
    use SendsTestMail;

    public function __invoke(TestMailRequest $request): RedirectResponse
    {
        return $this->sendTestMail($request->validated('email'), new TestMail);
    }
}
