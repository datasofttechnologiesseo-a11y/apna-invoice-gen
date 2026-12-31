<!DOCTYPE html>
<html lang="en-IN">
<head><meta charset="utf-8"><title>{{ $heading }}</title></head>
<body style="margin: 0; padding: 0; background: #f4f4f5; font-family: Helvetica, Arial, sans-serif; color: #111;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f4f4f5; padding: 24px 12px;">
    <tr>
        <td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 600px; background: #fff; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05);">
                <tr>
                    <td style="padding: 24px 32px; background: #167c88; color: #fff;">
                        <div style="font-size: 12px; text-transform: uppercase; letter-spacing: 1.5px; opacity: 0.85;">Apna Invoice</div>
                        <div style="font-size: 20px; font-weight: 800; margin-top: 6px;">{{ $heading }}</div>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 28px 32px; font-size: 15px; line-height: 1.6; color: #333;">
                        @foreach ($paragraphs as $paragraph)
                            <p style="margin: 0 0 14px;">{!! nl2br(e($paragraph)) !!}</p>
                        @endforeach
                        @if ($broadcast->button_label && $broadcast->button_url)
                            <div style="text-align: center; margin: 28px 0;">
                                <a href="{{ $broadcast->button_url }}" style="display: inline-block; padding: 12px 28px; background: #167c88; color: #fff; border-radius: 8px; font-weight: 700; text-decoration: none;">{{ $broadcast->button_label }}</a>
                            </div>
                        @endif
                        <p style="color: #6b7280; font-size: 13px;">Questions? Reply to this email.</p>
                    </td>
                </tr>
                <tr>
                    <td style="padding: 16px 32px; background: #f9fafb; color: #6b7280; font-size: 12px; text-align: center;">
                        Apna Invoice, by {{ config('legal.operator', 'Datasoft Technologies') }}.
                        @if ($unsubscribe)
                            You agreed to news and offers by email.
                            <a href="{{ $unsubscribe }}" style="color: #6b7280; text-decoration: underline;">Unsubscribe</a>
                        @else
                            You get this because you have an Apna Invoice account.
                        @endif
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
