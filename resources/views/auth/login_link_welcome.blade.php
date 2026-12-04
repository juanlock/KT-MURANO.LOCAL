@php
    $t = fn ($en, $sp) => $es ? $sp : $en;
    $hi = $es ? ('¡Listo'.($name ? ', '.$name : '').'!') : ('You are in'.($name ? ', '.$name : ''));
@endphp
<!doctype html>
<html lang="{{ $es ? 'es' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Murano</title>
    {{-- Lets the phone add Murano to the home screen with its own icon (user, 2026-12-04). --}}
    <link rel="manifest" href="{{ url('manifest-murano.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ url('pwa_images/pwa-icon-192.png') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Murano">
    <meta name="theme-color" content="#1677ff">
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f4f6f8; color: #1f2328;
               font: 17px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; padding: 16px; box-sizing: border-box; }
        .box { background: #fff; border-radius: 14px; padding: 28px 24px; max-width: 420px; width: 100%; text-align: center; box-shadow: 0 2px 12px rgba(0,0,0,.06); }
        .appicon { width: 72px; height: 72px; border-radius: 16px; box-shadow: 0 2px 10px rgba(0,0,0,.12); }
        h1 { font-size: 22px; margin: 12px 0 6px; }
        p { margin: 0 0 14px; }
        a.btn { display: block; padding: 14px 18px; border-radius: 10px; background: #1677ff; color: #fff; text-decoration: none; font-size: 18px; }
        .hint { margin-top: 16px; padding: 14px; background: #f0f6ff; border-radius: 10px; font-size: 15px; color: #1f3a5f; text-align: left; }
        .hint b { color: #0b4ea2; }
        #install { margin-top: 10px; width: 100%; padding: 12px; border: 0; border-radius: 8px; background: #0b4ea2; color: #fff; font-size: 16px; cursor: pointer; }
    </style>
</head>
<body>
    <div class="box">
        <img class="appicon" src="{{ url('pwa_images/pwa-icon-192.png') }}" alt="Murano">
        <h1>{{ $hi }}</h1>
        <p>{{ $t('This device is registered. Next time, just open the link.', 'Este equipo quedó registrado. La próxima vez, solo abra el enlace.') }}</p>
        <a class="btn" href="{{ $home }}">{{ $t('Open Murano', 'Entrar a Murano') }}</a>

        <div id="ios" class="hint" style="display:none">
            {!! $t('<b>Add Murano to your home screen:</b> tap the Share button and then “Add to Home Screen”.',
                   '<b>Agregue Murano a su pantalla de inicio:</b> toque el botón Compartir y luego «Añadir a pantalla de inicio».') !!}
        </div>
        <div id="android" class="hint" style="display:none">
            {!! $t('<b>Add Murano to your home screen:</b> open the menu (⋮) and tap “Install app” / “Add to Home screen”.',
                   '<b>Agregue Murano a su pantalla de inicio:</b> abra el menú (⋮) y toque «Instalar app» / «Agregar a pantalla de inicio».') !!}
            <button id="install" style="display:none" type="button">{{ $t('Install', 'Instalar') }}</button>
        </div>
    </div>
    <script>
        (function () {
            var ua = navigator.userAgent || '';
            // iPadOS Safari reports itself as "Macintosh" (user, 2026-12-04: no se veía el icono en el iPad Pro); catch it
            // by the touch points so an iPad still gets the Apple instructions.
            var isIOS = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && (navigator.maxTouchPoints || 0) > 1);
            var standalone = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
            if (!standalone) {
                if (isIOS) { document.getElementById('ios').style.display = 'block'; }
                else if (/Android/.test(ua)) { document.getElementById('android').style.display = 'block'; }
            }
            var deferred = null;
            window.addEventListener('beforeinstallprompt', function (e) {
                e.preventDefault();
                deferred = e;
                var b = document.getElementById('install');
                b.style.display = 'inline-block';
                b.onclick = function () { b.style.display = 'none'; deferred.prompt(); };
            });
        })();
    </script>
</body>
</html>
