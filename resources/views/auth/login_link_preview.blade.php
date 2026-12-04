@php $t = fn ($en, $sp) => $es ? $sp : $en; @endphp
<!doctype html>
<html lang="{{ $es ? 'es' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t('Open on your device', 'Ábralo en su equipo') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f4f6f8; color: #1f2328;
               font: 17px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; padding: 16px; box-sizing: border-box; }
        .box { background: #fff; border-radius: 14px; padding: 28px 24px; max-width: 420px; width: 100%; text-align: center; box-shadow: 0 2px 12px rgba(0,0,0,.06); }
        .icon { font-size: 44px; line-height: 1; margin-bottom: 10px; }
        h1 { font-size: 21px; margin: 0 0 10px; }
        p { margin: 0 0 8px; color: #57606a; }
    </style>
</head>
<body>
    {{-- Shown when an email link scanner opened the link instead of a real phone / tablet: the link was NOT used up. --}}
    <div class="box">
        <div class="icon">📱</div>
        <h1>{{ $t('Open this link on your device', 'Abra este enlace en su equipo') }}</h1>
        <p>{{ $t('Open it directly on the phone or tablet you will use. The link is still valid.', 'Ábralo directamente en el celular o la tablet que va a usar. El enlace sigue siendo válido.') }}</p>
    </div>
</body>
</html>
