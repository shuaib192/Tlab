<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Teehive payment</title>
    <link rel="stylesheet" href="/css/manrope.css">
</head>
<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#16124B;color:#fff;font-family:Manrope,sans-serif;text-align:center">
    <main style="padding:32px;max-width:420px">
        <h1 style="font-size:28px;margin:0 0 12px">{{ $paid ? 'Payment received' : 'Payment not completed' }}</h1>
        <p style="line-height:1.6;margin:0">{{ $paid ? $web ? 'Thank you.' : 'Thank you. You can close this page and go back to the Teehive app.' : 'If you were charged, your payment will show in the app shortly. Otherwise, go back to the app and try again.' }}</p>
        @if($web)
            <a href="/app/" style="display:inline-block;margin-top:24px;padding:14px 28px;border-radius:14px;background:#FDA902;color:#16124B;font-weight:700;text-decoration:none">Back to Teehive</a>
        @endif
    </main>
</body>
</html>
