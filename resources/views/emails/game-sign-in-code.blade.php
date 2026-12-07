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

        <p style="margin:0;font-size:12px;line-height:1.6;color:#9ca3af;">
            Nobody from our team will ask you for this code. If you did not ask
            for it, somebody typed your address by mistake and you can ignore
            this message: without the code nothing happens.
        </p>
    </div>
</body>
</html>
