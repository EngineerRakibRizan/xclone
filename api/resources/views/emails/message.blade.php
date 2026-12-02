<!doctype html>
<html lang="en">
<body style="margin:0;padding:32px 16px;background:#f4f5f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#141a26;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;">
    <tr><td style="padding:28px 32px 0;font-size:15px;font-weight:700;">{{ $brand }}</td></tr>
    <tr><td style="padding:20px 32px 0;font-size:22px;line-height:1.3;font-weight:800;">{{ $heading }}</td></tr>
    @foreach ($lines as $line)
      <tr><td style="padding:14px 32px 0;font-size:16px;line-height:1.55;color:#3a4252;">{{ $line }}</td></tr>
    @endforeach
    @if ($actionUrl)
      <tr><td style="padding:24px 32px 0;">
        <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 22px;border-radius:999px;background:#111a2b;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;">{{ $actionLabel }}</a>
      </td></tr>
      <tr><td style="padding:16px 32px 0;font-size:13px;line-height:1.5;color:#6b7383;word-break:break-all;">If the button does not work, open this link: {{ $actionUrl }}</td></tr>
    @endif
    <tr><td style="padding:28px 32px 28px;font-size:13px;color:#6b7383;">Sent by {{ $brand }}.</td></tr>
  </table>
</body>
</html>
