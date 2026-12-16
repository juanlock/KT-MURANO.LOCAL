@php
    $t = fn ($en, $sp) => $es ? $sp : $en;
    $isTablet = ($kind ?? 'phone') === 'tablet';
    // One sentence per device kind so there are no gender / concatenation slips.
    $regLine = $isTablet
        ? $t('If you accept, this tablet will be registered and next time you will not need to sign in again.',
             'Si acepta, esta tablet quedará registrada y la próxima vez no necesitará ingresar de nuevo.')
        : $t('If you accept, this phone will be registered and next time you will not need to sign in again.',
             'Si acepta, este celular quedará registrado y la próxima vez no necesitará ingresar de nuevo.');
@endphp
<!doctype html>
<html lang="{{ $es ? 'es' : 'en' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $t('Sign in', 'Entrar') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f4f6f8; color: #1f2328;
               font: 17px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; padding: 16px; box-sizing: border-box; }
        .box { background: #fff; border-radius: 14px; padding: 28px 24px; max-width: 420px; width: 100%; text-align: center; box-shadow: 0 2px 12px rgba(0,0,0,.06); }
        .icon { font-size: 44px; line-height: 1; margin-bottom: 8px; }
        h1 { font-size: 21px; margin: 0 0 12px; }
        p { margin: 0 0 12px; }
        .warn { font-size: 15px; color: #57606a; }
        form { margin: 0; }
        button { width: 100%; padding: 14px 18px; border: 0; border-radius: 10px; font-size: 18px; cursor: pointer; }
        button.ok { background: #1677ff; color: #fff; margin-top: 4px; }
        button.cancel { background: #f0f1f3; color: #1f2328; margin-top: 10px; }
    </style>
</head>
<body>
    {{-- Confirmation before the device is registered (user, 2026-12-04): opening alone must NOT claim the link. Only
         "Aceptar" posts and binds this device; "Cancelar" leaves the link valid for another try. --}}
    <div class="box" id="ask">
        <div class="icon">👋</div>
        <h1>{{ $t('Hello', 'Hola') }}{{ $name ? ' '.$name : '' }}</h1>
        <p>{{ $t('This link is for your access to Murano.', 'Este enlace es para su acceso a Murano.') }}</p>
        <p class="warn">{{ $regLine }} {{ $t('The link will not work on any other device.', 'El enlace no funcionará en ningún otro equipo.') }}</p>
        <form id="enter" method="post" action="{{ url('acceso/'.$code) }}">
            @csrf
            <input type="hidden" name="dev" id="dev" value="">
            <button type="submit" class="ok">{{ $t('Accept', 'Aceptar') }}</button>
        </form>
        <button type="button" class="cancel" onclick="document.getElementById('ask').style.display='none';document.getElementById('bye').style.display='block';">{{ $t('Cancel', 'Cancelar') }}</button>
    </div>
    <div class="box" id="bye" style="display:none">
        <div class="icon">👍</div>
        <h1>{{ $t('No problem', 'Sin problema') }}</h1>
        <p>{{ $t('The link is still valid. You can close this and open it again when you are ready.', 'El enlace sigue siendo válido. Puede cerrar esta ventana y abrirlo de nuevo cuando quiera.') }}</p>
    </div>
    {{-- What the device tells about itself, saved with the link for the Company logins info (user, 2026-12-16). --}}
    <script>
        (function () {
            var d = { screen: screen.width + 'x' + screen.height + ' @' + (window.devicePixelRatio || 1) + 'x', lang: navigator.language || '',
                      touch: navigator.maxTouchPoints || 0 };
            try { d.tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
            var put = function () { document.getElementById('dev').value = JSON.stringify(d); };
            put();
            // Android Chrome gives the phone's model on request.
            if (navigator.userAgentData && navigator.userAgentData.getHighEntropyValues) {
                navigator.userAgentData.getHighEntropyValues(['model']).then(function (v) { if (v && v.model) { d.model = v.model; put(); } }).catch(function () {});
            }
        })();
    </script>
</body>
</html>
