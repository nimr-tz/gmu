{{--
    A donor-funding deadline reminder, from the owner's external grant pages design
    ("Email: deadline reminder"). Inline styles and hex colours are required in email
    (copied from the tokens); everything sits in tables for mail clients.
--}}
@php
    use App\Mail\DeadlineReminderMail;
    use App\Support\DonorLook;

    $band = $office ? '#6D1F5E' : '#2664EB';
    $tones = ['ok' => ['#EEF3FE', '#1D4FC4'], 'warn' => ['#FEF7E6', '#92400E'], 'danger' => ['#FEEEF1', '#BE123C']];
    $tone = fn ($item) => $item['type'] === 'ethics'
        ? ($item['days'] <= 30 ? 'danger' : 'warn')
        : ($item['days'] <= 7 ? 'danger' : ($item['days'] <= 14 ? 'warn' : 'ok'));
    $chip = fn ($item) => $item['type'] === 'ethics' ? 'Renew ' . ($item['days'] > 1 ? 'within ' . $item['days'] . ' days' : DeadlineReminderMail::dueIn($item)) : 'Due ' . DeadlineReminderMail::dueIn($item);
    $kind = ['report' => 'Report', 'compliance' => 'Deliverable', 'ethics' => 'Approval'];
    $longDate = fn ($date) => $date ? \Illuminate\Support\Carbon::parse($date)->format('l, j M Y') : '—';

    // What to do, in the words of the design, for the lead PI; GMU's copy says the PI has been reminded.
    $lead = function ($item) use ($office) {
        $when = DeadlineReminderMail::dueIn($item);
        // "Your final technical report", but keep a leading acronym ("DSMB report") as written.
        $label = preg_match('/^\p{Lu}\p{Ll}/u', $item['label']) ? lcfirst($item['label']) : $item['label'];
        $what = $label . ($item['award_ref'] ? ' for ' . $item['award_ref'] : '');
        if ($office) {
            return ucfirst($what) . ($item['pi'] ? ', led by ' . $item['pi'] . ',' : '') . ($item['type'] === 'ethics' ? ' expires ' : ' is due ') . $when . '. The lead PI has been reminded.';
        }
        return match (true) {
            $item['type'] === 'ethics' && $item['days'] > 30 => 'The ethics approval for your study expires ' . $when . '. Renewal can take several weeks, so please submit your renewal to ' . ($item['body'] ?: 'the ethics committee') . ' now and upload the new certificate when you have it.',
            $item['type'] === 'ethics' => 'The ethics approval for your study expires ' . $when . '. Study activities must stop if it lapses. Upload the renewed certificate, or tell GMU where the renewal stands.',
            $item['type'] === 'compliance' => 'The ' . $what . ' is due ' . $when . '. Please make sure it is done and recorded on the award by then.',
            $item['days'] > 14 => 'Your ' . $what . ' is due ' . $when . '. Starting now leaves time for the GMU quality check before it goes to the donor.',
            $item['days'] > 7 => 'Your ' . $what . ' is due ' . $when . '. Please upload your draft so GMU can review it before it goes to the donor.',
            default => 'Your ' . $what . ' is due ' . $when . ' and GMU has not received a draft yet. Upload it now, or tell GMU if you need more time.',
        };
    };
    $button = fn ($item) => $office ? ($item['type'] === 'report' ? 'Open the report' : 'Open the award') : match (true) {
        $item['type'] === 'ethics' => 'Record the renewal',
        $item['type'] === 'compliance' => 'Open the award',
        $item['days'] > 14 => 'Start the report',
        default => 'Upload the draft report',
    };

    $single = count($reminders) === 1 ? $reminders[0] : null;
    $headline = $single
        ? $single['label'] . ($single['type'] === 'ethics' ? ' expires ' : ' due ') . DeadlineReminderMail::dueIn($single)
        : count($reminders) . ' grant deadlines in the next ' . $daysWindow . ' days';
    $refs = collect($reminders)->pluck('award_ref')->filter()->unique()->implode(', ');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $headline }}</title>
</head>
<body style="margin:0;padding:0;background:#F4F4F5;font-family:Arial,Helvetica,sans-serif;color:#18181B;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F4F5;padding:32px 12px;">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;">
      <tr><td style="padding:0 4px 16px;">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
          <td style="vertical-align:middle;"><img src="{{ asset('images/nimr-logo.png') }}" width="30" height="30" alt="NIMR" style="display:block;border-radius:999px;background:#FFFFFF;"></td>
          <td style="vertical-align:middle;padding-left:10px;font-size:14px;font-weight:bold;color:#18181B;">NIMR Grants</td>
        </tr></table>
      </td></tr>
      <tr><td>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFFFFF;border:1px solid #E6E6E9;border-radius:12px;border-collapse:separate;">
          <tr><td style="height:3px;line-height:3px;font-size:0;background:{{ $band }};border-radius:12px 12px 0 0;">&nbsp;</td></tr>
          <tr><td style="padding:28px 32px;">
            @if($single)
              @php [$chipBg, $chipInk] = $tones[$tone($single)]; @endphp
              <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:{{ $chipBg }};color:{{ $chipInk }};border-radius:6px;padding:3px 8px;font-size:12px;font-weight:bold;white-space:nowrap;">{{ $chip($single) }}</td></tr></table>
            @endif
            <h1 style="margin:18px 0 0;font-size:21px;line-height:28px;font-weight:bold;color:#18181B;">{{ $headline }}</h1>
            <p style="margin:18px 0 0;font-size:14px;line-height:22px;color:#3F3F46;">Dear {{ $recipientName }},</p>
            <p style="margin:12px 0 0;font-size:14px;line-height:22px;color:#3F3F46;">
              @if($single)
                {{ $lead($single) }}
              @elseif($office)
                These deadlines fall in the next {{ $daysWindow }} days. The lead PIs have been reminded.
              @else
                These deadlines fall in the next {{ $daysWindow }} days. Each needs to be with GMU in time for its check before it goes to the donor.
              @endif
            </p>

            @foreach($reminders as $item)
              @php [$chipBg, $chipInk] = $tones[$tone($item)]; @endphp
              <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;border:1px solid #E6E6E9;border-radius:10px;border-collapse:separate;">
                @if(! $single)
                  <tr><td colspan="2" style="padding:12px 16px 0;">
                    <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:{{ $chipBg }};color:{{ $chipInk }};border-radius:6px;padding:3px 8px;font-size:12px;font-weight:bold;white-space:nowrap;">{{ $chip($item) }}</td></tr></table>
                  </td></tr>
                @endif
                @foreach(array_filter([
                    [$kind[$item['type']], $item['label'] . ($item['type'] === 'report' && $item['detail'] ? ', ' . $item['detail'] : '')],
                    $item['award_ref'] ? ['Award', $item['award_ref'] . ' · ' . $item['award_title']] : null,
                    $item['donor'] ? ['Donor', $item['donor']] : null,
                    $office && $item['pi'] ? ['Lead PI', $item['pi']] : null,
                    [$item['type'] === 'ethics' ? 'Expires' : 'Due', $longDate($item['due'])],
                ]) as [$k, $v])
                  <tr>
                    <td style="padding:{{ $loop->first ? '14px' : '5px' }} 16px {{ $loop->last ? '14px' : '5px' }};font-size:13px;color:#67676F;vertical-align:top;white-space:nowrap;">{{ $k }}</td>
                    <td align="right" style="padding:{{ $loop->first ? '14px' : '5px' }} 16px {{ $loop->last ? '14px' : '5px' }};font-size:14px;font-weight:bold;color:#18181B;">{{ $v }}</td>
                  </tr>
                @endforeach
                @if(! $single)
                  <tr><td colspan="2" style="padding:0 16px 14px;"><a href="{{ $item['url'] }}" style="font-size:13.5px;font-weight:bold;color:#1D4FC4;text-decoration:none;">{{ $button($item) }} &rarr;</a></td></tr>
                @endif
              </table>
            @endforeach

            @if($single)
              <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:20px;"><tr><td style="background:{{ $band }};border-radius:8px;"><a href="{{ $single['url'] }}" style="display:inline-block;padding:11px 18px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;">{{ $button($single) }}</a></td></tr></table>
            @endif
            @unless($office)
              <p style="margin:18px 0 0;font-size:13px;line-height:20px;color:#67676F;">Questions about this reminder go to the Grants Management Unit at <a href="mailto:{{ config('gmu.contact_email') }}" style="color:#1D4FC4;">{{ config('gmu.contact_email') }}</a>.</p>
            @endunless
          </td></tr>
        </table>
      </td></tr>
      <tr><td style="padding:16px 4px 0;font-size:12.5px;line-height:18px;color:#67676F;">
        {{ $office ? 'You get this email as a member of GMU.' : 'You get this email because you lead ' . ($refs ?: 'this award') . '.' }}
        Reminders go out 30, 14 and 7 days before a report or deliverable is due, and 60 and 30 days before an ethics approval expires.@unless($office) The same reminder is in your notifications in the portal.@endunless
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
