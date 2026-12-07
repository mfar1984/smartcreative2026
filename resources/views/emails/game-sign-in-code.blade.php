<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Your code to play</title>
</head>
<body style="margin:0;padding:24px;background-color:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#111827;">
    <div style="max-width:480px;margin:0 auto;background-color:#ffffff;border-radius:8px;padding:28px 24px;text-align:center;">
        <p style="margin:0 0 6px;font-size:14px;color:#6b7280;">Your code to play at {{ $siteName }}</p>

        <p style="margin:0 0 6px;font-size:40px;line-height:1.2;font-weight:bold;letter-spacing:8px;color:#111827;">{{ $code }}</p>

        <p style="margin:0 0 22px;font-size:14px;color:#374151;">
            Type it into the page that asked for it. It works for {{ $validMinutes }} minutes, once.
        </p>

        @if ($challengeUrl)
            <div style="margin:0 0 22px;padding:18px 16px;background-color:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;">
                <p style="margin:0 0 12px;font-size:14px;color:#374151;">
                    After you sign in, this takes you back to <strong>{{ $challengeName }}</strong>:
                </p>

                <p style="margin:0;">
                    <a href="{{ $challengeUrl }}" style="display:inline-block;padding:11px 22px;background-color:#111827;border-radius:6px;font-size:14px;font-weight:bold;color:#ffffff;text-decoration:none;">Open {{ $challengeName }}</a>
                </p>

                @if ($joinCode)
                    <p style="margin:14px 0 4px;font-size:13px;color:#6b7280;">Join code, if you are asked for it</p>
                    <p style="margin:0;font-size:22px;line-height:1.2;font-weight:bold;letter-spacing:4px;color:#111827;">{{ $joinCode }}</p>
                @endif
            </div>
        @endif

        <p style="margin:0;font-size:12px;line-height:1.6;color:#9ca3af;">
            Nobody from our team will ask you for this code. If you did not ask
            for it, somebody typed your address by mistake and you can ignore
            this message: without the code nothing happens.
        </p>
    </div>
</body>
</html>
