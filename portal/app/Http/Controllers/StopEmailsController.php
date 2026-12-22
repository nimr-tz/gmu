<?php

namespace App\Http\Controllers;

use App\Models\EmailContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * "Stop these emails", at the foot of every message from the email manager. The link is signed, so
 * it needs no sign-in. Opening it changes nothing (mail scanners open links): the button does.
 */
class StopEmailsController extends Controller
{
    public function show(EmailContact $contact)
    {
        return view('emails-stop', ['contact' => $contact, 'action' => URL::signedRoute('emails.stop.store', $contact, absolute: false)]);
    }

    public function store(Request $request, EmailContact $contact)
    {
        $contact->update(['opted_out_at' => $request->boolean('again') ? null : ($contact->opted_out_at ?? now())]);

        return redirect(URL::signedRoute('emails.stop', $contact, absolute: false));
    }
}
