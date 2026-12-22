<?php

return [

    /*
    |--------------------------------------------------------------------------
    | External grants modules
    |--------------------------------------------------------------------------
    |
    | Funding calls, proposals, awards, reports, documents, donors, the library,
    | researcher profiles, analytics and the AI hub. NIMR has not taken these
    | up, so they are hidden by default: their menu items disappear and their
    | routes answer 404. Nothing is deleted; set GMU_EXTERNAL_GRANTS=true to
    | bring them back.
    |
    */

    'external_grants' => (bool) env('GMU_EXTERNAL_GRANTS', false),

    // The call finder: a search run outside the portal hands over the calls it found, and GMU checks them on its dashboard.
    // It has its own switch, so it can run while the donor pages above stay hidden.
    'call_finder' => (bool) env('GMU_CALL_FINDER', false),
    // The key the daily search hands its calls over with (32 characters or more); empty keeps that link shut.
    'finder_key'  => env('GMU_FINDER_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Staff profile lists (first sign-in form)
    |--------------------------------------------------------------------------
    |
    | GMU should confirm both lists against the establishment.
    |
    */

    // The System administrator account the setup creates (RolesAndAdminSeeder).
    'admin_email' => env('GMU_ADMIN_EMAIL', 'admin@nimr.or.tz'),

    // Where people write to GMU, shown on the "Something went wrong" page.
    'contact_email' => env('GMU_CONTACT_EMAIL', 'grantsunit@nimr.or.tz'),

    // How many of the email manager's copies go out each minute. Keep it under the mail server's own limit.
    'emails_per_minute' => (int) env('GMU_EMAILS_PER_MINUTE', 30),

    'designations' => [
        'Research Assistant',
        'Research Scientist II',
        'Research Scientist I',
        'Senior Research Scientist',
        'Principal Research Scientist',
        'Chief Research Scientist',
        'Laboratory Scientist',
        'Health Laboratory Officer',
        'Other',
    ],

    'centres' => [
        'Headquarters',
        'Amani Centre',
        'Dodoma Centre',
        'Mabibo Centre',
        'Mbeya Medical Research Centre',
        'Muhimbili Centre',
        'Mwanza Centre',
        'Ngongongare Centre',
        'Tabora Centre',
        'Tanga Centre',
        'Tukuyu Centre',
    ],

];
