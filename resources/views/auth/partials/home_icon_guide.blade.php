{{-- Illustrated guide to put Murano's icon on the home screen (user, 2026-12-16: "un manual en ese link que te enseñe cómo
     crear ese icono en la página de bienvenida"). Drawings, not screenshots: plain SVG, so the page stays light and works
     offline. One tab per kind of device; the page opens the one of the device in hand. Needs $t (en, es). --}}
<style>
    .g-open { margin-top: 14px; width: 100%; padding: 12px; border: 2px solid #1677ff; border-radius: 10px; background: #fff; color: #1677ff;
              font-size: 16px; font-weight: 600; cursor: pointer; }
    .guide { margin-top: 14px; text-align: left; }
    .g-tabs { display: flex; gap: 6px; margin-bottom: 10px; }
    .g-tabs button { flex: 1; padding: 8px 4px; border: 1px solid #d0d5dd; border-radius: 8px; background: #fff; font-size: 14px; cursor: pointer; color: #344054; }
    .g-tabs button.on { background: #1677ff; border-color: #1677ff; color: #fff; font-weight: 600; }
    .g-step { margin: 0 0 14px; padding: 10px; border-radius: 10px; background: #f8fafc; border: 1px solid #e4e7ec; }
    .g-step h3 { margin: 0 0 6px; font-size: 16px; color: #0b4ea2; }
    .g-step h3 span { display: inline-block; width: 24px; height: 24px; line-height: 24px; text-align: center; border-radius: 50%; background: #1677ff;
                      color: #fff; font-size: 14px; margin-right: 6px; }
    .g-step p { margin: 6px 0 0; font-size: 15px; }
    .g-step svg { width: 100%; height: auto; display: block; background: #eef2f7; border-radius: 8px; }
    .g-pulse { animation: gp 1.3s ease-in-out infinite; transform-box: fill-box; transform-origin: center; }
    @keyframes gp { 0%, 100% { opacity: 1; } 50% { opacity: .35; } }
    .g-pane { display: none; }
    .g-pane.on { display: block; }
</style>

{{-- Shared drawings --}}
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="g-share" viewBox="0 0 24 24"><path d="M12 3v12M7.5 7.5 12 3l4.5 4.5" fill="none" stroke="#1677ff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M8 11H6a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8a1 1 0 0 0-1-1h-2" fill="none" stroke="#1677ff" stroke-width="2.2" stroke-linecap="round"/></symbol>
    <symbol id="g-plus" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="4" fill="none" stroke="#344054" stroke-width="2"/><path d="M12 8v8M8 12h8" stroke="#344054" stroke-width="2" stroke-linecap="round"/></symbol>
    <symbol id="g-app" viewBox="0 0 40 40"><rect width="40" height="40" rx="9" fill="#fff"/><image href="{{ url('pwa_images/pwa-icon-192.png') }}" x="2" y="2" width="36" height="36"/></symbol>
</svg>

<button type="button" class="g-open" id="g-open">📖 {{ $t('How to create the icon, step by step', 'Cómo crear el icono, paso a paso') }}</button>

<div class="guide" id="guide" style="display:none">
    <div class="g-tabs">
        <button type="button" data-p="ipad">iPad</button>
        <button type="button" data-p="iphone">iPhone</button>
        <button type="button" data-p="android">Android</button>
    </div>

    {{-- ===================== iPad (Safari) ===================== --}}
    <div class="g-pane" data-p="ipad">
        <div class="g-step">
            <h3><span>1</span>{{ $t('Open it in Safari', 'Ábralo en Safari') }}</h3>
            <p>{!! $t('If you opened the email in the Outlook, Hotmail or Gmail app, tap <b>⋯</b> and then <b>«Open in Safari»</b>. Only Safari can create the icon.',
                      'Si abrió el correo en la app de Outlook, Hotmail o Gmail, toque <b>⋯</b> y luego <b>«Abrir en Safari»</b>. Solo Safari puede crear el icono.') !!}</p>
        </div>
        <div class="g-step">
            <h3><span>2</span>{{ $t('Tap Share', 'Toque Compartir') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Safari iPad">
                <rect x="6" y="6" width="228" height="138" rx="12" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="6" y="6" width="228" height="26" rx="12" fill="#f2f3f5"/><rect x="6" y="20" width="228" height="12" fill="#f2f3f5"/>
                <rect x="66" y="12" width="108" height="14" rx="7" fill="#e3e6ea"/>
                <text x="120" y="22" text-anchor="middle" font-size="7.5" fill="#667085" font-family="system-ui, sans-serif">murano.kcoltech.com</text>
                <use href="#g-share" x="192" y="10" width="17" height="17"/>
                <circle cx="200.5" cy="18.5" r="12" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
                <use href="#g-app" x="104" y="48" width="32" height="32"/>
                <rect x="70" y="90" width="100" height="8" rx="4" fill="#e4e7ec"/><rect x="85" y="104" width="70" height="8" rx="4" fill="#e4e7ec"/>
                <rect x="80" y="120" width="80" height="14" rx="7" fill="#1677ff"/>
            </svg>
            <p>{{ $t('The Share button is at the top right, next to the address.', 'El botón Compartir está arriba a la derecha, junto a la dirección.') }}</p>
        </div>
        <div class="g-step">
            <h3><span>3</span>{{ $t('Choose «Add to Home Screen»', 'Elija «Añadir a pantalla de inicio»') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Compartir">
                <rect x="6" y="6" width="228" height="138" rx="12" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="6" y="6" width="228" height="138" rx="12" fill="#000" opacity=".08"/>
                <rect x="96" y="14" width="132" height="124" rx="10" fill="#fff" stroke="#d0d5dd"/>
                <g font-size="8.5" fill="#1f2328" font-family="system-ui, sans-serif">
                    <text x="106" y="34">{{ $t('Copy', 'Copiar') }}</text><line x1="100" y1="42" x2="224" y2="42" stroke="#eef0f3"/>
                    <text x="106" y="57">{{ $t('Add to Reading List', 'Añadir a lista de lectura') }}</text><line x1="100" y1="65" x2="224" y2="65" stroke="#eef0f3"/>
                    <text x="106" y="80">{{ $t('Add Bookmark', 'Añadir marcador') }}</text><line x1="100" y1="88" x2="224" y2="88" stroke="#eef0f3"/>
                    <rect x="99" y="90" width="126" height="22" rx="5" fill="#e6f0ff"/>
                    <text x="106" y="104" font-weight="700" font-size="7.8">{{ $t('Add to Home Screen', 'Añadir a pantalla de inicio') }}</text>
                    <text x="106" y="128">{{ $t('Print', 'Imprimir') }}</text>
                </g>
                <use href="#g-plus" x="210" y="94" width="14" height="14"/>
                <rect x="97" y="88" width="130" height="26" rx="6" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
            </svg>
            <p>{{ $t('It has a square with a «+». If you do not see it, slide the list up.', 'Tiene un cuadrado con un «+». Si no la ve, deslice la lista hacia arriba.') }}</p>
        </div>
        <div class="g-step">
            <h3><span>4</span>{{ $t('Tap «Add»', 'Toque «Añadir»') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Añadir">
                <rect x="6" y="6" width="228" height="138" rx="12" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="6" y="6" width="228" height="26" rx="12" fill="#f7f8fa"/><rect x="6" y="20" width="228" height="12" fill="#f7f8fa"/>
                <g font-size="8.5" font-family="system-ui, sans-serif">
                    <text x="16" y="23" fill="#1677ff">{{ $t('Cancel', 'Cancelar') }}</text>
                    <text x="120" y="23" text-anchor="middle" font-weight="700" fill="#1f2328">{{ $t('Add to Home Screen', 'Añadir a inicio') }}</text>
                    <text x="222" y="23" text-anchor="end" font-weight="700" fill="#1677ff">{{ $t('Add', 'Añadir') }}</text>
                </g>
                <rect x="190" y="11" width="38" height="17" rx="5" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
                <use href="#g-app" x="20" y="46" width="36" height="36"/>
                <rect x="66" y="52" width="150" height="20" rx="5" fill="#f2f3f5"/>
                <text x="72" y="65" font-size="9" fill="#1f2328" font-family="system-ui, sans-serif">Murano</text>
            </svg>
            <p>{{ $t('«Add» is at the top right. You can leave the name «Murano».', '«Añadir» está arriba a la derecha. Puede dejar el nombre «Murano».') }}</p>
        </div>
        <div class="g-step">
            <h3><span>5</span>{{ $t('Done: use the icon', 'Listo: use el icono') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Inicio">
                <rect x="6" y="6" width="228" height="138" rx="12" fill="#dbe4f0" stroke="#c9ced6" stroke-width="2"/>
                <g fill="#fff" opacity=".85">
                    <rect x="26" y="22" width="28" height="28" rx="7"/><rect x="72" y="22" width="28" height="28" rx="7"/><rect x="118" y="22" width="28" height="28" rx="7"/><rect x="164" y="22" width="28" height="28" rx="7"/>
                    <rect x="26" y="70" width="28" height="28" rx="7"/><rect x="72" y="70" width="28" height="28" rx="7"/><rect x="164" y="70" width="28" height="28" rx="7"/>
                </g>
                <use href="#g-app" x="118" y="70" width="28" height="28"/>
                <text x="132" y="110" text-anchor="middle" font-size="8" fill="#1f2328" font-family="system-ui, sans-serif">Murano</text>
                <rect x="112" y="64" width="40" height="52" rx="9" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
            </svg>
            <p>{{ $t('From now on open Murano with this icon: it goes straight in, no password.', 'Desde ahora abra Murano con este icono: entra directo, sin contraseña.') }}</p>
        </div>
    </div>

    {{-- ===================== iPhone (Safari) ===================== --}}
    <div class="g-pane" data-p="iphone">
        <div class="g-step">
            <h3><span>1</span>{{ $t('Open it in Safari', 'Ábralo en Safari') }}</h3>
            <p>{!! $t('If you opened the email in the Outlook, Hotmail or Gmail app, tap <b>⋯</b> and then <b>«Open in Safari»</b>. Only Safari can create the icon.',
                      'Si abrió el correo en la app de Outlook, Hotmail o Gmail, toque <b>⋯</b> y luego <b>«Abrir en Safari»</b>. Solo Safari puede crear el icono.') !!}</p>
        </div>
        <div class="g-step">
            <h3><span>2</span>{{ $t('Tap Share (at the bottom)', 'Toque Compartir (abajo)') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Safari iPhone">
                <rect x="78" y="4" width="84" height="142" rx="14" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <use href="#g-app" x="106" y="26" width="28" height="28"/>
                <rect x="92" y="62" width="56" height="7" rx="3.5" fill="#e4e7ec"/><rect x="99" y="74" width="42" height="7" rx="3.5" fill="#e4e7ec"/>
                <rect x="96" y="88" width="48" height="12" rx="6" fill="#1677ff"/>
                <rect x="80" y="108" width="80" height="14" rx="7" fill="#e3e6ea"/>
                <text x="120" y="117.5" text-anchor="middle" font-size="6.5" fill="#667085" font-family="system-ui, sans-serif">murano.kcoltech.com</text>
                <rect x="80" y="124" width="80" height="20" fill="#f2f3f5"/>
                <g fill="#98a2b3"><path d="M90 134l4-4v8z"/><path d="M106 134l-4-4v8z"/><rect x="138" y="129" width="8" height="10" rx="1.5"/><rect x="149" y="129" width="7" height="10" rx="1.5"/></g>
                <use href="#g-share" x="113" y="126" width="14" height="14"/>
                <circle cx="120" cy="133" r="10" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
            </svg>
            <p>{{ $t('The Share button is in the middle of the bottom bar.', 'El botón Compartir está en el centro de la barra de abajo.') }}</p>
        </div>
        <div class="g-step">
            <h3><span>3</span>{{ $t('Choose «Add to Home Screen»', 'Elija «Añadir a pantalla de inicio»') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Compartir">
                <rect x="78" y="4" width="84" height="142" rx="14" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="78" y="4" width="84" height="142" rx="14" fill="#000" opacity=".1"/>
                <rect x="80" y="44" width="80" height="100" rx="10" fill="#fff"/>
                <g font-size="6.5" fill="#1f2328" font-family="system-ui, sans-serif">
                    <text x="86" y="60">{{ $t('Copy', 'Copiar') }}</text><line x1="84" y1="66" x2="156" y2="66" stroke="#eef0f3"/>
                    <text x="86" y="78">{{ $t('Add Bookmark', 'Añadir marcador') }}</text><line x1="84" y1="84" x2="156" y2="84" stroke="#eef0f3"/>
                    <rect x="82" y="87" width="76" height="18" rx="4" fill="#e6f0ff"/>
                    <text x="86" y="99" font-weight="700">{{ $t('Add to Home Screen', 'Añadir a pantalla de inicio') }}</text>
                    <text x="86" y="120">{{ $t('Print', 'Imprimir') }}</text>
                </g>
                <rect x="81" y="85" width="78" height="22" rx="5" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
            </svg>
            <p>{{ $t('If you do not see it, slide the list up.', 'Si no la ve, deslice la lista hacia arriba.') }}</p>
        </div>
        <div class="g-step">
            <h3><span>4</span>{{ $t('Tap «Add» (top right)', 'Toque «Añadir» (arriba a la derecha)') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Añadir">
                <rect x="78" y="4" width="84" height="142" rx="14" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <g font-size="6.5" font-family="system-ui, sans-serif">
                    <text x="86" y="24" fill="#1677ff">{{ $t('Cancel', 'Cancelar') }}</text>
                    <text x="154" y="24" text-anchor="end" font-weight="700" fill="#1677ff">{{ $t('Add', 'Añadir') }}</text>
                </g>
                <rect x="132" y="14" width="26" height="14" rx="4" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
                <use href="#g-app" x="86" y="38" width="24" height="24"/>
                <rect x="114" y="42" width="42" height="14" rx="4" fill="#f2f3f5"/>
                <text x="118" y="52" font-size="6.5" fill="#1f2328" font-family="system-ui, sans-serif">Murano</text>
            </svg>
            <p>{{ $t('You can leave the name «Murano».', 'Puede dejar el nombre «Murano».') }}</p>
        </div>
        <div class="g-step">
            <h3><span>5</span>{{ $t('Done: use the icon', 'Listo: use el icono') }}</h3>
            <p>{{ $t('Murano appears on your home screen. From now on open it with that icon: it goes straight in, no password.', 'Murano aparece en su pantalla de inicio. Desde ahora ábralo con ese icono: entra directo, sin contraseña.') }}</p>
        </div>
    </div>

    {{-- ===================== Android (Chrome) ===================== --}}
    <div class="g-pane" data-p="android">
        <div class="g-step">
            <h3><span>1</span>{{ $t('Open it in Chrome', 'Ábralo en Chrome') }}</h3>
            <p>{!! $t('If you opened the email in the Gmail or Outlook app, tap <b>⋮</b> and then <b>«Open in Chrome»</b>.',
                      'Si abrió el correo en la app de Gmail u Outlook, toque <b>⋮</b> y luego <b>«Abrir en Chrome»</b>.') !!}</p>
        </div>
        <div class="g-step">
            <h3><span>2</span>{{ $t('Tap the menu ⋮ (top right)', 'Toque el menú ⋮ (arriba a la derecha)') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Chrome Android">
                <rect x="78" y="4" width="84" height="142" rx="12" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="80" y="10" width="80" height="18" fill="#f2f3f5"/>
                <rect x="84" y="13" width="58" height="12" rx="6" fill="#e3e6ea"/>
                <text x="113" y="21.5" text-anchor="middle" font-size="5.5" fill="#667085" font-family="system-ui, sans-serif">murano.kcoltech.com</text>
                <g fill="#344054"><circle cx="152" cy="14.5" r="1.4"/><circle cx="152" cy="19" r="1.4"/><circle cx="152" cy="23.5" r="1.4"/></g>
                <circle cx="152" cy="19" r="8" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
                <use href="#g-app" x="106" y="44" width="28" height="28"/>
                <rect x="92" y="80" width="56" height="7" rx="3.5" fill="#e4e7ec"/><rect x="99" y="92" width="42" height="7" rx="3.5" fill="#e4e7ec"/>
                <rect x="96" y="106" width="48" height="12" rx="6" fill="#1677ff"/>
            </svg>
        </div>
        <div class="g-step">
            <h3><span>3</span>{{ $t('Choose «Install app» or «Add to Home screen»', 'Elija «Instalar app» o «Agregar a la pantalla principal»') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Menú">
                <rect x="78" y="4" width="84" height="142" rx="12" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="100" y="10" width="60" height="96" rx="6" fill="#fff" stroke="#d0d5dd"/>
                <g font-size="5.8" fill="#1f2328" font-family="system-ui, sans-serif">
                    <text x="105" y="24">{{ $t('New tab', 'Nueva pestaña') }}</text>
                    <text x="105" y="38">{{ $t('History', 'Historial') }}</text>
                    <text x="105" y="52">{{ $t('Downloads', 'Descargas') }}</text>
                    <rect x="101" y="58" width="58" height="16" rx="3" fill="#e6f0ff"/>
                    <text x="105" y="68.5" font-weight="700">{{ $t('Install app', 'Instalar app') }}</text>
                    <text x="105" y="86">{{ $t('Share…', 'Compartir…') }}</text>
                    <text x="105" y="100">{{ $t('Settings', 'Configuración') }}</text>
                </g>
                <rect x="100" y="56" width="60" height="20" rx="4" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
            </svg>
            <p>{{ $t('The name changes with the phone; it may also be «Add to Home screen».', 'El nombre cambia según el celular; también puede decir «Agregar a la pantalla principal».') }}</p>
        </div>
        <div class="g-step">
            <h3><span>4</span>{{ $t('Confirm with «Install» / «Add»', 'Confirme con «Instalar» / «Agregar»') }}</h3>
            <svg viewBox="0 0 240 150" role="img" aria-label="Instalar">
                <rect x="78" y="4" width="84" height="142" rx="12" fill="#fff" stroke="#c9ced6" stroke-width="2"/>
                <rect x="78" y="4" width="84" height="142" rx="12" fill="#000" opacity=".12"/>
                <rect x="86" y="50" width="68" height="54" rx="8" fill="#fff"/>
                <use href="#g-app" x="92" y="57" width="16" height="16"/>
                <text x="112" y="68" font-size="7" font-weight="700" fill="#1f2328" font-family="system-ui, sans-serif">Murano</text>
                <g font-size="6.5" font-family="system-ui, sans-serif">
                    <text x="91" y="95" fill="#1677ff">{{ $t('Cancel', 'Cancelar') }}</text>
                    <text x="148" y="95" text-anchor="end" font-weight="700" fill="#1677ff">{{ $t('Install', 'Instalar') }}</text>
                </g>
                <rect x="124" y="86" width="28" height="13" rx="4" fill="none" stroke="#f5222d" stroke-width="2.5" class="g-pulse"/>
            </svg>
        </div>
        <div class="g-step">
            <h3><span>5</span>{{ $t('Done: use the icon', 'Listo: use el icono') }}</h3>
            <p>{{ $t('Murano appears on your home screen. From now on open it with that icon: it goes straight in, no password.', 'Murano aparece en su pantalla de inicio. Desde ahora ábralo con ese icono: entra directo, sin contraseña.') }}</p>
        </div>
    </div>
</div>

<script>
    (function () {
        var ua = navigator.userAgent || '';
        var ipad = /iPad/.test(ua) || (/Macintosh/.test(ua) && (navigator.maxTouchPoints || 0) > 1);
        var p = ipad ? 'ipad' : (/iPhone|iPod/.test(ua) ? 'iphone' : (/Android/.test(ua) ? 'android' : 'ipad'));
        var guide = document.getElementById('guide');
        function show(k) {
            p = k;
            guide.querySelectorAll('.g-tabs button').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-p') === k); });
            guide.querySelectorAll('.g-pane').forEach(function (d) { d.classList.toggle('on', d.getAttribute('data-p') === k); });
        }
        guide.querySelectorAll('.g-tabs button').forEach(function (b) { b.onclick = function () { show(b.getAttribute('data-p')); }; });
        show(p);
        var btn = document.getElementById('g-open');
        btn.onclick = function () {
            var open = guide.style.display !== 'none';
            guide.style.display = open ? 'none' : 'block';
            if (!open) { guide.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        };
        // Already opened from the home-screen icon: nothing to teach.
        var standalone = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;
        if (standalone) { btn.style.display = 'none'; }
    })();
</script>
