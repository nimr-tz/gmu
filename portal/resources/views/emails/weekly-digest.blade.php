{{--
    GMU's Monday digest, from the owner's external grant pages design ("Email: weekly digest").
    It goes to GMU, so its band is the Coordinator's plum. Inline styles and hex colours are required in email
    (copied from the tokens); everything sits in tables for mail clients.
--}}
@php
    use App\Support\DonorLook;

    $tiles = [
        ['Waiting on GMU', $waiting, '#F7F7F8'],
        ['Due in 14 days', count($upcoming), '#F7F7F8'],
        ['Overdue', count($overdue), count($overdue) ? '#FEEEF1' : '#F7F7F8'],
    ];
    $sections = [
        ['Overdue', collect($overdue)->map(fn ($r) => [$r['label'] . ($r['ref'] ? ' · ' . $r['ref'] : ''), 'since ' . DonorLook::date($r['since'])])],
        ['Due in the next 14 days', collect($upcoming)->map(fn ($r) => [$r['label'] . ($r['ref'] ? ' · ' . $r['ref'] : ''), $r['due']->format('j M')])],
        ['New interest in funding calls', collect($interest)->map(fn ($r) => [$r['title'], '+' . $r['week'] . ' this week, ' . $r['all'] . ' in all'])],
        ['Awards that need attention', collect($attention)->map(fn ($r) => [$r['title'] . ' · ' . $r['state'], $r['note']])],
        ['New calls this week', collect($thisWeek['new_calls'] ?? [])->map(fn ($r) => [$r['title'], $r['note']])],
        ['Proposals sent to donors this week', collect($thisWeek['submissions'] ?? [])->map(fn ($r) => [$r['title'], $r['note']])],
        ['New awards this week', collect($thisWeek['new_awards'] ?? [])->map(fn ($r) => [$r['title'], $r['note']])],
    ];
    // The first two always show, so "nothing" is said plainly; the rest only when they have something.
    $empty = ['Overdue' => 'Nothing is overdue.', 'Due in the next 14 days' => 'Nothing falls due in the next 14 days.'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>GMU weekly digest</title>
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
          <tr><td style="height:3px;line-height:3px;font-size:0;background:#6D1F5E;border-radius:12px 12px 0 0;">&nbsp;</td></tr>
          <tr><td style="padding:28px 32px;">
            <div style="font-size:13px;color:#67676F;">{{ now()->format('l, j M Y') }}</div>
            <h1 style="margin:4px 0 0;font-size:21px;line-height:28px;font-weight:bold;color:#18181B;">GMU weekly digest</h1>
            <p style="margin:4px 0 0;font-size:14px;line-height:22px;color:#3F3F46;">Dear {{ $recipientName }}, here is what needs the Grants Management Unit this week, across the internal grant and donor funding.</p>

            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:22px;border-collapse:separate;border-spacing:0;">
              <tr>
                @foreach($tiles as [$label, $value, $bg])
                  <td width="33%" style="padding:{{ $loop->first ? '0 5px 0 0' : ($loop->last ? '0 0 0 5px' : '0 5px') }};">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $bg }};border-radius:10px;border-collapse:separate;">
                      <tr><td style="padding:12px;">
                        <div style="font-size:12.5px;color:#67676F;">{{ $label }}</div>
                        <div style="font-size:20px;line-height:28px;font-weight:bold;color:#18181B;">{{ $value }}</div>
                      </td></tr>
                    </table>
                  </td>
                @endforeach
              </tr>
            </table>

            @foreach($sections as [$title, $rows])
              @if($rows->isNotEmpty() || isset($empty[$title]))
                <h2 style="margin:22px 0 4px;font-size:15px;line-height:22px;font-weight:bold;color:#18181B;">{{ $title }}</h2>
                @if($rows->isEmpty())
                  <p style="margin:0;padding:9px 0;font-size:14px;color:#67676F;border-bottom:1px solid #F0F0F2;">{{ $empty[$title] }}</p>
                @else
                  <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                    @foreach($rows->take(8) as [$text, $note])
                      <tr>
                        <td style="padding:9px 12px 9px 0;font-size:14px;line-height:20px;color:#18181B;border-bottom:1px solid #F0F0F2;">{{ $text }}</td>
                        <td align="right" style="padding:9px 0;font-size:13px;line-height:20px;color:#67676F;white-space:nowrap;border-bottom:1px solid #F0F0F2;vertical-align:top;">{{ $note }}</td>
                      </tr>
                    @endforeach
                    @if($rows->count() > 8)
                      <tr><td colspan="2" style="padding:9px 0;font-size:13px;color:#67676F;">and {{ $rows->count() - 8 }} more on the dashboard</td></tr>
                    @endif
                  </table>
                @endif
              @endif
            @endforeach

            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:24px;"><tr><td style="background:#6D1F5E;border-radius:8px;"><a href="{{ route('dashboard') }}" style="display:inline-block;padding:11px 18px;font-size:14px;font-weight:bold;color:#FFFFFF;text-decoration:none;">Open the GMU dashboard</a></td></tr></table>
          </td></tr>
        </table>
      </td></tr>
      <tr><td style="padding:16px 4px 0;font-size:12.5px;line-height:18px;color:#67676F;">Sent every Monday at 08:00 East Africa Time to GMU coordinators and planning officers.</td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
