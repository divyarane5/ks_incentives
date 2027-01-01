@php
    $title = $letter->subject ?: ucfirst($letter->type).' letter';
    $first = explode(' ', trim((string) ($letter->user->first_name ?: $letter->user->name)))[0];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} – {{ $company }}</title>
    @include('include.favicon')
    <style>
        body { margin: 0; background: #f4f6fa; font-family: Arial, Helvetica, sans-serif; color: #1f2937; }
        .wrap { max-width: 560px; margin: 0 auto; padding: 20px 12px 40px; }
        .card { background: #fff; border-radius: 14px; overflow: hidden; box-shadow: 0 2px 10px rgba(1, 30, 72, .06); }
        .top { background: #011e48; color: #c3b246; font-weight: bold; padding: 14px 20px; font-size: 15px; }
        .bd { padding: 20px; }
        h1 { font-size: 19px; margin: 0 0 4px; }
        .m { color: #6b7280; font-size: 13px; margin-bottom: 18px; }
        .btn { display: block; width: 100%; box-sizing: border-box; text-align: center; padding: 13px 16px; border-radius: 10px; font-size: 15px; font-weight: bold; text-decoration: none; border: 0; cursor: pointer; margin-bottom: 10px; }
        .btn-o { background: #fff; color: #011e48; border: 1.5px solid #011e48; }
        .btn-p { background: #011e48; color: #fff; }
        .ok { background: #e8f7ee; color: #146c3a; border-radius: 10px; padding: 12px 14px; font-size: 14px; margin-bottom: 14px; }
        .note { font-size: 12.5px; color: #6b7280; margin: 6px 0 0; }
        .chk { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; margin: 14px 0; }
        .chk input { width: 20px; height: 20px; margin: 0; flex-shrink: 0; }
    </style>
</head>
<body>
<div class="wrap">
    <div class="card">
        <div class="top">{{ $company }}</div>
        <div class="bd">
            <p style="margin:0 0 14px">Dear {{ $first }},</p>
            <h1>{{ $title }}</h1>
            <div class="m">{{ $letter->letter_date->format('d M Y') }}@if($letter->reference) · {{ $letter->reference }}@endif</div>

            <a class="btn btn-o" href="{{ route('letters.public.pdf', $token) }}" target="_blank">Open the letter</a>
            <a class="btn btn-o" href="{{ route('letters.public.pdf', ['token' => $token, 'download' => 1]) }}">Download PDF</a>

            @if($letter->acknowledged_at)
                <div class="ok" style="margin-top:8px">✓ You acknowledged this letter on {{ $letter->acknowledged_at->format('d M Y, h:i A') }}. Thank you.</div>
            @else
                <form method="POST" action="{{ route('letters.public.ack', $token) }}" style="margin-top:8px">
                    @csrf
                    <label class="chk"><input type="checkbox" required> <span>I have received and read this letter.</span></label>
                    <button class="btn btn-p">Acknowledge</button>
                </form>
                <p class="note">This lets HR know you have received the letter. If anything needs correcting, please reply to the email.</p>
            @endif
        </div>
    </div>
</div>
</body>
</html>
