{{--
    A message GMU wrote in the email manager: the shell of emails/seed-grant-notice with GMU's own
    words, one paragraph at a time. Inline styles and hex colours are required in email (copied
    from the tokens). `$office`, not `$message`, which Laravel keeps for itself in a mail view.
--}}
@php $host = parse_url(config('app.url'), PHP_URL_HOST) ?: config('app.url'); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $office->subject }}</title>
</head>
<body style="margin:0;padding:0;background:#E4E4E7;font-family:Arial,Helvetica,sans-serif;color:#18181B;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#E4E4E7;padding:24px 12px;">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#F4F4F5;border-collapse:separate;border-radius:14px;">
      <tr><td style="padding:20px 24px 16px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
          <td width="40" style="vertical-align:middle;"><img src="{{ asset('images/nimr-logo.png') }}" width="36" height="36" alt="NIMR" style="display:block;border-radius:999px;background:#FFFFFF;"></td>
          <td style="vertical-align:middle;padding-left:10px;font-size:14px;font-weight:bold;color:#18181B;">NIMR Grants<div style="font-size:12px;font-weight:normal;color:#67676F;">National Institute for Medical Research</div></td>
        </tr></table>
      </td></tr>
      <tr><td style="padding:0 8px 8px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFFFFF;border:1px solid #E6E6E9;border-radius:12px;border-collapse:separate;">
          <tr><td style="background:#1D4FC4;padding:24px 28px 26px;border-radius:12px 12px 0 0;color:#FFFFFF;">
            <div style="font-size:12.5px;color:#BCD0FB;">From the Grants Management Unit</div>
            <div style="margin-top:8px;font-size:24px;line-height:1.25;font-weight:bold;">{{ $office->subject ?: 'No subject yet' }}</div>
          </td></tr>
          <tr><td style="padding:28px 28px 12px;">
            <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#18181B;">{{ $office->greetingFor($recipientName) }}</p>
            @foreach($office->blocks() as [$kind, $lines])
              @if($kind === 'ul')
                <ul style="margin:0 0 16px;padding:0 0 0 22px;font-size:15px;line-height:1.65;color:#3F3F46;">@foreach($lines as $line)<li style="margin:0 0 6px;">{!! \App\Models\EmailMessage::html($line) !!}</li>@endforeach</ul>
              @else
                <p style="margin:0 0 16px;font-size:15px;line-height:1.65;color:#3F3F46;">{!! collect($lines)->map(fn ($l) => \App\Models\EmailMessage::html($l))->implode('<br>') !!}</p>
              @endif
            @endforeach
          </td></tr>
          @if($office->button_label && $office->button_url)
          <tr><td style="padding:4px 28px 30px;">
            <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:#1D4FC4;border-radius:9px;"><a href="{{ $office->button_url }}" style="display:inline-block;padding:13px 22px;font-size:15px;font-weight:bold;color:#FFFFFF;text-decoration:none;">{{ $office->button_label }} &rarr;</a></td></tr></table>
          </td></tr>
          @endif
        </table>
      </td></tr>
      <tr><td style="padding:14px 28px 22px;font-size:12px;line-height:1.6;color:#67676F;">You are receiving this because GMU has your address in its address book.@if($inPortal) The same message is in your notifications at <a href="{{ config('app.url') }}" style="color:#1D4FC4;">{{ $host }}</a>.@endif <a href="{{ $stopUrl }}" style="color:#67676F;">Stop these emails</a>.<br>Grants Management Unit, National Institute for Medical Research, Dar es Salaam.</td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
