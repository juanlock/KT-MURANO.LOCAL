{{-- Document Archive -> Transfers: the public page of a send / request (standalone, inline CSS, no build step). --}}
@php
  $fmt = function ($b) { $u = ['B','KB','MB','GB']; $i = 0; $b = (float) $b; while ($b >= 1024 && $i < 3) { $b /= 1024; $i++; } return round($b, $i ? 1 : 0).' '.$u[$i]; };
  $isSend = $share->kind === 'send';
  $base = '/transfer/'.$share->token;
@endphp
<!doctype html>
<html lang="{{ $lang === 'en' ? 'en' : 'es' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="referrer" content="no-referrer">
  <title>{{ $share->title }} · {{ $brand['name'] }}</title>
  <style>
    :root { --bg:#f4f6fa; --card:#fff; --fg:#1f2937; --muted:#6b7280; --line:#e5e7eb; --accent:#2563eb; --ok-bg:#ecfdf5; --ok-fg:#065f46; --err-bg:#fef2f2; --err-fg:#991b1b; }
    * { box-sizing:border-box; }
    body { margin:0; background:var(--bg); color:var(--fg); font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif; }
    .wrap { max-width:720px; margin:0 auto; padding:24px 16px 48px; }
    .brand { display:flex; align-items:center; gap:12px; margin-bottom:20px; }
    .brand img { max-height:44px; max-width:200px; object-fit:contain; }
    .brand .mark { width:40px; height:40px; border-radius:10px; background:var(--accent); color:#fff; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:18px; }
    .brand .name { font-weight:600; font-size:17px; }
    .card { background:var(--card); border:1px solid var(--line); border-radius:12px; padding:22px; margin-bottom:16px; }
    h1 { font-size:22px; margin:0 0 4px; }
    .sub { color:var(--muted); margin:0 0 16px; font-size:14px; }
    .msg { background:#f3f4f6; border-radius:8px; padding:10px 12px; white-space:pre-line; margin:0 0 16px; }
    label { display:block; font-weight:600; font-size:14px; margin:0 0 6px; }
    .field { margin-bottom:14px; }
    input[type=text], input[type=email], input[type=password], textarea { width:100%; padding:10px 12px; border:1px solid var(--line); border-radius:8px; font:inherit; background:#fff; color:var(--fg); }
    textarea { min-height:90px; resize:vertical; }
    .btn { display:inline-block; background:var(--accent); color:#fff; border:0; border-radius:8px; padding:10px 18px; font:600 15px/1.2 inherit; font-family:inherit; cursor:pointer; text-decoration:none; }
    .btn.ghost { background:#fff; color:var(--accent); border:1px solid var(--accent); }
    .btn.link { background:none; color:var(--accent); padding:0; font-weight:500; }
    .alert { border-radius:8px; padding:12px 14px; margin-bottom:16px; font-size:14px; }
    .ok { background:var(--ok-bg); color:var(--ok-fg); } .err { background:var(--err-bg); color:var(--err-fg); }
    .files { list-style:none; margin:0 0 16px; padding:0; border:1px solid var(--line); border-radius:10px; }
    .files li { display:flex; align-items:center; gap:12px; padding:10px 14px; border-top:1px solid var(--line); }
    .files li:first-child { border-top:0; }
    .files .ext { width:44px; text-align:center; font-size:11px; font-weight:700; text-transform:uppercase; color:var(--accent); background:#eff6ff; border-radius:6px; padding:6px 0; }
    .files .nm { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .files .sz { color:var(--muted); font-size:13px; white-space:nowrap; }
    .meta { color:var(--muted); font-size:13px; display:flex; flex-wrap:wrap; gap:6px 16px; }
    .drop { border:2px dashed var(--line); border-radius:10px; padding:22px; text-align:center; color:var(--muted); }
    .drop.on { border-color:var(--accent); background:#eff6ff; }
    .hp { position:absolute; left:-10000px; width:1px; height:1px; overflow:hidden; }
    .lock { font-size:34px; margin-bottom:6px; }
    footer { color:var(--muted); font-size:12.5px; text-align:center; margin-top:24px; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="brand">
    @if(!empty($brand['logo']))
      <img src="{{ $brand['logo'] }}" alt="{{ $brand['name'] }}">
    @else
      <span class="mark">{{ mb_strtoupper(mb_substr($brand['name'], 0, 1)) }}</span><span class="name">{{ $brand['name'] }}</span>
    @endif
  </div>

  @if(session('transfer_notice'))<div class="alert ok" role="status">{{ session('transfer_notice') }}</div>@endif
  @if($errors->any())<div class="alert err" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

  <div class="card">
    <h1>{{ $share->title }}</h1>
    <p class="sub">{{ $isSend ? $t('Files shared with you by', 'Archivos que te compartió') : $t('File request from', 'Solicitud de archivos de') }} {{ $brand['name'] }}</p>

    @if($status === 'revoked' || $status === 'expired' || ($status === 'used_up' && !$isSend) || ($status === 'used_up' && $isSend && !$step))
      <div class="lock">🔒</div>
      <p><strong>
        @if($status === 'revoked') {{ $t('This link was cancelled by the sender.', 'El remitente canceló este enlace.') }}
        @elseif($status === 'expired') {{ $t('This link has expired.', 'Este enlace ya venció.') }}
        @elseif($isSend) {{ $t('This link reached its download limit.', 'Este enlace llegó a su límite de descargas.') }}
        @else {{ $t('This request already received all the files it accepts.', 'Esta solicitud ya recibió todos los archivos que acepta.') }}
        @endif
      </strong></p>
      <p class="sub">{{ $t('Ask the sender for a new link if you still need it.', 'Si todavía lo necesitas, pide un enlace nuevo al remitente.') }}</p>

    @elseif($step === 'password')
      <form method="post" action="{{ $base }}/password">@csrf
        <div class="field"><label for="pw">{{ $t('Password', 'Contraseña') }}</label>
          <input id="pw" type="password" name="password" required autofocus autocomplete="off"></div>
        <button class="btn" type="submit">{{ $t('Continue', 'Continuar') }}</button>
      </form>
      <p class="sub" style="margin-top:12px">{{ $t('The sender gives you the password separately.', 'El remitente te da la contraseña por separado.') }}</p>

    @elseif($step === 'email')
      <p>{{ $t('To protect these files, confirm your email: we send you a 6-digit code.', 'Para proteger estos archivos, confirma tu correo: te enviamos un código de 6 dígitos.') }}</p>
      <form method="post" action="{{ $base }}/email">@csrf
        <div class="field"><label for="em">{{ $t('Your email', 'Tu correo') }}</label>
          <input id="em" type="email" name="email" required autofocus autocomplete="email"></div>
        <button class="btn" type="submit">{{ $t('Send me the code', 'Enviarme el código') }}</button>
      </form>

    @elseif($step === 'code')
      <p>{{ $t('Enter the code we sent to', 'Escribe el código que enviamos a') }} <strong>{{ $email }}</strong>.</p>
      <form method="post" action="{{ $base }}/code">@csrf
        <div class="field"><label for="cd">{{ $t('Code', 'Código') }}</label>
          <input id="cd" type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autofocus autocomplete="one-time-code" style="letter-spacing:6px;font-size:20px;max-width:200px"></div>
        <button class="btn" type="submit">{{ $t('Verify', 'Verificar') }}</button>
      </form>
      <form method="post" action="{{ $base }}/code" style="margin-top:12px">@csrf<input type="hidden" name="restart" value="1">
        <button class="btn link" type="submit">{{ $t('Use another email / send a new code', 'Usar otro correo / pedir un código nuevo') }}</button></form>

    @elseif($isSend)
      @if($share->message)<p class="msg">{{ $share->message }}</p>@endif
      @if(count($items))
        <ul class="files">
          @foreach($items as $it)
            <li><span class="ext">{{ $it['ext'] ?: 'file' }}</span><span class="nm" title="{{ $it['file_name'] }}">{{ $it['file_name'] }}</span>
              <span class="sz">{{ $fmt($it['size']) }}</span>
              <a class="btn ghost" href="{{ $base }}/file/{{ $it['id'] }}" rel="noopener">{{ $t('Download', 'Descargar') }}</a></li>
          @endforeach
        </ul>
        @if(count($items) > 1)<a class="btn" href="{{ $base }}/zip">{{ $t('Download all (zip)', 'Descargar todo (zip)') }}</a>@endif
      @else
        <p>{{ $t('The files of this send are no longer available.', 'Los archivos de este envío ya no están disponibles.') }}</p>
      @endif

    @else
      @if($share->message)<p class="msg">{{ $share->message }}</p>@endif
      <form method="post" action="{{ $base }}/upload" enctype="multipart/form-data" id="up">@csrf
        @if(!$email)
          <div class="field"><label for="nm">{{ $t('Your name', 'Tu nombre') }}</label><input id="nm" type="text" name="name" maxlength="120" value="{{ old('name') }}"></div>
          <div class="field"><label for="em2">{{ $t('Your email', 'Tu correo') }}</label><input id="em2" type="email" name="email" required maxlength="191" value="{{ old('email') }}"></div>
        @endif
        <div class="field"><label for="fl">{{ $t('Files', 'Archivos') }}</label>
          <div class="drop" id="drop">{{ $t('Drag the files here or', 'Arrastra los archivos aquí o') }}
            <input id="fl" type="file" name="files[]" multiple required style="display:block;margin:10px auto 0">
            <div style="font-size:12.5px;margin-top:6px">{{ $t('Up to 20 files per upload, '.$maxMb.' MB each.', 'Hasta 20 archivos por envío, '.$maxMb.' MB cada uno.') }}</div>
          </div></div>
        <div class="field"><label for="nt">{{ $t('Note (optional)', 'Nota (opcional)') }}</label><textarea id="nt" name="note" maxlength="2000">{{ old('note') }}</textarea></div>
        <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <button class="btn" type="submit" id="send">{{ $t('Upload', 'Subir') }}</button>
      </form>
      <script>
        (function () {
          var d = document.getElementById('drop'), f = document.getElementById('fl'), b = document.getElementById('send');
          ['dragenter', 'dragover'].forEach(function (e) { d.addEventListener(e, function (ev) { ev.preventDefault(); d.classList.add('on'); }); });
          ['dragleave', 'drop'].forEach(function (e) { d.addEventListener(e, function (ev) { ev.preventDefault(); d.classList.remove('on'); }); });
          d.addEventListener('drop', function (ev) { if (ev.dataTransfer && ev.dataTransfer.files.length) f.files = ev.dataTransfer.files; });
          document.getElementById('up').addEventListener('submit', function () { b.disabled = true; b.textContent = '{{ $t('Uploading…', 'Subiendo…') }}'; });
        })();
      </script>
    @endif

    @if($status === 'active')
      <div class="meta" style="margin-top:18px">
        <span>{{ $t('Expires', 'Vence') }}: {{ $share->expires_at->format('d-m-Y H:i') }}</span>
        @if($isSend && $share->max_downloads)<span>{{ $t('Downloads left', 'Descargas restantes') }}: {{ max(0, $share->max_downloads - $share->download_count) }}</span>@endif
        @if(!$isSend && $share->max_files)<span>{{ $t('Files it still accepts', 'Archivos que aún acepta') }}: {{ max(0, $share->max_files - $share->upload_count) }}</span>@endif
        @if($encrypted)<span>🔒 {{ $t('Encrypted on the server', 'Cifrado en el servidor') }}</span>@endif
      </div>
    @endif
  </div>
  <footer>{{ $brand['name'] }} · {{ $t('Secure transfer', 'Transferencia segura') }}</footer>
</div>
</body>
</html>
